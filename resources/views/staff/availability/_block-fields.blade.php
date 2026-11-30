{{-- Fields of a leave or a general closure: full days, or part of one day (Riyadh time). --}}
@php
    $live = $live ?? true;
    $o = fn (string $key, $default = null) => $live ? old($key, $default) : $default;
    $e = fn (string $key) => $live ? $errors->first($key) : null;
    $shape = $o('shape', $block ? ($block->isFullDays() ? 'days' : 'partial') : 'days');
    $prefix = $prefix ?? 'b';
@endphp
<fieldset class="grid gap-2.5">
  <legend>المدة</legend>
  <div class="checks">
    <label><input type="radio" name="shape" value="days" @checked($shape === 'days')> أيام كاملة</label>
    <label><input type="radio" name="shape" value="partial" @checked($shape === 'partial')> جزء من يوم</label>
  </div>
  <div class="grid gap-2.5 sm:grid-cols-2">
    <label for="{{ $prefix }}-start_date">من تاريخ (أيام كاملة)
      <input id="{{ $prefix }}-start_date" name="start_date" type="date" dir="ltr" value="{{ $o('start_date', $block?->start_date?->format('Y-m-d')) }}" @if ($e('start_date')) aria-invalid="true" @endif>
      <span class="err">{{ $e('start_date') }}</span>
    </label>
    <label for="{{ $prefix }}-end_date">إلى تاريخ (أيام كاملة)
      <input id="{{ $prefix }}-end_date" name="end_date" type="date" dir="ltr" value="{{ $o('end_date', $block?->end_date?->format('Y-m-d')) }}" @if ($e('end_date')) aria-invalid="true" @endif>
      <span class="err">{{ $e('end_date') }}</span>
    </label>
  </div>
  <div class="grid gap-2.5 sm:grid-cols-3">
    <label for="{{ $prefix }}-date">التاريخ (جزء من يوم)
      <input id="{{ $prefix }}-date" name="date" type="date" dir="ltr" value="{{ $o('date', $times['date'] ?? null) }}" @if ($e('date')) aria-invalid="true" @endif>
      <span class="err">{{ $e('date') }}</span>
    </label>
    <label for="{{ $prefix }}-start_time">من
      <input id="{{ $prefix }}-start_time" name="start_time" type="time" step="300" dir="ltr" value="{{ $o('start_time', $times['start'] ?? null) }}" @if ($e('start_time')) aria-invalid="true" @endif>
      <span class="err">{{ $e('start_time') }}</span>
    </label>
    <label for="{{ $prefix }}-end_time">إلى
      <input id="{{ $prefix }}-end_time" name="end_time" type="time" step="300" dir="ltr" value="{{ $o('end_time', $times['end'] ?? null) }}" @if ($e('end_time')) aria-invalid="true" @endif>
      <span class="err">{{ $e('end_time') }}</span>
    </label>
  </div>
</fieldset>
