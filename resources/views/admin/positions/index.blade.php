@extends('layouts.admin')

@section('title', 'Positions')
@section('page_title', 'Elective Positions')

@section('content')
  @php $authUser = auth('web')->user(); @endphp

  <details class="panel" {{ $errors->any() ? 'open' : '' }}>
    <summary>Add New Position <span class="btn btn-primary btn-sm">+ Add Position</span></summary>
    <form method="POST" action="{{ route('admin.positions.store') }}" style="margin-top:18px;">
      @csrf
      <div class="grid-3">
        <div class="form-group">
          <label for="position_name" class="form-label">Position Name</label>
          <input id="position_name" name="position_name" type="text" class="form-control" value="{{ old('position_name') }}" placeholder="e.g., Secretary, Treasurer, Auditor" required>
          <span class="form-hint">Governor, Vice Governor, and Senator auto-scope per institute; all other positions are campus-wide.</span>
        </div>
        <div class="form-group">
          <label for="seats" class="form-label">Seats</label>
          <input id="seats" name="seats" type="number" min="1" max="20" class="form-control tabular" value="{{ old('seats', 1) }}" required>
        </div>
        <div class="form-group">
          <label for="sort_order" class="form-label">Ballot Order</label>
          <input id="sort_order" name="sort_order" type="number" min="0" max="999" class="form-control tabular" value="{{ old('sort_order', $nextSortOrder) }}" required>
        </div>
        <div class="form-group grid-span-full">
          <label for="description" class="form-label">Description <span class="form-label-optional">(Optional)</span></label>
          <input id="description" name="description" type="text" class="form-control" value="{{ old('description') }}" placeholder="Short role summary shown to voters on the ballot">
        </div>
      </div>
      <button type="submit" class="btn btn-primary">{{ $authUser->isAdmin() ? 'Add Position' : 'Submit for Approval' }}</button>
    </form>
  </details>

  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Configured Elective Positions</h2>
        <p class="panel-sub">Manage campus-wide and institute-scoped races appearing on student ballots.</p>
      </div>
      <span class="badge badge-muted tabular">{{ $positions->count() }} total</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Order</th>
            <th>Position</th>
            <th>Scope</th>
            <th>Seats</th>
            <th>Candidates</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($positions as $pos)
            @php $isInst = \App\Services\BallotService::isInstitutePosition($pos->position_name); @endphp
            <tr>
              <td class="tabular text-muted">{{ $pos->sort_order }}</td>
              <td>
                <strong>{{ $pos->position_name }}</strong>
                @if (!empty($pos->description))
                  <div class="text-muted" style="font-size:0.8rem;">{{ $pos->description }}</div>
                @endif
              </td>
              <td>
                <span class="badge {{ $isInst ? 'badge-upcoming' : 'badge-completed' }}">
                  {{ $isInst ? 'Institute-Scoped' : 'Campus-Wide' }}
                </span>
              </td>
              <td class="tabular">{{ $pos->seats }}</td>
              <td class="tabular">{{ $pos->candidates->count() }}</td>
              <td>
                <div class="row-actions">
                  <a href="{{ route('admin.positions.edit', $pos) }}" class="btn btn-secondary btn-sm">Edit</a>
                  @if ($pos->candidates->isEmpty())
                    <form method="POST" action="{{ route('admin.positions.destroy', $pos) }}" data-confirm="Delete position {{ $pos->position_name }}?">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                  @else
                    <button type="button" class="btn btn-secondary btn-sm" disabled title="Remove linked candidates first">In Use</button>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="text-muted">No elective positions configured yet. Add one above to get started.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  @foreach ($positions as $pos)
    @if ($pos->candidates->isNotEmpty())
      <section class="panel">
        <div class="panel-header">
          <h2>{{ $pos->position_name }} — Filed Candidates</h2>
          <span class="badge badge-muted tabular">{{ $pos->candidates->count() }} candidate(s) · {{ $pos->seats }} seat(s)</span>
        </div>
        <div class="grid-3">
          @foreach ($pos->candidates as $c)
            <div class="cand-card">
              <img src="{{ $c->resolvedPhotoUrl() }}" alt="{{ $c->student?->full_name }}" class="avatar" data-fallback-src="{{ asset('uploads/default.png') }}">
              <div class="cand-card-body">
                <div class="cand-card-name">{{ $c->student?->full_name }}</div>
                <div class="cand-card-party">{{ $c->party?->party_name ?? 'Independent' }}</div>
                <div class="cand-card-meta">{{ $c->election?->name }}</div>
              </div>
            </div>
          @endforeach
        </div>
      </section>
    @endif
  @endforeach
@endsection
