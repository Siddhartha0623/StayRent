/* ============================================================
   StayRent Service Provider Portal - Application Script
   Vanilla JS only. Conventions: var + function(), no frameworks.
   ============================================================ */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  var SVC = window.SVC = window.SVC || {};
  SVC.user = window.SVC_USER || null;
  SVC.provider = window.SVC_PROVIDER || null;
  SVC.mapKey = window.SVC_MAP_KEY || '';

  /* ─────────────── tiny utils ─────────────── */
  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function money(n) {
    return '\u20B9' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function pad(n) { return (n < 10 ? '0' : '') + n; }

  function fmtDate(dt) {
    if (!dt) return '—';
    var d = new Date(dt.replace(' ', 'T'));
    if (isNaN(d.getTime())) return dt;
    return d.getDate() + ' ' + ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][d.getMonth()] + ' ' + d.getFullYear();
  }

  function fmtTime(dt) {
    if (!dt) return '—';
    var d = new Date(dt.replace(' ', 'T'));
    if (isNaN(d.getTime())) return dt;
    var h = d.getHours(); return pad(h % 12 || 12) + ':' + pad(d.getMinutes()) + ' ' + (h < 12 ? 'AM' : 'PM');
  }

  function timeAgo(dt) {
    if (!dt) return '';
    var d = new Date(dt.replace(' ', 'T'));
    var s = Math.floor((Date.now() - d.getTime()) / 1000);
    if (isNaN(s) || s < 0) s = 0;
    if (s < 60) return 'just now';
    var m = Math.floor(s / 60); if (m < 60) return m + 'm ago';
    var h = Math.floor(m / 60); if (h < 24) return h + 'h ago';
    var days = Math.floor(h / 24); if (days < 7) return days + 'd ago';
    return fmtDate(dt);
  }

  function starsHtml(rating) {
    var r = Math.round(Number(rating) || 0);
    var out = '';
    for (var i = 1; i <= 5; i++) {
      out += '<i class="fa-solid fa-star' + (i <= r ? '' : ' off') + '"></i>';
    }
    return out;
  }

  function statusBadge(status) {
    var labels = { pending: 'Pending', accepted: 'Accepted', in_progress: 'In Progress', completed: 'Completed', cancelled: 'Cancelled' };
    return '<span class="badge badge-' + esc(status) + '">' + (labels[status] || esc(status)) + '</span>';
  }

  function emptyState(icon, title, sub) {
    return '<div class="empty-state"><i class="fa-solid ' + icon + '"></i><h4>' + esc(title) + '</h4><p>' + esc(sub || '') + '</p></div>';
  }

  function skeletonRows(n) {
    var out = '<div class="loading-row">';
    for (var i = 0; i < n; i++) out += '<div class="skeleton"></div>';
    return out + '</div>';
  }

  /* ─────────────── toasts ─────────────── */
  function toast(msg, type) {
    type = type || 'info';
    var icons = { success: 'fa-circle-check', error: 'fa-circle-exclamation', info: 'fa-circle-info' };
    var box = $('#toasts');
    if (!box) return;
    var el = document.createElement('div');
    el.className = 'toast toast-' + type;
    var span = document.createElement('span');
    span.textContent = msg;
    var ic = document.createElement('i');
    ic.className = 'fa-solid ' + (icons[type] || icons.info);
    el.appendChild(ic);
    el.appendChild(span);
    box.appendChild(el);
    requestAnimationFrame(function () { el.classList.add('show'); });
    setTimeout(function () {
      el.classList.remove('show');
      setTimeout(function () { el.remove(); }, 350);
    }, 3600);
  }
  SVC.toast = toast;

  /* ─────────────── API helper ─────────────── */
  function api(path, opts) {
    opts = opts || {};
    opts.method = opts.method || 'GET';
    opts.headers = opts.headers || {};
    opts.headers['Accept'] = 'application/json';
    if (opts.body && !(opts.body instanceof FormData)) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    opts.credentials = 'same-origin';
    return fetch(path, opts).then(function (resp) {
      if (resp.status === 401) {
        window.location.href = '/services/auth/login.php?timeout=1';
        throw new Error('Unauthorized');
      }
      return resp.json();
    }).then(function (data) {
      if (!data.success) {
        var err = new Error(data.message || 'Something went wrong');
        err.errors = data.errors || null;
        throw err;
      }
      return data;
    });
  }
  SVC.api = api;

  /* ─────────────── ripple buttons ─────────────── */
  function bindRipple() {
    $$('.btn').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        var rect = btn.getBoundingClientRect();
        var ripple = document.createElement('span');
        ripple.className = 'ripple';
        ripple.style.width = ripple.style.height = Math.max(rect.width, rect.height) + 'px';
        ripple.style.left = (e.clientX - rect.left - ripple.offsetWidth / 2) + 'px';
        ripple.style.top = (e.clientY - rect.top - ripple.offsetHeight / 2) + 'px';
        btn.appendChild(ripple);
        setTimeout(function () { ripple.remove(); }, 650);
      });
    });
  }

  /* ─────────────── shell: sidebar + menus ─────────────── */
  function initShell() {
    var sidebar = $('#sidebar');
    var scrim = $('#sidebarScrim');
    var hamburger = $('#hamburger');
    var menuBtn = $('#tbMenuBtn');
    var menu = $('#tbMenu');

    if (hamburger && sidebar && scrim) {
      hamburger.addEventListener('click', function () {
        sidebar.classList.toggle('open');
        scrim.classList.toggle('show');
      });
      scrim.addEventListener('click', function () {
        sidebar.classList.remove('open');
        scrim.classList.remove('show');
      });
    }

    if (menuBtn && menu) {
      menuBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        menu.classList.toggle('open');
      });
      document.addEventListener('click', function () {
        if (menu.classList.contains('open')) menu.classList.remove('open');
      });
    }

    // Logout
    var logoutLink = $('[data-logout]');
    if (logoutLink) {
      logoutLink.addEventListener('click', function (e) {
        e.preventDefault();
        api('/services/api/logout.php', { method: 'POST', body: {} })
          .then(function () { window.location.href = '/services/auth/login.php?logged_out=1'; })
          .catch(function () { window.location.href = '/services/auth/login.php?logged_out=1'; });
      });
    }

    // Availability toggle
    var avToggle = $('#availabilityToggle');
    if (avToggle) {
      avToggle.addEventListener('change', function () {
        var target = avToggle.checked;
        api('/services/api/profile/toggle.php', { method: 'POST', body: { available: target } })
          .then(function () {
            toast(target ? 'You are now online.' : 'You are now offline.', target ? 'success' : 'info');
            var badge = $('.provider-mini .pm-status');
            if (badge) {
              badge.className = 'pm-status badge ' + (target ? 'badge-verified' : 'badge-pending');
              badge.textContent = target ? 'Online' : 'Offline';
            }
            SVC.provider.is_available = target;
          })
          .catch(function () { avToggle.checked = !target; });
      });
    }
  }

  /* ═══════════════ LOGIN ═══════════════ */
  function initLogin() {
    var form = $('#loginForm');
    if (!form) return;
    var btn = $('#loginBtn');
    var label = $('.btn-label', btn);
    var spinner = $('.spinner', btn);
    var errorBox = $('#errorBox');
    var errorText = $('#errorText');

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var email = $('#email').value.trim();
      var password = $('#password').value;
      if (!email || !password) {
        showError('Please enter email and password.');
        return;
      }
      setLoading(true);
      api('/services/api/login.php', {
        method: 'POST',
        body: { email: email, password: password }
      }).then(function (data) {
        toast(data.message || 'Welcome!', 'success');
        window.location.href = data.data.redirect || '/service/dashboard';
      }).catch(function (err) {
        setLoading(false);
        showError(err.message || 'Login failed.');
      });
    });

    function showError(msg) {
      errorText.textContent = msg;
      errorBox.classList.add('show');
    }

    function setLoading(on) {
      btn.disabled = on;
      label.style.display = on ? 'none' : '';
      spinner.style.display = on ? '' : 'none';
    }
  }

  /* ═══════════════ JOB RENDERING ═══════════════ */
  function jobRow(job, mode) {
    var actions = '';
    var distance = '';
    if (job.distance_km !== null && job.distance_km !== undefined) {
      distance = '<span><i class="fa-solid fa-location-crosshairs"></i> ' + esc(job.distance_km) + ' km away</span>';
    }
    var meta =
      '<span><i class="fa-solid fa-user"></i> ' + esc(job.student || 'Customer') + '</span>' +
      (job.student_phone ? '<span><i class="fa-solid fa-phone"></i> ' + esc(job.student_phone) + '</span>' : '') +
      (job.address ? '<span><i class="fa-solid fa-location-dot"></i> ' + esc(job.address) + '</span>' : '') +
      (job.scheduled_date ? '<span><i class="fa-solid fa-calendar-day"></i> ' + esc(fmtDate(job.scheduled_date)) + (job.scheduled_time ? ' at ' + esc(job.scheduled_time) : '') + '</span>' : '') +
      distance;

    if (mode === 'nearby') {
      actions =
        '<button class="btn btn-success btn-sm" data-accept="' + job.id + '"><i class="fa-solid fa-check"></i> Accept</button>' +
        '<button class="btn btn-danger btn-sm" data-reject="' + job.id + '"><i class="fa-solid fa-xmark"></i> Reject</button>';
    } else {
      var status = job.status;
      if (status === 'accepted') {
        actions =
          '<button class="btn btn-primary btn-sm" data-status="in_progress" data-id="' + job.id + '"><i class="fa-solid fa-play"></i> Start</button>' +
          '<button class="btn btn-success btn-sm" data-status="completed" data-id="' + job.id + '"><i class="fa-solid fa-check"></i> Complete</button>' +
          '<button class="btn btn-danger btn-sm" data-status="cancelled" data-id="' + job.id + '"><i class="fa-solid fa-ban"></i> Cancel</button>';
      } else if (status === 'in_progress') {
        actions =
          '<button class="btn btn-success btn-sm" data-status="completed" data-id="' + job.id + '"><i class="fa-solid fa-check"></i> Mark Complete</button>' +
          '<button class="btn btn-danger btn-sm" data-status="cancelled" data-id="' + job.id + '"><i class="fa-solid fa-ban"></i> Cancel</button>';
      }
    }

    return (
      '<div class="row-card fade-up" data-job="' + job.id + '">' +
        '<div class="row-ic"><i class="fa-solid ' + esc(job.category_icon || 'fa-wrench') + '"></i></div>' +
        '<div class="row-body">' +
          '<div class="job-title-row"><div class="row-title">' + esc(job.title) + '</div>' +
            (mode !== 'nearby' ? statusBadge(job.status) : '') +
          '</div>' +
          '<div class="row-meta">' + meta + '</div>' +
          (job.cancellation_reason ? '<div class="row-meta" style="color:#FFB4B4; margin-top:6px;"><i class="fa-solid fa-circle-info"></i> ' + esc(job.cancellation_reason) + '</div>' : '') +
        '</div>' +
        '<div class="row-price">' + money(job.amount) + '<small>' + (mode === 'nearby' ? 'est. charge' : esc(job.category)) + '</small></div>' +
        '<div class="row-actions">' + actions + '</div>' +
      '</div>'
    );
  }

  function renderJobs(container, jobs, mode) {
    if (!container) return;
    if (!jobs.length) {
      container.innerHTML = emptyState(
        mode === 'nearby' ? 'fa-inbox' : 'fa-briefcase',
        mode === 'nearby' ? 'No open requests' : 'No jobs found',
        mode === 'nearby' ? 'New requests in your category will appear here when customers raise them.' : 'Jobs you accept will show up here.'
      );
      return;
    }
    container.innerHTML = jobs.map(function (j) { return jobRow(j, mode); }).join('');
  }

  function bindJobActions(scope) {
    $$('[data-accept]', scope).forEach(function (btn) {
      btn.addEventListener('click', function () { jobAction('accept', btn.getAttribute('data-accept'), null); });
    });
    $$('[data-reject]', scope).forEach(function (btn) {
      btn.addEventListener('click', function () { jobAction('reject', btn.getAttribute('data-reject'), null); });
    });
    $$('[data-status]', scope).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var status = btn.getAttribute('data-status');
        var id = btn.getAttribute('data-id');
        if (status === 'cancelled') {
          var reason = window.prompt('Reason for cancellation:');
          if (reason === null) return;
          if (!reason.trim()) { toast('Cancellation reason is required.', 'error'); return; }
          jobAction('status', id, { status: status, reason: reason.trim() });
        } else {
          jobAction('status', id, { status: status });
        }
      });
    });
  }

  function jobAction(type, id, extra) {
    var url = type === 'accept' ? '/services/api/jobs/accept.php'
            : type === 'reject' ? '/services/api/jobs/reject.php'
            : '/services/api/jobs/status.php';
    var body = { request_id: id };
    if (extra) { for (var k in extra) { body[k] = extra[k]; } }
    api(url, { method: 'POST', body: body })
      .then(function () {
        toast(type === 'accept' ? 'Request accepted.' : type === 'reject' ? 'Request declined.' : 'Job updated.', 'success');
        // Refresh current page data
        var page = getPage();
        if (page === 'dashboard') { loadDashboard(); }
        else if (page === 'jobs') { loadCurrentJobsTab(); }
        else if (page === 'map') { loadMap(); }
      })
      .catch(function (err) { toast(err.message || 'Action failed.', 'error'); });
  }

  function getPage() {
    var content = $('.content');
    return content ? content.getAttribute('data-page') : '';
  }

  /* ═══════════════ DASHBOARD ═══════════════ */
  function initDashboard() {
    loadDashboard();
  }

  function loadDashboard() {
    api('/services/api/dashboard.php').then(function (res) {
      var d = res.data;
      var s = d.stats;

      setText('#statToday', money(s.today_earnings));
      setText('#statMonth', 'This month: ' + money(s.month_earnings));
      setText('#statActive', s.active_jobs);
      setText('#statCompleted', s.completed_jobs + ' completed');
      setText('#statPending', s.pending_requests);
      setText('#statCancelled', s.cancelled_jobs + ' cancelled');
      setText('#statRating', Number(d.profile.rating || 0).toFixed(1));
      setText('#statReviews', d.profile.total_reviews + ' reviews');

      var recent = $('#recentList');
      if (recent) {
        if (!d.recent.length) {
          recent.innerHTML = emptyState('fa-briefcase', 'No jobs yet', 'Accept a nearby request to get started.');
        } else {
          recent.innerHTML = d.recent.map(function (j) { return jobRow(j, 'mine'); }).join('');
          bindJobActions(recent);
        }
      }

      var nearby = $('#nearbyList');
      if (nearby) {
        if (!d.nearby.length) {
          nearby.innerHTML = emptyState('fa-inbox', 'No new requests', 'We will notify you when a request in your area comes in.');
        } else {
          nearby.innerHTML = d.nearby.map(function (j) { return jobRow(j, 'nearby'); }).join('');
          bindJobActions(nearby);
        }
      }

      updateNotifBadge(s.unread);
    }).catch(function (err) {
      $('#statsGrid').insertAdjacentHTML('afterend', '<div class="card"><p class="empty-state">' + esc(err.message) + '</p></div>');
    });
  }

  function setText(sel, txt) {
    var el = $(sel);
    if (el) el.textContent = txt;
  }

  function updateNotifBadge(n) {
    var dot = $('#tbNotifDot');
    if (!dot) return;
    dot.textContent = n;
    dot.classList.toggle('has', n > 0);
    var navBadge = $('.sidebar-nav a[href="/services/notifications.php"] .nav-badge');
    if (navBadge) {
      if (n > 0) { navBadge.textContent = n; navBadge.style.display = ''; }
      else { navBadge.style.display = 'none'; }
    }
  }

  /* ═══════════════ JOBS PAGE ═══════════════ */
  function initJobs() {
    var nearbyPanel = $('#jobsNearbyPanel');
    var minePanel = $('#jobsMinePanel');

    // Tab switching
    $$('[data-jobs-tab]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        $$('[data-jobs-tab]').forEach(function (b) { b.classList.remove('active'); });
        btn.classList.add('active');
        var tab = btn.getAttribute('data-jobs-tab');
        if (nearbyPanel) nearbyPanel.hidden = tab !== 'nearby';
        if (minePanel) minePanel.hidden = tab !== 'mine';
        if (tab === 'nearby' && nearbyPanel && !nearbyPanel.getAttribute('data-loaded')) loadNearby();
        if (tab === 'mine' && minePanel && !minePanel.getAttribute('data-loaded')) loadMyJobs('all');
      });
    });

    // Status filter tabs
    var mineTabs = $('#mineStatusTabs');
    if (mineTabs) {
      $$('[data-status]', mineTabs).forEach(function (btn) {
        btn.addEventListener('click', function () {
          $$('[data-status]', mineTabs).forEach(function (b) { b.classList.remove('active'); });
          btn.classList.add('active');
          loadMyJobs(btn.getAttribute('data-status'));
        });
      });
    }

    if (nearbyPanel && !nearbyPanel.hidden) loadNearby();
    if (minePanel && !minePanel.hidden) loadMyJobs('all');
  }

  function loadCurrentJobsTab() {
    var tab = $('[data-jobs-tab].active');
    var name = tab ? tab.getAttribute('data-jobs-tab') : 'nearby';
    if (name === 'nearby') { loadNearby(); }
    else {
      var active = $('#mineStatusTabs [data-status].active');
      loadMyJobs(active ? active.getAttribute('data-status') : 'all');
    }
  }

  function loadNearby() {
    var list = $('#nearbyJobsList');
    var count = $('#nearbyCount');
    if (!list) return;
    list.innerHTML = skeletonRows(3);
    api('/services/api/jobs/nearby.php').then(function (res) {
      var jobs = res.data.requests;
      var panel = $('#jobsNearbyPanel');
      if (panel) panel.setAttribute('data-loaded', '1');
      if (count) count.textContent = jobs.length + ' open';
      renderJobs(list, jobs, 'nearby');
      bindJobActions(list);
    }).catch(function (err) { list.innerHTML = emptyState('fa-circle-exclamation', 'Could not load requests', err.message); });
  }

  function loadMyJobs(status) {
    var list = $('#myJobsList');
    if (!list) return;
    list.innerHTML = skeletonRows(3);
    api('/services/api/jobs/mine.php?status=' + encodeURIComponent(status)).then(function (res) {
      var panel = $('#jobsMinePanel');
      if (panel) panel.setAttribute('data-loaded', '1');
      renderJobs(list, res.data.requests, 'mine');
      bindJobActions(list);
    }).catch(function (err) { list.innerHTML = emptyState('fa-circle-exclamation', 'Could not load jobs', err.message); });
  }

  /* ═══════════════ MAP PAGE ═══════════════ */
  function initMap() {
    loadMap();
  }

  function loadMap() {
    var list = $('#mapJobsList');
    var count = $('#mapCount');
    if (list) list.innerHTML = skeletonRows(2);

    api('/services/api/jobs/nearby.php').then(function (res) {
      var jobs = res.data.requests;
      if (count) count.textContent = jobs.length + ' request' + (jobs.length === 1 ? '' : 's');

      if (list) {
        renderJobs(list, jobs, 'nearby');
        bindJobActions(list);
        // Add "view on map" buttons
        $$('[data-job]', list).forEach(function (row) {
          var id = row.getAttribute('data-job');
          var viewBtn = document.createElement('button');
          viewBtn.className = 'btn btn-sm btn-ghost';
          viewBtn.innerHTML = '<i class="fa-solid fa-map-location-dot"></i> View on map';
          viewBtn.addEventListener('click', function () {
            var job = null;
            for (var i = 0; i < jobs.length; i++) { if (jobs[i].id === parseInt(id, 10)) { job = jobs[i]; break; } }
            if (job && job.latitude && job.longitude) renderMap(job.latitude, job.longitude, job.title);
            else toast('No location for this request.', 'error');
            $('.map-wrap').scrollIntoView({ behavior: 'smooth', block: 'start' });
          });
          var actions = $('.row-actions', row);
          actions.appendChild(viewBtn);
        });
      }

      renderMapForProvider(jobs);
    }).catch(function (err) {
      if (list) list.innerHTML = emptyState('fa-circle-exclamation', 'Could not load requests', err.message);
    });
  }

  function renderMapForProvider(jobs) {
    var p = SVC.provider;
    if (p && p.latitude && p.longitude) {
      renderMap(p.latitude, p.longitude, 'My location');
    } else {
      var fb = $('#mapFallback');
      var text = $('#mapFallbackText');
      if (fb) fb.style.display = 'flex';
      if (text) text.textContent = 'Set your service location (lat, lng) on the profile page to enable the map.';
      var iframe = $('#svcMap');
      if (iframe) iframe.style.display = 'none';
      if (jobs.length) {
        // Still render map centered on first job if we have no provider location
        var first = null;
        for (var i = 0; i < jobs.length; i++) { if (jobs[i].latitude && jobs[i].longitude) { first = jobs[i]; break; } }
        if (first) renderMap(first.latitude, first.longitude, 'Requests near you');
      }
    }
  }

  function renderMap(lat, lng, label) {
    var iframe = $('#svcMap');
    var fb = $('#mapFallback');
    if (!iframe) return;
    var src;
    if (SVC.mapKey) {
      src = 'https://www.google.com/maps/embed/v1/view?key=' + encodeURIComponent(SVC.mapKey) +
            '&center=' + lat + ',' + lng + '&zoom=13&maptype=roadmap' +
            '&markers=color:red|label:P|' + lat + ',' + lng;
    } else {
      var q = lat + ',' + lng;
      if (label) q = encodeURIComponent(label) + '&location=' + lat + ',' + lng;
      src = 'https://maps.google.com/maps?q=' + q + '&z=13&output=embed';
    }
    iframe.src = src;
    iframe.style.display = '';
    if (fb) fb.style.display = 'none';
  }

  /* ═══════════════ WALLET PAGE ═══════════════ */
  function initWallet() {
    var scrollBtn = $('#scrollToWithdraw');
    if (scrollBtn) {
      scrollBtn.addEventListener('click', function () {
        var amountEl = $('#wdAmount');
        var f = amountEl ? amountEl.closest('.card') : null;
        if (f) f.scrollIntoView({ behavior: 'smooth', block: 'center' });
      });
    }
    var submit = $('#wdSubmit');
    if (submit) submit.addEventListener('click', submitWithdraw);
    loadWallet();
  }

  function loadWallet() {
    api('/services/api/wallet/overview.php').then(function (res) {
      var w = res.data;
      setText('#walletBalance', money(w.balance));
      setText('#wTotalEarned', money(w.total_earned));
      setText('#wTotalWithdrawn', money(w.total_withdrawn));
      setText('#wPending', money(w.pending));

      var tl = $('#walletTimeline');
      if (!tl) return;
      if (!w.transactions.length) {
        tl.innerHTML = emptyState('fa-clock-rotate-left', 'No transactions yet', 'Completed jobs will add earnings here.');
        return;
      }
      var out = '';
      w.transactions.forEach(function (t) {
        var isIn = t.kind === 'earning';
        var cls = isIn ? 'done' : (t.status === 'rejected' ? 'fail' : '');
        var badge = '';
        if (!isIn) {
          var statusCls = t.status === 'processed' ? 'badge-verified' : (t.status === 'rejected' ? 'badge-cancelled' : 'badge-pending');
          badge = ' <span class="badge ' + statusCls + '">' + esc(t.status) + '</span>';
        }
        out +=
          '<div class="tl-item ' + cls + '">' +
            '<div class="tl-title">' + esc(t.title) + badge + '</div>' +
            '<div class="tl-meta">' + timeAgo(t.at) + ' · ' + fmtDate(t.at) + '</div>' +
            '<div class="tl-amt ' + (isIn ? 'in' : 'out') + '">' + (isIn ? '+' : '−') + money(t.amount) + '</div>' +
          '</div>';
      });
      tl.innerHTML = out;
    }).catch(function (err) {
      var tl = $('#walletTimeline');
      if (tl) tl.innerHTML = emptyState('fa-circle-exclamation', 'Could not load wallet', err.message);
    });
  }

  function submitWithdraw() {
    var amount = parseFloat($('#wdAmount').value);
    var body = {
      amount: amount,
      bank_name: $('#wdBank').value.trim(),
      account_holder: $('#wdHolder').value.trim(),
      account_number: $('#wdAccount').value.trim(),
      ifsc_code: $('#wdIfsc').value.trim()
    };
    if (isNaN(amount) || amount < 100) { toast('Enter an amount of at least ₹100.', 'error'); return; }

    var btn = $('#wdSubmit');
    btn.disabled = true;
    api('/services/api/wallet/withdraw.php', { method: 'POST', body: body })
      .then(function (res) {
        toast(res.message || 'Withdrawal requested.', 'success');
        $('#wdAmount').value = '';
        loadWallet();
      })
      .catch(function (err) {
        toast(err.message || 'Withdrawal failed.', 'error');
        if (err.errors) {
          for (var k in err.errors) {
            var el = $('#wd' + (k === 'amount' ? 'Amount' : k === 'bank_name' ? 'Bank' : k === 'account_holder' ? 'Holder' : k === 'account_number' ? 'Account' : 'Ifsc'));
            if (el) { el.style.borderColor = 'rgba(255,107,107,0.6)'; }
          }
        }
      })
      .finally(function () { btn.disabled = false; });
  }

  /* ═══════════════ REVIEWS PAGE ═══════════════ */
  function initReviews() {
    api('/services/api/reviews/list.php').then(function (res) {
      var d = res.data;
      setText('#revAvg', Number(d.rating || 0).toFixed(1));
      $('#revStars').innerHTML = starsHtml(d.rating);
      setText('#revTotal', d.total + ' review' + (d.total === 1 ? '' : 's'));

      var max = Math.max(d.breakdown['5'], d.breakdown['4'], d.breakdown['3'], d.breakdown['2'], d.breakdown['1'], 1);
      for (var s = 5; s >= 1; s--) {
        var pct = (d.breakdown[s] / max) * 100;
        $('#bar' + s).style.width = pct + '%';
        $('#cnt' + s).textContent = d.breakdown[s];
      }

      var list = $('#reviewsList');
      if (!list) return;
      if (!d.reviews.length) {
        list.innerHTML = emptyState('fa-star', 'No reviews yet', 'Reviews from customers who completed your services will appear here.');
        return;
      }
      var out = d.reviews.map(function (r) {
        return (
          '<div class="row-card">' +
            '<div class="row-ic teal"><i class="fa-solid fa-user"></i></div>' +
            '<div class="row-body">' +
              '<div class="row-title">' + esc(r.student) + ' · <span class="stars" style="font-size:0.7rem;">' + starsHtml(r.rating) + '</span></div>' +
              '<div class="row-meta"><span>' + esc(r.request_title || 'Service') + '</span><span>' + timeAgo(r.created_at) + '</span></div>' +
              (r.comment ? '<div class="row-meta" style="margin-top:6px; color:#E2E8F0;">"' + esc(r.comment) + '"</div>' : '') +
            '</div>' +
          '</div>'
        );
      }).join('');
      list.innerHTML = out;
    }).catch(function (err) {
      var list = $('#reviewsList');
      if (list) list.innerHTML = emptyState('fa-circle-exclamation', 'Could not load reviews', err.message);
    });
  }

  /* ═══════════════ PROFILE PAGE ═══════════════ */
  var HOUR_DAYS = [
    { key: 'mon', name: 'Monday', icon: 'fa-calendar-day' },
    { key: 'tue', name: 'Tuesday', icon: 'fa-calendar-day' },
    { key: 'wed', name: 'Wednesday', icon: 'fa-calendar-day' },
    { key: 'thu', name: 'Thursday', icon: 'fa-calendar-day' },
    { key: 'fri', name: 'Friday', icon: 'fa-calendar-day' },
    { key: 'sat', name: 'Saturday', icon: 'fa-calendar-day' },
    { key: 'sun', name: 'Sunday', icon: 'fa-calendar-day' }
  ];

  function initProfile() {
    var p = SVC.provider || {};
    if (p.business_name) $('#fBusiness').value = p.business_name;
    $('#fCategory').value = p.category || '';
    $('#fDescription').value = p.description || '';
    $('#fExperience').value = p.experience_years || '';
    $('#fArea').value = p.service_area || '';
    $('#fPrice').value = p.base_price || '';
    $('#fPriceUnit').value = p.price_unit || 'per visit';
    $('#fRadius').value = p.service_radius_km || 10;
    if (p.latitude && p.longitude) $('#fLocation').value = p.latitude + ', ' + p.longitude;
    $('#fIdType').value = p.government_id_type || '';
    $('#fIdNumber').value = p.government_id_number || '';

    // Verification chip
    var chip = $('#verifyChip');
    if (chip) {
      if (p.is_verified) { chip.className = 'badge badge-verified'; chip.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Verified'; }
      else { chip.className = 'badge badge-pending'; chip.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Pending verification'; }
    }

    // Verification status (admin is_verified — no police verification)
    var gov = $('#govStatus');
    if (gov) {
      var hasId = !!(p.government_id_type && p.government_id_number);
      var st = p.is_verified ? 'verified' : (hasId ? 'submitted' : 'incomplete');
      var cls = st === 'verified' ? 'badge-verified' : (st === 'submitted' ? 'badge-pending' : 'badge-cancelled');
      gov.innerHTML = '<span class="badge ' + cls + '">' + (st === 'verified' ? 'Verified' : (st === 'submitted' ? 'Under review' : 'ID required')) + '</span>';
    }

    renderMoreServices(p.categories || []);
    buildHoursEditor(p.working_hours || {});

    var photo = $('#photoPreview');
    if (p.profile_photo && photo) {
      photo.innerHTML = '<img src="' + esc(p.profile_photo) + '" alt="">';
    }

    // Photo upload
    var drop = $('#photoDrop');
    var input = $('#photoInput');
    if (drop && input) {
      drop.addEventListener('click', function () { input.click(); });
      drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.classList.add('dragover'); });
      drop.addEventListener('dragleave', function () { drop.classList.remove('dragover'); });
      drop.addEventListener('drop', function (e) {
        e.preventDefault();
        drop.classList.remove('dragover');
        if (e.dataTransfer.files.length) uploadPhoto(e.dataTransfer.files[0]);
      });
      input.addEventListener('change', function () {
        if (input.files.length) uploadPhoto(input.files[0]);
      });
    }

    var save = $('#saveProfile');
    if (save) save.addEventListener('click', saveProfile);

    var moreSel = $('#moreServicesSelect');
    if (moreSel) {
      moreSel.addEventListener('change', function () {
        var val = parseInt(moreSel.value, 10);
        moreSel.value = '';
        if (!val || MORE_SERVICE_IDS.indexOf(val) !== -1) return;
        var cat = null;
        for (var i = 0; i < CATALOG.length; i++) { if (CATALOG[i].id === val) { cat = CATALOG[i]; break; } }
        if (!cat) { cat = { id: val, name: 'Service ' + val, slug: '', is_primary: false }; }
        renderMoreServices(MORE_CATEGORIES.concat([cat]));
      });
    }
  }

  function uploadPhoto(file) {
    if (file.size > 5 * 1024 * 1024) { toast('Image must be under 5MB.', 'error'); return; }
    var fd = new FormData();
    fd.append('photo', file);
    api('/services/api/profile/upload.php', { method: 'POST', body: fd })
      .then(function (res) {
        var preview = $('#photoPreview');
        if (preview) preview.innerHTML = '<img src="' + esc(res.data.url) + '" alt="">';
        SVC.provider.profile_photo = res.data.url;
        toast('Profile photo updated.', 'success');
      })
      .catch(function (err) { toast(err.message || 'Upload failed.', 'error'); });
  }

  /* ── More Services (additional categories) ── */
  var MORE_CATEGORIES = [];
  var MORE_SERVICE_IDS = [];
  var CATALOG = [];
  var CATALOG_LOADED = false;

  function svcCatIcon(slug) {
    var m = {
      electrician: 'fa-bolt', plumber: 'fa-shower', carpenter: 'fa-hammer',
      'ac-repair': 'fa-snowflake', 'water-supplier': 'fa-tint',
      'house-cleaning': 'fa-broom', 'tv-repair': 'fa-tv', 'home-cook': 'fa-utensils',
      'home-kitchen': 'fa-kitchen-set', 'ro-repair': 'fa-glass-water', cleaning: 'fa-broom',
      'pest-control': 'fa-bug', painting: 'fa-paint-roller', moving: 'fa-truck',
      internet: 'fa-wifi', laundry: 'fa-shirt', 'gas-cylinder': 'fa-fire', appliance: 'fa-plug',
    };
    return m[slug] || 'fa-tools';
  }

  function renderMoreServices(categories) {
    MORE_CATEGORIES = categories || [];
    var primaryId = (SVC.provider && SVC.provider.category_id) ? SVC.provider.category_id : 0;
    MORE_SERVICE_IDS = MORE_CATEGORIES.filter(function (c) {
      return !c.is_primary && (!primaryId || c.id !== primaryId);
    }).map(function (c) { return c.id; });

    var chips = $('#moreServicesChips');
    if (chips) {
      var html = '';
      MORE_SERVICE_IDS.forEach(function (id) {
        var cat = null;
        for (var i = 0; i < MORE_CATEGORIES.length; i++) { if (MORE_CATEGORIES[i].id === id) { cat = MORE_CATEGORIES[i]; break; } }
        if (!cat) return;
        html += '<span class="svc-chip" data-id="' + id + '">' +
                  '<i class="fa-solid ' + svcCatIcon(cat.slug) + '"></i>' +
                  '<span>' + esc(cat.name) + '</span>' +
                  '<button type="button" class="svc-chip-x" data-remove="' + id + '" aria-label="Remove ' + esc(cat.name) + '"><i class="fa-solid fa-xmark"></i></button>' +
                '</span>';
      });
      chips.innerHTML = html || '<p class="form-hint" style="margin-top:0;">No additional services. Customers can only find you under your primary category.</p>';

      $$('.svc-chip-x', chips).forEach(function (x) {
        x.addEventListener('click', function () {
          var id = parseInt(x.getAttribute('data-remove'), 10);
          renderMoreServices(MORE_CATEGORIES.filter(function (c) { return c.id !== id; }));
        });
      });
    }

    loadCatalog(primaryId);
  }

  function loadCatalog(primaryId) {
    var sel = $('#moreServicesSelect');
    if (!sel) return;
    function fill() {
      var opts = CATALOG.filter(function (c) {
        return c.id !== primaryId && MORE_SERVICE_IDS.indexOf(c.id) === -1;
      });
      if (opts.length === 0) {
        sel.innerHTML = '<option value="">No more services to add</option>';
        sel.disabled = true;
        return;
      }
      var html = '<option value="">+ Add another service</option>';
      opts.forEach(function (c) {
        html += '<option value="' + c.id + '">' + esc(c.name) + '</option>';
      });
      sel.innerHTML = html;
      sel.disabled = false;
    }
    if (!CATALOG_LOADED) {
      api('/api/services/categories.php')
        .then(function (res) {
          CATALOG = (res.data || []).map(function (c) {
            return { id: c.id, name: c.name, slug: c.slug, icon: c.icon, is_primary: false };
          });
          CATALOG_LOADED = true;
          fill();
        })
        .catch(function () { fill(); });
    } else {
      fill();
    }
  }

  function buildHoursEditor(existing) {
    var box = $('#hoursEditor');
    if (!box) return;
    var out = '';
    HOUR_DAYS.forEach(function (day) {
      var data = existing[day.key] || null;
      var off = !data;
      var open = (data && data.open) || '09:00';
      var close = (data && data.close) || '18:00';
      out +=
        '<div class="hours-row" data-day="' + day.key + '">' +
          '<div class="hours-day-ic"><i class="fa-solid ' + day.icon + '"></i></div>' +
          '<div class="hr-day">' + day.name + '</div>' +
          '<input type="time" class="input hr-input" data-field="open" value="' + esc(open) + '" ' + (off ? 'disabled' : '') + '>' +
          '<span style="color:var(--text-3); font-size:0.78rem;">to</span>' +
          '<input type="time" class="input hr-input" data-field="close" value="' + esc(close) + '" ' + (off ? 'disabled' : '') + '>' +
          '<label class="switch hours-toggle"><input type="checkbox" ' + (off ? '' : 'checked') + '><span class="trk"></span></label>' +
        '</div>';
    });
    box.innerHTML = out;

    $$('.hours-row', box).forEach(function (row) {
      var toggle = $('input[type="checkbox"]', row);
      toggle.addEventListener('change', function () {
        $$('input[data-field]', row).forEach(function (inp) { inp.disabled = !toggle.checked; });
      });
    });
  }

  function collectHours() {
    var hours = {};
    $$('.hours-row').forEach(function (row) {
      var key = row.getAttribute('data-day');
      var toggle = $('input[type="checkbox"]', row);
      if (!toggle.checked) { hours[key] = null; return; }
      hours[key] = {
        open: $('input[data-field="open"]', row).value || '09:00',
        close: $('input[data-field="close"]', row).value || '18:00'
      };
    });
    return hours;
  }

  function saveProfile() {
    var loc = $('#fLocation').value.trim();
    var lat = null, lng = null;
    if (loc) {
      var parts = loc.split(',').map(function (s) { return parseFloat(s.trim()); });
      if (parts.length === 2 && !isNaN(parts[0]) && !isNaN(parts[1])) { lat = parts[0]; lng = parts[1]; }
    }

    var body = {
      business_name: $('#fBusiness').value.trim(),
      description: $('#fDescription').value.trim(),
      experience_years: parseInt($('#fExperience').value, 10) || 0,
      base_price: parseFloat($('#fPrice').value) || 0,
      price_unit: $('#fPriceUnit').value,
      service_area: $('#fArea').value.trim(),
      service_radius_km: parseFloat($('#fRadius').value) || 10,
      working_hours: JSON.stringify(collectHours()),
      government_id_type: $('#fIdType').value,
      government_id_number: $('#fIdNumber').value.trim(),
      additional_service_ids: MORE_SERVICE_IDS
    };
    if (lat !== null && lng !== null) { body.latitude = lat; body.longitude = lng; }

    var btn = $('#saveProfile');
    btn.disabled = true;
    api('/services/api/profile/update.php', { method: 'POST', body: body })
      .then(function (res) {
        toast('Profile saved.', 'success');
        SVC.provider = res.data.profile;
        if (lat !== null && lng !== null) {
          SVC.provider.latitude = lat;
          SVC.provider.longitude = lng;
        }
      })
      .catch(function (err) { toast(err.message || 'Failed to save.', 'error'); })
      .finally(function () { btn.disabled = false; });
  }

  /* ═══════════════ NOTIFICATIONS PAGE ═══════════════ */
  var NOTIF_ICONS = { booking: 'fa-bookmark', payment: 'fa-indian-rupee-sign', cancel: 'fa-xmark', job: 'fa-briefcase', food: 'fa-utensils', general: 'fa-circle-info' };

  function initNotifications() {
    var markAll = $('#markAllRead');
    if (markAll) {
      markAll.addEventListener('click', function () {
        api('/services/api/notifications/read.php', { method: 'POST', body: {} })
          .then(function () { toast('All notifications marked as read.', 'success'); updateNotifBadge(0); loadNotifications(); })
          .catch(function (err) { toast(err.message, 'error'); });
      });
    }
    loadNotifications();
  }

  function loadNotifications() {
    var list = $('#notifList');
    if (!list) return;
    list.innerHTML = skeletonRows(3);
    api('/services/api/notifications/list.php').then(function (res) {
      updateNotifBadge(res.data.unread);
      if (!res.data.notifications.length) {
        list.innerHTML = emptyState('fa-bell', 'No notifications', 'Booking updates and alerts will appear here.');
        return;
      }
      var out = res.data.notifications.map(function (n) {
        var icon = NOTIF_ICONS[n.type] || NOTIF_ICONS.general;
        return (
          '<div class="notif-item ' + (n.is_read ? '' : 'unread') + '" data-id="' + n.id + '" data-read="' + (n.is_read ? 1 : 0) + '">' +
            '<div class="notif-ic ' + esc(n.type) + '"><i class="fa-solid ' + icon + '"></i></div>' +
            '<div style="flex:1;">' +
              '<div class="notif-title">' + esc(n.title) + '</div>' +
              '<div class="notif-msg">' + esc(n.message) + '</div>' +
              '<div class="notif-time">' + timeAgo(n.created_at) + '</div>' +
            '</div>' +
          '</div>'
        );
      }).join('');
      list.innerHTML = out;

      $$('.notif-item', list).forEach(function (item) {
        item.addEventListener('click', function () {
          var id = item.getAttribute('data-id');
          if (item.getAttribute('data-read') === '1') return;
          api('/services/api/notifications/read.php', { method: 'POST', body: { id: id } })
            .then(function (res2) {
              item.classList.remove('unread');
              item.setAttribute('data-read', '1');
              updateNotifBadge(res2.data.unread);
            })
            .catch(function () {});
        });
      });
    }).catch(function (err) {
      list.innerHTML = emptyState('fa-circle-exclamation', 'Could not load notifications', err.message);
    });
  }

  /* ═══════════════ FOOD SERVICE PAGE ═══════════════ */
  var FOOD_TYPES_LBL = { home_cook: 'Home Cook', home_kitchen: 'Home Kitchen', restaurant: 'Restaurant', hotel: 'Hotel', mess: 'Mess / Tiffin Service' };
  var FOOD_PREFS_LBL = { veg: 'Veg', non_veg: 'Non-Veg', both: 'Veg & Non-Veg' };
  var FOOD_MEALS_LBL = { breakfast: 'Breakfast', lunch: 'Lunch', dinner: 'Dinner', four_meals: 'Four Meals' };
  var FOOD_MEALS_ICON = { breakfast: 'fa-mug-saucer', lunch: 'fa-bowl-rice', dinner: 'fa-moon', four_meals: 'fa-bowl-food' };
  var FOOD_DAYS_LBL = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' };
  var FOOD_DAYS_SHORT = { mon: 'Mon', tue: 'Tue', wed: 'Wed', thu: 'Thu', fri: 'Fri', sat: 'Sat', sun: 'Sun' };
  var FOOD_MEAL_KEYS = ['breakfast', 'lunch', 'dinner', 'four_meals'];
  var FOOD_DAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
  var FOOD_ORDER_LBL = { active: 'Active', paused: 'Paused', cancelled: 'Cancelled', expired: 'Expired', pending: 'Pending', accepted: 'Accepted', completed: 'Completed' };

  function foodTime(t) {
    if (!t) return '';
    var parts = String(t).split(':');
    if (parts.length < 2) return t;
    var h = parseInt(parts[0], 10);
    var suf = h < 12 ? 'AM' : 'PM';
    var hh = h % 12 || 12;
    return hh + ':' + parts[1] + ' ' + suf;
  }

  function foodTab(tab) {    $$('#foodTabs [data-food-tab]').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-food-tab') === tab);
    });
    var panes = { settings: '#foodSettings', plans: '#foodPlans', menu: '#foodMenu', media: '#foodMedia', orders: '#foodOrders' };
    for (var k in panes) {
      var el = $(panes[k]);
      if (el) el.style.display = k === tab ? '' : 'none';
    }
    if (tab === 'plans') loadFoodPlans();
    else if (tab === 'menu') loadFoodMenu();
    else if (tab === 'media') loadFoodMedia();
    else if (tab === 'orders') loadFoodOrders();
  }

  /* ── settings ── */
  function loadFoodSettings() {
    api('/services/api/food/settings.php').then(function (res) {
      var s = res.data.settings || {};
      $('#fFoodType').value = s.food_type || 'home_cook';
      $('#fFoodPref').value = s.meal_preference || 'both';
      $('#fFoodRadius').value = s.delivery_radius_km || 10;
      var pkgs = s.package_types || [];
      $('#fPkgWeekly').checked = pkgs.indexOf('weekly') !== -1;
      $('#fPkgMonthly').checked = pkgs.indexOf('monthly') !== -1;
      var prev = $('#foodCoverPreview');
      if (prev) {
        prev.innerHTML = s.cover_photo
          ? '<img src="' + esc(s.cover_photo) + '" alt="">'
          : '<i class="fa-solid fa-utensils"></i>';
      }
    }).catch(function (err) { toast(err.message || 'Could not load settings.', 'error'); });
  }

  function uploadFoodCover(file) {
    if (file.size > 5 * 1024 * 1024) { toast('Image must be under 5MB.', 'error'); return; }
    var fd = new FormData();
    fd.append('photo', file);
    api('/services/api/food/cover.php', { method: 'POST', body: fd })
      .then(function (res) {
        var prev = $('#foodCoverPreview');
        if (prev) prev.innerHTML = '<img src="' + esc(res.data.url) + '" alt="">';
        toast('Cover photo updated.', 'success');
      })
      .catch(function (err) { toast(err.message || 'Upload failed.', 'error'); });
  }

  function checkedFoodVals(sel) {
    var out = [];
    $$(sel + ' input').forEach(function (c) { if (c.checked) out.push(c.value); });
    return out;
  }

  function foodErrBox(sel, msg) {
    var box = $(sel);
    if (!box) return;
    if (msg) { box.innerHTML = esc(msg); box.classList.add('show'); }
    else box.classList.remove('show');
  }

  /* ── meal plans ── */
  function foodPlanCard(p) {
    var meals = (p.included_meals || []).map(function (m) {
      return '<span class="food-chip">' + esc(FOOD_MEALS_LBL[m] || m) + '</span>';
    }).join('');
    var days = (p.available_days || []).map(function (d) { return FOOD_DAYS_SHORT[d]; }).join(', ');
    var time = p.delivery_time ? foodTime(p.delivery_time) : '';
    return (
      '<div class="food-plan-card' + (p.is_active ? '' : ' inactive') + '" data-plan="' + p.id + '">' +
        '<div class="food-plan-top"><div>' +
          '<div class="food-plan-name">' + esc(p.plan_name) + '</div>' +
          (p.is_active ? '' : '<span class="badge badge-pending" style="margin-top:4px;">Inactive</span>') +
        '</div>' +
        '<div class="food-plan-price">' + money(p.price) + '<small>per ' + esc(p.duration) + '</small></div></div>' +
        (p.description ? '<div class="food-plan-desc">' + esc(p.description) + '</div>' : '') +
        '<div class="food-plan-chips">' +
          '<span class="food-chip duration-' + esc(p.duration) + '">' + (p.duration === 'weekly' ? 'Weekly' : 'Monthly') + '</span>' +
          meals +
        '</div>' +
        '<div class="food-plan-meta">' +
          (time ? '<span><i class="fa-solid fa-clock"></i> Delivered by ' + esc(time) + '</span>' : '') +
          '<span><i class="fa-solid fa-calendar-days"></i> ' + esc(days) + '</span>' +
        '</div>' +
        '<div class="food-plan-actions">' +
          '<button type="button" class="btn btn-sm btn-ghost" data-edit-plan="' + p.id + '"><i class="fa-solid fa-pen"></i> Edit</button>' +
          '<button type="button" class="btn btn-sm btn-danger" data-del-plan="' + p.id + '" title="Delete"><i class="fa-solid fa-trash"></i></button>' +
        '</div>' +
      '</div>'
    );
  }

  function loadFoodPlans() {
    var wrap = $('#foodPlansList');
    if (!wrap) return;
    wrap.innerHTML = skeletonRows(2);
    api('/services/api/food/plans.php').then(function (res) {
      var plans = res.data.plans || [];
      if (!plans.length) {
        wrap.innerHTML = emptyState('fa-list-check', 'No meal plans yet', 'Add a weekly or monthly plan so customers can subscribe.');
        return;
      }
      wrap.innerHTML = '<div class="food-plan-list">' + plans.map(foodPlanCard).join('') + '</div>';
    }).catch(function (err) {
      wrap.innerHTML = emptyState('fa-circle-exclamation', 'Could not load plans', err.message);
    });
  }

  function openPlanModal(plan) {
    $('#foodPlanModalTitle').textContent = plan ? 'Edit Meal Plan' : 'Add Meal Plan';
    $('#fpId').value = plan ? plan.id : '';
    $('#fpName').value = plan ? plan.plan_name : '';
    $('#fpDesc').value = plan ? (plan.description || '') : '';
    $('#fpPrice').value = plan ? plan.price : '';
    $('#fpDuration').value = plan ? plan.duration : 'monthly';
    $('#fpTime').value = plan && plan.delivery_time ? String(plan.delivery_time).slice(0, 5) : '';
    $('#fpActive').checked = plan ? plan.is_active : true;
    var meals = plan ? (plan.included_meals || []) : [];
    $$('#fpMeals input').forEach(function (c) { c.checked = meals.indexOf(c.value) !== -1; });
    var days = plan ? (plan.available_days || []) : ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    $$('#fpDays input').forEach(function (c) { c.checked = days.indexOf(c.value) !== -1; });
    foodErrBox('#fpErr', '');
    $('#foodPlanModal').classList.add('open');
  }

  function closeFoodModal(id) {
    var m = $('#' + id);
    if (m) m.classList.remove('open');
  }

  function saveFoodPlan() {
    var body = {
      id: $('#fpId').value ? Number($('#fpId').value) : null,
      plan_name: $('#fpName').value.trim(),
      description: $('#fpDesc').value.trim(),
      price: parseFloat($('#fpPrice').value) || 0,
      duration: $('#fpDuration').value,
      included_meals: checkedFoodVals('#fpMeals'),
      delivery_time: $('#fpTime').value || '',
      available_days: checkedFoodVals('#fpDays'),
      is_active: $('#fpActive').checked
    };
    var btn = $('#fpSaveBtn');
    btn.disabled = true;
    api('/services/api/food/plans/save.php', { method: 'POST', body: body })
      .then(function () {
        btn.disabled = false;
        toast('Meal plan saved.', 'success');
        closeFoodModal('foodPlanModal');
        loadFoodPlans();
      })
      .catch(function (err) {
        btn.disabled = false;
        var msgs = err.errors ? Object.keys(err.errors).map(function (k) { return err.errors[k]; }) : [];
        foodErrBox('#fpErr', msgs.join(', ') || err.message || 'Could not save plan.');
      });
  }

  /* ── weekly menu ── */
  function loadFoodMenu() {
    var wrap = $('#foodMenuGrid');
    if (!wrap) return;
    wrap.innerHTML = skeletonRows(2);
    api('/services/api/food/menu.php').then(function (res) {
      var menu = res.data.menu || {};
      var html = '<div class="food-menu-grid"><table class="food-menu-table"><thead><tr><th class="day-col">Day</th>';
      FOOD_MEAL_KEYS.forEach(function (m) {
        html += '<th><i class="fa-solid ' + FOOD_MEALS_ICON[m] + '"></i> ' + esc(FOOD_MEALS_LBL[m]) + '</th>';
      });
      html += '</tr></thead><tbody>';
      FOOD_DAY_KEYS.forEach(function (d) {
        html += '<tr><td class="day-col">' + esc(FOOD_DAYS_LBL[d]) + '</td>';
        FOOD_MEAL_KEYS.forEach(function (m) {
          var cell = (menu[d] || {})[m];
          html += '<td class="food-menu-cell" data-day="' + d + '" data-meal="' + m + '">' +
            (cell
              ? '<div class="fm-item">' + esc(cell.item_name) + '</div>' + (cell.description ? '<div class="fm-desc">' + esc(cell.description) + '</div>' : '')
              : '<div class="fm-empty">+ Add item</div>') +
            '</td>';
        });
        html += '</tr>';
      });
      html += '</tbody></table></div>';
      wrap.innerHTML = html;
    }).catch(function (err) {
      wrap.innerHTML = emptyState('fa-circle-exclamation', 'Could not load menu', err.message);
    });
  }

  function openFoodCellModal(day, meal, cell) {
    $('#fcDay').value = day;
    $('#fcMeal').value = meal;
    $('#fcItem').value = cell ? cell.item_name : '';
    $('#fcDesc').value = cell ? (cell.description || '') : '';
    var delBtn = $('#fcDelete');
    if (delBtn) delBtn.style.display = cell ? '' : 'none';
    $('#foodCellTitle').textContent = FOOD_DAYS_LBL[day] + ' · ' + FOOD_MEALS_LBL[meal];
    foodErrBox('#fcErr', '');
    $('#foodCellModal').classList.add('open');
  }

  function saveFoodCell() {
    var body = {
      day: $('#fcDay').value,
      meal: $('#fcMeal').value,
      item_name: $('#fcItem').value.trim(),
      description: $('#fcDesc').value.trim()
    };
    var btn = $('#fcSaveBtn');
    btn.disabled = true;
    api('/services/api/food/menu/save.php', { method: 'POST', body: body })
      .then(function () {
        btn.disabled = false;
        toast('Menu updated.', 'success');
        closeFoodModal('foodCellModal');
        loadFoodMenu();
      })
      .catch(function (err) {
        btn.disabled = false;
        foodErrBox('#fcErr', err.message || 'Could not save menu item.');
      });
  }

  function deleteFoodCell() {
    var body = { day: $('#fcDay').value, meal: $('#fcMeal').value };
    api('/services/api/food/menu/delete.php', { method: 'POST', body: body })
      .then(function () {
        toast('Menu item removed.', 'success');
        closeFoodModal('foodCellModal');
        loadFoodMenu();
      })
      .catch(function (err) { toast(err.message || 'Could not remove item.', 'error'); });
  }

  /* ── media ── */
  function foodMediaCard(m) {
    var isImg = m.media_type !== 'menu_pdf';
    var thumb = isImg
      ? '<img src="' + esc(m.file_path) + '" alt="">'
      : '<i class="fa-solid fa-file-pdf"></i>';
    var label = m.media_type === 'menu_pdf' ? 'Menu PDF' : (m.media_type === 'menu_image' ? 'Menu Image' : 'Food Photo');
    return (
      '<div class="food-media-card">' +
        '<div class="fmc-img">' + thumb + '</div>' +
        '<div class="fmc-body">' +
          '<div><div class="fmc-label">' + esc(label) + '</div>' + (m.caption ? '<div class="fmc-type">' + esc(m.caption) + '</div>' : '') + '</div>' +
          '<button type="button" class="fmc-del" data-del-media="' + m.id + '" title="Delete"><i class="fa-solid fa-trash"></i></button>' +
        '</div>' +
      '</div>'
    );
  }

  function loadFoodMedia() {
    var wrap = $('#foodMediaList');
    if (!wrap) return;
    wrap.innerHTML = skeletonRows(2);
    api('/services/api/food/media.php').then(function (res) {
      var media = res.data.media || [];
      if (!media.length) {
        wrap.innerHTML = emptyState('fa-images', 'No uploads yet', 'Add a menu PDF, menu image or food photos so customers can browse them.');
        return;
      }
      wrap.innerHTML = '<div class="food-media-list">' + media.map(foodMediaCard).join('') + '</div>';
    }).catch(function (err) {
      wrap.innerHTML = emptyState('fa-circle-exclamation', 'Could not load media', err.message);
    });
  }

  function uploadFoodMedia(type, file) {
    if (type === 'menu_pdf' && file.type !== 'application/pdf') { toast('Please choose a PDF file.', 'error'); return; }
    if (type !== 'menu_pdf' && file.type.indexOf('image/') !== 0) { toast('Please choose an image file.', 'error'); return; }
    if (file.size > 5 * 1024 * 1024) { toast('File must be under 5MB.', 'error'); return; }
    var fd = new FormData();
    fd.append('media_type', type);
    fd.append('file', file);
    api('/services/api/food/media/upload.php', { method: 'POST', body: fd })
      .then(function () { toast('Media uploaded.', 'success'); loadFoodMedia(); })
      .catch(function (err) { toast(err.message || 'Upload failed.', 'error'); });
  }

  /* ── orders ── */
  function foodOrderRow(o) {
    var isOrder = o.kind === 'order';
    var icon = isOrder ? 'fa-burger' : 'fa-calendar-check';
    var title = isOrder
      ? (FOOD_MEALS_LBL[o.meal] || o.meal) + (o.item_name ? ' · ' + o.item_name : '') + (o.quantity > 1 ? ' × ' + o.quantity : '')
      : 'Subscription · ' + (o.plan_name || 'Meal plan');
    var sub = '<i class="fa-solid fa-user"></i> ' + esc(o.student_name) + (o.student_phone ? ' · <a href="tel:' + esc(o.student_phone) + '" style="color:#A5B4FC">' + esc(o.student_phone) + '</a>' : '');
    if (isOrder) sub += ' · <i class="fa-solid fa-calendar-day"></i> ' + esc(o.scheduled_date || '') + (o.scheduled_time ? ' ' + foodTime(o.scheduled_time) : '');
    else sub += ' · <i class="fa-solid fa-calendar-day"></i> ' + esc(o.start_date || '') + ' → ' + esc(o.end_date || '');
    if (o.address) sub += ' · <i class="fa-solid fa-location-dot"></i> ' + esc(o.address);
    var paid = (o.payment_status || 'unpaid') === 'paid';
    var done = ['completed', 'cancelled', 'expired'].indexOf(o.status) !== -1;
    var actions = '';
    if (paid && !done) {
      var lbl = isOrder ? 'Mark Delivered' : 'Mark Complete';
      actions =
        '<div class="food-list-actions">' +
          '<button type="button" class="btn btn-success btn-sm" data-food-mark="' + esc(o.status === 'accepted' ? 'delivered' : 'completed') + '" data-food-kind="' + (isOrder ? 'order' : 'subscription') + '" data-food-id="' + o.id + '"><i class="fa-solid fa-check"></i> ' + lbl + '</button>' +
        '</div>';
    }
    return (
      '<div class="food-list-item">' +
        '<div class="fli-ic ' + (isOrder ? 'order' : 'subscription') + '"><i class="fa-solid ' + icon + '"></i></div>' +
        '<div class="fli-main">' +
          '<div class="fli-title">' + esc(title) + '</div>' +
          '<div class="fli-sub">' + sub + '</div>' +
        '</div>' +
        '<div class="fli-side">' +
          '<div class="fli-amount">' + money(o.total_amount !== undefined ? o.total_amount : o.amount) + '</div>' +
          '<span class="badge badge-' + esc(o.status) + '">' + (FOOD_ORDER_LBL[o.status] || esc(o.status)) + '</span>' +
          '<span class="badge ' + (paid ? 'badge-paid' : 'badge-unpaid') + '">' + (paid ? 'Paid' : 'Unpaid') + '</span>' +
        '</div>' +
        actions +
      '</div>'
    );
  }

  function loadFoodOrders() {
    var wrap = $('#foodOrdersList');
    if (!wrap) return;
    var scope = $('#fOrdersScope').value;
    var status = $('#fOrdersStatus').value;
    wrap.innerHTML = skeletonRows(3);
    api('/services/api/food/orders.php?scope=' + encodeURIComponent(scope) + '&status=' + encodeURIComponent(status))
      .then(function (res) {
        var items = res.data.items || [];
        if (!items.length) {
          wrap.innerHTML = emptyState('fa-clipboard-list', 'No food orders yet', 'Customer orders and subscriptions will appear here.');
          return;
        }
        wrap.innerHTML = '<div class="food-list">' + items.map(foodOrderRow).join('') + '</div>';
      })
      .catch(function (err) {
        wrap.innerHTML = emptyState('fa-circle-exclamation', 'Could not load orders', err.message);
      });
  }

  /* ── wiring ── */
  function initFood() {
    var tabs = $('#foodTabs');
    if (tabs) {
      tabs.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-food-tab]');
        if (btn) foodTab(btn.getAttribute('data-food-tab'));
      });
    }

    var saveSettings = $('#saveFoodSettings');
    if (saveSettings) {
      saveSettings.addEventListener('click', function () {
        var pkgs = [];
        if ($('#fPkgWeekly').checked) pkgs.push('weekly');
        if ($('#fPkgMonthly').checked) pkgs.push('monthly');
        saveSettings.disabled = true;
        api('/services/api/food/settings.php', { method: 'POST', body: {
          food_type: $('#fFoodType').value,
          meal_preference: $('#fFoodPref').value,
          package_types: pkgs,
          delivery_radius_km: parseFloat($('#fFoodRadius').value) || 10
        }}).then(function () {
          saveSettings.disabled = false;
          toast('Food settings saved.', 'success');
        }).catch(function (err) {
          saveSettings.disabled = false;
          toast(err.message || 'Could not save settings.', 'error');
        });
      });
    }

    var coverDrop = $('#foodCoverDrop');
    var coverInput = $('#foodCoverInput');
    if (coverDrop && coverInput) {
      coverDrop.addEventListener('click', function () { coverInput.click(); });
      coverDrop.addEventListener('dragover', function (e) { e.preventDefault(); coverDrop.classList.add('dragover'); });
      coverDrop.addEventListener('dragleave', function () { coverDrop.classList.remove('dragover'); });
      coverDrop.addEventListener('drop', function (e) {
        e.preventDefault();
        coverDrop.classList.remove('dragover');
        if (e.dataTransfer.files.length) uploadFoodCover(e.dataTransfer.files[0]);
      });
      coverInput.addEventListener('change', function () {
        if (coverInput.files.length) uploadFoodCover(coverInput.files[0]);
      });
    }

    var addPlan = $('#addPlanBtn');
    if (addPlan) addPlan.addEventListener('click', function () { openPlanModal(null); });

    var planForm = $('#foodPlanForm');
    if (planForm) planForm.addEventListener('submit', function (e) { e.preventDefault(); saveFoodPlan(); });

    var plansWrap = $('#foodPlansList');
    if (plansWrap) {
      plansWrap.addEventListener('click', function (e) {
        var edit = e.target.closest('[data-edit-plan]');
        var del = e.target.closest('[data-del-plan]');
        if (del) {
          var id = del.getAttribute('data-del-plan');
          if (confirm('Delete this meal plan?')) {
            api('/services/api/food/plans/delete.php', { method: 'POST', body: { id: id } })
              .then(function () { toast('Meal plan deleted.', 'success'); loadFoodPlans(); })
              .catch(function (err) { toast(err.message || 'Could not delete plan.', 'error'); });
          }
        } else if (edit) {
          api('/services/api/food/plans.php').then(function (res) {
            var plans = res.data.plans || [];
            for (var i = 0; i < plans.length; i++) {
              if (String(plans[i].id) === String(edit.getAttribute('data-edit-plan'))) { openPlanModal(plans[i]); return; }
            }
          }).catch(function () {});
        }
      });
    }

    var foodOrdersWrap = $('#foodOrdersList');
    if (foodOrdersWrap) {
      foodOrdersWrap.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-food-mark]');
        if (!btn) return;
        var kind = btn.getAttribute('data-food-kind');
        var id = btn.getAttribute('data-food-id');
        var status = btn.getAttribute('data-food-mark');
        btn.disabled = true;
        api('/services/api/food/orders/status.php', { method: 'POST', body: { kind: kind, id: id, status: status } })
          .then(function (res) {
            toast(res.message || 'Food ' + kind + ' marked ' + status + '.', 'success');
            loadFoodOrders();
          })
          .catch(function (err) {
            btn.disabled = false;
            toast(err.message || 'Could not update food ' + kind + '.', 'error');
          });
      });
    }

    var cellForm = $('#foodCellForm');
    if (cellForm) cellForm.addEventListener('submit', function (e) { e.preventDefault(); saveFoodCell(); });
    var fcDelete = $('#fcDelete');
    if (fcDelete) fcDelete.addEventListener('click', function () { if (confirm('Remove this menu item?')) deleteFoodCell(); });

    var menuWrap = $('#foodMenuGrid');
    if (menuWrap) {
      menuWrap.addEventListener('click', function (e) {
        var cell = e.target.closest('.food-menu-cell');
        if (!cell) return;
        var day = cell.getAttribute('data-day');
        var meal = cell.getAttribute('data-meal');
        api('/services/api/food/menu.php').then(function (res) {
          var grid = res.data.menu || {};
          var cellData = (grid[day] || {})[meal] || null;
          openFoodCellModal(day, meal, cellData);
        }).catch(function () {});
      });
    }

    $$('.food-upload-zone').forEach(function (zone) {
      var input = zone.querySelector('input[type="file"]');
      if (!input) return;
      zone.addEventListener('click', function () { input.click(); });
      zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('dragover'); });
      zone.addEventListener('dragleave', function () { zone.classList.remove('dragover'); });
      zone.addEventListener('drop', function (e) {
        e.preventDefault();
        zone.classList.remove('dragover');
        if (e.dataTransfer.files.length) uploadFoodMedia(zone.getAttribute('data-media-type'), e.dataTransfer.files[0]);
      });
      input.addEventListener('change', function () {
        if (input.files.length) uploadFoodMedia(zone.getAttribute('data-media-type'), input.files[0]);
      });
    });

    var mediaWrap = $('#foodMediaList');
    if (mediaWrap) {
      mediaWrap.addEventListener('click', function (e) {
        var del = e.target.closest('[data-del-media]');
        if (del && confirm('Delete this media?')) {
          api('/services/api/food/media/delete.php', { method: 'POST', body: { id: del.getAttribute('data-del-media') } })
            .then(function (res) {
              toast(res.message || 'Media deleted.', 'success');
              loadFoodMedia();
              if (res.data && res.data.auto_drafted) loadFoodPlans();
            })
            .catch(function (err) { toast(err.message || 'Could not delete media.', 'error'); });
        }
      });
    }

    $$('#foodOrders .food-orders-filters select').forEach(function (sel) {
      sel.addEventListener('change', loadFoodOrders);
    });

    $$('.food-modal [data-food-close]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var modalId = btn.getAttribute('data-food-close');
        if (modalId) closeFoodModal(modalId);
      });
    });
    $$('.food-modal').forEach(function (m) {
      m.addEventListener('click', function (e) {
        if (e.target === m) m.classList.remove('open');
      });
    });

    loadFoodSettings();
    foodTab('settings');
  }

  /* ═══════════════ PAGE ROUTER ═══════════════ */
  function init() {
    bindRipple();
    initShell();
    initLogin();

    if (!SVC.user) return; // login page only

    var page = getPage();
    if (page === 'dashboard') initDashboard();
    else if (page === 'jobs') initJobs();
    else if (page === 'map') initMap();
    else if (page === 'wallet') initWallet();
    else if (page === 'reviews') initReviews();
    else if (page === 'profile') initProfile();
    else if (page === 'notifications') initNotifications();
    else if (page === 'food') initFood();
  }

  document.addEventListener('DOMContentLoaded', init);
})();
