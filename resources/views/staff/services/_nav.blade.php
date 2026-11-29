{{-- Sub-navigation of the "services and providers" area. --}}
<nav class="filter-links" aria-label="الخدمات ومقدمو الخدمة">
  <a href="{{ route('staff.services.index') }}" @class(['on' => $current === 'services']) @if ($current === 'services') aria-current="page" @endif>الخدمات</a>
  <a href="{{ route('staff.providers.index') }}" @class(['on' => $current === 'providers']) @if ($current === 'providers') aria-current="page" @endif>مقدمو الخدمة</a>
</nav>
