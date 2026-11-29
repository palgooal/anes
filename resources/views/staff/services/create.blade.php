<x-staff-layout title="إضافة خدمة" subtitle="تُضاف الخدمة موقوفة، وتُفعَّل لاحقًا" active="svc">
  @include('staff.services._nav', ['current' => 'services'])
  @include('staff.services._errors')

  <form method="POST" action="{{ route('staff.services.store') }}" class="card grid max-w-[680px] gap-3.5" novalidate aria-labelledby="form-title">
    @csrf
    <h2 id="form-title" class="text-[1.15rem]">بيانات الخدمة</h2>
    <p class="info">تُضاف الخدمة موقوفة في آخر الترتيب. لا تُدخل خدمات الإطلاق قبل اعتماد الجمعية.</p>

    @include('staff.services._form', ['service' => null])

    <div class="flex flex-wrap gap-2">
      <button class="btn btn-p" type="submit">أضف الخدمة</button>
      <a class="btn btn-g" href="{{ route('staff.services.index') }}">إلغاء</a>
    </div>
  </form>
</x-staff-layout>
