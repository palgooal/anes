<?php

namespace App\Notifications;

use App\WhatsAppMessagePurpose;
use SensitiveParameter;

class BookingCodeNotification extends WhatsAppCodeNotification
{
    public function __construct(#[SensitiveParameter] string $code, public readonly int $bookingId, public readonly string $generation)
    {
        parent::__construct($code, purpose: WhatsAppMessagePurpose::Booking);
    }
}
