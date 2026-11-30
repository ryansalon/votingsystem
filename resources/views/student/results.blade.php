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
    <form method="GET" action="{{ route('student.results') }}" class="panel filter-panel">
      <div class="filter-panel-field">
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
                  <div class="winner-position">{{ $pos['position_name'] }}</div>
                  <div class="winner-name">{{ $w['candidate_name'] }}</div>
                  <div class="winner-party">{{ $w['party_name'] ?? 'Independent' }}</div>
                </div>
                <div class="winner-stats tabular">
                  <div class="winner-votes">{{ $w['vote_count'] }} votes</div>
                  <div class="winner-pct">{{ $w['percentage'] }}%</div>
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
        <div class="tally-race">
          <div class="tally-race-head">
            <h3>{{ $pos['position_name'] }}</h3>
            <span class="badge badge-muted tabular">{{ $pos['total_votes'] }} total votes</span>
          </div>
          @foreach ($pos['candidates'] as $idx => $c)
            <div class="tally-cand-row">
              <div class="tally-cand-top">
                <div><strong>{{ $c['candidate_name'] }}</strong> <span class="tally-cand-party">· {{ $c['party_name'] ?? 'Independent' }}</span></div>
                <div class="tabular"><strong>{{ $c['vote_count'] }}</strong> ({{ $c['percentage'] }}%)</div>
              </div>
              <div class="tally-bar {{ $idx === 0 && $c['vote_count'] > 0 ? 'tally-bar-leader' : 'tally-bar-runner' }}"><span style="width: {{ $c['percentage'] }}%;"></span></div>
            </div>
          @endforeach
        </div>
      @empty
        <p class="panel-empty">No tally data available.</p>
      @endforelse
    </section>
  @endif
@endsection
