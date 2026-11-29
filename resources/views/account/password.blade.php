@extends($layout)

@section('title', 'Change Password')
@section('page_title', 'Account Security — Change Password')

@section('content')
  <section class="panel" style="max-width:560px;">
    <div class="panel-header">
      <div>
        <h2>Update Your Password</h2>
        <p class="panel-sub">{{ $roleLabel }} · Use at least 8 unique characters you do not share with other services.</p>
      </div>
    </div>

    <form method="POST" action="{{ $actionRoute }}">
      @csrf
      @method('PUT')

      <div class="form-group">
        <label for="current_password" class="form-label">Current Password</label>
        <input id="current_password" name="current_password" type="password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password" required>
        @error('current_password') <span class="form-error">{{ $message }}</span> @enderror
      </div>

      <div class="form-group">
        <label for="password" class="form-label">New Password</label>
        <input id="password" name="password" type="password" class="form-control @error('password') is-invalid @enderror" minlength="8" autocomplete="new-password" required>
        <span class="form-hint">Minimum 8 characters, different from your current password.</span>
        @error('password') <span class="form-error">{{ $message }}</span> @enderror
      </div>

      <div class="form-group">
        <label for="password_confirmation" class="form-label">Confirm New Password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" minlength="8" autocomplete="new-password" required>
      </div>

      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <button type="submit" class="btn btn-primary">Update Password</button>
        <a href="{{ $backRoute }}" class="btn btn-secondary">Back to Dashboard</a>
      </div>
    </form>
  </section>
@endsection
