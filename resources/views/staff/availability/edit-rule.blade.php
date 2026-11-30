<x-staff-layout title="تعديل فترة أسبوعية" :subtitle="$rule->provider->user->name" active="svc">
  @include('staff.services._nav', ['current' => 'availability'])
  @include('staff.availability._errors')

  <form method="POST" action="{{ route('staff.availability.rules.update', $rule) }}" class="card grid max-w-[680px] gap-3.5" novalidate aria-labelledby="form-title">
    @csrf @method('PUT')
    <h2 id="form-title" class="text-[1.15rem]">الفترة</h2>
    @include('staff.availability._rule-fields', ['rule' => $rule])
    <div class="flex flex-wrap gap-2">
      <button class="btn btn-p" type="submit">احفظ</button>
      <a class="btn btn-g" href="{{ route('staff.availability.show', $rule->service_provider_id) }}">إلغاء</a>
    </div>
  </form>
</x-staff-layout>
