<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Service;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SEC-02B: the public site is introductory content and requests through WhatsApp. The
 * prototype screens are gone (REQ-AUTH-39), nothing invents dates, seats or people
 * (SEC-02-D6, D7), and only the approved catalogue can be booked (SEC-02-D8, SVC-FR-93).
 */
class HomeControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** The prototype's screens, its account data and its invented people. */
    private const REMOVED = ['data-view="register"', 'data-view="provider-auth"', 'data-view="provider"', 'data-view="admin-login"', 'data-view="admin"',
        'data-view="record"', 'data-view="spcustom"', 'type="password"', 'demo-btn', 'نفاذ', 'نسخة عرض', 'استعراض تجريبي', 'LT-2026', 'سجلي'];

    private const PEOPLE = ['البقمي', 'القرشي', 'الشهري', 'الحارثي', 'الحربي', 'العمري', 'السبيعي', 'الغامدي', 'القحطاني', 'العتيبي', 'الدوسري'];

    /** Words that announced a date, a seat count or a successful action the site never performed. */
    private const INVENTED = ['المقاعد المتبقية', 'اكتملت المقاعد', 'مقعداً', 'بقلم وتقديم', 'تم الاشتراك', 'تم استلام', 'أُرسلت إجاباتك', 'تم الحجز مع', 'خلال ساعة'];

    private const SECTIONS = ['spiritual-support', 'tadabbur', 'ruqya', 'zad', 'loss', 'fiqh', 'wills'];

    /** @return array<string, array{0: string}> */
    public static function publicSources(): array
    {
        return ['page' => ['resources/views/home.blade.php'], 'script' => ['resources/js/site.js'], 'built script' => ['built']];
    }

    private function source(string $path): string
    {
        if ($path !== 'built') {
            return (string) file_get_contents(base_path($path));
        }

        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);

        return (string) file_get_contents(public_path('build/'.$manifest['resources/js/site.js']['file']));
    }

    #[DataProvider('publicSources')]
    public function test_the_prototype_screens_people_and_invented_slots_are_gone(string $path): void
    {
        $text = $this->source($path);

        foreach ([...self::REMOVED, ...self::PEOPLE, ...self::INVENTED] as $removed) {
            $this->assertStringNotContainsString($removed, $text, $removed);
        }
    }

    #[DataProvider('publicSources')]
    public function test_the_script_keeps_no_prototype_logic(string $path): void
    {
        $script = $this->source($path);

        foreach (['renderProvider', 'renderAdmin', 'renderRecord', 'demoLogin', 'PATIENTS', 'PROVIDERS', 'addBooking', 'nafath', 'seats:', 'DAYS[', 'localStorage'] as $removed) {
            $this->assertStringNotContainsString($removed, $script, $removed);
        }
    }

    public function test_the_page_has_the_seven_sections_and_only_the_booking_forms(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        preg_match_all('/data-view="([\w-]+)"/', $html, $views);
        $this->assertSame(['home', 'spiritual', 'spiritual-support', 'tadabbur', 'ruqya', 'zad', 'fiqh', 'wills', 'loss'], $views[1]);

        foreach (self::SECTIONS as $section) {
            $this->assertStringContainsString("href=\"#{$section}\"", $html);
        }

        preg_match_all('/<form\b[^>]*id="([\w-]+)"/', $html, $forms);
        $this->assertSame(['m-slot-form', 'm-form', 'm-code-form'], $forms[1]);
    }

    public function test_requests_go_to_whatsapp_and_sign_in_to_the_real_pages(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="wa-number" content="'.config('services.whatsapp.number').'">', $html);
        $this->assertGreaterThanOrEqual(10, substr_count($html, 'data-wa="'));
        $this->assertStringContainsString('href="'.route('login').'"', $html);
        $this->assertStringContainsString('href="'.route('staff.login').'"', $html);
        // Outside the catalogue, a section asks over WhatsApp: it never offers its own booking.
        $this->assertStringNotContainsString('data-sp-book', $html);
        $this->assertStringNotContainsString('احجز جلسة</button>', $html);
    }

    public function test_only_the_approved_catalogue_is_offered_for_booking(): void
    {
        Service::factory()->active()->create(['name' => 'خدمة معتمدة']);
        Service::factory()->create(['name' => 'خدمة غير مفعلة', 'is_active' => false]);

        $services = $this->get(route('home'))->assertOk()->viewData('booking')['services'];

        $this->assertSame(['خدمة معتمدة'], array_column($services, 'name'));
    }
}
