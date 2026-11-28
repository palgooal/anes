{{-- B4 TEMPORARY placeholder (ANIS-SERVICES-003): minimum content for the read routes and their tests. Replaced by the final screens in B5; not a design. --}}
<x-staff-layout title="تعديل خدمة" active="svc">
  @include('staff.services._errors')
  <p>{{ $service->name }}</p>
  <p>الحضوري: {{ $inPersonEnabled ? 'متاح' : 'بانتظار اعتماد الجمعية' }}</p>
</x-staff-layout>
