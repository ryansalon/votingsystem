@extends('layouts.student')

@section('title', 'Student Dashboard')
@section('page_title', 'Welcome, ' . $student->first_name)

@section('content')
  @php
    $unvotedActive = $activeElections->first(fn ($e) => !in_array($e->election_id, $votedIds, true));
    $allActiveVoted = $activeElections->isNotEmpty() && !$unvotedActive;
    $nextUpcoming = $upcomingElections->first();
    $latestPast = $pastElections->first();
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
  @else
    <section class="standby-banner" aria-label="Voter Polling Status">
      <div class="standby-banner-main">
        <img src="{{ asset('images/seal-csg.png') }}" alt="CPSC CSG Crest" class="confirmed-seal" width="48" height="48">
        <div>
          @if ($nextUpcoming)
            <h2>Upcoming: {{ $nextUpcoming->name }}</h2>
            <p class="standby-banner-sub tabular">
              Your voter registration is verified. Polls open <strong>{{ $nextUpcoming->start_at->format('M j, Y · g:i A') }}</strong> — you can preview eligible candidates ahead of time.
            </p>
          @else
            <h2>Verified &amp; Ready to Vote</h2>
            <p class="standby-banner-sub">
              No campus polls are currently open for <strong class="tabular">{{ $student->school_year }} ({{ $student->semester }} Semester)</strong>. Your ballot will unlock automatically as soon as an election starts.
            </p>
          @endif
        </div>
      </div>
      <div class="banner-actions">
        @if ($nextUpcoming)
          <a href="{{ route('student.ballot', ['election_id' => $nextUpcoming->election_id]) }}" class="btn btn-primary btn-sm">Preview Ballot</a>
        @elseif ($latestPast)
          <a href="{{ route('student.results', ['election_id' => $latestPast->election_id]) }}" class="btn btn-primary btn-sm">Official Results</a>
        @endif
        <a href="{{ route('student.candidates') }}" class="btn btn-secondary btn-sm">Browse Candidates</a>
        <a href="{{ route('receipt.verify') }}" class="btn btn-secondary btn-sm">Verify Receipt</a>
      </div>
    </section>
  @endif

  <div class="dash-grid">
    <div class="dash-col-main">
      <section class="panel">
        <div class="panel-header">
          <div>
            <h2>Voter Eligibility Profile</h2>
            <p class="panel-sub">Your campus term and institute determine which races appear on your official ballot.</p>
          </div>
          <span class="badge badge-active">Active Voter</span>
        </div>
        <dl class="profile-kv-grid">
          <div class="profile-kv-item">
            <dt>Student ID</dt>
            <dd class="tabular">{{ $student->student_id }}</dd>
          </div>
          <div class="profile-kv-item">
            <dt>Registered Term</dt>
            <dd class="tabular">{{ $student->school_year }} · {{ $student->semester }} Semester</dd>
          </div>
          <div class="profile-kv-item">
            <dt>Institute</dt>
            <dd>{{ $student->institute_name }}</dd>
          </div>
          <div class="profile-kv-item">
            <dt>Program &amp; Year</dt>
            <dd>{{ $student->program_name }} · Year {{ $student->year_level }}</dd>
          </div>
        </dl>
      </section>

      @if ($activeElections->count() > 1)
        <section class="panel">
          <div class="panel-header">
            <h2>Open Elections</h2>
            <span class="badge badge-active tabular">{{ $activeElections->count() }} active</span>
          </div>
          @foreach ($activeElections as $election)
            @php $voted = in_array($election->election_id, $votedIds, true); @endphp
            <div class="list-row">
              <div>
                <div class="row-title-group">
                  <strong>{{ $election->name }}</strong>
                  @if ($voted)
                    <span class="badge badge-completed">Ballot Submitted</span>
                  @endif
                </div>
                <div class="row-sub tabular">Closes {{ $election->end_at->format('M j, Y · g:i A') }}</div>
              </div>
              <div class="row-actions">
                @if ($voted)
                  <a href="{{ route('student.tally', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">Live Turnout</a>
                @else
                  <a href="{{ route('student.ballot', ['election_id' => $election->election_id]) }}" class="btn btn-primary btn-sm">Cast Ballot</a>
                @endif
              </div>
            </div>
          @endforeach
        </section>
      @endif

      <section class="panel">
        <div class="panel-header">
          <div>
            <h2>Term Election Schedule</h2>
            <p class="panel-sub tabular">{{ $student->school_year }} · {{ $student->semester }} Semester</p>
          </div>
          @if ($pastElections->isNotEmpty())
            <a href="{{ route('student.results') }}" class="btn btn-secondary btn-sm">All Results</a>
          @endif
        </div>

        @if ($upcomingElections->isEmpty() && $pastElections->isEmpty() && $activeElections->isEmpty())
          <div class="schedule-empty">
            <p class="schedule-empty-title">No elections scheduled for this term yet.</p>
            <p class="panel-empty">When the CPSC CSG Commission on Elections publishes a schedule, opening dates and candidate previews will appear here automatically.</p>
          </div>
        @else
          @foreach ($upcomingElections as $election)
            <div class="list-row">
              <div>
                <div class="row-title-group">
                  <strong>{{ $election->name }}</strong>
                  <span class="badge badge-upcoming">Scheduled</span>
                </div>
                <div class="row-sub tabular">Opens {{ $election->start_at->format('M j, Y · g:i A') }}</div>
              </div>
              <a href="{{ route('student.ballot', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">Preview</a>
            </div>
          @endforeach

          @foreach ($pastElections as $election)
            <div class="list-row">
              <div>
                <div class="row-title-group">
                  <strong>{{ $election->name }}</strong>
                  <span class="badge badge-completed">Completed</span>
                </div>
                <div class="row-sub tabular">Ended {{ $election->end_at->format('M j, Y · g:i A') }}</div>
              </div>
              <a href="{{ route('student.results', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">Official Results</a>
            </div>
          @endforeach

          @if ($upcomingElections->isEmpty() && $pastElections->isEmpty() && $activeElections->isNotEmpty())
            <p class="panel-empty">All term elections are currently open above. Official results will unlock here once polls close.</p>
          @endif
        @endif
      </section>
    </div>

    <aside class="dash-col-rail" aria-label="Quick Actions and Ballot Privacy">
      <section class="panel">
        <div class="panel-header">
          <h2>Quick Actions</h2>
        </div>
        <nav class="rail-action-list" aria-label="Student Quick Actions">
          <a href="{{ route('student.ballot') }}" class="rail-action-item">
            <span class="rail-action-icon" aria-hidden="true">
              <svg class="icon icon-sm" viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            </span>
            <span class="rail-action-text">
              <strong>Official Ballot</strong>
              <span>{{ $unvotedActive ? 'Polls open — cast your secret vote' : 'Check ballot status or preview races' }}</span>
            </span>
            <svg class="icon icon-sm rail-chevron" viewBox="0 0 24 24" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
          </a>
          <a href="{{ route('student.candidates') }}" class="rail-action-item">
            <span class="rail-action-icon" aria-hidden="true">
              <svg class="icon icon-sm" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
            </span>
            <span class="rail-action-text">
              <strong>Eligible Candidates</strong>
              <span>Study platforms for your ballot</span>
            </span>
            <svg class="icon icon-sm rail-chevron" viewBox="0 0 24 24" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
          </a>
          <a href="{{ route('receipt.verify') }}" class="rail-action-item">
            <span class="rail-action-icon" aria-hidden="true">
              <svg class="icon icon-sm" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </span>
            <span class="rail-action-text">
              <strong>Verify Receipt Code</strong>
              <span>Confirm a 12-character ballot code</span>
            </span>
            <svg class="icon icon-sm rail-chevron" viewBox="0 0 24 24" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
          </a>
          <a href="{{ route('student.password.edit') }}" class="rail-action-item">
            <span class="rail-action-icon" aria-hidden="true">
              <svg class="icon icon-sm" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <span class="rail-action-text">
              <strong>Account Password</strong>
              <span>Rotate your login credentials</span>
            </span>
            <svg class="icon icon-sm rail-chevron" viewBox="0 0 24 24" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
          </a>
        </nav>

        <div class="rail-privacy-note">
          <div class="rail-privacy-title">Secret Ballot Guarantee</div>
          <p>Your Student ID records only whether you participated — never which candidates you chose. Always sign out when voting on a shared campus PC.</p>
        </div>
      </section>
    </aside>
  </div>
@endsection
