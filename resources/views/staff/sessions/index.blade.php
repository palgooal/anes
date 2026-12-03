{{-- A provider's sessions that have started (SR-3): the state only, never content. --}}
<x-staff-layout title="جلساتي" subtitle="توثيق نتائج جلساتك وطلب تصحيحها" active="sess">
  @if ($demo)
    <p class="note"><b>تشغيل تجريبي.</b> هذه جلسات تجريبية، منفصلة عن جلساتك الحقيقية.</p>
  @endif
  <p class="small muted">لا تُستنتج النتيجة من حالة الحجز ولا من انتهاء الوقت. ما لم توثّقها تبقى «بانتظار توثيقك».</p>

  <div class="list">
    @forelse ($bookings as $booking)
      <article class="item" style="--c: {{ $booking->currentResult ? 'var(--ok)' : 'var(--role)' }}">
        <div class="col-span-full grid gap-1">
          <div class="sec-h">
            <h4><a href="{{ route('staff.sessions.show', $booking->reference) }}">{{ $booking->service->name }}</a></h4>
            <span class="tags">
              @if ($booking->is_demo)<span class="pill wait">تجريبي</span>@endif
              <span @class(['pill', 'ok' => (bool) $booking->currentResult, 'wait' => ! $booking->currentResult])>{{ $booking->currentResult?->outcome->label() ?? 'بانتظار توثيقك' }}</span>
              @if ($booking->openReview)<span class="pill wait">{{ $booking->openReview->statusLabel() }}</span>@endif
            </span>
          </div>
          <p><span class="num">{{ $booking->localDate() }} {{ $booking->localTime() }}</span> بتوقيت الرياض · {{ $booking->delivery_method->label() }}</p>
          <p>الرقم المرجعي: <bdi>{{ $booking->reference }}</bdi></p>
        </div>
      </article>
    @empty
      <p class="empty">لا توجد جلسات بدأت مسندة إليك.</p>
    @endforelse
  </div>
  {{ $bookings->links() }}
</x-staff-layout>
