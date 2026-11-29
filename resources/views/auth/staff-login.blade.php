@extends('layouts.guest')

@section('title', 'Admin & Staff Login — CPSC Voting System')

@section('content')
  <div class="auth-split">
    <aside class="auth-aside">
      <div>
        <div class="auth-seal-row">
          <img src="{{ asset('cpsc logo2.png') }}" alt="Camiguin Polytechnic State College Logo" width="58" height="58">
          <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC Central Student Government Logo" width="58" height="58">
        </div>
        <div class="auth-accent-rule" aria-hidden="true"></div>
        <h2>Election Officials Console</h2>
        <p>Authorized management portal for CPSC CSG Commission on Elections administrators and staff operators.</p>

        <ul class="auth-checklist">
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Role-scoped controls for Administrators &amp; Staff</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Registrar CSV voter import &amp; approval queue auditing</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Real-time canvass tally &amp; security audit log</span>
          </li>
        </ul>
      </div>

      <div class="auth-aside-note">
        All official actions are recorded in the immutable security audit log.
      </div>
    </aside>

    <div class="auth-body">
      <nav class="auth-portal-tabs" aria-label="Switch Login Portal">
        <a href="{{ route('student.login') }}" class="auth-portal-tab">Student Voter</a>
        <a href="{{ route('staff.login') }}" class="auth-portal-tab active" aria-current="page">Election Officials</a>
      </nav>

      <h1>Officials Sign In</h1>
      <p class="auth-sub">Select your assigned role and enter your official credentials.</p>

      <form method="POST" action="{{ route('staff.login.post') }}" id="staffLoginForm">
        @csrf
        <fieldset style="border:0; padding:0; margin:0 0 14px;">
          <legend class="form-label">Account Role</legend>
          <div class="role-switch">
            <div>
              <input type="radio" id="role_admin" name="role" value="admin" {{ old('role', 'admin') === 'admin' ? 'checked' : '' }}>
              <label for="role_admin">
                Administrator
                <span>Full election &amp; user control</span>
              </label>
            </div>
            <div>
              <input type="radio" id="role_staff" name="role" value="staff" {{ old('role') === 'staff' ? 'checked' : '' }}>
              <label for="role_staff">
                Staff Member
                <span>Registry &amp; queued proposals</span>
              </label>
            </div>
          </div>
        </fieldset>

        <div class="form-group">
          <label for="username" class="form-label">Username</label>
          <input
            id="username"
            name="username"
            type="text"
            class="form-control @error('username') is-invalid @enderror"
            value="{{ old('username') }}"
            placeholder="Enter official username"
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

        <div style="display:flex; justify-content:flex-end; margin:-4px 0 20px; font-size:0.84rem;">
          <a href="{{ route('password.help', ['role' => 'staff']) }}">Forgot password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg" id="staffSubmitBtn">Sign In to Console</button>
      </form>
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
      const form = document.getElementById('staffLoginForm');
      const submitBtn = document.getElementById('staffSubmitBtn');
      if (form && submitBtn) {
        form.addEventListener('submit', () => {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Signing in...';
        });
      }
    })();
  </script>
@endsection
