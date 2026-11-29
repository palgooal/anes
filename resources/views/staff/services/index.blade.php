@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $filters = ['' => 'الكل', 'active' => 'المفعّلة', 'inactive' => 'الموقوفة'];
    // Moving is offered on the full list only: the order is one list for all services.
    $canMove = $status === '';
@endphp

<x-staff-layout title="الخدمات ومقدمو الخدمة" subtitle="الخدمات القابلة للحجز، وترتيب عرضها، ومن يقدّمها" active="svc">
  <x-slot:actions>
    <a class="btn btn-p" href="{{ route('staff.services.create') }}">إضافة خدمة</a>
  </x-slot:actions>

  @include('staff.services._nav', ['current' => 'services'])
  @include('staff.services._errors')
  @error('direction')
    <p class="note" role="alert">{{ $message }}</p>
  @enderror

  <p class="info">الخدمة المفعّلة تظهر للمستفيدين حين تُربط القنوات بها، ولا تعني أن الحجز عليها متاح الآن.</p>

  <section class="grid gap-3" aria-labelledby="services-title">
    <h2 id="services-title" class="sr-only">قائمة الخدمات</h2>
    <nav class="filter-links" aria-label="تصفية حسب الحالة">
      @foreach ($filters as $key => $label)
        <a href="{{ route('staff.services.index', array_filter(['status' => $key])) }}" @class(['on' => $status === $key]) @if ($status === $key) aria-current="page" @endif>
          {{ $label }} <b>{{ $toArabic($counts[$key]) }}</b>
        </a>
      @endforeach
    </nav>

    <div class="list">
      @forelse ($services as $service)
        <article class="item" style="--c: {{ $service->is_active ? 'var(--ok)' : 'var(--line)' }}" aria-labelledby="s{{ $service->id }}" data-service="{{ $service->id }}">
          <div class="date" aria-label="الترتيب {{ $toArabic($service->sort_order) }}"><b>{{ $toArabic($service->sort_order) }}</b><span>الترتيب</span></div>
          <div class="grid gap-1">
            <div class="sec-h">
              <h4 id="s{{ $service->id }}"><a href="{{ route('staff.services.show', $service) }}">{{ $service->name }}</a></h4>
              <span @class(['pill', 'ok' => $service->is_active, 'wait' => ! $service->is_active])>{{ $service->is_active ? 'مفعّلة' : 'موقوفة' }}</span>
            </div>
            <p>
              {{ $toArabic($service->duration_minutes) }} دقيقة
              · {{ collect(['عن بُعد' => $service->supports_remote, 'حضوري' => $service->supports_in_person])->filter()->keys()->implode(' و') }}
              · مقدمو الخدمة: {{ $toArabic($service->providers_count) }}
            </p>
          </div>

          <div class="acts">
            <a class="btn btn-g btn-s" href="{{ route('staff.services.show', $service) }}">التفاصيل</a>
            <a class="btn btn-g btn-s" href="{{ route('staff.services.edit', $service) }}">تعديل</a>
            @if ($canMove)
              <form method="POST" action="{{ route('staff.services.move', $service) }}">
                @csrf
                <input type="hidden" name="direction" value="up">
                <button class="btn btn-g btn-s" type="submit" @disabled($loop->first) aria-label="انقل «{{ $service->name }}» إلى أعلى">↑ أعلى</button>
              </form>
              <form method="POST" action="{{ route('staff.services.move', $service) }}">
                @csrf
                <input type="hidden" name="direction" value="down">
                <button class="btn btn-g btn-s" type="submit" @disabled($loop->last) aria-label="انقل «{{ $service->name }}» إلى أسفل">↓ أسفل</button>
              </form>
            @endif
          </div>
        </article>
      @empty
        <div class="empty grid justify-items-center gap-2.5">
          @if ($status === '')
            <p>لا توجد خدمات بعد. تُضاف خدمات الإطلاق بعد اعتماد الجمعية.</p>
            <a class="btn btn-p btn-s" href="{{ route('staff.services.create') }}">إضافة خدمة</a>
          @else
            <p>لا توجد خدمات في هذه القائمة.</p>
          @endif
        </div>
      @endforelse
    </div>
  </section>
</x-staff-layout>
