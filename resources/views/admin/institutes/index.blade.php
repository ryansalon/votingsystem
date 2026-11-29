@extends('layouts.admin')

@section('title', 'Institutes & Programs')
@section('page_title', 'Institutes & Academic Programs')

@section('content')
  <div class="stat-strip">
    <div class="stat-tile"><div class="stat-label">Institutes</div><div class="stat-value">{{ $groups->count() }}</div></div>
    <div class="stat-tile"><div class="stat-label">Academic Programs</div><div class="stat-value">{{ $rows->count() }}</div></div>
  </div>

  <div class="grid-2">
    @forelse ($groups as $instituteName => $programs)
      <section class="panel">
        <div class="panel-header">
          <h2 style="font-size:1.08rem;">{{ $instituteName }}</h2>
          <span class="badge badge-muted">{{ $programs->count() }} program(s)</span>
        </div>
        <ul style="margin:0; padding-left:18px; color:var(--cpsc-ink); font-size:0.9rem;">
          @foreach ($programs as $p)
            <li style="margin-bottom:6px;">{{ $p->program_name }}</li>
          @endforeach
        </ul>
      </section>
    @empty
      <div class="alert alert-info">No institutes registered yet.</div>
    @endforelse
  </div>
@endsection
