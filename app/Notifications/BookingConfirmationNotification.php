<?php

namespace App\Notifications;

use App\Notifications\Channels\WhatsAppChannel;
use App\WhatsAppMessagePurpose;
use Illuminate\Notifications\Notification;

/**
 * The booking confirmation (DEC-BOOKING-016): reference, service, delivery method
 * and local time, in this order in the template. No beneficiary field.
 */
class BookingConfirmationNotification extends Notification
{
    public readonly WhatsAppMessagePurpose $purpose;

    public function __construct(
        public readonly int $bookingId,
        public readonly string $reference,
        public readonly string $service,
        public readonly string $method,
        public readonly string $localStart,
    ) {
        $this->purpose = WhatsAppMessagePurpose::BookingConfirmation;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [WhatsAppChannel::class];
    }
}
