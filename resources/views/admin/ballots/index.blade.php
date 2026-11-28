@extends('layouts.admin')

@section('title', 'Ballot Records')
@section('page_title', 'Anonymized Ballot Records')

@section('content')
  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Submitted Ballots</h2>
        <p class="form-hint" style="margin:4px 0 0;">To protect ballot secrecy, voter identities (Student IDs) and candidate selections are never displayed or exported here.</p>
      </div>
      <a href="{{ route('admin.ballots.export', ['search' => $search]) }}" class="btn btn-primary btn-sm">Export CSV</a>
    </div>

    <form method="GET" action="{{ route('admin.ballots.index') }}" style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:16px;">
      <input name="search" type="text" class="form-control" style="flex:1; min-width:220px;" placeholder="Search by election name..." value="{{ $search }}" aria-label="Search ballots by election name">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a href="{{ route('admin.ballots.index') }}" class="btn btn-secondary btn-sm">Reset</a>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Ballot ID</th>
            <th>Election</th>
            <th>Submitted At</th>
            <th>Verification Digest</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($ballots as $b)
            <tr>
              <td class="tabular"><strong>#{{ $b->ballot_id }}</strong></td>
              <td>{{ $b->election_name }}</td>
              <td>{{ \Illuminate\Support\Carbon::parse($b->submitted_at)->format('M j, Y g:i A') }}</td>
              <td style="font-family:monospace; font-size:0.78rem; color:var(--cpsc-muted); word-break:break-all; max-width:340px;">{{ $b->signature_hash }}</td>
            </tr>
          @empty
            <tr><td colspan="4" style="color:var(--cpsc-muted);">No ballot records found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($ballots->hasPages())
      <div class="pagination-bar">
        <span style="font-size:0.85rem; color:var(--cpsc-muted);">Showing {{ $ballots->firstItem() }}–{{ $ballots->lastItem() }} of {{ $ballots->total() }}</span>
        <nav>
          @if ($ballots->previousPageUrl()) <a href="{{ $ballots->previousPageUrl() }}" class="btn btn-secondary btn-sm">Previous</a> @endif
          @if ($ballots->nextPageUrl()) <a href="{{ $ballots->nextPageUrl() }}" class="btn btn-secondary btn-sm">Next</a> @endif
        </nav>
      </div>
    @endif
  </section>
@endsection
