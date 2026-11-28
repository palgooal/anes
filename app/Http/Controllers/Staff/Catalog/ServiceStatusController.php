<?php

namespace App\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\Catalog\DeactivateServiceRequest;
use App\Models\Service;
use App\Services\Catalog\ServiceManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Activating and deactivating a service (SVC-FR-30 and 31).
 */
class ServiceStatusController extends Controller
{
    use HandlesCatalogRefusals;

    public function __construct(private readonly ServiceManager $services) {}

    public function activate(Request $request, Service $service): RedirectResponse
    {
        return $this->attempt(function () use ($request, $service) {
            $this->services->activate($request->user(), $service);

            return back()->with('status', "فُعّلت الخدمة «{$service->name}». لا تُعد قابلة للحجز قبل مرحلة الحجز.");
        });
    }

    public function deactivate(DeactivateServiceRequest $request, Service $service): RedirectResponse
    {
        return $this->attempt(function () use ($request, $service) {
            $this->services->deactivate($request->user(), $service, $request->validated('reason'));

            return back()->with('status', "أُوقفت الخدمة «{$service->name}».");
        });
    }
}
