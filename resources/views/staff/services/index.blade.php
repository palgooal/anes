{{-- B4 TEMPORARY placeholder (ANIS-SERVICES-003): minimum content for the read routes and their tests. Replaced by the final screens in B5; not a design. --}}
<x-staff-layout title="الخدمات" active="svc">
  @include('staff.services._errors')
  @forelse ($services as $service)
    <p data-service="{{ $service->id }}">{{ $service->sort_order }}. {{ $service->name }} — {{ $service->is_active ? 'مفعّلة' : 'موقوفة' }} — {{ $service->providers_count }}</p>
  @empty
    <p class="empty">لا توجد خدمات.</p>
  @endforelse
</x-staff-layout>
