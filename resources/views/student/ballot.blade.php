@extends('layouts.student')

@section('title', 'My Ballot')
@section('page_title', 'Official Ballot')

@section('content')
  @if ($errorNotice)
    <div class="alert alert-warning" role="alert">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      <div class="alert-body">{{ $errorNotice }}</div>
    </div>
  @endif

  @if ($elections->count() > 1)
    <form method="GET" action="{{ route('student.ballot') }}" class="panel filter-panel no-print">
      <div class="filter-panel-field">
        <label for="electionSelect" class="form-label">Election</label>
        <select id="electionSelect" name="election_id" class="form-control">
          @foreach ($elections as $e)
            <option value="{{ $e->election_id }}" {{ $electionId === (int)$e->election_id ? 'selected' : '' }}>
              {{ $e->name }} ({{ $e->school_year }} · {{ $e->semester }} Sem) — {{ ucfirst($e->computedStatus()) }}
            </option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="btn btn-secondary">Load Ballot</button>
    </form>
  @endif

  @if ($receipt)
    <section class="panel receipt-confirmed-panel" id="ballotReceipt">
      <div class="panel-header">
        <div>
          <h2>Ballot Recorded Successfully</h2>
          <p class="panel-sub">{{ $receipt['election_name'] }} · Camiguin Polytechnic State College CSG</p>
        </div>
        <span class="badge badge-active">Confirmed</span>
      </div>

      <p class="receipt-lead">
        Thank you for participating. Your secret ballot has been verified and sealed in the election count. Save or screenshot your confirmation code below before signing out.
      </p>

      <div class="receipt-ticket">
        <div class="receipt-code-row">
          <div>
            <div class="receipt-code-label">Confirmation Code</div>
            <div class="receipt-code tabular" id="receiptCodeValue">{{ $receipt['receipt_code'] }}</div>
          </div>
          <button
            type="button"
            class="btn btn-secondary btn-sm receipt-copy-btn no-print"
            data-copy-code="{{ $receipt['receipt_code'] }}"
          >
            <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
            <span data-copy-label>Copy Code</span>
          </button>
        </div>
        <span class="sr-only" aria-live="polite" data-copy-status></span>

        <dl class="meta-grid receipt-confirmed-meta">
          <div class="meta-item">
            <dt>Positions Completed</dt>
            <dd class="tabular">{{ $receipt['positions_filled'] }}</dd>
          </div>
          <div class="meta-item">
            <dt>Submitted At</dt>
            <dd class="tabular">{{ \Illuminate\Support\Carbon::parse($receipt['submitted_at'])->format('M j, Y · g:i A') }}</dd>
          </div>
          <div class="meta-item">
            <dt>Voter Identity Link</dt>
            <dd>None (Secret Ballot)</dd>
          </div>
        </dl>
      </div>

      <p class="form-hint">To protect ballot secrecy and prevent voter coercion, individual candidate selections are never printed on receipts and your Student ID is never linked to this ballot.</p>

      <div class="receipt-actions no-print">
        <div class="receipt-actions-secondary">
          <button type="button" class="btn btn-secondary" data-print-btn>Print Confirmation</button>
          <a href="{{ route('receipt.verify', ['code' => $receipt['receipt_code']]) }}" class="btn btn-secondary">Verify Receipt</a>
          <a href="{{ route('student.tally', ['election_id' => $electionId]) }}" class="btn btn-secondary">View Live Turnout</a>
          <a href="{{ route('student.dashboard') }}" class="btn btn-secondary">Back to Dashboard</a>
        </div>
        <form method="POST" action="{{ route('student.logout') }}" class="receipt-signout-form">
          @csrf
          <button type="submit" class="btn btn-danger btn-lg">Finish &amp; Sign Out (Shared PC)</button>
        </form>
      </div>
    </section>
  @elseif ($existingParticipation)
    <section class="panel">
      <div class="panel-header">
        <h2>Your Ballot Has Been Counted</h2>
        <span class="badge badge-active">Recorded</span>
      </div>
      <p class="receipt-lead text-muted">
        Your participation in <strong>{{ $election->name }}</strong> was recorded on {{ $existingParticipation->voted_at->format('M j, Y \a\t g:i A') }}. Your anonymous ballot is sealed separately from your voter record. Each student may vote once per election.
      </p>
      <div class="receipt-actions">
        <div class="receipt-actions-secondary">
          @if ($electionStatus === 'active')
            <a href="{{ route('student.tally', ['election_id' => $electionId]) }}" class="btn btn-primary">View Live Turnout</a>
          @else
            <a href="{{ route('student.results', ['election_id' => $electionId]) }}" class="btn btn-primary">View Official Results</a>
          @endif
          <a href="{{ route('receipt.verify') }}" class="btn btn-secondary">Verify a Receipt</a>
          <a href="{{ route('student.dashboard') }}" class="btn btn-secondary">Back to Dashboard</a>
        </div>
        <form method="POST" action="{{ route('student.logout') }}" class="receipt-signout-form">
          @csrf
          <button type="submit" class="btn btn-danger btn-sm">Sign Out (Shared PC)</button>
        </form>
      </div>
    </section>
  @elseif ($election)
    <section class="panel ballot-intro-panel">
      <div class="panel-header ballot-intro-head">
        <div>
          <h2 class="ballot-intro-title">{{ $election->name }}</h2>
          <div class="row-sub tabular">
            {{ $election->start_at->format('M j, Y g:i A') }} – {{ $election->end_at->format('M j, Y g:i A') }} · Eligible for {{ $student->institute_name }}
          </div>
        </div>
        <span class="badge badge-{{ $electionStatus }}">
          @if ($electionStatus === 'active') <span class="status-dot status-dot-open" aria-hidden="true"></span> @endif
          {{ ucfirst($electionStatus) }}
        </span>
      </div>

      @if ($electionStatus === 'active')
        <div class="ballot-countdown tabular" data-countdown="{{ $election->end_at->toIso8601String() }}" data-countdown-prefix="Time remaining: ">
          <span data-countdown-text>Closes {{ $election->end_at->format('M j, Y g:i A') }}</span>
        </div>
      @endif

      @if ($electionStatus === 'upcoming')
        <div class="alert alert-info alert-flush">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          <div class="alert-body">Voting has not started yet. You can preview the ballot below; submission unlocks on {{ $election->start_at->format('M j, Y g:i A') }}.</div>
        </div>
      @elseif ($electionStatus === 'completed')
        <div class="alert alert-warning alert-flush">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div class="alert-body">This election has ended. <a href="{{ route('student.results', ['election_id' => $election->election_id]) }}">View official results</a>.</div>
        </div>
      @else
        <p class="ballot-intro-note">Step through each position one at a time. You may skip and abstain from any individual race, then review all choices before casting your final secret ballot.</p>
      @endif
    </section>

    @if (empty($positions))
      <div class="alert alert-info">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <div class="alert-body">No approved candidates are currently listed for your eligible races.</div>
      </div>
    @else
      <form
        method="POST"
        action="{{ route('student.ballot.cast') }}"
        id="ballotForm"
        @if ($electionStatus === 'active') data-ballot-wizard data-total-races="{{ count($positions) }}" @endif
      >
        @csrf
        <input type="hidden" name="election_id" value="{{ $election->election_id }}">

        @if ($electionStatus === 'active')
          <div class="wizard-header no-print" aria-live="polite">
            <div class="wizard-header-top">
              <strong class="wizard-step-label tabular" data-wizard-step-label>Step 1 of {{ count($positions) + 1 }} · {{ $positions[0]['position_name'] }}</strong>
              <span class="wizard-count-label tabular" data-wizard-count-label>0 of {{ count($positions) }} selected</span>
            </div>
            <div class="progress-track">
              <div class="progress-fill" data-wizard-progress></div>
            </div>
            <div class="wizard-pills" role="tablist" aria-label="Ballot Steps">
              @foreach ($positions as $idx => $pos)
                <button
                  type="button"
                  class="wizard-pill {{ $idx === 0 ? 'is-current' : '' }}"
                  data-wizard-jump="{{ $idx }}"
                  aria-current="{{ $idx === 0 ? 'step' : 'false' }}"
                >
                  <span class="tabular">{{ $idx + 1 }}.</span> {{ $pos['position_name'] }}
                </button>
              @endforeach
              <button
                type="button"
                class="wizard-pill"
                data-wizard-jump="{{ count($positions) }}"
                aria-current="false"
              >
                Review
              </button>
            </div>
          </div>
        @endif

        @foreach ($positions as $idx => $pos)
          @php
            $cands = $candidatesByPosition[$pos['position_id']] ?? [];
            $isCampusWide = in_array(strtolower(trim($pos['position_name'])), \App\Services\BallotService::CAMPUS_WIDE_POSITIONS, true);
            $isLastRace = $idx === (count($positions) - 1);
          @endphp
          <fieldset
            class="race-group {{ $electionStatus === 'active' ? 'wizard-step' : '' }}"
            data-race-name="{{ $pos['position_name'] }}"
            data-position-id="{{ $pos['position_id'] }}"
            @if ($electionStatus === 'active') data-wizard-step="{{ $idx }}" @endif
          >
            <legend>{{ $pos['position_name'] }}</legend>
            <div class="race-meta">
              <span>{{ $isCampusWide ? 'Campus-Wide Executive Race' : $student->institute_name . ' Race' }}</span>
              <div class="race-meta-right">
                <span class="badge badge-muted">Select 1 · Optional</span>
                @if ($electionStatus === 'active')
                  <button type="button" class="wizard-clear-btn is-hidden" data-clear-step="{{ $idx }}">Clear selection</button>
                @endif
              </div>
            </div>

            @foreach ($cands as $cand)
              @php
                $platform = trim((string)($cand->platform_text ?? ''));
                $isLongPlatform = mb_strlen($platform) > 160;
              @endphp
              <label class="candidate-choice" for="cand_{{ $cand->candidate_id }}">
                <input
                  type="radio"
                  id="cand_{{ $cand->candidate_id }}"
                  name="vote[{{ $pos['position_id'] }}]"
                  value="{{ $cand->candidate_id }}"
                  data-candidate-name="{{ $cand->student?->full_name }}"
                  data-party-name="{{ $cand->party?->party_name ?? 'Independent' }}"
                  {{ $electionStatus === 'active' ? '' : 'disabled' }}
                >
                <img src="{{ $cand->resolvedPhotoUrl() }}" alt="{{ $cand->student?->full_name }}" class="avatar" width="52" height="52" data-fallback-src="{{ asset('uploads/default.png') }}">
                <div class="candidate-choice-body">
                  <div class="candidate-choice-head">
                    <span class="candidate-choice-name">{{ $cand->student?->full_name }}</span>
                    <span class="candidate-selected-pill">
                      <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                      Selected
                    </span>
                  </div>
                  <div class="candidate-choice-party">
                    {{ $cand->party?->party_name ?? 'Independent' }}
                    @if ($cand->party?->acronym) ({{ $cand->party->acronym }}) @endif
                  </div>
                  @if ($platform !== '')
                    <p class="candidate-choice-platform {{ $isLongPlatform ? 'is-clamped' : '' }}" data-platform-text>{{ $platform }}</p>
                    @if ($isLongPlatform)
                      <button type="button" class="platform-toggle-btn" data-platform-toggle aria-expanded="false">Read more</button>
                    @endif
                  @endif
                </div>
              </label>
            @endforeach

            @if ($electionStatus === 'active')
              <div class="wizard-nav no-print">
                <div class="wizard-nav-left">
                  @if ($idx > 0)
                    <button type="button" class="btn btn-secondary" data-wizard-prev>Previous</button>
                  @endif
                </div>
                <div class="wizard-nav-right">
                  <button type="button" class="btn btn-secondary" data-wizard-skip>Skip / Abstain</button>
                  <button type="button" class="btn btn-primary" data-wizard-next>
                    {{ $isLastRace ? 'Review Ballot' : 'Next Position' }}
                  </button>
                </div>
              </div>
            @endif
          </fieldset>
        @endforeach

        @if ($electionStatus === 'active')
          <section class="panel wizard-step wizard-review-step" data-wizard-step="{{ count($positions) }}" data-wizard-review>
            <div class="panel-header">
              <div>
                <h2>Review &amp; Confirm Your Ballot</h2>
                <p class="panel-sub">Verify each race below. Once submitted, your secret ballot is final and cannot be changed.</p>
              </div>
              <span class="badge badge-info tabular" data-wizard-review-count>0 of {{ count($positions) }} selected</span>
            </div>

            <div class="alert alert-warning is-hidden" role="alert" data-wizard-empty-guard>
              <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
              <div class="alert-body">Please select at least one candidate before submitting your ballot. Use an <strong>Edit</strong> button below to choose a candidate.</div>
            </div>

            <div class="wizard-review-list" data-wizard-summary></div>

            <div class="wizard-nav wizard-review-nav no-print">
              <button type="button" class="btn btn-secondary" data-wizard-prev>Back to Last Race</button>
              <button type="submit" class="btn btn-primary btn-lg" id="confirmCastBtn" data-wizard-submit data-loading-label="Casting Ballot...">Confirm &amp; Cast Ballot</button>
            </div>
          </section>
        @endif
      </form>
    @endif
  @else
    <div class="alert alert-info">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">No elections are available for your registered term ({{ $student->school_year }}, {{ $student->semester }} Semester).</div>
    </div>
  @endif
@endsection
