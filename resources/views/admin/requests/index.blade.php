@extends('layouts.admin')

@section('title', 'Pending Requests')
@section('page_title', 'Staff Approval Queue')

@section('content')
  <section class="panel">
    <form method="GET" action="{{ route('admin.requests.index') }}" style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:16px;">
      <select name="status" class="form-control" style="width:auto;" aria-label="Filter by status">
        <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Pending ({{ $pendingCount }})</option>
        <option value="processed" {{ $status === 'processed' ? 'selected' : '' }}>Processed ({{ $processedCount }})</option>
      </select>
      <select name="type" class="form-control" style="width:auto;" aria-label="Filter by action type">
        <option value="">All Actions</option>
        <option value="create" {{ $type === 'create' ? 'selected' : '' }}>Create</option>
        <option value="update" {{ $type === 'update' ? 'selected' : '' }}>Update</option>
        <option value="delete" {{ $type === 'delete' ? 'selected' : '' }}>Delete</option>
      </select>
      <input name="search" type="text" class="form-control" style="flex:1; min-width:200px;" placeholder="Search resource or details..." value="{{ $search }}" aria-label="Search requests">
      <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>

    @if ($status === 'pending' && $requests->isNotEmpty())
      <form method="POST" action="{{ route('admin.requests.bulk') }}" id="bulkForm" style="display:flex; gap:10px; align-items:center; margin-bottom:14px;">
        @csrf
        <select name="action" class="form-control" style="width:auto;" required aria-label="Bulk action">
          <option value="">Bulk action...</option>
          <option value="approve">Approve Selected</option>
          <option value="reject">Reject Selected</option>
        </select>
        <button type="submit" class="btn btn-secondary btn-sm">Apply to Selected</button>
      </form>
    @endif

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            @if ($status === 'pending')
              <th style="width:32px;"><input type="checkbox" aria-label="Select all requests" onclick="document.querySelectorAll('.req-cb').forEach(cb => cb.checked = this.checked)"></th>
            @endif
            <th>ID</th>
            <th>Staff Member</th>
            <th>Change</th>
            <th>Summary</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($requests as $req)
            @php
              $payload = collect($req->decodedData())->except(['password_hash']);
            @endphp
            <tr>
              @if ($status === 'pending')
                <td><input type="checkbox" name="ids[]" value="{{ $req->id }}" form="bulkForm" class="req-cb" aria-label="Select request #{{ $req->id }}"></td>
              @endif
              <td class="tabular">#{{ $req->id }}</td>
              <td>
                <strong>{{ $req->requester?->username ?? 'Staff #' . $req->requested_by }}</strong>
                <div style="font-size:0.78rem; color:var(--cpsc-muted);">{{ $req->created_at?->format('M j, g:i A') }}</div>
              </td>
              <td>
                <span class="badge badge-{{ $req->action_type === 'delete' ? 'danger' : ($req->action_type === 'create' ? 'active' : 'info') }}">
                  {{ ucfirst($req->action_type) }}
                </span>
                <div style="font-size:0.82rem; margin-top:4px;">{{ ucfirst($req->target_table) }} @if($req->target_id) #{{ $req->target_id }} @endif</div>
              </td>
              <td style="font-size:0.82rem; max-width:340px;">
                @foreach ($payload->take(4) as $k => $v)
                  <div><strong>{{ ucfirst(str_replace('_', ' ', (string)$k)) }}:</strong> {{ is_scalar($v) ? (string)$v : json_encode($v) }}</div>
                @endforeach
              </td>
              <td>
                <span class="badge badge-{{ $req->status === 'approved' ? 'active' : ($req->status === 'rejected' ? 'danger' : 'pending') }}">
                  {{ ucfirst($req->status) }}
                </span>
                @if ($req->status !== 'pending')
                  <div style="font-size:0.78rem; color:var(--cpsc-muted);">By {{ $req->approver?->username ?? 'Admin' }}</div>
                @endif
              </td>
              <td>
                @if ($req->status === 'pending')
                  <div style="display:flex; gap:6px;">
                    <form method="POST" action="{{ route('admin.requests.approve', $req) }}">
                      @csrf
                      <button type="submit" class="btn btn-primary btn-sm" aria-label="Approve request #{{ $req->id }}">Approve</button>
                    </form>
                    <form method="POST" action="{{ route('admin.requests.reject', $req) }}">
                      @csrf
                      <button type="submit" class="btn btn-danger btn-sm" aria-label="Reject request #{{ $req->id }}">Reject</button>
                    </form>
                  </div>
                @else
                  <span style="font-size:0.82rem; color:var(--cpsc-muted);">Processed</span>
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="7" style="color:var(--cpsc-muted);">No requests found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
