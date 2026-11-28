<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Admin Portal') — CPSC Voting System</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/cpsc.css') }}">
</head>
<body>
  @php
    $authUser = auth('web')->user();
    $pendingStudentCount = \App\Models\Student::query()->where('status', 'pending')->count();
    $pendingRequestCount = \App\Models\PendingRequest::query()->where('status', 'pending')->count();
  @endphp
  <div class="app-shell">
    <aside class="app-sidebar" id="appSidebar" aria-label="Admin Navigation">
      <div class="brand-bar">
        <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC CSG Logo">
        <div>
          <p class="brand-title">CPSC CSG</p>
          <p class="brand-sub">{{ $authUser?->isAdmin() ? 'Administrator Panel' : 'Staff Operations' }}</p>
        </div>
      </div>

      <nav class="nav-group">
        <div class="nav-group-label">Overview</div>
        <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a>
        <a href="{{ route('admin.tally.index') }}" class="nav-link {{ request()->routeIs('admin.tally.*') ? 'active' : '' }}">Vote Tally</a>
        <a href="{{ route('admin.ballots.index') }}" class="nav-link {{ request()->routeIs('admin.ballots.*') ? 'active' : '' }}">Ballot Records</a>
      </nav>

      <nav class="nav-group">
        <div class="nav-group-label">Election Setup</div>
        <a href="{{ route('admin.elections.index') }}" class="nav-link {{ request()->routeIs('admin.elections.*') ? 'active' : '' }}">Elections</a>
        <a href="{{ route('admin.candidates.index') }}" class="nav-link {{ request()->routeIs('admin.candidates.*') ? 'active' : '' }}">Candidates</a>
        <a href="{{ route('admin.parties.index') }}" class="nav-link {{ request()->routeIs('admin.parties.*') ? 'active' : '' }}">Parties</a>
        <a href="{{ route('admin.positions.index') }}" class="nav-link {{ request()->routeIs('admin.positions.*') ? 'active' : '' }}">Positions</a>
      </nav>

      <nav class="nav-group">
        <div class="nav-group-label">Registry &amp; Access</div>
        <a href="{{ route('admin.students.index') }}" class="nav-link {{ request()->routeIs('admin.students.*') ? 'active' : '' }}">
          <span>Students</span>
          @if ($pendingStudentCount > 0)
            <span class="nav-pill" title="Pending student registrations">{{ $pendingStudentCount }}</span>
          @endif
        </a>
        <a href="{{ route('admin.institutes.index') }}" class="nav-link {{ request()->routeIs('admin.institutes.*') ? 'active' : '' }}">Institutes</a>
        @if ($authUser?->isAdmin())
          <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">User Accounts</a>
          <a href="{{ route('admin.requests.index') }}" class="nav-link {{ request()->routeIs('admin.requests.*') ? 'active' : '' }}">
            <span>Pending Requests</span>
            @if ($pendingRequestCount > 0)
              <span class="nav-pill" title="Pending staff requests">{{ $pendingRequestCount }}</span>
            @endif
          </a>
        @endif
      </nav>

      <div class="sidebar-footer">
        <div style="font-size:0.82rem;color:#c3dfd3;margin-bottom:10px;">
          <strong>{{ $authUser?->username }}</strong> · {{ ucfirst((string)$authUser?->role) }}
        </div>
        <form method="POST" action="{{ route('staff.logout') }}">
          @csrf
          <button type="submit" class="btn btn-ghost-light btn-sm btn-block">Sign Out</button>
        </form>
      </div>
    </aside>

    <div class="app-main">
      <header class="app-topbar">
        <div class="topbar-left">
          <button type="button" class="mobile-menu-btn" aria-label="Toggle navigation menu" onclick="document.getElementById('appSidebar').classList.toggle('open')">Menu</button>
          <h1 class="topbar-title">@yield('page_title', 'Dashboard')</h1>
        </div>
        <div class="topbar-meta">
          <span>CPSC Central Student Government</span>
        </div>
      </header>

      <main class="page-body">
        @if (session('status'))
          <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
          <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)
              <div>{{ $error }}</div>
            @endforeach
          </div>
        @endif

        @yield('content')
      </main>
    </div>
  </div>
</body>
</html>
