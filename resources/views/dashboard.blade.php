{{-- The first page of every role (DashboardController). Each role receives its own data only. --}}
@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $user = auth()->user();
    [$title, $subtitle] = match ($panel) {
        'admin' => ['لوحة الإدارة', 'الحجوزات والفريق'],
        'provider' => ['مرحباً بك', 'مواعيدك المسندة إليك'],
        'beneficiary' => ['مرحباً، '.$user->name, 'صفحتك الخاصة في خدمة الدعم والمساندة'],
        default => ['مرحباً بك', $user->role->label()],
    };
@endphp

<x-staff-layout :title="$title" :subtitle="$subtitle" :active="$panel === 'admin' ? 'ov' : 'home'" :pending-count="$pendingCount ?? 0">
  @if ($panel === 'beneficiary')
    <x-slot:actions>
      <a class="btn btn-wa btn-s" href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener noreferrer">اطلب خدمة عبر واتساب</a>
    </x-slot:actions>
  @endif

  @if ($panel === 'beneficiary')
    @if (config('anis_booking.mode') === 'demo')
      <p class="note"><b>تشغيل تجريبي.</b> تظهر هنا الحجوزات التجريبية فقط.</p>
    @endif
    <section class="grid gap-3" aria-labelledby="next-title">
      <div class="sec-h"><h2 id="next-title">مواعيدك القادمة</h2><a class="btn btn-g btn-s" href="{{ route('portal.bookings') }}">كل حجوزاتي</a></div>
      <div class="list">
        @forelse ($upcoming as $booking)
          @include('staff.bookings._row')
        @empty
          @if ($ownedCount === 0)
            <p class="empty">لا توجد حجوزات في قائمتك بعد. أضف حجزك برقمه المرجعي من صفحة «حجوزاتي».</p>
          @else
            <p class="empty">لا توجد مواعيد قادمة.</p>
          @endif
        @endforelse
      </div>
    </section>
  @elseif ($panel === 'admin')
    @foreach ($kinds as $kind => $totals)
      <section class="grid gap-3" aria-labelledby="totals-{{ $kind }}">
        <div class="sec-h">
          <h2 id="totals-{{ $kind }}">{{ $kind === 'demo' ? 'الحجوزات التجريبية' : 'الحجوزات الحقيقية' }}</h2>
          <a class="btn btn-g btn-s" href="{{ route('staff.bookings.index', $kind === 'demo' ? ['kind' => 'demo'] : []) }}">عرض الحجوزات</a>
        </div>
        @if ($kind === 'demo')
          <p class="note"><b>تشغيل تجريبي.</b> لا تدخل هذه الأعداد ضمن الحجوزات الحقيقية.</p>
        @endif
        <div class="kpis">
          @foreach ([['upcoming', 'حجوزات قادمة', 'var(--accent)'], ['today', 'جلسات اليوم', 'var(--spirit)'], ['assign', 'بانتظار الإسناد', 'var(--sun)'], ['attention', 'تحتاج معالجة', 'var(--coral)']] as [$key, $label, $color])
            <div class="kpi" style="--k: {{ $color }}" data-kpi="{{ $kind }}-{{ $key }}"><b>{{ $toArabic($totals[$key]) }}</b><span>{{ $label }}</span></div>
          @endforeach
        </div>
      </section>
    @endforeach

    <section class="grid gap-3" aria-labelledby="team-title">
      <div class="sec-h">
        <h2 id="team-title">الفريق المفعّل حسب الدور</h2>
        <a class="btn btn-g btn-s" href="{{ route('staff.team') }}">إدارة الفريق</a>
      </div>
      <div class="kpis">
        @foreach ($team as $member)
          <div class="kpi" data-kpi="team-{{ $member['role'] }}"><b>{{ $toArabic($member['total']) }}</b><span>{{ $member['label'] }}</span></div>
        @endforeach
        <div class="kpi" style="--k: var(--coral)" data-kpi="team-pending"><b>{{ $toArabic($pendingCount) }}</b><span>طلبات انضمام بانتظار الموافقة</span></div>
      </div>
    </section>
  @elseif ($panel === 'provider')
    @foreach ($kinds as $kind => $data)
      @if ($kind === 'demo')
        <p class="note"><b>تشغيل تجريبي.</b> المواعيد التالية تجريبية ومنفصلة عن مواعيدك الحقيقية.</p>
      @endif
      <div class="kpis">
        @foreach ([['upcomingCount', 'مواعيد قادمة', 'var(--accent)'], ['todayCount', 'جلسات اليوم', 'var(--role)'], ['completedCount', 'جلسات مكتملة', 'var(--ok)']] as [$key, $label, $color])
          <div class="kpi" style="--k: {{ $color }}" data-kpi="{{ $kind }}-{{ $key }}"><b>{{ $toArabic($data[$key]) }}</b><span>{{ $label }}{{ $kind === 'demo' ? ' (تجريبي)' : '' }}</span></div>
        @endforeach
      </div>
      <div class="two items-start">
        @foreach ([['upcoming', 'المواعيد القادمة', 'لا توجد مواعيد مسندة إليك.'], ['past', 'المواعيد السابقة', 'لا توجد مواعيد سابقة.']] as [$key, $heading, $empty])
          <section class="grid gap-3" aria-labelledby="{{ $kind }}-{{ $key }}">
            <h2 id="{{ $kind }}-{{ $key }}" class="text-[1.15rem]">{{ $heading }}{{ $kind === 'demo' ? ' (تجريبي)' : '' }}</h2>
            <div class="list">
              @forelse ($data[$key] as $booking)
                @include('staff.bookings._row', ['meetingChannels' => $data['meetingChannels']])
              @empty
                <p class="empty">{{ $empty }}</p>
              @endforelse
            </div>
          </section>
        @endforeach
      </div>
    @endforeach
  @else
    <p class="empty">لا توجد مهام متاحة لحسابك حاليًا.</p>
  @endif
</x-staff-layout>
