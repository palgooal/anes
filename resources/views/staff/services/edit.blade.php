<x-staff-layout title="تعديل الخدمة" :subtitle="$service->name" active="svc">
  @include('staff.services._nav', ['current' => 'services'])
  @include('staff.services._errors')

  <form method="POST" action="{{ route('staff.services.update', $service) }}" class="card grid max-w-[680px] gap-3.5" novalidate aria-labelledby="form-title">
    @csrf @method('PUT')
    <h2 id="form-title" class="text-[1.15rem]">بيانات الخدمة</h2>
    <p class="info">تعديل المدة أو طرق التقديم يسري على الحجوزات اللاحقة فقط. حالة التفعيل لا تتغير من هنا.</p>

    @include('staff.services._form', ['service' => $service])

    <div class="flex flex-wrap gap-2">
      <button class="btn btn-p" type="submit">احفظ التعديلات</button>
      <a class="btn btn-g" href="{{ route('staff.services.show', $service) }}">إلغاء</a>
    </div>
  </form>
</x-staff-layout>
