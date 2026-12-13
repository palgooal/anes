@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $notice = ['pending' => 'قيد الإرسال', 'sent' => 'أُرسل', 'failed' => 'فشل الإرسال', 'uncertain' => 'غير مؤكد: ربما وصل'][$booking->confirmation_status] ?? 'لم يُرسل';
    $actions = [
        'booking.assigned' => 'إسناد', 'booking.reassigned' => 'إعادة إسناد', 'booking.rescheduled' => 'إعادة جدولة', 'booking.cancelled' => 'إلغاء',
        'booking.exception_24h' => 'استثناء من مهلة ٢٤ ساعة', 'booking.completed' => 'اكتمال الجلسة', 'booking.no_show' => 'عدم حضور',
        'booking.confirmation_resent' => 'إعادة إرسال التأكيد', 'booking.reminded' => 'تسجيل تذكير',
        'booking.created_by_staff' => 'حجز إداري نيابةً عن المستفيد',
        'booking.meeting_link_set' => 'إضافة رابط الجلسة', 'booking.meeting_link_replaced' => 'استبدال رابط الجلسة',
        'booking.meeting_link_removed' => 'إزالة رابط الجلسة',
    ];
    $link = $booking->meetingLink;
    $linkUrl = $link?->readableUrl();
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

  {{-- LNK-1 to LNK-8: one current link, shown to the administrator, the assigned provider and the owner. --}}
  @if ($booking->delivery_method === \App\DeliveryMethod::Remote && in_array($booking->status, ['confirmed', 'completed', 'no_show', 'cancelled'], true))
    <section class="card grid gap-3" aria-labelledby="link-title" id="meeting-link">
      <div class="sec-h">
        <h2 id="link-title" class="text-[1.15rem]">رابط الجلسة</h2>
        {{-- Owner decision Q6 (RTC-07 F6): no "no link" pill on a booking whose meeting is held in ANIS. --}}
        @unless (! $link && in_array($meetingChannel, [\App\ResolvedMeetingChannel::Rtc, \App\ResolvedMeetingChannel::RtcUnavailable], true))
          <span class="tags"><span @class(['pill', 'ok' => $linkUrl, 'cx' => $link && ! $linkUrl, 'wait' => ! $link])>{{ $linkUrl ? 'الرابط جاهز' : ($link ? 'تعذّرت قراءة الرابط' : 'دون رابط') }}</span></span>
        @endunless
      </div>
      @if ($link)
        <dl class="kv">
          <dt>الرابط الحالي</dt>
          @if ($linkUrl)
            <dd class="break-all"><a href="{{ $linkUrl }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer" dir="ltr">{{ $linkUrl }}</a></dd>
          @else
            <dd>تعذّرت قراءة الرابط المحفوظ، فلا يظهر للمرشد ولا للمستفيد. أدخل الرابط من جديد أو أزله.</dd>
          @endif
          <dt>آخر تحديث</dt><dd><span class="num">{{ $time->localDate($link->updated_at) }} {{ $time->localTime($link->updated_at) }}</span></dd>
        </dl>
      @endif
      @if ($meetingChannel === \App\ResolvedMeetingChannel::Rtc)
        {{-- FRONTEND 2.6: no link beside an integrated meeting; BookingAdmin's LNK guard refuses one anyway. --}}
        <p class="small muted" data-lnk-rtc>الجلسة عبر أنيس — لا حاجة إلى رابط.</p>
      @elseif ($meetingChannel === \App\ResolvedMeetingChannel::RtcUnavailable)
        <p class="small muted" data-lnk-rtc>الحجز مثبّت على جلسة أنيس، والجلسة غير متاحة مؤقتًا. لإضافة رابط خارجي، استخدم «التحويل الدائم إلى الرابط الخارجي» في بطاقة جلسة أنيس.</p>
      @elseif ($linkable)
        <form method="POST" action="{{ route('staff.bookings.meeting-link', $booking->reference) }}" class="grid gap-2.5" novalidate>
          @csrf
          <label for="meeting_url">{{ $link ? 'استبدال الرابط' : 'إضافة الرابط' }}
            <input id="meeting_url" name="meeting_url" type="url" dir="ltr" inputmode="url" maxlength="{{ \App\Models\BookingMeetingLink::MAX_LENGTH }}" autocomplete="off" spellcheck="false" placeholder="https://" required aria-describedby="meeting-url-hint">
          </label>
          <p id="meeting-url-hint" class="small muted">رابط واحد حالي، يبدأ بـ https://. يظهر للمرشد المسند ولصاحب الحجز في حسابه حتى نهاية الموعد. بعد الحفظ أبلغ المستفيد عبر واتساب بأن الرابط جاهز أو حُدّث في حسابه، <b>دون إرسال الرابط نفسه</b>.</p>
          <button class="btn btn-p btn-s justify-self-start" type="submit">{{ $link ? 'استبدل الرابط' : 'احفظ الرابط' }}</button>
        </form>
        @if ($link)
          <form method="POST" action="{{ route('staff.bookings.meeting-link.remove', $booking->reference) }}" data-confirm="إزالة رابط الجلسة من النظام؟ لا يلغي ذلك صلاحيته لدى مزود الاجتماع.">
            @csrf
            <button class="btn btn-g btn-s" type="submit">أزل الرابط</button>
          </form>
        @endif
        <p class="small muted">إلغاء الحجز أو إعادة جدولته أو إسناده إلى مرشد آخر يزيل الرابط تلقائيًا. إزالة الرابط من النظام لا تلغي صلاحيته لدى مزود الاجتماع الخارجي، فألغِه أو غيّره هناك عند الحاجة.</p>
      @elseif ($booking->acceptsMeetingLink())
        <p class="small muted">لا يُدار رابط هذا الحجز من وضع التشغيل الحالي.</p>
      @else
        <p class="small muted">انتهى الموعد أو أُغلق الحجز، فلا يظهر الرابط للمرشد ولا للمستفيد.</p>
      @endif
    </section>
  @endif

  {{--
    FRONTEND 2.6: the integrated meeting of this booking, read from R11 and acted on through R9 and
    R10 (resources/js/staff/meeting-card.js). State only: roles, never identities, media or tokens.
    The staff group's permission and R9 and R10 under lock decide; showing the card decides nothing.
  --}}
  @if (in_array($meetingChannel, [\App\ResolvedMeetingChannel::Rtc, \App\ResolvedMeetingChannel::RtcUnavailable], true) || $booking->latestRtcSession !== null)
    <section class="card grid gap-3" aria-labelledby="rtc-title" id="rtc-meeting"
      data-rtc-admin
      data-state-url="{{ route('staff.bookings.rtc', $booking->reference, false) }}"
      data-end-url="{{ route('staff.bookings.rtc.end', $booking->reference, false) }}"
      data-switch-url="{{ route('staff.bookings.rtc.switch', $booking->reference, false) }}"
      data-time-zone="{{ $time->zone()->getName() }}">
      <div class="sec-h">
        <h2 id="rtc-title" class="text-[1.15rem]">جلسة أنيس</h2>
        <span class="tags"><span class="pill wait" data-field="badge">جارٍ التحميل…</span></span>
      </div>
      <dl class="kv">
        <dt>القناة</dt><dd data-field="channel">—</dd>
        <dt>حالة الاجتماع</dt><dd data-field="status">—</dd>
        <dt>النهاية الفعلية</dt><dd data-field="ends">—</dd>
        <dt>التمديد</dt><dd data-field="extension">—</dd>
        <dt>المتصلون الآن</dt><dd data-field="connected">—</dd>
        <dt>آخر سبب للإنهاء</dt><dd data-field="reason">—</dd>
      </dl>
      <p class="small muted" data-field="message" role="status" aria-live="polite"></p>

      <form class="grid gap-2.5" data-action="end" hidden novalidate>
        <h3 class="text-[1rem]">إنهاء الجلسة</h3>
        <label for="rtc-end-reason">سبب الإنهاء
          <textarea id="rtc-end-reason" name="reason" rows="2" minlength="10" maxlength="500" required></textarea>
        </label>
        <button class="btn btn-g btn-s justify-self-start" type="submit">أنهِ الجلسة</button>
      </form>

      <form class="grid gap-2.5" data-action="switch" hidden novalidate>
        <h3 class="text-[1rem]">التحويل الدائم إلى الرابط الخارجي</h3>
        <label for="rtc-switch-reason">سبب التحويل
          <textarea id="rtc-switch-reason" name="reason" rows="2" minlength="10" maxlength="500" required></textarea>
        </label>
        <label class="chk small" for="rtc-switch-confirm"><input id="rtc-switch-confirm" name="confirm_permanent" type="checkbox" required> التحويل نهائي لهذا الحجز ولا يمكن العودة إلى جلسة أنيس.</label>
        <button class="btn btn-g btn-s justify-self-start" type="submit">حوّل إلى الرابط الخارجي</button>
      </form>
      <noscript><p class="small muted">تتطلب إدارة جلسة أنيس تفعيل JavaScript.</p></noscript>
    </section>
  @endif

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
      <h2 id="close-title" class="text-[1.15rem]">إغلاق الحجز إداريًا</h2>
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

  {{-- Session result (SR-2, SR-4 to SR-6): the operational state only. Content needs a documented access. --}}
  @php
    $resultActions = [
        'session_result.recorded' => 'توثيق النتيجة', 'session_result.correction_requested' => 'طلب تصحيح من المرشد',
        'session_result.review_opened' => 'فتح مراجعة', 'session_result.correction_approved' => 'اعتماد تصحيح',
        'session_result.review_rejected' => 'رفض أو إغلاق دون تغيير', 'session_result.viewed' => 'اطلاع موثّق على المحتوى',
    ];
    $result = $booking->currentResult;
  @endphp
  <section class="card grid gap-3" aria-labelledby="result-title" id="result">
    <h2 id="result-title" class="text-[1.15rem]">نتيجة الجلسة</h2>
    @error('result')
      <p class="note" role="alert">{{ $message }}</p>
    @enderror
    @if (! $result)
      <p class="muted">{{ $booking->starts_at->isFuture() ? 'لم يبدأ الموعد بعد.' : 'بانتظار توثيق المرشد. لا تُستنتج النتيجة من حالة الحجز.' }}</p>
    @else
      <dl class="kv">
        <dt>الحالة</dt><dd>{{ $result->outcome->label() }}</dd>
        <dt>النسخة</dt><dd><span class="num">{{ $toArabic($result->version) }}</span></dd>
        <dt>وثّقها</dt><dd>{{ $result->author->name }}</dd>
        @if ($booking->openReview)
          <dt>المراجعة</dt><dd>{{ $booking->openReview->statusLabel() }}</dd>
        @endif
      </dl>
      @if ($booking->resultConflicts())
        <p class="note" role="status"><b>تعارض يحتاج مراجعة:</b> حالة الحجز «{{ $booking->statusLabel() }}» تختلف عن نتيجة الجلسة. لا يتغير أي منهما تلقائيًا.</p>
      @endif
      <div class="two items-start">
        <form method="POST" action="{{ route('staff.bookings.result.view', $booking->reference) }}" class="grid gap-2.5" aria-labelledby="view-title">
          @csrf
          <h3 id="view-title">اطلاع موثّق على المحتوى</h3>
          <p class="small muted">السبب والملاحظة ومحتوى التصحيحات لا تظهر إلا بعد تسجيل سبب الاطلاع واسمك ووقته.</p>
          <label for="view-why">سبب الاطلاع<textarea id="view-why" name="why" rows="2" maxlength="1000" required aria-describedby="view-why-hint"></textarea></label>
          <p id="view-why-hint" class="small muted">اكتب الغرض الإداري فقط، مثل «متابعة طلب تصحيح». لا تكتب اسم المستفيد أو حالته أو أي محتوى من الجلسة: يُحفظ السبب نصًا في سجل التدقيق ويظهر لكل مدير.</p>
          <button class="btn btn-g btn-s justify-self-start" type="submit">اطّلع على المحتوى</button>
        </form>
        @unless ($booking->openReview)
          <form method="POST" action="{{ route('staff.bookings.result.review', $booking->reference) }}" class="grid gap-2.5" aria-labelledby="review-title" data-confirm="فتح مراجعة لهذه النتيجة؟ تظهر للمستفيد «قيد المراجعة».">
            @csrf
            <h3 id="review-title">فتح مراجعة النتيجة</h3>
            <p class="small muted">بعد استيفاء إجراءات الجمعية. لا تتغير النتيجة إلا باعتماد تصحيح يقدمه المرشد.</p>
            <label for="review-why">سبب فتح المراجعة<textarea id="review-why" name="why" rows="2" maxlength="1000" required></textarea></label>
            <button class="btn btn-g btn-s justify-self-start" type="submit">افتح المراجعة</button>
          </form>
        @endunless
      </div>
    @endif
    @if ($resultHistory->isNotEmpty())
      <div class="list">
        @foreach ($resultHistory as $entry)
          <article class="item"><div class="col-span-full grid gap-1">
            <div class="sec-h"><h4>{{ $resultActions[$entry->action->value] ?? $entry->action->value }}</h4><span class="small muted num">{{ $time->localDate($entry->created_at) }} {{ $time->localTime($entry->created_at) }}</span></div>
            <p>{{ $entry->actor->name }}</p>
            @if ($entry->reason)<p>سبب الاطلاع: {{ $entry->reason }}</p>@endif
          </div></article>
        @endforeach
      </div>
    @endif
  </section>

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
