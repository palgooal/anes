{{-- Reason and the 24-hour exception (BKE-FR-16). $form tells which form failed. --}}
@if ($late)
  <p class="note">الموعد بعد أقل من ٢٤ ساعة، فيلزم استثناء إداري موثق في سجل التدقيق.</p>
  <label class="chk" for="{{ $form }}-exception"><input id="{{ $form }}-exception" type="checkbox" name="exception" value="1" @checked(old('form') === $form && old('exception'))> أؤكد الاستثناء من مهلة ٢٤ ساعة</label>
@endif
@if ($late || $form === 'cancel')
  <label for="{{ $form }}-reason">السبب
    <textarea id="{{ $form }}-reason" name="reason" maxlength="500" required class="min-h-[64px]" aria-describedby="{{ $form }}-sensitive">{{ old('form') === $form ? old('reason') : '' }}</textarea>
    <span class="small muted">من ١٠ إلى ٥٠٠ حرف. يُحفظ في سجل التدقيق.</span>
    @include('staff.services._sensitive', ['id' => $form.'-sensitive'])
  </label>
@endif
