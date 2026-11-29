@extends('layouts.admin')

@section('title', 'Elections')
@section('page_title', 'Election Management')

@section('content')
  @php $authUser = auth('web')->user(); @endphp

  @if (session('force_delete_election'))
    @php $fd = session('force_delete_election'); @endphp
    <div class="alert alert-danger" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
      <div>
        <strong>Cannot delete "{{ $fd['name'] }}":</strong> It has {{ $fd['candidates'] }} candidate(s) and {{ $fd['ballots'] }} ballot(s).
      </div>
      <form method="POST" action="{{ route('admin.elections.force', $fd['id']) }}" onsubmit="return confirm('Permanently delete ALL votes, ballots, candidates, and this election? This cannot be undone.');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-sm">Force Delete Everything</button>
      </form>
    </div>
  @endif

  <details class="panel" {{ $errors->any() ? 'open' : '' }}>
    <summary>Create New Election <span class="btn btn-primary btn-sm">+ New Election</span></summary>
    <form method="POST" action="{{ route('admin.elections.store') }}" style="margin-top:18px;">
      @csrf
      @if ($authUser->isStaff())
        <div class="alert alert-info">Staff election proposals are sent to the administrator approval queue before going live.</div>
      @endif
      <div class="grid-2">
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="name" class="form-label">Election Name</label>
          <input id="name" name="name" type="text" class="form-control" value="{{ old('name') }}" placeholder="e.g., CSG General Elections 2026" required>
        </div>
        <div class="form-group">
          <label for="start_at" class="form-label">Start Date &amp; Time</label>
          <input id="start_at" name="start_at" type="datetime-local" class="form-control" value="{{ old('start_at', now()->addHour()->format('Y-m-d\TH:i')) }}" required>
        </div>
        <div class="form-group">
          <label for="end_at" class="form-label">End Date &amp; Time</label>
          <input id="end_at" name="end_at" type="datetime-local" class="form-control" value="{{ old('end_at', now()->addWeek()->format('Y-m-d\TH:i')) }}" required>
        </div>
        <div class="form-group">
          <label for="school_year" class="form-label">School Year</label>
          <select id="school_year" name="school_year" class="form-control" required>
            @foreach ($schoolYears as $sy)
              <option value="{{ $sy }}" {{ old('school_year', date('Y') . '-' . (date('Y') + 1)) === $sy ? 'selected' : '' }}>{{ $sy }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="semester" class="form-label">Semester</label>
          <select id="semester" name="semester" class="form-control" required>
            <option value="1st" {{ old('semester', '1st') === '1st' ? 'selected' : '' }}>1st Semester</option>
            <option value="2nd" {{ old('semester') === '2nd' ? 'selected' : '' }}>2nd Semester</option>
          </select>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="description" class="form-label">Description (optional)</label>
          <textarea id="description" name="description" class="form-control">{{ old('description') }}</textarea>
        </div>
        <div class="form-group" style="grid-column:1 / -1; display:flex; align-items:center; gap:8px;">
          <input id="show_live_tally" name="show_live_tally" type="checkbox" value="1" {{ old('show_live_tally') ? 'checked' : '' }}>
          <label for="show_live_tally" style="margin:0; font-weight:600; font-size:0.88rem;">Show live candidate vote counts to students while polls are open <span class="text-muted" style="font-weight:400;">(unchecked = turnout % only until close)</span></label>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">{{ $authUser->isAdmin() ? 'Create Election' : 'Submit for Approval' }}</button>
    </form>
  </details>

  <section class="panel">
    <div class="panel-header">
      <h2>All Elections</h2>
      <span class="badge badge-muted">{{ $elections->count() }} total</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Election</th>
            <th>Term</th>
            <th>Schedule</th>
            <th>Status</th>
            <th>Activity</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($elections as $e)
            @php $st = $e->computedStatus(); @endphp
            <tr>
              <td>
                <strong>{{ $e->name }}</strong>
                <div style="font-size:0.8rem; color:var(--cpsc-muted);">By {{ $e->creator?->username ?? 'System' }}</div>
              </td>
              <td>{{ $e->school_year }} · {{ $e->semester }} Sem</td>
              <td style="font-size:0.84rem;">
                {{ $e->start_at->format('M j, Y g:i A') }}<br>
                to {{ $e->end_at->format('M j, Y g:i A') }}
              </td>
              <td><span class="badge badge-{{ $st }}">{{ ucfirst($st) }}</span></td>
              <td class="tabular" style="font-size:0.85rem;">{{ $e->candidates_count }} cand · {{ $e->ballots_count }} ballots</td>
              <td>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  <a href="{{ route('admin.elections.edit', $e) }}" class="btn btn-secondary btn-sm">Edit</a>
                  @if ($authUser->isAdmin() && $st === 'upcoming')
                    <form method="POST" action="{{ route('admin.elections.start', $e) }}" onsubmit="return confirm('Start this election immediately?');">
                      @csrf
                      <button type="submit" class="btn btn-primary btn-sm">Start Now</button>
                    </form>
                  @endif
                  @if ($authUser->isAdmin() && $st === 'active')
                    <form method="POST" action="{{ route('admin.elections.end', $e) }}" onsubmit="return confirm('Close this election immediately?');">
                      @csrf
                      <button type="submit" class="btn btn-gold btn-sm">End Now</button>
                    </form>
                  @endif
                  <form method="POST" action="{{ route('admin.elections.destroy', $e) }}" onsubmit="return confirm('Delete this election?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" style="color:var(--cpsc-muted);">No elections created yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
