@extends('layouts.guest')

@section('title', 'Too Many Requests — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width:540px; margin:24px auto; text-align:center; padding:34px 28px;">
    <span class="badge badge-warning" style="margin-bottom:12px;">Error 429</span>
    <h1 style="font-size:1.7rem; margin-bottom:8px;">Please Wait a Moment</h1>
    <p class="text-muted" style="margin:0 0 22px;">
      Too many requests were received from your connection in a short window. Wait 30–60 seconds and try again.
    </p>
    <a href="{{ route('home') }}" class="btn btn-primary">Return to Home</a>
  </div>
@endsection
