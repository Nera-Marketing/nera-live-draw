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
      var entries = Number(d.ticket_count).toLocaleString('en-GB') + ' ' + (Number(d.ticket_count) === 1 ? 'entry' : 'entries');
      var ICON = '<svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6z" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"/><path d="m9 12 2.2 2.2L15 10" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      function fpItem(l, v) { return '<div class="nld-vc__fp"><div class="nld-vc__k">' + esc(l) + '</div><div class="nld-vc__mono">' + esc(v) + '</div></div>'; }
      var lives = d.complete ? d.picks.map(function (p) { return p.live; }).filter(function (v, i, a) { return a.indexOf(v) === i; }) : [];
      var sub = [d.title, entries].concat(lives.length === 1 ? ['live number ' + lives[0]] : []).map(esc).join(' · ');
      var h = '<div class="nld-vc"><div class="nld-vc__head' + (d.complete ? ' is-run' : ' is-wait') + '" id="nld-vhead"><span class="nld-vc__icon">' + ICON + '</span><div class="nld-vc__title"><strong id="nld-vtitle">' + (d.complete ? 'Verifying…' : 'Draw not complete yet') + '</strong><small>' + sub + '</small></div><div class="nld-vc__pills" id="nld-vpills"></div></div><div class="nld-vc__body">';
      if (d.complete) {
        d.picks.forEach(function (p) {
          h += '<div class="nld-vc__win' + (p.n === d.focus ? ' is-on' : '') + '"><div class="nld-vc__ticket"><span class="nld-vc__k">Winner ' + esc(p.n) + '</span><b>' + esc(p.ticket) + '</b></div><div class="nld-vc__who"><strong>' + esc(p.name) + '</strong><small>Live number ' + esc(p.live) + ' · Position ' + esc(p.position) + ' of ' + esc(p.pool_count) + ' (sorted, from 0)</small><span class="nld-vc__k">Winner fingerprint</span><span class="nld-vc__mono">' + esc(p.hmac) + '</span></div></div>';
        });
      }
      h += '<details class="nld-vc__more"><summary><span>' + (d.complete ? 'Verification details' : 'Fingerprints') + '</span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></summary><div class="nld-vc__grid">' + fpItem('Entry list fingerprint', d.list_fp) + fpItem('Draw seed fingerprint', d.seed_fp) + (d.complete ? fpItem('Server seed (revealed)', d.seed) : '') + '</div>';
      if (!d.complete) { h += '<p class="nld-vc__note">The seed and the entry list are revealed as soon as the draw is complete. Keep these fingerprints: they prove neither can change.</p>'; }
      h += '</details>';
      box.className = 'nld-verify nld-verify--c';
      box.innerHTML = h + '</div></div>';
      if (!d.complete) { return; }
      return Promise.all(d.picks.map(function (p) {
        return window.NeraProof.verify({ tickets: d.tickets, serverSeed: d.seed, liveNumber: p.live, round: p.n, exclude: p.excluded, seedFingerprint: d.seed_fp, listFingerprint: d.list_fp, ticket: p.ticket });
      })).then(function (res) {
        function all(k) { return res.every(function (r) { return r.checks[k]; }); }
        var ok = res.every(function (r) { return r.ok; });
        var head = document.getElementById('nld-vhead');
        head.className = 'nld-vc__head ' + (ok ? 'is-ok' : 'is-bad');
        document.getElementById('nld-vtitle').textContent = ok ? 'Draw verified' : 'Verification failed';
        function pill(good, t) { return '<span class="nld-vc__pill">' + (good ? '✓ ' : '✗ ') + t + '</span>'; }
        document.getElementById('nld-vpills').innerHTML = pill(all('seedMatchesFingerprint'), 'Seed matches') + pill(all('listMatchesFingerprint'), 'Entry list matches') + pill(all('ticketMatches'), res.length > 1 ? 'Winners reproduced' : 'Winner reproduced');
      });
    })
    .catch(function (e) { box.innerHTML = '<p class="nld-notice nld-notice--warn">' + esc(e.message) + '</p>'; });

  /* ---- date picker: click one day = that day, click a second day = a range ---- */
  var wrap = document.querySelector('[data-nld-date]');
  if (!wrap) { return; }
  var btn = wrap.querySelector('.nld-date__btn'), lab = wrap.querySelector('.nld-date__label');
  var fromIn = wrap.querySelector('[name=from]'), toIn = wrap.querySelector('[name=to]'), xBtn = wrap.querySelector('[data-nld-date-x]');
  if (xBtn) { xBtn.addEventListener('click', function () { from = ''; to = ''; paint(); var f = wrap.closest('form'); if (f) { f.submit(); } }); }
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var pop = null, from = fromIn.value || '', to = toIn.value || '';
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(y, m, d) { return y + '-' + pad(m + 1) + '-' + pad(d); }
  function nice(v) { var p = v.split('-'); return parseInt(p[2], 10) + ' ' + MONTHS[parseInt(p[1], 10) - 1].slice(0, 3) + ' ' + p[0]; }
  var base = from ? new Date(from + 'T12:00:00') : new Date();
  var vy = base.getFullYear(), vm = base.getMonth();
  function paint() {
    fromIn.value = from; toIn.value = to && to !== from ? to : '';
    lab.textContent = from ? (toIn.value ? nice(from) + ' – ' + nice(to) : nice(from)) : 'Pick a date or range';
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
