@extends('layouts.guest')

@section('title', 'Admin & Staff Login — CPSC Voting System')

@section('content')
  <div class="auth-split">
    <aside class="auth-aside">
      <div>
        <div class="auth-seal-row">
          <img src="{{ asset('cpsc logo2.png') }}" alt="CPSC Logo" width="44" height="44">
          <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC CSG Logo" width="44" height="44">
        </div>
        <h2>Election Officials Console</h2>
        <p>Authorized portal for CPSC CSG Commission on Elections administrators and operations staff.</p>

        <ul class="auth-checklist">
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Role-scoped access for Administrators and Staff</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Approval queue auditing for all staff-proposed changes</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Live canvass tally &amp; anonymized ballot exports</span>
          </li>
        </ul>
      </div>

      <div style="font-size:0.8rem; color:#9ec0b2;">
        Looking to cast a student ballot? <a href="{{ route('student.login') }}" style="color:#ffffff; font-weight:600;">Switch to Student Login</a>
      </div>
    </aside>

    <div class="auth-body">
      <h1>Election Officials Sign In</h1>
      <p class="auth-sub">Select your assigned role and enter your credentials.</p>

      <form method="POST" action="{{ route('staff.login.post') }}">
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
          <a href="{{ route('password.help', ['role' => 'staff']) }}">Forgot password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg">Sign In</button>
      </form>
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
