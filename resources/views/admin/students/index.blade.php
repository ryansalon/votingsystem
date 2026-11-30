@extends('layouts.admin')

@section('title', 'Students')
@section('page_title', 'Student Voter Registry')

@section('content')
  @php $authUser = auth('web')->user(); @endphp

  @if ($pendingCount > 0)
    <div class="alert alert-warning" style="align-items:center; justify-content:space-between; flex-wrap:wrap;">
      <div style="display:flex; align-items:center; gap:10px;">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <span><strong>{{ $pendingCount }} student registration(s)</strong> are awaiting activation.</span>
      </div>
      <a href="{{ route('admin.students.index', ['status' => 'pending']) }}" class="btn btn-gold btn-sm">Show Pending Only</a>
    </div>
  @endif

  @if ($authUser->isAdmin())
    <details class="panel" {{ ($errors->has('csv_file') || $errors->has('default_school_year') || $errors->has('default_semester') || $errors->has('default_password')) ? 'open' : '' }}>
      <summary>Import Verified Registrar Enrollment List (Excel / CSV) <span class="btn btn-primary btn-sm">Import Excel / CSV</span></summary>
      <form method="POST" action="{{ route('admin.students.import') }}" enctype="multipart/form-data" style="margin-top:16px;">
        @csrf
        <p class="text-muted" style="margin:0 0 14px; font-size:0.88rem;">
          Upload the official Registrar enrollment spreadsheet (<strong>.xlsx</strong> or <strong>.csv</strong>). Imported students are verified as enrolled for the semester and automatically activated as eligible voters. Accepted columns: <code>Student ID</code>, <code>First Name</code>, <code>Middle Name</code> (optional), <code>Last Name</code>, <code>Institute</code>, <code>Program</code>, <code>Year Level</code>, plus optional <code>School Year</code>, <code>Semester</code>, and <code>Password</code> (or set defaults below).
        </p>

        <div class="grid-3" style="margin-bottom:12px;">
          <div class="form-group" style="margin-bottom:0;">
            <label for="default_school_year" class="form-label">Default School Year <span class="form-label-optional">(if omitted in file)</span></label>
            <input id="default_school_year" name="default_school_year" type="text" class="form-control tabular" value="{{ old('default_school_year', $defaultSchoolYear) }}" placeholder="2026-2027" pattern="\d{4}-\d{4}">
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label for="default_semester" class="form-label">Default Semester <span class="form-label-optional">(if omitted in file)</span></label>
            <select id="default_semester" name="default_semester" class="form-control">
              <option value="">Use spreadsheet column</option>
              <option value="1st" {{ old('default_semester') === '1st' ? 'selected' : '' }}>1st Semester</option>
              <option value="2nd" {{ old('default_semester') === '2nd' ? 'selected' : '' }}>2nd Semester</option>
            </select>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label for="default_password" class="form-label">Default Initial Password <span class="form-label-optional">(if omitted in file)</span></label>
            <input id="default_password" name="default_password" type="text" class="form-control" value="{{ old('default_password') }}" placeholder="e.g., Cpsc2026! (min 8 chars)" minlength="8">
          </div>
        </div>

        <div class="form-group" style="margin-bottom:14px;">
          <label style="display:inline-flex; align-items:center; gap:8px; font-size:0.86rem; cursor:pointer;">
            <input type="checkbox" name="update_existing" value="1" {{ old('update_existing', '1') ? 'checked' : '' }}>
            <span><strong>Verify &amp; update existing students for this semester</strong> — updates term/year/institute and activates pending accounts found in the Registrar sheet without changing their passwords.</span>
          </label>
        </div>

        <div style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
          <div class="form-group" style="flex:1; min-width:260px; margin-bottom:0;">
            <label for="csv_file" class="form-label">Registrar Excel (.xlsx) or CSV File (max 10 MB)</label>
            <input id="csv_file" name="csv_file" type="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-primary">Upload &amp; Import</button>
          <a href="{{ route('admin.students.import-excel-template') }}" class="btn btn-secondary">Download Excel (.xlsx)</a>
          <a href="{{ route('admin.students.import-template') }}" class="btn btn-secondary">CSV Template</a>
        </div>
      </form>
    </details>
  @endif

  <details class="panel" {{ ($errors->any() && !$errors->has('csv_file')) ? 'open' : '' }}>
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
    <form method="GET" action="{{ route('admin.students.index') }}" class="filter-bar">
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

    @if ($authUser->isAdmin() && $pendingCount > 0)
      <form id="bulkApproveForm" method="POST" action="{{ route('admin.students.bulk-approve') }}" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
        @csrf
        <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.86rem; cursor:pointer;">
          <input type="checkbox" id="selectAllPending">
          Select all pending on this page
        </label>
        <button type="submit" class="btn btn-primary btn-sm">Approve Selected Pending</button>
      </form>
    @endif

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            @if ($authUser->isAdmin() && $pendingCount > 0)
              <th style="width:36px;"><span class="sr-only">Select</span></th>
            @endif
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
              @if ($authUser->isAdmin() && $pendingCount > 0)
                <td>
                  @if ($s->status === 'pending')
                    <input type="checkbox" form="bulkApproveForm" name="student_ids[]" value="{{ $s->student_id }}" class="pending-check" aria-label="Select {{ $s->student_id }}">
                  @endif
                </td>
              @endif
              <td class="tabular"><strong>{{ $s->student_id }}</strong></td>
              <td>
                {{ $s->full_name }}
                @if (in_array($s->student_id, $staffPendingIds, true))
                  <span class="badge badge-warning">Pending Change</span>
                @endif
              </td>
              <td style="font-size:0.86rem;">
                {{ $s->institute_name }}<br>
                <span class="text-muted">{{ $s->program_name }} · Year {{ $s->year_level }}</span>
              </td>
              <td class="tabular" style="font-size:0.86rem;">{{ $s->school_year }} · {{ $s->semester }} Sem</td>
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
            <tr><td colspan="{{ ($authUser->isAdmin() && $pendingCount > 0) ? 7 : 6 }}" class="text-muted">No matching students found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($students->hasPages())
      <div class="pagination-bar">
        <span class="text-muted" style="font-size:0.85rem;">Showing {{ $students->firstItem() }}–{{ $students->lastItem() }} of {{ $students->total() }}</span>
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

  @if ($authUser->isAdmin() && $pendingCount > 0)
    <script>
      (function () {
        const master = document.getElementById('selectAllPending');
        if (!master) return;
        master.addEventListener('change', () => {
          document.querySelectorAll('.pending-check').forEach(cb => { cb.checked = master.checked; });
        });
      })();
    </script>
  @endif
@endsection
