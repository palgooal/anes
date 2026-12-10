<?php

namespace Tests\Feature\Sessions;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\SessionResult;
use App\Models\SessionResultReview;
use App\Models\User;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Sessions\SessionResultRefused;
use App\Services\Sessions\SessionResults;
use App\SessionOutcome;
use App\UserRole;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * Session results and corrections (SR-1 to SR-7). The session of Sunday 2026-12-06 starts
 * at 07:00 UTC; the clock is at 08:00, after its start. SECRET marks content that must
 * never leave the encrypted columns except through the allowed screens.
 */
class SessionResultsTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const SECRET = 'محتوى-سري-لا-يظهر';

    private User $admin;

    private ServiceProvider $provider;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $service->providers()->attach($this->provider);
        $this->booking = $this->pastSession();
    }

    private function pastSession(array $extra = []): Booking
    {
        return Booking::factory()->create($extra + [
            'service_id' => Service::query()->value('id'), 'reserved_provider_id' => $this->provider->id, 'status' => 'confirmed',
            'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00', 'duration_minutes' => 60,
            'reference' => 'ANS-'.strtoupper(fake()->unique()->lexify('????????')), 'confirmed_at' => now()->subDay(), 'assigned_at' => now()->subDay(),
        ]);
    }

    private function results(): SessionResults
    {
        return app(SessionResults::class);
    }

    private function author(): User
    {
        return $this->provider->user;
    }

    private function record(?Booking $booking = null, SessionOutcome $outcome = SessionOutcome::Incomplete): SessionResult
    {
        return $this->results()->record($this->author(), ($booking ?? $this->booking)->id, $outcome, 'سبب '.self::SECRET, 'ملاحظة '.self::SECRET);
    }

    private function refuses(string $reason, Closure $action): void
    {
        $counts = [SessionResult::query()->count(), SessionResultReview::query()->count(), AuditLog::query()->count()];
        try {
            $action();
        } catch (SessionResultRefused $refused) {
            $this->assertSame($reason, $refused->reason);
            $this->assertStringNotContainsString(self::SECRET, $refused->getMessage());
            $this->assertSame($counts, [SessionResult::query()->count(), SessionResultReview::query()->count(), AuditLog::query()->count()]);

            return;
        }
        $this->fail("Expected the refusal \"{$reason}\".");
    }

    /** Every audit entry of results, as stored: never any content. */
    private function auditText(): string
    {
        return DB::table('audit_logs')->where('subject_type', 'session_result')->get()->toJson(JSON_UNESCAPED_UNICODE);
    }

    public function test_the_assigned_provider_records_once_after_the_start_with_encrypted_content(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:59:00', 'UTC'));
        $this->refuses('not_started', fn () => $this->record());
        $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00:00', 'UTC'));

        $result = $this->record();
        $this->refuses('recorded', fn () => $this->record(outcome: SessionOutcome::Completed));

        $stored = (array) DB::table('session_results')->sole();
        $this->assertStringNotContainsString(self::SECRET, $stored['reason'].$stored['note']);
        $this->assertSame('ملاحظة '.self::SECRET, $result->fresh()->note);
        $this->assertSame([1, 'incomplete', $this->author()->id], [$stored['version'], $stored['outcome'], $stored['recorded_by']]);
        // SR-2: the booking is not touched.
        $this->assertSame(['confirmed', null], [$this->booking->fresh()->status, $this->booking->fresh()->getAttributes()['rescheduled_at']]);
        $entry = AuditLog::query()->where('subject_type', 'session_result')->sole();
        $this->assertSame([AuditAction::SessionResultRecorded, $this->booking->id, ['outcome' => ['old' => null, 'new' => 'incomplete'], 'version' => ['old' => null, 'new' => 1]]],
            [$entry->action, $entry->subject_id, $entry->changes]);
        $this->assertStringNotContainsString(self::SECRET, $this->auditText());
    }

    public function test_only_the_active_assigned_provider_records_a_confirmed_or_closed_session(): void
    {
        $this->refuses('booking', fn () => $this->results()->record(ServiceProvider::factory()->create()->user, $this->booking->id, SessionOutcome::Completed, null, null));
        $this->refuses('forbidden', fn () => $this->results()->record($this->admin, $this->booking->id, SessionOutcome::Completed, null, null));
        foreach (['cancelled', 'held', 'expired'] as $status) {
            $this->refuses('booking', fn () => $this->record($this->pastSession(['status' => $status])));
        }
        $this->refuses('booking', fn () => $this->record($this->pastSession(['assigned_at' => null])));
        $this->refuses('booking', fn () => $this->record($this->pastSession(['is_demo' => true])));
        $this->author()->forceFill(['status' => 'suspended'])->save();
        $this->refuses('forbidden', fn () => $this->record());
        $this->author()->forceFill(['status' => 'active'])->save();

        // A booking the administrator closed may still be documented, and stays as closed.
        $closed = $this->pastSession(['status' => 'no_show']);
        $this->record($closed, SessionOutcome::Completed);
        $this->assertSame('no_show', $closed->fresh()->status);
        $this->assertTrue($closed->fresh()->load('currentResult')->resultConflicts());
    }

    public function test_the_reason_is_required_unless_completed_and_nothing_is_cut(): void
    {
        $this->refuses('input', fn () => $this->results()->record($this->author(), $this->booking->id, SessionOutcome::NotHeld, '  ', null));
        $this->refuses('input', fn () => $this->results()->record($this->author(), $this->booking->id, SessionOutcome::Completed, str_repeat('س', 1001), null));
        $this->refuses('input', fn () => $this->results()->record($this->author(), $this->booking->id, SessionOutcome::Completed, null, str_repeat('س', 5001)));

        $this->assertNull($this->results()->record($this->author(), $this->booking->id, SessionOutcome::Completed, null, null)->fresh()->reason);
    }

    public function test_an_approved_correction_adds_a_version_and_keeps_the_original(): void
    {
        $this->record();
        $original = (array) DB::table('session_results')->sole();
        $review = $this->results()->requestCorrection($this->author(), $this->booking->id, SessionOutcome::NotHeld, 'مقترح '.self::SECRET, null, 'لماذا '.self::SECRET);
        $this->refuses('pending', fn () => $this->results()->requestCorrection($this->author(), $this->booking->id, SessionOutcome::Completed, null, null, 'طلب ثانٍ'));

        $this->results()->approve($this->admin, $review->id, 'قرار '.self::SECRET);
        $this->refuses('status', fn () => $this->results()->approve($this->admin, $review->id, 'مرة ثانية'));

        $this->assertEquals($original, (array) DB::table('session_results')->where('version', 1)->sole());
        $latest = SessionResult::query()->where('version', 2)->sole();
        $this->assertSame([SessionOutcome::NotHeld, 'مقترح '.self::SECRET, $this->author()->id, $review->id],
            [$latest->outcome, $latest->reason, $latest->recorded_by, $latest->review_id]);
        $this->assertSame(['approved', null, $this->admin->id], [$review->fresh()->status, $review->fresh()->open_booking_id, $review->fresh()->decided_by]);
        $this->assertStringNotContainsString(self::SECRET, $this->auditText());
        $this->assertSame(['session_result.recorded', 'session_result.correction_requested', 'session_result.correction_approved'],
            AuditLog::query()->where('subject_type', 'session_result')->orderBy('id')->get()->map(fn ($log) => $log->action->value)->all());

        // A new request starts from the new version.
        $next = $this->results()->requestCorrection($this->author(), $this->booking->id, SessionOutcome::Completed, null, null, 'تصحيح آخر');
        $this->assertSame(2, $next->base_version);
    }

    public function test_an_administrator_review_takes_the_author_proposal_or_closes_without_change(): void
    {
        $this->refuses('missing', fn () => $this->results()->openReview($this->admin, $this->booking->id, 'مراجعة'));
        $this->record();
        $this->refuses('input', fn () => $this->results()->openReview($this->admin, $this->booking->id, ' '));
        $this->refuses('forbidden', fn () => $this->results()->openReview($this->author(), $this->booking->id, 'مراجعة'));
        $review = $this->results()->openReview($this->admin, $this->booking->id, 'بعد إجراءات الجمعية');
        $this->refuses('pending', fn () => $this->results()->openReview($this->admin, $this->booking->id, 'مرة ثانية'));
        $this->refuses('proposal', fn () => $this->results()->approve($this->admin, $review->id, 'لا مقترح'));

        // The author's correction answers the open review: still one review.
        $this->results()->requestCorrection($this->author(), $this->booking->id, SessionOutcome::Completed, null, null, 'استجابة');
        $this->assertSame(1, SessionResultReview::query()->count());
        $this->results()->approve($this->admin, $review->id, 'معتمد');
        $this->assertSame(SessionOutcome::Completed, $this->booking->fresh()->load('currentResult')->currentResult->outcome);

        $closed = $this->results()->openReview($this->admin, $this->booking->id, 'مراجعة ثانية');
        $this->results()->reject($this->admin, $closed->id, 'لا حاجة للتغيير');
        $this->assertSame('closed', $closed->fresh()->status);
        $this->assertSame(2, SessionResult::query()->count());
    }

    public function test_only_the_author_requests_a_correction_or_reads_the_content(): void
    {
        $this->record();
        $other = ServiceProvider::factory()->create()->user;

        $this->refuses('forbidden', fn () => $this->results()->requestCorrection($other, $this->booking->id, SessionOutcome::Completed, null, null, 'ليس صاحبها'));
        $this->refuses('forbidden', fn () => $this->results()->requestCorrection($this->admin, $this->booking->id, SessionOutcome::Completed, null, null, 'المدير'));
        $this->expectException(SessionResultRefused::class);
        $this->results()->viewAsAuthor($other, $this->booking);
    }

    public function test_reassignment_after_the_start_cannot_move_the_result(): void
    {
        $this->record();
        $other = ServiceProvider::factory()->create();
        $this->booking->service->providers()->attach($other);

        try {
            app(BookingAdmin::class)->assign($this->admin, $this->booking->id, $other->id);
            $this->fail('Reassignment after the start must be refused.');
        } catch (BookingRefused $refused) {
            $this->assertSame('started', $refused->reason);
        }
        $this->assertTrue($this->results()->isAuthor($this->booking, $this->author()));
        $this->assertFalse($this->results()->isAuthor($this->booking, $other->user));
    }

    public function test_the_administrator_reads_the_content_only_through_a_documented_access(): void
    {
        $this->record();
        $this->refuses('input', fn () => $this->results()->viewAsAdministrator($this->admin, $this->booking->id, ''));
        $this->refuses('forbidden', fn () => $this->results()->viewAsAdministrator($this->author(), $this->booking->id, 'سبب'));

        $history = $this->results()->viewAsAdministrator($this->admin, $this->booking->id, 'متابعة شكوى رسمية');

        $this->assertSame('ملاحظة '.self::SECRET, $history['results']->sole()->note);
        $entry = AuditLog::query()->where('action', AuditAction::SessionResultViewed)->sole();
        $this->assertSame([$this->admin->id, $this->booking->id, 'متابعة شكوى رسمية', ['version' => ['old' => 1, 'new' => 1]]],
            [$entry->actor_id, $entry->subject_id, $entry->reason, $entry->changes]);
        $this->assertStringNotContainsString(self::SECRET, $this->auditText());
    }

    public function test_content_never_reaches_serialization_logs_or_failures(): void
    {
        Log::spy();
        $result = $this->record();
        $review = $this->results()->requestCorrection($this->author(), $this->booking->id, SessionOutcome::Completed, 'م '.self::SECRET, 'م '.self::SECRET, 'ل '.self::SECRET);

        $this->assertStringNotContainsString(self::SECRET, $result->toJson(JSON_UNESCAPED_UNICODE).$review->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString(self::SECRET, $this->booking->fresh()->load(['currentResult', 'openReview'])->toJson(JSON_UNESCAPED_UNICODE));
        foreach (DB::table('session_result_reviews')->get() as $row) {
            $this->assertStringNotContainsString(self::SECRET, json_encode($row, JSON_UNESCAPED_UNICODE));
        }
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
    }

    public function test_versions_and_reviews_are_never_changed_or_deleted_through_the_models(): void
    {
        $result = $this->record();
        foreach ([fn () => $result->forceFill(['outcome' => SessionOutcome::Completed])->save(), fn () => $result->delete()] as $change) {
            try {
                $change();
                $this->fail('A version was changed.');
            } catch (LogicException) {
            }
        }
        $review = $this->results()->requestCorrection($this->author(), $this->booking->id, SessionOutcome::Completed, null, null, 'طلب');
        $this->expectException(LogicException::class);
        $review->delete();
    }

    public function test_a_rollback_is_refused_before_any_change_while_results_exist(): void
    {
        $migration = '2026_12_02_224021_create_session_results_tables';
        $state = fn () => [DB::table('migrations')->where('migration', $migration)->exists(), Schema::hasTable('session_results'), Schema::hasTable('session_result_reviews')];
        $this->record();

        try {
            $this->artisan('migrate:rollback', ['--path' => ['database/migrations/2026_12_02_224021_create_session_results_tables.php', 'database/migrations/2026_12_03_214840_create_booking_meeting_links_table.php']]);
            $this->fail('The rollback must be refused.');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString('Rollback refused', $refused->getMessage());
        }
        $this->assertSame([true, true, true], $state());
        $this->assertSame(1, SessionResult::query()->count());

        DB::table('session_results')->delete();
        $this->artisan('migrate:rollback', ['--path' => ['database/migrations/2026_12_02_224021_create_session_results_tables.php', 'database/migrations/2026_12_03_214840_create_booking_meeting_links_table.php']])->assertSuccessful();
        $this->assertSame([false, false, false], $state());
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame([true, true, true], $state());
    }

    public function test_medical_and_legal_accounts_may_not_record(): void
    {
        foreach ([UserRole::Medical, UserRole::Legal] as $role) {
            $this->refuses('forbidden', fn () => $this->results()->record(User::factory()->role($role)->create(), $this->booking->id, SessionOutcome::Completed, null, null));
        }
    }
}
