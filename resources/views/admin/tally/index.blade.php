@extends('layouts.admin')

@section('title', 'Live Vote Tally')
@section('page_title', 'Live Vote Tally & Canvass')

@section('content')
  <form method="GET" action="{{ route('admin.tally.index') }}" class="panel no-print" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap;">
    <div style="flex:1; min-width:240px;">
      <label for="electionSelect" class="form-label">Select Election</label>
      <select id="electionSelect" name="election_id" class="form-control">
        @foreach ($elections as $e)
          <option value="{{ $e->election_id }}" {{ $electionId === (int)$e->election_id ? 'selected' : '' }}>
            {{ $e->name }} ({{ $e->school_year }} · {{ $e->semester }} Sem) — {{ ucfirst($e->computedStatus()) }}
          </option>
        @endforeach
      </select>
    </div>
    <button type="submit" class="btn btn-secondary">Load</button>
    @if ($election)
      <button type="button" class="btn btn-secondary" id="refreshBtn">Refresh Now</button>
      @if ($electionStatus === 'completed' && !empty($tally['winners']))
        <button type="button" class="btn btn-primary" onclick="window.print()">Print Official Canvass</button>
      @endif
    @endif
  </form>

  @if ($election)
    <div class="stat-strip">
      <div class="stat-tile"><div class="stat-label">Ballots Cast</div><div class="stat-value" id="totalVotes">{{ $tally['total_votes'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Eligible Voters</div><div class="stat-value">{{ $tally['eligible_students'] }}</div></div>
      <div class="stat-tile"><div class="stat-label">Voter Turnout</div><div class="stat-value" id="voterTurnout">{{ $tally['voter_turnout'] }}%</div></div>
      <div class="stat-tile"><div class="stat-label">Election Status</div><div class="stat-value" style="font-size:1.15rem; margin-top:10px;"><span class="badge badge-{{ $electionStatus }}">{{ ucfirst($electionStatus) }}</span></div></div>
    </div>

    <section class="panel">
      <div class="panel-header">
        <div>
          <h2>{{ $election->name }}</h2>
          <div style="font-size:0.84rem; color:var(--cpsc-muted);">
            {{ $election->start_at->format('M j, Y g:i A') }} – {{ $election->end_at->format('M j, Y g:i A') }} · Balbagon, Mambajao, Camiguin
          </div>
        </div>
        <label class="no-print" style="display:flex; align-items:center; gap:8px; font-size:0.86rem; cursor:pointer;">
          <input type="checkbox" id="autoRefresh" {{ $electionStatus === 'active' ? 'checked' : '' }}>
          Auto-refresh (10s)
        </label>
      </div>

      @forelse ($tally['vote_tally'] as $pos)
        <div style="margin-bottom:22px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <h3 style="margin:0; font-size:1.08rem;">{{ $pos['position_name'] }}</h3>
            <div>
              @if ($pos['is_draw']) <span class="badge badge-warning">Tied</span> @endif
              <span class="badge badge-muted tabular">{{ $pos['total_votes'] }} votes</span>
            </div>
          </div>
          @foreach ($pos['candidates'] as $c)
            <div style="padding:10px 0; border-top:1px solid #e8efeb;">
              <div style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
                <div style="display:flex; align-items:center; gap:10px;">
                  <img src="{{ $c['photo_url'] }}" alt="{{ $c['candidate_name'] }}" class="avatar" style="width:40px; height:40px;" onerror="this.src='{{ asset('uploads/default.png') }}'">
                  <div>
                    <strong>{{ $c['candidate_name'] }}</strong>
                    <div style="font-size:0.82rem; color:var(--cpsc-muted);">{{ $c['party_name'] ?? 'Independent' }}</div>
                  </div>
                </div>
                <div class="tabular" style="text-align:right;">
                  <strong id="votes_{{ $c['candidate_id'] }}">{{ $c['vote_count'] }} votes</strong>
                  <div style="font-size:0.82rem; color:var(--cpsc-muted);" id="pct_{{ $c['candidate_id'] }}">{{ $c['percentage'] }}%</div>
                </div>
              </div>
              <div class="tally-bar"><span id="bar_{{ $c['candidate_id'] }}" style="width: {{ $c['percentage'] }}%;"></span></div>
            </div>
          @endforeach
        </div>
      @empty
        <p style="margin:0; color:var(--cpsc-muted);">No approved candidates in this election.</p>
      @endforelse

      @if ($electionStatus === 'completed' && !empty($tally['winners']))
        <div style="margin-top:28px; padding-top:18px; border-top:2px solid var(--cpsc-border);">
          <h3 style="font-size:1.05rem;">Board of Canvassers Certification</h3>
          <p style="font-size:0.88rem; color:var(--cpsc-muted);">
            Certified true and correct canvass of votes cast at Camiguin Polytechnic State College, Balbagon, Mambajao, Camiguin, Philippines on {{ now()->format('F j, Y') }}.
          </p>
          <div class="grid-3" style="margin-top:36px; text-align:center; font-size:0.84rem;">
            <div><div style="border-top:1px solid #10231c; padding-top:6px;">Chairperson, Board of Canvassers</div></div>
            <div><div style="border-top:1px solid #10231c; padding-top:6px;">Member, Board of Canvassers</div></div>
            <div><div style="border-top:1px solid #10231c; padding-top:6px;">Member, Board of Canvassers</div></div>
          </div>
        </div>
      @endif
    </section>

    <script>
      (function () {
        const endpoint = @json(route('admin.tally.live', ['election_id' => $election->election_id]));
        const autoBox = document.getElementById('autoRefresh');
        const refreshBtn = document.getElementById('refreshBtn');
        let timer = null;

        async function refreshTally() {
          try {
            const res = await fetch(endpoint, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;
            document.getElementById('totalVotes').textContent = data.total_votes;
            document.getElementById('voterTurnout').textContent = data.voter_turnout + '%';
            (data.tally || []).forEach(pos => {
              (pos.candidates || []).forEach(c => {
                const v = document.getElementById('votes_' + c.candidate_id);
                const p = document.getElementById('pct_' + c.candidate_id);
                const b = document.getElementById('bar_' + c.candidate_id);
                if (v) v.textContent = c.vote_count + ' votes';
                if (p) p.textContent = c.percentage + '%';
                if (b) b.style.width = c.percentage + '%';
              });
            });
          } catch (e) {}
        }

        function syncTimer() {
          if (timer) clearInterval(timer);
          if (autoBox && autoBox.checked) {
            timer = setInterval(refreshTally, 10000);
          }
        }

        if (refreshBtn) refreshBtn.addEventListener('click', refreshTally);
        if (autoBox) autoBox.addEventListener('change', syncTimer);
        syncTimer();
      })();
    </script>
  @else
    <div class="alert alert-info">No elections found yet.</div>
  @endif
@endsection
