@extends('layouts.admin')

@section('title', 'Edit Position')
@section('page_title', 'Edit Elective Position')

@section('content')
  @php $authUser = auth('web')->user(); @endphp

  <section class="panel" style="max-width:720px;">
    <div class="panel-header">
      <div>
        <h2>{{ $position->position_name }}</h2>
        <p class="panel-sub">Update position title, ballot sort order, seat count, or voter-facing description.</p>
      </div>
      <a href="{{ route('admin.positions.index') }}" class="btn btn-secondary btn-sm">Back to Positions</a>
    </div>

    <form method="POST" action="{{ route('admin.positions.update', $position) }}">
      @csrf
      @method('PUT')
      <div class="grid-3">
        <div class="form-group">
          <label for="position_name" class="form-label">Position Name</label>
          <input id="position_name" name="position_name" type="text" class="form-control" value="{{ old('position_name', $position->position_name) }}" required>
        </div>
        <div class="form-group">
          <label for="seats" class="form-label">Seats</label>
          <input id="seats" name="seats" type="number" min="1" max="20" class="form-control tabular" value="{{ old('seats', $position->seats) }}" required>
        </div>
        <div class="form-group">
          <label for="sort_order" class="form-label">Ballot Order</label>
          <input id="sort_order" name="sort_order" type="number" min="0" max="999" class="form-control tabular" value="{{ old('sort_order', $position->sort_order) }}" required>
        </div>
        <div class="form-group grid-span-full">
          <label for="description" class="form-label">Description <span class="form-label-optional">(Optional)</span></label>
          <input id="description" name="description" type="text" class="form-control" value="{{ old('description', $position->description) }}">
        </div>
      </div>

      <div class="row-actions" style="margin-top:8px;">
        <button type="submit" class="btn btn-primary">{{ $authUser->isAdmin() ? 'Save Changes' : 'Submit Update for Approval' }}</button>
        <a href="{{ route('admin.positions.index') }}" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </section>
@endsection
