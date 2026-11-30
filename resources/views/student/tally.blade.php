@extends('layouts.student')

@section('title', 'Live Turnout')
@section('page_title', 'Live Election Turnout')

@section('content')
  @if ($activeElections->count() > 1)
    <form method="GET" action="{{ route('student.tally') }}" class="panel filter-panel">
      <div class="filter-panel-field">
        <label for="tallyElection" class="form-label">Active Election</label>
        <select id="tallyElection" name="election_id" class="form-control">
          @foreach ($activeElections as $e)
            <option value="{{ $e->election_id }}" {{ $electionId === (int)$e->election_id ? 'selected' : '' }}>
              {{ $e->name }} (Ends {{ $e->end_at->format('M j, g:i A') }})
            </option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="btn btn-secondary">Refresh Tally</button>
    </form>
  @elseif ($activeElections->isEmpty())
    <div class="alert alert-info">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">No active elections are currently running for {{ $student->school_year }} ({{ $student->semester }} Semester).</div>
    </div>
  @endif

  @if ($tally['election'])
    <div class="stat-strip">
      <div class="stat-tile"><div class="stat-label">Ballots Processed</div><div class="stat-value">{{ $tally['total_votes'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Eligible Voters</div><div class="stat-value">{{ $tally['eligible_students'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Voter Turnout</div><div class="stat-value">{{ $tally['voter_turnout'] }}%</div></div>
    </div>

    <section class="panel">
      <div class="panel-header">
        <div>
          <h2>{{ $tally['election']->name }}</h2>
          <p class="panel-sub tabular">Closes {{ $tally['election']->end_at->format('M j, Y · g:i A') }}</p>
        </div>
        <span class="badge badge-active"><span class="status-dot status-dot-open" aria-hidden="true"></span>Active</span>
      </div>
      @if (!empty($tally['tallies_sealed']))
        <div class="alert alert-info alert-flush">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          <div class="alert-body">
            <strong>Candidate vote counts are sealed while polls are open</strong> to ensure a fair, independent vote without bandwagon influence. Live campus voter turnout is shown above, and official candidate results unlock automatically when polls close on <strong>{{ $tally['election']->end_at->format('M j, Y \a\t g:i A') }}</strong>.
          </div>
        </div>
      @else
        @forelse ($tally['vote_tally'] as $pos)
          <div class="tally-race">
            <div class="tally-race-head">
              <h3>{{ $pos['position_name'] }}</h3>
              @if ($pos['is_draw']) <span class="badge badge-warning">Tied</span> @endif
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
          <p class="panel-empty">No votes recorded yet.</p>
        @endforelse
      @endif
    </section>
  @endif
@endsection
