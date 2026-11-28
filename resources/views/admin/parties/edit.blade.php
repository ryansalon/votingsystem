@extends('layouts.admin')

@section('title', 'Edit Party')
@section('page_title', 'Edit Party')

@section('content')
  <section class="panel" style="max-width:680px;">
    <form method="POST" action="{{ route('admin.parties.update', $party) }}">
      @csrf
      @method('PUT')
      <div class="grid-2">
        <div class="form-group">
          <label for="party_name" class="form-label">Party Name</label>
          <input id="party_name" name="party_name" type="text" class="form-control" value="{{ old('party_name', $party->party_name) }}" required>
        </div>
        <div class="form-group">
          <label for="acronym" class="form-label">Acronym</label>
          <input id="acronym" name="acronym" type="text" class="form-control" value="{{ old('acronym', $party->acronym) }}" style="text-transform:uppercase;" required>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="platform_text" class="form-label">Platform</label>
          <textarea id="platform_text" name="platform_text" class="form-control" required>{{ old('platform_text', $party->platform_text) }}</textarea>
        </div>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary">{{ auth('web')->user()->isAdmin() ? 'Save Changes' : 'Submit for Approval' }}</button>
        <a href="{{ route('admin.parties.index') }}" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </section>
@endsection
