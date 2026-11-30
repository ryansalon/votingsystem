@extends('layouts.student')

@section('title', 'Student Dashboard')
@section('page_title', 'Welcome, ' . $student->first_name)

@section('content')
  @php
    $unvotedActive = $activeElections->first(fn ($e) => !in_array($e->election_id, $votedIds, true));
    $allActiveVoted = $activeElections->isNotEmpty() && !$unvotedActive;
    $showActiveListPanel = $activeElections->count() !== 1;
  @endphp

  @if ($unvotedActive)
    <section class="action-banner" aria-label="Active Ballot Callout">
      <div class="banner-brand">
        <img src="{{ asset('images/seal-csg.png') }}" alt="CPSC CSG Crest" class="banner-seal" width="56" height="56">
        <div>
          <h2>{{ $unvotedActive->name }} is Open</h2>
          <p>Review your eligible campus and institute candidates and submit your secret ballot before polls close.</p>
          <span class="countdown-pill tabular" data-countdown="{{ $unvotedActive->end_at->toIso8601String() }}" data-countdown-prefix="Closes in ">
            <span class="status-dot status-dot-open" aria-hidden="true"></span>
            <span data-countdown-text>Closes {{ $unvotedActive->end_at->format('M j, Y · g:i A') }}</span>
          </span>
        </div>
      </div>
      <div class="banner-actions">
        <a href="{{ route('student.candidates', ['election_id' => $unvotedActive->election_id]) }}" class="btn btn-ghost-light">Browse Candidates</a>
        <a href="{{ route('student.ballot', ['election_id' => $unvotedActive->election_id]) }}" class="btn btn-light">
          <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
          <span>Cast Your Ballot</span>
        </a>
      </div>
    </section>
  @elseif ($allActiveVoted)
    <section class="confirmed-banner" aria-label="Ballot Participation Confirmed">
      <div class="confirmed-banner-lead">
        <img src="{{ asset('images/seal-csg.png') }}" alt="CPSC CSG Crest" class="confirmed-seal" width="46" height="46">
        <div>
          <h2>Your Participation Is Recorded</h2>
          <p>Thank you for voting in <strong>{{ $activeElections->first()->name }}</strong>. Your anonymous ballot is sealed separately from your voter record.</p>
        </div>
      </div>
      <div class="banner-actions">
        <a href="{{ route('student.tally', ['election_id' => $activeElections->first()->election_id]) }}" class="btn btn-primary btn-sm">View Live Turnout</a>
        <a href="{{ route('receipt.verify') }}" class="btn btn-secondary btn-sm">Verify Receipt</a>
        <form method="POST" action="{{ route('student.logout') }}">
          @csrf
          <button type="submit" class="btn btn-danger btn-sm">Sign Out (Shared PC)</button>
        </form>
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
    <dl class="meta-grid meta-grid-flush">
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

  @if ($showActiveListPanel)
    <section class="panel">
      <div class="panel-header">
        <h2>Active Elections</h2>
        <a href="{{ route('student.candidates') }}" class="btn btn-secondary btn-sm">Browse Candidates</a>
      </div>

      @if ($activeElections->isEmpty())
        <div class="alert alert-info alert-flush">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          <div class="alert-body">No elections are currently open for {{ $student->school_year }} ({{ $student->semester }} Semester).</div>
        </div>
      @else
        @foreach ($activeElections as $election)
          @php $voted = in_array($election->election_id, $votedIds, true); @endphp
          <div class="list-row">
            <div>
              <div class="row-title-group">
                <strong>{{ $election->name }}</strong>
                <span class="badge badge-active"><span class="status-dot status-dot-open" aria-hidden="true"></span>Open</span>
                @if ($voted)
                  <span class="badge badge-completed">Ballot Submitted</span>
                @endif
              </div>
              <div class="row-sub tabular">
                Closes {{ $election->end_at->format('M j, Y g:i A') }}
              </div>
            </div>
            <div class="row-actions">
              @if ($voted)
                <a href="{{ route('student.tally', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">View Live Turnout</a>
              @else
                <a href="{{ route('student.ballot', ['election_id' => $election->election_id]) }}" class="btn btn-primary btn-sm">Cast Your Ballot</a>
              @endif
            </div>
          </div>
        @endforeach
      @endif
    </section>
  @endif

  @if ($upcomingElections->isNotEmpty() || $pastElections->isNotEmpty())
    <div class="grid-2">
      <section class="panel">
        <div class="panel-header"><h3>Upcoming Elections</h3></div>
        @forelse ($upcomingElections as $election)
          <div class="list-row">
            <div>
              <strong>{{ $election->name }}</strong>
              <div class="row-sub tabular">Opens {{ $election->start_at->format('M j, Y g:i A') }}</div>
            </div>
            <span class="badge badge-upcoming">Scheduled</span>
          </div>
        @empty
          <p class="panel-empty">No upcoming elections scheduled for this term.</p>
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
              <div class="row-sub tabular">Ended {{ $election->end_at->format('M j, Y') }}</div>
            </div>
            <a href="{{ route('student.results', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">Official Results</a>
          </div>
        @empty
          <p class="panel-empty">No completed elections yet for this term.</p>
        @endforelse
      </section>
    </div>
  @endif
@endsection
