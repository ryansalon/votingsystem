@extends('layouts.guest')

@section('title', 'Password Reset Instructions — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width: 520px; margin: 16px auto;">
    <h1 style="font-size: 1.55rem; margin-bottom: 8px;">Password Reset Assistance</h1>
    <div class="alert alert-info">
      @if ($isStaff)
        Administrator and staff password resets must be completed by an existing system administrator through the <strong>User Accounts</strong> panel after verifying your identity.
      @else
        Student password resets are handled in person at the <strong>CPSC Central Student Government (CSG) Commission on Elections Office</strong> or through your class adviser after ID verification.
      @endif
    </div>
    <a href="{{ $isStaff ? route('staff.login') : route('student.login') }}" class="btn btn-primary">Return to Sign In</a>
  </div>
@endsection
