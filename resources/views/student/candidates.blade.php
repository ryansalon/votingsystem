@extends('layouts.student')

@section('title', 'Candidates')
@section('page_title', 'Approved Candidates')

@section('content')
  @if ($elections->isNotEmpty())
    <form method="GET" action="{{ route('student.candidates') }}" class="panel" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap;">
      <div style="flex:1; min-width:240px;">
        <label for="electionFilter" class="form-label">Filter by Election ({{ $student->school_year }} · {{ $student->semester }} Sem)</label>
        <select id="electionFilter" name="election_id" class="form-control">
          @foreach ($elections as $e)
            <option value="{{ $e->election_id }}" {{ $selectedElectionId === (int)$e->election_id ? 'selected' : '' }}>
              {{ $e->name }} — {{ ucfirst($e->computedStatus()) }}
            </option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="btn btn-secondary">Apply</button>
      <a href="{{ route('student.ballot', ['election_id' => $selectedElectionId]) }}" class="btn btn-primary">Go to Ballot</a>
    </form>
  @endif

  @forelse ($candidates as $positionName => $group)
    <section class="panel">
      <div class="panel-header">
        <h2>{{ $positionName }}</h2>
        <span class="badge badge-muted">{{ $group->count() }} candidate(s)</span>
      </div>
      <div class="grid-2">
        @foreach ($group as $cand)
          <article style="display:flex; gap:14px; padding:14px; border:1px solid var(--cpsc-border); border-radius:10px;">
            <img src="{{ $cand->resolvedPhotoUrl() }}" alt="{{ $cand->student?->full_name }}" class="avatar" onerror="this.src='{{ asset('uploads/default.png') }}'">
            <div>
              <h3 style="font-size:1.05rem; margin-bottom:2px;">{{ $cand->student?->full_name }}</h3>
              <div style="font-size:0.82rem; color:var(--cpsc-forest); font-weight:600;">
                {{ $cand->party?->party_name ?? 'Independent' }}
                @if ($cand->party?->acronym) ({{ $cand->party->acronym }}) @endif
              </div>
              <div style="font-size:0.82rem; color:var(--cpsc-muted); margin-top:2px;">
                {{ $cand->student?->institute_name }} · Year {{ $cand->student?->year_level }}
              </div>
              @if ($cand->platform_text)
                <p style="margin:8px 0 0; font-size:0.86rem; color:var(--cpsc-ink);">{{ $cand->platform_text }}</p>
              @endif
            </div>
          </article>
        @endforeach
      </div>
    </section>
  @empty
    <div class="alert alert-info">No approved candidates found for the selected election.</div>
  @endforelse
@endsection
