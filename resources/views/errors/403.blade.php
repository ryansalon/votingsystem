@extends('layouts.guest')

@section('title', 'Access Denied — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width:540px; margin:24px auto; text-align:center; padding:34px 28px;">
    <span class="badge badge-danger" style="margin-bottom:12px;">Error 403</span>
    <h1 style="font-size:1.7rem; margin-bottom:8px;">Access Restricted</h1>
    <p class="text-muted" style="margin:0 0 22px;">
      You do not have permission to open this page. If you need elevated access, contact the CPSC CSG Commission on Elections administrator.
    </p>
    <a href="{{ route('home') }}" class="btn btn-primary">Return to Home</a>
  </div>
@endsection
