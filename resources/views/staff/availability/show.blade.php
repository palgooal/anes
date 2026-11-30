@php
    $weekdays = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $failed = old('form');
@endphp

<x-staff-layout :title="$profile->user->name" subtitle="التوافر والإجازات" active="svc">
  @include('staff.services._nav', ['current' => 'availability'])
  @include('staff.availability._errors')

  @unless ($profile->isAssignable())
    <p class="note">الحساب غير مؤهل للإسناد الآن، فلا تُعرض له مواعيد. يبقى توافره محفوظًا.</p>
  @endunless

  <div class="two items-start">
    {{-- ============ WEEKLY RULES ============ --}}
    <section class="grid gap-3.5" aria-labelledby="rules-title">
      <div class="sec-h">
        <h2 id="rules-title">الفترات الأسبوعية</h2>
        @if ($endedCount > 0)
          <a class="small" href="{{ route('staff.availability.show', [$profile, 'ended' => $showEnded ? null : 1]) }}">
            {{ $showEnded ? 'إخفاء الفترات المنتهية' : "إظهار الفترات المنتهية ({$endedCount})" }}
          </a>
        @endif
      </div>

      <div class="list">
        @forelse ($rules as $rule)
          <article class="item" data-rule="{{ $rule->id }}">
            <div class="col-span-full sec-h">
              <h4>{{ $weekdays[$rule->weekday] }} <span class="num" dir="ltr">{{ $rule->startTime() }}–{{ $rule->endTime() }}</span></h4>
              <span @class(['pill', 'wait' => $rule->hasEndedBefore($today)])>{{ $rule->hasEndedBefore($today) ? 'منتهية' : $rule->delivery_method->label() }}</span>
            </div>
            <p class="small muted col-span-full">
              يسري من <span class="num">{{ $rule->effectiveFrom() }}</span>
              {{ $rule->effectiveTo() ? 'حتى '.$rule->effectiveTo() : 'دون تاريخ نهاية' }}
            </p>
            <div class="acts flex flex-wrap gap-2">
              <a class="btn btn-g btn-s" href="{{ route('staff.availability.rules.edit', $rule) }}">تعديل</a>
              <form method="POST" action="{{ route('staff.availability.rules.destroy', $rule) }}" data-confirm="حذف هذه الفترة؟">
                @csrf @method('DELETE')
                <button class="btn btn-g btn-s" type="submit">حذف</button>
              </form>
            </div>
          </article>
        @empty
          <p class="empty">لا توجد فترات أسبوعية.</p>
        @endforelse
      </div>

      <form method="POST" action="{{ route('staff.availability.rules.store', $profile) }}" class="card grid gap-2.5" novalidate aria-labelledby="add-rule">
        @csrf
        <input type="hidden" name="form" value="rule">
        <h3 id="add-rule" class="text-[1rem]">إضافة فترة أسبوعية</h3>
        @include('staff.availability._rule-fields', ['rule' => null, 'live' => $failed === 'rule'])
        <button class="btn btn-p btn-s justify-self-start" type="submit">أضف الفترة</button>
      </form>
    </section>

    {{-- ============ LEAVE ============ --}}
    <section class="grid gap-3.5" aria-labelledby="leave-title">
      <h2 id="leave-title">الإجازات القائمة والقادمة</h2>
      <div class="list">
        @forelse ($leave as $block)
          <article class="item" data-block="{{ $block->id }}">
            <div class="col-span-full sec-h">
              <h4><span class="num" dir="ltr">{{ $block->localLabel() }}</span></h4>
              <span class="pill">{{ $block->isFullDays() ? 'أيام كاملة' : 'جزء من يوم' }}</span>
            </div>
            <div class="acts flex flex-wrap gap-2">
              <a class="btn btn-g btn-s" href="{{ route('staff.availability.blocks.edit', $block) }}">تعديل</a>
              <form method="POST" action="{{ route('staff.availability.blocks.destroy', $block) }}" data-confirm="حذف هذه الإجازة؟">
                @csrf @method('DELETE')
                <button class="btn btn-g btn-s" type="submit">حذف</button>
              </form>
            </div>
          </article>
        @empty
          <p class="empty">لا توجد إجازات قائمة أو قادمة.</p>
        @endforelse
      </div>

      <form method="POST" action="{{ route('staff.availability.leave.store', $profile) }}" class="card grid gap-2.5" novalidate aria-labelledby="add-leave">
        @csrf
        <input type="hidden" name="form" value="leave">
        <h3 id="add-leave" class="text-[1rem]">إضافة إجازة</h3>
        <p class="small muted">لا يُسجَّل سبب الإجازة. الإجازة الواحدة لا تتجاوز ٣٦٥ يومًا.</p>
        @include('staff.availability._block-fields', ['block' => null, 'prefix' => 'leave', 'live' => $failed === 'leave'])
        <button class="btn btn-p btn-s justify-self-start" type="submit">أضف الإجازة</button>
      </form>
    </section>
  </div>
</x-staff-layout>
