{{-- One booking without any beneficiary field: reference, service, time and status. --}}
<article class="item" style="--c: {{ ['confirmed' => 'var(--role)', 'completed' => 'var(--ok)'][$booking->status] ?? 'var(--line)' }}">
  <div class="col-span-full grid gap-1">
    <div class="sec-h">
      <h4>{{ $booking->service->name }}</h4>
      <span class="tags">
        @if ($booking->status === 'confirmed' && $booking->ends_at->isPast())
          @if ($booking->is_demo)<span class="pill wait">تجريبي</span>@endif
          <span class="pill wait">بانتظار تسجيل النتيجة من الإدارة</span>
        @else
          @include('staff.bookings._status')
        @endif
      </span>
    </div>
    <p><span class="num">{{ $booking->localDate() }} {{ $booking->localTime() }}</span> بتوقيت الرياض · {{ $booking->delivery_method->label() }}</p>
    <p>الرقم المرجعي: <bdi>{{ $booking->reference }}</bdi></p>
  </div>
</article>
