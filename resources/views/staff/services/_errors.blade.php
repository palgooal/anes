{{-- Business refusals not tied to a form field (key "catalog"), e.g. a lost permission. --}}
@error('catalog')
  <p class="note" role="alert">{{ $message }}</p>
@enderror
