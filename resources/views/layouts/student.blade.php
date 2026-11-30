<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Student Portal') — CPSC Voting System</title>
  <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
  <link rel="icon" href="{{ asset('favicon.ico') }}">
  <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/cpsc.css') }}?v=csg-navy-3">
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to main content</a>
  @php
    $studentUser = auth('student')->user();
    $initials = strtoupper(substr((string)($studentUser?->first_name ?? 'S'), 0, 1) . substr((string)($studentUser?->last_name ?? 'T'), 0, 1));
  @endphp
  <div class="app-shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>
    <aside class="app-sidebar" id="appSidebar" aria-label="Student Navigation">
      <div class="brand-bar">
        <img src="{{ asset('images/seal-csg.png') }}" alt="CPSC CSG Logo" width="42" height="42">
        <div>
          <p class="brand-title">CPSC CSG</p>
          <p class="brand-sub">Student Voter Portal</p>
        </div>
      </div>

      <nav class="nav-group" aria-label="Voting">
        <div class="nav-group-label">Voting</div>
        <a href="{{ route('student.dashboard') }}" class="nav-link {{ request()->routeIs('student.dashboard') ? 'active' : '' }}" @if(request()->routeIs('student.dashboard')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
            <span>Dashboard</span>
          </span>
        </a>
        <a href="{{ route('student.ballot') }}" class="nav-link {{ request()->routeIs('student.ballot*') ? 'active' : '' }}" @if(request()->routeIs('student.ballot*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            <span>My Ballot</span>
          </span>
        </a>
        <a href="{{ route('student.candidates') }}" class="nav-link {{ request()->routeIs('student.candidates') ? 'active' : '' }}" @if(request()->routeIs('student.candidates')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Candidates</span>
          </span>
        </a>
        <a href="{{ route('student.tally') }}" class="nav-link {{ request()->routeIs('student.tally') ? 'active' : '' }}" @if(request()->routeIs('student.tally')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
            <span>Live Turnout</span>
          </span>
        </a>
        <a href="{{ route('student.results') }}" class="nav-link {{ request()->routeIs('student.results') ? 'active' : '' }}" @if(request()->routeIs('student.results')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89L17 22l-5-3-5 3 1.523-9.11"/></svg>
            <span>Official Results</span>
          </span>
        </a>
      </nav>

      <nav class="nav-group" aria-label="Privacy and Account">
        <div class="nav-group-label">Privacy &amp; Account</div>
        <a href="{{ route('receipt.verify') }}" class="nav-link {{ request()->routeIs('receipt.*') ? 'active' : '' }}">
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Verify Receipt</span>
          </span>
        </a>
        <a href="{{ route('student.password.edit') }}" class="nav-link {{ request()->routeIs('student.password.*') ? 'active' : '' }}" @if(request()->routeIs('student.password.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>Change Password</span>
          </span>
        </a>
      </nav>

      <div class="sidebar-footer">
        <div class="sidebar-user">
          <span class="sidebar-avatar" aria-hidden="true">{{ $initials }}</span>
          <div>
            <div class="sidebar-user-name">{{ $studentUser?->full_name }}</div>
            <div class="sidebar-user-meta tabular">{{ $studentUser?->student_id }} · {{ $studentUser?->school_year }} ({{ $studentUser?->semester }} Sem)</div>
          </div>
        </div>
        <form method="POST" action="{{ route('student.logout') }}">
          @csrf
          <button type="submit" class="btn btn-ghost-light btn-sm btn-block">
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            <span>Sign Out</span>
          </button>
        </form>
      </div>
    </aside>

    <div class="app-main">
      <header class="app-topbar">
        <div class="topbar-left">
          <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle navigation menu" aria-controls="appSidebar" aria-expanded="false">
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            <span>Menu</span>
          </button>
          <h1 class="topbar-title">@yield('page_title', 'Student Portal')</h1>
        </div>
        <div class="topbar-right">
          <div class="topbar-meta">
            <span class="topbar-chip">{{ $studentUser?->institute_name }}</span>
          </div>
          <form method="POST" action="{{ route('student.logout') }}" class="mobile-signout-form no-print">
            @csrf
            <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
          </form>
        </div>
      </header>

      <main class="page-body student-page-body" id="main-content">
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

        @yield('content')
      </main>
    </div>
  </div>

  <nav class="mobile-bottom-nav no-print" aria-label="Quick Mobile Navigation">
    <a href="{{ route('student.dashboard') }}" class="mobile-bottom-link {{ request()->routeIs('student.dashboard') ? 'active' : '' }}" @if(request()->routeIs('student.dashboard')) aria-current="page" @endif>
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
      <span>Home</span>
    </a>
    <a href="{{ route('student.ballot') }}" class="mobile-bottom-link {{ request()->routeIs('student.ballot*') ? 'active' : '' }}" @if(request()->routeIs('student.ballot*')) aria-current="page" @endif>
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
      <span>Ballot</span>
    </a>
    <a href="{{ route('student.candidates') }}" class="mobile-bottom-link {{ request()->routeIs('student.candidates') ? 'active' : '' }}" @if(request()->routeIs('student.candidates')) aria-current="page" @endif>
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      <span>Candidates</span>
    </a>
    <a href="{{ route('student.results') }}" class="mobile-bottom-link {{ request()->routeIs('student.results', 'student.tally') ? 'active' : '' }}" @if(request()->routeIs('student.results', 'student.tally')) aria-current="page" @endif>
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89L17 22l-5-3-5 3 1.523-9.11"/></svg>
      <span>Results</span>
    </a>
  </nav>

  <script src="{{ asset('js/student-portal.js') }}" defer></script>
  @stack('scripts')
</body>
</html>
