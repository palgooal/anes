<?php

namespace App\Services\Sessions;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\SessionResult;
use App\Models\SessionResultReview;
use App\Models\User;
use App\Services\Catalog\OperationalFailure;
use App\Services\Concurrency\LockWait;
use App\SessionOutcome;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SensitiveParameter;

/**
 * Session results and their corrections (SR-1 to SR-7). Separate from the booking: no
 * booking column is read for the result and none is written (SR-2). Every write re-reads
 * the actor and the booking under lock, in that order. Results are versions that are
 * never changed; unique keys refuse a second record, a second open review and a second
 * approval. Reasons, notes and proposals are encrypted and never reach the audit log,
 * a log line, an exception message or the session.
 */
class SessionResults
{
    public const REASON_MAX = 1000;

    public const NOTE_MAX = 5000;

    public function __construct(private readonly LockWait $lockWait) {}

    /** The provider records the session once, after it started (SR-3). */
    public function record(User $actor, int $bookingId, SessionOutcome $outcome, #[SensitiveParameter] ?string $reason, #[SensitiveParameter] ?string $note): SessionResult
    {
        [$reason, $note] = $this->content($outcome, $reason, $note);

        return $this->transaction(function () use ($actor, $bookingId, $outcome, $reason, $note) {
            $actor = $this->lockProvider($actor);
            $booking = Booking::query()->with('provider')->lockForUpdate()->find($bookingId);
            if (! $actor) {
                return new SessionResultRefused('forbidden');
            }
            if (! $booking || ! $this->isAssignedTo($booking, $actor) || $booking->is_demo !== $this->isDemo()) {
                return new SessionResultRefused('booking');
            }
            if ($booking->starts_at > CarbonImmutable::now('UTC')) {
                return new SessionResultRefused('not_started');
            }
            if (SessionResult::query()->where('booking_id', $booking->id)->exists()) {
                return new SessionResultRefused('recorded');
            }
            $result = $this->version($booking, 1, $outcome, $reason, $note, $actor->id, null);
            $this->audit($actor, AuditAction::SessionResultRecorded, $booking, ['outcome' => ['old' => null, 'new' => $outcome->value], 'version' => ['old' => null, 'new' => 1]]);

            return $result;
        });
    }

    /**
     * The author asks for a correction (SR-5). It answers a review the administrator
     * opened, or starts a new request; one open review per booking.
     */
    public function requestCorrection(User $actor, int $bookingId, SessionOutcome $outcome, #[SensitiveParameter] ?string $reason, #[SensitiveParameter] ?string $note, #[SensitiveParameter] ?string $why): SessionResultReview
    {
        [$reason, $note] = $this->content($outcome, $reason, $note);
        $why = $this->text($why, self::REASON_MAX) ?? throw new SessionResultRefused('input');

        return $this->transaction(function () use ($actor, $bookingId, $outcome, $reason, $note, $why) {
            $actor = $this->lockProvider($actor);
            $booking = Booking::query()->lockForUpdate()->find($bookingId);
            if (! $actor || ! $booking || $booking->is_demo !== $this->isDemo() || ! $this->isAuthor($booking, $actor)) {
                return new SessionResultRefused('forbidden');
            }
            $review = $this->openReviewOf($booking);
            $proposal = ['proposed_by' => $actor->id, 'proposed_outcome' => $outcome, 'proposed_reason' => $reason, 'proposed_note' => $note, 'proposed_at' => CarbonImmutable::now('UTC')];
            if ($review?->hasProposal()) {
                return new SessionResultRefused('pending');
            }
            if ($review) {
                $review->forceFill($proposal)->saveOrFail();
            } else {
                $review = new SessionResultReview;
                $review->forceFill($proposal + [
                    'booking_id' => $booking->id, 'kind' => SessionResultReview::KIND_CORRECTION, 'open_booking_id' => $booking->id,
                    'base_version' => $this->currentVersion($booking), 'opened_by' => $actor->id, 'opening_reason' => $why, 'status' => 'open',
                ])->saveOrFail();
            }
            $this->audit($actor, AuditAction::SessionCorrectionRequested, $booking, ['review' => ['old' => null, 'new' => $review->id]]);

            return $review;
        });
    }

    /** The administrator opens a review of a recorded result (SR-6, SCOPE-6.8). */
    public function openReview(User $actor, int $bookingId, #[SensitiveParameter] ?string $why): SessionResultReview
    {
        $why = $this->text($why, self::REASON_MAX) ?? throw new SessionResultRefused('input');

        return $this->transaction(function () use ($actor, $bookingId, $why) {
            $actor = $this->lockAdministrator($actor);
            $booking = Booking::query()->lockForUpdate()->find($bookingId);
            if (! $actor || ! $booking) {
                return new SessionResultRefused('forbidden');
            }
            if ($this->currentVersion($booking) === 0) {
                return new SessionResultRefused('missing');
            }
            if ($this->openReviewOf($booking)) {
                return new SessionResultRefused('pending');
            }
            $review = new SessionResultReview;
            $review->forceFill([
                'booking_id' => $booking->id, 'kind' => SessionResultReview::KIND_REVIEW, 'open_booking_id' => $booking->id,
                'base_version' => $this->currentVersion($booking), 'opened_by' => $actor->id, 'opening_reason' => $why, 'status' => 'open',
            ])->saveOrFail();
            $this->audit($actor, AuditAction::SessionReviewOpened, $booking, ['review' => ['old' => null, 'new' => $review->id]]);

            return $review;
        });
    }

    /**
     * Approve the proposal of an open review: a new version, the previous ones untouched.
     * A decided, stale or repeated review is refused (SR-5).
     */
    public function approve(User $actor, int $reviewId, #[SensitiveParameter] ?string $why): SessionResult
    {
        $why = $this->text($why, self::REASON_MAX) ?? throw new SessionResultRefused('input');

        return $this->decide($actor, $reviewId, function (User $actor, Booking $booking, SessionResultReview $review) use ($why) {
            if (! $review->hasProposal()) {
                return new SessionResultRefused('proposal');
            }
            $current = $this->currentVersion($booking);
            if ($review->base_version !== $current) {
                return new SessionResultRefused('status');
            }
            $before = SessionResult::query()->where('booking_id', $booking->id)->where('version', $current)->firstOrFail();
            $result = $this->version($booking, $current + 1, $review->proposed_outcome, $review->proposed_reason, $review->proposed_note, $before->recorded_by, $review->id);
            $this->close($review, 'approved', $actor, $why);
            $this->audit($actor, AuditAction::SessionCorrectionApproved, $booking, [
                'review' => ['old' => $review->id, 'new' => $review->id],
                'outcome' => ['old' => $before->outcome->value, 'new' => $result->outcome->value],
                'version' => ['old' => $current, 'new' => $current + 1],
            ]);

            return $result;
        });
    }

    /** Reject a correction, or close a review without change (SR-5, SR-6). */
    public function reject(User $actor, int $reviewId, #[SensitiveParameter] ?string $why): SessionResultReview
    {
        $why = $this->text($why, self::REASON_MAX) ?? throw new SessionResultRefused('input');

        return $this->decide($actor, $reviewId, function (User $actor, Booking $booking, SessionResultReview $review) use ($why) {
            $this->close($review, $review->hasProposal() ? 'rejected' : 'closed', $actor, $why);
            $this->audit($actor, AuditAction::SessionReviewRejected, $booking, ['review' => ['old' => $review->id, 'new' => $review->id]]);

            return $review;
        });
    }

    /**
     * The administrator's documented access to the content (SR-4, SCOPE-3.7): the reason,
     * the actor, the time and the version are audited first, without any content. Then
     * every version and review of the booking is returned.
     *
     * @return array{results: Collection<int, SessionResult>, reviews: Collection<int, SessionResultReview>}
     */
    public function viewAsAdministrator(User $actor, int $bookingId, #[SensitiveParameter] ?string $why): array
    {
        $why = $this->text($why, self::REASON_MAX) ?? throw new SessionResultRefused('input');

        $this->transaction(function () use ($actor, $bookingId, $why) {
            $actor = $this->lockAdministrator($actor);
            $booking = Booking::query()->find($bookingId);
            if (! $actor || ! $booking) {
                return new SessionResultRefused('forbidden');
            }
            $version = $this->currentVersion($booking);
            if ($version === 0) {
                return new SessionResultRefused('missing');
            }
            AuditLog::record($actor, AuditAction::SessionResultViewed, AuditSubject::SessionResult, $booking->id, ['version' => ['old' => $version, 'new' => $version]], $why);

            return true;
        });

        return $this->history($bookingId);
    }

    /**
     * The author's own content (SR-3): only the provider who recorded the result. A provider
     * who did not, a substitute included, gets nothing.
     *
     * @return array{results: Collection<int, SessionResult>, reviews: Collection<int, SessionResultReview>}
     */
    public function viewAsAuthor(User $actor, Booking $booking): array
    {
        if (! Gate::forUser($actor)->allows('record-session-results') || ! $this->isAuthor($booking, $actor)) {
            throw new SessionResultRefused('forbidden');
        }

        return $this->history($booking->id);
    }

    /** Whether this provider may record the result now; advisory, record() decides again. */
    public function canRecord(User $actor, Booking $booking): bool
    {
        return Gate::forUser($actor)->allows('record-session-results') && $this->isAssignedTo($booking, $actor)
            && $booking->is_demo === $this->isDemo() && $booking->starts_at <= CarbonImmutable::now('UTC')
            && ! SessionResult::query()->where('booking_id', $booking->id)->exists();
    }

    public function isAuthor(Booking $booking, User $actor): bool
    {
        return SessionResult::query()->where('booking_id', $booking->id)->where('version', 1)->where('recorded_by', $actor->id)->exists();
    }

    /**
     * @return array{results: Collection<int, SessionResult>, reviews: Collection<int, SessionResultReview>}
     */
    private function history(int $bookingId): array
    {
        return [
            'results' => SessionResult::query()->with('author')->where('booking_id', $bookingId)->orderBy('version')->get(),
            'reviews' => SessionResultReview::query()->with(['opener', 'decider'])->where('booking_id', $bookingId)->orderBy('id')->get(),
        ];
    }

    /**
     * Total order: the actor, then the booking, then the review.
     *
     * @param  Closure(User, Booking, SessionResultReview): mixed  $operation
     */
    private function decide(User $actor, int $reviewId, Closure $operation): mixed
    {
        return $this->transaction(function () use ($actor, $reviewId, $operation) {
            $actor = $this->lockAdministrator($actor);
            $found = SessionResultReview::query()->find($reviewId);
            if (! $actor || ! $found) {
                return new SessionResultRefused('forbidden');
            }
            $booking = Booking::query()->lockForUpdate()->findOrFail($found->booking_id);
            $review = SessionResultReview::query()->lockForUpdate()->findOrFail($reviewId);
            if (! $review->isOpen()) {
                return new SessionResultRefused('status');
            }

            return $operation($actor, $booking, $review);
        });
    }

    private function close(SessionResultReview $review, string $status, User $actor, string $why): void
    {
        $review->forceFill([
            'status' => $status, 'open_booking_id' => null, 'decided_by' => $actor->id,
            'decision_reason' => $why, 'decided_at' => CarbonImmutable::now('UTC'),
        ])->saveOrFail();
    }

    private function version(Booking $booking, int $version, SessionOutcome $outcome, ?string $reason, ?string $note, int $author, ?int $reviewId): SessionResult
    {
        $result = new SessionResult;
        $result->forceFill([
            'booking_id' => $booking->id, 'version' => $version, 'outcome' => $outcome, 'reason' => $reason, 'note' => $note,
            'recorded_by' => $author, 'review_id' => $reviewId, 'created_at' => CarbonImmutable::now('UTC'),
        ])->saveOrFail();

        return $result;
    }

    private function currentVersion(Booking $booking): int
    {
        return (int) SessionResult::query()->where('booking_id', $booking->id)->max('version');
    }

    private function openReviewOf(Booking $booking): ?SessionResultReview
    {
        return SessionResultReview::query()->where('open_booking_id', $booking->id)->lockForUpdate()->first();
    }

    /** The booking is confirmed or closed, assigned, and held by this provider (SR-3). */
    private function isAssignedTo(Booking $booking, User $actor): bool
    {
        return in_array($booking->status, ['confirmed', 'completed', 'no_show'], true) && $booking->assigned_at !== null
            && $booking->provider?->user_id === $actor->id;
    }

    private function lockProvider(User $actor): ?User
    {
        $actor = User::query()->whereKey($actor->getKey())->lockForUpdate()->first();

        return $actor && Gate::forUser($actor)->allows('record-session-results') ? $actor : null;
    }

    private function lockAdministrator(User $actor): ?User
    {
        $actor = User::query()->whereKey($actor->getKey())->lockForUpdate()->first();

        return $actor && Gate::forUser($actor)->allows('manage-bookings') ? $actor : null;
    }

    /**
     * The reason is required unless the session was completed (SCOPE-6.3); the note is optional.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function content(SessionOutcome $outcome, ?string $reason, ?string $note): array
    {
        $reason = $this->text($reason, self::REASON_MAX);
        $note = $this->text($note, self::NOTE_MAX);
        if (($outcome->needsReason() && $reason === null) || $this->tooLong($reason, self::REASON_MAX) || $this->tooLong($note, self::NOTE_MAX)) {
            throw new SessionResultRefused('input');
        }

        return [$reason, $note];
    }

    /** Trimmed text, or null when empty. Too long a text is refused, never cut. */
    private function text(?string $value, int $max): ?string
    {
        $value = trim((string) $value);
        if ($value !== '' && mb_strlen($value) > $max) {
            throw new SessionResultRefused('input');
        }

        return $value === '' ? null : $value;
    }

    private function tooLong(?string $value, int $max): bool
    {
        return $value !== null && mb_strlen($value) > $max;
    }

    /** @param  array<string, array{old: mixed, new: mixed}>  $changes */
    private function audit(User $actor, AuditAction $action, Booking $booking, array $changes): void
    {
        AuditLog::record($actor, $action, AuditSubject::SessionResult, $booking->id, $changes);
    }

    private function isDemo(): bool
    {
        return config('anis_booking.mode') === 'demo';
    }

    private function transaction(Closure $operation): mixed
    {
        try {
            $result = $this->lockWait->run(fn () => DB::transaction($operation, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'SessionResults');
        } catch (QueryException $failure) {
            // QueryException embeds the bound values, encrypted or not: never propagate it.
            Log::error('Session result database operation failed.', OperationalFailure::context($failure));

            throw new RuntimeException('Session result database operation failed.');
        }
        if ($result instanceof SessionResultRefused) {
            throw $result;
        }

        return $result;
    }
}
