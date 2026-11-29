@extends('layouts.admin')

@section('title', 'Edit Election')
@section('page_title', 'Edit Election')

@section('content')
  <section class="panel" style="max-width:720px;">
    <form method="POST" action="{{ route('admin.elections.update', $election) }}">
      @csrf
      @method('PUT')
      <div class="grid-2">
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="name" class="form-label">Election Name</label>
          <input id="name" name="name" type="text" class="form-control" value="{{ old('name', $election->name) }}" required>
        </div>
        <div class="form-group">
          <label for="start_at" class="form-label">Start Date &amp; Time</label>
          <input id="start_at" name="start_at" type="datetime-local" class="form-control" value="{{ old('start_at', $election->start_at->format('Y-m-d\TH:i')) }}" required>
        </div>
        <div class="form-group">
          <label for="end_at" class="form-label">End Date &amp; Time</label>
          <input id="end_at" name="end_at" type="datetime-local" class="form-control" value="{{ old('end_at', $election->end_at->format('Y-m-d\TH:i')) }}" required>
        </div>
        <div class="form-group">
          <label for="school_year" class="form-label">School Year</label>
          <select id="school_year" name="school_year" class="form-control" required>
            @foreach ($schoolYears as $sy)
              <option value="{{ $sy }}" {{ old('school_year', $election->school_year) === $sy ? 'selected' : '' }}>{{ $sy }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label for="semester" class="form-label">Semester</label>
          <select id="semester" name="semester" class="form-control" required>
            <option value="1st" {{ old('semester', $election->semester) === '1st' ? 'selected' : '' }}>1st Semester</option>
            <option value="2nd" {{ old('semester', $election->semester) === '2nd' ? 'selected' : '' }}>2nd Semester</option>
          </select>
        </div>
        <div class="form-group" style="grid-column:1 / -1;">
          <label for="description" class="form-label">Description</label>
          <textarea id="description" name="description" class="form-control">{{ old('description', $election->description) }}</textarea>
        </div>
        <div class="form-group" style="grid-column:1 / -1; display:flex; align-items:center; gap:8px;">
          <input id="show_live_tally" name="show_live_tally" type="checkbox" value="1" {{ old('show_live_tally', $election->show_live_tally) ? 'checked' : '' }}>
          <label for="show_live_tally" style="margin:0; font-weight:600; font-size:0.88rem;">Show live candidate vote counts to students while polls are open</label>
        </div>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="{{ route('admin.elections.index') }}" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </section>
@endsection
