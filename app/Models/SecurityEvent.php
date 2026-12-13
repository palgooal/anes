<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of the minimal security log (DEC-AUTH-008). It never holds a code, a
 * password, a token, a full phone number or session data: the subject is a keyed
 * hash and only the last two digits of a number are kept. Written by SecurityLog.
 */
#[Fillable(['type', 'user_id', 'actor_id', 'subject_hash', 'phone_tail', 'context', 'created_at'])]
class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
