{{-- One booking without any beneficiary field: reference, service, time and status. --}}
<article class="item" style="--c: {{ ['confirmed' => 'var(--role)', 'completed' => 'var(--ok)'][$booking->status] ?? 'var(--line)' }}">
  <div class="col-span-full grid gap-1">
    <div class="sec-h">
      <h4>{{ $booking->service->name }}</h4>
      <span class="tags">
        @if ($booking->status === 'confirmed' && $booking->ends_at->isPast())
          @if ($booking->is_demo)<span class="pill wait">تجريبي</span>@endif
          <span class="pill wait">انتهى الموعد</span>
        @else
          @include('staff.bookings._status')
        @endif
        {{-- SR-3: from the start of the session, the provider documents its result. --}}
        @can('record-session-results')
          @if (in_array($booking->status, ['confirmed', 'completed', 'no_show'], true) && $booking->starts_at->isPast())
            <a class="pill wait" href="{{ route('staff.sessions.show', $booking->reference) }}">نتيجة الجلسة</a>
          @endif
        @endcan
      </span>
    </div>
    <p><span class="num">{{ $booking->localDate() }} {{ $booking->localTime() }}</span> بتوقيت الرياض · {{ $booking->delivery_method->label() }}</p>
    <p>الرقم المرجعي: <bdi>{{ $booking->reference }}</bdi></p>
    @include('staff.bookings._join')
  </div>
</article>
