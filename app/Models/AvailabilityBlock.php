<?php

namespace App\Models;

use App\Services\Availability\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A period without availability (ANIS-AVAILABILITY-001 6 and 7): a provider's
 * leave (service_provider_id set, no reason) or a general closure for everyone
 * (service_provider_id null, with a reason). Full local days (start_date,
 * end_date) or part of one day (starts_at, ends_at in UTC). Written only through
 * AvailabilityService.
 */
class AvailabilityBlock extends Model
{
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ServiceProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'service_provider_id');
    }

    public function isClosure(): bool
    {
        return $this->service_provider_id === null;
    }

    public function isFullDays(): bool
    {
        return $this->start_date !== null;
    }

    /** Start of the half-open period, in UTC. */
    public function periodStart(): CarbonImmutable
    {
        return $this->isFullDays()
            ? app(BusinessTime::class)->startOfLocalDay($this->start_date->format('Y-m-d'))
            : $this->starts_at->utc();
    }

    /** End of the half-open period [start, end), in UTC. */
    public function periodEnd(): CarbonImmutable
    {
        return $this->isFullDays()
            ? app(BusinessTime::class)->endOfLocalDay($this->end_date->format('Y-m-d'))
            : $this->ends_at->utc();
    }

    /** Local description for screens: dates, and times for a partial period. */
    public function localLabel(): string
    {
        $time = app(BusinessTime::class);

        if ($this->isFullDays()) {
            $from = $this->start_date->format('Y-m-d');
            $to = $this->end_date->format('Y-m-d');

            return $from === $to ? $from : "{$from} إلى {$to}";
        }

        return $time->localDate($this->starts_at).' من '.$time->localTime($this->starts_at).' إلى '.$time->localTime($this->ends_at);
    }

    /**
     * Blocks that overlap [from, to) in UTC, whatever their shape.
     *
     * @param  Builder<AvailabilityBlock>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $time = app(BusinessTime::class);
        // Full-day blocks are compared by local date, widened by one day each side and
        // filtered exactly in PHP (periodStart/periodEnd); partial ones by instant.
        $fromDate = $time->localDate($from->subDay());
        $toDate = $time->localDate($to->addDay());

        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $days) => $days->whereNotNull('start_date')->where('start_date', '<=', $toDate)->where('end_date', '>=', $fromDate))
            ->orWhere(fn (Builder $part) => $part->whereNotNull('starts_at')->where('starts_at', '<', $to->format('Y-m-d H:i:s'))->where('ends_at', '>', $from->format('Y-m-d H:i:s'))));
    }
}
