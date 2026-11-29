@extends('layouts.admin')

@section('title', 'Candidates')
@section('page_title', 'Candidate Management')

@section('content')
  @php $authUser = auth('web')->user(); @endphp

  <details class="panel" {{ $errors->any() ? 'open' : '' }}>
    <summary>Promote Student to Candidate <span class="btn btn-primary btn-sm">+ Add Candidate</span></summary>
    <form method="POST" action="{{ route('admin.candidates.store') }}" enctype="multipart/form-data" style="margin-top:18px;">
      @csrf
      <div class="grid-2">
        <div class="form-group">
          <label for="student_id" class="form-label">Student</label>
          <select id="student_id" name="student_id" class="form-control" required>
            <option value="">-- Choose Student --</option>
            @foreach ($students as $s)
              <option value="{{ $s->student_id }}" {{ old('student_id') === $s->student_id ? 'selected' : '' }}>
                {{ $s->last_name }}, {{ $s->first_name }} ({{ $s->student_id }} · {{ $s->school_year }})
              </option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="election_id" class="form-label">Election</label>
          <select id="election_id" name="election_id" class="form-control" required>
            <option value="">-- Choose Election --</option>
            @foreach ($elections as $e)
              <option value="{{ $e->election_id }}" {{ (int)old('election_id') === (int)$e->election_id ? 'selected' : '' }}>
                {{ $e->name }} ({{ $e->school_year }})
              </option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="position_id" class="form-label">Position</label>
          <select id="position_id" name="position_id" class="form-control" required>
            <option value="">-- Choose Position --</option>
            @foreach ($positions as $p)
              <option value="{{ $p->position_id }}" {{ (int)old('position_id') === (int)$p->position_id ? 'selected' : '' }}>{{ $p->position_name }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="party_id" class="form-label">Party <span class="text-muted" style="font-weight:400;">(optional for Independent)</span></label>
          <select id="party_id" name="party_id" class="form-control">
            <option value="">Independent (No Party)</option>
            @foreach ($parties as $pr)
              <option value="{{ $pr->party_id }}" {{ (int)old('party_id') === (int)$pr->party_id ? 'selected' : '' }}>{{ $pr->party_name }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="platform_text" class="form-label">Platform</label>
          <textarea id="platform_text" name="platform_text" class="form-control" required>{{ old('platform_text') }}</textarea>
        </div>
        <div class="form-group">
          <label for="photo" class="form-label">Photo (JPG, PNG, GIF, WEBP · max 5 MB)</label>
          <input id="photo" name="photo" type="file" accept="image/*" class="form-control">
        </div>
        <div class="form-group" style="display:flex; align-items:center; gap:8px; padding-top:26px;">
          <input id="approved" name="approved" type="checkbox" value="1" {{ old('approved') ? 'checked' : '' }}>
          <label for="approved" style="margin:0; font-weight:600;">Mark as approved</label>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">{{ $authUser->isAdmin() ? 'Promote Candidate' : 'Submit for Approval' }}</button>
    </form>
  </details>

  <section class="panel">
    <div class="panel-header">
      <h2>All Candidates</h2>
      <span class="badge badge-muted">{{ $candidates->count() }} total</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Candidate</th>
            <th>Position &amp; Party</th>
            <th>Election</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($candidates as $c)
            <tr>
              <td>
                <div style="display:flex; align-items:center; gap:10px;">
                  <img src="{{ $c->resolvedPhotoUrl() }}" alt="{{ $c->student?->full_name }}" class="avatar" onerror="this.src='{{ asset('uploads/default.png') }}'">
                  <div>
                    <strong>{{ $c->student?->full_name }}</strong>
                    <div style="font-size:0.8rem; color:var(--cpsc-muted);">{{ $c->student?->institute_name }}</div>
                  </div>
                </div>
              </td>
              <td>
                <strong>{{ $c->position?->position_name }}</strong>
                <div style="font-size:0.82rem; color:var(--cpsc-muted);">{{ $c->party?->party_name ?? 'Independent' }}</div>
              </td>
              <td>{{ $c->election?->name }}</td>
              <td>
                <form method="POST" action="{{ route('admin.candidates.toggle', $c) }}">
                  @csrf
                  <button type="submit" class="badge badge-{{ $c->approved ? 'active' : 'pending' }}" style="cursor:pointer;">
                    {{ $c->approved ? 'Approved' : 'Pending' }}
                  </button>
                </form>
              </td>
              <td>
                <div style="display:flex; gap:6px;">
                  <a href="{{ route('admin.candidates.edit', $c) }}" class="btn btn-secondary btn-sm">Edit</a>
                  <form method="POST" action="{{ route('admin.candidates.destroy', $c) }}" onsubmit="return confirm('Delete this candidate?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="5" style="color:var(--cpsc-muted);">No candidates registered yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
