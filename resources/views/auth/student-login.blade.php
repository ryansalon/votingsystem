@extends('layouts.guest')

@section('title', 'Student Sign In — CPSC Voting System')
@section('main_class', 'guest-main-auth')
@section('inline_alerts', '1')

@section('content')
  @php
    $isFieldError = !session('auth_error_kind');
    $studentIdInvalid = $isFieldError && $errors->has('student_id');
    $passwordInvalid = $isFieldError && $errors->has('password');
    $pollsOpen = $activeElections->isNotEmpty();
  @endphp

  <div class="auth-split">
    <div class="auth-body">
      <div class="auth-body-inner">
        <h1>Student Sign In</h1>
      <p class="auth-sub">Enter your CPSC Student ID and password to continue.</p>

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

      <form method="POST" action="{{ route('student.login.post') }}" id="studentLoginForm" data-auth-form>
        @csrf
        <div class="form-group">
          <label for="student_id" class="form-label">Student ID</label>
          <input
            id="student_id"
            name="student_id"
            type="text"
            class="form-control tabular {{ $studentIdInvalid ? 'is-invalid' : '' }}"
            value="{{ old('student_id') }}"
            placeholder="e.g., 25-0001"
            maxlength="20"
            autocapitalize="off"
            autocorrect="off"
            spellcheck="false"
            autocomplete="username"
            aria-describedby="{{ $studentIdInvalid ? 'student_id_hint student_id_error' : 'student_id_hint' }}"
            @if ($studentIdInvalid) aria-invalid="true" @endif
            required
            @if (!$errors->any()) autofocus @endif
          >
          <span class="form-hint" id="student_id_hint">Format: YY-NNNN (e.g., 25-0001)</span>
          @if ($studentIdInvalid)
            <span class="form-error" id="student_id_error">{{ $errors->first('student_id') }}</span>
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

        <div class="auth-utility-row">
          <span class="text-muted">Using a lab PC? Sign out after voting.</span>
          <a href="{{ route('password.help') }}">Forgot password?</a>
        </div>

        <button
          type="submit"
          class="btn btn-primary btn-block btn-lg"
          id="loginSubmitBtn"
          data-submit-btn
          data-loading-label="Signing in..."
        >{{ $pollsOpen ? 'Sign In to Vote' : 'Sign In to Portal' }}</button>
      </form>

      <div class="auth-footer-links">
        @if (config('voting.allow_student_signup', true))
          <p class="auth-footer-primary">
            New CPSC student? <a href="{{ route('student.signup') }}" class="auth-footer-cta">Register your voter account</a>
          </p>
        @endif
        <p class="auth-footer-secondary">
          Election official? <a href="{{ route('staff.login') }}">Sign in to the officials console</a>
        </p>
      </div>
      </div>
    </div>

    <aside class="auth-aside" aria-label="Voter portal information">
      <div class="auth-aside-inner">
      <div>
        <div class="auth-accent-rule" aria-hidden="true"></div>
        <h2>Student Voter Portal</h2>
        <p>Sign in with your verified CPSC Student ID to view your eligible campus and institute races and cast your secret ballot.</p>

        <ul class="auth-checklist">
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Secret ballot — your Student ID is never linked to your vote choices</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Automatic eligibility — only races for your term and institute appear</span>
          </li>
          <li>
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Anonymous receipt — confirm your vote was recorded with a 12-character code</span>
          </li>
        </ul>
      </div>

      <div class="auth-aside-footer">
        <div class="auth-aside-status">
          @if ($pollsOpen)
            <div class="auth-aside-status-head">
              <span class="status-dot status-dot-open" aria-hidden="true"></span>
              <span>Polls Currently Open</span>
            </div>
            @foreach ($activeElections as $el)
              <div class="auth-aside-election tabular">{{ $el->name }} · closes {{ $el->end_at->format('M j, g:i A') }}</div>
            @endforeach
          @else
            <div class="auth-aside-status-head">
              <span class="status-dot status-dot-closed" aria-hidden="true"></span>
              <span>No Polls Currently Open</span>
            </div>
            <div class="auth-aside-election">You can still sign in to check your voter approval status or review past results.</div>
          @endif
        </div>

        <div class="auth-aside-note">
          Already voted? <a href="{{ route('receipt.verify') }}" class="auth-aside-link">Verify your receipt code</a>
        </div>
      </div>
      </div>
    </aside>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/auth.js') }}" defer></script>
@endpush
