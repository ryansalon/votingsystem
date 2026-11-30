<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'CPSC Central Student Government Voting System')</title>
  <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
  <link rel="icon" href="{{ asset('favicon.ico') }}">
  <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/cpsc.css') }}?v=csg-navy-7">
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to main content</a>
  <div class="guest-shell">
    <header class="guest-header">
      <div class="guest-header-inner">
        <a href="{{ route('home') }}" class="guest-brand">
          <div class="guest-brand-logos">
            <img src="{{ asset('images/seal-cpsc.png') }}" alt="Camiguin Polytechnic State College Logo" width="42" height="42">
            <img src="{{ asset('images/seal-csg.png') }}" alt="CPSC Central Student Government Logo" width="42" height="42">
          </div>
          <div>
            <div class="brand-title">CPSC Central Student Government</div>
            <div class="brand-sub">Electronic Voting System · Balbagon, Mambajao, Camiguin</div>
          </div>
        </a>
        <nav class="guest-nav" aria-label="Portal Navigation">
          <a href="{{ route('receipt.verify') }}"
             class="guest-nav-link {{ request()->routeIs('receipt.*') ? 'is-active' : '' }}"
             @if (request()->routeIs('receipt.*')) aria-current="page" @endif>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
            <span>Verify Receipt</span>
          </a>
          @unless (request()->routeIs('home', 'student.login', 'staff.login'))
            <a href="{{ route('student.login') }}" class="guest-nav-link">
              <span>Student Sign In</span>
            </a>
          @endunless
        </nav>
      </div>
    </header>

    <main class="guest-main @yield('main_class')" id="main-content">
      @unless (View::hasSection('inline_alerts'))
        @if (session('status'))
          <div class="alert alert-success" role="status">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <div class="alert-body">{{ session('status') }}</div>
          </div>
        @endif
        @if ($errors->any())
          <div class="alert alert-danger" role="alert">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div class="alert-body">
              @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
              @endforeach
            </div>
          </div>
        @endif
      @endunless

      @yield('content')
    </main>

    <footer class="guest-footer">
      <div class="guest-footer-inner">
        <span>Camiguin Polytechnic State College · Central Student Government Commission on Elections</span>
        <span class="guest-footer-right">
          <span>Balbagon, Mambajao, Camiguin</span>
          <span aria-hidden="true">·</span>
          <a href="{{ route('staff.login') }}"
             class="guest-footer-link {{ request()->routeIs('staff.login') ? 'is-active' : '' }}"
             @if (request()->routeIs('staff.login')) aria-current="page" @endif>Election Officials</a>
        </span>
      </div>
    </footer>
  </div>
  @stack('scripts')
</body>
</html>
