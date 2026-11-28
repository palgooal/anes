<?php

namespace App\Models;

use App\AuditAction;
use App\AuditSubject;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One entry of the operational audit log (ANIS-DEV-DEC-006).
 *
 * Append-only in the application: Eloquent refuses to update or delete an entry.
 * That protection works through model events only. It does not stop the query
 * builder, raw SQL or a backup restore. No IP address or user agent is kept.
 */
#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'changes', 'reason', 'created_at'])]
class AuditLog extends Model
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
            'action' => AuditAction::class,
            'subject_type' => AuditSubject::class,
            'subject_id' => 'integer',
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
