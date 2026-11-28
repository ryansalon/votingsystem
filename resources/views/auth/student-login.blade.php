@extends('layouts.guest')

@section('title', 'Student Login — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width: 460px; margin: 12px auto;">
    <h1 style="font-size: 1.65rem; margin-bottom: 6px;">Student Voter Sign In</h1>
    <p style="margin:0 0 20px; color:var(--cpsc-muted); font-size:0.92rem;">
      Enter your CPSC Student ID and password to access your ballot and results.
    </p>

    @if ($activeElections->isNotEmpty())
      <div class="alert alert-info" style="font-size: 0.85rem;">
        <strong>Open polls:</strong>
        @foreach ($activeElections as $el)
          <div>{{ $el->name }} — ends {{ $el->end_at->format('M j, g:i A') }}</div>
        @endforeach
      </div>
    @endif

    <form method="POST" action="{{ route('student.login.post') }}">
      @csrf
      <div class="form-group">
        <label for="student_id" class="form-label">Student ID</label>
        <input id="student_id" name="student_id" type="text" class="form-control" value="{{ old('student_id') }}" placeholder="e.g., 25-0001" required autofocus>
      </div>

      <div class="form-group">
        <label for="password" class="form-label">Password</label>
        <input id="password" name="password" type="password" class="form-control" required>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; font-size:0.86rem;">
        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
          <input type="checkbox" onclick="document.getElementById('password').type = this.checked ? 'text' : 'password'">
          Show password
        </label>
        <a href="{{ route('password.help') }}">Forgot password?</a>
      </div>

      <button type="submit" class="btn btn-primary btn-block">Sign In</button>
    </form>

    <p style="margin:18px 0 0; text-align:center; font-size:0.88rem; color:var(--cpsc-muted);">
      New student? <a href="{{ route('student.signup') }}">Register your account</a>
    </p>
  </div>
@endsection
