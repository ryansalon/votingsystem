@extends('layouts.admin')

@section('title', 'Live Vote Tally')
@section('page_title', 'Live Vote Tally & Canvass')

@section('content')
  <form method="GET" action="{{ route('admin.tally.index') }}" class="panel no-print" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap; padding:16px 20px;">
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
      <div class="stat-tile">
        <div class="stat-label">Ballots Cast</div>
        <div class="stat-value" id="totalVotes">{{ $tally['total_votes'] }}</div>
        <div class="stat-meta">Verified secret ballots</div>
      </div>
      <div class="stat-tile">
        <div class="stat-label">Eligible Voters</div>
        <div class="stat-value">{{ $tally['eligible_students'] }}</div>
        <div class="stat-meta">Active in election term</div>
      </div>
      <div class="stat-tile">
        <div class="stat-label">Voter Turnout</div>
        <div class="stat-value" id="voterTurnout">{{ $tally['voter_turnout'] }}%</div>
        <div class="stat-meta" id="lastSynced">Synced {{ now()->format('g:i:s A') }}</div>
      </div>
      <div class="stat-tile">
        <div class="stat-label">Election Status</div>
        <div style="margin-top:8px;">
          <span class="badge badge-{{ $electionStatus }}">
            @if ($electionStatus === 'active') <span class="live-dot" aria-hidden="true"></span> @endif
            {{ ucfirst($electionStatus) }}
          </span>
        </div>
        <div class="stat-meta">{{ $election->school_year }} · {{ $election->semester }} Sem</div>
      </div>
    </div>

    <section class="panel">
      <div class="panel-header">
        <div>
          <h2>{{ $election->name }}</h2>
          <p class="panel-sub tabular">
            {{ $election->start_at->format('M j, Y g:i A') }} – {{ $election->end_at->format('M j, Y g:i A') }} · Balbagon, Mambajao, Camiguin
          </p>
        </div>
        <label class="no-print" style="display:flex; align-items:center; gap:8px; font-size:0.85rem; cursor:pointer;">
          <input type="checkbox" id="autoRefresh" {{ $electionStatus === 'active' ? 'checked' : '' }}>
          Auto-refresh (10s)
        </label>
      </div>

      @if (!empty($tally['tallies_sealed']))
        <div class="alert alert-info" style="margin:0;">
          <strong>Live candidate counts are sealed for staff while polls are open.</strong>
          Turnout statistics update live; full candidate breakdowns will unlock once polls close or an administrator enables live tally visibility.
        </div>
      @else
      @forelse ($tally['vote_tally'] as $pos)
        <div style="margin-bottom:24px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <h3 style="margin:0; font-size:1.08rem;">{{ $pos['position_name'] }}</h3>
            <div style="display:flex; gap:6px; align-items:center;">
              @if ($pos['is_draw']) <span class="badge badge-warning">Tied</span> @endif
              <span class="badge badge-muted tabular">{{ $pos['total_votes'] }} votes</span>
            </div>
          </div>
          @foreach ($pos['candidates'] as $idx => $c)
            <div style="padding:11px 0; border-top:1px solid var(--cpsc-divider);">
              <div style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
                <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                  <img src="{{ $c['photo_url'] }}" alt="{{ $c['candidate_name'] }}" class="avatar avatar-sm" width="40" height="40" onerror="this.src='{{ asset('uploads/default.png') }}'">
                  <div style="min-width:0;">
                    <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                      <strong>{{ $c['candidate_name'] }}</strong>
                      @if ($idx === 0 && $c['vote_count'] > 0 && !$pos['is_draw'])
                        <span class="badge badge-active">Leading</span>
                      @endif
                    </div>
                    <div class="text-muted" style="font-size:0.82rem;">{{ $c['party_name'] ?? 'Independent' }}</div>
                  </div>
                </div>
                <div class="tabular" style="text-align:right; flex-shrink:0;">
                  <strong id="votes_{{ $c['candidate_id'] }}">{{ $c['vote_count'] }} votes</strong>
                  <div class="text-muted" style="font-size:0.82rem;" id="pct_{{ $c['candidate_id'] }}">{{ $c['percentage'] }}%</div>
                </div>
              </div>
              <div class="tally-bar {{ $idx === 0 && $c['vote_count'] > 0 ? 'tally-bar-leader' : 'tally-bar-runner' }}">
                <span id="bar_{{ $c['candidate_id'] }}" style="width: {{ $c['percentage'] }}%;"></span>
              </div>
            </div>
          @endforeach
        </div>
      @empty
        <p class="text-muted" style="margin:0;">No approved candidates in this election.</p>
      @endforelse
      @endif

      @if ($electionStatus === 'completed' && !empty($tally['winners']))
        <div style="margin-top:28px; padding-top:18px; border-top:2px solid var(--cpsc-border);">
          <h3 style="font-size:1.05rem;">Board of Canvassers Certification</h3>
          <p class="text-muted" style="font-size:0.88rem;">
            Certified true and correct canvass of votes cast at Camiguin Polytechnic State College, Balbagon, Mambajao, Camiguin, Philippines on {{ now()->format('F j, Y') }}.
          </p>
          <div class="grid-3" style="margin-top:38px; text-align:center; font-size:0.84rem;">
            <div><div style="border-top:1px solid var(--cpsc-ink); padding-top:6px;">Chairperson, Board of Canvassers</div></div>
            <div><div style="border-top:1px solid var(--cpsc-ink); padding-top:6px;">Member, Board of Canvassers</div></div>
            <div><div style="border-top:1px solid var(--cpsc-ink); padding-top:6px;">Member, Board of Canvassers</div></div>
          </div>
        </div>
      @endif
    </section>

    <script>
      (function () {
        const endpoint = @json(route('admin.tally.live', ['election_id' => $election->election_id]));
        const autoBox = document.getElementById('autoRefresh');
        const refreshBtn = document.getElementById('refreshBtn');
        const lastSynced = document.getElementById('lastSynced');
        let timer = null;

        async function refreshTally() {
          if (refreshBtn) {
            refreshBtn.disabled = true;
            refreshBtn.textContent = 'Refreshing...';
          }
          try {
            const res = await fetch(endpoint, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;
            document.getElementById('totalVotes').textContent = data.total_votes;
            document.getElementById('voterTurnout').textContent = data.voter_turnout + '%';
            if (lastSynced) lastSynced.textContent = 'Synced ' + new Date().toLocaleTimeString();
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
          finally {
            if (refreshBtn) {
              refreshBtn.disabled = false;
              refreshBtn.textContent = 'Refresh Now';
            }
          }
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
    <div class="alert alert-info">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">No elections found yet.</div>
    </div>
  @endif
@endsection
