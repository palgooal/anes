<x-staff-layout title="جاهزية الحجز" subtitle="حالة بوابة الحجز، للعرض فقط" active="bk">
  @include('staff.bookings._nav', ['current' => 'readiness'])

  <div class="kpis">
    @foreach (['الجاهزية' => [$gate['ready'], 'جاهزة', 'غير جاهزة'], 'التفعيل' => [$gate['enabled'], ['demo' => 'تجريبي', 'live' => 'حقيقي', 'off' => ''][$gate['mode']], 'معطّل'], 'البوابة' => [$gate['open'], 'مفتوحة', 'مغلقة']] as $label => [$ok, $yes, $no])
      <div class="kpi" style="--k: {{ $ok ? 'var(--ok)' : 'var(--line)' }}"><b>{{ $ok ? $yes : $no }}</b><span>{{ $label }}</span></div>
    @endforeach
  </div>

  <section class="card grid gap-2.5" aria-labelledby="conditions">
    <h2 id="conditions" class="text-[1.15rem]">الشروط التقنية</h2>
    <dl class="kv">
      @foreach (['فحص الأثر الحقيقي للتعديلات على الحجوزات' => $gate['impact'], 'مسار معالجة الحجوزات المتأثرة' => $gate['review']] + $checks as $label => $ok)
        <dt>{{ $label }}</dt><dd><span @class(['pill', 'ok' => $ok, 'wait' => ! $ok])>{{ $ok ? 'متحقق' : 'غير متحقق' }}</span></dd>
      @endforeach
    </dl>
  </section>

  {{--
    FRONTEND 2.7 (N-01, C-01; RTC-07 F4 decision 2): the central default meeting channel, read and
    changed through R12 (resources/js/staff/meeting-settings.js). R12 checks manage-meeting-channel
    and RtcChannelSetting checks it again under lock; hiding the card decides nothing. The technical
    switch is shown only, and no key, secret or server address reaches this page (N-01-C08).
  --}}
  @can('manage-meeting-channel')
    <section class="card grid gap-3" aria-labelledby="meeting-channel-title" data-meeting-settings data-url="{{ route('staff.settings.meetings', [], false) }}" data-time-zone="{{ $timeZone }}">
      <h2 id="meeting-channel-title" class="text-[1.15rem]">وسيلة الاجتماع</h2>
      <dl class="kv">
        <dt>مفتاح التشغيل التقني</dt>
        <dd><span class="pill wait" data-field="switch">جارٍ التحميل…</span> <span class="small muted">يُدار تقنيًا ولا يمكن تغييره من هنا.</span></dd>
        <dt>الوسيلة الفعلية للحجوزات الجديدة</dt><dd data-field="effective">—</dd>
      </dl>
      <form class="grid gap-2.5" data-field="form" novalidate>
        <fieldset class="grid gap-1.5" data-field="choices" disabled>
          <legend>الوسيلة الافتراضية للحجوزات الجديدة</legend>
          <label class="flex items-center gap-2"><input type="radio" name="default_channel" value="rtc"> جلسة أنيس</label>
          <label class="flex items-center gap-2"><input type="radio" name="default_channel" value="link"> رابط خارجي</label>
        </fieldset>
        <label for="meeting-channel-reason">سبب التغيير
          <textarea id="meeting-channel-reason" name="reason" rows="2" minlength="10" maxlength="500" required disabled></textarea>
        </label>
        <p class="small muted">يسري التغيير على الحجوزات التي تُؤكَّد بعد الحفظ فقط، ولا يغيّر وسيلة أي حجز قائم.</p>
        <button class="btn btn-p btn-s justify-self-start" type="submit" disabled>احفظ الإعداد</button>
      </form>
      <p class="small muted" data-field="message" role="status" aria-live="polite"></p>
      <section class="grid gap-1.5" aria-labelledby="meeting-channel-history">
        <h3 id="meeting-channel-history" class="text-[1rem]">سجل التغييرات</h3>
        <ul class="small m-0 grid gap-1 ps-4.5" data-field="history"></ul>
      </section>
      <noscript><p class="small muted">يتطلب تغيير هذا الإعداد تفعيل JavaScript.</p></noscript>
    </section>
  @endcan

  <p class="note"><b>قبل أي عرض:</b> وضع العرض يفصل الحجوزات ورسائلها، ولا يعزل بيانات النظام كاملة ولا رموز الدخول. يلزم للعرض قاعدة مستقلة ببيانات وهمية وأرقام مصرح بها فقط.</p>

  <section class="card grid gap-2.5" aria-labelledby="before-live">
    <h2 id="before-live" class="text-[1.15rem]">قبل التشغيل الحقيقي</h2>
    <p class="note">{{ config('anis_booking.live_approved') === true ? 'اعتُمد التشغيل الحقيقي في الكود.' : 'التشغيل الحقيقي مغلق، ولا يفتحه أي إعداد على الخادم قبل اعتماده.' }} البنود التالية لا يتحقق منها النظام آليًا، وتحتاج اعتماد صاحب المشروع.</p>
    <ul class="small m-0 grid gap-1 ps-4.5">
      <li>اختبار MariaDB 11.4 المعزول (مؤجل، لم يُنفّذ)</li>
      <li>النسخ الاحتياطي اليومي والتحقق من الاستعادة</li>
      <li>توثيق نشاط الجمعية لدى Meta وقالبا الرمز والتأكيد</li>
      <li>خدمات الإطلاق والمرشدون وأوقاتهم من الجمعية</li>
      <li>موافقة الجمعية على القرارات المؤقتة، ومنها التذكير اليدوي</li>
    </ul>
  </section>
</x-staff-layout>
