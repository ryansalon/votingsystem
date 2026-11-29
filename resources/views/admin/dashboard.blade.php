@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', $user->isAdmin() ? 'Administrator Dashboard' : 'Staff Operations Dashboard')

@section('content')
  <div class="dash-header">
    <div>
      <h2>Welcome back, {{ $user->username }}</h2>
      <p class="dash-header-sub tabular">
        {{ now()->format('l, F j, Y · g:i A') }} ·
        @if ($activeElection)
          <span style="color:var(--cpsc-forest); font-weight:600;">Polls Open: {{ $activeElection->name }}</span>
        @else
          <span>No election currently open</span>
        @endif
      </p>
    </div>
    <div class="dash-actions">
      <a href="{{ route('admin.elections.index') }}" class="btn btn-primary btn-sm">Manage Elections</a>
      <a href="{{ route('admin.students.index') }}" class="btn btn-secondary btn-sm">Student Registry</a>
      <a href="{{ route('admin.tally.index') }}" class="btn btn-secondary btn-sm">Live Canvass</a>
    </div>
  </div>

  <div class="stat-strip">
    <a href="{{ route('admin.students.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Registered Students</span>
        <span class="stat-icon" aria-hidden="true">
          <svg class="icon icon-sm" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        </span>
      </div>
      <div class="stat-value">{{ number_format($stats['students']) }}</div>
      <div class="stat-meta">Voter registry total</div>
    </a>

    <a href="{{ route('admin.students.index', ['status' => 'pending']) }}" class="stat-tile {{ $stats['pending_students'] > 0 ? 'stat-tile-attention' : '' }}">
      <div class="stat-tile-head">
        <span class="stat-label">Pending Signups</span>
        <span class="stat-icon {{ $stats['pending_students'] > 0 ? 'stat-icon-gold' : '' }}" aria-hidden="true">
          <svg class="icon icon-sm" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </span>
      </div>
      <div class="stat-value">{{ number_format($stats['pending_students']) }}</div>
      <div class="stat-meta">{{ $stats['pending_students'] > 0 ? 'Needs activation review' : 'All signups reviewed' }}</div>
    </a>

    <a href="{{ route('admin.elections.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Active Elections</span>
        <span class="stat-icon {{ $stats['active_elections'] > 0 ? '' : 'stat-icon-info' }}" aria-hidden="true">
          @if ($stats['active_elections'] > 0)
            <span class="live-dot"></span>
          @else
            <svg class="icon icon-sm" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          @endif
        </span>
      </div>
      <div class="stat-value">{{ number_format($stats['active_elections']) }}</div>
      <div class="stat-meta">Currently open polls</div>
    </a>

    <a href="{{ route('admin.ballots.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Sealed Ballots</span>
        <span class="stat-icon" aria-hidden="true">
          <svg class="icon icon-sm" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </span>
      </div>
      <div class="stat-value">{{ number_format($stats['ballots']) }}</div>
      <div class="stat-meta">Split-ledger anonymous</div>
    </a>

    <a href="{{ route('admin.candidates.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Candidates</span>
        <span class="stat-icon stat-icon-info" aria-hidden="true">
          <svg class="icon icon-sm" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </span>
      </div>
      <div class="stat-value">{{ number_format($stats['candidates']) }}</div>
      <div class="stat-meta">Across all elections</div>
    </a>

    @if ($user->isAdmin())
      <a href="{{ route('admin.requests.index') }}" class="stat-tile {{ $stats['pending_requests'] > 0 ? 'stat-tile-attention' : '' }}">
        <div class="stat-tile-head">
          <span class="stat-label">Staff Queue</span>
          <span class="stat-icon {{ $stats['pending_requests'] > 0 ? 'stat-icon-gold' : '' }}" aria-hidden="true">
            <svg class="icon icon-sm" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15l2 2 4-4"/></svg>
          </span>
        </div>
        <div class="stat-value">{{ number_format($stats['pending_requests']) }}</div>
        <div class="stat-meta">{{ $stats['pending_requests'] > 0 ? 'Pending approval' : 'Queue clear' }}</div>
      </a>
    @endif
  </div>

  @if ($user->isAdmin() && ($stats['pending_students'] > 0 || $stats['pending_requests'] > 0))
    <div class="alert alert-warning" style="align-items:center; justify-content:space-between; flex-wrap:wrap;">
      <div style="display:flex; align-items:center; gap:10px;">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <span>
          Action needed:
          @if ($stats['pending_students'] > 0) <strong>{{ $stats['pending_students'] }} pending student registration(s)</strong> @endif
          @if ($stats['pending_students'] > 0 && $stats['pending_requests'] > 0) and @endif
          @if ($stats['pending_requests'] > 0) <strong>{{ $stats['pending_requests'] }} staff approval request(s)</strong> @endif.
        </span>
      </div>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        @if ($stats['pending_students'] > 0)
          <a href="{{ route('admin.students.index', ['status' => 'pending']) }}" class="btn btn-gold btn-sm">Review Students</a>
        @endif
        @if ($stats['pending_requests'] > 0)
          <a href="{{ route('admin.requests.index') }}" class="btn btn-primary btn-sm">Review Requests</a>
        @endif
      </div>
    </div>
  @endif

  <div class="grid-2">
    <section class="panel">
      <div class="panel-header">
        <div>
          <h2>Ongoing Election Summary</h2>
          @if ($activeElection)
            <p class="panel-sub tabular">{{ $activeElection->name }} · closes {{ $activeElection->end_at->format('M j, g:i A') }}</p>
          @endif
        </div>
        @if ($activeElection)
          <a href="{{ route('admin.tally.index', ['election_id' => $activeElection->election_id]) }}" class="btn btn-secondary btn-sm">Open Full Tally</a>
        @endif
      </div>

      @if ($activeElection && $liveTally)
        <div style="padding:14px 16px; background:var(--cpsc-surface-subtle); border:1px solid var(--cpsc-divider); border-radius:10px; margin-bottom:14px;">
          <div style="display:flex; justify-content:space-between; align-items:baseline; gap:10px; font-size:0.86rem;">
            <span class="text-muted" style="font-weight:600;">Live Campus Voter Turnout</span>
            <strong class="tabular">{{ $liveTally['total_votes'] }} / {{ $liveTally['eligible_students'] }} eligible ({{ $liveTally['voter_turnout'] }}%)</strong>
          </div>
          <div class="tally-bar"><span style="width: {{ min(100, $liveTally['voter_turnout']) }}%;"></span></div>
        </div>

        @forelse ($liveTally['vote_tally'] as $pos)
          @php $leader = $pos['candidates'][0] ?? null; @endphp
          <div class="list-row">
            <div style="display:flex; align-items:center; gap:10px; min-width:0;">
              @if ($leader)
                <img src="{{ $leader['photo_url'] }}" alt="{{ $leader['candidate_name'] }}" class="avatar avatar-sm" width="38" height="38" onerror="this.src='{{ asset('uploads/default.png') }}'">
              @endif
              <div style="min-width:0;">
                <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                  <strong>{{ $pos['position_name'] }}</strong>
                  @if ($pos['is_draw'])
                    <span class="badge badge-warning">Tied</span>
                  @elseif ($leader && $leader['vote_count'] > 0)
                    <span class="badge badge-active">Leading</span>
                  @endif
                </div>
                <div class="text-muted" style="font-size:0.83rem;">{{ $leader ? $leader['candidate_name'] : 'No approved candidates' }}</div>
              </div>
            </div>
            <div class="tabular" style="text-align:right; flex-shrink:0;">
              <strong>{{ $leader ? $leader['vote_count'] . ' votes' : '—' }}</strong>
              @if ($leader && $leader['vote_count'] > 0)
                <div class="text-muted" style="font-size:0.78rem;">{{ $leader['percentage'] }}%</div>
              @endif
            </div>
          </div>
        @empty
          <p class="text-muted" style="margin:0;">No approved candidates yet for this election.</p>
        @endforelse
      @else
        <p class="text-muted" style="margin:0 0 14px;">No election is currently open. Create or start an election when polls are ready.</p>
        <a href="{{ route('admin.elections.index') }}" class="btn btn-primary btn-sm">Schedule an Election</a>
      @endif
    </section>

    <section class="panel">
      <div class="panel-header">
        <div>
          <h2>{{ $user->isAdmin() ? 'Recent Approval Activity' : 'Your Notifications' }}</h2>
          <p class="panel-sub">{{ $user->isAdmin() ? 'Latest staff proposals reviewed by administrators' : 'Updates on your submitted proposals' }}</p>
        </div>
        @if ($user->isAdmin())
          <div style="display:flex; gap:6px;">
            <a href="{{ route('admin.audit.index') }}" class="btn btn-secondary btn-sm">Audit Log</a>
            <a href="{{ route('admin.requests.index', ['status' => 'processed']) }}" class="btn btn-secondary btn-sm">History</a>
          </div>
        @endif
      </div>
      @if ($user->isAdmin())
        @forelse ($approvalHistory as $req)
          <div class="list-row">
            <div>
              <strong>{{ ucfirst($req->action_type) }} {{ $req->target_table }}</strong>
              <div class="text-muted" style="font-size:0.82rem;">
                By {{ $req->requester?->username ?? 'Staff #' . $req->requested_by }} · Reviewed by {{ $req->approver?->username ?? 'Admin' }}
                @if ($req->approved_at) · {{ $req->approved_at->diffForHumans() }} @endif
              </div>
            </div>
            <span class="badge badge-{{ $req->status === 'approved' ? 'success' : 'danger' }}">{{ ucfirst($req->status) }}</span>
          </div>
        @empty
          <p class="text-muted" style="margin:0;">No processed staff requests yet.</p>
        @endforelse
      @else
        @forelse ($staffNotifications as $note)
          <div class="list-row">
            <div>
              <strong>{{ $note->title }}</strong>
              <div class="text-muted" style="font-size:0.84rem;">{{ $note->message }}</div>
            </div>
          </div>
        @empty
          <p class="text-muted" style="margin:0;">No notifications yet.</p>
        @endforelse
      @endif
    </section>
  </div>
@endsection
