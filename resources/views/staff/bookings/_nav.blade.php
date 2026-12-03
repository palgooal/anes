{{-- Sub-navigation of the bookings area, the demo/real switch, and refusals. --}}
<nav class="filter-links" aria-label="الحجوزات">
  <a href="{{ route('staff.bookings.index') }}" @class(['on' => $current === 'index']) @if ($current === 'index') aria-current="page" @endif>كل الحجوزات</a>
  <a href="{{ route('staff.bookings.create') }}" @class(['on' => $current === 'create']) @if ($current === 'create') aria-current="page" @endif>حجز جديد</a>
  <a href="{{ route('staff.bookings.reminders') }}" @class(['on' => $current === 'reminders']) @if ($current === 'reminders') aria-current="page" @endif>تذكير جلسات الغد</a>
  <a href="{{ route('staff.bookings.reviews') }}" @class(['on' => $current === 'reviews']) @if ($current === 'reviews') aria-current="page" @endif>مراجعات معلّقة</a>
  <a href="{{ route('staff.bookings.readiness') }}" @class(['on' => $current === 'readiness']) @if ($current === 'readiness') aria-current="page" @endif>جاهزية الحجز</a>
</nav>
@isset($switch)
  <nav class="filter-links" aria-label="نوع الحجوزات">
    <a href="{{ route($switch) }}" @class(['on' => ! $demo]) @if (! $demo) aria-current="true" @endif>الحجوزات الحقيقية</a>
    <a href="{{ route($switch, ['kind' => 'demo']) }}" @class(['on' => $demo]) @if ($demo) aria-current="true" @endif>الحجوزات التجريبية</a>
  </nav>
@endisset
@if ($demo ?? false)
  <p class="note"><b>تشغيل تجريبي.</b> هذه حجوزات تجريبية، ولا تختلط بالحجوزات الحقيقية ولا تحجب مواعيدها.</p>
@endif
@error('booking')
  <p class="note" role="alert">{{ $message }}</p>
@enderror
