@extends('layouts.guest')

@section('title', 'Student Registration — CPSC Voting System')

@section('content')
  <div class="panel signup-panel">
    <h1 class="signup-title">Student Voter Registration</h1>
    <p class="signup-sub">
      Create your CPSC voter account. New registrations start as <strong>Pending Approval</strong> and are activated by an election administrator before polls open.
    </p>

    <div class="alert alert-info signup-registrar-note" role="note">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">
        <strong>Already imported by the Registrar?</strong> Try <a href="{{ route('student.login') }}">signing in first</a> — you only need to register here if your Student ID is not yet in the system.
      </div>
    </div>

    <form method="POST" action="{{ route('student.signup.post') }}" id="studentSignupForm" data-auth-form>
      @csrf
      <h2 class="form-section-title">Student Identity</h2>
      <div class="grid-2">
        <div class="form-group">
          <label for="student_id" class="form-label">Student ID</label>
          <input
            id="student_id"
            name="student_id"
            type="text"
            class="form-control tabular @error('student_id') is-invalid @enderror"
            value="{{ old('student_id') }}"
            placeholder="e.g., 25-0001"
            pattern="\d{2}-\d{4}"
            maxlength="20"
            autocapitalize="off"
            autocorrect="off"
            spellcheck="false"
            autocomplete="username"
            aria-describedby="signup_id_hint @error('student_id') signup_id_error @enderror"
            @error('student_id') aria-invalid="true" @enderror
            required
          >
          <span class="form-hint" id="signup_id_hint">Format: YY-NNNN (from your official CPSC ID)</span>
          @error('student_id') <span class="form-error" id="signup_id_error">{{ $message }}</span> @enderror
        </div>
        <div class="form-group">
          <label for="first_name" class="form-label">First Name</label>
          <input id="first_name" name="first_name" type="text" class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name') }}" autocomplete="given-name" @error('first_name') aria-invalid="true" aria-describedby="signup_fn_error" @enderror required>
          @error('first_name') <span class="form-error" id="signup_fn_error">{{ $message }}</span> @enderror
        </div>
        <div class="form-group">
          <label for="middle_name" class="form-label">Middle Name <span class="form-label-optional">(optional)</span></label>
          <input id="middle_name" name="middle_name" type="text" class="form-control" value="{{ old('middle_name') }}" autocomplete="additional-name">
        </div>
        <div class="form-group">
          <label for="last_name" class="form-label">Last Name</label>
          <input id="last_name" name="last_name" type="text" class="form-control @error('last_name') is-invalid @enderror" value="{{ old('last_name') }}" autocomplete="family-name" @error('last_name') aria-invalid="true" aria-describedby="signup_ln_error" @enderror required>
          @error('last_name') <span class="form-error" id="signup_ln_error">{{ $message }}</span> @enderror
        </div>
      </div>

      <h2 class="form-section-title">Academic Term &amp; Institute</h2>
      <div class="grid-2">
        <div class="form-group grid-span-full">
          <label for="institute_program" class="form-label">Institute &amp; Program</label>
          <select id="institute_program" name="institute_program" class="form-control @error('institute_program') is-invalid @enderror" @error('institute_program') aria-invalid="true" aria-describedby="signup_inst_error" @enderror required>
            <option value="">-- Select Institute &amp; Program --</option>
            @foreach ($institutes->groupBy('institute_name') as $instName => $programs)
              <optgroup label="{{ $instName }}">
                @foreach ($programs as $p)
                  @php $val = $p->institute_name . '|' . $p->program_name; @endphp
                  <option value="{{ $val }}" {{ old('institute_program') === $val ? 'selected' : '' }}>{{ $p->program_name }}</option>
                @endforeach
              </optgroup>
            @endforeach
          </select>
          @error('institute_program') <span class="form-error" id="signup_inst_error">{{ $message }}</span> @enderror
        </div>

        <div class="form-group">
          <label for="year_level" class="form-label">Year Level</label>
          <select id="year_level" name="year_level" class="form-control" required>
            @for ($y = 1; $y <= 4; $y++)
              <option value="{{ $y }}" {{ (int)old('year_level', 1) === $y ? 'selected' : '' }}>Year {{ $y }}</option>
            @endfor
          </select>
        </div>

        <div class="form-group">
          <label for="semester" class="form-label">Semester</label>
          <select id="semester" name="semester" class="form-control" required>
            <option value="1st" {{ old('semester', $defaultSemester) === '1st' ? 'selected' : '' }}>1st Semester</option>
            <option value="2nd" {{ old('semester', $defaultSemester) === '2nd' ? 'selected' : '' }}>2nd Semester</option>
          </select>
        </div>

        <div class="form-group grid-span-full">
          <label for="school_year" class="form-label">School Year</label>
          <input id="school_year" name="school_year" type="text" class="form-control tabular @error('school_year') is-invalid @enderror" value="{{ old('school_year', $defaultSchoolYear) }}" pattern="\d{4}-\d{4}" @error('school_year') aria-invalid="true" aria-describedby="signup_sy_error" @enderror required>
          <span class="form-hint">Defaulted to the active campus election term (YYYY-YYYY).</span>
          @error('school_year') <span class="form-error" id="signup_sy_error">{{ $message }}</span> @enderror
        </div>
      </div>

      <h2 class="form-section-title">Account Password</h2>
      <div class="grid-2">
        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <div class="input-with-toggle">
            <input
              id="password"
              name="password"
              type="password"
              class="form-control @error('password') is-invalid @enderror"
              minlength="8"
              autocomplete="new-password"
              aria-describedby="pw_strength_hint @error('password') signup_pw_error @enderror"
              @error('password') aria-invalid="true" @enderror
              required
            >
            <button type="button" class="pw-toggle-btn" aria-label="Show password" aria-pressed="false" data-toggle-pw="password">
              <svg class="icon icon-sm icon-eye" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="icon icon-sm icon-eye-off is-hidden" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
          </div>
          <span class="form-hint" id="pw_strength_hint" data-pw-strength="password" role="status">Minimum 8 characters.</span>
          <span class="form-hint caps-warning is-hidden" data-caps-hint="password" role="status">Caps Lock is on.</span>
          @error('password') <span class="form-error" id="signup_pw_error">{{ $message }}</span> @enderror
        </div>
        <div class="form-group">
          <label for="password_confirmation" class="form-label">Confirm Password</label>
          <div class="input-with-toggle">
            <input
              id="password_confirmation"
              name="password_confirmation"
              type="password"
              class="form-control"
              minlength="8"
              autocomplete="new-password"
              aria-describedby="pw_match_hint"
              required
            >
            <button type="button" class="pw-toggle-btn" aria-label="Show password confirmation" aria-pressed="false" data-toggle-pw="password_confirmation">
              <svg class="icon icon-sm icon-eye" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="icon icon-sm icon-eye-off is-hidden" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
          </div>
          <span class="form-hint" id="pw_match_hint" data-pw-match="password|password_confirmation" role="status">Re-enter your password to confirm.</span>
        </div>
      </div>

      <div class="signup-actions">
        <a href="{{ route('student.login') }}" class="btn btn-secondary">Back to Sign In</a>
        <button type="submit" class="btn btn-primary btn-lg" data-submit-btn data-loading-label="Submitting...">Submit Registration</button>
      </div>
    </form>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/auth.js') }}" defer></script>
@endpush
