@extends('layouts.guest')

@section('title', 'Admin & Staff Login — CPSC Voting System')

@section('content')
  <div class="panel" style="max-width: 460px; margin: 12px auto;">
    <h1 style="font-size: 1.65rem; margin-bottom: 6px;">Election Officials Sign In</h1>
    <p style="margin:0 0 18px; color:var(--cpsc-muted); font-size:0.92rem;">
      Select your role and sign in with your administrator or staff credentials.
    </p>

    <form method="POST" action="{{ route('staff.login.post') }}">
      @csrf
      <fieldset style="border:0; padding:0; margin:0 0 14px;">
        <legend class="form-label">Account Role</legend>
        <div class="role-switch">
          <div>
            <input type="radio" id="role_admin" name="role" value="admin" {{ old('role', 'admin') === 'admin' ? 'checked' : '' }}>
            <label for="role_admin">Administrator</label>
          </div>
          <div>
            <input type="radio" id="role_staff" name="role" value="staff" {{ old('role') === 'staff' ? 'checked' : '' }}>
            <label for="role_staff">Staff Member</label>
          </div>
        </div>
      </fieldset>

      <div class="form-group">
        <label for="username" class="form-label">Username</label>
        <input id="username" name="username" type="text" class="form-control" value="{{ old('username') }}" required autofocus>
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
        <a href="{{ route('password.help', ['role' => 'staff']) }}">Forgot password?</a>
      </div>

      <button type="submit" class="btn btn-primary btn-block">Sign In</button>
    </form>
  </div>
@endsection
