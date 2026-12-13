<?php

namespace App;

/**
 * Where a beneficiary's number change stands (DEC-AUTH-006).
 */
enum PhoneChangeStatus: string
{
    /** Recorded by an administrator, waiting for a reliable identity check. */
    case Pending = 'pending';

    /** Identity checked by an administrator: the new number may now confirm with a code. */
    case Approved = 'approved';

    /** The beneficiary signed in with the new number and its code; the number changed. */
    case Completed = 'completed';

    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'بانتظار التحقق من الهوية',
            self::Approved => 'معتمد، بانتظار تأكيد الرقم الجديد',
            self::Completed => 'مكتمل',
            self::Cancelled => 'ملغى',
        };
    }
}
