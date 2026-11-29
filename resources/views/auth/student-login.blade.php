@extends('layouts.guest')

@section('title', 'Student Login — CPSC Voting System')

@section('content')
  <div class="auth-split">
    <aside class="auth-aside">
      <div>
        <div class="auth-seal-row">
          <img src="{{ asset('cpsc logo2.png') }}" alt="Camiguin Polytechnic State College Logo" width="58" height="58">
          <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC Central Student Government Logo" width="58" height="58">
        </div>
        <div class="auth-accent-rule" aria-hidden="true"></div>
        <h2>Student Voter Portal</h2>
        <p>Sign in with your verified CPSC Student ID to access eligible campus and institute races, cast your secret ballot, and verify your confirmation code.</p>

        <ul class="auth-checklist">
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Split-ledger privacy — Student ID is never stored with votes</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Automatic term and institute eligibility verification</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Instant 12-character anonymous receipt verification</span>
          </li>
        </ul>
      </div>

      @if ($activeElections->isNotEmpty())
        <div class="auth-aside-status">
          <div style="display:flex; align-items:center; gap:7px; font-weight:700; color:#ffffff; margin-bottom:4px;">
            <span class="live-dot" aria-hidden="true"></span>
            <span>Polls Currently Open</span>
          </div>
          @foreach ($activeElections as $el)
            <div class="tabular" style="color:#d6e2f7;">{{ $el->name }} · ends {{ $el->end_at->format('M j, g:i A') }}</div>
          @endforeach
        </div>
      @else
        <div class="auth-aside-note">
          Already voted? <a href="{{ route('receipt.verify') }}" style="color:#ffffff; font-weight:600;">Verify your receipt code</a>
        </div>
      @endif
    </aside>

    <div class="auth-body">
      <nav class="auth-portal-tabs" aria-label="Switch Login Portal">
        <a href="{{ route('student.login') }}" class="auth-portal-tab active" aria-current="page">Student Voter</a>
        <a href="{{ route('staff.login') }}" class="auth-portal-tab">Election Officials</a>
      </nav>

      <h1>Student Sign In</h1>
      <p class="auth-sub">Enter your CPSC Student ID and password to continue.</p>

      <form method="POST" action="{{ route('student.login.post') }}" id="studentLoginForm">
        @csrf
        <div class="form-group">
          <label for="student_id" class="form-label">Student ID</label>
          <input
            id="student_id"
            name="student_id"
            type="text"
            class="form-control tabular @error('student_id') is-invalid @enderror"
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
              <svg class="icon icon-sm icon-eye" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="icon icon-sm icon-eye-off" viewBox="0 0 24 24" aria-hidden="true" style="display:none;"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
          </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; margin:-4px 0 20px; font-size:0.84rem;">
          <span class="text-muted">Using a lab PC? Sign out after voting.</span>
          <a href="{{ route('password.help') }}">Forgot password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg" id="loginSubmitBtn">Sign In to Vote</button>
      </form>

      @if (config('voting.allow_student_signup', true))
        <p style="margin:20px 0 0; text-align:center; font-size:0.88rem; color:var(--cpsc-muted);">
          New CPSC student? <a href="{{ route('student.signup') }}" style="font-weight:600;">Register your voter account</a>
        </p>
      @endif
    </div>
  </div>

  <script>
    (function () {
      document.querySelectorAll('[data-toggle-pw]').forEach(btn => {
        btn.addEventListener('click', () => {
          const input = document.getElementById(btn.getAttribute('data-toggle-pw'));
          if (!input) return;
          const show = input.type === 'password';
          input.type = show ? 'text' : 'password';
          btn.setAttribute('aria-pressed', show ? 'true' : 'false');
          btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
          const eye = btn.querySelector('.icon-eye');
          const eyeOff = btn.querySelector('.icon-eye-off');
          if (eye && eyeOff) {
            eye.style.display = show ? 'none' : 'block';
            eyeOff.style.display = show ? 'block' : 'none';
          }
        });
      });
      const form = document.getElementById('studentLoginForm');
      const submitBtn = document.getElementById('loginSubmitBtn');
      if (form && submitBtn) {
        form.addEventListener('submit', () => {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Signing in...';
        });
      }
    })();
  </script>
@endsection
