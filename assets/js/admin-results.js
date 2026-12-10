/* Nera Live Draw Results (wp-admin): sessions → competitions → winners with a quick search. */
(function () {
  'use strict';
  var C = window.NeraLD || {};
  var out = document.getElementById('nld-results'), q = document.getElementById('nld-q'), count = document.getElementById('nld-count'), pager = document.getElementById('nld-pager');
  if (!out) { return; }
  var page = 1, timer = null, seq = 0, data = null;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function when(gmt) {
    if (!gmt) { return ''; }
    var d = new Date(gmt.replace(' ', 'T') + 'Z');
    return d.toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  }
  function mark(text) {
    var t = esc(text), s = (q.value || '').trim();
    if (!s) { return t; }
    var re = new RegExp('(' + esc(s).replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'ig');
    return t.replace(re, '<mark>$1</mark>');
  }
  function line(label, v, cls) { return '<tr><th>' + esc(label) + '</th><td class="' + (cls || '') + '">' + mark(v) + '</td></tr>'; }

  function drawHtml(d, open) {
    var badge = d.kind === 'rehearsal' ? 'rehearsal' : d.status;
    var ver = d.verify ? (d.verify.ok ? '<span class="nld-pill nld-pill--ok">verified</span>' : '<span class="nld-pill nld-pill--bad">CHECK FAILS</span>') : '';
    var h = '<details class="nld-draw"' + (open ? ' open' : '') + '><summary><strong>' + mark(d.title) + '</strong> <span class="nld-pill nld-pill--' + esc(badge) + '">' + esc(badge) + '</span> ' + ver +
      ' <span class="nld-sum">' + d.picks.length + '/' + d.requested + ' winner' + (d.requested === 1 ? '' : 's') + ' · ' + Number(d.ticket_count).toLocaleString('en-GB') + ' entries</span>' +
      (d.matched && d.matched.length ? '<span class="nld-match">matched: ' + esc(d.matched.join(', ')) + '</span>' : '') + '</summary>';
    h += '<table class="nld-table">';
    h += line('Draw', '#' + d.id + ' · product #' + d.product_id + ' · ' + d.mode + ' · ' + d.flow);
    h += line('Locked', when(d.locked_at));
    if (d.drawn_at) { h += line('Drawn', when(d.drawn_at)); }
    h += line('Entries fingerprint', d.list_fp, 'mono');
    h += line('Draw (seed) fingerprint', d.seed_fp, 'mono');
    h += line('Seed', d.seed || 'hidden until the draw is complete', 'mono');
    d.picks.forEach(function (p) {
      h += '<tr class="nld-sep"><th colspan="2">Winner ' + p.n + '</th></tr>';
      h += line('Name', p.name + (p.full_name && p.full_name !== p.name ? ' (' + p.full_name + ')' : ''));
      if (p.email) { h += line('Email', p.email); }
      h += line('Ticket', p.ticket);
      h += line('Live number', p.live);
      h += line('Winner fingerprint (HMAC)', p.hmac, 'mono');
      h += line('Position', p.position + ' of ' + p.pool_count);
      if (p.order_id) { h += line('Order', '#' + p.order_id); }
    });
    return h + '</table></details>';
  }

  function render(r) {
    data = r;
    var open = !!(q.value || '').trim();
    count.textContent = r.draws_total + ' draw' + (r.draws_total === 1 ? '' : 's') + ' in ' + r.sessions_total + ' session' + (r.sessions_total === 1 ? '' : 's');
    if (!r.sessions.length) { out.innerHTML = '<p>' + (open ? 'Nothing matches.' : 'No draws yet.') + '</p>'; pager.innerHTML = ''; return; }
    out.innerHTML = r.sessions.map(function (s) {
      var title = s.id ? 'Session #' + s.id + ' · ' + when(s.started_at) + (s.ended_at ? ' → ' + when(s.ended_at) : ' → open now') : 'Locked, not drawn yet';
      return '<section class="nld-session"><h2>' + esc(title) + (s.open ? ' <span class="nld-pill nld-pill--ok">current</span>' : '') +
        '<span class="nld-sum">' + s.draws.length + ' competition' + (s.draws.length === 1 ? '' : 's') + ' · ' + s.winners + ' winner' + (s.winners === 1 ? '' : 's') + '</span></h2>' +
        s.draws.map(function (d) { return drawHtml(d, open); }).join('') + '</section>';
    }).join('');
    pager.innerHTML = r.pages > 1 ? 'Page ' + r.page + ' / ' + r.pages + ' ' +
      (r.page > 1 ? '<button class="button" data-p="' + (r.page - 1) + '">&larr;</button> ' : '') +
      (r.page < r.pages ? '<button class="button" data-p="' + (r.page + 1) + '">&rarr;</button>' : '') : '';
  }

  function load() {
    var my = ++seq;
    count.textContent = 'Searching…';
    fetch(C.rest + 'admin/results?page=' + page + '&q=' + encodeURIComponent(q.value || ''), { headers: { 'X-WP-Nonce': C.nonce }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.message || 'Error'); } return j; }); })
      .then(function (j) { if (my === seq) { render(j); } })
      .catch(function (e) { out.innerHTML = '<p class="nld-bad">' + esc(e.message) + '</p>'; });
  }

  q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { page = 1; load(); }, 250); });
  pager.addEventListener('click', function (e) { var b = e.target.closest('[data-p]'); if (b) { page = parseInt(b.getAttribute('data-p'), 10); load(); window.scrollTo(0, 0); } });
  load();
  /* A draw run in another tab shows up when this tab is looked at again. */
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { load(); } });
  window.addEventListener('focus', load);
})();

/* Session panel: page mode switch + reset (backend only). */
(function () {
  var C = window.NeraLD || {}, box = document.querySelector('[data-nld-session]');
  if (!box) { return; }
  function post(path, body) {
    return fetch(C.rest + path, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j && j.message || 'Request failed'); } return j; }); });
  }
  box.addEventListener('click', function (e) {
    var m = e.target.closest('[data-nld-mode]');
    if (m) { post('mode', { mode: m.getAttribute('data-nld-mode') }).then(function () { location.reload(); }).catch(function (x) { alert(x.message); }); return; }
    if (e.target.closest('[data-nld-reset-session]')) {
      if (!confirm('Reset the session data?\n\nThe public Result page will start empty for the next live. Nothing is deleted: every draw stays in the results below.')) { return; }
      post('reset').then(function () { location.reload(); }).catch(function (x) { alert(x.message); });
    }
  });
})();

/* Settings: rows that only matter when "Allow multiple winners" is on, and the fixed number field. */
(function () {
  var form = document.querySelector('.nld-settings');
  if (!form) { return; }
  var multi = form.querySelector('[data-nld-master="multi"] input');
  var mode = form.querySelector('select[name="nld[winners_mode]"]');
  var fixed = form.querySelector('[data-nld-show-mode="fixed"]');
  function sync() {
    form.querySelectorAll('[data-nld-needs="multi"]').forEach(function (r) { r.classList.toggle('is-off', !(multi && multi.checked)); });
    if (fixed && mode) { fixed.style.display = mode.value === 'fixed' ? '' : 'none'; }
  }
  if (multi) { multi.addEventListener('change', sync); }
  if (mode) { mode.addEventListener('change', sync); }
  sync();
})();
