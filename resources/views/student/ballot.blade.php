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

  @if ($elections->isNotEmpty())
    <form method="GET" action="{{ route('student.ballot') }}" class="panel no-print" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap; padding:16px 20px;">
      <div style="flex:1; min-width:240px;">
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
    <section class="panel" id="ballotReceipt">
      <div class="panel-header">
        <div>
          <h2>Ballot Recorded Successfully</h2>
          <p class="panel-sub">{{ $receipt['election_name'] }} · Camiguin Polytechnic State College CSG</p>
        </div>
        <span class="badge badge-active">Confirmed</span>
      </div>

      <p style="margin-top:0;">
        Thank you for participating. Your secret ballot has been verified and sealed in the election count.
      </p>

      <div class="receipt-ticket">
        <dl class="meta-grid" style="margin:0; background:transparent; border:0; padding:0; grid-template-columns:repeat(3, minmax(0, 1fr));">
          <div class="meta-item">
            <dt>Confirmation Code</dt>
            <dd class="receipt-code tabular">{{ $receipt['receipt_code'] }}</dd>
          </div>
          <div class="meta-item">
            <dt>Positions Completed</dt>
            <dd class="tabular">{{ $receipt['positions_filled'] }}</dd>
          </div>
          <div class="meta-item">
            <dt>Submitted At</dt>
            <dd class="tabular">{{ \Illuminate\Support\Carbon::parse($receipt['submitted_at'])->format('M j, Y · g:i A') }}</dd>
          </div>
        </dl>
      </div>

      <p class="form-hint">To protect ballot secrecy and prevent voter coercion, individual candidate selections are intentionally never printed on receipts and no link exists between your Student ID and this ballot.</p>
      <div class="no-print" style="display:flex; gap:10px; margin-top:18px; flex-wrap:wrap; align-items:center;">
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print Confirmation</button>
        <a href="{{ route('receipt.verify', ['code' => $receipt['receipt_code']]) }}" class="btn btn-secondary">Verify Receipt</a>
        <a href="{{ route('student.tally', ['election_id' => $electionId]) }}" class="btn btn-primary">View Live Turnout</a>
        <a href="{{ route('student.dashboard') }}" class="btn btn-secondary">Back to Dashboard</a>
        <form method="POST" action="{{ route('student.logout') }}" style="margin-left:auto;">
          @csrf
          <button type="submit" class="btn btn-danger">Sign Out Now (Shared Computer)</button>
        </form>
      </div>
    </section>
  @elseif ($existingParticipation)
    <section class="panel">
      <div class="panel-header">
        <h2>Your Ballot Has Been Counted</h2>
        <span class="badge badge-active">Recorded</span>
      </div>
      <p class="text-muted" style="margin-top:0;">
        Your participation in <strong>{{ $election->name }}</strong> was recorded on {{ $existingParticipation->voted_at->format('M j, Y \a\t g:i A') }}. Your anonymous ballot is sealed separately from your voter record. Each student may vote once per election.
      </p>
      <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
        @if ($electionStatus === 'active')
          <a href="{{ route('student.tally', ['election_id' => $electionId]) }}" class="btn btn-primary">View Live Turnout</a>
        @else
          <a href="{{ route('student.results', ['election_id' => $electionId]) }}" class="btn btn-primary">View Official Results</a>
        @endif
        <a href="{{ route('student.dashboard') }}" class="btn btn-secondary">Back to Dashboard</a>
        <form method="POST" action="{{ route('student.logout') }}" style="margin-left:auto;">
          @csrf
          <button type="submit" class="btn btn-danger btn-sm">Sign Out (Shared Computer)</button>
        </form>
      </div>
    </section>
  @elseif ($election)
    <section class="panel">
      <div class="panel-header">
        <div>
          <h2 style="margin-bottom:4px;">{{ $election->name }}</h2>
          <div class="text-muted tabular" style="font-size:0.85rem;">
            {{ $election->start_at->format('M j, Y g:i A') }} – {{ $election->end_at->format('M j, Y g:i A') }} · Eligible for {{ $student->institute_name }}
          </div>
        </div>
        <span class="badge badge-{{ $electionStatus }}">
          @if ($electionStatus === 'active') <span class="live-dot" aria-hidden="true"></span> @endif
          {{ ucfirst($electionStatus) }}
        </span>
      </div>
      @if ($electionStatus === 'active')
        <div class="tabular" style="font-size:0.84rem; font-weight:600; color:var(--cpsc-forest); margin:-8px 0 12px;" data-countdown="{{ $election->end_at->toIso8601String() }}">
          Closes {{ $election->end_at->format('M j, Y g:i A') }}
        </div>
        <script>
          (function () {
            const el = document.querySelector('[data-countdown]');
            if (!el) return;
            const endMs = Date.parse(el.getAttribute('data-countdown'));
            function tick() {
              const diff = Math.max(0, Math.floor((endMs - Date.now()) / 1000));
              if (diff <= 0) { el.textContent = 'Polling window has ended'; return; }
              const d = Math.floor(diff / 86400);
              const h = Math.floor((diff % 86400) / 3600);
              const m = Math.floor((diff % 3600) / 60);
              const s = diff % 60;
              el.textContent = 'Time remaining: ' + (d > 0 ? d + 'd ' : '') + String(h).padStart(2, '0') + 'h ' + String(m).padStart(2, '0') + 'm ' + String(s).padStart(2, '0') + 's';
            }
            tick();
            setInterval(tick, 1000);
          })();
        </script>
      @endif
      @if ($electionStatus === 'upcoming')
        <div class="alert alert-info" style="margin-bottom:0;">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          <div class="alert-body">Voting has not started yet. You can preview the ballot below; submission unlocks on {{ $election->start_at->format('M j, Y g:i A') }}.</div>
        </div>
      @elseif ($electionStatus === 'completed')
        <div class="alert alert-warning" style="margin-bottom:0;">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div class="alert-body">This election has ended. <a href="{{ route('student.results', ['election_id' => $election->election_id]) }}">View official results</a>.</div>
        </div>
      @else
        <p class="text-muted" style="margin:0; font-size:0.89rem;">Select one candidate for each position below, then click <strong>Review &amp; Submit Ballot</strong> to verify your choices before final submission. Submitted ballots cannot be edited.</p>
      @endif
    </section>

    @if (empty($positions))
      <div class="alert alert-info">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <div class="alert-body">No approved candidates are currently listed for your eligible races.</div>
      </div>
    @else
      @if ($electionStatus === 'active')
        <div class="ballot-progress no-print" aria-live="polite">
          <strong id="progressLabel" class="tabular" style="font-size:0.88rem;">0 of {{ count($positions) }} positions selected</strong>
          <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>
          <a href="#ballotSubmitRow" id="jumpReviewLink" class="btn btn-primary btn-sm" style="display:none;">Review Ballot</a>
        </div>
      @endif

      <form method="POST" action="{{ route('student.ballot.cast') }}" id="ballotForm">
        @csrf
        <input type="hidden" name="election_id" value="{{ $election->election_id }}">

        @foreach ($positions as $pos)
          @php
            $cands = $candidatesByPosition[$pos['position_id']] ?? [];
            $isCampusWide = in_array(strtolower(trim($pos['position_name'])), \App\Services\BallotService::CAMPUS_WIDE_POSITIONS, true);
          @endphp
          <fieldset class="race-group" data-race-name="{{ $pos['position_name'] }}">
            <legend>{{ $pos['position_name'] }}</legend>
            <div class="race-meta">
              <span>{{ $isCampusWide ? 'Campus-Wide Executive Race' : $student->institute_name . ' Race' }}</span>
              <span class="badge badge-muted">Select 1</span>
            </div>
            @foreach ($cands as $cand)
              <label class="candidate-choice" for="cand_{{ $cand->candidate_id }}">
                <input
                  type="radio"
                  id="cand_{{ $cand->candidate_id }}"
                  name="vote[{{ $pos['position_id'] }}]"
                  value="{{ $cand->candidate_id }}"
                  data-candidate-name="{{ $cand->student?->full_name }}"
                  data-party-name="{{ $cand->party?->party_name ?? 'Independent' }}"
                  {{ $electionStatus === 'active' ? 'required' : 'disabled' }}
                >
                <img src="{{ $cand->resolvedPhotoUrl() }}" alt="{{ $cand->student?->full_name }}" class="avatar" width="52" height="52" onerror="this.src='{{ asset('uploads/default.png') }}'">
                <div style="flex:1; min-width:0;">
                  <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                    <span style="font-weight:700; font-size:1rem;">{{ $cand->student?->full_name }}</span>
                    <span class="candidate-selected-pill">
                      <svg class="icon icon-sm" viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                      Selected
                    </span>
                  </div>
                  <div style="font-size:0.84rem; color:var(--cpsc-forest); font-weight:600; margin-top:2px;">
                    {{ $cand->party?->party_name ?? 'Independent' }}
                    @if ($cand->party?->acronym) ({{ $cand->party->acronym }}) @endif
                  </div>
                  @if ($cand->platform_text)
                    <p class="text-muted" style="margin:6px 0 0; font-size:0.86rem;">{{ $cand->platform_text }}</p>
                  @endif
                </div>
              </label>
            @endforeach
          </fieldset>
        @endforeach

        @if ($electionStatus === 'active')
          <div id="ballotSubmitRow" class="panel" style="display:flex; justify-content:space-between; align-items:center; gap:14px; flex-wrap:wrap; padding:18px 22px;">
            <span class="text-muted" style="font-size:0.88rem;">Double-check all selections in the confirmation summary before casting.</span>
            <button type="button" id="openReviewBtn" class="btn btn-primary btn-lg">Review &amp; Submit Ballot</button>
          </div>
        @endif
      </form>

      @if ($electionStatus === 'active')
        <dialog id="reviewDialog" class="cpsc-dialog" aria-labelledby="reviewTitle">
          <div class="dialog-head">
            <h2 id="reviewTitle" style="margin:0; font-size:1.25rem;">Confirm Your Ballot</h2>
            <button type="button" class="btn btn-secondary btn-sm" id="closeReviewBtn" aria-label="Close review dialog">Close</button>
          </div>
          <div class="dialog-body">
            <p class="text-muted" style="margin-top:0; font-size:0.9rem;">Please verify each selection below. Once submitted, your ballot is final and cannot be changed.</p>
            <div id="reviewSummary"></div>
          </div>
          <div class="dialog-foot">
            <button type="button" class="btn btn-secondary" id="editBallotBtn">Continue Editing</button>
            <button type="button" class="btn btn-primary" id="confirmSubmitBtn">Confirm &amp; Cast Ballot</button>
          </div>
        </dialog>

        <script>
          (function () {
            const form = document.getElementById('ballotForm');
            const totalRaces = {{ count($positions) }};
            const progressLabel = document.getElementById('progressLabel');
            const progressFill = document.getElementById('progressFill');
            const jumpLink = document.getElementById('jumpReviewLink');
            const dialog = document.getElementById('reviewDialog');
            const summary = document.getElementById('reviewSummary');
            const confirmBtn = document.getElementById('confirmSubmitBtn');

            function updateProgress() {
              const checked = form.querySelectorAll('input[type="radio"]:checked').length;
              progressLabel.textContent = `${checked} of ${totalRaces} positions selected`;
              progressFill.style.width = totalRaces > 0 ? `${Math.round((checked / totalRaces) * 100)}%` : '0%';
              if (jumpLink) {
                jumpLink.style.display = (totalRaces > 0 && checked === totalRaces) ? 'inline-flex' : 'none';
              }
            }

            form.addEventListener('change', updateProgress);
            updateProgress();

            document.getElementById('openReviewBtn').addEventListener('click', function () {
              if (!form.reportValidity()) {
                return;
              }
              summary.innerHTML = '';
              form.querySelectorAll('fieldset.race-group').forEach(fs => {
                const raceName = fs.getAttribute('data-race-name') || '';
                const picked = fs.querySelector('input[type="radio"]:checked');
                const row = document.createElement('div');
                row.className = 'list-row';
                const left = document.createElement('span');
                left.className = 'text-muted';
                left.textContent = raceName;
                const right = document.createElement('strong');
                right.textContent = picked ? `${picked.dataset.candidateName} (${picked.dataset.partyName})` : 'Not selected';
                row.append(left, right);
                summary.appendChild(row);
              });
              dialog.showModal();
            });

            document.getElementById('closeReviewBtn').addEventListener('click', () => dialog.close());
            document.getElementById('editBallotBtn').addEventListener('click', () => dialog.close());
            confirmBtn.addEventListener('click', () => {
              confirmBtn.disabled = true;
              confirmBtn.textContent = 'Submitting Ballot...';
              dialog.close();
              form.requestSubmit();
            });
          })();
        </script>
      @endif
    @endif
  @else
    <div class="alert alert-info">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">No elections are available for your registered term ({{ $student->school_year }}, {{ $student->semester }} Semester).</div>
    </div>
  @endif
@endsection
