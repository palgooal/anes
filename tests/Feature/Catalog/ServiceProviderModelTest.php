<?php

namespace Tests\Feature\Catalog;

use App\AccountStatus;
use App\Models\ServiceProvider;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * Service provider profile model: relation to the account, mass assignment, and
 * the display-only assignability that follows the account status and role.
 */
class ServiceProviderModelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_profile_belongs_to_one_account(): void
    {
        $profile = ServiceProvider::factory()->create();

        $this->assertTrue($profile->user->serviceProvider->is($profile));
        $this->assertNull(User::factory()->create()->serviceProvider);
    }

    public function test_the_account_cannot_be_mass_assigned(): void
    {
        $profile = new ServiceProvider(['user_id' => 123, 'specialization' => 'فقه المريض']);

        $this->assertNull($profile->user_id);
        $this->assertSame('فقه المريض', $profile->specialization);
    }

    public function test_assignability_follows_the_account_status_and_role(): void
    {
        $this->assertTrue($this->profile(User::factory()->create())->isAssignable());
        $this->assertTrue($this->profile(User::factory()->role(UserRole::Fiqh)->create())->isAssignable());
        $this->assertFalse($this->profile(User::factory()->suspended()->create())->isAssignable());
        $this->assertFalse($this->profile(User::factory()->pending()->create())->isAssignable());
        $this->assertFalse($this->profile(User::factory()->role(UserRole::Medical)->create())->isAssignable());
        $this->assertFalse($this->profile(User::factory()->role(UserRole::Legal)->create())->isAssignable());
    }

    public function test_suspending_the_account_keeps_the_profile(): void
    {
        $profile = ServiceProvider::factory()->create();

        $profile->user->update(['status' => AccountStatus::Suspended]);

        $this->assertModelExists($profile);
        $this->assertFalse($profile->fresh()->isAssignable());
    }

    private function profile(User $user): ServiceProvider
    {
        return ServiceProvider::factory()->for($user)->create();
    }
}
