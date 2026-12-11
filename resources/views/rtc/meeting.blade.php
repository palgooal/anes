{{--
    R1, the meeting page (ANIS-RTC-005-CONTRACTS R1). The server checks the participant and renders the
    state; the device check, the room and the countdown are the RTC-07 frontend, which reads R2.
    No token, identity or room name is rendered here.
--}}
<x-auth-layout title="جلسة الاجتماع">
    <section aria-labelledby="meeting-title" data-rtc-meeting data-state-url="{{ route('rtc.state', $booking) }}" data-server-time="{{ $state['server_time'] }}">
        <h1 id="meeting-title">جلسة الاجتماع</h1>
        @if ($state['channel'] === 'rtc')
            <p>موعد الجلسة: <time datetime="{{ $state['booking']['starts_at'] }}">{{ $state['booking']['starts_at'] }}</time></p>
            <p>تنتهي في: <time datetime="{{ $state['booking']['effective_ends_at'] }}">{{ $state['booking']['effective_ends_at'] }}</time></p>
        @elseif ($state['channel'] === 'link')
            <p>نُقلت هذه الجلسة إلى رابط اجتماع خارجي. افتح لوحة التحكم لعرض الرابط.</p>
        @elseif ($state['channel'] === 'rtc_unavailable')
            <p>الاجتماع المدمج غير متاح مؤقتًا، وستتواصل معك الجمعية.</p>
        @else
            <p>لا تتوفر جلسة اجتماع لهذا الحجز الآن.</p>
        @endif
    </section>
</x-auth-layout>
