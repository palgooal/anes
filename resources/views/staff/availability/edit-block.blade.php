<x-staff-layout :title="$block->isClosure() ? 'تعديل إغلاق عام' : 'تعديل إجازة'" :subtitle="$block->isClosure() ? 'لكل مقدمي الخدمة' : $block->provider->user->name" active="svc">
  @include('staff.services._nav', ['current' => $block->isClosure() ? 'closures' : 'availability'])
  @include('staff.availability._errors')

  <form method="POST" action="{{ route('staff.availability.blocks.update', $block) }}" class="card grid max-w-[680px] gap-3.5" novalidate aria-labelledby="form-title">
    @csrf @method('PUT')
    <h2 id="form-title" class="text-[1.15rem]">الفترة</h2>
    <p class="info">إذا بدأت الفترة فلا تتغير بدايتها، ويُعدَّل ما بقي منها فقط.</p>
    @include('staff.availability._block-fields', ['block' => $block, 'times' => $times])
    @if ($block->isClosure())
      @include('staff.availability._reason', ['value' => old('reason', $block->reason)])
    @endif
    <div class="flex flex-wrap gap-2">
      <button class="btn btn-p" type="submit">احفظ</button>
      <a class="btn btn-g" href="{{ $block->isClosure() ? route('staff.availability.closures') : route('staff.availability.show', $block->service_provider_id) }}">إلغاء</a>
    </div>
  </form>
</x-staff-layout>
