@extends('layouts.admin')

@section('title', 'Ballot Records')
@section('page_title', 'Anonymized Ballot Records')

@section('content')
  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Sealed Anonymous Ballots</h2>
        <p class="panel-sub">Split-ledger privacy: the ballot box stores zero Student IDs and rounds submission timestamps to 5-minute batches to defeat timing correlation.</p>
      </div>
      <a href="{{ route('admin.ballots.export', ['search' => $search]) }}" class="btn btn-primary btn-sm">Export CSV</a>
    </div>

    <form method="GET" action="{{ route('admin.ballots.index') }}" class="filter-bar">
      <input name="search" type="text" class="form-control" style="flex:1; min-width:220px;" placeholder="Search by election name or receipt code..." value="{{ $search }}" aria-label="Search ballots by election name or receipt code">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a href="{{ route('admin.ballots.index') }}" class="btn btn-secondary btn-sm">Reset</a>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Ballot ID</th>
            <th>Receipt Code</th>
            <th>Election</th>
            <th>5-Min Batch Window</th>
            <th>Verification Digest</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($ballots as $b)
            <tr>
              <td class="tabular"><strong>#{{ $b->ballot_id }}</strong></td>
              <td class="tabular" style="font-family:ui-monospace, monospace; font-weight:700;">{{ $b->receipt_code ?? '—' }}</td>
              <td>{{ $b->election_name }}</td>
              <td class="tabular">{{ \Illuminate\Support\Carbon::parse($b->submitted_at)->format('M j, Y g:i A') }}</td>
              <td style="font-family:ui-monospace, monospace; font-size:0.78rem; color:var(--cpsc-muted); word-break:break-all; max-width:300px;">{{ $b->signature_hash }}</td>
            </tr>
          @empty
            <tr><td colspan="5" class="text-muted">No ballot records found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($ballots->hasPages())
      <div class="pagination-bar">
        <span class="text-muted" style="font-size:0.85rem;">Showing {{ $ballots->firstItem() }}–{{ $ballots->lastItem() }} of {{ $ballots->total() }}</span>
        <nav>
          @if ($ballots->previousPageUrl()) <a href="{{ $ballots->previousPageUrl() }}" class="btn btn-secondary btn-sm">Previous</a> @endif
          @if ($ballots->nextPageUrl()) <a href="{{ $ballots->nextPageUrl() }}" class="btn btn-secondary btn-sm">Next</a> @endif
        </nav>
      </div>
    @endif
  </section>
@endsection
