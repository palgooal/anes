<x-staff-layout title="التوافر" subtitle="أوقات مقدمي الخدمة" active="svc">
  @include('staff.services._nav', ['current' => 'availability'])
  @include('staff.availability._errors')

  <p class="info">التوافر يحدد الأوقات التي يمكن أن تُعرض فيها مواعيد. لا يعني وجود حجوزات، ولا يضمن إمكانية الحجز.</p>

  <div class="list">
    @forelse ($profiles as $profile)
      <article class="item" aria-labelledby="p{{ $profile->id }}">
        <div class="col-span-full sec-h">
          <h4 id="p{{ $profile->id }}"><a href="{{ route('staff.availability.show', $profile) }}">{{ $profile->user->name }}</a></h4>
          <span class="pill">{{ $ruleCounts[$profile->id] ?? 0 }} فترة أسبوعية سارية</span>
        </div>
        <p class="small muted col-span-full">{{ $profile->specialization }}</p>
      </article>
    @empty
      <p class="empty">لا توجد ملفات مقدمي خدمة بعد. أنشئها من «مقدمو الخدمة».</p>
    @endforelse
  </div>
</x-staff-layout>
