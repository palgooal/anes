{{-- Fields of a weekly rule. The server decides (AvailabilityService); these limits only help. --}}
@php
    $live = $live ?? true;
    $o = fn (string $key, $default = null) => $live ? old($key, $default) : $default;
    $e = fn (string $key) => $live ? $errors->first($key) : null;
    $weekdays = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $method = $o('delivery_method', $rule?->delivery_method?->value ?? 'remote');
@endphp
<div class="grid gap-2.5 sm:grid-cols-3">
  <label for="weekday">اليوم
    <select id="weekday" name="weekday" required @if ($e('weekday')) aria-invalid="true" @endif>
      @foreach ($weekdays as $value => $label)
        <option value="{{ $value }}" @selected((string) $o('weekday', $rule?->weekday) === (string) $value)>{{ $label }}</option>
      @endforeach
    </select>
    <span class="err">{{ $e('weekday') }}</span>
  </label>
  <label for="start_time">من
    <input id="start_time" name="start_time" type="time" step="300" dir="ltr" required value="{{ $o('start_time', $rule?->startTime()) }}" @if ($e('start_time')) aria-invalid="true" @endif>
    <span class="err">{{ $e('start_time') }}</span>
  </label>
  <label for="end_time">إلى
    <input id="end_time" name="end_time" type="time" step="300" dir="ltr" required value="{{ $o('end_time', $rule?->endTime()) }}" @if ($e('end_time')) aria-invalid="true" @endif>
    <span class="err">{{ $e('end_time') }}</span>
  </label>
  <label for="effective_from">يسري من
    <input id="effective_from" name="effective_from" type="date" dir="ltr" required value="{{ $o('effective_from', $rule?->effectiveFrom() ?? $today ?? '') }}" @if ($e('effective_from')) aria-invalid="true" @endif>
    <span class="err">{{ $e('effective_from') }}</span>
  </label>
  <label for="effective_to">حتى (اختياري)
    <input id="effective_to" name="effective_to" type="date" dir="ltr" value="{{ $o('effective_to', $rule?->effectiveTo()) }}" aria-describedby="effective-to-hint" @if ($e('effective_to')) aria-invalid="true" @endif>
    <span class="small muted" id="effective-to-hint">لفترة ليوم واحد فقط، اجعل التاريخين متساويين.</span>
    <span class="err">{{ $e('effective_to') }}</span>
  </label>
  <label for="delivery_method">طريقة التقديم
    <select id="delivery_method" name="delivery_method" required @if ($e('delivery_method')) aria-invalid="true" @endif>
      @foreach ($methods as $option)
        <option value="{{ $option->value }}" @selected($method === $option->value) @disabled(! $option->isEnabled())>{{ $option->label() }}{{ $option->isEnabled() ? '' : ' (غير متاحة)' }}</option>
      @endforeach
    </select>
    <span class="err">{{ $e('delivery_method') }}</span>
  </label>
</div>
<p class="small muted">الأوقات بتوقيت الرياض، بمضاعفات ٥ دقائق، ولا تتجاوز منتصف الليل.</p>
