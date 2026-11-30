{{-- Refusals not tied to a field (key "availability"), and the bookings a refused change would affect (BKE-FR-22). --}}
@error('availability')
  <div class="note" role="alert">
    <p>{{ $message }}</p>
    @if (session('affected'))
      <ul class="small">
        @foreach (session('affected') as $reference)
          <li><span class="num">{{ $reference }}</span></li>
        @endforeach
      </ul>
    @endif
  </div>
@enderror
