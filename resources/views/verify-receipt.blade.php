@extends('layouts.guest')

@section('title', 'Verify Ballot Receipt — CPSC Voting System')

@section('content')
  <div class="panel receipt-panel">
    <h1 class="receipt-panel-title">Verify Anonymous Ballot Receipt</h1>
    <p class="receipt-panel-sub">
      Enter the 12-character confirmation code shown after submitting your ballot to confirm it is sealed in the official count. Neither your Student ID nor your candidate selections are stored with this code.
    </p>

    <form method="POST" action="{{ route('receipt.verify.check') }}" data-auth-form>
      @csrf
      <div class="form-group">
        <label for="code" class="form-label">Confirmation Code</label>
        <input
          id="code"
          name="code"
          type="text"
          class="form-control tabular receipt-input @error('code') is-invalid @enderror"
          value="{{ old('code', $code) }}"
          placeholder="e.g., A1B2C3D4E5F6"
          minlength="8"
          maxlength="20"
          autocapitalize="characters"
          autocorrect="off"
          spellcheck="false"
          aria-describedby="receipt_code_hint @error('code') receipt_code_error @enderror"
          @error('code') aria-invalid="true" @enderror
          required
          autofocus
        >
        <span class="form-hint" id="receipt_code_hint">12 characters — dashes or spaces are ignored automatically.</span>
        @error('code') <span class="form-error" id="receipt_code_error">{{ $message }}</span> @enderror
      </div>
      <button type="submit" class="btn btn-primary btn-block btn-lg" data-submit-btn data-loading-label="Checking Receipt...">Verify Receipt Code</button>
    </form>

    @if ($searched)
      <div class="receipt-result-wrap">
        @if ($result)
          <div class="alert alert-success" role="status">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <div class="alert-body"><strong>Confirmed:</strong> This anonymous ballot is recorded in the official election box.</div>
          </div>
          <div class="receipt-ticket receipt-ticket-flush">
            <dl class="meta-grid receipt-meta-grid">
              <div class="meta-item">
                <dt>Receipt Code</dt>
                <dd class="receipt-code tabular">{{ $result['receipt_code'] }}</dd>
              </div>
              <div class="meta-item">
                <dt>Election</dt>
                <dd>{{ $result['election_name'] }}</dd>
              </div>
              <div class="meta-item">
                <dt>Term</dt>
                <dd class="tabular">{{ $result['school_year'] }} · {{ $result['semester'] }} Sem</dd>
              </div>
              <div class="meta-item">
                <dt>Batch Window</dt>
                <dd class="tabular">{{ $result['batch_window'] }}</dd>
              </div>
              <div class="meta-item">
                <dt>Positions Recorded</dt>
                <dd class="tabular">{{ $result['positions_recorded'] }}</dd>
              </div>
              <div class="meta-item">
                <dt>Voter Identity Link</dt>
                <dd>None (Split-Ledger Sealed)</dd>
              </div>
            </dl>
          </div>
        @else
          <div class="alert alert-warning receipt-alert-flush" role="alert">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <div class="alert-body">No recorded ballot matched code <strong>{{ $code }}</strong>. Double-check the 12 characters on your saved or printed confirmation.</div>
          </div>
        @endif
      </div>
    @endif
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/auth.js') }}" defer></script>
@endpush
