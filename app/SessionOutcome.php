<?php

namespace App;

/**
 * Whether the session took place (SCOPE-6.3 and 6.7, SR-1). It is the operational
 * result; the reason and the note are kept apart, encrypted.
 */
enum SessionOutcome: string
{
    case Completed = 'completed';
    case Incomplete = 'incomplete';
    case NotHeld = 'not_held';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'اكتملت الجلسة',
            self::Incomplete => 'لم تكتمل الجلسة',
            self::NotHeld => 'لم تنعقد الجلسة',
        };
    }

    /** Completed sessions need no reason; the other two do (SCOPE-6.3). */
    public function needsReason(): bool
    {
        return $this !== self::Completed;
    }
}
