@extends('layouts.guest')

@section('title', 'CPSC Central Student Government Voting System')

@section('content')
  <section class="panel" style="padding: 36px 32px;">
    <div style="max-width: 66ch;">
      <h1 style="font-size: clamp(1.9rem, 3.2vw, 2.5rem); margin-bottom: 12px;">
        CPSC Central Student Government Elections
      </h1>
      <p style="font-size: 1.05rem; color: var(--cpsc-muted); margin-bottom: 24px;">
        Cast your official campus ballot securely. Each eligible CPSC student receives one secret ballot per active election term, validated server-side for campus-wide and institute races.
      </p>

      @if ($activeElections->isNotEmpty())
        <div class="alert alert-success" style="margin-bottom: 24px;">
          <strong>Polls are currently open:</strong>
          @foreach ($activeElections as $el)
            <div style="margin-top: 6px;">
              {{ $el->name }} ({{ $el->school_year }}, {{ $el->semester }} Semester) — closes {{ $el->end_at->format('M j, Y g:i A') }}
            </div>
          @endforeach
        </div>
      @elseif ($upcomingElection)
        <div class="alert alert-info" style="margin-bottom: 24px;">
          <strong>Next scheduled election:</strong> {{ $upcomingElection->name }} opens {{ $upcomingElection->start_at->format('M j, Y g:i A') }}.
        </div>
      @else
        <div class="alert alert-warning" style="margin-bottom: 24px;">
          No elections are currently open. You can still register or sign in to view your academic eligibility and past official results.
        </div>
      @endif

      <div style="display:flex; flex-wrap:wrap; gap:12px;">
        <a href="{{ route('student.login') }}" class="btn btn-primary">Sign In to Vote</a>
        <a href="{{ route('student.signup') }}" class="btn btn-secondary">Register Student Account</a>
      </div>
    </div>
  </section>

  <section class="panel">
    <h2 style="font-size: 1.25rem; margin-bottom: 14px;">How Campus Voting Works</h2>
    <div class="grid-3">
      <div>
        <h3 style="font-size: 1rem; margin-bottom: 6px;">1. Verify Registration</h3>
        <p style="margin:0; font-size:0.9rem; color:var(--cpsc-muted);">New self-registrations are verified and activated by an election administrator before polls open.</p>
      </div>
      <div>
        <h3 style="font-size: 1rem; margin-bottom: 6px;">2. Review &amp; Cast Ballot</h3>
        <p style="margin:0; font-size:0.9rem; color:var(--cpsc-muted);">Select one candidate per eligible race, confirm your choices in the review dialog, and submit once.</p>
      </div>
      <div>
        <h3 style="font-size: 1rem; margin-bottom: 6px;">3. Secret &amp; Auditable</h3>
        <p style="margin:0; font-size:0.9rem; color:var(--cpsc-muted);">Admin ballot records and exports never expose your Student ID or link your identity to candidate choices.</p>
      </div>
    </div>
  </section>
@endsection
