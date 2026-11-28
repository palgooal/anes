<?php

namespace Tests\Feature\Catalog;

use App\Models\Service;
use App\Models\ServiceProvider;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The Service model: name normalisation and key (REV-TD-03), defaults, casts,
 * mass-assignment protection, relations and the ordering scopes.
 */
class ServiceModelTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sameNames(): array
    {
        return [
            'letter case' => ['Spiritual Support', 'spiritual support'],
            'surrounding spaces' => ['دعم روحي', '  دعم روحي  '],
            'inner space runs' => ['دعم روحي', "دعم \t  روحي"],
            'no-break space' => ['دعم روحي', "دعم\u{00A0}روحي"],
            'zero-width space at the edges' => ['دعم روحي', "\u{200B}دعم روحي\u{FEFF}"],
            'Arabic with Latin case' => ['جلسة Tadabbur', 'جلسة TADABBUR'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function differentNames(): array
    {
        return [
            'alef with hamza' => ['أمل', 'امل'],
            'alef maqsura' => ['مأوى', 'مأوي'],
            'taa marbuta' => ['جلسة', 'جلسه'],
            'diacritics' => ['دُعاء', 'دعاء'],
            'word boundary' => ['دعم روحي', 'دعمروحي'],
            'different words' => ['الدعم الروحي', 'الدعم الفقهي'],
        ];
    }

    #[DataProvider('sameNames')]
    public function test_names_differing_only_in_case_or_spacing_share_a_key(string $first, string $second): void
    {
        $this->assertSame(Service::nameKey($first), Service::nameKey($second));
    }

    #[DataProvider('differentNames')]
    public function test_different_names_keep_different_keys(string $first, string $second): void
    {
        $this->assertNotSame(Service::nameKey($first), Service::nameKey($second));
    }

    public function test_the_key_is_the_sha256_of_the_normalised_name(): void
    {
        $this->assertSame('spiritual support', Service::normalizeName("  Spiritual \u{00A0} SUPPORT "));
        $this->assertSame(hash('sha256', 'spiritual support'), Service::nameKey("  Spiritual \u{00A0} SUPPORT "));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', Service::nameKey('خدمة'));
    }

    public function test_the_key_length_is_fixed_whatever_the_name(): void
    {
        // U+0130 lowercases to two code points: the key stays 64 characters.
        $this->assertSame(64, strlen(Service::nameKey(str_repeat('İ', 150))));
        $this->assertSame(64, strlen(Service::nameKey(str_repeat('خ', 150))));
    }

    public function test_the_stored_name_is_trimmed_and_keeps_its_inner_spacing(): void
    {
        $service = Service::factory()->create(['name' => "  دعم  روحي\u{200B} "]);

        $this->assertSame('دعم  روحي', $service->fresh()->name);
        $this->assertSame(Service::nameKey('دعم روحي'), $service->fresh()->name_key);
    }

    public function test_the_key_follows_every_name_change(): void
    {
        $service = Service::factory()->create(['name' => 'الاسم الأول']);

        $service->update(['name' => 'الاسم الثاني']);

        $this->assertSame(Service::nameKey('الاسم الثاني'), $service->fresh()->name_key);
    }

    public function test_operational_fields_are_not_mass_assignable(): void
    {
        $service = new Service([
            'name' => 'خدمة',
            'description' => 'وصف الخدمة للاختبار.',
            'duration_minutes' => 30,
            'is_active' => true,
            'sort_order' => 99,
            'name_key' => str_repeat('0', 64),
        ]);

        $this->assertFalse($service->is_active);
        $this->assertNull($service->sort_order);
        $this->assertSame(Service::nameKey('خدمة'), $service->name_key);

        $service->forceFill(['sort_order' => 1])->save();
        $service->update(['is_active' => true, 'sort_order' => 7, 'name_key' => str_repeat('1', 64)]);

        $fresh = $service->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertSame(1, $fresh->sort_order);
        $this->assertSame(Service::nameKey('خدمة'), $fresh->name_key);
    }

    public function test_new_services_default_to_inactive_and_remote_only(): void
    {
        $service = new Service;

        $this->assertFalse($service->is_active);
        $this->assertTrue($service->supports_remote);
        $this->assertFalse($service->supports_in_person);

        DB::table('services')->insert([
            'name' => 'إدخال مباشر',
            'name_key' => Service::nameKey('إدخال مباشر'),
            'description' => 'وصف للاختبار فقط.',
            'duration_minutes' => 30,
            'sort_order' => 1,
        ]);

        $row = Service::query()->sole();
        $this->assertFalse($row->is_active);
        $this->assertTrue($row->supports_remote);
        $this->assertFalse($row->supports_in_person);
    }

    public function test_attributes_are_cast(): void
    {
        $service = Service::factory()->active()->create(['duration_minutes' => '60'])->fresh();

        $this->assertSame(60, $service->duration_minutes);
        $this->assertTrue($service->is_active);
        $this->assertIsInt($service->sort_order);
        $this->assertIsBool($service->supports_remote);
    }

    public function test_the_active_scope_returns_active_services_in_a_deterministic_order(): void
    {
        $third = Service::factory()->active()->create();
        $first = Service::factory()->active()->create();
        $inactive = Service::factory()->create();
        $second = Service::factory()->active()->create();

        $this->forceOrder($third, 5);
        $this->forceOrder($first, 1);
        $this->forceOrder($inactive, 2);
        $this->forceOrder($second, 5);

        // Equal sort_order and creation time: the lower id comes first.
        $this->assertSame([$first->id, $third->id, $second->id], Service::query()->active()->pluck('id')->all());
        $this->assertSame([$first->id, $inactive->id, $third->id, $second->id], Service::query()->ordered()->pluck('id')->all());
    }

    public function test_services_and_providers_are_related_through_eligibility_links(): void
    {
        $service = Service::factory()->create();
        $profile = ServiceProvider::factory()->create();

        $service->providers()->attach($profile);

        $this->assertTrue($profile->services->first()->is($service));
        $this->assertTrue($service->providers->first()->is($profile));
        $this->assertNotNull($service->providers->first()->pivot->created_at);
    }

    private function forceOrder(Service $service, int $order): void
    {
        DB::table('services')->where('id', $service->id)->update(['sort_order' => $order, 'created_at' => '2026-11-28 10:00:00']);
    }
}
