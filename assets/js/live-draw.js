/* Nera Live Draw: live page. The draw console in Live mode.
   The server picks the winner; this script only sends the live number and hands the result to the stage player. */
(function () {
  'use strict';
  var C = window.NeraLD || {};
  var $ = function (s, r) { return (r || document).querySelector(s); };

  function api(path, opts) {
    opts = opts || {};
    var headers = { 'X-WP-Nonce': C.nonce, 'Accept': 'application/json' };
    var init = { method: opts.method || 'GET', headers: headers, credentials: 'same-origin' };
    if (opts.body) { headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
    return fetch(C.rest + path, init).then(function (r) {
      return r.json().then(function (j) {
        if (!r.ok) { var e = new Error(j && j.message ? j.message : 'Request failed'); e.code = j && j.code; throw e; }
        return j;
      });
    });
  }

  if (!C.console) { return; }

  /* ---- console -------------------------------------------------------- */
  var stageEl = $('#nld-stage');
  var sel = $('#nld-comp'), liveIn = $('#nld-live');
  var btnDraw = $('#nld-draw'), btnNext = $('#nld-next'); /* #nld-next is the Reset button, only rendered when multiple winners are allowed */
  var btnFull = $('#nld-full'), btnMute = $('#nld-mute'), rehearsal = $('#nld-rehearsal');
  var msg = $('#nld-msg'), proof = $('#nld-proof'), hint = $('#nld-comp-hint');
  var stage = null, draw = null, busy = false, info = null;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function say(text, bad) { msg.textContent = text || ''; msg.className = 'nld-message' + (bad ? ' is-bad' : ''); }
  function row() { var id = parseInt(sel.value, 10); return (C.comps || []).filter(function (c) { return c.product_id === id; })[0] || null; }
  function isRehearsal() { return !!(rehearsal && rehearsal.checked); }

  (C.comps || []).forEach(function (c) {
    var o = document.createElement('option');
    o.value = c.product_id;
    o.textContent = c.title;
    sel.appendChild(o);
  });
  if (!C.comps || !C.comps.length) {
    sel.innerHTML = '<option value="">No competitions added: edit this page and add them in the CMS</option>';
  }

  function fp(label, v) { return '<dt>' + esc(label) + '</dt><dd>' + esc(v) + '</dd>'; }

  function renderProof(d) {
    var h = '';
    if (!d || !C.showProof) { proof.innerHTML = ''; return; }
    h += fp('Entries', Number(d.ticket_count).toLocaleString('en-GB'));
    h += fp('Entry list fingerprint', d.list_fp);
    h += fp('Seed fingerprint', d.seed_fp);
    h += fp('Server seed', d.seed || 'hidden until the draw is complete');
    h += fp('Winners', d.picks.length + ' of ' + d.requested + (d.kind === 'rehearsal' ? ' (rehearsal)' : ''));
    d.picks.forEach(function (p) {
      h += fp('Winner ' + p.n + ' · live number', p.live);
      h += fp('Winner ' + p.n + ' · fingerprint (HMAC)', p.hmac);
      h += fp('Winner ' + p.n + ' · position', p.position + ' of ' + p.pool_count + ' (sorted ascending, from 0)');
      h += fp('Winner ' + p.n + ' · ticket', p.ticket + ' · ' + p.name + (p.order_id ? ' · order #' + p.order_id : ''));
    });
    proof.innerHTML = h + '<dt>Independent check</dt><dd id="nld-check">' + (d.seed ? 'checking…' : 'available once the draw is complete') + '</dd>';
    if (d.seed) { check(d); }
  }

  function check(d) {
    api('public/draw/' + d.id).then(function (pub) {
      var jobs = pub.picks.map(function (p) {
        return window.NeraProof.verify({ tickets: pub.tickets, serverSeed: pub.seed, liveNumber: p.live, round: p.n, exclude: p.excluded, seedFingerprint: pub.seed_fp, listFingerprint: pub.list_fp, ticket: p.ticket });
      });
      return Promise.all(jobs);
    }).then(function (res) {
      var ok = res.every(function (r) { return r.ok; });
      var el = $('#nld-check');
      if (el) { el.className = ok ? 'is-ok' : 'is-bad'; el.textContent = ok ? 'Passes in the browser: seed matches its fingerprint, list matches its fingerprint, same winner(s)' : 'FAILS'; }
    }).catch(function () {
      var el = $('#nld-check'); if (el) { el.textContent = 'not available (rehearsal draws are not public)'; }
    });
  }

  function setUi() {
    var d = draw;
    var done = d && d.status !== 'locked';
    var r = row();
    /* One winner only: a competition that already has a winner cannot be drawn again (unless the CMS says clean up and redraw). */
    var blocked = !C.allowMulti && !!(info && info.has_winners) && !!r && r.mode !== 'rerun' && !(d && d.status === 'locked' && d.picks.length > 0);
    btnDraw.disabled = blocked || !(d && d.status === 'locked') || busy || (C.showLive && !(liveIn.value || '').trim());
    if (btnNext) { btnNext.disabled = !d || busy; }
    liveIn.disabled = !!(done) || !d || blocked;
    if (blocked) { liveIn.value = ''; }
    if (d && d.ticket_count) {
      var o = sel.options[sel.selectedIndex];
      if (o && r) { o.textContent = r.title + ' (' + Number(d.ticket_count).toLocaleString('en-GB') + ' entries)'; }
    }
    hint.className = 'nld-hint nld-status' + (d && d.status === 'locked' && !blocked ? ' is-ok' : '');
    hint.textContent = blocked ? 'Already has a winner' : d ? (d.status === 'locked'
      ? 'Closed, entries locked' + (d.requested > 1 ? ' · winner ' + (d.picks.length + 1) + ' of ' + d.requested : '')
      : 'Draw complete') + (d.kind === 'rehearsal' ? ' · rehearsal' : '') : (r ? 'Locking entries…' : '');
  }

  function showIdle(d) {
    stage.reset();
    stage.setIdle(d.idle);
    renderProof(d);
  }

  function load() {
    draw = null; say('');
    var r = row();
    if (!r) { proof.innerHTML = ''; setUi(); return Promise.resolve(); }
    return api('state?product_id=' + r.product_id + (isRehearsal() ? '&rehearsal=1' : '')).then(function (s) {
      info = s.info;
      if (s.open) { draw = s.open; showIdle(draw); }
      else { stage.reset(); stage.setIdle({ title: s.info.title, meta: 'Closed, ready to draw', proofLine: '' }); proof.innerHTML = ''; }
      if (!s.info.eligible) { say('This competition is not closed, so it cannot be drawn.', true); }
      else if (!s.open) { lock(false); return; }
      setUi();
    }).catch(function (e) { say(e.message, true); setUi(); });
  }

  function lock(relock) {
    var r = row(); if (!r || busy) { return; }
    busy = true; say(''); setUi();
    api('prepare', { method: 'POST', body: { product_id: r.product_id, mode: r.mode, extra: r.extra, rehearsal: isRehearsal(), relock: !!relock } })
      .then(function (d) { draw = d; showIdle(d); say(C.showProof ? 'Entries locked. The seed fingerprint is published. ' + (C.showLive ? 'Enter the live number and press Draw.' : 'Press Draw.') : ''); })
      .catch(function (e) { say(e.message, true); })
      .then(function () { busy = false; setUi(); });
  }

  function playAll(picks, i) {
    if (i >= picks.length) { return Promise.resolve(); }
    var p = picks[i];
    return stage.play({ name: p.name, ticket: p.ticket, endMeta: p.endMeta, proofLine: p.proofLine }).then(function () { return playAll(picks, i + 1); });
  }

  function runDraw() {
    if (!draw || draw.status !== 'locked' || busy) { return; }
    var live = (liveIn.value || '').trim();
    if (C.showLive && (!/^[0-9]+$/.test(live) || live.length < C.liveMin || live.length > C.liveMax)) { say('The live number must be ' + C.liveMin + ' to ' + C.liveMax + ' digits (0-9 only).', true); liveIn.focus(); return; }
    /* Without a number to type, Draw is armed as soon as the page loads: ask before touching a competition that already has winners. */
    if (!C.showLive && draw.kind === 'live' && draw.mode !== 'fresh' && !draw.picks.length && !window.confirm(draw.mode === 'rerun'
      ? 'This competition already has winners. Drawing again removes them, cancels their orders and picks new ones. Continue?'
      : 'This competition already has a winner. Draw an additional winner?')) { return; }
    busy = true; say(''); setUi();
    api('run', { method: 'POST', body: { draw_id: draw.id, live: live } }).then(function (res) {
      draw = res.draw;
      renderProof(draw);
      return playAll(res.picks, 0).then(function () {
        say(res.done ? 'Draw complete. The seed is now public on the verification page.' : 'Winner ' + draw.picks.length + ' of ' + draw.requested + ' drawn. ' + (C.showLive ? 'Enter a new live number for the next winner.' : 'Press Draw for the next winner.'));
      });
    }).catch(function (e) { say(e.message, true); })
      .then(function () { busy = false; setUi(); });
  }

  function nextWinner() {
    if (busy) { return; }
    /* The previous draw is finished: Reset starts a new draw on the same competition (keeps the winners so far, draws another one). */
    if (!draw || draw.status !== 'locked') {
      if (!row()) { return; }
      draw = null; liveIn.value = ''; say('');
      info = Object.assign({}, info, { has_winners: true });
      lock(false);
      setTimeout(function () { liveIn.focus(); }, 600);
      return;
    }
    stage.reset(); stage.setIdle(draw.idle); liveIn.value = ''; liveIn.focus(); say(''); setUi();
  }

  stage = window.NeraDraw.mount(stageEl, C.pack, '');
  window.NeraDrawStage = stage;

  sel.addEventListener('change', load);
  if (rehearsal) { rehearsal.addEventListener('change', load); }
  btnDraw.addEventListener('click', runDraw);
  if (btnNext) { btnNext.addEventListener('click', nextWinner); }
  liveIn.addEventListener('input', setUi);
  btnFull.addEventListener('click', function () { if (document.fullscreenElement) { document.exitFullscreen(); } else if (stageEl.requestFullscreen) { stageEl.requestFullscreen(); } });
  btnMute.addEventListener('click', function () {
    var on = this.getAttribute('aria-pressed') === 'true';
    this.setAttribute('aria-pressed', on ? 'false' : 'true');
    this.textContent = on ? 'Sound on' : 'Sound off';
    stage.sound(on);
  });
  document.addEventListener('keydown', function (e) {
    if (e.target && /^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName)) { return; }
    if (e.code === 'Space') {
      /* No number to type means Draw is always armed: outside fullscreen, Space must scroll or press the focused button, not draw. */
      if (!C.showLive && !document.fullscreenElement) { return; }
      e.preventDefault(); if (!btnDraw.disabled) { runDraw(); }
    }
    else if ((e.key === 'r' || e.key === 'R') && btnNext && !btnNext.disabled) { btnNext.click(); }
    else if (e.key === 'f' || e.key === 'F') { btnFull.click(); }
  });
  liveIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); if (!btnDraw.disabled) { runDraw(); } } });
  document.addEventListener('pointerdown', function () { stage.warmAudio(); }, { once: true });

  load();
})();
