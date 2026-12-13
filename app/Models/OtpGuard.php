<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The issue limits and the escalating lock of one subject: a phone number or a staff
 * account, for one code purpose (PND-AUTH-01, REQ-AUTH-12 to 16). The subject is a
 * keyed hash, so the table never holds a number. Read and written by OtpLimiter only,
 * under a row lock.
 */
#[Fillable(['subject', 'level', 'locked_until', 'last_failure_at'])]
class OtpGuard extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'locked_until' => 'datetime',
            'last_failure_at' => 'datetime',
        ];
    }
}
