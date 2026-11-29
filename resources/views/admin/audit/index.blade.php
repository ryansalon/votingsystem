@extends('layouts.admin')

@section('title', 'Security Audit Log')
@section('page_title', 'Security & Operations Audit Log')

@section('content')
  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Administrative &amp; Security Events</h2>
        <p class="panel-sub">Immutable ledger of account, election, and export actions. Ballot selections and raw IP addresses are never recorded.</p>
      </div>
      <a href="{{ route('admin.audit.export') }}" class="btn btn-primary btn-sm">Export Audit CSV</a>
    </div>

    <form method="GET" action="{{ route('admin.audit.index') }}" class="filter-bar">
      <input name="search" type="text" class="form-control" style="flex:1; min-width:200px;" placeholder="Search actor, action, or target ID..." value="{{ $search }}" aria-label="Search audit log">
      <select name="role" class="form-control" style="width:auto;" aria-label="Filter by actor role">
        <option value="">All Roles</option>
        <option value="admin" {{ $roleFilter === 'admin' ? 'selected' : '' }}>Admin</option>
        <option value="staff" {{ $roleFilter === 'staff' ? 'selected' : '' }}>Staff</option>
        <option value="student" {{ $roleFilter === 'student' ? 'selected' : '' }}>Student</option>
      </select>
      <select name="action" class="form-control" style="width:auto;" aria-label="Filter by action">
        <option value="">All Actions</option>
        @foreach ($actions as $act)
          <option value="{{ $act }}" {{ $actionFilter === $act ? 'selected' : '' }}>{{ $act }}</option>
        @endforeach
      </select>
      <button type="submit" class="btn btn-primary btn-sm">Filter</button>
      <a href="{{ route('admin.audit.index') }}" class="btn btn-secondary btn-sm">Reset</a>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Timestamp</th>
            <th>Actor</th>
            <th>Action</th>
            <th>Target</th>
            <th>Details</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($logs as $log)
            <tr>
              <td class="tabular" style="white-space:nowrap; font-size:0.84rem;">{{ $log->created_at?->format('M j, Y g:i:s A') }}</td>
              <td>
                <strong>{{ $log->actor_label ?? 'System' }}</strong>
                <span class="badge badge-muted">{{ ucfirst($log->actor_role) }}</span>
              </td>
              <td><code style="font-size:0.82rem;">{{ $log->action }}</code></td>
              <td class="tabular" style="font-size:0.85rem;">
                {{ $log->target_type ? $log->target_type . ($log->target_id ? ' #' . $log->target_id : '') : '—' }}
              </td>
              <td style="font-size:0.82rem; color:var(--cpsc-muted); max-width:300px; word-break:break-word;">
                {{ $log->meta_json ?: '—' }}
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="text-muted">No audit events recorded yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($logs->hasPages())
      <div class="pagination-bar">
        <span class="text-muted" style="font-size:0.85rem;">Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ $logs->total() }}</span>
        <nav>
          @if ($logs->previousPageUrl()) <a href="{{ $logs->previousPageUrl() }}" class="btn btn-secondary btn-sm">Previous</a> @endif
          @if ($logs->nextPageUrl()) <a href="{{ $logs->nextPageUrl() }}" class="btn btn-secondary btn-sm">Next</a> @endif
        </nav>
      </div>
    @endif
  </section>
@endsection
