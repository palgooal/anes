{{-- One session (SR-1, SR-3, SR-5): the record form, or the author's own content. Never cached. --}}
@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $zone = config('anis_booking.business_timezone');
    $open = $reviews->first(fn ($review) => $review->isOpen());
@endphp

<x-staff-layout title="نتيجة الجلسة" :subtitle="$booking->reference" active="sess">
  <p><a href="{{ route('staff.sessions.index') }}">جلساتي</a></p>
  @error('result')
    <p class="note" role="alert">{{ $message }}</p>
  @enderror
  <section class="card grid gap-2" aria-labelledby="session-title">
    <h2 id="session-title" class="text-[1.15rem]">{{ $booking->service->name }}</h2>
    <p><span class="num">{{ $booking->localDate() }} {{ $booking->localTime() }}</span> بتوقيت الرياض</p>
  </section>

  @if ($record)
    <form method="POST" action="{{ route('staff.sessions.store', $booking->reference) }}" class="card grid content-start gap-3" novalidate aria-labelledby="record-title" data-confirm="حفظ النتيجة؟ لا تُعدَّل بعد الحفظ إلا بطلب تصحيح.">
      @csrf
      <h2 id="record-title" class="text-[1.15rem]">توثيق النتيجة</h2>
      <p class="small muted">تُحفظ مرة واحدة. السبب والملاحظة سريان: لا يراهما المستفيد، ولا تطلع عليهما الإدارة إلا باطلاع موثّق.</p>
      @include('staff.sessions._fields', ['prefix' => 'r'])
      <button class="btn btn-p justify-self-start" type="submit">احفظ النتيجة</button>
    </form>
  @else
    <section class="grid gap-3" aria-labelledby="versions-title">
      <h2 id="versions-title" class="text-[1.15rem]">النتيجة ونسخها</h2>
      <div class="list">
        @foreach ($results as $result)
          <article class="item"><div class="col-span-full grid gap-1">
            <div class="sec-h"><h4>النسخة {{ $toArabic($result->version) }}: {{ $result->outcome->label() }}</h4><span class="small muted num">{{ $result->created_at->setTimezone($zone)->format('Y-m-d H:i') }}</span></div>
            @if ($result->review_id)<p class="small muted">تصحيح معتمد من الإدارة.</p>@endif
            <p>السبب: {{ $result->reason ?? '—' }}</p>
            <p class="whitespace-pre-line">الملاحظة: {{ $result->note ?? '—' }}</p>
          </div></article>
        @endforeach
      </div>
    </section>

    @if ($reviews->isNotEmpty())
      <section class="grid gap-3" aria-labelledby="reviews-title">
        <h2 id="reviews-title" class="text-[1.15rem]">المراجعات وطلبات التصحيح</h2>
        <div class="list">
          @foreach ($reviews as $review)
            <article class="item"><div class="col-span-full grid gap-1">
              <div class="sec-h"><h4>{{ $review->kind === 'review' ? 'مراجعة فتحتها الإدارة' : 'طلب تصحيح' }} · {{ $review->statusLabel() }}</h4><span class="small muted num">{{ $review->created_at->setTimezone($zone)->format('Y-m-d H:i') }}</span></div>
              <p>السبب: {{ $review->opening_reason }}</p>
              @if ($review->hasProposal())<p>التصحيح المقترح: {{ $review->proposed_outcome->label() }}</p>@endif
              @if ($review->decided_at)<p>سبب القرار: {{ $review->decision_reason }}</p>@endif
            </div></article>
          @endforeach
        </div>
      </section>
    @endif

    @if (! $open || ! $open->hasProposal())
      <form method="POST" action="{{ route('staff.sessions.correction', $booking->reference) }}" class="card grid content-start gap-3" novalidate aria-labelledby="correction-title" data-confirm="إرسال طلب التصحيح إلى الإدارة؟">
        @csrf
        <h2 id="correction-title" class="text-[1.15rem]">{{ $open ? 'تقديم التصحيح للمراجعة المفتوحة' : 'طلب تصحيح' }}</h2>
        <p class="small muted">لا تتغير النتيجة حتى تعتمد الإدارة التصحيح، وتبقى النسخ السابقة محفوظة.</p>
        @include('staff.sessions._fields', ['prefix' => 'c'])
        <label for="c-why">سبب طلب التصحيح
          <textarea id="c-why" name="why" rows="2" maxlength="1000" required @error('why') aria-invalid="true" @enderror></textarea>
          <span class="err">@error('why'){{ $message }}@enderror</span>
        </label>
        <button class="btn btn-p justify-self-start" type="submit">أرسل طلب التصحيح</button>
      </form>
    @endif
  @endif
</x-staff-layout>
