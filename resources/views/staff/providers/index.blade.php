{{-- B4 TEMPORARY placeholder (ANIS-SERVICES-003): minimum content for the read routes and their tests. Replaced by the final screens in B5; not a design. --}}
<x-staff-layout title="مقدمو الخدمة" active="svc">
  @include('staff.services._errors')
  @forelse ($profiles as $profile)
    <p data-profile="{{ $profile->id }}">{{ $profile->user->name }} — {{ $profile->user->role->label() }} — {{ $profile->specialization }} — {{ $profile->isAssignable() ? 'مؤهل' : 'غير مؤهل للإسناد' }} — {{ $profile->services_count }}</p>
  @empty
    <p class="empty">لا توجد ملفات مقدمي خدمة.</p>
  @endforelse
</x-staff-layout>
