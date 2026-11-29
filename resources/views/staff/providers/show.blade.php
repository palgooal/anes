@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    $failed = old('form');
@endphp

<x-staff-layout :title="$profile->user->name" subtitle="ملف مقدم الخدمة" active="svc">
  @include('staff.services._nav', ['current' => 'providers'])
  @include('staff.services._errors')

  <div class="two items-start">
    {{-- ============ PROFILE ============ --}}
    <section class="card grid gap-3.5" aria-labelledby="profile-title">
      <div class="sec-h">
        <h2 id="profile-title">الملف</h2>
        <span class="tags">@include('staff.services._account', ['profile' => $profile])</span>
      </div>
      <dl class="kv">
        <dt>الدور</dt><dd>{{ $profile->user->role->label() }}</dd>
        <dt>البريد</dt><dd><span class="num">{{ $profile->user->email }}</span></dd>
        <dt>التخصص</dt><dd>{{ $profile->specialization }}</dd>
      </dl>
      @unless ($profile->isAssignable())
        <p class="note">الحساب غير مؤهل للإسناد الآن، فلا يمكن ربطه بخدمات جديدة. تبقى روابطه القائمة، ويجوز إزالتها.</p>
      @endunless

      <form method="POST" action="{{ route('staff.providers.update', $profile) }}" class="grid gap-2.5" novalidate>
        @csrf @method('PUT')
        <label for="specialization">تعديل التخصص
          <input id="specialization" name="specialization" value="{{ old('specialization', $profile->specialization) }}" maxlength="150" required autocomplete="off"
            aria-describedby="specialization-hint sensitive-specialization" @error('specialization') aria-invalid="true" @enderror>
          <span class="small muted" id="specialization-hint">من ٣ إلى ١٥٠ حرفًا. تعديله لا يغيّر حالة الحساب ولا يمنح أهلية.</span>
          @include('staff.services._sensitive', ['id' => 'sensitive-specialization'])
          <span class="err">@error('specialization'){{ $message }}@enderror</span>
        </label>
        <button class="btn btn-g justify-self-start" type="submit">احفظ التخصص</button>
      </form>
    </section>

    {{-- ============ SERVICES ============ --}}
    <section class="grid gap-3.5" aria-labelledby="services-title">
      <h2 id="services-title">الخدمات المرتبطة <span class="pill">{{ $toArabic($services->count()) }}</span></h2>
      <p class="small muted">الربط يعني الأهلية لتقديم الخدمة فقط، ولا يعني توفر موعد أو إمكانية الحجز.</p>

      <div class="list">
        @forelse ($services as $service)
          <article class="item" style="--c: {{ $service->is_active ? 'var(--ok)' : 'var(--line)' }}" aria-labelledby="s{{ $service->id }}" data-linked="{{ $service->id }}">
            <div class="col-span-full sec-h">
              <h4 id="s{{ $service->id }}"><a href="{{ route('staff.services.show', $service) }}">{{ $service->name }}</a></h4>
              <span @class(['pill', 'ok' => $service->is_active, 'wait' => ! $service->is_active])>{{ $service->is_active ? 'مفعّلة' : 'موقوفة' }}</span>
            </div>
            <form method="POST" action="{{ route('staff.eligibilities.destroy', [$service, $profile]) }}" class="acts grid gap-2"
              data-confirm="إزالة {{ $profile->user->name }} من الخدمة «{{ $service->name }}»؟" novalidate>
              @csrf @method('DELETE')
              <input type="hidden" name="form" value="revoke-{{ $service->id }}">
              <label for="revoke-{{ $service->id }}" class="w-full">سبب الإزالة
                <textarea id="revoke-{{ $service->id }}" name="reason" maxlength="500" required class="min-h-[64px]"
                  @if ($failed === 'revoke-'.$service->id) @error('reason') aria-invalid="true" @enderror @endif>{{ $failed === 'revoke-'.$service->id ? old('reason') : '' }}</textarea>
                @include('staff.services._sensitive', ['id' => 'revoke-sensitive-'.$service->id])
                <span class="err">@if ($failed === 'revoke-'.$service->id) @error('reason'){{ $message }}@enderror @error('service_provider_id'){{ $message }}@enderror @endif</span>
              </label>
              <button class="btn btn-g btn-s justify-self-start" type="submit">إزالة من الخدمة</button>
            </form>
          </article>
        @empty
          <p class="empty">لا توجد خدمات مرتبطة بهذا الملف.</p>
        @endforelse
      </div>

      @if ($profile->isAssignable())
        <form method="POST" action="{{ route('staff.eligibilities.store') }}" class="card grid gap-2.5" novalidate aria-labelledby="grant-title">
          @csrf
          <input type="hidden" name="form" value="grant">
          <input type="hidden" name="service_provider_id" value="{{ $profile->id }}">
          <h3 id="grant-title" class="text-[1rem]">ربط بخدمة</h3>
          @if ($available->isEmpty())
            <p class="small muted">الملف مرتبط بكل الخدمات القائمة.</p>
          @else
            <label for="grant-service">الخدمة
              <select id="grant-service" name="service_id" required @if ($failed === 'grant') @error('service_id') aria-invalid="true" @enderror @endif>
                @foreach ($available as $service)
                  <option value="{{ $service->id }}" @selected((string) old('service_id') === (string) $service->id)>{{ $service->name }}{{ $service->is_active ? '' : ' (موقوفة)' }}</option>
                @endforeach
              </select>
              <span class="err">@if ($failed === 'grant') @error('service_id'){{ $message }}@enderror @error('service_provider_id'){{ $message }}@enderror @endif</span>
            </label>
            <button class="btn btn-p btn-s justify-self-start" type="submit">اربط بالخدمة</button>
          @endif
        </form>
      @endif
    </section>
  </div>
</x-staff-layout>
