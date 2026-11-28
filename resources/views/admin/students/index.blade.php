@extends('layouts.admin')

@section('title', 'Students')
@section('page_title', 'Student Voter Registry')

@section('content')
  @php $authUser = auth('web')->user(); @endphp

  @if ($pendingCount > 0)
    <div class="alert alert-warning" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <span><strong>{{ $pendingCount }} student registration(s)</strong> are awaiting activation.</span>
      <a href="{{ route('admin.students.index', ['status' => 'pending']) }}" class="btn btn-gold btn-sm">Show Pending Only</a>
    </div>
  @endif

  <details class="panel" {{ $errors->any() ? 'open' : '' }}>
    <summary>Add New Student <span class="btn btn-primary btn-sm">+ Add Student</span></summary>
    <form method="POST" action="{{ route('admin.students.store') }}" style="margin-top:18px;">
      @csrf
      <div class="grid-3">
        <div class="form-group">
          <label for="student_id" class="form-label">Student ID</label>
          <input id="student_id" name="student_id" type="text" class="form-control" value="{{ old('student_id') }}" placeholder="25-0001" pattern="\d{2}-\d{4}" required>
        </div>
        <div class="form-group">
          <label for="first_name" class="form-label">First Name</label>
          <input id="first_name" name="first_name" type="text" class="form-control" value="{{ old('first_name') }}" required>
        </div>
        <div class="form-group">
          <label for="middle_name" class="form-label">Middle Name</label>
          <input id="middle_name" name="middle_name" type="text" class="form-control" value="{{ old('middle_name') }}">
        </div>
        <div class="form-group">
          <label for="last_name" class="form-label">Last Name</label>
          <input id="last_name" name="last_name" type="text" class="form-control" value="{{ old('last_name') }}" required>
        </div>
        <div class="form-group" style="grid-column:span 2;">
          <label for="institute_program" class="form-label">Institute &amp; Program</label>
          <select id="institute_program" name="institute_program" class="form-control" required>
            <option value="">-- Select Institute &amp; Program --</option>
            @foreach ($institutes->groupBy('institute_name') as $instName => $progs)
              <optgroup label="{{ $instName }}">
                @foreach ($progs as $p)
                  @php $v = $p->institute_name . '|' . $p->program_name; @endphp
                  <option value="{{ $v }}" {{ old('institute_program') === $v ? 'selected' : '' }}>{{ $p->program_name }}</option>
                @endforeach
              </optgroup>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="year_level" class="form-label">Year Level</label>
          <input id="year_level" name="year_level" type="number" min="1" max="6" class="form-control" value="{{ old('year_level', 1) }}" required>
        </div>
        <div class="form-group">
          <label for="school_year" class="form-label">School Year</label>
          <input id="school_year" name="school_year" type="text" class="form-control" value="{{ old('school_year', $defaultSchoolYear) }}" pattern="\d{4}-\d{4}" required>
        </div>
        <div class="form-group">
          <label for="semester" class="form-label">Semester</label>
          <select id="semester" name="semester" class="form-control" required>
            <option value="1st" {{ old('semester', '1st') === '1st' ? 'selected' : '' }}>1st Semester</option>
            <option value="2nd" {{ old('semester') === '2nd' ? 'selected' : '' }}>2nd Semester</option>
          </select>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="password" class="form-label">Initial Password</label>
          <input id="password" name="password" type="password" minlength="8" class="form-control" required>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">{{ $authUser->isAdmin() ? 'Add Student' : 'Submit for Approval' }}</button>
    </form>
  </details>

  <section class="panel">
    <form method="GET" action="{{ route('admin.students.index') }}" style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:16px;">
      <input name="search" type="text" class="form-control" style="flex:1; min-width:200px;" placeholder="Search Student ID, name, or program..." value="{{ $search }}" aria-label="Search students">
      <select name="status" class="form-control" style="width:auto;" aria-label="Filter by status">
        <option value="">All Statuses</option>
        <option value="pending" {{ $statusFilter === 'pending' ? 'selected' : '' }}>Pending</option>
        <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Active</option>
        <option value="inactive" {{ $statusFilter === 'inactive' ? 'selected' : '' }}>Inactive</option>
      </select>
      <select name="institute" class="form-control" style="width:auto;" aria-label="Filter by institute">
        <option value="">All Institutes</option>
        @foreach ($uniqueInstitutes as $inst)
          <option value="{{ $inst }}" {{ $instituteFilter === $inst ? 'selected' : '' }}>{{ $inst }}</option>
        @endforeach
      </select>
      <select name="school_year" class="form-control" style="width:auto;" aria-label="Filter by school year">
        <option value="">All School Years</option>
        @foreach ($schoolYears as $sy)
          <option value="{{ $sy }}" {{ $schoolYearFilter === $sy ? 'selected' : '' }}>{{ $sy }}</option>
        @endforeach
      </select>
      <button type="submit" class="btn btn-primary btn-sm">Filter</button>
      <a href="{{ route('admin.students.index') }}" class="btn btn-secondary btn-sm">Reset</a>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Student ID</th>
            <th>Name</th>
            <th>Institute &amp; Program</th>
            <th>Term</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($students as $s)
            <tr>
              <td class="tabular"><strong>{{ $s->student_id }}</strong></td>
              <td>
                {{ $s->full_name }}
                @if (in_array($s->student_id, $staffPendingIds, true))
                  <span class="badge badge-warning">Pending Change</span>
                @endif
              </td>
              <td style="font-size:0.86rem;">
                {{ $s->institute_name }}<br>
                <span style="color:var(--cpsc-muted);">{{ $s->program_name }} · Year {{ $s->year_level }}</span>
              </td>
              <td style="font-size:0.86rem;">{{ $s->school_year }} · {{ $s->semester }} Sem</td>
              <td>
                <span class="badge badge-{{ $s->status === 'active' ? 'active' : ($s->status === 'pending' ? 'pending' : 'danger') }}">
                  {{ ucfirst($s->status) }}
                </span>
              </td>
              <td>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  @if ($authUser->isAdmin() && $s->status === 'pending')
                    <form method="POST" action="{{ route('admin.students.approve', $s) }}">
                      @csrf
                      <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                    </form>
                  @endif
                  <a href="{{ route('admin.students.edit', $s) }}" class="btn btn-secondary btn-sm">Edit</a>
                  <form method="POST" action="{{ route('admin.students.destroy', $s) }}" onsubmit="return confirm('Delete student {{ $s->student_id }}?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" style="color:var(--cpsc-muted);">No matching students found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($students->hasPages())
      <div class="pagination-bar">
        <span style="font-size:0.85rem; color:var(--cpsc-muted);">Showing {{ $students->firstItem() }}–{{ $students->lastItem() }} of {{ $students->total() }}</span>
        <nav>
          @if ($students->previousPageUrl())
            <a href="{{ $students->previousPageUrl() }}" class="btn btn-secondary btn-sm">Previous</a>
          @endif
          @if ($students->nextPageUrl())
            <a href="{{ $students->nextPageUrl() }}" class="btn btn-secondary btn-sm">Next</a>
          @endif
        </nav>
      </div>
    @endif
  </section>
@endsection
