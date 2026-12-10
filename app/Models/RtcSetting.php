<?php

namespace App\Models;

use App\MeetingChannel;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The single row of the central meeting-channel setting (ANIS-RTC-005-DATABASE 3.4).
 *
 * Read and change it through App\Services\Rtc\RtcChannelSetting only: that service checks
 * the stored value, takes the locks and writes the audit entry. The migration creates the
 * row; no code path creates or deletes it.
 */
#[Table('rtc_settings')]
class RtcSetting extends Model
{
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'singleton' => 'boolean',
            'default_channel' => MeetingChannel::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
