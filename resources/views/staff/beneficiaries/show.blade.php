@php
    $isActive = $beneficiary->status === \App\AccountStatus::Active;
@endphp

<x-staff-layout :title="$beneficiary->name" :subtitle="$beneficiary->role->label().' · '.\App\PhoneNumber::format($beneficiary->phone)" active="ben">
  <div class="two items-start">

    <section class="grid gap-3.5">
      <a class="link justify-self-start small" href="{{ route('staff.beneficiaries.index') }}">→ كل المستفيدين</a>

      <div class="card grid gap-2">
        <h2 class="text-[1.15rem]">الحساب</h2>
        <p>الحالة: <b>{{ $isActive ? 'مفعّل' : 'موقوف' }}</b>@if ($beneficiary->patient) · مرافق لـ {{ $beneficiary->patient->name }}@endif</p>
        <form method="POST" action="{{ route('staff.beneficiaries.status', $beneficiary) }}" class="grid gap-2" novalidate>
          @csrf @method('PATCH')
          <input type="hidden" name="status" value="{{ $isActive ? 'suspended' : 'active' }}">
          <label for="status-reason">{{ $isActive ? 'سبب الإيقاف' : 'سبب إعادة التفعيل' }}
            <input id="status-reason" name="reason" value="{{ old('reason') }}" required @error('reason') aria-invalid="true" @enderror>
            <span class="err">@error('reason'){{ $message }}@enderror</span>
          </label>
          <button class="btn {{ $isActive ? 'btn-g' : 'btn-p' }} btn-s justify-self-start" type="submit">{{ $isActive ? 'إيقاف الحساب وإنهاء جلساته' : 'إعادة التفعيل' }}</button>
        </form>
      </div>

      <div class="card grid gap-2">
        <h2 class="text-[1.15rem]">السجل</h2>
        @forelse ($history as $entry)
          <p class="small"><b>{{ $entry->action->value }}</b> · {{ $entry->actor?->name ?? '—' }} · {{ $entry->created_at->locale('ar')->diffForHumans() }}@if ($entry->reason) · {{ $entry->reason }}@endif</p>
        @empty
          <p class="small muted">لا توجد عمليات مسجّلة.</p>
        @endforelse
      </div>
    </section>

    <section class="card grid content-start gap-3" aria-labelledby="pc-title">
      <h2 id="pc-title" class="text-[1.15rem]">تغيير رقم الجوال</h2>
      <p class="small muted">لا يُعتمد التغيير إلا بعد تحقق موثوق من الهوية. الاسم ومرجع الحجز أو تاريخه لا تكفي وحدها. يتغير الرقم فعلاً حين يدخل المستفيد بالرقم الجديد ويؤكده بالرمز، فتُنهى جلساته السابقة.</p>
      <span class="err" role="alert">@error('phone_change'){{ $message }}@enderror</span>

      @if (! $change)
        <form method="POST" action="{{ route('staff.beneficiaries.phone-change.store', $beneficiary) }}" class="grid gap-3" novalidate>
          @csrf
          <div class="grid gap-[5px]">
            <label for="new_phone" class="text-[.88rem] font-medium">الرقم الجديد</label>
            <div class="flex gap-2" dir="ltr">
              @if (count($countries) > 1)
                <select name="country" class="w-auto flex-none" aria-label="الدولة">
                  @foreach ($countries as $code)
                    <option value="{{ $code }}">{{ \App\PhoneNumber::COUNTRIES[$code]['flag'] }} +{{ $code }}</option>
                  @endforeach
                </select>
              @else
                <input type="hidden" name="country" value="{{ $countries[0] }}">
              @endif
              <input id="new_phone" name="new_phone" class="min-w-0 flex-1" inputmode="tel" placeholder="05XXXXXXXX" value="{{ old('new_phone') }}" autocomplete="off" required>
            </div>
            <span class="err">@error('new_phone'){{ $message }}@enderror</span>
          </div>
          <label for="pc-reason">سبب الطلب وكيف وصل
            <input id="pc-reason" name="reason" required>
          </label>
          <button class="btn btn-p btn-s justify-self-start" type="submit">سجّل الطلب</button>
        </form>
      @else
        <p>طلب مفتوح إلى <b class="num">{{ \App\PhoneNumber::format($change->new_phone) }}</b> · {{ $change->status->label() }}@if ($change->expires_at) · ينتهي {{ $change->expires_at->locale('ar')->diffForHumans() }}@endif</p>

        @if ($change->status === \App\PhoneChangeStatus::Pending)
          <form method="POST" action="{{ route('staff.beneficiaries.phone-change.approve', $beneficiary) }}" class="grid gap-3" novalidate>
            @csrf
            <label class="flex items-start gap-2"><input type="checkbox" name="identity_verified" value="1" class="mt-1"> تحققت من هوية صاحب الحساب تحققاً موثوقاً، ولا أعتمد على الاسم ومرجع الحجز أو تاريخه وحدها.</label>
            <span class="err">@error('identity_verified'){{ $message }}@enderror</span>
            <label for="verification_note">كيف تحققت من الهوية
              <input id="verification_note" name="verification_note" required>
              <span class="err">@error('verification_note'){{ $message }}@enderror</span>
            </label>
            <button class="btn btn-p btn-s justify-self-start" type="submit">اعتماد الطلب</button>
          </form>
        @endif

        <form method="POST" action="{{ route('staff.beneficiaries.phone-change.cancel', $beneficiary) }}" class="grid gap-2" novalidate>
          @csrf
          <label for="cancel-reason">سبب الإلغاء
            <input id="cancel-reason" name="reason" required>
          </label>
          <button class="btn btn-g btn-s justify-self-start" type="submit">إلغاء الطلب</button>
        </form>
      @endif
    </section>
  </div>
</x-staff-layout>
