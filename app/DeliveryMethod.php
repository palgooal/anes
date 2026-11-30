<?php

namespace App;

/**
 * How a session is delivered (ANIS-DEV-DEC-007). An availability period and a
 * booking each carry exactly one. In-person stays refused while the server
 * setting services_catalog.in_person_enabled is off (P2-D06, CNF-DEV-08).
 */
enum DeliveryMethod: string
{
    case Remote = 'remote';
    case InPerson = 'in_person';

    public function label(): string
    {
        return match ($this) {
            self::Remote => 'عن بُعد',
            self::InPerson => 'حضوري',
        };
    }

    public function isEnabled(): bool
    {
        return $this === self::Remote || (bool) config('services_catalog.in_person_enabled');
    }
}
