{{-- B4 TEMPORARY placeholder (ANIS-SERVICES-003): minimum content for the read routes and their tests. Replaced by the final screens in B5; not a design. --}}
<x-staff-layout title="إنشاء ملف مقدم خدمة" active="svc">
  @include('staff.services._errors')
  @foreach ($accounts as $account)
    <p data-account="{{ $account->id }}">{{ $account->name }}</p>
  @endforeach
</x-staff-layout>
