<?php

namespace App\Services\Booking;

use RuntimeException;

class BookingRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            'closed' => 'الحجز غير متاح حاليًا.',
            'slot' => 'الموعد غير متاح. اختر موعدًا آخر.',
            'unverified' => 'تحقق من رقم جوالك أولًا.',
            'throttle' => 'محاولات كثيرة. انتظر ثم حاول مجددًا.',
            'send' => 'تعذّر إرسال رمز التحقق. حاول مجددًا لاحقًا.',
            'settings' => 'إعدادات الحجز غير صالحة.',
            'input' => 'تحقق من بيانات الحجز.',
            default => 'تعذّر إكمال الطلب. أعد بدء رحلة الحجز.',
        });
    }
}
