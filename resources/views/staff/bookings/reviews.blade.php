{{-- Open session-result reviews and correction requests (SR-5, SR-6): state only, no content. --}}
<x-staff-layout title="مراجعات معلّقة" subtitle="طلبات تصحيح نتائج الجلسات والمراجعات المفتوحة" active="bk">
  @include('staff.bookings._nav', ['current' => 'reviews', 'switch' => 'staff.bookings.reviews'])
  <p class="note">لا تعرض القائمة سببًا ولا ملاحظة ولا قيمًا مقترحة. افتح الحجز، ثم اطّلع على المحتوى بإجراء موثّق لاتخاذ القرار.</p>

  <div class="list">
    @forelse ($reviews as $review)
      <article class="item" data-review="{{ $review->id }}">
        <div class="col-span-full grid gap-1">
          <div class="sec-h">
            <h4><a href="{{ route('staff.bookings.show', $review->booking->reference) }}"><bdi>{{ $review->booking->reference }}</bdi></a> · {{ $review->booking->service->name }}</h4>
            <span class="tags">
              <span class="pill">{{ $review->kind === \App\Models\SessionResultReview::KIND_REVIEW ? 'مراجعة من الإدارة' : 'طلب تصحيح من المرشد' }}</span>
              <span class="pill wait">{{ $review->statusLabel() }}</span>
            </span>
          </div>
          <p>
            موعد الجلسة <span class="num">{{ $review->booking->localDate() }} {{ $review->booking->localTime() }}</span>
            · المرشد: {{ $review->booking->provider?->user?->name ?? '—' }}
            · النسخة الحالية: <span class="num">{{ $review->base_version }}</span>
            · فُتح في <span class="num">{{ $review->created_at->timezone(config('anis_booking.business_timezone'))->format('Y-m-d H:i') }}</span>
          </p>
        </div>
      </article>
    @empty
      <p class="empty">لا توجد مراجعات أو طلبات تصحيح معلّقة.</p>
    @endforelse
  </div>
</x-staff-layout>
