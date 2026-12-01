@extends('layouts.guest')

@section('title', 'CPSC Central Student Government Voting System')
@section('main_class', 'guest-main-landing')

@section('content')
  <div class="landing-hero-band">
    <section class="civic-hero">
      <div>
        <h1>Camiguin Polytechnic State College Student Elections</h1>
        <p class="civic-hero-lead">
          Cast your official Central Student Government ballot securely online. Every Registrar-verified student receives one secret ballot for their eligible campus and institute races.
        </p>
        <div class="civic-hero-actions">
          <a href="{{ route('student.login') }}" class="btn btn-primary btn-lg">
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            <span>Sign In to Vote</span>
          </a>
          @if (config('voting.allow_student_signup', true))
            <a href="{{ route('student.signup') }}" class="btn btn-secondary btn-lg">Register Student Account</a>
          @endif
        </div>
      </div>

      <aside class="hero-status-box" aria-label="Election Schedule Status">
        <div class="hero-status-head">
          <h2 class="hero-status-title">Polling Status</h2>
          @if ($activeElections->isNotEmpty())
            <span class="badge badge-active"><span class="status-dot status-dot-open" aria-hidden="true"></span>Polls Open</span>
          @elseif ($upcomingElection)
            <span class="badge badge-upcoming">Scheduled</span>
          @else
            <span class="badge badge-muted">Standby</span>
          @endif
        </div>

        @if ($activeElections->isNotEmpty())
          @foreach ($activeElections as $el)
            <div class="hero-election-item">
              <div class="hero-election-name">{{ $el->name }}</div>
              <div class="hero-election-term">
                {{ $el->school_year }} · {{ $el->semester }} Semester
              </div>
              <div class="hero-election-time hero-election-time-open tabular">
                Closes {{ $el->end_at->format('M j, Y · g:i A') }}
              </div>
            </div>
          @endforeach
        @elseif ($upcomingElection)
          <div class="hero-election-item">
            <div class="hero-election-name">{{ $upcomingElection->name }}</div>
            <div class="hero-election-term">
              {{ $upcomingElection->school_year }} · {{ $upcomingElection->semester }} Semester
            </div>
            <div class="hero-election-time hero-election-time-upcoming tabular">
              Opens {{ $upcomingElection->start_at->format('M j, Y · g:i A') }}
            </div>
          </div>
        @else
          <p class="hero-status-empty">
            No campus elections are currently open. Students can still register ahead of the next term or sign in to review past official results.
          </p>
        @endif

        <div class="hero-proof-grid">
          <div class="hero-proof-cell">
            <strong>1 Ballot</strong>
            <span>Per verified student</span>
          </div>
          <div class="hero-proof-cell">
            <strong>12-Char</strong>
            <span>Anonymous receipt</span>
          </div>
        </div>
      </aside>
    </section>
  </div>

  <div class="landing-lower">
    <section class="civic-section">
      <div class="civic-section-head">
        <h2>How Campus Voting Works</h2>
        <span class="civic-section-sub">Three steps from sign-in to verified receipt</span>
      </div>
      <div class="process-grid">
        <div class="process-step">
          <span class="process-step-num" aria-hidden="true">1</span>
          <h3>Verify Your Account</h3>
          <p>Sign in with your Registrar-issued Student ID, or register with your institute and active term for quick administrator approval before polls open.</p>
        </div>
        <div class="process-step">
          <span class="process-step-num" aria-hidden="true">2</span>
          <h3>Step Through Your Ballot</h3>
          <p>Vote one position at a time across campus-wide and institute races. Review every selection—or any race you chose to abstain from—before casting.</p>
        </div>
        <div class="process-step">
          <span class="process-step-num" aria-hidden="true">3</span>
          <h3>Confirm Your Receipt</h3>
          <p>Receive a 12-character anonymous confirmation code immediately after voting. Your Student ID is never stored alongside your candidate choices.</p>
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
          Only your eligible campus &amp; institute races
        </span>
        <span class="integrity-item">
          <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
          Anonymous 12-character confirmation receipts
        </span>
      </div>
      <a href="{{ route('password.help') }}" class="integrity-help-link">Need account assistance?</a>
    </section>
  </div>
@endsection
