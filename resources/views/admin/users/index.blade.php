@extends('layouts.admin')

@section('title', 'User Accounts')
@section('page_title', 'Admin & Staff Accounts')

@section('content')
  <div class="stat-strip">
    <div class="stat-tile"><div class="stat-label">Total Accounts</div><div class="stat-value">{{ $users->count() }}</div></div>
    <div class="stat-tile"><div class="stat-label">Administrators</div><div class="stat-value">{{ $adminCount }}</div></div>
    <div class="stat-tile"><div class="stat-label">Staff Members</div><div class="stat-value">{{ $staffCount }}</div></div>
  </div>

  <details class="panel" {{ $errors->any() ? 'open' : '' }}>
    <summary>Create Account <span class="btn btn-primary btn-sm">+ New User</span></summary>
    <form method="POST" action="{{ route('admin.users.store') }}" style="margin-top:18px;">
      @csrf
      <div class="grid-2">
        <div class="form-group">
          <label for="username" class="form-label">Username</label>
          <input id="username" name="username" type="text" class="form-control" value="{{ old('username') }}" required>
        </div>
        <div class="form-group">
          <label for="email" class="form-label">Email</label>
          <input id="email" name="email" type="email" class="form-control" value="{{ old('email') }}" required>
        </div>
        <div class="form-group">
          <label for="password" class="form-label">Password (min 8 chars)</label>
          <input id="password" name="password" type="password" minlength="8" class="form-control" required>
        </div>
        <div class="form-group">
          <label for="role" class="form-label">Role</label>
          <select id="role" name="role" class="form-control" required>
            <option value="staff">Staff</option>
            <option value="admin">Administrator</option>
          </select>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">Create Account</button>
    </form>
  </details>

  <section class="panel">
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Username</th><th>Email</th><th>Role</th><th>Actions</th></tr></thead>
        <tbody>
          @foreach ($users as $u)
            <tr>
              <td><strong>{{ $u->username }}</strong></td>
              <td>{{ $u->email }}</td>
              <td><span class="badge badge-{{ $u->isAdmin() ? 'active' : 'info' }}">{{ ucfirst($u->role) }}</span></td>
              <td>
                <div style="display:flex; gap:6px;">
                  <a href="{{ route('admin.users.edit', $u) }}" class="btn btn-secondary btn-sm">Edit</a>
                  @if ($u->user_id !== auth('web')->id())
                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}" onsubmit="return confirm('Delete user {{ $u->username }}?');">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                  @endif
                </div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
@endsection
