/* Nera Live Draw: Live Draw Results page: winner detail/verify (…/<winner-fingerprint>) and the date picker.
   Fetches the saved draw and re-runs the check in the browser with nera-proof.js. */
(function () {
  'use strict';
  var C = window.NeraLD || {};
  var box = document.querySelector('[data-nld-fp]');
  var id = box ? box.getAttribute('data-nld-fp') : '';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function row(l, v, cls) { return '<dt>' + esc(l) + '</dt><dd' + (cls ? ' class="' + cls + '"' : '') + '>' + esc(v) + '</dd>'; }

  if (box) fetch(C.rest + 'public/winner/' + encodeURIComponent(id), { headers: { Accept: 'application/json' } })
    .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.message || 'Not found'); } return j; }); })
    .then(function (d) {
      var h = '<h2 class="nld-h2">' + esc(d.title) + '</h2><dl class="nld-fp">';
      h += row('Entries', Number(d.ticket_count).toLocaleString('en-GB'));
      h += row('Entry list fingerprint', d.list_fp, 'nld-mono');
      h += row('Draw seed fingerprint', d.seed_fp, 'nld-mono');
      if (!d.complete) {
        box.innerHTML = h + '</dl><p class="nld-notice">This draw has not happened yet. The seed and the entry list are revealed as soon as it is complete. Keep these fingerprints: they prove neither can change.</p>';
        return;
      }
      h += row('Server seed (revealed)', d.seed, 'nld-mono');
      d.picks.forEach(function (p) {
        h += '<dt class="nld-focus' + (p.n === d.focus ? ' is-on' : '') + '">' + esc('Winner ' + p.n) + '</dt><dd class="nld-focus' + (p.n === d.focus ? ' is-on' : '') + '">' + esc(p.name + ' · ticket ' + p.ticket) + '</dd>';
        h += row('Live number', p.live);
        h += row('Winner fingerprint (HMAC-SHA256)', p.hmac, 'nld-mono');
        h += row('Position', p.position + ' of ' + p.pool_count + ' (sorted ascending, from 0)');
      });
      h += '<dt>Check</dt><dd id="nld-vcheck">running…</dd></dl>';
      h += '<p class="nld-hint">The check hashes the seed and compares it with the fingerprint published before the draw, hashes the entry list, and recomputes each winner with HMAC-SHA256(seed, live number : list fingerprint).</p>';
      box.innerHTML = h;
      return Promise.all(d.picks.map(function (p) {
        return window.NeraProof.verify({ tickets: d.tickets, serverSeed: d.seed, liveNumber: p.live, round: p.n, exclude: p.excluded, seedFingerprint: d.seed_fp, listFingerprint: d.list_fp, ticket: p.ticket });
      })).then(function (res) {
        var ok = res.every(function (r) { return r.ok; });
        var el = document.getElementById('nld-vcheck');
        el.className = ok ? 'is-ok' : 'is-bad';
        el.textContent = ok ? 'Verified: the seed matches its fingerprint, the entry list matches its fingerprint, and every winner is reproduced.' : 'NOT verified: ' + JSON.stringify(res.map(function (r) { return r.checks; }));
      });
    })
    .catch(function (e) { box.innerHTML = '<p class="nld-notice nld-notice--warn">' + esc(e.message) + '</p>'; });

  /* ---- date picker: click one day = that day, click a second day = a range ---- */
  var wrap = document.querySelector('[data-nld-date]');
  if (!wrap) { return; }
  var btn = wrap.querySelector('.nld-date__btn'), lab = wrap.querySelector('.nld-date__label');
  var fromIn = wrap.querySelector('[name=from]'), toIn = wrap.querySelector('[name=to]');
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var pop = null, from = fromIn.value || '', to = toIn.value || '';
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(y, m, d) { return y + '-' + pad(m + 1) + '-' + pad(d); }
  function nice(v) { var p = v.split('-'); return parseInt(p[2], 10) + ' ' + MONTHS[parseInt(p[1], 10) - 1].slice(0, 3) + ' ' + p[0]; }
  var base = from ? new Date(from + 'T12:00:00') : new Date();
  var vy = base.getFullYear(), vm = base.getMonth();
  function paint() {
    fromIn.value = from; toIn.value = to && to !== from ? to : '';
    lab.textContent = from ? (toIn.value ? nice(from) + ' – ' + nice(to) : nice(from)) : 'Date';
    wrap.classList.toggle('has-value', !!from);
  }
  function close() { if (pop) { pop.remove(); pop = null; btn.setAttribute('aria-expanded', 'false'); } }
  function draw() {
    if (!pop) { pop = document.createElement('div'); pop.className = 'nld-cal'; wrap.appendChild(pop); btn.setAttribute('aria-expanded', 'true'); }
    var first = new Date(vy, vm, 1), lead = (first.getDay() + 6) % 7, days = new Date(vy, vm + 1, 0).getDate();
    var h = '<div class="nld-cal__head"><button type="button" data-n="-1" aria-label="Previous month">&lsaquo;</button><strong>' + MONTHS[vm] + ' ' + vy + '</strong><button type="button" data-n="1" aria-label="Next month">&rsaquo;</button></div>';
    h += '<div class="nld-cal__grid">' + ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].map(function (d) { return '<span class="nld-cal__dow">' + d + '</span>'; }).join('');
    for (var i = 0; i < lead; i++) { h += '<span></span>'; }
    var end = to || from;
    for (var d = 1; d <= days; d++) {
      var v = iso(vy, vm, d), cls = 'nld-cal__day';
      if (from && (v === from || v === end)) { cls += ' is-edge'; }
      else if (from && end && v > from && v < end) { cls += ' is-in'; }
      h += '<button type="button" class="' + cls + '" data-d="' + v + '">' + d + '</button>';
    }
    h += '</div><div class="nld-cal__foot"><small>Click a day, or two days for a range.</small><button type="button" data-clear>Clear</button></div>';
    pop.innerHTML = h;
  }
  btn.addEventListener('click', function (e) { e.preventDefault(); if (pop) { close(); } else { draw(); } });
  wrap.addEventListener('click', function (e) {
    var n = e.target.closest('[data-n]'), d = e.target.closest('[data-d]'), c = e.target.closest('[data-clear]');
    if (n) { vm += parseInt(n.getAttribute('data-n'), 10); if (vm < 0) { vm = 11; vy--; } if (vm > 11) { vm = 0; vy++; } draw(); }
    else if (d) {
      var v = d.getAttribute('data-d');
      if (!from || (from && to && to !== from) || (from && !to && false)) { from = v; to = ''; paint(); draw(); }
      else if (v < from) { from = v; to = ''; paint(); draw(); }
      else if (v === from && !to) { to = v; paint(); close(); }
      else { to = v; paint(); close(); }
    } else if (c) { from = ''; to = ''; paint(); draw(); }
  });
  document.addEventListener('click', function (e) { if (pop && e.target.isConnected && !wrap.contains(e.target)) { close(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
})();
