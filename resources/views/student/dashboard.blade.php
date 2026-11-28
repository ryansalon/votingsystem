@extends('layouts.student')

@section('title', 'Student Dashboard')
@section('page_title', 'Welcome, ' . $student->first_name)

@section('content')
  <section class="panel">
    <div class="panel-header">
      <h2>Your Academic Registration</h2>
      <span class="badge badge-active">Active Voter</span>
    </div>
    <div class="grid-4" style="font-size:0.9rem;">
      <div><span class="stat-label">Student ID</span><div style="font-weight:600;">{{ $student->student_id }}</div></div>
      <div><span class="stat-label">Institute</span><div style="font-weight:600;">{{ $student->institute_name }}</div></div>
      <div><span class="stat-label">Program &amp; Year</span><div style="font-weight:600;">{{ $student->program_name }} (Year {{ $student->year_level }})</div></div>
      <div><span class="stat-label">Registered Term</span><div style="font-weight:600;">{{ $student->school_year }} · {{ $student->semester }} Semester</div></div>
    </div>
    <p class="form-hint" style="margin-top:12px;">Your term and institute determine eligible races and are managed by the CPSC CSG administrator.</p>
  </section>

  <section class="panel">
    <div class="panel-header">
      <h2>Active Elections</h2>
      <a href="{{ route('student.candidates') }}" class="btn btn-secondary btn-sm">Browse Candidates</a>
    </div>

    @if ($activeElections->isEmpty())
      <div class="alert alert-info" style="margin-bottom:0;">
        No elections are currently open for {{ $student->school_year }} ({{ $student->semester }} Semester).
      </div>
    @else
      @foreach ($activeElections as $election)
        @php $voted = in_array($election->election_id, $votedIds, true); @endphp
        <div style="display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; padding:14px 0; border-top:1px solid #e8efeb;">
          <div>
            <div style="display:flex; align-items:center; gap:10px;">
              <strong>{{ $election->name }}</strong>
              <span class="badge badge-active">Open</span>
              @if ($voted)
                <span class="badge badge-completed">Ballot Submitted</span>
              @endif
            </div>
            <div style="font-size:0.85rem; color:var(--cpsc-muted); margin-top:4px;">
              Closes {{ $election->end_at->format('M j, Y g:i A') }}
            </div>
          </div>
          <div style="display:flex; gap:8px;">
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
          <div style="padding:10px 0; border-top:1px solid #e8efeb;">
            <strong>{{ $election->name }}</strong>
            <div style="font-size:0.84rem; color:var(--cpsc-muted);">Opens {{ $election->start_at->format('M j, Y g:i A') }}</div>
          </div>
        @empty
          <p style="margin:0; color:var(--cpsc-muted); font-size:0.9rem;">No upcoming elections scheduled.</p>
        @endforelse
      </section>

      <section class="panel">
        <div class="panel-header">
          <h3>Completed Elections</h3>
          <a href="{{ route('student.results') }}" class="btn btn-secondary btn-sm">Official Results</a>
        </div>
        @forelse ($pastElections as $election)
          <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 0; border-top:1px solid #e8efeb;">
            <div>
              <strong>{{ $election->name }}</strong>
              <div style="font-size:0.84rem; color:var(--cpsc-muted);">Ended {{ $election->end_at->format('M j, Y') }}</div>
            </div>
            <a href="{{ route('student.results', ['election_id' => $election->election_id]) }}" class="btn btn-secondary btn-sm">Results</a>
          </div>
        @empty
          <p style="margin:0; color:var(--cpsc-muted); font-size:0.9rem;">No completed elections yet for this term.</p>
        @endforelse
      </section>
    </div>
  @endif
@endsection
