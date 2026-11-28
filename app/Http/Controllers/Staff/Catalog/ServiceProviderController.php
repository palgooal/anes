<?php

namespace App\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\Catalog\StoreServiceProviderRequest;
use App\Http\Requests\Staff\Catalog\UpdateServiceProviderRequest;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Catalog\ProviderManager;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Administration: service provider profiles (ANIS-SERVICES-001 9). Writes go
 * through ProviderManager. There is no delete route.
 */
class ServiceProviderController extends Controller
{
    use HandlesCatalogRefusals;

    public function __construct(private readonly ProviderManager $providers) {}

    public function index(): View
    {
        $profiles = ServiceProvider::query()->with('user')->withCount('services')->orderBy('id')->get();

        return view('staff.providers.index', ['profiles' => $profiles]);
    }

    public function create(): View
    {
        // Accounts that can get a profile now: active, allowed role, no profile yet.
        $accounts = User::query()
            ->where('status', 'active')
            ->whereIn('role', $this->allowedRoles())
            ->whereDoesntHave('serviceProvider')
            ->orderBy('name')
            ->get();

        return view('staff.providers.create', ['accounts' => $accounts]);
    }

    public function store(StoreServiceProviderRequest $request): RedirectResponse
    {
        return $this->attempt(function () use ($request) {
            $account = User::query()->findOrFail($request->validated('user_id'));
            $profile = $this->providers->createProfile($request->user(), $account, $request->validated('specialization'));

            return redirect()->route('staff.providers.show', $profile)->with('status', "أُنشئ ملف مقدم الخدمة لـ {$account->name}. لم تُمنح أي أهلية بعد.");
        });
    }

    public function show(ServiceProvider $provider): View
    {
        $provider->load('user');
        $services = $provider->services()->ordered()->get();
        $available = Service::query()->whereNotIn('id', $services->modelKeys())->ordered()->get();

        return view('staff.providers.show', ['profile' => $provider, 'services' => $services, 'available' => $available]);
    }

    public function update(UpdateServiceProviderRequest $request, ServiceProvider $provider): RedirectResponse
    {
        return $this->attempt(function () use ($request, $provider) {
            $updated = $this->providers->updateSpecialization($request->user(), $provider, $request->validated('specialization'));

            return redirect()->route('staff.providers.show', $updated)->with('status', $updated->wasChanged() ? 'حُفظ التخصص.' : 'لم يتغير التخصص.');
        });
    }

    /**
     * @return list<string>
     */
    private function allowedRoles(): array
    {
        return array_values(array_map(
            fn (UserRole $role) => $role->value,
            array_filter(UserRole::cases(), fn (UserRole $role) => $role->canProvideServices()),
        ));
    }
}
