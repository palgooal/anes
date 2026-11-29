<?php

namespace App\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\Catalog\StoreServiceRequest;
use App\Http\Requests\Staff\Catalog\UpdateServiceRequest;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\Catalog\ServiceManager;
use App\Services\Catalog\ServiceRules;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Administration: the service list, creating, viewing and editing a service
 * (ANIS-SERVICES-001 3 and 4). Writes go through ServiceManager; nothing here
 * changes data, runs a transaction or records an audit entry itself.
 */
class ServiceController extends Controller
{
    use HandlesCatalogRefusals;

    public function __construct(private readonly ServiceManager $services) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $status = in_array($status, ['active', 'inactive'], true) ? $status : '';

        $services = Service::query()
            ->withCount('providers')
            ->when($status !== '', fn ($query) => $query->where('is_active', $status === 'active'))
            ->ordered()
            ->get();

        $active = Service::query()->where('is_active', true)->count();
        $total = Service::query()->count();

        return view('staff.services.index', [
            'services' => $services,
            'status' => $status,
            'counts' => ['' => $total, 'active' => $active, 'inactive' => $total - $active],
        ]);
    }

    public function create(): View
    {
        return view('staff.services.create', ['inPersonEnabled' => ServiceRules::inPersonEnabled()]);
    }

    public function store(StoreServiceRequest $request): RedirectResponse
    {
        return $this->attempt(function () use ($request) {
            $service = $this->services->create($request->user(), $request->serviceData());

            return redirect()->route('staff.services.show', $service)->with('status', "أُضيفت الخدمة «{$service->name}» موقوفة. فعّلها حين تعتمدها الجمعية.");
        });
    }

    public function show(Service $service): View
    {
        $linked = $service->providers()->with('user')->get();

        // SVC-FR-63: only profiles that can be linked now.
        $linkable = ServiceProvider::query()
            ->with('user')
            ->whereNotIn('id', $linked->modelKeys())
            ->whereHas('user', fn ($query) => $query->where('status', 'active')->whereIn('role', array_values(array_map(
                fn (UserRole $role) => $role->value,
                array_filter(UserRole::cases(), fn (UserRole $role) => $role->canProvideServices()),
            ))))
            ->get();

        return view('staff.services.show', ['service' => $service, 'providers' => $linked, 'linkable' => $linkable]);
    }

    public function edit(Service $service): View
    {
        return view('staff.services.edit', ['service' => $service, 'inPersonEnabled' => ServiceRules::inPersonEnabled()]);
    }

    public function update(UpdateServiceRequest $request, Service $service): RedirectResponse
    {
        return $this->attempt(function () use ($request, $service) {
            $updated = $this->services->update($request->user(), $service, $request->serviceData());

            return redirect()->route('staff.services.show', $updated)->with('status', $updated->wasChanged()
                ? 'حُفظت التعديلات. تسري المدة وطرق التقديم على الحجوزات اللاحقة فقط.'
                : 'لم تتغير بيانات الخدمة.');
        });
    }
}
