@extends('layouts.guest')

@section('title', 'Election Officials Sign In — CPSC Voting System')
@section('main_class', 'guest-main-auth')
@section('inline_alerts', '1')

@section('content')
  @php
    $isFieldError = !session('auth_error_kind');
    $usernameInvalid = $isFieldError && $errors->has('username');
    $passwordInvalid = $isFieldError && $errors->has('password');
  @endphp

  <div class="auth-split">
    <div class="auth-body">
      <div class="auth-body-inner">
        <h1>Officials Sign In</h1>
      <p class="auth-sub">Select your assigned role and enter your official credentials.</p>

      @if (session('status'))
        <div class="alert alert-success auth-alert" role="status">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          <div class="alert-body">{{ session('status') }}</div>
        </div>
      @endif

      @if ($errors->any())
        <div class="alert alert-danger auth-alert" id="authAlert" role="alert" tabindex="-1" data-autofocus-alert>
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div class="alert-body">
            @foreach ($errors->all() as $error)
              <div>{{ $error }}</div>
            @endforeach
          </div>
        </div>
      @endif

      <form method="POST" action="{{ route('staff.login.post') }}" id="staffLoginForm" data-auth-form>
        @csrf
        <fieldset class="auth-role-fieldset">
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
            class="form-control {{ $usernameInvalid ? 'is-invalid' : '' }}"
            value="{{ old('username') }}"
            placeholder="Enter official username"
            maxlength="100"
            autocapitalize="off"
            autocorrect="off"
            spellcheck="false"
            autocomplete="username"
            @if ($usernameInvalid) aria-invalid="true" aria-describedby="username_error" @endif
            required
            @if (!$errors->any()) autofocus @endif
          >
          @if ($usernameInvalid)
            <span class="form-error" id="username_error">{{ $errors->first('username') }}</span>
          @endif
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <div class="input-with-toggle">
            <input
              id="password"
              name="password"
              type="password"
              class="form-control {{ $passwordInvalid ? 'is-invalid' : '' }}"
              autocomplete="current-password"
              @if ($passwordInvalid) aria-invalid="true" aria-describedby="password_error" @endif
              required
            >
            <button type="button" class="pw-toggle-btn" aria-label="Show password" aria-pressed="false" data-toggle-pw="password">
              <svg class="icon icon-sm icon-eye" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="icon icon-sm icon-eye-off is-hidden" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
          </div>
          <span class="form-hint caps-warning is-hidden" data-caps-hint="password" role="status">Caps Lock is on.</span>
          @if ($passwordInvalid)
            <span class="form-error" id="password_error">{{ $errors->first('password') }}</span>
          @endif
        </div>

        <div class="auth-utility-row auth-utility-row-end">
          <a href="{{ route('password.help', ['role' => 'staff']) }}">Forgot password?</a>
        </div>

        <button
          type="submit"
          class="btn btn-primary btn-block btn-lg"
          id="staffSubmitBtn"
          data-submit-btn
          data-loading-label="Signing in..."
        >Sign In to Console</button>
      </form>

      <div class="auth-footer-links">
        <p class="auth-footer-secondary">
          Student voter? <a href="{{ route('student.login') }}">Sign in to the voter portal</a>
        </p>
      </div>
      </div>
    </div>

    <aside class="auth-aside" aria-label="Election officials console information">
      <div class="auth-aside-inner">
      <div>
        <div class="auth-accent-rule" aria-hidden="true"></div>
        <h2>Election Officials Console</h2>
        <p>Authorized management portal for CPSC CSG Commission on Elections administrators and staff operators.</p>

        <ul class="auth-checklist">
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Role-scoped controls for Administrators and Staff</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Registrar CSV voter import and approval queue auditing</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Real-time canvass tally and security audit log</span>
          </li>
        </ul>
      </div>

      <div class="auth-aside-footer">
        <div class="auth-aside-note">
          All official actions are recorded in the immutable security audit log.
        </div>
      </div>
      </div>
    </aside>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/auth.js') }}" defer></script>
@endpush
