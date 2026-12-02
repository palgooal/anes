@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $notice = ['pending' => 'قيد الإرسال', 'sent' => 'أُرسل', 'failed' => 'فشل الإرسال', 'uncertain' => 'غير مؤكد: ربما وصل'][$booking->confirmation_status] ?? 'لم يُرسل';
    $actions = [
        'booking.assigned' => 'إسناد', 'booking.reassigned' => 'إعادة إسناد', 'booking.rescheduled' => 'إعادة جدولة', 'booking.cancelled' => 'إلغاء',
        'booking.exception_24h' => 'استثناء من مهلة ٢٤ ساعة', 'booking.completed' => 'اكتمال الجلسة', 'booking.no_show' => 'عدم حضور',
        'booking.confirmation_resent' => 'إعادة إرسال التأكيد', 'booking.reminded' => 'تسجيل تذكير',
        'booking.created_by_staff' => 'حجز إداري نيابةً عن المستفيد',
    ];
@endphp

<x-staff-layout title="تفاصيل الحجز" :subtitle="$booking->reference" active="bk">
  @include('staff.bookings._nav', ['current' => '', 'demo' => $booking->is_demo])
  @if ($attention)
    <p class="note" role="status"><b>تحتاج معالجة:</b>
      @if ($started)
        الجلسة جارية، والخدمة أو مقدم الخدمة لم يعودا صالحين. تابع مع المستفيد، ثم سجّل نتيجة الجلسة.
      @elseif (! $booking->serviceAccepts())
        الخدمة موقوفة أو لم تعد تدعم طريقة التقديم، فلا يمكن الإسناد ولا إعادة الجدولة. أعد تفعيل الخدمة أو طريقة التقديم، أو ألغِ الحجز.
      @else
        مقدم الخدمة لم يعد صالحًا لهذا الموعد. أعد الإسناد أو الجدولة، أو ألغِ الحجز.
      @endif
    </p>
  @endif

  <div class="two items-start">
    <section class="card grid gap-3.5" aria-labelledby="details-title">
      <div class="sec-h"><h2 id="details-title">الحجز</h2><span class="tags">@include('staff.bookings._status')</span></div>
      <dl class="kv">
        <dt>الرقم المرجعي</dt><dd><bdi>{{ $booking->reference }}</bdi></dd>
        <dt>الخدمة</dt><dd>{{ $booking->service->name }}</dd>
        <dt>الموعد</dt><dd><span class="num">{{ $booking->localDate() }} {{ $booking->localTime() }}</span> بتوقيت الرياض ({{ $toArabic($booking->duration_minutes) }} دقيقة)</dd>
        <dt>طريقة التقديم</dt><dd>{{ $booking->delivery_method->label() }}</dd>
        <dt>المرشد</dt><dd>{{ $booking->assigned_at ? $booking->provider->user->name : 'بانتظار الإسناد' }}</dd>
        @if (! $booking->assigned_at && $booking->status === 'confirmed')
          <dt>السعة محجوزة لدى</dt><dd>{{ $booking->provider->user->name }} (ليس إسنادًا)</dd>
        @endif
        <dt>إشعار التأكيد</dt><dd>{{ $notice }}</dd>
      </dl>
      @if ($open && $booking->allowsMessages())
        <form method="POST" action="{{ route('staff.bookings.resend', $booking->reference) }}" data-confirm="إعادة إرسال إشعار التأكيد إلى المستفيد؟">
          @csrf
          <button class="btn btn-g btn-s" type="submit">أعد إرسال إشعار التأكيد</button>
        </form>
      @endif
    </section>

    <section class="card grid gap-3.5" aria-labelledby="person-title">
      <h2 id="person-title" class="text-[1.15rem]">المستفيد</h2>
      <dl class="kv">
        <dt>الاسم</dt><dd>{{ $booking->name }}</dd>
        <dt>الجوال</dt><dd><span class="num">{{ $booking->phone }}</span></dd>
        <dt>البريد</dt><dd class="break-all">@if ($booking->email)<bdi>{{ $booking->email }}</bdi>@else لم يُدخل @endif</dd>
        <dt>المدينة</dt><dd>{{ $booking->city }}</dd>
        <dt>المستشفى</dt><dd>{{ $booking->hospital }}</dd>
        <dt>العمر</dt><dd>{{ $toArabic($booking->age) }}</dd>
        <dt>الجنس</dt><dd>{{ $booking->gender === 'male' ? 'ذكر' : 'أنثى' }}</dd>
      </dl>
      @if ($booking->allowsMessages())
        <a class="btn btn-wa btn-s justify-self-start" href="https://wa.me/{{ $booking->phone }}" target="_blank" rel="noopener noreferrer">راسله على واتساب</a>
      @else
        <p class="small muted">المراسلة غير متاحة لهذا الحجز في وضع التشغيل الحالي، أو لأن رقمه غير مصرح به في العرض.</p>
      @endif
    </section>
  </div>

  @if ($open)
    <div class="two items-start">
      @if ($booking->serviceAccepts())
      <form method="POST" action="{{ route('staff.bookings.assign', $booking->reference) }}" class="card grid gap-2.5" aria-labelledby="assign-title">
        @csrf
        <h2 id="assign-title" class="text-[1.15rem]">{{ $booking->assigned_at ? 'إعادة الإسناد' : 'إسناد المرشد' }}</h2>
        @if ($providers->isEmpty())
          <p class="empty">لا يوجد مرشد مؤهل ومتاح في هذا الموعد.</p>
        @else
          <label for="provider">المرشدون المؤهلون والمتاحون
            <select id="provider" name="provider" required>
              @foreach ($providers as $provider)
                <option value="{{ $provider->id }}" @selected($provider->id === $booking->reserved_provider_id)>{{ $provider->user->name }}{{ $provider->specialization ? ' · '.$provider->specialization : '' }}</option>
              @endforeach
            </select>
          </label>
          <button class="btn btn-p btn-s justify-self-start" type="submit">احفظ الإسناد</button>
        @endif
      </form>

      <section class="card grid gap-2.5" aria-labelledby="reschedule-title" id="reschedule">
        <h2 id="reschedule-title" class="text-[1.15rem]">إعادة الجدولة</h2>
        <form method="GET" action="{{ route('staff.bookings.show', $booking->reference) }}#reschedule" class="grid gap-2.5">
          <label for="date">اليوم الجديد<input id="date" name="date" type="date" dir="ltr" required min="{{ $today }}" value="{{ $date }}"></label>
          <button class="btn btn-g btn-s justify-self-start" type="submit">اعرض المواعيد المتاحة</button>
        </form>
        @if ($slots === [])
          <p class="empty">لا مواعيد متاحة في هذا اليوم.</p>
        @elseif ($slots)
          <form method="POST" action="{{ route('staff.bookings.reschedule', $booking->reference) }}" class="grid gap-2.5" data-confirm="تغيير موعد هذا الحجز؟">
            @csrf
            <input type="hidden" name="form" value="reschedule">
            <label for="starts_at">الموعد الجديد
              <select id="starts_at" name="starts_at" required>
                @foreach ($slots as $slot)
                  <option value="{{ $slot['starts_at'] }}" @selected(old('starts_at') === $slot['starts_at'])>{{ $slot['time'] }}{{ $booking->assigned_at ? ($slot['keeps'] ? ' · المرشد نفسه متاح' : ' · المرشد الحالي غير متاح') : '' }}</option>
                @endforeach
              </select>
            </label>
            @if ($booking->assigned_at)
              <label class="chk" for="keep"><input id="keep" type="checkbox" name="keep" value="1" @checked(old('keep'))> أبقِ المرشد نفسه. دون ذلك يعود الحجز «بانتظار الإسناد»</label>
            @endif
            @include('staff.bookings._reason', ['form' => 'reschedule'])
            <button class="btn btn-p btn-s justify-self-start" type="submit">غيّر الموعد</button>
          </form>
        @endif
      </section>
      @endif

      <form method="POST" action="{{ route('staff.bookings.cancel', $booking->reference) }}" class="card grid gap-2.5" data-confirm="إلغاء هذا الحجز؟ لا يمكن التراجع." aria-labelledby="cancel-title">
        @csrf
        <input type="hidden" name="form" value="cancel">
        <h2 id="cancel-title" class="text-[1.15rem]">إلغاء الحجز</h2>
        @include('staff.bookings._reason', ['form' => 'cancel'])
        <button class="btn btn-g btn-s justify-self-start" type="submit">ألغِ الحجز</button>
      </form>
    </div>
  @elseif ($started)
    <section class="card grid gap-2.5" aria-labelledby="close-title">
      <h2 id="close-title" class="text-[1.15rem]">نتيجة الجلسة</h2>
      <p class="small muted">تُسجَّل مرة واحدة ولا يمكن التراجع عنها.</p>
      <div class="flex flex-wrap gap-2">
        @foreach (['completed' => 'اكتملت الجلسة', 'no_show' => 'لم يحضر'] as $result => $label)
          <form method="POST" action="{{ route('staff.bookings.close', $booking->reference) }}" data-confirm="تسجيل: {{ $label }}؟">
            @csrf
            <input type="hidden" name="result" value="{{ $result }}">
            <button class="btn {{ $result === 'completed' ? 'btn-p' : 'btn-g' }} btn-s" type="submit">{{ $label }}</button>
          </form>
        @endforeach
      </div>
    </section>
  @endif

  <section class="grid gap-3" aria-labelledby="history-title">
    <h2 id="history-title" class="text-[1.15rem]">سجل الإجراءات الإدارية</h2>
    <div class="list">
      @forelse ($history as $entry)
        <article class="item"><div class="col-span-full grid gap-1">
          <div class="sec-h"><h4>{{ $actions[$entry->action->value] ?? $entry->action->value }}</h4><span class="small muted num">{{ $time->localDate($entry->created_at) }} {{ $time->localTime($entry->created_at) }}</span></div>
          <p>{{ $entry->actor->name }}</p>
          @if (isset($entry->changes['reserved_provider_id']))
            <p>مقدم الخدمة: {{ $names[$entry->changes['reserved_provider_id']['old']] ?? '—' }} ← {{ $names[$entry->changes['reserved_provider_id']['new']] ?? '—' }}</p>
          @endif
          @if (isset($entry->changes['starts_at']))
            @php($moved = array_map(fn ($at) => \Carbon\CarbonImmutable::parse($at, 'UTC'), $entry->changes['starts_at']))
            <p>الموعد: من <span class="num">{{ $time->localDate($moved['old']) }} {{ $time->localTime($moved['old']) }}</span> إلى <span class="num">{{ $time->localDate($moved['new']) }} {{ $time->localTime($moved['new']) }}</span></p>
          @endif
          @if (($entry->changes['identity_attested']['new'] ?? false) === true)
            <p>أقرّ المدير بالتحقق من هوية المستفيد ورقم جواله وموافقته، دون رمز تحقق.</p>
          @endif
          @if ($entry->reason)<p>السبب: {{ $entry->reason }}</p>@endif
        </div></article>
      @empty
        <p class="empty">لا توجد إجراءات بعد.</p>
      @endforelse
    </div>
  </section>
</x-staff-layout>
