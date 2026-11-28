@extends('layouts.student')

@section('title', 'My Ballot')
@section('page_title', 'Official Ballot')

@section('content')
  @if ($errorNotice)
    <div class="alert alert-warning">{{ $errorNotice }}</div>
  @endif

  @if ($elections->isNotEmpty())
    <form method="GET" action="{{ route('student.ballot') }}" class="panel no-print" style="display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap;">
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
        <h2>Ballot Recorded Successfully</h2>
        <span class="badge badge-active">Confirmed</span>
      </div>
      <p style="margin-top:0;">
        Thank you for participating in <strong>{{ $receipt['election_name'] }}</strong>. Your choices have been recorded anonymously.
      </p>
      <div class="grid-3" style="margin:16px 0; padding:14px; background:var(--cpsc-canvas); border:1px solid var(--cpsc-border); border-radius:10px; font-size:0.9rem;">
        <div><span class="stat-label">Confirmation Code</span><div class="tabular" style="font-weight:700; font-family:monospace;">{{ $receipt['receipt_code'] }}</div></div>
        <div><span class="stat-label">Positions Completed</span><div class="tabular" style="font-weight:700;">{{ $receipt['positions_filled'] }}</div></div>
        <div><span class="stat-label">Submitted At</span><div style="font-weight:700;">{{ \Illuminate\Support\Carbon::parse($receipt['submitted_at'])->format('M j, Y g:i A') }}</div></div>
      </div>
      <p class="form-hint">To protect ballot secrecy and prevent voter coercion, individual candidate selections are intentionally not printed on receipts.</p>
      <div class="no-print" style="display:flex; gap:10px; margin-top:16px; flex-wrap:wrap;">
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print Confirmation</button>
        <a href="{{ route('student.tally', ['election_id' => $electionId]) }}" class="btn btn-primary">View Live Tally</a>
        <a href="{{ route('student.dashboard') }}" class="btn btn-secondary">Back to Dashboard</a>
      </div>
    </section>
  @elseif ($existingBallot)
    <section class="panel">
      <div class="panel-header">
        <h2>Your Ballot Has Been Counted</h2>
        <span class="badge badge-active">Recorded</span>
      </div>
      <p style="margin-top:0; color:var(--cpsc-muted);">
        You submitted your secret ballot for <strong>{{ $election->name }}</strong> on {{ $existingBallot->submitted_at->format('M j, Y g:i A') }}. Each student may vote once per election.
      </p>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        @if ($electionStatus === 'active')
          <a href="{{ route('student.tally', ['election_id' => $electionId]) }}" class="btn btn-primary">View Live Tally</a>
        @else
          <a href="{{ route('student.results', ['election_id' => $electionId]) }}" class="btn btn-primary">View Official Results</a>
        @endif
        <a href="{{ route('student.dashboard') }}" class="btn btn-secondary">Back to Dashboard</a>
      </div>
    </section>
  @elseif ($election)
    <section class="panel">
      <div class="panel-header">
        <div>
          <h2 style="margin-bottom:4px;">{{ $election->name }}</h2>
          <div style="font-size:0.86rem; color:var(--cpsc-muted);">
            {{ $election->start_at->format('M j, Y g:i A') }} to {{ $election->end_at->format('M j, Y g:i A') }} · Eligible for {{ $student->institute_name }}
          </div>
        </div>
        <span class="badge badge-{{ $electionStatus }}">{{ ucfirst($electionStatus) }}</span>
      </div>
      @if ($electionStatus === 'upcoming')
        <div class="alert alert-info" style="margin-bottom:0;">Voting has not started yet. You can preview the ballot below; submission unlocks on {{ $election->start_at->format('M j, Y g:i A') }}.</div>
      @elseif ($electionStatus === 'completed')
        <div class="alert alert-warning" style="margin-bottom:0;">This election has ended. <a href="{{ route('student.results', ['election_id' => $election->election_id]) }}">View official results</a>.</div>
      @else
        <p style="margin:0; font-size:0.88rem; color:var(--cpsc-muted);">Select one candidate for each position below, then click <strong>Review &amp; Submit Ballot</strong> to verify your choices before final submission. Submitted ballots cannot be changed.</p>
      @endif
    </section>

    @if (empty($positions))
      <div class="alert alert-info">No approved candidates are currently listed for your eligible races.</div>
    @else
      @if ($electionStatus === 'active')
        <div class="ballot-progress no-print" aria-live="polite">
          <strong id="progressLabel" class="tabular">0 of {{ count($positions) }} positions selected</strong>
          <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>
        </div>
      @endif

      <form method="POST" action="{{ route('student.ballot.cast') }}" id="ballotForm">
        @csrf
        <input type="hidden" name="election_id" value="{{ $election->election_id }}">

        @foreach ($positions as $pos)
          @php $cands = $candidatesByPosition[$pos['position_id']] ?? []; @endphp
          <fieldset class="race-group" data-race-name="{{ $pos['position_name'] }}">
            <legend>{{ $pos['position_name'] }}</legend>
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
                <img src="{{ $cand->resolvedPhotoUrl() }}" alt="{{ $cand->student?->full_name }}" class="avatar" onerror="this.src='{{ asset('uploads/default.png') }}'">
                <div style="flex:1;">
                  <div style="font-weight:700; font-size:1rem;">{{ $cand->student?->full_name }}</div>
                  <div style="font-size:0.84rem; color:var(--cpsc-forest); font-weight:600;">
                    {{ $cand->party?->party_name ?? 'Independent' }}
                    @if ($cand->party?->acronym) ({{ $cand->party->acronym }}) @endif
                  </div>
                  @if ($cand->platform_text)
                    <p style="margin:6px 0 0; font-size:0.86rem; color:var(--cpsc-muted);">{{ $cand->platform_text }}</p>
                  @endif
                </div>
              </label>
            @endforeach
          </fieldset>
        @endforeach

        @if ($electionStatus === 'active')
          <div style="display:flex; justify-content:flex-end; gap:12px;">
            <button type="button" id="openReviewBtn" class="btn btn-primary">Review &amp; Submit Ballot</button>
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
            <p style="margin-top:0; font-size:0.9rem; color:var(--cpsc-muted);">Please verify each selection below. Once submitted, your ballot is final and cannot be edited.</p>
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
            const dialog = document.getElementById('reviewDialog');
            const summary = document.getElementById('reviewSummary');

            function updateProgress() {
              const checked = form.querySelectorAll('input[type="radio"]:checked').length;
              progressLabel.textContent = `${checked} of ${totalRaces} positions selected`;
              progressFill.style.width = totalRaces > 0 ? `${Math.round((checked / totalRaces) * 100)}%` : '0%';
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
                row.style.cssText = 'padding:10px 0; border-bottom:1px solid #e8efeb; display:flex; justify-content:space-between; gap:12px;';
                const left = document.createElement('span');
                left.style.color = '#4b6159';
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
            document.getElementById('confirmSubmitBtn').addEventListener('click', () => {
              dialog.close();
              form.requestSubmit();
            });
          })();
        </script>
      @endif
    @endif
  @else
    <div class="alert alert-info">No elections are available for your registered term ({{ $student->school_year }}, {{ $student->semester }} Semester).</div>
  @endif
@endsection
