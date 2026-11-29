@extends('layouts.admin')

@section('title', 'Positions')
@section('page_title', 'Elective Positions')

@section('content')
  @foreach ($positions as $pos)
    <section class="panel">
      <div class="panel-header">
        <h2>{{ $pos->position_name }}</h2>
        <span class="badge badge-muted">{{ $pos->candidates->count() }} candidate(s) · {{ $pos->seats }} seat(s)</span>
      </div>
      @if ($pos->candidates->isEmpty())
        <p style="margin:0; color:var(--cpsc-muted); font-size:0.9rem;">No candidates filed for this position yet.</p>
      @else
        <div class="grid-3">
          @foreach ($pos->candidates as $c)
            <div style="display:flex; gap:10px; align-items:center; padding:10px; border:1px solid var(--cpsc-border); border-radius:10px;">
              <img src="{{ $c->resolvedPhotoUrl() }}" alt="{{ $c->student?->full_name }}" class="avatar" onerror="this.src='{{ asset('uploads/default.png') }}'">
              <div>
                <strong>{{ $c->student?->full_name }}</strong>
                <div style="font-size:0.8rem; color:var(--cpsc-muted);">{{ $c->party?->party_name ?? 'Independent' }}</div>
                <div style="font-size:0.78rem; color:var(--cpsc-muted);">{{ $c->election?->name }}</div>
              </div>
            </div>
          @endforeach
        </div>
      @endif
    </section>
  @endforeach
@endsection
