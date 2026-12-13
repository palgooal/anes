@props(['title', 'subtitle' => null, 'active', 'pendingCount' => 0])

@php
    $user = auth()->user();

    // Administration tabs. A page appears here once it really works; the rest of the
    // approved scope stays open in the documents, not as a placeholder.
    $tabs = [
        ['key' => 'ov', 'label' => 'نظرة عامة', 'url' => route('staff.dashboard')],
        ['key' => 'team', 'label' => 'الفريق', 'url' => route('staff.team'), 'badge' => $pendingCount],
    ];

    // ANIS-SERVICES-001: only for whoever holds the manage-services permission (TD-03).
    if ($user->can('manage-services')) {
        $tabs[] = ['key' => 'svc', 'label' => 'الخدمات ومقدمو الخدمة', 'url' => route('staff.services.index')];
    }

    // BKE-FR-26: bookings, only for whoever manages them.
    if ($user->can('manage-bookings')) {
        array_splice($tabs, 1, 0, [['key' => 'bk', 'label' => 'الحجوزات', 'url' => route('staff.bookings.index')]]);
    }

    // DEC-AUTH-006: beneficiary accounts, only for whoever manages them.
    if ($user->can('manage-beneficiaries')) {
        $tabs[] = ['key' => 'ben', 'label' => 'حسابات المستفيدين', 'url' => route('staff.beneficiaries.index')];
    }

    // REQ-WA-43: only for whoever holds the WhatsApp settings permission.
    if ($user->can('manage-whatsapp')) {
        $tabs[] = ['key' => 'whatsapp', 'label' => 'إعدادات واتساب', 'url' => route('staff.whatsapp')];
    }

    // A provider's own availability (P2-D01) and a beneficiary's own bookings (SIM-D05).
    if ($user->role->isBeneficiary()) {
        $tabs = [['key' => 'home', 'label' => 'صفحتي', 'url' => route('portal')], ['key' => 'bk', 'label' => 'حجوزاتي', 'url' => route('portal.bookings')]];
    } elseif ($user->cannot('manage-team')) {
        $tabs = [['key' => 'home', 'label' => 'لوحتي', 'url' => route('staff.dashboard')]];

        if ($user->can('use-availability')) {
            $tabs[] = ['key' => 'svc', 'label' => 'توافري', 'url' => route('staff.availability.index')];
        }

        // SR-3: a provider's own session results.
        if ($user->can('record-session-results')) {
            $tabs[] = ['key' => 'sess', 'label' => 'جلساتي', 'url' => route('staff.sessions.index')];
        }
    }
    $area = $user->role->isBeneficiary() ? 'صفحة المستفيد' : ($user->can('manage-team') ? 'لوحة الإدارة' : 'لوحة '.$user->role->label());
@endphp

<!doctype html>
<html lang="ar" dir="rtl" style="--role:{{ $user->role->accentColor() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>{{ $title }} · {{ config('app.name') }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@400;500;600;700&family=IBM+Plex+Sans+Arabic:wght@400;500;600&family=Amiri:wght@400;700&display=swap">
@vite(['resources/css/dashboard.css', 'resources/js/staff.js'])
</head>
<body>
<div class="app" dir="rtl" lang="ar">
<header class="top"><div class="wrap bar">
  <a class="brand no-underline" href="{{ route('dashboard') }}">
    <svg width="38" height="38" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="var(--role)"/><path d="M11 32V19a9 9 0 0 1 18 0v13z" fill="#fff"/><path d="M15 32V20a5 5 0 0 1 10 0v12z" fill="var(--role)"/><circle cx="20" cy="23" r="2.4" fill="var(--sun)"/></svg>
    <span>خدمة الدعم والمساندة لمرضى الرعاية التلطيفية<small>{{ $area }}</small></span>
  </a>
  <div class="ub">
    <span class="who">{{ $user->name }} · {{ $user->role->label() }}</span>
    <form method="POST" action="{{ route('logout') }}">
      @csrf
      <button class="btn btn-g btn-s" type="submit">خروج</button>
    </form>
    <form method="POST" action="{{ route('logout.everywhere') }}" data-confirm="سيُسجَّل خروجك من جميع الأجهزة، ويُلغى أي جهاز موثوق. متابعة؟">
      @csrf
      <button class="btn btn-g btn-s" type="submit">خروج من كل الأجهزة</button>
    </form>
  </div>
</div></header>

<main class="wrap">
  <div class="hello">
    <div>
      <h1>{{ $title }}</h1>
      @if ($subtitle)
        <p class="muted small">{{ $subtitle }}</p>
      @endif
    </div>
    @isset($actions)
      <div>{{ $actions }}</div>
    @endisset
  </div>

  <nav class="tabs" aria-label="أقسام {{ $area }}">
    @foreach ($tabs as $tab)
      <a href="{{ $tab['url'] }}" @class(['on' => $tab['key'] === $active]) @if ($tab['key'] === $active) aria-current="page" @endif>
        {{ $tab['label'] }}<span class="nb">{{ ! empty($tab['badge']) ? strtr((string) $tab['badge'], ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']) : '' }}</span>
      </a>
    @endforeach
  </nav>

  <div class="grid gap-[18px] pb-[60px]">
    @if (session('status'))
      <p class="flash" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->has('team'))
      <p class="note" role="alert">{{ $errors->first('team') }}</p>
    @endif

    {{ $slot }}
  </div>
</main>
</div>
</body>
</html>
