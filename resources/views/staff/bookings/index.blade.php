@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $kind = $demo ? ['kind' => 'demo'] : [];
    $statuses = ['' => 'كل الحالات', 'confirmed' => 'مؤكد', 'completed' => 'اكتملت الجلسة', 'no_show' => 'لم يحضر', 'cancelled' => 'ملغى', 'held' => 'حجز مؤقت ساري'];
@endphp

<x-staff-layout title="الحجوزات" subtitle="متابعة الحجوزات وإسنادها وتعديلها" active="bk">
  @include('staff.bookings._nav', ['current' => 'index', 'switch' => 'staff.bookings.index'])

  <nav class="filter-links" aria-label="تصفية سريعة">
    <a href="{{ route('staff.bookings.index', $kind) }}" @class(['on' => $needs === '']) @if ($needs === '') aria-current="true" @endif>الكل</a>
    <a href="{{ route('staff.bookings.index', $kind + ['needs' => 'assign']) }}" @class(['on' => $needs === 'assign']) @if ($needs === 'assign') aria-current="true" @endif>بانتظار الإسناد <b>{{ $toArabic($counts['assign']) }}</b></a>
    <a href="{{ route('staff.bookings.index', $kind + ['needs' => 'attention']) }}" @class(['on' => $needs === 'attention']) @if ($needs === 'attention') aria-current="true" @endif>تحتاج معالجة <b>{{ $toArabic($counts['attention']) }}</b></a>
    <a href="{{ route('staff.bookings.index', $kind + ['needs' => 'link']) }}" @class(['on' => $needs === 'link']) @if ($needs === 'link') aria-current="true" @endif>دون رابط جلسة <b>{{ $toArabic($counts['link']) }}</b></a>
  </nav>

  <div class="two items-start">
    <form method="POST" action="{{ route('staff.bookings.search') }}" class="card grid gap-2.5" role="search">
      @csrf
      <input type="hidden" name="kind" value="{{ $demo ? 'demo' : '' }}">
      <label for="q">الرقم المرجعي أو رقم الجوال كاملًا
        <span class="search">
          <input id="q" name="q" dir="ltr" maxlength="30" autocomplete="off" value="{{ $search }}">
          <button class="btn btn-p btn-s" type="submit">ابحث</button>
        </span>
      </label>
      @if ($search !== '')
        <p class="small">تظهر نتائج البحث عن <bdi>{{ $search }}</bdi>. <a href="{{ route('staff.bookings.index', $kind) }}">إلغاء البحث</a></p>
      @endif
    </form>

    <form method="GET" action="{{ route('staff.bookings.index') }}" class="card grid gap-2.5" aria-label="تصفية">
      @if ($demo)<input type="hidden" name="kind" value="demo">@endif
      @if ($needs !== '')<input type="hidden" name="needs" value="{{ $needs }}">@endif
      @if ($search !== '')<input type="hidden" name="search" value="1">@endif
      <div class="row">
        <label for="status">الحالة
          <select id="status" name="status">
            @foreach ($statuses as $value => $label)
              <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <label for="service">الخدمة
          <select id="service" name="service">
            <option value="">كل الخدمات</option>
            @foreach ($services as $option)
              <option value="{{ $option->id }}" @selected($service === $option->id)>{{ $option->name }}</option>
            @endforeach
          </select>
        </label>
        <label for="from">من تاريخ<input id="from" name="from" type="date" dir="ltr" value="{{ $from }}"></label>
        <label for="to">إلى تاريخ<input id="to" name="to" type="date" dir="ltr" value="{{ $to }}"></label>
      </div>
      <button class="btn btn-g btn-s justify-self-start" type="submit">طبّق التصفية</button>
    </form>
  </div>

  <section class="grid gap-3" aria-labelledby="list-title">
    <div class="sec-h"><h2 id="list-title">القائمة</h2><span class="small muted">{{ $toArabic($bookings->total()) }} حجز</span></div>
    <div class="list">
      @forelse ($bookings as $booking)
        <article class="item" style="--c: {{ ['confirmed' => 'var(--role)', 'completed' => 'var(--ok)', 'held' => 'var(--sun)'][$booking->status] ?? 'var(--line)' }}" data-booking="{{ $booking->id }}">
          <div class="col-span-full grid gap-1">
            <div class="sec-h">
              <h4>
                @if ($booking->reference)
                  <a href="{{ route('staff.bookings.show', $booking->reference) }}"><bdi>{{ $booking->reference }}</bdi></a>
                @else
                  حجز مؤقت دون رقم
                @endif
              </h4>
              <span class="tags">
                @include('staff.bookings._status')
                @if ($booking->status === 'confirmed' && ($booking->assigned_at || $booking->starts_at->isFuture()))
                  <span @class(['pill', 'ok' => $booking->assigned_at, 'wait' => ! $booking->assigned_at])>{{ $booking->assigned_at ? 'مُسند' : 'بانتظار الإسناد' }}</span>
                @endif
                @if ($booking->acceptsMeetingLink() && ! $booking->meetingLink)
                  <span class="pill wait">دون رابط</span>
                @endif
              </span>
            </div>
            <p>{{ $booking->service->name }} · <span class="num">{{ $booking->localDate() }} {{ $booking->localTime() }}</span> · {{ $booking->delivery_method->label() }}</p>
            @if ($booking->status !== 'held')
              <p>{{ $booking->name }}{{ $booking->assigned_at ? ' · المرشد: '.$booking->provider->user->name : '' }}</p>
            @endif
          </div>
        </article>
      @empty
        <p class="empty">لا توجد حجوزات في هذه القائمة.</p>
      @endforelse
    </div>

    @if ($bookings->hasPages())
      <nav class="pager" aria-label="الصفحات">
        @if ($bookings->previousPageUrl())
          <a class="btn btn-g btn-s" href="{{ $bookings->previousPageUrl() }}">→ السابق</a>
        @endif
        <span class="small muted">صفحة {{ $toArabic($bookings->currentPage()) }} من {{ $toArabic($bookings->lastPage()) }}</span>
        @if ($bookings->nextPageUrl())
          <a class="btn btn-g btn-s" href="{{ $bookings->nextPageUrl() }}">التالي ←</a>
        @endif
      </nav>
    @endif
  </section>
</x-staff-layout>
