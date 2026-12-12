{{--
  The meeting part of a booking card. $meetingChannels maps a booking id to the channel that
  RtcChannel resolved on the server (RTC-07 F4, FRONTEND 2.1 and 2.2); without an entry the
  card keeps the external-link behaviour (LNK-4). The meeting page (R1) decides access again:
  nothing here is a security control, and no address, token or key of the media service is shown.
--}}
@php
    $meetingChannel = ($meetingChannels ?? [])[$booking->id] ?? null;
    // The viewer may open this booking's meeting: its own beneficiary, or an eligible provider (M-1).
    $mayJoin = $booking->relationLoaded('meetingLink');
@endphp
@if ($meetingChannel === \App\ResolvedMeetingChannel::Rtc)
  @php
      $nowUtc = \Carbon\CarbonImmutable::now('UTC');
      $deviceCheckFrom = $booking->starts_at->subSeconds(\App\Services\Rtc\RtcMeetingState::DEVICE_CHECK_SECONDS);
  @endphp
  <div class="grid gap-1" data-meeting-channel="rtc">
    <p class="small"><span class="pill role">جلسة عبر أنيس</span></p>
    @if ($nowUtc < $deviceCheckFrom)
      <p class="small muted">يمكنك فحص الأجهزة قبل الموعد بعشر دقائق.</p>
    @elseif ($mayJoin)
      <a class="btn btn-p btn-s justify-self-start" href="{{ route('rtc.meeting', $booking->id) }}">{{ $nowUtc < $booking->starts_at ? 'فحص الأجهزة' : 'الدخول إلى الجلسة' }}</a>
    @endif
  </div>
@elseif ($meetingChannel === \App\ResolvedMeetingChannel::RtcUnavailable)
  <p class="small muted" data-meeting-channel="rtc_unavailable" role="status">الجلسة المدمجة غير متاحة مؤقتًا، وستتواصل معك الجمعية.</p>
@elseif ($mayJoin && $booking->acceptsMeetingLink())
  {{-- LNK-4: the join link of a confirmed remote session that has not ended, for its own viewer only. --}}
  @if ($joinUrl = $booking->joinUrl())
    <a class="btn btn-p btn-s justify-self-start" href="{{ $joinUrl }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">انضم إلى الجلسة</a>
  @else
    <p class="small muted">رابط الجلسة قيد التجهيز.</p>
  @endif
@endif
