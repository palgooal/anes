{{-- The result fields (SR-1). Nothing typed is ever refilled from the session. --}}
<fieldset class="grid gap-2">
  <legend class="text-[.88rem] font-medium">حالة الجلسة</legend>
  @foreach (\App\SessionOutcome::cases() as $outcome)
    <label class="chk" for="{{ $prefix }}-outcome-{{ $outcome->value }}"><input id="{{ $prefix }}-outcome-{{ $outcome->value }}" type="radio" name="outcome" value="{{ $outcome->value }}" required> {{ $outcome->label() }}</label>
  @endforeach
  <span class="err">@error('outcome'){{ $message }}@enderror</span>
</fieldset>
<label for="{{ $prefix }}-reason">السبب (مطلوب إذا لم تكتمل الجلسة أو لم تنعقد)
  <textarea id="{{ $prefix }}-reason" name="reason" rows="2" maxlength="1000" @error('reason') aria-invalid="true" @enderror></textarea>
  <span class="err">@error('reason'){{ $message }}@enderror</span>
</label>
<label for="{{ $prefix }}-note">ملاحظة سرية (اختيارية)
  <textarea id="{{ $prefix }}-note" name="note" rows="4" maxlength="5000" @error('note') aria-invalid="true" @enderror></textarea>
  <span class="err">@error('note'){{ $message }}@enderror</span>
</label>
