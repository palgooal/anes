<?php

namespace App\Services\Availability;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use LogicException;

/**
 * Local business time (P2-D07, AVL-BR-01 to 06): weekly rules and dates are local
 * to anis_booking.business_timezone (Asia/Riyadh); instants are UTC. Conversion
 * happens only when a local date and time are expanded into an instant.
 */
class BusinessTime
{
    public function zone(): DateTimeZone
    {
        $name = (string) config('anis_booking.business_timezone');

        if (! in_array($name, DateTimeZone::listIdentifiers(), true)) {
            throw new LogicException('anis_booking.business_timezone is not a valid time zone.');
        }

        return new DateTimeZone($name);
    }

    /** The UTC instant of a local date and "HH:MM". */
    public function instant(string $localDate, string $localTime): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$localDate} {$localTime}", $this->zone())->utc();
    }

    /** The UTC instant at which a local day starts. */
    public function startOfLocalDay(string $localDate): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $localDate, $this->zone())->utc();
    }

    /** The UTC instant at which a local day ends (the next day's start; half-open). */
    public function endOfLocalDay(string $localDate): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $localDate, $this->zone())->addDay()->utc();
    }

    /** Today's local date. */
    public function today(): string
    {
        return CarbonImmutable::now($this->zone())->format('Y-m-d');
    }

    public function localDate(DateTimeInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->setTimezone($this->zone())->format('Y-m-d');
    }

    public function localTime(DateTimeInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->setTimezone($this->zone())->format('H:i');
    }

    /** 0 = Sunday ... 6 = Saturday, for a local date. */
    public function weekday(string $localDate): int
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $localDate, $this->zone())->dayOfWeek;
    }
}
