<x-staff-layout title="الإغلاقات العامة" subtitle="أيام وفترات لا تُعرض فيها مواعيد لأي مقدم خدمة" active="svc">
  @include('staff.services._nav', ['current' => 'closures'])
  @include('staff.availability._errors')

  <div class="two items-start">
    <section class="grid gap-3.5" aria-labelledby="closures-title">
      <h2 id="closures-title">الإغلاقات القائمة والقادمة</h2>
      <div class="list">
        @forelse ($closures as $block)
          <article class="item" data-block="{{ $block->id }}">
            <div class="col-span-full sec-h">
              <h4><span class="num" dir="ltr">{{ $block->localLabel() }}</span></h4>
              <span class="pill">{{ $block->isFullDays() ? 'أيام كاملة' : 'جزء من يوم' }}</span>
            </div>
            <p class="small col-span-full">{{ $block->reason }}</p>
            @can('manage-availability')
            <div class="acts flex flex-wrap gap-2">
              <a class="btn btn-g btn-s" href="{{ route('staff.availability.blocks.edit', $block) }}">تعديل</a>
              <form method="POST" action="{{ route('staff.availability.blocks.destroy', $block) }}" data-confirm="حذف هذا الإغلاق؟">
                @csrf @method('DELETE')
                <button class="btn btn-g btn-s" type="submit">حذف</button>
              </form>
            </div>
            @endcan
          </article>
        @empty
          <p class="empty">لا توجد إغلاقات قائمة أو قادمة.</p>
        @endforelse
      </div>
    </section>

    @can('manage-availability')
    <form method="POST" action="{{ route('staff.availability.closures.store') }}" class="card grid gap-2.5" novalidate aria-labelledby="add-closure">
      @csrf
      <h3 id="add-closure" class="text-[1rem]">إضافة إغلاق عام</h3>
      <p class="small muted">يسري على كل مقدمي الخدمة وكل الخدمات، ويتقدم على أي توافر أو فترة إضافية. الأعياد تُدخل لكل سنة.</p>
      @include('staff.availability._block-fields', ['block' => null, 'prefix' => 'closure'])
      @include('staff.availability._reason', ['value' => old('reason')])
      <button class="btn btn-p btn-s justify-self-start" type="submit">أضف الإغلاق</button>
    </form>
    @endcan
  </div>
</x-staff-layout>
