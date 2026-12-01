(function () {
  'use strict';

  // 1. Mobile sidebar drawer
  var menuBtn = document.getElementById('mobileMenuBtn');
  var sidebar = document.getElementById('appSidebar');
  var backdrop = document.getElementById('sidebarBackdrop');

  function setDrawerOpen(open) {
    if (!sidebar || !backdrop) return;
    sidebar.classList.toggle('open', open);
    backdrop.classList.toggle('open', open);
    document.body.style.overflow = open ? 'hidden' : '';
    if (menuBtn) {
      menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
  }

  if (menuBtn) {
    menuBtn.addEventListener('click', function () {
      setDrawerOpen(!sidebar.classList.contains('open'));
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function () {
      setDrawerOpen(false);
    });
  }
  if (sidebar) {
    sidebar.querySelectorAll('a.nav-link').forEach(function (link) {
      link.addEventListener('click', function () {
        if (window.innerWidth <= 900) {
          setDrawerOpen(false);
        }
      });
    });
  }
  window.addEventListener('resize', function () {
    if (window.innerWidth > 900 && sidebar && sidebar.classList.contains('open')) {
      setDrawerOpen(false);
    }
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      setDrawerOpen(false);
    }
  });

  // 1b. Declarative form confirmation & select-all checkboxes (enables strict CSP script-src 'self')
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      var msg = form.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(msg)) {
        event.preventDefault();
      }
    });
  });

  document.querySelectorAll('input[data-select-all]').forEach(function (master) {
    var selector = master.getAttribute('data-select-all');
    if (!selector) return;
    master.addEventListener('change', function () {
      document.querySelectorAll(selector).forEach(function (cb) {
        cb.checked = master.checked;
      });
    });
  });

  // 1c. Admin Live Tally auto-refresh (strict CSP — no inline script)
  var tallyRoot = document.querySelector('[data-tally-live]');
  if (tallyRoot) {
    var endpoint = tallyRoot.getAttribute('data-tally-live');
    var autoBox = document.getElementById('autoRefresh');
    var refreshBtn = document.getElementById('refreshBtn');
    var lastSynced = document.getElementById('lastSynced');
    var tallyTimer = null;

    function refreshTally() {
      if (!endpoint) return;
      if (refreshBtn) {
        refreshBtn.disabled = true;
        refreshBtn.textContent = 'Refreshing...';
      }
      fetch(endpoint, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          if (!data || !data.success) return;
          var tv = document.getElementById('totalVotes');
          var vt = document.getElementById('voterTurnout');
          if (tv) tv.textContent = data.total_votes;
          if (vt) vt.textContent = data.voter_turnout + '%';
          if (lastSynced) lastSynced.textContent = 'Synced ' + new Date().toLocaleTimeString();
          (data.tally || []).forEach(function (pos) {
            (pos.candidates || []).forEach(function (c) {
              var v = document.getElementById('votes_' + c.candidate_id);
              var p = document.getElementById('pct_' + c.candidate_id);
              var b = document.getElementById('bar_' + c.candidate_id);
              if (v) v.textContent = c.vote_count + ' votes';
              if (p) p.textContent = c.percentage + '%';
              if (b) b.style.width = c.percentage + '%';
            });
          });
        })
        .catch(function () {})
        .finally(function () {
          if (refreshBtn) {
            refreshBtn.disabled = false;
            refreshBtn.textContent = 'Refresh Now';
          }
        });
    }

    function syncTallyTimer() {
      if (tallyTimer) clearInterval(tallyTimer);
      if (autoBox && autoBox.checked) {
        tallyTimer = setInterval(refreshTally, 10000);
      }
    }

    if (refreshBtn) refreshBtn.addEventListener('click', refreshTally);
    if (autoBox) autoBox.addEventListener('change', syncTallyTimer);
    syncTallyTimer();
  }

  // 2. Fallback image handling (avoids inline onerror attributes)
  document.querySelectorAll('img[data-fallback-src]').forEach(function (img) {
    img.addEventListener('error', function () {
      var fallback = img.getAttribute('data-fallback-src');
      if (fallback && img.getAttribute('src') !== fallback) {
        img.setAttribute('src', fallback);
      }
    });
  });

  // 3. Live countdown timers (Dashboard & Ballot)
  document.querySelectorAll('[data-countdown]').forEach(function (el) {
    var endMs = Date.parse(el.getAttribute('data-countdown') || '');
    if (isNaN(endMs)) return;

    var prefix = el.getAttribute('data-countdown-prefix') || 'Closes in ';
    var textTarget = el.querySelector('[data-countdown-text]') || el;

    function tick() {
      var diff = Math.max(0, Math.floor((endMs - Date.now()) / 1000));
      if (diff <= 0) {
        textTarget.textContent = 'Polling window has ended';
        return;
      }
      var d = Math.floor(diff / 86400);
      var h = Math.floor((diff % 86400) / 3600);
      var m = Math.floor((diff % 3600) / 60);
      var s = diff % 60;
      textTarget.textContent =
        prefix +
        (d > 0 ? d + 'd ' : '') +
        String(h).padStart(2, '0') + 'h ' +
        String(m).padStart(2, '0') + 'm ' +
        String(s).padStart(2, '0') + 's';
    }

    tick();
    window.setInterval(tick, 1000);
  });

  // 4. Expandable long candidate platforms (Ballot & Candidates Directory)
  document.querySelectorAll('[data-platform-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
      var container = btn.parentElement;
      var text = container ? container.querySelector('[data-platform-text]') : null;
      if (!text) return;
      var expanded = btn.getAttribute('aria-expanded') === 'true';
      text.classList.toggle('is-clamped', expanded);
      btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      btn.textContent = expanded ? 'Read more' : 'Show less';
    });
  });

  // 5. Print & One-click Copy Receipt Code
  document.querySelectorAll('[data-print-btn]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      window.print();
    });
  });

  document.querySelectorAll('[data-copy-code]').forEach(function (btn) {
    var code = btn.getAttribute('data-copy-code') || '';
    var label = btn.querySelector('[data-copy-label]');
    var statusRegion = btn.closest('.receipt-ticket')
      ? btn.closest('.receipt-ticket').querySelector('[data-copy-status]')
      : null;

    function markCopied() {
      if (label) label.textContent = 'Copied!';
      btn.classList.add('is-copied');
      if (statusRegion) statusRegion.textContent = 'Confirmation code copied to clipboard.';
      window.setTimeout(function () {
        if (label) label.textContent = 'Copy Code';
        btn.classList.remove('is-copied');
      }, 2200);
    }

    btn.addEventListener('click', function () {
      if (!code) return;
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(code).then(markCopied).catch(function () {
          fallbackCopy(code, markCopied);
        });
      } else {
        fallbackCopy(code, markCopied);
      }
    });
  });

  function fallbackCopy(text, onSuccess) {
    var area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    try {
      document.execCommand('copy');
      onSuccess();
    } catch (e) {}
    document.body.removeChild(area);
  }

  // 6. Candidates Directory Filter Tabs (My Eligible Races vs All Campus Candidates)
  var candFilter = document.querySelector('[data-cand-filter]');
  if (candFilter) {
    var filterTabs = candFilter.querySelectorAll('[data-filter-mode]');
    var sections = document.querySelectorAll('[data-race-section]');
    var emptyNotice = document.querySelector('[data-cand-empty]');

    function applyCandidateFilter(mode) {
      var visibleTotal = 0;
      filterTabs.forEach(function (tab) {
        var active = tab.getAttribute('data-filter-mode') === mode;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      sections.forEach(function (section) {
        var cards = section.querySelectorAll('[data-cand-card]');
        var visibleInSection = 0;
        cards.forEach(function (card) {
          var isEligible = card.getAttribute('data-eligible') === '1';
          var show = mode === 'all' || isEligible;
          card.classList.toggle('is-hidden', !show);
          if (show) visibleInSection++;
        });

        section.classList.toggle('is-hidden', visibleInSection === 0);
        var countBadge = section.querySelector('[data-race-count]');
        if (countBadge) {
          countBadge.textContent = visibleInSection + ' candidate(s)';
        }
        visibleTotal += visibleInSection;
      });

      if (emptyNotice) {
        emptyNotice.classList.toggle('is-hidden', visibleTotal > 0);
      }
    }

    filterTabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        applyCandidateFilter(tab.getAttribute('data-filter-mode') || 'eligible');
      });
    });

    applyCandidateFilter('eligible');
  }

  // 7. Step-by-Step Official Ballot Wizard (Progressive Enhancement)
  var wizardForm = document.querySelector('[data-ballot-wizard]');
  if (wizardForm) {
    var raceSteps = Array.prototype.slice.call(wizardForm.querySelectorAll('fieldset[data-wizard-step]'));
    var reviewStep = wizardForm.querySelector('[data-wizard-review]');
    var allSteps = reviewStep ? raceSteps.concat([reviewStep]) : raceSteps;
    var pills = Array.prototype.slice.call(wizardForm.querySelectorAll('[data-wizard-jump]'));
    var stepLabel = wizardForm.querySelector('[data-wizard-step-label]');
    var countLabel = wizardForm.querySelector('[data-wizard-count-label]');
    var progressBar = wizardForm.querySelector('[data-wizard-progress]');
    var reviewCountBadge = wizardForm.querySelector('[data-wizard-review-count]');
    var reviewSummary = wizardForm.querySelector('[data-wizard-summary]');
    var emptyGuard = wizardForm.querySelector('[data-wizard-empty-guard]');
    var submitBtn = wizardForm.querySelector('[data-wizard-submit]');

    var totalRaces = raceSteps.length;
    var totalSteps = allSteps.length;
    var currentIndex = 0;
    var visitedSteps = {};

    if (submitBtn) {
      submitBtn.setAttribute('data-default-label', submitBtn.textContent.trim());
    }

    function getSelectedRadio(stepEl) {
      return stepEl.querySelector('input[type="radio"]:checked');
    }

    function countSelectedRaces() {
      var selected = 0;
      raceSteps.forEach(function (step) {
        if (getSelectedRadio(step)) selected++;
      });
      return selected;
    }

    function updateClearButtons() {
      raceSteps.forEach(function (step, idx) {
        var clearBtn = step.querySelector('[data-clear-step]');
        if (!clearBtn) return;
        clearBtn.classList.toggle('is-hidden', !getSelectedRadio(step));
        var pill = pills[idx];
        if (pill) {
          var hasPick = !!getSelectedRadio(step);
          pill.classList.toggle('is-selected', hasPick);
          pill.classList.toggle('is-skipped', !hasPick && !!visitedSteps[idx] && idx !== currentIndex);
        }
      });
    }

    function renderReviewSummary() {
      if (!reviewSummary) return;
      var selectedCount = countSelectedRaces();
      reviewSummary.innerHTML = '';

      raceSteps.forEach(function (step, idx) {
        var raceName = step.getAttribute('data-race-name') || ('Race ' + (idx + 1));
        var picked = getSelectedRadio(step);

        var row = document.createElement('div');
        row.className = 'wizard-review-row';

        var meta = document.createElement('div');
        meta.className = 'wizard-review-meta';

        var raceEl = document.createElement('div');
        raceEl.className = 'wizard-review-race';
        raceEl.textContent = raceName;
        meta.appendChild(raceEl);

        var pickEl = document.createElement('div');
        pickEl.className = 'wizard-review-pick';
        if (picked) {
          var candName = picked.getAttribute('data-candidate-name') || 'Selected Candidate';
          var partyName = picked.getAttribute('data-party-name') || 'Independent';
          pickEl.textContent = candName + ' (' + partyName + ')';
        } else {
          var badge = document.createElement('span');
          badge.className = 'badge badge-pending wizard-abstain-badge';
          badge.textContent = 'Abstained';
          pickEl.appendChild(badge);
        }
        meta.appendChild(pickEl);

        var editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn btn-secondary btn-sm';
        editBtn.textContent = 'Edit';
        editBtn.addEventListener('click', function () {
          showStep(idx, true);
        });

        row.appendChild(meta);
        row.appendChild(editBtn);
        reviewSummary.appendChild(row);
      });

      if (reviewCountBadge) {
        reviewCountBadge.textContent = selectedCount + ' of ' + totalRaces + ' selected';
      }
      if (emptyGuard) {
        emptyGuard.classList.toggle('is-hidden', selectedCount > 0);
      }
      if (submitBtn) {
        submitBtn.disabled = selectedCount === 0;
      }
    }

    function updateHeader() {
      var selectedCount = countSelectedRaces();
      var isReview = currentIndex === totalRaces;
      var currentName = isReview
        ? 'Review & Cast'
        : (raceSteps[currentIndex].getAttribute('data-race-name') || '');

      if (stepLabel) {
        stepLabel.textContent = 'Step ' + (currentIndex + 1) + ' of ' + totalSteps + ' · ' + currentName;
      }
      if (countLabel) {
        countLabel.textContent = selectedCount + ' of ' + totalRaces + ' selected';
      }
      if (progressBar) {
        var pct = totalSteps > 1 ? Math.round(((currentIndex + 1) / totalSteps) * 100) : 100;
        progressBar.style.width = pct + '%';
      }

      pills.forEach(function (pill, idx) {
        var isCurrent = idx === currentIndex;
        pill.classList.toggle('is-current', isCurrent);
        pill.setAttribute('aria-current', isCurrent ? 'step' : 'false');
      });

      updateClearButtons();
      if (isReview) {
        renderReviewSummary();
      }
    }

    function showStep(index, shouldScroll) {
      if (index < 0 || index >= totalSteps) return;
      visitedSteps[currentIndex] = true;
      currentIndex = index;

      allSteps.forEach(function (step, idx) {
        step.classList.toggle('is-hidden', idx !== currentIndex);
      });

      updateHeader();

      if (shouldScroll) {
        var header = wizardForm.querySelector('.wizard-header');
        if (header && typeof header.scrollIntoView === 'function') {
          header.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }
    }

    wizardForm.addEventListener('change', function () {
      updateHeader();
    });

    wizardForm.querySelectorAll('[data-wizard-next]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        showStep(currentIndex + 1, true);
      });
    });

    wizardForm.querySelectorAll('[data-wizard-prev]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        showStep(currentIndex - 1, true);
      });
    });

    wizardForm.querySelectorAll('[data-wizard-skip]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var step = raceSteps[currentIndex];
        if (step) {
          step.querySelectorAll('input[type="radio"]:checked').forEach(function (r) {
            r.checked = false;
          });
        }
        showStep(currentIndex + 1, true);
      });
    });

    wizardForm.querySelectorAll('[data-clear-step]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var idx = parseInt(btn.getAttribute('data-clear-step') || '-1', 10);
        var step = raceSteps[idx];
        if (!step) return;
        step.querySelectorAll('input[type="radio"]:checked').forEach(function (r) {
          r.checked = false;
        });
        updateHeader();
      });
    });

    pills.forEach(function (pill) {
      pill.addEventListener('click', function () {
        var idx = parseInt(pill.getAttribute('data-wizard-jump') || '0', 10);
        showStep(idx, true);
      });
    });

    wizardForm.addEventListener('submit', function (event) {
      if (countSelectedRaces() === 0) {
        event.preventDefault();
        showStep(totalRaces, true);
        return;
      }
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.setAttribute('aria-busy', 'true');
        submitBtn.textContent = submitBtn.getAttribute('data-loading-label') || 'Casting Ballot...';
      }
    });

    window.addEventListener('pageshow', function () {
      if (submitBtn) {
        submitBtn.disabled = countSelectedRaces() === 0;
        submitBtn.removeAttribute('aria-busy');
        var def = submitBtn.getAttribute('data-default-label');
        if (def) submitBtn.textContent = def;
      }
    });

    showStep(0, false);
  }
})();
