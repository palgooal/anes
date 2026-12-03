{{-- Documented access to a session's content (SR-4): rendered once, never cached. --}}
@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $kinds = ['correction' => 'طلب تصحيح من المرشد', 'review' => 'مراجعة فتحتها الإدارة'];
@endphp

<x-staff-layout title="محتوى نتيجة الجلسة" :subtitle="$booking->reference" active="bk">
  <p class="note" role="status"><b>اطلاع موثّق.</b> سُجل سبب اطلاعك واسمك ووقته. لا تنسخ هذا المحتوى ولا تشاركه.</p>
  <p><a href="{{ route('staff.bookings.show', $booking->reference) }}#result">العودة إلى الحجز</a></p>

  <section class="grid gap-3" aria-labelledby="versions-title">
    <h2 id="versions-title" class="text-[1.15rem]">نسخ النتيجة</h2>
    <div class="list">
      @foreach ($results as $result)
        <article class="item"><div class="col-span-full grid gap-1">
          <div class="sec-h"><h4>النسخة {{ $toArabic($result->version) }}: {{ $result->outcome->label() }}</h4><span class="small muted num">{{ $result->created_at->setTimezone(config('anis_booking.business_timezone'))->format('Y-m-d H:i') }}</span></div>
          <p>وثّقها: {{ $result->author->name }}{{ $result->review_id ? ' (تصحيح معتمد)' : '' }}</p>
          <p>السبب: {{ $result->reason ?? '—' }}</p>
          <p class="whitespace-pre-line">الملاحظة: {{ $result->note ?? '—' }}</p>
        </div></article>
      @endforeach
    </div>
  </section>

  <section class="grid gap-3" aria-labelledby="reviews-title">
    <h2 id="reviews-title" class="text-[1.15rem]">المراجعات وطلبات التصحيح</h2>
    <div class="list">
      @forelse ($reviews as $review)
        <article class="item"><div class="col-span-full grid gap-2">
          <div class="sec-h"><h4>{{ $kinds[$review->kind] }} · {{ $review->statusLabel() }}</h4><span class="small muted num">{{ $review->created_at->setTimezone(config('anis_booking.business_timezone'))->format('Y-m-d H:i') }}</span></div>
          <p>فتحها: {{ $review->opener->name }}. السبب: {{ $review->opening_reason }}</p>
          @if ($review->hasProposal())
            <p>التصحيح المقترح: {{ $review->proposed_outcome->label() }}</p>
            <p>السبب المقترح: {{ $review->proposed_reason ?? '—' }}</p>
            <p class="whitespace-pre-line">الملاحظة المقترحة: {{ $review->proposed_note ?? '—' }}</p>
          @endif
          @if ($review->decided_at)
            <p>القرار: {{ $review->decider->name }}. السبب: {{ $review->decision_reason }}</p>
          @endif
          @if ($review->isOpen())
            <div class="flex flex-wrap gap-3">
              @if ($review->hasProposal())
                <form method="POST" action="{{ route('staff.bookings.result.approve', [$booking->reference, $review->id]) }}" class="grid gap-2" data-confirm="اعتماد التصحيح نسخةً جديدة؟">
                  @csrf
                  <label for="approve-why-{{ $review->id }}">سبب الاعتماد<textarea id="approve-why-{{ $review->id }}" name="why" rows="2" maxlength="1000" required></textarea></label>
                  <button class="btn btn-p btn-s justify-self-start" type="submit">اعتمد التصحيح</button>
                </form>
              @endif
              <form method="POST" action="{{ route('staff.bookings.result.reject', [$booking->reference, $review->id]) }}" class="grid gap-2" data-confirm="{{ $review->hasProposal() ? 'رفض التصحيح؟' : 'إغلاق المراجعة دون تغيير؟' }}">
                @csrf
                <label for="reject-why-{{ $review->id }}">{{ $review->hasProposal() ? 'سبب الرفض' : 'سبب الإغلاق' }}<textarea id="reject-why-{{ $review->id }}" name="why" rows="2" maxlength="1000" required></textarea></label>
                <button class="btn btn-g btn-s justify-self-start" type="submit">{{ $review->hasProposal() ? 'ارفض التصحيح' : 'أغلق دون تغيير' }}</button>
              </form>
            </div>
          @endif
        </div></article>
      @empty
        <p class="empty">لا توجد مراجعات.</p>
      @endforelse
    </div>
  </section>
</x-staff-layout>
