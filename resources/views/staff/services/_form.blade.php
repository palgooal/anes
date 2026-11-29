{{--
  Fields of a service (SVC-DEC-02, DEC-007). The limits shown here help the user;
  the server decides (form request, then ServiceManager). In-person stays off while
  the server setting is disabled: the unchecked box sends 0 through the hidden input.
--}}
@php
    $remote = (bool) old('supports_remote', $service?->supports_remote ?? true);
    $inPerson = (bool) old('supports_in_person', $service?->supports_in_person ?? false);
@endphp

<label for="name">اسم الخدمة
  <input id="name" name="name" value="{{ old('name', $service?->name) }}" maxlength="150" required autocomplete="off"
    aria-describedby="name-hint" @error('name') aria-invalid="true" @enderror>
  <span class="small muted" id="name-hint">من ٣ إلى ١٥٠ حرفًا، ولا يتكرر اسم خدمة أخرى.</span>
  <span class="err">@error('name'){{ $message }}@enderror</span>
</label>

<label for="description">الوصف
  <textarea id="description" name="description" maxlength="1000" required aria-describedby="description-hint sensitive-description"
    @error('description') aria-invalid="true" @enderror>{{ old('description', $service?->description) }}</textarea>
  <span class="small muted" id="description-hint">من ١٠ إلى ١٠٠٠ حرف، نص عادي.</span>
  @include('staff.services._sensitive', ['id' => 'sensitive-description'])
  <span class="err">@error('description'){{ $message }}@enderror</span>
</label>

<label for="duration_minutes">مدة الجلسة بالدقائق
  <input id="duration_minutes" name="duration_minutes" type="number" inputmode="numeric" min="15" max="240" step="5" dir="ltr"
    value="{{ old('duration_minutes', $service?->duration_minutes ?? 45) }}" required aria-describedby="duration-hint" @error('duration_minutes') aria-invalid="true" @enderror>
  <span class="small muted" id="duration-hint">من ١٥ إلى ٢٤٠ دقيقة، بمضاعفات ٥.</span>
  <span class="err">@error('duration_minutes'){{ $message }}@enderror</span>
</label>

<fieldset aria-describedby="methods-hint">
  <legend>طرق التقديم المسموحة</legend>
  <div class="checks">
    <input type="hidden" name="supports_remote" value="0">
    <label><input type="checkbox" name="supports_remote" value="1" @checked($remote)> عن بُعد</label>
    <input type="hidden" name="supports_in_person" value="0">
    <label @class(['opacity-60' => ! $inPersonEnabled])>
      <input type="checkbox" name="supports_in_person" value="1" @checked($inPerson && $inPersonEnabled) @disabled(! $inPersonEnabled)> حضوري
    </label>
  </div>
  <span class="small muted" id="methods-hint">
    طريقة واحدة على الأقل.@unless ($inPersonEnabled) الجلسات الحضورية غير متاحة حتى اعتماد الجمعية.@endunless
  </span>
  <span class="err">@error('supports_remote'){{ $message }}@enderror</span>
  <span class="err">@error('supports_in_person'){{ $message }}@enderror</span>
</fieldset>

