@extends('layouts.guest')

@section('title', 'Password Reset Instructions — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width: 540px; margin: 16px auto; padding: 28px 30px;">
    <h1 style="font-size: 1.55rem; margin-bottom: 10px;">Password Reset Assistance</h1>
    <div class="alert alert-info">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
      <div class="alert-body">
        @if ($isStaff)
          Administrator and staff password resets must be completed by an existing system administrator through the <strong>User Accounts</strong> panel after verifying your identity.
        @else
          Student password resets are handled in person at the <strong>CPSC Central Student Government (CSG) Commission on Elections Office</strong> or through your class adviser after ID verification.
        @endif
      </div>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <a href="{{ $isStaff ? route('staff.login') : route('student.login') }}" class="btn btn-primary">Return to Sign In</a>
      <a href="{{ route('home') }}" class="btn btn-secondary">Back to Home</a>
    </div>
  </div>
@endsection
