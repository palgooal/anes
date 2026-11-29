@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
@endphp

<x-staff-layout title="الخدمات ومقدمو الخدمة" subtitle="ملفات مقدمي الخدمة وروابطهم بالخدمات" active="svc">
  <x-slot:actions>
    <a class="btn btn-p" href="{{ route('staff.providers.create') }}">إنشاء ملف مقدم خدمة</a>
  </x-slot:actions>

  @include('staff.services._nav', ['current' => 'providers'])
  @include('staff.services._errors')

  <p class="info">حالة الحساب تُدار من «الفريق». «قابل للربط بخدمات» شرط أولي فقط: حساب مفعّل ودور مسموح، ولا يعني تحقق شروط الإسناد الفعلي ولا توفر موعد. الأهلية لتقديم خدمة تكون بربط صريح بها.</p>

  <section class="list" aria-label="ملفات مقدمي الخدمة">
    @forelse ($profiles as $profile)
      <article class="item" style="--c: {{ $profile->isAssignable() ? $profile->user->role->accentColor() : 'var(--line)' }}" aria-labelledby="p{{ $profile->id }}" data-profile="{{ $profile->id }}">
        <div class="col-span-full grid gap-1">
          <div class="sec-h">
            <h4 id="p{{ $profile->id }}"><a href="{{ route('staff.providers.show', $profile) }}">{{ $profile->user->name }}</a> <span class="pill">{{ $profile->user->role->label() }}</span></h4>
            <span class="tags">@include('staff.services._account', ['profile' => $profile])</span>
          </div>
          <p>{{ $profile->specialization }} · الخدمات المرتبطة: {{ $toArabic($profile->services_count) }}</p>
        </div>
        <div class="acts">
          <a class="btn btn-g btn-s" href="{{ route('staff.providers.show', $profile) }}">التفاصيل</a>
        </div>
      </article>
    @empty
      <div class="empty grid justify-items-center gap-2.5">
        <p>لا توجد ملفات مقدمي خدمة بعد.</p>
        <a class="btn btn-p btn-s" href="{{ route('staff.providers.create') }}">إنشاء ملف مقدم خدمة</a>
      </div>
    @endforelse
  </section>
</x-staff-layout>
