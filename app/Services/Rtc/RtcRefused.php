<?php

namespace App\Services\Rtc;

use RuntimeException;

/**
 * A refused meeting request (ANIS-RTC-005-CONTRACTS 3.2 to 3.4). The code is stable; the
 * message is Arabic text for the user and never carries a token, an identity or a reason
 * the caller may not know.
 */
class RtcRefused extends RuntimeException
{
    /** HTTP status of each code (CONTRACTS 3.2 to 3.4). */
    public const STATUS = [
        'not_found' => 404, 'too_early' => 409, 'ended' => 409, 'switched_to_link' => 409, 'ineligible' => 423,
        'media_unavailable' => 503, 'not_connected' => 409, 'identity_mismatch' => 409, 'expired' => 410,
        'not_provider' => 403, 'window_not_open' => 409, 'final_seconds' => 409, 'already_extended' => 409,
        'conflict' => 409, 'unavailable' => 409, 'invalid_minutes' => 422, 'not_confirmed' => 503,
        'invalid_request' => 422, 'forbidden_origin' => 403,
    ];

    public const MESSAGES = [
        'not_found' => 'الاجتماع غير متاح.',
        'too_early' => 'لم يحن موعد الجلسة بعد.',
        'ended' => 'انتهت الجلسة.',
        'switched_to_link' => 'نُقلت هذه الجلسة إلى رابط اجتماع خارجي.',
        'ineligible' => 'لم يعد بإمكانك الانضمام إلى هذه الجلسة.',
        'media_unavailable' => 'تعذّر تجهيز الاجتماع الآن. حاول مجددًا بعد قليل.',
        'not_connected' => 'لم يكتمل الاتصال بالاجتماع. أعد المحاولة.',
        'identity_mismatch' => 'لم يكتمل الاتصال بالاجتماع. أعد المحاولة.',
        'expired' => 'انتهت مهلة الاتصال. أعد الانضمام.',
        'not_provider' => 'تمديد الجلسة متاح لمقدم الخدمة فقط.',
        'window_not_open' => 'يتاح التمديد في الدقائق الخمس الأخيرة من الجلسة.',
        'final_seconds' => 'لا يمكن تمديد الجلسة في ثوانيها الأخيرة.',
        'already_extended' => 'تم استخدام التمديد المسموح لهذه الجلسة.',
        'conflict' => 'لا يمكن تمديد الجلسة بسبب تعارض المواعيد.',
        'unavailable' => 'لا يمكن تمديد الجلسة خارج أوقات التوفر.',
        'invalid_minutes' => 'مدة التمديد غير مسموحة.',
        'not_confirmed' => 'تعذّر تأكيد تمديد الجلسة. تنتهي الجلسة في موعدها.',
        'invalid_request' => 'الطلب غير صالح.',
        'forbidden_origin' => 'الطلب غير صالح.',
    ];

    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason] ?? self::MESSAGES['not_found']);
    }

    public function status(): int
    {
        return self::STATUS[$this->reason] ?? 404;
    }
}
