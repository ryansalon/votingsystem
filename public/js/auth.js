(function () {
  'use strict';

  function setPasswordVisibility(btn, show) {
    var targetId = btn.getAttribute('data-toggle-pw');
    var input = targetId ? document.getElementById(targetId) : null;
    if (!input) return;

    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');

    var eye = btn.querySelector('.icon-eye');
    var eyeOff = btn.querySelector('.icon-eye-off');
    if (eye && eyeOff) {
      eye.classList.toggle('is-hidden', show);
      eyeOff.classList.toggle('is-hidden', !show);
    }
  }

  document.querySelectorAll('[data-toggle-pw]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var targetId = btn.getAttribute('data-toggle-pw');
      var input = targetId ? document.getElementById(targetId) : null;
      if (!input) return;
      setPasswordVisibility(btn, input.type === 'password');
    });
  });

  document.querySelectorAll('[data-caps-hint]').forEach(function (hint) {
    var targetId = hint.getAttribute('data-caps-hint');
    var input = targetId ? document.getElementById(targetId) : null;
    if (!input) return;

    function updateCaps(event) {
      if (typeof event.getModifierState !== 'function') return;
      hint.classList.toggle('is-hidden', !event.getModifierState('CapsLock'));
    }

    input.addEventListener('keydown', updateCaps);
    input.addEventListener('keyup', updateCaps);
    input.addEventListener('blur', function () {
      hint.classList.add('is-hidden');
    });
  });

  // Live password length feedback on registration
  document.querySelectorAll('[data-pw-strength]').forEach(function (hint) {
    var targetId = hint.getAttribute('data-pw-strength');
    var input = targetId ? document.getElementById(targetId) : null;
    if (!input) return;

    function updateStrength() {
      var len = input.value.length;
      hint.classList.remove('pw-check-ok', 'pw-check-warn');
      if (len === 0) {
        hint.textContent = 'Minimum 8 characters.';
      } else if (len < 8) {
        hint.textContent = (8 - len) + ' more character(s) needed (minimum 8).';
        hint.classList.add('pw-check-warn');
      } else {
        hint.textContent = 'Password length looks good (' + len + ' characters).';
        hint.classList.add('pw-check-ok');
      }
    }

    input.addEventListener('input', updateStrength);
  });

  // Live password confirmation match feedback on registration
  document.querySelectorAll('[data-pw-match]').forEach(function (hint) {
    var parts = (hint.getAttribute('data-pw-match') || '').split('|');
    var pw = parts[0] ? document.getElementById(parts[0]) : null;
    var confirm = parts[1] ? document.getElementById(parts[1]) : null;
    if (!pw || !confirm) return;

    function updateMatch() {
      hint.classList.remove('pw-check-ok', 'pw-check-warn');
      if (confirm.value.length === 0) {
        hint.textContent = 'Re-enter your password to confirm.';
      } else if (pw.value === confirm.value) {
        hint.textContent = 'Passwords match.';
        hint.classList.add('pw-check-ok');
      } else {
        hint.textContent = 'Passwords do not match yet.';
        hint.classList.add('pw-check-warn');
      }
    }

    pw.addEventListener('input', updateMatch);
    confirm.addEventListener('input', updateMatch);
  });

  document.querySelectorAll('[data-auth-form]').forEach(function (form) {
    var submitBtn = form.querySelector('[data-submit-btn]');
    if (!submitBtn) return;

    submitBtn.setAttribute('data-default-label', submitBtn.textContent.trim());

    form.addEventListener('submit', function () {
      if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
        return;
      }
      submitBtn.disabled = true;
      submitBtn.setAttribute('aria-busy', 'true');
      var loadingLabel = submitBtn.getAttribute('data-loading-label') || 'Signing in...';
      submitBtn.textContent = loadingLabel;
    });
  });

  // Shared lab PC & bfcache protection: restore button state and re-mask passwords on Back navigation
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('[data-submit-btn]').forEach(function (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.removeAttribute('aria-busy');
      var defaultLabel = submitBtn.getAttribute('data-default-label');
      if (defaultLabel) {
        submitBtn.textContent = defaultLabel;
      }
    });

    document.querySelectorAll('[data-toggle-pw]').forEach(function (btn) {
      setPasswordVisibility(btn, false);
    });
  });

  var alertBox = document.querySelector('[data-autofocus-alert]');
  if (alertBox) {
    alertBox.focus();
  }
})();
