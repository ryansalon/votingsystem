@extends('layouts.admin')

@section('title', 'Parties')
@section('page_title', 'Political Parties')

@section('content')
  @php $authUser = auth('web')->user(); @endphp

  <details class="panel" {{ $errors->any() ? 'open' : '' }}>
    <summary>Add New Party <span class="btn btn-primary btn-sm">+ Add Party</span></summary>
    <form method="POST" action="{{ route('admin.parties.store') }}" style="margin-top:18px;">
      @csrf
      <div class="grid-2">
        <div class="form-group">
          <label for="party_name" class="form-label">Party Name</label>
          <input id="party_name" name="party_name" type="text" class="form-control" value="{{ old('party_name') }}" required>
        </div>
        <div class="form-group">
          <label for="acronym" class="form-label">Acronym</label>
          <input id="acronym" name="acronym" type="text" class="form-control" value="{{ old('acronym') }}" style="text-transform:uppercase;" required>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="platform_text" class="form-label">Platform</label>
          <textarea id="platform_text" name="platform_text" class="form-control" required>{{ old('platform_text') }}</textarea>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">{{ $authUser->isAdmin() ? 'Add Party' : 'Submit for Approval' }}</button>
    </form>
  </details>

  <section class="panel">
    <div class="panel-header">
      <h2>Registered Parties</h2>
      <span class="badge badge-muted">{{ $parties->count() }} total</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Party</th><th>Acronym</th><th>Platform</th><th>Candidates</th><th>Actions</th></tr>
        </thead>
        <tbody>
          @forelse ($parties as $party)
            <tr>
              <td><strong>{{ $party->party_name }}</strong></td>
              <td><span class="badge badge-info">{{ $party->acronym }}</span></td>
              <td style="font-size:0.86rem; max-width:420px;">{{ \Illuminate\Support\Str::limit($party->platform_text, 140) }}</td>
              <td class="tabular">{{ $party->candidates_count }}</td>
              <td>
                <div style="display:flex; gap:6px;">
                  <a href="{{ route('admin.parties.edit', $party) }}" class="btn btn-secondary btn-sm">Edit</a>
                  <form method="POST" action="{{ route('admin.parties.destroy', $party) }}" onsubmit="return confirm('Delete this party?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="5" style="color:var(--cpsc-muted);">No parties registered yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
