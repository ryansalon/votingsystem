@extends('layouts.guest')

@section('title', 'Student Registration — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width: 680px; margin: 0 auto;">
    <h1 style="font-size: 1.65rem; margin-bottom: 6px;">Student Voter Registration</h1>
    <p style="margin:0 0 18px; color:var(--cpsc-muted); font-size:0.92rem;">
      Create your CPSC voter account. New registrations start as <strong>Pending Approval</strong> and must be activated by an administrator before you can log in and vote.
    </p>

    <form method="POST" action="{{ route('student.signup.post') }}">
      @csrf
      <h2 style="font-size: 1.05rem; margin: 18px 0 12px; padding-bottom:6px; border-bottom:1px solid var(--cpsc-border);">Student Identity</h2>
      <div class="grid-2">
        <div class="form-group">
          <label for="student_id" class="form-label">Student ID</label>
          <input id="student_id" name="student_id" type="text" class="form-control" value="{{ old('student_id') }}" placeholder="25-0001" pattern="\d{2}-\d{4}" required>
          <span class="form-hint">Format: ##-####</span>
        </div>
        <div class="form-group">
          <label for="first_name" class="form-label">First Name</label>
          <input id="first_name" name="first_name" type="text" class="form-control" value="{{ old('first_name') }}" required>
        </div>
        <div class="form-group">
          <label for="middle_name" class="form-label">Middle Name (optional)</label>
          <input id="middle_name" name="middle_name" type="text" class="form-control" value="{{ old('middle_name') }}">
        </div>
        <div class="form-group">
          <label for="last_name" class="form-label">Last Name</label>
          <input id="last_name" name="last_name" type="text" class="form-control" value="{{ old('last_name') }}" required>
        </div>
      </div>

      <h2 style="font-size: 1.05rem; margin: 18px 0 12px; padding-bottom:6px; border-bottom:1px solid var(--cpsc-border);">Academic Term &amp; Institute</h2>
      <div class="grid-2">
        <div class="form-group" style="grid-column: 1 / -1;">
          <label for="institute_program" class="form-label">Institute &amp; Program</label>
          <select id="institute_program" name="institute_program" class="form-control" required>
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
          <input id="school_year" name="school_year" type="text" class="form-control" value="{{ old('school_year', $defaultSchoolYear) }}" pattern="\d{4}-\d{4}" required>
          <span class="form-hint">Defaulted to the active campus election term (YYYY-YYYY).</span>
        </div>
      </div>

      <h2 style="font-size: 1.05rem; margin: 18px 0 12px; padding-bottom:6px; border-bottom:1px solid var(--cpsc-border);">Account Password</h2>
      <div class="grid-2">
        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <input id="password" name="password" type="password" class="form-control" minlength="8" required>
          <span class="form-hint">Minimum 8 characters.</span>
        </div>
        <div class="form-group">
          <label for="password_confirmation" class="form-label">Confirm Password</label>
          <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" minlength="8" required>
        </div>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:12px;">
        <a href="{{ route('student.login') }}" class="btn btn-secondary">Back to Login</a>
        <button type="submit" class="btn btn-primary">Submit Registration</button>
      </div>
    </form>
  </div>
@endsection
