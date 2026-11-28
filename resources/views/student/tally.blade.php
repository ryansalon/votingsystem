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
        <span class="badge badge-active">Active</span>
      </div>
      @forelse ($tally['vote_tally'] as $pos)
        <div style="margin-bottom:20px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <h3 style="margin:0; font-size:1.05rem;">{{ $pos['position_name'] }}</h3>
            @if ($pos['is_draw']) <span class="badge badge-warning">Tied</span> @endif
          </div>
          @foreach ($pos['candidates'] as $c)
            <div style="padding:10px 0; border-top:1px solid #e8efeb;">
              <div style="display:flex; justify-content:space-between;">
                <div><strong>{{ $c['candidate_name'] }}</strong> <span style="font-size:0.82rem; color:var(--cpsc-muted);">· {{ $c['party_name'] ?? 'Independent' }}</span></div>
                <div class="tabular"><strong>{{ $c['vote_count'] }}</strong> ({{ $c['percentage'] }}%)</div>
              </div>
              <div class="tally-bar"><span style="width: {{ $c['percentage'] }}%;"></span></div>
            </div>
          @endforeach
        </div>
      @empty
        <p style="margin:0; color:var(--cpsc-muted);">No votes recorded yet.</p>
      @endforelse
    </section>
  @endif
@endsection
