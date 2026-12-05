{{-- LNK-4: the join link of a confirmed remote session that has not ended, for its own viewer only. --}}
@if ($booking->relationLoaded('meetingLink') && $booking->acceptsMeetingLink())
  @if ($joinUrl = $booking->joinUrl())
    <a class="btn btn-p btn-s justify-self-start" href="{{ $joinUrl }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">انضم إلى الجلسة</a>
  @else
    <p class="small muted">رابط الجلسة قيد التجهيز.</p>
  @endif
@endif
