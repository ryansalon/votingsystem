@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', $user->isAdmin() ? 'Administrator Dashboard' : 'Staff Operations Dashboard')

@section('content')
  @php
    $attentionTotal = $user->isAdmin()
      ? ($stats['pending_students'] + $stats['pending_requests'])
      : $stats['pending_students'];
  @endphp

  <div class="dash-header">
    <div>
      <h2>Welcome back, {{ $user->username }}</h2>
      <p class="dash-header-sub tabular">
        {{ now()->format('l, F j, Y · g:i A') }} ·
        @if ($activeElection)
          <span class="dash-live-text">Polls Open: {{ $activeElection->name }}</span>
        @else
          <span>Standby — no polls currently open</span>
        @endif
      </p>
    </div>
    <div class="dash-actions">
      <a href="{{ route('admin.elections.index') }}" class="btn btn-primary btn-sm">
        {{ $activeElection ? 'Manage Election' : ($user->isAdmin() ? 'Schedule Election' : 'Propose Election') }}
      </a>
      <a href="{{ route('admin.tally.index') }}" class="btn btn-secondary btn-sm">Live Canvass</a>
    </div>
  </div>

  <section class="metric-bar" aria-label="Election System Metrics">
    <a href="{{ route('admin.students.index') }}" class="metric-cell">
      <span class="metric-label">Voter Registry</span>
      <span class="metric-value tabular">{{ number_format($stats['students']) }}</span>
      <span class="metric-sub {{ $stats['pending_students'] > 0 ? 'metric-sub-warn' : '' }}">
        {{ $stats['pending_students'] > 0 ? number_format($stats['pending_students']) . ' pending approval' : 'All signups reviewed' }}
      </span>
    </a>

    <a href="{{ route('admin.candidates.index') }}" class="metric-cell">
      <span class="metric-label">Candidates</span>
      <span class="metric-value tabular">{{ number_format($stats['candidates']) }}</span>
      <span class="metric-sub tabular">{{ number_format($stats['parties']) }} parties · {{ number_format($stats['positions']) }} positions</span>
    </a>

    <a href="{{ route('admin.ballots.index') }}" class="metric-cell">
      <span class="metric-label">Sealed Ballots</span>
      <span class="metric-value tabular">{{ number_format($stats['ballots']) }}</span>
      <span class="metric-sub">{{ $stats['active_elections'] > 0 ? $stats['active_elections'] . ' active poll(s)' : 'Split-ledger anonymous' }}</span>
    </a>

    @if ($user->isAdmin())
      <a href="{{ $stats['pending_requests'] > 0 ? route('admin.requests.index') : route('admin.students.index', ['status' => 'pending']) }}" class="metric-cell {{ $attentionTotal > 0 ? 'metric-cell-attention' : '' }}">
        <span class="metric-label">Approval Queue</span>
        <span class="metric-value tabular">{{ number_format($stats['pending_requests']) }}</span>
        <span class="metric-sub {{ $stats['pending_requests'] > 0 ? 'metric-sub-warn' : '' }}">
          {{ $stats['pending_requests'] > 0 ? 'Staff proposal(s) awaiting review' : 'Queue clear' }}
        </span>
      </a>
    @else
      <a href="{{ route('admin.elections.index') }}" class="metric-cell">
        <span class="metric-label">Active Polls</span>
        <span class="metric-value tabular">{{ number_format($stats['active_elections']) }}</span>
        <span class="metric-sub">{{ $stats['active_elections'] > 0 ? 'Voting in progress' : 'Ready to propose schedule' }}</span>
      </a>
    @endif
  </section>

  @if ($user->isAdmin() && $attentionTotal > 0)
    <div class="action-strip" role="status">
      <div class="action-strip-lead">
        <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <span>
          Action required:
          @if ($stats['pending_students'] > 0) <strong>{{ $stats['pending_students'] }} pending student registration(s)</strong> @endif
          @if ($stats['pending_students'] > 0 && $stats['pending_requests'] > 0) and @endif
          @if ($stats['pending_requests'] > 0) <strong>{{ $stats['pending_requests'] }} staff approval request(s)</strong> @endif.
        </span>
      </div>
      <div class="row-actions">
        @if ($stats['pending_students'] > 0)
          <a href="{{ route('admin.students.index', ['status' => 'pending']) }}" class="btn btn-secondary btn-sm">Review Students</a>
        @endif
        @if ($stats['pending_requests'] > 0)
          <a href="{{ route('admin.requests.index') }}" class="btn btn-primary btn-sm">Review Requests</a>
        @endif
      </div>
    </div>
  @endif

  <div class="dash-grid">
    <div class="dash-col-main">
      @if ($activeElection && $liveTally)
        <section class="panel">
          <div class="panel-header">
            <div>
              <h2>Live Election Monitor</h2>
              <p class="panel-sub tabular">{{ $activeElection->name }} · closes {{ $activeElection->end_at->format('M j, g:i A') }}</p>
            </div>
            <div class="row-actions">
              <span class="badge badge-active"><span class="status-dot status-dot-open" aria-hidden="true"></span>Polls Open</span>
              <a href="{{ route('admin.tally.index', ['election_id' => $activeElection->election_id]) }}" class="btn btn-secondary btn-sm">Open Full Tally</a>
            </div>
          </div>

          <div class="turnout-summary">
            <div class="turnout-summary-top">
              <span class="turnout-summary-label">Campus Voter Turnout</span>
              <strong class="tabular">{{ number_format($liveTally['total_votes']) }} / {{ number_format($liveTally['eligible_students']) }} eligible ({{ $liveTally['voter_turnout'] }}%)</strong>
            </div>
            <div class="tally-bar"><span style="width: {{ min(100, $liveTally['voter_turnout']) }}%;"></span></div>
          </div>

          @if (!empty($liveTally['tallies_sealed']))
            <div class="alert alert-info alert-flush" role="status">
              <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              <div class="alert-body">Live candidate rankings are sealed for staff while polls are open. Turnout updates in real time.</div>
            </div>
          @else
          @forelse ($liveTally['vote_tally'] as $pos)
            @php $leader = $pos['candidates'][0] ?? null; @endphp
            <div class="list-row">
              <div class="monitor-leader">
                @if ($leader)
                  <img src="{{ $leader['photo_url'] }}" alt="{{ $leader['candidate_name'] }}" class="avatar avatar-sm" width="38" height="38" data-fallback-src="{{ asset('uploads/default.png') }}">
                @endif
                <div class="monitor-leader-info">
                  <div class="row-title-group">
                    <strong>{{ $pos['position_name'] }}</strong>
                    @if ($pos['is_draw'])
                      <span class="badge badge-warning">Tied</span>
                    @elseif ($leader && $leader['vote_count'] > 0)
                      <span class="badge badge-active">Leading</span>
                    @endif
                  </div>
                  <div class="row-sub">{{ $leader ? $leader['candidate_name'] : 'No approved candidates' }}</div>
                </div>
              </div>
              <div class="winner-stats tabular">
                <div class="winner-votes">{{ $leader ? number_format($leader['vote_count']) . ' votes' : '—' }}</div>
                @if ($leader && $leader['vote_count'] > 0)
                  <div class="winner-pct">{{ $leader['percentage'] }}%</div>
                @endif
              </div>
            </div>
          @empty
            <p class="panel-empty">No approved candidates yet for this election.</p>
          @endforelse
          @endif
        </section>
      @else
        <section class="panel">
          <div class="panel-header">
            <div>
              <h2>Election Launch Readiness</h2>
              <p class="panel-sub">Verify registry, candidates, and schedule before opening polls to students.</p>
            </div>
            <span class="badge badge-muted">Standby</span>
          </div>

          <div class="readiness-list">
            <div class="readiness-row">
              <span class="readiness-status {{ $stats['students'] > 0 ? 'is-ready' : 'is-todo' }}" aria-hidden="true">
                @if ($stats['students'] > 0)
                  <svg class="icon icon-sm" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                @else
                  <svg class="icon icon-sm" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/></svg>
                @endif
              </span>
              <div class="readiness-body">
                <strong>Voter Registry</strong>
                <span>{{ number_format($stats['students']) }} registered student(s) across {{ number_format($stats['institutes']) }} institute(s){{ $stats['pending_students'] > 0 ? ' · ' . $stats['pending_students'] . ' pending approval' : '' }}</span>
              </div>
              <a href="{{ route('admin.students.index') }}" class="btn btn-secondary btn-sm">Manage</a>
            </div>

            <div class="readiness-row">
              <span class="readiness-status {{ ($stats['positions'] > 0 && $stats['parties'] > 0) ? 'is-ready' : 'is-todo' }}" aria-hidden="true">
                @if ($stats['positions'] > 0 && $stats['parties'] > 0)
                  <svg class="icon icon-sm" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                @else
                  <svg class="icon icon-sm" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/></svg>
                @endif
              </span>
              <div class="readiness-body">
                <strong>Positions &amp; Political Parties</strong>
                <span>{{ number_format($stats['positions']) }} position(s) · {{ number_format($stats['parties']) }} registered party slate(s)</span>
              </div>
              <a href="{{ route('admin.parties.index') }}" class="btn btn-secondary btn-sm">Configure</a>
            </div>

            <div class="readiness-row">
              <span class="readiness-status {{ $stats['candidates'] > 0 ? 'is-ready' : 'is-todo' }}" aria-hidden="true">
                @if ($stats['candidates'] > 0)
                  <svg class="icon icon-sm" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                @else
                  <svg class="icon icon-sm" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/></svg>
                @endif
              </span>
              <div class="readiness-body">
                <strong>Candidate Slates</strong>
                <span>{{ $stats['candidates'] > 0 ? number_format($stats['candidates']) . ' candidate(s) registered' : 'No candidates registered yet' }}</span>
              </div>
              <a href="{{ route('admin.candidates.index') }}" class="btn btn-secondary btn-sm">{{ $stats['candidates'] > 0 ? 'Review' : 'Add Candidates' }}</a>
            </div>

            <div class="readiness-row">
              <span class="readiness-status is-todo" aria-hidden="true">
                <svg class="icon icon-sm" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              </span>
              <div class="readiness-body">
                <strong>Election Schedule</strong>
                <span>No polling window is currently open. Schedule dates and open polls when ready.</span>
              </div>
              <a href="{{ route('admin.elections.index') }}" class="btn btn-primary btn-sm">{{ $user->isAdmin() ? 'Schedule Election' : 'Propose Election' }}</a>
            </div>
          </div>
        </section>
      @endif

      <section class="panel">
        <div class="panel-header">
          <div>
            <h2>Voter Distribution by Institute</h2>
            <p class="panel-sub">Registered voter breakdown across campus institutes</p>
          </div>
          <a href="{{ route('admin.students.index') }}" class="btn btn-secondary btn-sm">Open Registry</a>
        </div>

        @if ($instituteBreakdown->isNotEmpty())
          @php $totalReg = max(1, (int)$stats['students']); @endphp
          <div class="inst-dist-list">
            @foreach ($instituteBreakdown as $row)
              @php
                $rowTotal = (int)$row->total;
                $rowActive = (int)$row->active_count;
                $rowPending = (int)$row->pending_count;
                $pct = round(($rowTotal / $totalReg) * 100, 1);
              @endphp
              <div class="inst-dist-row">
                <div class="inst-dist-top">
                  <strong class="inst-dist-name">{{ $row->institute_name }}</strong>
                  <div class="inst-dist-meta tabular">
                    <strong>{{ number_format($rowTotal) }}</strong>
                    <span class="text-muted">({{ $pct }}% · {{ number_format($rowActive) }} active{{ $rowPending > 0 ? ', ' . $rowPending . ' pending' : '' }})</span>
                  </div>
                </div>
                <div class="tally-bar tally-bar-leader"><span style="width: {{ min(100, $pct) }}%;"></span></div>
              </div>
            @endforeach
          </div>
        @else
          <p class="panel-empty">No students registered yet. Import a Registrar CSV or add students from the Student Registry.</p>
        @endif
      </section>
    </div>

    <aside class="dash-col-rail" aria-label="Governance and Activity">
      <section class="panel">
        <div class="panel-header">
          <div>
            <h2>{{ $user->isAdmin() ? 'Recent Approval Activity' : 'Proposal Updates' }}</h2>
            <p class="panel-sub">{{ $user->isAdmin() ? 'Latest reviewed staff proposals' : 'Status of your submitted changes' }}</p>
          </div>
          @if ($user->isAdmin())
            <div class="row-actions">
              <a href="{{ route('admin.audit.index') }}" class="btn btn-secondary btn-sm">Audit Log</a>
              <a href="{{ route('admin.requests.index', ['status' => 'processed']) }}" class="btn btn-secondary btn-sm">History</a>
            </div>
          @endif
        </div>

        @if ($user->isAdmin())
          @forelse ($approvalHistory as $req)
            <div class="activity-row">
              <div class="activity-body">
                <strong class="activity-title">{{ ucfirst($req->action_type) }} {{ $req->target_table }}</strong>
                <div class="activity-meta">
                  By {{ $req->requester?->username ?? 'Staff #' . $req->requested_by }} · {{ $req->approver?->username ?? 'Admin' }}
                  @if ($req->approved_at) · {{ $req->approved_at->diffForHumans() }} @endif
                </div>
              </div>
              <span class="badge badge-{{ $req->status === 'approved' ? 'success' : 'danger' }}">{{ ucfirst($req->status) }}</span>
            </div>
          @empty
            <p class="panel-empty">No processed staff requests yet.</p>
          @endforelse
        @else
          @forelse ($staffNotifications as $note)
            <div class="activity-row">
              <div class="activity-body">
                <strong class="activity-title">{{ $note->title }}</strong>
                <div class="activity-meta">{{ $note->message }}</div>
              </div>
            </div>
          @empty
            <p class="panel-empty">No proposal updates yet. Changes you submit for students, candidates, parties, or elections appear here once reviewed by an administrator.</p>
          @endforelse

          <div class="rail-privacy-note">
            <div class="rail-privacy-title">Staff Governance Workflow</div>
            <p>All staff create, edit, and delete actions queue automatically for administrator approval and are recorded in the immutable audit log.</p>
          </div>
        @endif
      </section>

      @if ($recentElections->isNotEmpty())
        <section class="panel">
          <div class="panel-header">
            <div>
              <h2>Recent Elections</h2>
              <p class="panel-sub">Latest scheduled and completed terms</p>
            </div>
            <a href="{{ route('admin.elections.index') }}" class="btn btn-secondary btn-sm">All Elections</a>
          </div>
          @foreach ($recentElections as $el)
            @php $elStatus = $el->computedStatus(); @endphp
            <div class="activity-row">
              <div class="activity-body">
                <strong class="activity-title">{{ $el->name }}</strong>
                <div class="activity-meta tabular">{{ $el->school_year }} · {{ $el->semester }} Sem · {{ number_format($el->ballots_count) }} ballot(s)</div>
              </div>
              <span class="badge badge-{{ $elStatus }}">{{ ucfirst($elStatus) }}</span>
            </div>
          @endforeach
        </section>
      @endif
    </aside>
  </div>
@endsection
