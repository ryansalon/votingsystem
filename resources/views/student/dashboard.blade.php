@extends('layouts.student')

@section('title', 'Student Dashboard')
@section('page_title', 'Welcome, ' . $student->first_name)

@section('content')
  @php
    $unvotedActive = $activeElections->first(fn ($e) => !in_array($e->election_id, $votedIds, true));
  @endphp

  @if ($unvotedActive)
    <section class="action-banner" aria-label="Active Ballot Callout">
      <div>
        <h2>{{ $unvotedActive->name }} is Open</h2>
        <p>Polls close {{ $unvotedActive->end_at->format('M j, Y \a\t g:i A') }}. Review your eligible candidates and submit your secret ballot.</p>
      </div>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <a href="{{ route('student.candidates', ['election_id' => $unvotedActive->election_id]) }}" class="btn btn-ghost-light">Browse Candidates</a>
        <a href="{{ route('student.ballot', ['election_id' => $unvotedActive->election_id]) }}" class="btn btn-light">
          <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
          <span>Cast Your Ballot</span>
        </a>
      </div>
    </section>
  @endif

  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Academic Voter Registration</h2>
        <p class="panel-sub">Your registered term and institute determine eligible races on your ballot.</p>
      </div>
      <span class="badge badge-active">Active Voter</span>
    </div>
    <dl class="meta-grid" style="margin:0;">
      <div class="meta-item">
        <dt>Student ID</dt>
        <dd class="tabular">{{ $student->student_id }}</dd>
      </div>
      <div class="meta-item">
        <dt>Institute</dt>
        <dd>{{ $student->institute_name }}</dd>
      </div>
      <div class="meta-item">
        <dt>Program &amp; Year</dt>
        <dd>{{ $student->program_name }} (Year {{ $student->year_level }})</dd>
      </div>
      <div class="meta-item">
        <dt>Registered Term</dt>
        <dd class="tabular">{{ $student->school_year }} · {{ $student->semester }} Semester</dd>
      </div>
    </dl>
  </section>

  <section class="panel">
    <div class="panel-header">
      <h2>Active Elections</h2>
      <a href="{{ route('student.candidates') }}" class="btn btn-secondary btn-sm">Browse Candidates</a>
    </div>

    @if ($activeElections->isEmpty())
      <div class="alert alert-info" style="margin-bottom:0;">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <div class="alert-body">No elections are currently open for {{ $student->school_year }} ({{ $student->semester }} Semester).</div>
      </div>
    @else
      @foreach ($activeElections as $election)
        @php $voted = in_array($election->election_id, $votedIds, true); @endphp
        <div class="list-row">
          <div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
              <strong>{{ $election->name }}</strong>
              <span class="badge badge-active"><span class="live-dot" aria-hidden="true"></span>Open</span>
              @if ($voted)
                <span class="badge badge-completed">Ballot Submitted</span>
              @endif
            </div>
            <div class="text-muted tabular" style="font-size:0.84rem; margin-top:4px;">
              Closes {{ $election->end_at->format('M j, Y g:i A') }}
            </div>
          </div>
          <div style="display:flex; gap:8px; flex-wrap:wrap;">
            @if ($voted)
              <a href="{{ route('student.tally', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">View Live Tally</a>
            @else
              <a href="{{ route('student.ballot', ['election_id' => $election->election_id]) }}" class="btn btn-primary btn-sm">Cast Your Ballot</a>
            @endif
          </div>
        </div>
      @endforeach
    @endif
  </section>

  @if ($upcomingElections->isNotEmpty() || $pastElections->isNotEmpty())
    <div class="grid-2">
      <section class="panel">
        <div class="panel-header"><h3>Upcoming Elections</h3></div>
        @forelse ($upcomingElections as $election)
          <div class="list-row">
            <div>
              <strong>{{ $election->name }}</strong>
              <div class="text-muted tabular" style="font-size:0.83rem;">Opens {{ $election->start_at->format('M j, Y g:i A') }}</div>
            </div>
            <span class="badge badge-upcoming">Scheduled</span>
          </div>
        @empty
          <p class="text-muted" style="margin:0; font-size:0.9rem;">No upcoming elections scheduled for this term.</p>
        @endforelse
      </section>

      <section class="panel">
        <div class="panel-header">
          <h3>Completed Elections</h3>
          <a href="{{ route('student.results') }}" class="btn btn-secondary btn-sm">All Results</a>
        </div>
        @forelse ($pastElections as $election)
          <div class="list-row">
            <div>
              <strong>{{ $election->name }}</strong>
              <div class="text-muted tabular" style="font-size:0.83rem;">Ended {{ $election->end_at->format('M j, Y') }}</div>
            </div>
            <a href="{{ route('student.results', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">Official Results</a>
          </div>
        @empty
          <p class="text-muted" style="margin:0; font-size:0.9rem;">No completed elections yet for this term.</p>
        @endforelse
      </section>
    </div>
  @endif
@endsection
