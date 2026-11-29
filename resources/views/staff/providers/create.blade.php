<x-staff-layout title="إنشاء ملف مقدم خدمة" subtitle="لحساب قائم في الفريق" active="svc">
  @include('staff.services._nav', ['current' => 'providers'])
  @include('staff.services._errors')

  <form method="POST" action="{{ route('staff.providers.store') }}" class="card grid max-w-[680px] gap-3.5" novalidate aria-labelledby="form-title">
    @csrf
    <h2 id="form-title" class="text-[1.15rem]">بيانات الملف</h2>
    <p class="info">يُنشأ الملف لحساب مفعّل من المرشدين أو المستشارين الفقهيين. لا يُنشئ حسابًا جديدًا، ولا يمنح أهلية لأي خدمة.</p>

    @if ($accounts->isEmpty())
      <p class="empty">لا توجد حسابات يمكن إنشاء ملف لها الآن.
        @can('manage-team')<a href="{{ route('staff.team') }}">إدارة الفريق</a>@endcan</p>
    @else
      <label for="user_id">الحساب
        <select id="user_id" name="user_id" required @error('user_id') aria-invalid="true" @enderror>
          @foreach ($accounts as $account)
            <option value="{{ $account->id }}" @selected((string) old('user_id') === (string) $account->id)>{{ $account->name }} · {{ $account->role->label() }}</option>
          @endforeach
        </select>
        <span class="err">@error('user_id'){{ $message }}@enderror</span>
      </label>

      <label for="specialization">التخصص
        <input id="specialization" name="specialization" value="{{ old('specialization') }}" maxlength="150" required autocomplete="off"
          aria-describedby="specialization-hint sensitive-specialization" @error('specialization') aria-invalid="true" @enderror>
        <span class="small muted" id="specialization-hint">من ٣ إلى ١٥٠ حرفًا. يُعرض في الملف، ولا يحدد الأهلية.</span>
        @include('staff.services._sensitive', ['id' => 'sensitive-specialization'])
        <span class="err">@error('specialization'){{ $message }}@enderror</span>
      </label>

      <div class="flex flex-wrap gap-2">
        <button class="btn btn-p" type="submit">أنشئ الملف</button>
        <a class="btn btn-g" href="{{ route('staff.providers.index') }}">إلغاء</a>
      </div>
    @endif
  </form>
</x-staff-layout>
