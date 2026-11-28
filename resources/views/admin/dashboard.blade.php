@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', $user->isAdmin() ? 'Administrator Dashboard' : 'Staff Operations Dashboard')

@section('content')
  <div class="stat-strip">
    <div class="stat-tile"><div class="stat-label">Registered Students</div><div class="stat-value">{{ $stats['students'] }}</div></div>
    <div class="stat-tile"><div class="stat-label">Pending Signups</div><div class="stat-value">{{ $stats['pending_students'] }}</div></div>
    <div class="stat-tile"><div class="stat-label">Active Elections</div><div class="stat-value">{{ $stats['active_elections'] }}</div></div>
    <div class="stat-tile"><div class="stat-label">Ballots Cast</div><div class="stat-value">{{ $stats['ballots'] }}</div></div>
    <div class="stat-tile"><div class="stat-label">Candidates</div><div class="stat-value">{{ $stats['candidates'] }}</div></div>
    @if ($user->isAdmin())
      <div class="stat-tile"><div class="stat-label">Pending Requests</div><div class="stat-value">{{ $stats['pending_requests'] }}</div></div>
    @endif
  </div>

  @if ($user->isAdmin() && ($stats['pending_students'] > 0 || $stats['pending_requests'] > 0))
    <div class="alert alert-warning" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <span>
        Action needed:
        @if ($stats['pending_students'] > 0) <strong>{{ $stats['pending_students'] }} pending student registration(s)</strong> @endif
        @if ($stats['pending_students'] > 0 && $stats['pending_requests'] > 0) and @endif
        @if ($stats['pending_requests'] > 0) <strong>{{ $stats['pending_requests'] }} staff approval request(s)</strong> @endif.
      </span>
      <div style="display:flex; gap:8px;">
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
        <h2>Ongoing Election Summary</h2>
        @if ($activeElection)
          <a href="{{ route('admin.tally.index', ['election_id' => $activeElection->election_id]) }}" class="btn btn-secondary btn-sm">Full Tally</a>
        @endif
      </div>
      @if ($activeElection && $liveTally)
        <p style="margin-top:0;">
          <strong>{{ $activeElection->name }}</strong> — {{ $liveTally['total_votes'] }} of {{ $liveTally['eligible_students'] }} eligible voters ({{ $liveTally['voter_turnout'] }}%)
        </p>
        @forelse ($liveTally['vote_tally'] as $pos)
          @php $leader = $pos['candidates'][0] ?? null; @endphp
          <div style="padding:9px 0; border-top:1px solid #e8efeb; display:flex; justify-content:space-between; gap:10px;">
            <div>
              <strong>{{ $pos['position_name'] }}</strong>
              @if ($pos['is_draw']) <span class="badge badge-warning">Draw</span> @endif
              <div style="font-size:0.84rem; color:var(--cpsc-muted);">{{ $leader ? $leader['candidate_name'] : 'No candidates' }}</div>
            </div>
            <div class="tabular" style="font-weight:700;">{{ $leader ? $leader['vote_count'] . ' votes' : '—' }}</div>
          </div>
        @empty
          <p style="color:var(--cpsc-muted); margin:0;">No approved candidates yet.</p>
        @endforelse
      @else
        <p style="color:var(--cpsc-muted); margin:0;">No election is currently active. <a href="{{ route('admin.elections.index') }}">Schedule an election</a>.</p>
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
          <div style="padding:9px 0; border-top:1px solid #e8efeb; display:flex; justify-content:space-between; align-items:center; gap:10px;">
            <div>
              <strong>{{ ucfirst($req->action_type) }} {{ $req->target_table }}</strong>
              <div style="font-size:0.82rem; color:var(--cpsc-muted);">
                By {{ $req->requester?->username ?? 'Staff #' . $req->requested_by }} · Reviewed by {{ $req->approver?->username ?? 'Admin' }}
              </div>
            </div>
            <span class="badge badge-{{ $req->status === 'approved' ? 'success' : 'danger' }}">{{ ucfirst($req->status) }}</span>
          </div>
        @empty
          <p style="color:var(--cpsc-muted); margin:0;">No processed staff requests yet.</p>
        @endforelse
      @else
        @forelse ($staffNotifications as $note)
          <div style="padding:9px 0; border-top:1px solid #e8efeb;">
            <strong>{{ $note->title }}</strong>
            <div style="font-size:0.84rem; color:var(--cpsc-muted);">{{ $note->message }}</div>
          </div>
        @empty
          <p style="color:var(--cpsc-muted); margin:0;">No notifications yet.</p>
        @endforelse
      @endif
    </section>
  </div>
@endsection
