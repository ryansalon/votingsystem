<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'CPSC Central Student Government Voting System')</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/cpsc.css') }}">
</head>
<body>
  <div class="guest-shell">
    <header class="guest-header">
      <a href="{{ route('home') }}" class="guest-brand">
        <img src="{{ asset('cpsc logo2.png') }}" alt="Camiguin Polytechnic State College Logo">
        <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC Central Student Government Logo">
        <div>
          <div class="brand-title">CPSC Central Student Government</div>
          <div class="brand-sub">Electronic Voting System · Balbagon, Mambajao, Camiguin</div>
        </div>
      </a>
      <nav class="guest-nav" aria-label="Portal Navigation">
        <a href="{{ route('student.login') }}" class="btn btn-ghost-light btn-sm">Student Login</a>
        <a href="{{ route('student.signup') }}" class="btn btn-gold btn-sm">Register</a>
        <a href="{{ route('staff.login') }}" class="btn btn-ghost-light btn-sm">Admin / Staff</a>
      </nav>
    </header>

    <main class="guest-main">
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

    <footer class="guest-footer">
      Camiguin Polytechnic State College · Central Student Government Commission on Elections · Balbagon, Mambajao, Camiguin
    </footer>
  </div>
</body>
</html>
