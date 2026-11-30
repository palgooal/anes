<?php

namespace App\Models;

use App\DeliveryMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A weekly availability window of one provider (ANIS-AVAILABILITY-001 5).
 * Times are local wall-clock times "HH:MM" and the effective dates are local
 * dates (AVL-BR-02). A rule with effective_from = effective_to is a one-day extra
 * window. Written only through AvailabilityService.
 *
 * @property int $weekday 0 = Sunday ... 6 = Saturday
 */
class AvailabilityRule extends Model
{
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'delivery_method' => DeliveryMethod::class,
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<ServiceProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'service_provider_id');
    }

    /** "HH:MM", whatever the driver returns ("HH:MM:SS" on MariaDB). */
    public function startTime(): string
    {
        return substr((string) $this->attributes['start_time'], 0, 5);
    }

    public function endTime(): string
    {
        return substr((string) $this->attributes['end_time'], 0, 5);
    }

    public function effectiveFrom(): string
    {
        return $this->effective_from->format('Y-m-d');
    }

    public function effectiveTo(): ?string
    {
        return $this->effective_to?->format('Y-m-d');
    }

    /** Whether the rule no longer applies on the given local date (AVL-FR-07). */
    public function hasEndedBefore(string $localDate): bool
    {
        return $this->effectiveTo() !== null && $this->effectiveTo() < $localDate;
    }

    public static function weekdayLabel(int $weekday): string
    {
        return ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'][$weekday];
    }
}
