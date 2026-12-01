{{-- Refusals not tied to a field (key "availability"), and the bookings a refused change would affect (BKE-FR-22). --}}
@error('availability')
  <div class="note" role="alert">
    <p>{{ session('affected') && auth()->user()->cannot('manage-bookings') ? 'لا يمكن تطبيق هذا التعديل لأنه يمس حجوزات قائمة. أبلغ الإدارة بالأرقام التالية لمعالجتها، ثم أعد المحاولة. لم يُحفظ أي تغيير.' : $message }}</p>
    @if (session('affected'))
      <ul class="small">
        @foreach (session('affected') as $reference)
          <li>
            @if (str_starts_with($reference, 'ANS-') && auth()->user()->can('manage-bookings'))
              <a href="{{ route('staff.bookings.show', Str::before($reference, ' ')) }}"><bdi>{{ $reference }}</bdi></a>
            @else
              <bdi>{{ $reference }}</bdi>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </div>
@enderror
