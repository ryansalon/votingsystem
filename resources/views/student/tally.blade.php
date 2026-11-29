@extends('layouts.student')

@section('title', 'Live Tally')
@section('page_title', 'Live Election Tally')

@section('content')
  @if ($activeElections->isNotEmpty())
    <form method="GET" action="{{ route('student.tally') }}" class="panel" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap;">
      <div style="flex:1; min-width:240px;">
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
  @else
    <div class="alert alert-info">No active elections are currently running for {{ $student->school_year }} ({{ $student->semester }} Semester).</div>
  @endif

  @if ($tally['election'])
    <div class="stat-strip">
      <div class="stat-tile"><div class="stat-label">Ballots Processed</div><div class="stat-value">{{ $tally['total_votes'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Eligible Voters</div><div class="stat-value">{{ $tally['eligible_students'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Voter Turnout</div><div class="stat-value">{{ $tally['voter_turnout'] }}%</div></div>
    </div>

    <section class="panel">
      <div class="panel-header">
        <h2>{{ $tally['election']->name }}</h2>
        <span class="badge badge-active"><span class="live-dot" aria-hidden="true"></span>Active</span>
      </div>
      @if (!empty($tally['tallies_sealed']))
        <div class="alert alert-info" style="margin-bottom:0;">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          <div class="alert-body">
            <strong>Candidate vote counts are sealed while polls are open</strong> to ensure a fair, independent vote without bandwagon influence. Live campus voter turnout is shown above, and official candidate results will unlock automatically when polls close on <strong>{{ $tally['election']->end_at->format('M j, Y \a\t g:i A') }}</strong>.
          </div>
        </div>
      @else
        @forelse ($tally['vote_tally'] as $pos)
          <div style="margin-bottom:22px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
              <h3 style="margin:0; font-size:1.06rem;">{{ $pos['position_name'] }}</h3>
              @if ($pos['is_draw']) <span class="badge badge-warning">Tied</span> @endif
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
          <p style="margin:0; color:var(--cpsc-muted);">No votes recorded yet.</p>
        @endforelse
      @endif
    </section>
  @endif
@endsection
