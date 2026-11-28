<?php

namespace App\Models;

use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A bookable service (ANIS-DEV-DEC-008, ANIS-SERVICES-001).
 *
 * is_active, sort_order and name_key are not mass assignable: activation and
 * ordering belong to the business layer, and name_key is always derived from
 * the name (docs/03-design/ANIS-SERVICES-002.md 1.6).
 */
#[Fillable(['name', 'description', 'duration_minutes', 'supports_remote', 'supports_in_person'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    /**
     * Whitespace for normalising names: Unicode separators plus zero-width space and BOM.
     */
    private const WHITESPACE = '[\s\p{Z}\x{200B}\x{FEFF}]';

    /**
     * Defaults of a new service: inactive, remote only.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'supports_remote' => true,
        'supports_in_person' => false,
        'is_active' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'supports_remote' => 'boolean',
            'supports_in_person' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * The name is stored without surrounding whitespace; name_key follows it.
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): array => [
                'name' => self::trimName($value),
                'name_key' => self::nameKey($value),
            ],
        );
    }

    /**
     * The name without leading or trailing whitespace (Unicode aware).
     */
    public static function trimName(string $name): string
    {
        return (string) preg_replace('/^'.self::WHITESPACE.'+|'.self::WHITESPACE.'+$/u', '', $name);
    }

    /**
     * The form two names share when they differ only in letter case or spacing
     * (SVC-DEC-02): trimmed, inner whitespace runs collapsed to one space, lowercased.
     * Diacritics and letter variants are kept, so different names stay different.
     */
    public static function normalizeName(string $name): string
    {
        $collapsed = (string) preg_replace('/'.self::WHITESPACE.'+/u', ' ', self::trimName($name));

        return mb_strtolower($collapsed, 'UTF-8');
    }

    /**
     * The uniqueness key of a name: SHA-256 hex of its normalised form. The only
     * place name_key is computed, for validation, business logic, seeding and tests.
     */
    public static function nameKey(string $name): string
    {
        return hash('sha256', self::normalizeName($name));
    }

    /**
     * Service providers eligible for this service.
     *
     * @return BelongsToMany<ServiceProvider, $this>
     */
    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(ServiceProvider::class, 'service_eligibilities')->withPivot('id', 'created_at');
    }

    /**
     * Active services in display order (SVC-BR-21: ties by creation time, then id).
     *
     * @param  Builder<Service>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true)->ordered();
    }

    /**
     * Display order, deterministic on ties.
     *
     * @param  Builder<Service>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('created_at')->orderBy('id');
    }
}
