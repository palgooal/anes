{{-- A beneficiary's own bookings, read-only (SIM-D05). --}}
<x-staff-layout title="حجوزاتي" subtitle="للعرض فقط. لطلب إلغاء أو تعديل، راسلنا على واتساب." active="bk">
  <x-slot:actions>
    @if ($waNumber)
      <a class="btn btn-wa btn-s" href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener noreferrer">راسلنا على واتساب</a>
    @endif
  </x-slot:actions>

  <div class="list">
    @forelse ($bookings as $booking)
      <article class="item" style="--c: {{ $booking->status === 'confirmed' ? 'var(--role)' : 'var(--line)' }}">
        <div class="col-span-full grid gap-1">
          {{-- SR-7: a simplified status, never a reason, a note or a correction. --}}
          <div class="sec-h"><h4>{{ $booking->service->name }}</h4><span class="tags">@if ($booking->is_demo)<span class="pill wait">تجريبي</span>@endif<span @class(['pill', 'role' => $booking->status === 'confirmed' && $booking->starts_at->isFuture(), 'cx' => $booking->status === 'cancelled'])>{{ $booking->beneficiaryStatusLabel() }}</span></span></div>
          <p><span class="num">{{ $booking->localDate() }} {{ $booking->localTime() }}</span> بتوقيت الرياض · {{ $booking->delivery_method->label() }}</p>
          <p>الرقم المرجعي: <bdi>{{ $booking->reference }}</bdi></p>
          @if ($booking->assigned_at && $booking->status !== 'cancelled')
            <p>المرشد: {{ $booking->provider->user->name }}</p>
          @endif
          @if ($booking->status === 'confirmed' && ! $booking->assigned_at && $booking->starts_at->isFuture())
            <p>بانتظار الإسناد</p>
          @endif
          @include('staff.bookings._join')
        </div>
      </article>
    @empty
      <p class="empty">لا توجد حجوزات في قائمتك بعد.</p>
    @endforelse
  </div>

  <form method="POST" action="{{ route('portal.bookings.store') }}" class="card grid max-w-[520px] gap-2.5" novalidate aria-labelledby="add-title">
    @csrf
    <h2 id="add-title" class="text-[1.15rem]">إضافة حجز</h2>
    <p class="small muted">حفاظًا على خصوصيتك، لا يظهر الحجز هنا إلا بعد إدخال رقمه المرجعي، ومن حساب برقم الجوال نفسه.</p>
    <label for="reference">الرقم المرجعي
      <input id="reference" name="reference" dir="ltr" maxlength="20" autocomplete="off" autocapitalize="characters" placeholder="ANS-XXXXXXXX" required @error('reference') aria-invalid="true" @enderror>
      <span class="err">@error('reference'){{ $message }}@enderror</span>
    </label>
    <button class="btn btn-p btn-s justify-self-start" type="submit">أضف الحجز</button>
  </form>
</x-staff-layout>
