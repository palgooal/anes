<?php

namespace App\Services\Rtc;

use RuntimeException;

/**
 * A refused change of the central meeting channel (R12). Nothing was written.
 */
class RtcSettingRefused extends RuntimeException
{
    /**
     * @param  'stale'|'setting_unavailable'|'forbidden'  $reason
     */
    public function __construct(public readonly string $reason, public readonly ?string $current = null)
    {
        parent::__construct(match ($reason) {
            'stale' => 'غيّر مسؤول آخر وسيلة الاجتماع الافتراضية. راجع القيمة الحالية ثم أعد المحاولة.',
            'setting_unavailable' => 'تعذّرت قراءة إعداد وسيلة الاجتماع. لم يُحفظ شيء؛ أبلغ المسؤول التقني.',
            'forbidden' => 'لم تعد لديك صلاحية تغيير وسيلة الاجتماع.',
            default => 'تعذّر حفظ الإعداد.',
        });
    }
}
