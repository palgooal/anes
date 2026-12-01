<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Database\Seeders\DemoDataSeeder;
use FilesystemIterator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * SEC-01 (REQ-AUTH-39): nothing a browser receives carries demo credentials or decides
 * a login. The exposed passwords are known here by their SHA-256 only.
 */
class PublicCredentialsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const EXPOSED = [
        '0ead2060b65992dca4769af601a1b3a35ef38cfad2c2c465bb160ea764157c5d',
        '1688ecc23ca57caec97405c2188579bceb3510a81253f162dff45b2c43c73b78',
    ];

    /** @return array<string, array{0: string}> every source and built file browsers receive */
    public static function publicFiles(): array
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 2));
        $files = [...glob("{$root}/resources/js/*.js"), ...glob("{$root}/public/build/assets/*"), "{$root}/public/build/manifest.json"];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/resources/views", FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname();
        }

        $names = array_map(fn (string $file) => substr(str_replace('\\', '/', $file), strlen($root) + 1), $files);

        return array_combine($names, array_map(fn (string $name) => [$name], $names));
    }

    private function assertClean(string $text): void
    {
        preg_match_all('/[A-Za-z0-9!@#$%^&*._-]{4,64}/', $text, $tokens);
        $hits = array_filter(array_unique($tokens[0]), fn ($token) => in_array(hash('sha256', $token), self::EXPOSED, true));
        $this->assertCount(0, $hits, 'An exposed demo password is present.');
        $this->assertSame(0, preg_match('/@(?:demo\.sa|latif\.demo|anis-demo\.test|example\.sa)\b/i', $text), 'A demo account address is present.');
        $this->assertSame(0, preg_match('/<input\b(?=[^>]*type=["\']password["\'])(?=[^>]*\bvalue=["\'][^"\'])/i', $text), 'A password field is filled in.');
        $this->assertSame(0, preg_match('/[{,(;\s](?:pass|password|pwd)\s*[:=]\s*(["\'`])[^"\'`\s]+\1/i', $text), 'A password literal is present.');
    }

    #[DataProvider('publicFiles')]
    public function test_public_files_hold_no_demo_credentials(string $file): void
    {
        $this->assertClean((string) file_get_contents(base_path($file)));
    }

    public function test_the_detection_recognises_what_it_forbids(): void
    {
        $this->assertContains(hash('sha256', DemoDataSeeder::PASSWORD), self::EXPOSED);

        $forbidden = ['value '.DemoDataSeeder::PASSWORD, 'someone@demo.sa', '<input id="p" type="password" value="x1">', "a={pass:'abcd'}", "a={pass:'1'}", ' password = "abcd"', 'a={pass:`abcd`}'];

        foreach ($forbidden as $i => $text) {
            try {
                $this->assertClean($text);
            } catch (AssertionFailedError) {
                continue;
            }

            $this->fail("The forbidden case {$i} was not detected.");
        }
    }

    public function test_the_html_visitors_and_signed_in_users_receive_is_clean(): void
    {
        foreach (['home', 'login', 'staff.login', 'staff.join', 'password.request'] as $route) {
            $this->assertClean($this->get(route($route))->assertOk()->getContent());
        }

        $guide = User::factory()->role(UserRole::Guide)->create(['email' => 'someone@example.test']);
        $this->assertClean($this->actingAs($guide)->get(route('staff.dashboard'))->assertOk()->getContent());
        $this->assertClean($this->actingAs(User::factory()->patient()->create())->get(route('portal'))->assertOk()->getContent());
    }

    /** @return array<string, array{0: string}> */
    public static function scripts(): array
    {
        return array_filter(self::publicFiles(), fn (array $file) => preg_match('#/(?:site|dashboard)[^/]*\.js$#', $file[0]) === 1);
    }

    #[DataProvider('scripts')]
    public function test_no_script_decides_a_login_or_enters_a_staff_area(string $file): void
    {
        $text = (string) file_get_contents(base_path($file));
        $this->assertSame(0, preg_match('/\.pass\b|\bproviderLogin\b|\badminLogin\b|\blform\b|pvdemo|mgrdemo|(?<!\w)al-demo/', $text));

        // The browser's admin and provider states are only ever cleared.
        preg_match_all('/\.(?:admin|provider)\s*=(?!=)\s*([^;,)}]+)/', $text, $values);
        $set = array_filter($values[1], fn (string $value) => preg_match('/^(?:null|[\w$.]+\s*=|function\(|\(?\)?=>)/', trim($value)) !== 1);
        $this->assertSame([], array_values($set));
    }

    public function test_the_manifest_names_exactly_the_files_of_the_current_build(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $named = array_map(fn (array $entry) => basename($entry['file']), array_values($manifest));
        $this->assertEqualsCanonicalizing($named, array_map(basename(...), glob(public_path('build/assets/*'))));
    }

    public function test_the_real_staff_login_still_decides_on_the_server_and_needs_the_second_factor(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $user = User::factory()->admin()->create(['email' => 'someone@example.test', 'password' => 'a-Different-1-password']);

        foreach ([$user->email, 'unknown@example.test'] as $email) {
            $this->from(route('staff.login'))->post(route('staff.login'), ['email' => $email, 'password' => DemoDataSeeder::PASSWORD])
                ->assertRedirect(route('staff.login'))->assertSessionHasErrors('credentials');
        }

        $this->post(route('staff.login'), ['email' => $user->email, 'password' => 'a-Different-1-password'])->assertRedirect(route('staff.verify'));
        $this->assertGuest();
        $this->get(route('staff.dashboard'))->assertRedirect(route('staff.login'));
    }
}
