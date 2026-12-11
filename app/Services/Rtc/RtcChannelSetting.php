<?php

namespace App\Services\Rtc;

use App\AuditAction;
use App\AuditSubject;
use App\MeetingChannel;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Concurrency\LockWait;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LogicException;
use stdClass;

/**
 * The single reader and writer of the central default meeting channel (ANIS-RTC-005 6.2,
 * ANIS-RTC-005-DATABASE 3.4). The rtc_settings row is the only source of the value:
 * audit_logs records each change for display and never decides a channel (C-01-C07).
 *
 * Every read checks the row: a missing row, a second row, or a value other than "link" or
 * "rtc" is unreadable. The value only matters while RTC_ENABLED is true; while it is false a
 * confirmation neither reads nor locks the row and the effective default is "link".
 */
class RtcChannelSetting
{
    public function __construct(private LockWait $lockWait) {}

    /** The technical switch (N-01-C01). Never stored in the database. */
    public function enabled(): bool
    {
        return (bool) config('anis_rtc.enabled');
    }

    /**
     * The channel a booking confirmed in the current transaction is pinned to (step 6a of the
     * lock order). While the switch is off the row is not read: "link". Otherwise the row is
     * read under a shared lock, so a concurrent change either commits before this read or
     * waits for this confirmation (N-02-C08). Null means the row is unreadable: the caller
     * confirms on "link" and reports it. A database error propagates and rolls the whole
     * confirmation back.
     */
    public function forConfirmation(): ?MeetingChannel
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('The meeting channel is read inside the confirmation transaction.');
        }
        if (! $this->enabled()) {
            return MeetingChannel::Link;
        }

        return $this->valueOf(DB::table('rtc_settings')->sharedLock()->get());
    }

    /**
     * The state R12 shows. history is read from audit_logs for display only.
     *
     * @return array{technical_switch: 'on'|'off', default_channel: ?string, effective_default: string, changed_at: ?string, history: list<array{at: string, actor: ?string, from: mixed, to: mixed, reason: ?string}>}
     */
    public function state(): array
    {
        $rows = DB::table('rtc_settings')->get();
        $value = $this->valueOf($rows);

        return [
            'technical_switch' => $this->enabled() ? 'on' : 'off',
            'default_channel' => $value?->value,
            'effective_default' => $this->effective($value)->value,
            'changed_at' => $value === null ? null : CarbonImmutable::parse($rows->sole()->updated_at, 'UTC')->toIso8601ZuluString(),
            'history' => $this->history(),
        ];
    }

    /**
     * Change the default for bookings confirmed from now on (C-01-C05, C-01-C08). In one
     * transaction: the actor's account (shared), then the row FOR UPDATE; the row is compared
     * with the value the administrator saw; the update and its audit entry commit together.
     * A no-op writes nothing. No existing booking changes (C-01-C10).
     *
     * @return array{default_channel: string, effective_default: string, notice: ?string}
     *
     * @throws RtcSettingRefused
     */
    public function change(User $actor, MeetingChannel $to, MeetingChannel $expectedCurrent, string $reason): array
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('The meeting channel is changed in its own transaction.');
        }

        $result = $this->lockWait->run(fn () => DB::transaction(function () use ($actor, $to, $expectedCurrent, $reason) {
            $actor = User::query()->whereKey($actor->getKey())->sharedLock()->first();
            if (! $actor || Gate::forUser($actor)->denies('manage-meeting-channel')) {
                return new RtcSettingRefused('forbidden');
            }

            $rows = DB::table('rtc_settings')->lockForUpdate()->get();
            $current = $this->valueOf($rows);
            // No change, in either direction, while the RTC tables are being rolled back (V04-C04).
            if ($current === null || RtcRollbackGuard::inProgress()) {
                return new RtcSettingRefused('setting_unavailable');
            }
            if ($current !== $expectedCurrent) {
                return new RtcSettingRefused('stale', $current->value);
            }
            if ($current === $to) {
                return ['default_channel' => $current->value, 'notice' => 'unchanged'];
            }

            // The audit entry's time is the row's updated_at, the moment the change takes effect.
            $entry = AuditLog::record($actor, AuditAction::MeetingChannelChanged, AuditSubject::RtcSettings, (int) $rows->sole()->id, [
                'default_channel' => ['old' => $current->value, 'new' => $to->value],
            ], $reason);
            $updated = DB::table('rtc_settings')->where('id', $rows->sole()->id)->update(['default_channel' => $to->value, 'updated_at' => $entry->created_at]);
            if ($updated !== 1) {
                throw new LogicException('The meeting channel setting was not updated.');
            }

            return ['default_channel' => $to->value, 'notice' => null];
        }, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'Meeting channel');

        if ($result instanceof RtcSettingRefused) {
            throw $result;
        }

        $effective = $this->effective(MeetingChannel::from($result['default_channel']));

        return [
            'default_channel' => $result['default_channel'],
            'effective_default' => $effective->value,
            // N-01-C07: saving "rtc" while the switch is off is allowed, but nothing changes yet.
            'notice' => $result['notice'] ?? ($this->enabled() ? null : 'switch_off'),
        ];
    }

    /**
     * Whether the row differs from the latest recorded change (Threat T-26), for the readiness
     * page only. With no recorded change the expected value is the initial "link". Null when
     * the row is unreadable. It changes nothing.
     */
    public function matchesHistory(): ?bool
    {
        $value = $this->valueOf(DB::table('rtc_settings')->get());
        if ($value === null) {
            return null;
        }
        $latest = AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->where('subject_type', AuditSubject::RtcSettings)
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        return $value->value === ($latest?->changes['default_channel']['new'] ?? MeetingChannel::Link->value);
    }

    /**
     * The effective default: "rtc" only while the switch is on and the setting is "rtc".
     */
    public function effective(?MeetingChannel $value): MeetingChannel
    {
        return $this->enabled() && $value === MeetingChannel::Rtc ? MeetingChannel::Rtc : MeetingChannel::Link;
    }

    /**
     * The value of exactly one singleton row holding "link" or "rtc"; null otherwise.
     *
     * @param  iterable<stdClass>  $rows
     */
    private function valueOf(iterable $rows): ?MeetingChannel
    {
        $rows = collect($rows);
        if ($rows->count() !== 1 || ! (bool) $rows->first()->singleton || ! is_string($rows->first()->default_channel)) {
            return null;
        }

        return MeetingChannel::tryFrom($rows->first()->default_channel);
    }

    /**
     * The recorded changes, latest first, for display only.
     *
     * @return list<array{at: string, actor: ?string, from: mixed, to: mixed, reason: ?string}>
     */
    private function history(): array
    {
        return AuditLog::query()->with('actor:id,name')->where('action', AuditAction::MeetingChannelChanged)
            ->where('subject_type', AuditSubject::RtcSettings)->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()
            ->map(fn (AuditLog $entry) => [
                'at' => $entry->created_at->utc()->toIso8601ZuluString(),
                'actor' => $entry->actor?->name,
                'from' => $entry->changes['default_channel']['old'] ?? null,
                'to' => $entry->changes['default_channel']['new'] ?? null,
                'reason' => $entry->reason,
            ])->values()->all();
    }
}
