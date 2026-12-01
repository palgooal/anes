@php
    $toArabic = fn (int|string $n): string => strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    // Several forms on this page take a reason: the hidden "form" input tells which one failed.
    $failed = old('form');
@endphp

<x-staff-layout :title="$service->name" subtitle="تفاصيل الخدمة ومقدمو الخدمة المرتبطون بها" active="svc">
  <x-slot:actions>
    <a class="btn btn-g" href="{{ route('staff.services.edit', $service) }}">تعديل البيانات</a>
  </x-slot:actions>

  @include('staff.services._nav', ['current' => 'services'])
  @include('staff.services._errors')
  @if ($failed === 'activate')
    @error('supports_in_person')<p class="note" role="alert">{{ $message }}</p>@enderror
    @error('supports_remote')<p class="note" role="alert">{{ $message }}</p>@enderror
  @endif

  <div class="two items-start">
    {{-- ============ DETAILS AND STATUS ============ --}}
    <section class="card grid gap-3.5" aria-labelledby="details-title">
      <div class="sec-h">
        <h2 id="details-title">البيانات</h2>
        <span @class(['pill', 'ok' => $service->is_active, 'wait' => ! $service->is_active])>{{ $service->is_active ? 'مفعّلة' : 'موقوفة' }}</span>
      </div>
      <dl class="kv">
        <dt>الوصف</dt><dd class="whitespace-pre-line">{{ $service->description }}</dd>
        <dt>مدة الجلسة</dt><dd>{{ $toArabic($service->duration_minutes) }} دقيقة</dd>
        <dt>طرق التقديم</dt>
        <dd>
          <span class="tags">
            @if ($service->supports_remote)<span class="pill role">عن بُعد</span>@endif
            @if ($service->supports_in_person)<span class="pill role">حضوري</span>@endif
          </span>
        </dd>
        <dt>ترتيب العرض</dt><dd>{{ $toArabic($service->sort_order) }}</dd>
        <dt>أُضيفت</dt><dd>{{ $toArabic($service->created_at->locale('ar')->diffForHumans()) }}</dd>
      </dl>

      <p class="info">
        @if ($service->is_active)
          الخدمة مفعّلة. هذا لا يعني أن الحجز عليها متاح الآن: يلزم أيضًا مرشد مؤهل له توافر، وأن تكون بوابة الحجز مفتوحة.
        @else
          الخدمة موقوفة ولا تظهر للمستفيدين. يجوز ربط مقدمي الخدمة بها قبل تفعيلها.
        @endif
      </p>

      @if ($service->is_active)
        <form method="POST" action="{{ route('staff.services.deactivate', $service) }}" class="grid gap-2.5"
          data-confirm="إيقاف الخدمة «{{ $service->name }}»؟ لن تظهر للمستفيدين بعد الإيقاف." novalidate>
          @csrf
          <input type="hidden" name="form" value="deactivate">
          <label for="deactivate-reason">سبب الإيقاف
            <textarea id="deactivate-reason" name="reason" maxlength="500" required aria-describedby="deactivate-hint"
              @if ($failed === 'deactivate') @error('reason') aria-invalid="true" @enderror @endif>{{ $failed === 'deactivate' ? old('reason') : '' }}</textarea>
            <span class="small muted" id="deactivate-hint">من ١٠ إلى ٥٠٠ حرف. يُحفظ في سجل التدقيق.</span>
            @include('staff.services._sensitive', ['id' => 'deactivate-sensitive'])
            <span class="err">@if ($failed === 'deactivate') @error('reason'){{ $message }}@enderror @endif</span>
          </label>
          <button class="btn btn-g justify-self-start" type="submit">إيقاف الخدمة</button>
        </form>
      @else
        <form method="POST" action="{{ route('staff.services.activate', $service) }}"
          data-confirm="تفعيل الخدمة «{{ $service->name }}»؟ التفعيل لا يعني إتاحة الحجز.">
          @csrf
          <input type="hidden" name="form" value="activate">
          <button class="btn btn-p" type="submit">تفعيل الخدمة</button>
        </form>
      @endif
    </section>

    {{-- ============ PROVIDERS ============ --}}
    <section class="grid gap-3.5" aria-labelledby="providers-title">
      <div class="sec-h">
        <h2 id="providers-title">مقدمو الخدمة المرتبطون <span class="pill">{{ $toArabic($providers->count()) }}</span></h2>
      </div>
      <p class="small muted">تعرض القائمة كل الروابط القائمة، ومنها روابط حسابات موقوفة أو غير مؤهلة للإسناد. الربط لا يعني توفر موعد ولا إسنادًا.</p>

      <div class="list">
        @forelse ($providers as $profile)
          <article class="item" style="--c: {{ $profile->isAssignable() ? $profile->user->role->accentColor() : 'var(--line)' }}" aria-labelledby="p{{ $profile->id }}" data-linked="{{ $profile->id }}">
            <div class="col-span-full grid gap-1">
              <div class="sec-h">
                <h4 id="p{{ $profile->id }}"><a href="{{ route('staff.providers.show', $profile) }}">{{ $profile->user->name }}</a> <span class="pill">{{ $profile->user->role->label() }}</span></h4>
                <span class="tags">@include('staff.services._account', ['profile' => $profile])</span>
              </div>
              <p>{{ $profile->specialization }}</p>
            </div>
            <form method="POST" action="{{ route('staff.eligibilities.destroy', [$service, $profile]) }}" class="acts grid gap-2"
              data-confirm="إزالة {{ $profile->user->name }} من الخدمة «{{ $service->name }}»؟" novalidate>
              @csrf @method('DELETE')
              <input type="hidden" name="form" value="revoke-{{ $profile->id }}">
              <label for="revoke-{{ $profile->id }}" class="w-full">سبب الإزالة
                <textarea id="revoke-{{ $profile->id }}" name="reason" maxlength="500" required class="min-h-[64px]"
                  @if ($failed === 'revoke-'.$profile->id) @error('reason') aria-invalid="true" @enderror @endif>{{ $failed === 'revoke-'.$profile->id ? old('reason') : '' }}</textarea>
                @include('staff.services._sensitive', ['id' => 'revoke-sensitive-'.$profile->id])
                <span class="err">@if ($failed === 'revoke-'.$profile->id)@error('reason'){{ $message }}@enderror @error('service_provider_id'){{ $message }}@enderror @endif</span>
              </label>
              <button class="btn btn-g btn-s justify-self-start" type="submit">إزالة من الخدمة</button>
            </form>
          </article>
        @empty
          <p class="empty">لا يوجد مقدمو خدمة مرتبطون بهذه الخدمة.</p>
        @endforelse
      </div>

      <form method="POST" action="{{ route('staff.eligibilities.store') }}" class="card grid gap-2.5" novalidate aria-labelledby="grant-title">
        @csrf
        <input type="hidden" name="form" value="grant">
        <input type="hidden" name="service_id" value="{{ $service->id }}">
        <h3 id="grant-title" class="text-[1rem]">ربط مقدم خدمة</h3>
        @if ($linkable->isEmpty())
          <p class="small muted">لا توجد ملفات مقدمي خدمة يمكن ربطها الآن: تظهر هنا ملفات الحسابات المفعّلة ذات الأدوار المسموحة غير المرتبطة بهذه الخدمة.
            <a href="{{ route('staff.providers.create') }}">إنشاء ملف مقدم خدمة</a></p>
        @else
          <label for="grant-provider">مقدم الخدمة
            <select id="grant-provider" name="service_provider_id" required @if ($failed === 'grant') @error('service_provider_id') aria-invalid="true" @enderror @endif>
              @foreach ($linkable as $profile)
                <option value="{{ $profile->id }}" @selected((string) old('service_provider_id') === (string) $profile->id)>{{ $profile->user->name }} · {{ $profile->specialization }}</option>
              @endforeach
            </select>
            <span class="err">@if ($failed === 'grant') @error('service_provider_id'){{ $message }}@enderror @endif</span>
          </label>
          <button class="btn btn-p btn-s justify-self-start" type="submit">اربط بالخدمة</button>
        @endif
      </form>
    </section>
  </div>
</x-staff-layout>
