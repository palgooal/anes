<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff device trusted for 30 days after a full sign-in (DEC-AUTH-004). Only the
 * hash of the cookie's token is stored. The trust never renews itself and only
 * spares the two-factor code, never the password.
 */
#[Fillable(['user_id', 'token_hash', 'expires_at', 'last_used_at', 'created_at'])]
class TrustedDevice extends Model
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
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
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
