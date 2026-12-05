<?php

namespace App\Services\Booking;

use RuntimeException;

/**
 * An unexpected failure while the meeting link was encrypted or decrypted by its model's cast:
 * while it was being assigned (operation meeting_link.assign, review finding L3-F1) or read
 * (operation meeting_link.read, review finding L3-FU-01). It replaces the original exception,
 * whose stack trace held the plain link or the stored ciphertext in framework frames: the
 * original is never chained, and its message and arguments are not copied. It keeps only the
 * operation, the identifiers, and the original class and application location.
 *
 * It is not a plain RuntimeException, so BookingAdminController::attempt() rethrows it and
 * the request ends as a server error, not as a refusal or a database failure message.
 */
final class MeetingLinkFailure extends RuntimeException
{
    public const ASSIGN = 'meeting_link.assign';

    public const READ = 'meeting_link.read';

    public function __construct(
        private readonly string $operation,
        private readonly int $bookingId,
        private readonly ?int $linkId,
        private readonly string $cause,
        private readonly ?string $thrownAt,
    ) {
        parent::__construct(match ($operation) {
            self::ASSIGN => 'Meeting link: the link could not be stored.',
            self::READ => 'Meeting link: the stored link could not be read.',
        });
    }

    /**
     * Safe context for the framework report: no link, ciphertext or original message.
     *
     * @return array{operation: string, booking_id: int, link_id: int|null, cause: string, thrown_at: string|null}
     */
    public function context(): array
    {
        return [
            'operation' => $this->operation,
            'booking_id' => $this->bookingId,
            'link_id' => $this->linkId,
            'cause' => $this->cause,
            'thrown_at' => $this->thrownAt,
        ];
    }
}
