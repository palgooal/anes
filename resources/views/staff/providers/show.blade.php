{{-- B4 TEMPORARY placeholder (ANIS-SERVICES-003): minimum content for the read routes and their tests. Replaced by the final screens in B5; not a design. --}}
<x-staff-layout title="ملف مقدم الخدمة" active="svc">
  @include('staff.services._errors')
  <h2>{{ $profile->user->name }}</h2>
  <p>{{ $profile->specialization }} — {{ $profile->isAssignable() ? 'مؤهل' : 'غير مؤهل للإسناد' }}</p>
  @foreach ($services as $service)
    <p data-linked="{{ $service->id }}">{{ $service->name }}</p>
  @endforeach
  @foreach ($available as $service)
    <p data-available="{{ $service->id }}">{{ $service->name }}</p>
  @endforeach
</x-staff-layout>
