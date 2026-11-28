{{-- B4 TEMPORARY placeholder (ANIS-SERVICES-003): minimum content for the read routes and their tests. Replaced by the final screens in B5; not a design. --}}
<x-staff-layout title="الخدمة" active="svc">
  @include('staff.services._errors')
  <h2>{{ $service->name }}</h2>
  <p>{{ $service->description }}</p>
  <p>{{ $service->duration_minutes }} — {{ $service->is_active ? 'مفعّلة' : 'موقوفة' }}</p>
  @foreach ($providers as $profile)
    <p data-linked="{{ $profile->id }}">{{ $profile->user->name }} — {{ $profile->specialization }}</p>
  @endforeach
  @foreach ($linkable as $profile)
    <p data-linkable="{{ $profile->id }}">{{ $profile->user->name }}</p>
  @endforeach
</x-staff-layout>
