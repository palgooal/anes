<?php

namespace App\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\Catalog\MoveServiceRequest;
use App\Models\Service;
use App\Services\Catalog\ServiceManager;
use Illuminate\Http\RedirectResponse;

/**
 * Moving a service one place in the display order (SVC-FR-40).
 */
class ServiceOrderController extends Controller
{
    use HandlesCatalogRefusals;

    public function __construct(private readonly ServiceManager $services) {}

    public function __invoke(MoveServiceRequest $request, Service $service): RedirectResponse
    {
        return $this->attempt(function () use ($request, $service) {
            $this->services->move($request->user(), $service, $request->validated('direction'));

            return redirect()->route('staff.services.index')->with('status', 'حُدّث ترتيب الخدمات.');
        });
    }
}
