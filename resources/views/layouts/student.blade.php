<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Student Portal') — CPSC Voting System</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/cpsc.css') }}">
</head>
<body>
  @php $studentUser = auth('student')->user(); @endphp
  <div class="app-shell">
    <aside class="app-sidebar" id="appSidebar" aria-label="Student Navigation">
      <div class="brand-bar">
        <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC CSG Logo">
        <div>
          <p class="brand-title">CPSC CSG</p>
          <p class="brand-sub">Student Voter Portal</p>
        </div>
      </div>

      <nav class="nav-group">
        <div class="nav-group-label">Voting</div>
        <a href="{{ route('student.dashboard') }}" class="nav-link {{ request()->routeIs('student.dashboard') ? 'active' : '' }}">Dashboard</a>
        <a href="{{ route('student.ballot') }}" class="nav-link {{ request()->routeIs('student.ballot*') ? 'active' : '' }}">My Ballot</a>
        <a href="{{ route('student.candidates') }}" class="nav-link {{ request()->routeIs('student.candidates') ? 'active' : '' }}">Candidates</a>
        <a href="{{ route('student.tally') }}" class="nav-link {{ request()->routeIs('student.tally') ? 'active' : '' }}">Live Tally</a>
        <a href="{{ route('student.results') }}" class="nav-link {{ request()->routeIs('student.results') ? 'active' : '' }}">Official Results</a>
      </nav>

      <div class="sidebar-footer">
        <div style="font-size:0.82rem;color:#c3dfd3;margin-bottom:10px;">
          <strong>{{ $studentUser?->full_name }}</strong><br>
          <span>{{ $studentUser?->student_id }} · {{ $studentUser?->school_year }} ({{ $studentUser?->semester }} Sem)</span>
        </div>
        <form method="POST" action="{{ route('student.logout') }}">
          @csrf
          <button type="submit" class="btn btn-ghost-light btn-sm btn-block">Sign Out</button>
        </form>
      </div>
    </aside>

    <div class="app-main">
      <header class="app-topbar">
        <div class="topbar-left">
          <button type="button" class="mobile-menu-btn" aria-label="Toggle navigation menu" onclick="document.getElementById('appSidebar').classList.toggle('open')">Menu</button>
          <h1 class="topbar-title">@yield('page_title', 'Student Portal')</h1>
        </div>
        <div class="topbar-meta">
          <span>{{ $studentUser?->institute_name }}</span>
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
