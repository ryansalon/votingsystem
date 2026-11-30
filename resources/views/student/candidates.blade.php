@extends('layouts.student')

@section('title', 'Candidates')
@section('page_title', 'Approved Candidates')

@section('content')
  @php
    $totalAll = 0;
    $totalEligible = 0;
    $candidateGroups = [];

    foreach ($candidates as $positionName => $group) {
      $posLower = strtolower(trim((string)$positionName));
      $isCampus = in_array($posLower, \App\Services\BallotService::CAMPUS_WIDE_POSITIONS, true);
      $isInstitute = in_array($posLower, \App\Services\BallotService::INSTITUTE_POSITIONS, true);

      $items = [];
      $eligibleInGroup = 0;
      foreach ($group as $cand) {
        $isEligible = $isCampus || ($isInstitute && ($cand->student?->institute_name ?? '') === $student->institute_name);
        $totalAll++;
        if ($isEligible) {
          $totalEligible++;
          $eligibleInGroup++;
        }
        $items[] = ['cand' => $cand, 'eligible' => $isEligible];
      }

      $candidateGroups[] = [
        'position_name' => $positionName,
        'is_campus' => $isCampus,
        'eligible_count' => $eligibleInGroup,
        'total_count' => count($items),
        'items' => $items,
      ];
    }
  @endphp

  @if ($elections->isNotEmpty())
    <form method="GET" action="{{ route('student.candidates') }}" class="panel filter-panel">
      <div class="filter-panel-field">
        <label for="electionFilter" class="form-label">Election ({{ $student->school_year }} · {{ $student->semester }} Sem)</label>
        <select id="electionFilter" name="election_id" class="form-control">
          @foreach ($elections as $e)
            <option value="{{ $e->election_id }}" {{ $selectedElectionId === (int)$e->election_id ? 'selected' : '' }}>
              {{ $e->name }} — {{ ucfirst($e->computedStatus()) }}
            </option>
          @endforeach
        </select>
      </div>
      <div class="filter-panel-actions">
        <button type="submit" class="btn btn-secondary">Apply</button>
        <a href="{{ route('student.ballot', ['election_id' => $selectedElectionId]) }}" class="btn btn-primary">Go to Ballot</a>
      </div>
    </form>
  @endif

  @if ($totalAll > 0)
    <div class="cand-toolbar" data-cand-filter>
      <div class="filter-tabs" role="tablist" aria-label="Filter candidates by eligibility">
        <button type="button" class="filter-tab is-active" role="tab" aria-selected="true" data-filter-mode="eligible">
          My Eligible Races <span class="filter-tab-count tabular">{{ $totalEligible }}</span>
        </button>
        <button type="button" class="filter-tab" role="tab" aria-selected="false" data-filter-mode="all">
          All Campus Candidates <span class="filter-tab-count tabular">{{ $totalAll }}</span>
        </button>
      </div>
      <span class="cand-toolbar-note">Showing races for <strong>{{ $student->institute_name }}</strong> + campus-wide positions</span>
    </div>

    <div class="alert alert-info is-hidden" data-cand-empty role="status">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">No approved candidates match your eligible races yet. Switch to <strong>All Campus Candidates</strong> to view other institutes.</div>
    </div>

    @foreach ($candidateGroups as $group)
      <section class="panel" data-race-section data-eligible-count="{{ $group['eligible_count'] }}" data-total-count="{{ $group['total_count'] }}">
        <div class="panel-header">
          <div>
            <h2>{{ $group['position_name'] }}</h2>
            <p class="panel-sub">{{ $group['is_campus'] ? 'Campus-Wide Race' : 'Institute Race' }}</p>
          </div>
          <span class="badge badge-muted tabular" data-race-count>{{ $group['eligible_count'] }} candidate(s)</span>
        </div>
        <div class="grid-2">
          @foreach ($group['items'] as $entry)
            @php
              $cand = $entry['cand'];
              $isEligible = $entry['eligible'];
              $platform = trim((string)($cand->platform_text ?? ''));
              $isLongPlatform = mb_strlen($platform) > 160;
            @endphp
            <article class="cand-card" data-cand-card data-eligible="{{ $isEligible ? '1' : '0' }}">
              <img src="{{ $cand->resolvedPhotoUrl() }}" alt="{{ $cand->student?->full_name }}" class="avatar" width="52" height="52" data-fallback-src="{{ asset('uploads/default.png') }}">
              <div class="cand-card-body">
                <div class="cand-card-head">
                  <h3 class="cand-card-name">{{ $cand->student?->full_name }}</h3>
                  @if ($isEligible)
                    <span class="badge badge-active">On Your Ballot</span>
                  @endif
                </div>
                <div class="cand-card-party">
                  {{ $cand->party?->party_name ?? 'Independent' }}
                  @if ($cand->party?->acronym) ({{ $cand->party->acronym }}) @endif
                </div>
                <div class="cand-card-meta">
                  {{ $cand->student?->institute_name }} · Year {{ $cand->student?->year_level }}
                </div>
                @if ($platform !== '')
                  <p class="cand-card-platform {{ $isLongPlatform ? 'is-clamped' : '' }}" data-platform-text>{{ $platform }}</p>
                  @if ($isLongPlatform)
                    <button type="button" class="platform-toggle-btn" data-platform-toggle aria-expanded="false">Read more</button>
                  @endif
                @endif
              </div>
            </article>
          @endforeach
        </div>
      </section>
    @endforeach
  @else
    <div class="alert alert-info">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">No approved candidates found for the selected election.</div>
    </div>
  @endif
@endsection
