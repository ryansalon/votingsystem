<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Admin Portal') — CPSC Voting System</title>
  <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
  <link rel="icon" href="{{ asset('favicon.ico') }}">
  <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/cpsc.css') }}?v=csg-navy">
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to main content</a>
  @php
    $authUser = auth('web')->user();
    $pendingStudentCount = $pendingStudentCount ?? 0;
    $pendingRequestCount = $pendingRequestCount ?? 0;
    $initials = strtoupper(substr((string)($authUser?->username ?? 'AD'), 0, 2));
  @endphp
  <div class="app-shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>
    <aside class="app-sidebar" id="appSidebar" aria-label="Admin Navigation">
      <div class="brand-bar">
        <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC CSG Logo" width="42" height="42">
        <div>
          <p class="brand-title">CPSC CSG</p>
          <p class="brand-sub">{{ $authUser?->isAdmin() ? 'Administrator Panel' : 'Staff Operations' }}</p>
        </div>
      </div>

      <nav class="nav-group" aria-label="Overview">
        <div class="nav-group-label">Overview</div>
        <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
            <span>Dashboard</span>
          </span>
        </a>
        <a href="{{ route('admin.tally.index') }}" class="nav-link {{ request()->routeIs('admin.tally.*') ? 'active' : '' }}" @if(request()->routeIs('admin.tally.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
            <span>Vote Tally</span>
          </span>
        </a>
        <a href="{{ route('admin.ballots.index') }}" class="nav-link {{ request()->routeIs('admin.ballots.*') ? 'active' : '' }}" @if(request()->routeIs('admin.ballots.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Ballot Records</span>
          </span>
        </a>
      </nav>

      <nav class="nav-group" aria-label="Election Setup">
        <div class="nav-group-label">Election Setup</div>
        <a href="{{ route('admin.elections.index') }}" class="nav-link {{ request()->routeIs('admin.elections.*') ? 'active' : '' }}" @if(request()->routeIs('admin.elections.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <span>Elections</span>
          </span>
        </a>
        <a href="{{ route('admin.candidates.index') }}" class="nav-link {{ request()->routeIs('admin.candidates.*') ? 'active' : '' }}" @if(request()->routeIs('admin.candidates.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span>Candidates</span>
          </span>
        </a>
        <a href="{{ route('admin.parties.index') }}" class="nav-link {{ request()->routeIs('admin.parties.*') ? 'active' : '' }}" @if(request()->routeIs('admin.parties.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
            <span>Parties</span>
          </span>
        </a>
        <a href="{{ route('admin.positions.index') }}" class="nav-link {{ request()->routeIs('admin.positions.*') ? 'active' : '' }}" @if(request()->routeIs('admin.positions.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            <span>Positions</span>
          </span>
        </a>
      </nav>

      <nav class="nav-group" aria-label="Registry and Access">
        <div class="nav-group-label">Registry &amp; Access</div>
        <a href="{{ route('admin.students.index') }}" class="nav-link {{ request()->routeIs('admin.students.*') ? 'active' : '' }}" @if(request()->routeIs('admin.students.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Students</span>
          </span>
          @if ($pendingStudentCount > 0)
            <span class="nav-pill" title="Pending student registrations">{{ $pendingStudentCount }}</span>
          @endif
        </a>
        <a href="{{ route('admin.institutes.index') }}" class="nav-link {{ request()->routeIs('admin.institutes.*') ? 'active' : '' }}" @if(request()->routeIs('admin.institutes.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9v.01"/><path d="M9 12v.01"/><path d="M9 15v.01"/></svg>
            <span>Institutes</span>
          </span>
        </a>
        @if ($authUser?->isAdmin())
          <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>
            <span class="nav-link-main">
              <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              <span>User Accounts</span>
            </span>
          </a>
          <a href="{{ route('admin.requests.index') }}" class="nav-link {{ request()->routeIs('admin.requests.*') ? 'active' : '' }}" @if(request()->routeIs('admin.requests.*')) aria-current="page" @endif>
            <span class="nav-link-main">
              <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15l2 2 4-4"/></svg>
              <span>Pending Requests</span>
            </span>
            @if ($pendingRequestCount > 0)
              <span class="nav-pill" title="Pending staff requests">{{ $pendingRequestCount }}</span>
            @endif
          </a>
          <a href="{{ route('admin.audit.index') }}" class="nav-link {{ request()->routeIs('admin.audit.*') ? 'active' : '' }}" @if(request()->routeIs('admin.audit.*')) aria-current="page" @endif>
            <span class="nav-link-main">
              <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              <span>Audit Log</span>
            </span>
          </a>
        @endif
        <a href="{{ route('admin.password.edit') }}" class="nav-link {{ request()->routeIs('admin.password.*') ? 'active' : '' }}" @if(request()->routeIs('admin.password.*')) aria-current="page" @endif>
          <span class="nav-link-main">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
            <span>Change Password</span>
          </span>
        </a>
      </nav>

      <div class="sidebar-footer">
        <div class="sidebar-user">
          <span class="sidebar-avatar" aria-hidden="true">{{ $initials }}</span>
          <div>
            <div class="sidebar-user-name">{{ $authUser?->username }}</div>
            <div class="sidebar-user-meta">{{ ucfirst((string)$authUser?->role) }} · {{ $authUser?->email }}</div>
          </div>
        </div>
        <form method="POST" action="{{ route('staff.logout') }}">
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
          <h1 class="topbar-title">@yield('page_title', 'Dashboard')</h1>
        </div>
        <div class="topbar-meta">
          <span class="topbar-chip">{{ $authUser?->isAdmin() ? 'Administrator' : 'Staff' }}</span>
          <span>CPSC Central Student Government</span>
        </div>
      </header>

      <main class="page-body" id="main-content">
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
  <script>
    (function () {
      const btn = document.getElementById('mobileMenuBtn');
      const sidebar = document.getElementById('appSidebar');
      const backdrop = document.getElementById('sidebarBackdrop');
      function setOpen(open) {
        sidebar.classList.toggle('open', open);
        backdrop.classList.toggle('open', open);
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
      if (btn) btn.addEventListener('click', () => setOpen(!sidebar.classList.contains('open')));
      if (backdrop) backdrop.addEventListener('click', () => setOpen(false));
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setOpen(false); });
    })();
  </script>
</body>
</html>
