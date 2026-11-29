@extends('layouts.guest')

@section('title', 'Session Expired — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width:540px; margin:24px auto; text-align:center; padding:34px 28px;">
    <span class="badge badge-warning" style="margin-bottom:12px;">Error 419</span>
    <h1 style="font-size:1.7rem; margin-bottom:8px;">Session Expired</h1>
    <p class="text-muted" style="margin:0 0 22px;">
      For your privacy on campus devices, your form session timed out. Refresh the page or sign in again to continue safely.
    </p>
    <div style="display:flex; justify-content:center; gap:10px; flex-wrap:wrap;">
      <a href="{{ url()->previous() ?: route('home') }}" class="btn btn-primary">Go Back &amp; Retry</a>
      <a href="{{ route('home') }}" class="btn btn-secondary">Return to Home</a>
    </div>
  </div>
@endsection
