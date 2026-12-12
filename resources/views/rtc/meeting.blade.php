{{--
    R1, the meeting page (ANIS-RTC-005-CONTRACTS R1; FRONTEND 2.3; RTC-07 F1). The server checks the
    participant and renders the state; resources/js/rtc.js runs states A to D from R2 (lobby, call,
    reconnecting, ended). No token, identity, join id or room name is rendered here: they exist only
    in the script's memory after R3. URLs are relative, so the page works behind the TLS proxy.
--}}
@inject('businessTime', 'App\Services\Availability\BusinessTime')
@php
    $localTime = fn (?string $at) => $at === null ? '' : \Carbon\CarbonImmutable::parse($at)->setTimezone($businessTime->zone())->format('Y-m-d H:i');
    $joinPlaceholder = str_repeat('0', 43);
    $deviceKinds = ['videoinput' => 'الكاميرا', 'audioinput' => 'الميكروفون', 'audiooutput' => 'السماعة'];
@endphp
<x-rtc-layout title="جلسة الاجتماع" :role="$state['role']">
  @if ($state['channel'] === 'rtc')
    <section aria-labelledby="meeting-title" class="flex flex-1 flex-col"
      data-rtc-meeting
      data-role="{{ $state['role'] }}"
      data-state-url="{{ route('rtc.state', $booking, false) }}"
      data-join-url="{{ route('rtc.join', $booking, false) }}"
      data-leave-url="{{ route('rtc.leave', $booking, false) }}"
      data-activate-url="{{ str_replace($joinPlaceholder, '__JOIN__', route('rtc.activate', $joinPlaceholder, false)) }}"
      @if ($state['role'] === 'provider')
        data-extend-url="{{ route('rtc.extend', $booking, false) }}"
      @endif
      data-time-zone="{{ $businessTime->zone()->getName() }}"
      data-server-time="{{ $state['server_time'] }}">
      <h1 id="meeting-title" class="sr-only">جلسة الاجتماع</h1>
      <p data-status role="status" aria-live="polite" class="px-4 pt-3 text-center text-[.92rem] text-muted sm:px-6"></p>

      {{-- A: before the session --}}
      <div data-panel="lobby" hidden class="mx-auto grid w-full max-w-[34rem] gap-5 px-4 py-6">
        <div class="card grid gap-4">
          <h2 class="text-[1.2rem] font-bold">الاستعداد للجلسة</h2>
          <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-[.95rem]">
            <dt class="text-muted">بداية الموعد</dt>
            <dd><time datetime="{{ $state['booking']['starts_at'] }}"><bdi dir="ltr">{{ $localTime($state['booking']['starts_at']) }}</bdi></time></dd>
            <dt class="text-muted">نهاية الموعد</dt>
            <dd><time datetime="{{ $state['booking']['effective_ends_at'] }}"><bdi dir="ltr">{{ $localTime($state['booking']['effective_ends_at']) }}</bdi></time></dd>
          </dl>

          @if ($state['role'] === 'beneficiary')
            <fieldset class="grid gap-2" data-mode>
              <legend class="mb-1 font-display font-semibold">طريقة الجلسة</legend>
              <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line px-4 py-2.5 has-checked:border-role has-checked:bg-surface">
                <input type="radio" name="mode" value="video" checked class="accent-role"> صوت وصورة
              </label>
              <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line px-4 py-2.5 has-checked:border-role has-checked:bg-surface">
                <input type="radio" name="mode" value="audio" class="accent-role"> صوت فقط
              </label>
              <p class="text-[.82rem] text-muted">يُعتمد اختيارك عند دخولك الأول إلى الجلسة.</p>
            </fieldset>
          @endif

          {{-- Device check (F2): local only; nothing here is sent before the session starts. --}}
          <div class="grid gap-3" data-preview-area>
            <video data-preview class="preview hidden aspect-video w-full rounded-xl bg-[#06171a] object-cover" muted playsinline autoplay></video>
            <button type="button" class="btn btn-ghost" data-preview-start>تجربة الكاميرا والميكروفون</button>
            <p data-permission-help hidden class="alert alert-warn" role="alert"></p>
            <div data-device-check hidden class="grid gap-3">
              @foreach ($deviceKinds as $kind => $label)
                <label class="grid gap-1 text-[.92rem]" data-picker-row="{{ $kind }}">
                  <span class="font-display font-semibold">{{ $label }}</span>
                  <select class="field" data-picker="{{ $kind }}"></select>
                </label>
                @if ($kind === 'audioinput')
                  <div class="grid gap-1 text-[.92rem]">
                    <span id="level-label" class="text-muted">مستوى صوت الميكروفون</span>
                    <meter data-level class="level" min="0" max="1" low="0.05" high="0.85" optimum="0.4" value="0" aria-labelledby="level-label"></meter>
                  </div>
                @endif
              @endforeach
              <p data-speaker-note hidden class="text-[.82rem] text-muted">لا يتيح متصفحك اختيار السماعة من الصفحة، فيُستخدم جهاز الإخراج الافتراضي. يمكنك تغييره من إعدادات الصوت في جهازك.</p>
              <button type="button" class="btn btn-ghost" data-test-tone>تشغيل صوت تجريبي</button>
            </div>
          </div>

          <p data-lobby-note class="text-[.9rem] text-muted"></p>
          <button type="button" class="btn btn-primary" data-join disabled>الدخول إلى الجلسة</button>
        </div>
      </div>

      {{-- B: in the session, with C as an overlay --}}
      <div data-panel="stage" hidden class="flex flex-1 flex-col">
        {{-- Countdown and extension notice (FRONTEND 2.5; F3): from the server clock and R2 only. --}}
        <div class="callbar">
          <p class="countdown" data-countdown data-stage="normal">
            <span data-countdown-label>الوقت المتبقي</span>
            <time data-countdown-time><bdi dir="ltr">--:--:--</bdi></time>
          </p>
          @if ($state['role'] === 'beneficiary')
            <div data-extension-banner hidden class="banner" role="status">
              <p data-extension-banner-text></p>
              <button type="button" class="banner-close" data-extension-banner-close aria-label="إخفاء الإشعار">×</button>
            </div>
          @endif
        </div>
        <p data-announce class="sr-only" aria-live="polite"></p>
        <div class="stage">
          <video data-remote-video class="stage-remote" playsinline autoplay hidden></video>
          <p data-remote-placeholder class="stage-placeholder"></p>
          <video data-local-video class="stage-self" muted playsinline autoplay hidden></video>
          <div data-audio hidden></div>

          <div data-panel="reconnecting" hidden class="overlay" role="alert">
            <div class="grid justify-items-center gap-4">
              <span class="spinner" data-reconnecting-spinner aria-hidden="true"></span>
              <p data-reconnecting-text class="font-display text-[1.05rem]"></p>
              <button type="button" class="btn btn-primary" data-rejoin hidden>إعادة الدخول</button>
            </div>
          </div>
        </div>

        <div class="toolbar" role="toolbar" aria-label="أدوات الجلسة">
          <button type="button" class="tool" data-toggle="microphone" aria-pressed="true" aria-label="الميكروفون" disabled>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>
          </button>
          <button type="button" class="tool" data-toggle="camera" aria-pressed="true" aria-label="الكاميرا" disabled>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/></svg>
          </button>
          <button type="button" class="tool" data-devices aria-haspopup="dialog" aria-label="الأجهزة" disabled>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/></svg>
          </button>
          @if ($state['role'] === 'provider')
            <button type="button" class="tool tool-extend" data-extend aria-haspopup="dialog" hidden>
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9 2h6"/></svg>
              <span>تمديد الجلسة</span>
            </button>
          @endif
          <button type="button" class="tool tool-leave" data-leave aria-label="مغادرة الجلسة">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 15c5-5 13-5 18 0l-3 3-3-2v-3a9 9 0 0 0-6 0v3l-3 2z"/></svg>
          </button>
        </div>
      </div>

      {{-- D: ended, unavailable or left --}}
      <div data-panel="ended" hidden class="mx-auto grid w-full max-w-[34rem] gap-4 px-4 py-10 text-center">
        <p data-ended-message class="font-display text-[1.15rem]"></p>
        <div class="flex flex-wrap justify-center gap-3">
          <button type="button" class="btn btn-primary" data-rejoin hidden>العودة إلى الجلسة</button>
          <a href="{{ route('dashboard', [], false) }}" class="btn btn-ghost">لوحة التحكم</a>
        </div>
      </div>

      <dialog data-leave-dialog class="m-auto w-[min(26rem,calc(100%-2rem))] rounded-card bg-bg p-6 text-ink backdrop:bg-black/50" aria-labelledby="leave-title">
        <h2 id="leave-title" class="mb-2 text-[1.1rem] font-bold">مغادرة الجلسة؟</h2>
        <p class="mb-5 text-[.95rem] text-muted">يمكنك العودة إلى الجلسة قبل انتهاء موعدها.</p>
        <div class="flex justify-end gap-3">
          <button type="button" class="btn btn-ghost" data-leave-cancel>البقاء</button>
          <button type="button" class="btn btn-danger" data-leave-confirm>مغادرة</button>
        </div>
      </dialog>

      @if ($state['role'] === 'provider')
        {{-- Extension (FRONTEND 2.5; F3): one choice, one confirmation; R5 decides. --}}
        <dialog data-extend-dialog class="m-auto w-[min(26rem,calc(100%-2rem))] rounded-card bg-bg p-6 text-ink backdrop:bg-black/50" aria-labelledby="extend-title">
          <h2 id="extend-title" class="mb-2 text-[1.1rem] font-bold">تمديد الجلسة</h2>
          <p class="mb-4 text-[.92rem] text-muted">يمكن تمديد الجلسة مرة واحدة. لا يُطلب من المستفيد الموافقة، ويصله إشعار بالموعد الجديد.</p>
          <fieldset class="grid gap-2">
            <legend class="sr-only">مدة التمديد</legend>
            @foreach ([5 => '5 دقائق', 10 => '10 دقائق', 15 => '15 دقيقة'] as $minutes => $label)
              <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line px-4 py-2.5 has-checked:border-role has-checked:bg-surface">
                <input type="radio" name="extend-minutes" value="{{ $minutes }}" class="accent-role" data-extend-minutes> {{ $label }}
              </label>
            @endforeach
          </fieldset>
          <p data-extend-status role="status" aria-live="polite" class="mt-3 min-h-[1.5em] text-[.9rem] text-muted"></p>
          <div class="mt-2 flex justify-end gap-3">
            <button type="button" class="btn btn-ghost" data-extend-cancel>إلغاء</button>
            <button type="button" class="btn btn-primary" data-extend-confirm>تأكيد التمديد</button>
          </div>
        </dialog>
      @endif

      {{-- In-call device switch (FRONTEND 2.4; F2): the same pickers as the device check. --}}
      <dialog data-devices-dialog class="m-auto w-[min(26rem,calc(100%-2rem))] rounded-card bg-bg p-6 text-ink backdrop:bg-black/50" aria-labelledby="devices-title">
        <h2 id="devices-title" class="mb-4 text-[1.1rem] font-bold">الأجهزة</h2>
        <div class="grid gap-3">
          @foreach ($deviceKinds as $kind => $label)
            <label class="grid gap-1 text-[.92rem]" data-call-picker-row="{{ $kind }}">
              <span class="font-display font-semibold">{{ $label }}</span>
              <select class="field" data-call-picker="{{ $kind }}"></select>
            </label>
          @endforeach
          <p data-call-speaker-note hidden class="text-[.82rem] text-muted">لا يتيح متصفحك اختيار السماعة من الصفحة، فيُستخدم جهاز الإخراج الافتراضي.</p>
          <p data-devices-status role="status" aria-live="polite" class="min-h-[1.5em] text-[.9rem] text-muted"></p>
        </div>
        <div class="mt-4 flex justify-end">
          <button type="button" class="btn btn-ghost" data-devices-close>إغلاق</button>
        </div>
      </dialog>

      <noscript><p class="alert alert-warn m-4">يحتاج الاجتماع إلى تفعيل JavaScript في المتصفح.</p></noscript>
    </section>
  @else
    <section aria-labelledby="meeting-title" class="mx-auto grid w-full max-w-[34rem] gap-4 px-4 py-10 text-center">
      <h1 id="meeting-title" class="text-[1.3rem] font-bold">جلسة الاجتماع</h1>
      @if ($state['channel'] === 'link')
        <p>نُقلت هذه الجلسة إلى رابط اجتماع خارجي. افتح لوحة التحكم لعرض الرابط.</p>
      @elseif ($state['channel'] === 'rtc_unavailable')
        <p>الاجتماع المدمج غير متاح مؤقتًا، وستتواصل معك الجمعية.</p>
      @else
        <p>لا تتوفر جلسة اجتماع لهذا الحجز الآن.</p>
      @endif
      <a href="{{ route('dashboard', [], false) }}" class="btn btn-ghost justify-self-center">لوحة التحكم</a>
    </section>
  @endif
</x-rtc-layout>
