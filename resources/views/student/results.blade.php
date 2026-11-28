@extends('layouts.student')

@section('title', 'Official Election Results')
@section('page_title', 'Official Election Results')

@section('content')
  @if ($notice)
    <div class="alert alert-warning">{{ $notice }}</div>
  @endif

  @if ($completedElections->isNotEmpty())
    <form method="GET" action="{{ route('student.results') }}" class="panel" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap;">
      <div style="flex:1; min-width:240px;">
        <label for="resultElection" class="form-label">Completed Election</label>
        <select id="resultElection" name="election_id" class="form-control">
          @foreach ($completedElections as $e)
            <option value="{{ $e->election_id }}" {{ $electionId === (int)$e->election_id ? 'selected' : '' }}>
              {{ $e->name }} (Ended {{ $e->end_at->format('M j, Y') }})
            </option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="btn btn-secondary">View Results</button>
    </form>
  @else
    <div class="alert alert-info">No completed elections yet for {{ $student->school_year }} ({{ $student->semester }} Semester).</div>
  @endif

  @if ($tally['election'])
    <div class="stat-strip">
      <div class="stat-tile"><div class="stat-label">Total Ballots Cast</div><div class="stat-value">{{ $tally['total_votes'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Eligible Voters</div><div class="stat-value">{{ $tally['eligible_students'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Turnout</div><div class="stat-value">{{ $tally['voter_turnout'] }}%</div></div>
    </div>

    @if (!empty($tally['winners']))
      <section class="panel">
        <div class="panel-header">
          <h2>Official Winners</h2>
          <span class="badge badge-completed">Completed</span>
        </div>
        <div class="grid-2">
          @foreach ($tally['winners'] as $pos)
            @foreach ($pos['winners'] as $w)
              <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; padding:12px 14px; border:1px solid #fde68a; background:#fffbeb; border-radius:10px;">
                <div>
                  <div style="font-size:0.78rem; font-weight:700; color:#92400e; text-transform:uppercase;">{{ $pos['position_name'] }}</div>
                  <div style="font-weight:700;">{{ $w['candidate_name'] }}</div>
                  <div style="font-size:0.82rem; color:var(--cpsc-muted);">{{ $w['party_name'] ?? 'Independent' }}</div>
                </div>
                <div class="tabular" style="text-align:right;">
                  <div style="font-weight:700;">{{ $w['vote_count'] }} votes</div>
                  <div style="font-size:0.82rem; color:var(--cpsc-muted);">{{ $w['percentage'] }}%</div>
                </div>
              </div>
            @endforeach
          @endforeach
        </div>
      </section>
    @endif

    <section class="panel">
      <div class="panel-header"><h2>Final Tally by Position</h2></div>
      @forelse ($tally['vote_tally'] as $pos)
        <div style="margin-bottom:20px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <h3 style="margin:0; font-size:1.05rem;">{{ $pos['position_name'] }}</h3>
            <span class="badge badge-muted tabular">{{ $pos['total_votes'] }} total votes</span>
          </div>
          @foreach ($pos['candidates'] as $c)
            <div style="padding:10px 0; border-top:1px solid #e8efeb;">
              <div style="display:flex; justify-content:space-between; gap:10px;">
                <div><strong>{{ $c['candidate_name'] }}</strong> <span style="font-size:0.82rem; color:var(--cpsc-muted);">· {{ $c['party_name'] ?? 'Independent' }}</span></div>
                <div class="tabular"><strong>{{ $c['vote_count'] }}</strong> ({{ $c['percentage'] }}%)</div>
              </div>
              <div class="tally-bar"><span style="width: {{ $c['percentage'] }}%;"></span></div>
            </div>
          @endforeach
        </div>
      @empty
        <p style="margin:0; color:var(--cpsc-muted);">No tally data available.</p>
      @endforelse
    </section>
  @endif
@endsection
