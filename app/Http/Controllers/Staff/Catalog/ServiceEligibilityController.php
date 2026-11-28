<?php

namespace App\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\Catalog\GrantEligibilityRequest;
use App\Http\Requests\Staff\Catalog\RevokeEligibilityRequest;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\Catalog\ProviderManager;
use Illuminate\Http\RedirectResponse;

/**
 * Granting and removing eligibility (SVC-FR-60 and 61), from the service page or
 * the provider page: both go back to where the request came from.
 */
class ServiceEligibilityController extends Controller
{
    use HandlesCatalogRefusals;

    public function __construct(private readonly ProviderManager $providers) {}

    public function store(GrantEligibilityRequest $request): RedirectResponse
    {
        return $this->attempt(function () use ($request) {
            $service = Service::query()->findOrFail($request->validated('service_id'));
            $profile = ServiceProvider::query()->findOrFail($request->validated('service_provider_id'));

            $this->providers->grant($request->user(), $service, $profile);

            return back()->with('status', "رُبط مقدم الخدمة بالخدمة «{$service->name}». الربط لا يعني إسنادًا ولا قابلية للحجز.");
        });
    }

    public function destroy(RevokeEligibilityRequest $request, Service $service, ServiceProvider $provider): RedirectResponse
    {
        return $this->attempt(function () use ($request, $service, $provider) {
            $this->providers->revoke($request->user(), $service, $provider, $request->validated('reason'));

            return back()->with('status', "أُزيل مقدم الخدمة من الخدمة «{$service->name}».");
        });
    }
}
