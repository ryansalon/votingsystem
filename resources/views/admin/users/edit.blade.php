@extends('layouts.admin')

@section('title', 'Edit User')
@section('page_title', 'Edit User — ' . $user->username)

@section('content')
  <section class="panel" style="max-width:640px;">
    <form method="POST" action="{{ route('admin.users.update', $user) }}">
      @csrf
      @method('PUT')
      <div class="grid-2">
        <div class="form-group">
          <label for="username" class="form-label">Username</label>
          <input id="username" name="username" type="text" class="form-control" value="{{ old('username', $user->username) }}" required>
        </div>
        <div class="form-group">
          <label for="email" class="form-label">Email</label>
          <input id="email" name="email" type="email" class="form-control" value="{{ old('email', $user->email) }}" required>
        </div>
        <div class="form-group">
          <label for="role" class="form-label">Role</label>
          <select id="role" name="role" class="form-control" required>
            <option value="admin" {{ old('role', $user->role) === 'admin' ? 'selected' : '' }}>Administrator</option>
            <option value="staff" {{ old('role', $user->role) === 'staff' ? 'selected' : '' }}>Staff</option>
          </select>
        </div>
        <div class="form-group">
          <label for="password" class="form-label">New Password (optional)</label>
          <input id="password" name="password" type="password" minlength="8" class="form-control">
        </div>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </section>
@endsection
