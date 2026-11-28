@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', $user->isAdmin() ? 'Administrator Dashboard' : 'Staff Operations Dashboard')

@section('content')
  <div class="stat-strip">
    <a href="{{ route('admin.students.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Registered Students</span>
        <svg class="icon icon-sm text-muted" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
      </div>
      <div class="stat-value">{{ $stats['students'] }}</div>
      <div class="stat-meta">Voter registry total</div>
    </a>

    <a href="{{ route('admin.students.index', ['status' => 'pending']) }}" class="stat-tile {{ $stats['pending_students'] > 0 ? 'stat-tile-attention' : '' }}">
      <div class="stat-tile-head">
        <span class="stat-label">Pending Signups</span>
        @if ($stats['pending_students'] > 0)
          <span class="badge badge-pending">Review</span>
        @endif
      </div>
      <div class="stat-value">{{ $stats['pending_students'] }}</div>
      <div class="stat-meta">Awaiting activation</div>
    </a>

    <a href="{{ route('admin.elections.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Active Elections</span>
        @if ($stats['active_elections'] > 0)
          <span class="live-dot" aria-hidden="true"></span>
        @endif
      </div>
      <div class="stat-value">{{ $stats['active_elections'] }}</div>
      <div class="stat-meta">Currently open polls</div>
    </a>

    <a href="{{ route('admin.ballots.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Ballots Cast</span>
        <svg class="icon icon-sm text-muted" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
      </div>
      <div class="stat-value">{{ $stats['ballots'] }}</div>
      <div class="stat-meta">Anonymized records</div>
    </a>

    <a href="{{ route('admin.candidates.index') }}" class="stat-tile">
      <div class="stat-tile-head">
        <span class="stat-label">Candidates</span>
        <svg class="icon icon-sm text-muted" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      </div>
      <div class="stat-value">{{ $stats['candidates'] }}</div>
      <div class="stat-meta">Across all elections</div>
    </a>

    @if ($user->isAdmin())
      <a href="{{ route('admin.requests.index') }}" class="stat-tile {{ $stats['pending_requests'] > 0 ? 'stat-tile-attention' : '' }}">
        <div class="stat-tile-head">
          <span class="stat-label">Pending Requests</span>
          @if ($stats['pending_requests'] > 0)
            <span class="badge badge-pending">Action</span>
          @endif
        </div>
        <div class="stat-value">{{ $stats['pending_requests'] }}</div>
        <div class="stat-meta">Staff change queue</div>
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
            <p class="panel-sub">{{ $activeElection->name }} · closes {{ $activeElection->end_at->format('M j, g:i A') }}</p>
          @endif
        </div>
        @if ($activeElection)
          <a href="{{ route('admin.tally.index', ['election_id' => $activeElection->election_id]) }}" class="btn btn-secondary btn-sm">Full Tally</a>
        @endif
      </div>

      @if ($activeElection && $liveTally)
        <div style="padding:12px 14px; background:var(--cpsc-surface-subtle); border:1px solid var(--cpsc-divider); border-radius:10px; margin-bottom:14px;">
          <div style="display:flex; justify-content:space-between; align-items:baseline; gap:10px; font-size:0.86rem;">
            <span class="text-muted">Voter Turnout</span>
            <strong class="tabular">{{ $liveTally['total_votes'] }} / {{ $liveTally['eligible_students'] }} eligible ({{ $liveTally['voter_turnout'] }}%)</strong>
          </div>
          <div class="tally-bar"><span style="width: {{ min(100, $liveTally['voter_turnout']) }}%;"></span></div>
        </div>

        @forelse ($liveTally['vote_tally'] as $pos)
          @php $leader = $pos['candidates'][0] ?? null; @endphp
          <div class="list-row">
            <div>
              <div style="display:flex; align-items:center; gap:8px;">
                <strong>{{ $pos['position_name'] }}</strong>
                @if ($pos['is_draw']) <span class="badge badge-warning">Tied</span> @endif
              </div>
              <div class="text-muted" style="font-size:0.84rem;">{{ $leader ? $leader['candidate_name'] : 'No candidates' }}</div>
            </div>
            <div class="tabular" style="font-weight:700;">{{ $leader ? $leader['vote_count'] . ' votes' : '—' }}</div>
          </div>
        @empty
          <p class="text-muted" style="margin:0;">No approved candidates yet.</p>
        @endforelse
      @else
        <p class="text-muted" style="margin:0 0 14px;">No election is currently active.</p>
        <a href="{{ route('admin.elections.index') }}" class="btn btn-primary btn-sm">Schedule an Election</a>
      @endif
    </section>

    <section class="panel">
      <div class="panel-header">
        <h2>{{ $user->isAdmin() ? 'Recent Approval Activity' : 'Your Notifications' }}</h2>
        @if ($user->isAdmin())
          <a href="{{ route('admin.requests.index', ['status' => 'processed']) }}" class="btn btn-secondary btn-sm">All History</a>
        @endif
      </div>
      @if ($user->isAdmin())
        @forelse ($approvalHistory as $req)
          <div class="list-row">
            <div>
              <strong>{{ ucfirst($req->action_type) }} {{ $req->target_table }}</strong>
              <div class="text-muted" style="font-size:0.82rem;">
                By {{ $req->requester?->username ?? 'Staff #' . $req->requested_by }} · Reviewed by {{ $req->approver?->username ?? 'Admin' }}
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
