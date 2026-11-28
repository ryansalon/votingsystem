@extends('layouts.guest')

@section('title', 'Student Login — CPSC Voting System')

@section('content')
  <div class="auth-split">
    <aside class="auth-aside">
      <div>
        <div class="auth-seal-row">
          <img src="{{ asset('cpsc logo2.png') }}" alt="CPSC Logo" width="44" height="44">
          <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC CSG Logo" width="44" height="44">
        </div>
        <h2>Student Voter Portal</h2>
        <p>Sign in with your verified CPSC Student ID to access eligible races, cast your ballot, and follow official results.</p>

        <ul class="auth-checklist">
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Secret ballot — choices are never shown beside your Student ID</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Automatic term and institute eligibility verification</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Instant anonymous participation receipt after casting</span>
          </li>
        </ul>
      </div>

      @if ($activeElections->isNotEmpty())
        <div style="padding:12px 14px; border-radius:10px; background:rgba(255,255,255,0.1); border:1px solid rgba(255,255,255,0.16); font-size:0.83rem;">
          <div style="display:flex; align-items:center; gap:7px; font-weight:700; color:#ffffff; margin-bottom:4px;">
            <span class="live-dot" aria-hidden="true"></span>
            <span>Polls Currently Open</span>
          </div>
          @foreach ($activeElections as $el)
            <div style="color:#d4e8df;">{{ $el->name }} · ends {{ $el->end_at->format('M j, g:i A') }}</div>
          @endforeach
        </div>
      @endif
    </aside>

    <div class="auth-body">
      <h1>Student Voter Sign In</h1>
      <p class="auth-sub">Enter your CPSC Student ID and password to continue.</p>

      <form method="POST" action="{{ route('student.login.post') }}">
        @csrf
        <div class="form-group">
          <label for="student_id" class="form-label">Student ID</label>
          <input
            id="student_id"
            name="student_id"
            type="text"
            class="form-control @error('student_id') is-invalid @enderror"
            value="{{ old('student_id') }}"
            placeholder="e.g., 25-0001"
            autocomplete="username"
            required
            autofocus
          >
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <div class="input-with-toggle">
            <input
              id="password"
              name="password"
              type="password"
              class="form-control @error('password') is-invalid @enderror"
              autocomplete="current-password"
              required
            >
            <button type="button" class="pw-toggle-btn" aria-label="Show password" aria-pressed="false" data-toggle-pw="password">
              <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <div style="display:flex; justify-content:flex-end; margin:-4px 0 18px; font-size:0.85rem;">
          <a href="{{ route('password.help') }}">Forgot password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg">Sign In</button>
      </form>

      <p style="margin:20px 0 0; text-align:center; font-size:0.88rem; color:var(--cpsc-muted);">
        New student? <a href="{{ route('student.signup') }}" style="font-weight:600;">Register your voter account</a>
      </p>
    </div>
  </div>

  <script>
    document.querySelectorAll('[data-toggle-pw]').forEach(btn => {
      btn.addEventListener('click', () => {
        const input = document.getElementById(btn.getAttribute('data-toggle-pw'));
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      });
    });
  </script>
@endsection
