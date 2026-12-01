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
