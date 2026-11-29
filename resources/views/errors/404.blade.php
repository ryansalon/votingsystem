@extends('layouts.guest')

@section('title', 'Page Not Found — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width:540px; margin:24px auto; text-align:center; padding:34px 28px;">
    <span class="badge badge-muted" style="margin-bottom:12px;">Error 404</span>
    <h1 style="font-size:1.7rem; margin-bottom:8px;">Page Not Found</h1>
    <p class="text-muted" style="margin:0 0 22px;">
      The page or election record you requested could not be found.
    </p>
    <a href="{{ route('home') }}" class="btn btn-primary">Return to Home</a>
  </div>
@endsection
