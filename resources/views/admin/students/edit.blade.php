@extends('layouts.admin')

@section('title', 'Edit Student')
@section('page_title', 'Edit Student — ' . $student->student_id)

@section('content')
  <section class="panel" style="max-width:740px;">
    <form method="POST" action="{{ route('admin.students.update', $student) }}">
      @csrf
      @method('PUT')
      <div class="grid-3">
        <div class="form-group">
          <label for="first_name" class="form-label">First Name</label>
          <input id="first_name" name="first_name" type="text" class="form-control" value="{{ old('first_name', $student->first_name) }}" required>
        </div>
        <div class="form-group">
          <label for="middle_name" class="form-label">Middle Name</label>
          <input id="middle_name" name="middle_name" type="text" class="form-control" value="{{ old('middle_name', $student->middle_name) }}">
        </div>
        <div class="form-group">
          <label for="last_name" class="form-label">Last Name</label>
          <input id="last_name" name="last_name" type="text" class="form-control" value="{{ old('last_name', $student->last_name) }}" required>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="institute_program" class="form-label">Institute &amp; Program</label>
          @php $currentCombo = $student->institute_name . '|' . $student->program_name; @endphp
          <select id="institute_program" name="institute_program" class="form-control" required>
            @foreach ($institutes->groupBy('institute_name') as $instName => $progs)
              <optgroup label="{{ $instName }}">
                @foreach ($progs as $p)
                  @php $v = $p->institute_name . '|' . $p->program_name; @endphp
                  <option value="{{ $v }}" {{ old('institute_program', $currentCombo) === $v ? 'selected' : '' }}>{{ $p->program_name }}</option>
                @endforeach
              </optgroup>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="year_level" class="form-label">Year Level</label>
          <input id="year_level" name="year_level" type="number" min="1" max="6" class="form-control" value="{{ old('year_level', $student->year_level) }}" required>
        </div>
        <div class="form-group">
          <label for="school_year" class="form-label">School Year</label>
          <input id="school_year" name="school_year" type="text" class="form-control" value="{{ old('school_year', $student->school_year) }}" required>
        </div>
        <div class="form-group">
          <label for="semester" class="form-label">Semester</label>
          <select id="semester" name="semester" class="form-control" required>
            <option value="1st" {{ old('semester', $student->semester) === '1st' ? 'selected' : '' }}>1st Semester</option>
            <option value="2nd" {{ old('semester', $student->semester) === '2nd' ? 'selected' : '' }}>2nd Semester</option>
          </select>
        </div>
        <div class="form-group">
          <label for="status" class="form-label">Account Status</label>
          <select id="status" name="status" class="form-control" required>
            <option value="active" {{ old('status', $student->status) === 'active' ? 'selected' : '' }}>Active</option>
            <option value="pending" {{ old('status', $student->status) === 'pending' ? 'selected' : '' }}>Pending Approval</option>
            <option value="inactive" {{ old('status', $student->status) === 'inactive' ? 'selected' : '' }}>Inactive</option>
          </select>
        </div>
        <div class="form-group" style="grid-column:span 2;">
          <label for="password" class="form-label">New Password (leave blank to keep current)</label>
          <input id="password" name="password" type="password" minlength="8" class="form-control">
        </div>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary">{{ auth('web')->user()->isAdmin() ? 'Save Changes' : 'Submit for Approval' }}</button>
        <a href="{{ route('admin.students.index') }}" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </section>
@endsection
