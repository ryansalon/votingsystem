@extends('layouts.guest')

@section('title', 'Server Error — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width:540px; margin:24px auto; text-align:center; padding:34px 28px;">
    <span class="badge badge-danger" style="margin-bottom:12px;">Error 500</span>
    <h1 style="font-size:1.7rem; margin-bottom:8px;">Something Went Wrong</h1>
    <p class="text-muted" style="margin:0 0 22px;">
      An unexpected error occurred while processing your request. No ballot data was corrupted; please try again or notify the election administrator.
    </p>
    <a href="{{ route('home') }}" class="btn btn-primary">Return to Home</a>
  </div>
@endsection
