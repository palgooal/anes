@props(['title', 'role' => null])

{{--
    The meeting page's frame (RTC-07 F1, owner decision Q5): the platform's tokens, fonts and RTL
    direction, a slim top bar and a full-height area for the call. No inline script or style: the page
    runs under the R1 Content-Security-Policy, and its scripts carry Vite's CSP nonce.
--}}
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex,nofollow">
<title>{{ $title.' · '.config('app.name') }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@400;500;600;700&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap">
@vite(['resources/css/rtc.css', 'resources/js/rtc.js'])
</head>
<body class="min-h-dvh bg-bg font-body text-ink antialiased">
<div class="flex min-h-dvh flex-col">
  <header class="flex items-center justify-between gap-3 border-b border-line px-4 py-2.5 sm:px-6">
    <a href="{{ route('dashboard', [], false) }}" class="flex items-center gap-2.5 font-display text-[.95rem] leading-tight font-bold">
      <svg width="34" height="34" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="var(--spirit)"/><path d="M11 32V19a9 9 0 0 1 18 0v13z" fill="#fff"/><path d="M15 32V20a5 5 0 0 1 10 0v12z" fill="var(--spirit)"/><circle cx="20" cy="23" r="2.4" fill="var(--sun)"/></svg>
      <span>خدمة الدعم والمساندة<span class="block text-[.74rem] font-normal text-muted">{{ $title }}</span></span>
    </a>
    @if ($role)
      <span class="rounded-full bg-surface px-3 py-1 text-[.82rem] text-muted">{{ $role === 'provider' ? 'أنت المرشد' : 'أنت المستفيد' }}</span>
    @endif
  </header>
  <main class="flex flex-1 flex-col">
    {{ $slot }}
  </main>
</div>
</body>
</html>
