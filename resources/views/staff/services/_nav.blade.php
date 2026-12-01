{{-- Sub-navigation of the "services and providers" area. --}}
<nav class="filter-links" aria-label="الخدمات ومقدمو الخدمة">
  @can('manage-services')
  <a href="{{ route('staff.services.index') }}" @class(['on' => $current === 'services']) @if ($current === 'services') aria-current="page" @endif>الخدمات</a>
  <a href="{{ route('staff.providers.index') }}" @class(['on' => $current === 'providers']) @if ($current === 'providers') aria-current="page" @endif>مقدمو الخدمة</a>
  @endcan
  @can('use-availability')
    <a href="{{ route('staff.availability.index') }}" @class(['on' => $current === 'availability']) @if ($current === 'availability') aria-current="page" @endif>التوافر</a>
    <a href="{{ route('staff.availability.closures') }}" @class(['on' => $current === 'closures']) @if ($current === 'closures') aria-current="page" @endif>الإغلاقات العامة</a>
  @endcan
</nav>
