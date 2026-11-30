<label for="reason">السبب
  <textarea id="reason" name="reason" maxlength="500" required class="min-h-[64px]" aria-describedby="reason-hint sensitive-reason" @error('reason') aria-invalid="true" @enderror>{{ $value }}</textarea>
  <span class="small muted" id="reason-hint">من ١٠ إلى ٥٠٠ حرف. يظهر لمقدمي الخدمة.</span>
  @include('staff.services._sensitive', ['id' => 'sensitive-reason'])
  <span class="err">@error('reason'){{ $message }}@enderror</span>
</label>
