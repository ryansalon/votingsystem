@extends('layouts.guest')

@section('title', 'CPSC Central Student Government Voting System')

@section('content')
  <section class="civic-hero">
    <div>
      <div class="auth-seal-row" style="margin-bottom:16px;">
        <img src="{{ asset('cpsc logo2.png') }}" alt="Camiguin Polytechnic State College Logo" width="54" height="54" style="width:54px; height:54px;">
        <img src="{{ asset('cpsc-csg.png') }}" alt="CPSC Central Student Government Logo" width="54" height="54" style="width:54px; height:54px;">
      </div>
      <h1>Camiguin Polytechnic State College Student Elections</h1>
      <p class="civic-hero-lead">
        Cast your official Central Student Government ballot securely online. Every verified student receives one secret, server-validated ballot per active election term.
      </p>
      <div class="civic-hero-actions">
        <a href="{{ route('student.login') }}" class="btn btn-light btn-lg">
          <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
          <span>Sign In to Vote</span>
        </a>
        <a href="{{ route('student.signup') }}" class="btn btn-gold btn-lg">Register Student Account</a>
        <a href="{{ route('staff.login') }}" class="btn btn-ghost-light btn-lg">Election Officials</a>
      </div>
    </div>

    <aside class="hero-status-box" aria-label="Election Schedule Status">
      <div class="hero-status-head">
        <h2 class="hero-status-title">Polling Status</h2>
        @if ($activeElections->isNotEmpty())
          <span class="badge badge-active"><span class="live-dot" aria-hidden="true"></span>Polls Open</span>
        @elseif ($upcomingElection)
          <span class="badge badge-upcoming">Scheduled</span>
        @else
          <span class="badge badge-muted">Standby</span>
        @endif
      </div>

      @if ($activeElections->isNotEmpty())
        @foreach ($activeElections as $el)
          <div class="hero-election-item">
            <div style="font-weight:700; font-size:0.98rem;">{{ $el->name }}</div>
            <div class="text-muted" style="font-size:0.84rem; margin-top:2px;">
              {{ $el->school_year }} · {{ $el->semester }} Semester
            </div>
            <div class="tabular" style="font-size:0.83rem; color:var(--cpsc-forest); font-weight:600; margin-top:6px;">
              Closes {{ $el->end_at->format('M j, Y · g:i A') }}
            </div>
          </div>
        @endforeach
      @elseif ($upcomingElection)
        <div class="hero-election-item">
          <div style="font-weight:700; font-size:0.98rem;">{{ $upcomingElection->name }}</div>
          <div class="text-muted" style="font-size:0.84rem; margin-top:2px;">
            {{ $upcomingElection->school_year }} · {{ $upcomingElection->semester }} Semester
          </div>
          <div class="tabular" style="font-size:0.83rem; color:var(--cpsc-info); font-weight:600; margin-top:6px;">
            Opens {{ $upcomingElection->start_at->format('M j, Y · g:i A') }}
          </div>
        </div>
      @else
        <p style="margin:0; font-size:0.89rem; color:var(--cpsc-muted);">
          No campus elections are currently open. Students can still register ahead of the next term or sign in to review past official results.
        </p>
      @endif
    </aside>
  </section>

  <section class="civic-section">
    <div class="civic-section-head">
      <h2>How Campus Voting Works</h2>
      <span class="text-muted" style="font-size:0.86rem;">Three steps from registration to verified receipt</span>
    </div>
    <div class="process-grid">
      <div class="process-step">
        <span class="process-step-num" aria-hidden="true">1</span>
        <h3>Verify Registration</h3>
        <p>Register with your CPSC Student ID, institute, and active term. An election administrator verifies and activates your voter record before polls open.</p>
      </div>
      <div class="process-step">
        <span class="process-step-num" aria-hidden="true">2</span>
        <h3>Review &amp; Cast Ballot</h3>
        <p>Your ballot displays campus-wide executive races alongside your own institute races. Review every pick in the confirmation summary before final submission.</p>
      </div>
      <div class="process-step">
        <span class="process-step-num" aria-hidden="true">3</span>
        <h3>Secret &amp; Auditable</h3>
        <p>Each ballot receives an anonymous confirmation code. Administrative ballot ledgers and CSV exports never link your Student ID to candidate choices.</p>
      </div>
    </div>
  </section>

  <section class="integrity-band" aria-label="Election Integrity Guarantees">
    <div class="integrity-items">
      <span class="integrity-item">
        <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        One secret ballot per active student
      </span>
      <span class="integrity-item">
        <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        Server-enforced institute eligibility
      </span>
      <span class="integrity-item">
        <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
        HMAC-SHA256 participation receipts
      </span>
    </div>
    <a href="{{ route('password.help') }}" style="font-size:0.86rem; font-weight:600;">Need account assistance?</a>
  </section>
@endsection
