@extends('layouts.admin')

@section('title', 'Edit Candidate')
@section('page_title', 'Edit Candidate')

@section('content')
  <section class="panel" style="max-width:740px;">
    <form method="POST" action="{{ route('admin.candidates.update', $candidate) }}" enctype="multipart/form-data">
      @csrf
      @method('PUT')
      <div class="grid-2">
        <div class="form-group">
          <label for="student_id" class="form-label">Student</label>
          <select id="student_id" name="student_id" class="form-control" required>
            @foreach ($students as $s)
              <option value="{{ $s->student_id }}" {{ old('student_id', $candidate->student_id) === $s->student_id ? 'selected' : '' }}>
                {{ $s->last_name }}, {{ $s->first_name }} ({{ $s->school_year }})
              </option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="election_id" class="form-label">Election</label>
          <select id="election_id" name="election_id" class="form-control" required>
            @foreach ($elections as $e)
              <option value="{{ $e->election_id }}" {{ (int)old('election_id', $candidate->election_id) === (int)$e->election_id ? 'selected' : '' }}>
                {{ $e->name }} ({{ $e->school_year }})
              </option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="position_id" class="form-label">Position</label>
          <select id="position_id" name="position_id" class="form-control" required>
            @foreach ($positions as $p)
              <option value="{{ $p->position_id }}" {{ (int)old('position_id', $candidate->position_id) === (int)$p->position_id ? 'selected' : '' }}>{{ $p->position_name }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="party_id" class="form-label">Party <span class="text-muted" style="font-weight:400;">(optional for Independent)</span></label>
          <select id="party_id" name="party_id" class="form-control">
            <option value="">Independent (No Party)</option>
            @foreach ($parties as $pr)
              <option value="{{ $pr->party_id }}" {{ (int)old('party_id', $candidate->party_id) === (int)$pr->party_id ? 'selected' : '' }}>{{ $pr->party_name }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="platform_text" class="form-label">Platform</label>
          <textarea id="platform_text" name="platform_text" class="form-control" required>{{ old('platform_text', $candidate->platform_text) }}</textarea>
        </div>
        <div class="form-group">
          <label for="photo" class="form-label">Replace Photo (optional)</label>
          <input id="photo" name="photo" type="file" accept="image/*" class="form-control">
        </div>
        <div class="form-group" style="display:flex; align-items:center; gap:8px; padding-top:26px;">
          <input id="approved" name="approved" type="checkbox" value="1" {{ old('approved', $candidate->approved) ? 'checked' : '' }}>
          <label for="approved" style="margin:0; font-weight:600;">Approved for ballot</label>
        </div>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="{{ route('admin.candidates.index') }}" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </section>
@endsection
