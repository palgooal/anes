<?php

namespace App\Services\Availability;

use RuntimeException;

/**
 * An availability operation refused for a business reason. Carries Arabic
 * messages keyed by form field, ready to show. Never carries database details.
 */
class AvailabilityRefused extends RuntimeException
{
    /**
     * @param  array<string, string>  $errors  field => message
     * @param  list<string>  $affected  booking references, when the change affects bookings
     */
    public function __construct(public readonly array $errors, public readonly array $affected = [])
    {
        parent::__construct((string) reset($errors));
    }

    public static function because(string $field, string $message): self
    {
        return new self([$field => $message]);
    }

    public static function notAuthorized(): self
    {
        return self::because('availability', 'لم تعد لديك صلاحية إدارة التوافر.');
    }

    /**
     * BKE-FR-22: the change is refused as a whole and the affected bookings are listed.
     *
     * @param  list<string>  $references
     */
    public static function affectsBookings(array $references): self
    {
        return new self(
            ['availability' => 'لا يمكن تطبيق هذا التعديل لأنه يمس حجوزات قائمة. عالج الحجوزات المذكورة بالإسناد أو إعادة الجدولة أو الإلغاء، ثم أعد المحاولة. لم يُحفظ أي تغيير.'],
            $references,
        );
    }
}
