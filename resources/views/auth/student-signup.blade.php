@extends('layouts.guest')

@section('title', 'Student Registration — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width: 720px; margin: 0 auto; padding: 30px 32px;">
    <h1 style="font-size: 1.7rem; margin-bottom: 6px;">Student Voter Registration</h1>
    <p style="margin:0 0 18px; color:var(--cpsc-muted); font-size:0.93rem;">
      Create your CPSC voter account. New registrations start as <strong>Pending Approval</strong> and are activated by an election administrator before polls open.
    </p>

    <form method="POST" action="{{ route('student.signup.post') }}">
      @csrf
      <h2 class="form-section-title">1. Student Identity</h2>
      <div class="grid-2">
        <div class="form-group">
          <label for="student_id" class="form-label">Student ID</label>
          <input id="student_id" name="student_id" type="text" class="form-control @error('student_id') is-invalid @enderror" value="{{ old('student_id') }}" placeholder="25-0001" pattern="\d{2}-\d{4}" autocomplete="username" required>
          <span class="form-hint">Format: ##-#### (from your official CPSC ID)</span>
          @error('student_id') <span class="form-error">{{ $message }}</span> @enderror
        </div>
        <div class="form-group">
          <label for="first_name" class="form-label">First Name</label>
          <input id="first_name" name="first_name" type="text" class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name') }}" autocomplete="given-name" required>
          @error('first_name') <span class="form-error">{{ $message }}</span> @enderror
        </div>
        <div class="form-group">
          <label for="middle_name" class="form-label">Middle Name <span class="text-muted" style="font-weight:400;">(optional)</span></label>
          <input id="middle_name" name="middle_name" type="text" class="form-control" value="{{ old('middle_name') }}" autocomplete="additional-name">
        </div>
        <div class="form-group">
          <label for="last_name" class="form-label">Last Name</label>
          <input id="last_name" name="last_name" type="text" class="form-control @error('last_name') is-invalid @enderror" value="{{ old('last_name') }}" autocomplete="family-name" required>
          @error('last_name') <span class="form-error">{{ $message }}</span> @enderror
        </div>
      </div>

      <h2 class="form-section-title">2. Academic Term &amp; Institute</h2>
      <div class="grid-2">
        <div class="form-group" style="grid-column: 1 / -1;">
          <label for="institute_program" class="form-label">Institute &amp; Program</label>
          <select id="institute_program" name="institute_program" class="form-control @error('institute_program') is-invalid @enderror" required>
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
          @error('institute_program') <span class="form-error">{{ $message }}</span> @enderror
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

        <div class="form-group" style="grid-column: 1 / -1;">
          <label for="school_year" class="form-label">School Year</label>
          <input id="school_year" name="school_year" type="text" class="form-control @error('school_year') is-invalid @enderror" value="{{ old('school_year', $defaultSchoolYear) }}" pattern="\d{4}-\d{4}" required>
          <span class="form-hint">Defaulted to the active campus election term (YYYY-YYYY).</span>
          @error('school_year') <span class="form-error">{{ $message }}</span> @enderror
        </div>
      </div>

      <h2 class="form-section-title">3. Account Password</h2>
      <div class="grid-2">
        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <div class="input-with-toggle">
            <input id="password" name="password" type="password" class="form-control @error('password') is-invalid @enderror" minlength="8" autocomplete="new-password" required>
            <button type="button" class="pw-toggle-btn" aria-label="Show password" aria-pressed="false" data-toggle-pw="password">
              <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
          <span class="form-hint">Minimum 8 characters.</span>
          @error('password') <span class="form-error">{{ $message }}</span> @enderror
        </div>
        <div class="form-group">
          <label for="password_confirmation" class="form-label">Confirm Password</label>
          <div class="input-with-toggle">
            <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" minlength="8" autocomplete="new-password" required>
            <button type="button" class="pw-toggle-btn" aria-label="Show password confirmation" aria-pressed="false" data-toggle-pw="password_confirmation">
              <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-top:16px; padding-top:16px; border-top:1px solid var(--cpsc-divider);">
        <a href="{{ route('student.login') }}" class="btn btn-secondary">Back to Login</a>
        <button type="submit" class="btn btn-primary btn-lg">Submit Registration</button>
      </div>
    </form>
  </div>

  <script>
    document.querySelectorAll('[data-toggle-pw]').forEach(btn => {
      btn.addEventListener('click', () => {
        const input = document.getElementById(btn.getAttribute('data-toggle-pw'));
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      });
    });
  </script>
@endsection
