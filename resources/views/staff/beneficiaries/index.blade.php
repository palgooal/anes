@php
    $statusLabels = [
        'pending' => ['بانتظار التفعيل', 'wait'],
        'active' => ['مفعّل', 'ok'],
        'suspended' => ['موقوف', 'cx'],
    ];
    $filters = ['' => 'الكل', 'active' => 'مفعّل', 'suspended' => 'موقوف'];
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
@endphp

<x-staff-layout title="حسابات المستفيدين" subtitle="تسجيل المرضى والمرافقين، وإيقاف الحسابات، وتغيير الرقم بعد التحقق من الهوية" active="ben">
  <div class="two items-start">

    <section class="grid gap-3.5" aria-labelledby="ben-title">
      <h2 id="ben-title" class="sr-only">المستفيدون</h2>

      <div class="grid gap-3">
        <nav class="filter-links" aria-label="تصفية حسب الحالة">
          @foreach ($filters as $key => $label)
            <a href="{{ route('staff.beneficiaries.index', array_filter(['status' => $key, 'q' => $search])) }}" @class(['on' => ($status?->value ?? '') === $key])>{{ $label }}</a>
          @endforeach
        </nav>
        <form method="GET" action="{{ route('staff.beneficiaries.index') }}" class="search" role="search">
          @if ($status)
            <input type="hidden" name="status" value="{{ $status->value }}">
          @endif
          <label for="q" class="sr-only">ابحث في المستفيدين</label>
          <input id="q" name="q" type="search" value="{{ $search }}" placeholder="ابحث بالاسم أو الجوال…">
          <button class="btn btn-g btn-s" type="submit">بحث</button>
        </form>
      </div>

      <div class="list">
        @forelse ($beneficiaries as $beneficiary)
          @php([$statusLabel, $statusPill] = $statusLabels[$beneficiary->status->value])
          <article class="item" style="--c: {{ $beneficiary->role->accentColor() }}" aria-labelledby="b{{ $beneficiary->id }}">
            <div class="col-span-full grid gap-1">
              <div class="sec-h">
                <h4 id="b{{ $beneficiary->id }}"><a class="link" href="{{ route('staff.beneficiaries.show', $beneficiary) }}">{{ $beneficiary->name }}</a> <span class="pill">{{ $beneficiary->role->label() }}</span></h4>
                <span class="pill {{ $statusPill }} no-underline">{{ $statusLabel }}</span>
              </div>
              <p><span class="num">{{ \App\PhoneNumber::format($beneficiary->phone) }}</span>@if ($beneficiary->patient) · مرافق لـ {{ $beneficiary->patient->name }}@endif</p>
            </div>
          </article>
        @empty
          <p class="empty">@if ($search !== '') لا توجد نتائج لـ «{{ $search }}». @else لا يوجد مستفيدون في هذه القائمة. @endif</p>
        @endforelse
      </div>

      @if ($beneficiaries->hasPages())
        <nav class="pager" aria-label="الصفحات">
          @if ($beneficiaries->previousPageUrl())
            <a class="btn btn-g btn-s" href="{{ $beneficiaries->previousPageUrl() }}">→ السابق</a>
          @endif
          <span class="small muted">صفحة {{ $toArabic($beneficiaries->currentPage()) }} من {{ $toArabic($beneficiaries->lastPage()) }}</span>
          @if ($beneficiaries->nextPageUrl())
            <a class="btn btn-g btn-s" href="{{ $beneficiaries->nextPageUrl() }}">التالي ←</a>
          @endif
        </nav>
      @endif
    </section>

    <form method="POST" action="{{ route('staff.beneficiaries.store') }}" class="card grid content-start gap-3" novalidate aria-labelledby="add-title">
      @csrf
      <h2 id="add-title" class="text-[1.15rem]">تسجيل مستفيد</h2>
      <p class="small muted">يُفعّل الحساب مباشرة، ويدخل المستفيد برقمه ورمز يصله على واتساب.</p>

      <label for="name">الاسم
        <input id="name" name="name" value="{{ old('name') }}" autocomplete="off" required @error('name') aria-invalid="true" @enderror>
        <span class="err">@error('name'){{ $message }}@enderror</span>
      </label>
      <div class="grid gap-[5px]">
        <label for="phone" class="text-[.88rem] font-medium">رقم الجوال</label>
        <div class="flex gap-2" dir="ltr">
          @if (count($countries) > 1)
            <select name="country" class="w-auto flex-none" aria-label="الدولة">
              @foreach ($countries as $code)
                <option value="{{ $code }}" @selected(old('country', $countries[0]) === $code)>{{ \App\PhoneNumber::COUNTRIES[$code]['flag'] }} +{{ $code }}</option>
              @endforeach
            </select>
          @else
            <input type="hidden" name="country" value="{{ $countries[0] }}">
          @endif
          <input id="phone" name="phone" class="min-w-0 flex-1" inputmode="tel" placeholder="05XXXXXXXX" value="{{ old('phone') }}" autocomplete="off" required @error('phone') aria-invalid="true" @enderror>
        </div>
        <span class="err">@error('phone'){{ $message }}@enderror</span>
      </div>
      <label for="patient_phone">رقم المريض (للمرافق فقط)
        <input id="patient_phone" name="patient_phone" dir="ltr" inputmode="tel" placeholder="اتركه فارغاً لتسجيل مريض" value="{{ old('patient_phone') }}" autocomplete="off" @error('patient_phone') aria-invalid="true" @enderror>
        <span class="err">@error('patient_phone'){{ $message }}@enderror</span>
      </label>
      <button class="btn btn-p justify-self-start" type="submit">سجّل المستفيد</button>
    </form>
  </div>
</x-staff-layout>
