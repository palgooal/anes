<?php

namespace App\Models;

use App\AuditAction;
use App\AuditSubject;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * One entry of the operational audit log (ANIS-DEV-DEC-006).
 *
 * Append-only in the application: Eloquent refuses to update or delete an entry.
 * That protection works through model events only. It does not stop the query
 * builder, raw SQL or a backup restore. No IP address or user agent is kept.
 */
#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'changes', 'reason', 'created_at'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * Fields whose old and new values may be recorded, per subject (SVC-BR-61).
     * Anything else is refused: the default is to record nothing.
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED_FIELDS = [
        'service' => ['name', 'description', 'duration_minutes', 'supports_remote', 'supports_in_person', 'is_active', 'sort_order', 'order'],
        'service_provider' => ['user_id', 'specialization'],
        'service_eligibility' => ['service_id', 'service_provider_id'],
        // ANIS-AVAILABILITY-001 13 (AVL-FR-33, AVL-BR-45). A block with a provider is
        // that provider's leave and has no reason (AVL-BR-17); a general closure's
        // reason holds no personal data (AVL-BR-22).
        'availability_rule' => ['service_provider_id', 'weekday', 'start_time', 'end_time', 'delivery_method', 'effective_from', 'effective_to'],
        'availability_block' => ['service_provider_id', 'start_date', 'end_date', 'starts_at', 'ends_at', 'reason'],
        // BKE-FR-25: operational fields only, never the seven beneficiary fields. A booking
        // the administrator enters also records its source and the attestation (MB-D1).
        // A meeting link is recorded as present or absent only, never the link (LNK-6).
        // A switch to the external link records the channel only (rtc → link; N-04-C07).
        'booking' => ['status', 'reserved_provider_id', 'assigned', 'starts_at', 'ends_at', 'source', 'identity_attested', 'meeting_link', 'meeting_channel'],
        // SR-4: the operational result, the version and the review only. Never a reason,
        // a note or a proposal: those stay encrypted in their own tables.
        'session_result' => ['outcome', 'version', 'review'],
        // ANIS-RTC-005-DATABASE 3.4: the old and new default meeting channel only, never a
        // key, secret or server address (C-01-C12).
        'rtc_settings' => ['default_channel'],
    ];

    /**
     * Actions that must carry a reason, and the only ones that may (SVC-BR-65).
     *
     * @var list<AuditAction>
     */
    public const REASON_REQUIRED = [AuditAction::ServiceDeactivated, AuditAction::EligibilityRevoked, AuditAction::BookingCancelled, AuditAction::BookingException24h, AuditAction::SessionResultViewed, AuditAction::MeetingChannelChanged,
        AuditAction::MeetingSwitchedToLink, AuditAction::MeetingEndedByAdmin];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'subject_type' => AuditSubject::class,
            'subject_id' => 'integer',
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * Record an operation inside its own transaction (ANIS-DEV-DEC-006). If the
     * entry cannot be written the exception propagates and the whole operation
     * rolls back. $changes maps allow-listed fields to ['old' => ..., 'new' => ...],
     * taken from the rows read under lock. No IP address or user agent is kept.
     *
     * @param  array<string, array{old: mixed, new: mixed}>|null  $changes
     */
    public static function record(
        User $actor,
        AuditAction $action,
        AuditSubject $subject,
        int $subjectId,
        ?array $changes = null,
        ?string $reason = null,
    ): self {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('An audit entry must be recorded inside the transaction of its operation.');
        }

        foreach ($changes ?? [] as $field => $values) {
            if (! in_array($field, self::ALLOWED_FIELDS[$subject->value], true)) {
                throw new LogicException("The field \"{$field}\" may not be recorded in the audit log.");
            }

            if (! is_array($values) || array_keys($values) !== ['old', 'new']) {
                throw new LogicException("The change of \"{$field}\" must hold exactly an old and a new value.");
            }
        }

        $needsReason = in_array($action, self::REASON_REQUIRED, true);

        if ($needsReason !== ($reason !== null && $reason !== '')) {
            throw new LogicException($needsReason ? 'This action needs a reason.' : 'This action does not take a reason.');
        }

        $entry = static::create([
            'actor_id' => $actor->getKey(),
            'action' => $action,
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'changes' => $changes === [] ? null : $changes,
            'reason' => $reason,
            'created_at' => now(),
        ]);

        // A cancelled save leaves no exception: check that the row exists.
        if (! $entry->exists || $entry->getKey() === null) {
            throw new LogicException('The audit entry was not written.');
        }

        return $entry;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
