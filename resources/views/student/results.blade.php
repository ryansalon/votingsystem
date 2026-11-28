@extends('layouts.student')

@section('title', 'Official Election Results')
@section('page_title', 'Official Election Results')

@section('content')
  @if ($notice)
    <div class="alert alert-warning" role="alert">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      <div class="alert-body">{{ $notice }}</div>
    </div>
  @endif

  @if ($completedElections->isNotEmpty())
    <form method="GET" action="{{ route('student.results') }}" class="panel" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap; padding:16px 20px;">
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
    <div class="alert alert-info">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">No completed elections yet for {{ $student->school_year }} ({{ $student->semester }} Semester).</div>
    </div>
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
              <div class="winner-card">
                <div>
                  <div style="font-size:0.75rem; font-weight:700; color:#92400e; text-transform:uppercase; letter-spacing:0.04em;">{{ $pos['position_name'] }}</div>
                  <div style="font-weight:700; margin-top:2px;">{{ $w['candidate_name'] }}</div>
                  <div class="text-muted" style="font-size:0.82rem;">{{ $w['party_name'] ?? 'Independent' }}</div>
                </div>
                <div class="tabular" style="text-align:right;">
                  <div style="font-weight:700;">{{ $w['vote_count'] }} votes</div>
                  <div class="text-muted" style="font-size:0.82rem;">{{ $w['percentage'] }}%</div>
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
        <div style="margin-bottom:22px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <h3 style="margin:0; font-size:1.06rem;">{{ $pos['position_name'] }}</h3>
            <span class="badge badge-muted tabular">{{ $pos['total_votes'] }} total votes</span>
          </div>
          @foreach ($pos['candidates'] as $idx => $c)
            <div style="padding:10px 0; border-top:1px solid var(--cpsc-divider);">
              <div style="display:flex; justify-content:space-between; gap:10px;">
                <div><strong>{{ $c['candidate_name'] }}</strong> <span class="text-muted" style="font-size:0.82rem;">· {{ $c['party_name'] ?? 'Independent' }}</span></div>
                <div class="tabular"><strong>{{ $c['vote_count'] }}</strong> ({{ $c['percentage'] }}%)</div>
              </div>
              <div class="tally-bar {{ $idx === 0 && $c['vote_count'] > 0 ? 'tally-bar-leader' : 'tally-bar-runner' }}"><span style="width: {{ $c['percentage'] }}%;"></span></div>
            </div>
          @endforeach
        </div>
      @empty
        <p class="text-muted" style="margin:0;">No tally data available.</p>
      @endforelse
    </section>
  @endif
@endsection
