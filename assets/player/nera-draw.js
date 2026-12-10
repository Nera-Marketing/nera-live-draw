/* Nera Interactive Draw: the player.

   One player for every client. Everything client specific lives in a draw
   pack: three video clips, a poster, a logo, a font and pack.json. Swap the
   pack and the same player runs a different client's draw.

     NeraDraw.load(el, 'packs/dino-trex/')  -> Promise<stage>
     NeraDraw.mount(el, pack, baseUrl)      -> stage

     stage.setIdle({ title, meta, proofLine })
     stage.play({ name, ticket, ticketLabel, endMeta, proofLine })  -> Promise
     stage.reset()
     stage.sound(on)
     stage.warmAudio()

   The player never picks a winner. The site picks it (see nera-proof.js and
   the plugin spec in the README) the moment Draw is pressed, then calls
   play() with the result. The clips are the same every draw; only the name,
   the ticket and the proof line change.

   Sequence: intro plays (countdown timed to its footfalls or beats) and ends
   on the reveal shot. It dissolves into the loop, which sits on the same shot
   while the label, name and ticket stamp in. After `hold` ms the loop
   dissolves into the outro and the end card comes in. Each clip sits paused
   on its first frame under the one above it, so every join is invisible.

   The root element fires events for anything that needs to follow along
   (the example recorder uses them): nd:start, nd:intro, nd:loop, nd:outro,
   nd:done. */
(function () {
  'use strict';

  var DEFAULTS = {
    cues: { count: [] },                       // ms into the intro for 3, 2, 1
    countdown: { y: 16, size: 17 },            // % of frame height, cqh
    reveal: { x: 50, y: 80, w: 30, tilt: 45, nameSize: 3.6, ticketSize: 1.9, label: 'Winner', labelY: 60, nameAt: 900, ticketAt: 1500, show: 'both' },  // show: 'both' or 'ticket'
    hold: 5200,
    crossfade: 320,
    endCard: { delay: 1300, y: 7, x: 50, w: 84 },  // delay after the outro starts; x is the centre, % of width
    brand: {
      accent: '#E8C46A', accentSoft: '#F4DCA4', text: '#F2F7F4', muted: '#A9BDB4',
      live: '#A6FF3D', bg: '#050A08', font: null, fontCss: null, logo: null
    },
    copy: {
      live: 'Live draw', eyebrow: 'Tonight’s draw', waiting: 'The draw is about to begin',
      label: 'Winner', congrats: 'Congratulations', ticket: 'Ticket'
    },
    sounds: {}
  };

  function merge(base, over) {
    var out = {};
    Object.keys(base).forEach(function (k) {
      var b = base[k];
      var o = over ? over[k] : undefined;
      if (b && typeof b === 'object' && !Array.isArray(b)) { out[k] = merge(b, o || {}); }
      else { out[k] = o === undefined ? b : o; }
    });
    Object.keys(over || {}).forEach(function (k) { if (!(k in out)) { out[k] = over[k]; } });
    return out;
  }

  function resolve(base, path) {
    if (!path) { return null; }
    if (/^(https?:)?\/\//.test(path) || /^(data|blob):/.test(path) || path.charAt(0) === '/') { return path; }
    return base + path;
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  /* ---- Sound: the clips carry their own; this only adds the stamp thud ---- */

  function makeAudio() {
    var ctx = null;
    var master;
    var on = true;
    var files = {};

    function init(urls) {
      if (ctx) { return ctx.resume(); }
      var AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) { return Promise.resolve(); }
      ctx = new AC();
      master = ctx.createGain();
      master.gain.value = on ? 0.9 : 0;
      master.connect(ctx.destination);
      Object.keys(urls || {}).forEach(function (k) {
        if (!urls[k]) { return; }
        fetch(urls[k])
          .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.arrayBuffer(); })
          .then(function (b) { return ctx.decodeAudioData(b); })
          .then(function (buf) { files[k] = buf; })
          .catch(function () { /* keep the generated thud */ });
      });
      return ctx.resume();
    }

    function stamp(ms) {
      if (!ctx) { return; }
      var t = ctx.currentTime + Math.max(0, ms) / 1000;
      if (files.stamp) {
        var s = ctx.createBufferSource();
        s.buffer = files.stamp;
        s.connect(master);
        s.start(t);
        return;
      }
      // A low sine drop plus a burst of filtered noise: weight, then impact.
      var o = ctx.createOscillator();
      o.frequency.setValueAtTime(80, t);
      o.frequency.exponentialRampToValueAtTime(32, t + 0.5);
      var g = ctx.createGain();
      g.gain.setValueAtTime(0.0001, t);
      g.gain.linearRampToValueAtTime(0.5, t + 0.004);
      g.gain.exponentialRampToValueAtTime(0.0001, t + 0.8);
      o.connect(g); g.connect(master);
      o.start(t); o.stop(t + 0.9);
      var len = Math.floor(ctx.sampleRate * 0.4);
      var buf = ctx.createBuffer(1, len, ctx.sampleRate);
      var d = buf.getChannelData(0);
      for (var i = 0, last = 0; i < len; i++) { last = (last + 0.02 * (Math.random() * 2 - 1)) / 1.02; d[i] = last * 3.5; }
      var n = ctx.createBufferSource();
      n.buffer = buf;
      var lp = ctx.createBiquadFilter();
      lp.type = 'lowpass';
      lp.frequency.value = 240;
      var ng = ctx.createGain();
      ng.gain.setValueAtTime(0.0001, t);
      ng.gain.linearRampToValueAtTime(0.6, t + 0.002);
      ng.gain.exponentialRampToValueAtTime(0.0001, t + 0.35);
      n.connect(lp); lp.connect(ng); ng.connect(master);
      n.start(t); n.stop(t + 0.4);
    }

    function setOn(v) {
      on = !!v;
      if (master) { master.gain.setTargetAtTime(on ? 0.9 : 0, ctx.currentTime, 0.05); }
    }

    return { init: init, stamp: stamp, setOn: setOn };
  }

  /* ---- Stage ------------------------------------------------------------- */

  function mount(root, packIn, base) {
    var pack = merge(DEFAULTS, packIn || {});
    base = base || '';
    var clips = pack.clips || {};
    var B = pack.brand;
    var C = pack.copy;
    var R = pack.reveal;
    var audio = makeAudio();
    var stampUrls = {};
    Object.keys(pack.sounds || {}).forEach(function (k) { stampUrls[k] = resolve(base, pack.sounds[k]); });

    if (B.font && B.font.src && window.FontFace) {
      var face = new FontFace(B.font.family, 'url(' + resolve(base, B.font.src) + ')', { weight: B.font.weight || '400 800' });
      face.load().then(function (f) { document.fonts.add(f); }).catch(function () { /* system font */ });
    }

    root.classList.add('nd-stage');
    var vars = {
      '--nd-accent': B.accent, '--nd-accent-soft': B.accentSoft, '--nd-text': B.text,
      '--nd-muted': B.muted, '--nd-live': B.live, '--nd-bg': B.bg,
      '--nd-font': B.fontCss ? B.fontCss : (B.font && B.font.family ? '"' + B.font.family + '", system-ui, sans-serif' : 'system-ui, sans-serif'),
      '--nd-count-y': pack.countdown.y + '%', '--nd-count-size': pack.countdown.size + 'cqh',
      '--nd-rx': R.x + '%', '--nd-ry': R.y + '%', '--nd-rw': R.w + '%', '--nd-rtilt': R.tilt + 'deg',
      '--nd-name-size': R.nameSize + 'cqw', '--nd-ticket-size': R.ticketSize + 'cqw',
      '--nd-label-y': R.labelY + '%', '--nd-end-y': pack.endCard.y + '%',
      '--nd-logo-w': (B.logoWidth || 6.4) + 'cqw',
      '--nd-end-x': pack.endCard.x + '%', '--nd-end-w': pack.endCard.w + '%'
    };
    Object.keys(vars).forEach(function (k) { root.style.setProperty(k, vars[k]); });

    function video(cls, src, extra) {
      return src ? '<video class="nd-v ' + cls + '" src="' + esc(resolve(base, src)) + '" playsinline preload="auto"' + (extra || '') + '></video>' : '';
    }

    root.innerHTML =
      '<div class="nd-frame" data-state="idle">' +
        '<div class="nd-video">' +
          video('nd-v--outro', clips.outro) +
          video('nd-v--loop', clips.loop, ' loop') +
          video('nd-v--intro', clips.intro, clips.poster ? ' poster="' + esc(resolve(base, clips.poster)) + '"' : '') +
          video('nd-v--idle', clips.idle, ' loop muted autoplay') +
        '</div>' +
        '<div class="nd-hud">' +
          '<div class="nd-live">' + esc(C.live) + '</div>' +
          (B.logo ? '<img class="nd-logo" alt="" src="' + esc(resolve(base, B.logo)) + '">' : '') +
          '<div class="nd-idle"><div class="nd-idle__eyebrow">' + esc(C.eyebrow) + '</div><div class="nd-idle__title"></div><div class="nd-idle__meta"></div></div>' +
          '<div class="nd-press">' + esc(C.waiting) + '</div>' +
          '<div class="nd-count"></div>' +
          '<div class="nd-label">' + esc(R.label || C.label) + '</div>' +
          '<div class="nd-reveal' + (R.show === 'ticket' ? ' nd-reveal--ticket' : '') + '"><div class="nd-reveal__name"></div><div class="nd-reveal__ticket"></div></div>' +
          '<div class="nd-end"><div class="nd-end__eyebrow">' + esc(C.congrats) + '</div><div class="nd-end__name"></div><div class="nd-end__ticket"></div></div>' +
          '<div class="nd-proof"></div>' +
        '</div>' +
      '</div>';

    var $ = function (s) { return root.querySelector(s); };
    var frameEl = $('.nd-frame');
    var vIntro = $('.nd-v--intro');
    var vLoop = $('.nd-v--loop');
    var vOutro = $('.nd-v--outro');
    var vIdle = $('.nd-v--idle');
    var count = $('.nd-count');
    var label = $('.nd-label');
    var nameEl = $('.nd-reveal__name');
    var ticketEl = $('.nd-reveal__ticket');
    var end = $('.nd-end');
    var proof = $('.nd-proof');
    var videos = [vIntro, vLoop, vOutro, vIdle].filter(Boolean);

    var timers = [];
    var finish = null;
    var busy = false;
    var muted = false;

    function at(ms, fn) { timers.push(window.setTimeout(fn, ms)); }
    function emit(name) { root.dispatchEvent(new CustomEvent('nd:' + name)); }

    function start(v) {
      v.muted = muted || v === vIdle;
      var p = v.play();
      // A browser that refuses sound still gets the pictures.
      if (p && p.catch) { p.catch(function () { v.muted = true; v.play(); }); }
    }

    // Joins land on the same shot, but rain and grain differ frame to frame.
    // A short dissolve hides that where a hard cut would flicker.
    function crossfade(top) {
      return top.animate([{ opacity: 1 }, { opacity: 0 }], { duration: pack.crossfade, easing: 'ease-out', fill: 'forwards' });
    }

    function showCount(n) {
      count.textContent = n;
      count.animate([
        { opacity: 0, transform: 'scale(1.5)', filter: 'blur(6px)' },
        { opacity: 1, transform: 'scale(1)', filter: 'blur(0)', offset: 0.22 },
        { opacity: 1, transform: 'scale(0.96)', offset: 0.75 },
        { opacity: 0, transform: 'scale(0.9)' }
      ], { duration: 1150, easing: 'cubic-bezier(0.2, 0.85, 0.3, 1)', fill: 'forwards' });
    }

    function stampIn(el) {
      el.animate([
        { opacity: 0, transform: 'scale(1.7)', filter: 'blur(5px)' },
        { opacity: 1, transform: 'scale(1)', filter: 'blur(0)', offset: 0.35 },
        { opacity: 1, transform: 'scale(1)' }
      ], { duration: 420, easing: 'cubic-bezier(0.2, 0.85, 0.3, 1)', fill: 'forwards' });
    }

    function fadeIn(el, ms) {
      el.animate([
        { opacity: 0, transform: 'translateY(1.5cqh)' },
        { opacity: 1, transform: 'translateY(0)' }
      ], { duration: ms || 700, easing: 'cubic-bezier(0.16, 1, 0.3, 1)', fill: 'forwards' });
    }

    // Long names step down until they fit the reveal area.
    function fit(el, startCqw, minCqw) {
      var size = startCqw;
      el.style.fontSize = size + 'cqw';
      var box = el.parentElement.clientWidth;
      while (el.scrollWidth > box && size > minCqw) {
        size -= 0.1;
        el.style.fontSize = size.toFixed(2) + 'cqw';
      }
    }

    function setIdle(o) {
      $('.nd-idle__title').textContent = o.title || '';
      $('.nd-idle__meta').textContent = o.meta || '';
      proof.innerHTML = o.proofLine || '';
    }

    function play(o) {
      if (busy) { return Promise.reject(new Error('A draw is already running')); }
      reset(true);
      busy = true;
      frameEl.dataset.state = 'running';
      emit('start');

      // show: 'ticket' puts only the ticket number on the reveal surface; the
      // name waits for the end card.
      var ticketOnly = R.show === 'ticket';
      nameEl.textContent = ticketOnly ? '' : (o.name || '');
      ticketEl.textContent = ticketOnly ? String(o.ticket || '') : (o.ticketLabel || (C.ticket + ' ' + (o.ticket || '')));
      $('.nd-end__name').textContent = o.name || '';
      $('.nd-end__ticket').innerHTML = esc(C.ticket) + ' <b>' + esc(o.ticket || '') + '</b>' + (o.endMeta ? ' · ' + esc(o.endMeta) : '');

      // Never let the sound hold up the draw.
      var audioReady = Promise.race([
        audio.init(stampUrls),
        new Promise(function (r) { window.setTimeout(r, 400); })
      ]);

      return audioReady.then(function () {
        return new Promise(function (resolveDone) {
          finish = resolveDone;

          vIntro.onplaying = function () {
            vIntro.onplaying = null;
            emit('intro');
            var labels = pack.cues.count.length ? pack.cues.count.map(function (_, i, a) { return String(a.length - i); }) : [];
            pack.cues.count.forEach(function (ms, i) { at(ms, function () { showCount(labels[i]); }); });
          };

          vIntro.onended = function () {
            emit('loop');
            start(vLoop);
            crossfade(vIntro);
            at(500, function () { fadeIn(label, 600); });
            if (!ticketOnly) {
              audio.stamp(R.nameAt);
              at(R.nameAt, function () { fit(nameEl, R.nameSize, R.nameSize / 2); stampIn(nameEl); });
            }
            var ticketAt = ticketOnly ? R.nameAt : R.ticketAt;
            audio.stamp(ticketAt);
            at(ticketAt, function () { fit(ticketEl, R.ticketSize, R.ticketSize / 2); stampIn(ticketEl); });
            at(pack.hold, function () {
              emit('outro');
              start(vOutro);
              crossfade(vLoop).onfinish = function () { vLoop.pause(); };
              label.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 400, fill: 'forwards' });
              at(pack.endCard.delay, function () {
                fadeIn(end, 900);
                proof.innerHTML = o.proofLine || '';
                frameEl.dataset.state = 'done';
              });
            });
          };

          vOutro.onended = function () {
            busy = false;
            finish = null;
            emit('done');
            resolveDone();
          };

          if (vIdle) { crossfade(vIdle).onfinish = function () { vIdle.pause(); }; }
          start(vIntro);
        });
      });
    }

    function reset(keepBusy) {
      timers.forEach(window.clearTimeout);
      timers = [];
      if (finish) { finish(); finish = null; }
      videos.forEach(function (v) {
        v.pause();
        v.onended = null;
        v.onplaying = null;
        v.getAnimations().forEach(function (a) { a.cancel(); });
        try { v.currentTime = 0; } catch (e) { /* not loaded yet */ }
      });
      if (vIdle) { start(vIdle); }
      [count, label, end, nameEl, ticketEl].forEach(function (el) {
        el.getAnimations().forEach(function (a) { a.cancel(); });
      });
      if (!keepBusy) {
        busy = false;
        frameEl.dataset.state = 'idle';
      }
    }

    return {
      setIdle: setIdle,
      play: play,
      reset: function () { reset(false); },
      sound: function (on) {
        muted = !on;
        audio.setOn(on);
        [vIntro, vLoop, vOutro].forEach(function (v) { if (v) { v.muted = muted; } });
      },
      warmAudio: function () { return audio.init(stampUrls); },
      pack: pack,
      frame: frameEl
    };
  }

  function load(root, packUrl) {
    var base = packUrl.replace(/[^/]*$/, '');
    if (!/\.json$/.test(packUrl)) { base = packUrl.replace(/\/?$/, '/'); packUrl = base + 'pack.json'; }
    return fetch(packUrl)
      .then(function (r) { if (!r.ok) { throw new Error('Pack not found: ' + packUrl); } return r.json(); })
      .catch(function (err) {
        // Opened from disk (file://): fall back to the pack embedded by packs/<name>/pack.js
        var packs = window.NeraDrawPacks || {};
        var embedded = packs[base] || packs[base.replace(/^\.\//, '')];
        if (embedded) { return embedded; }
        throw err;
      })
      .then(function (pack) { return mount(root, pack, base); });
  }

  window.NeraDraw = { mount: mount, load: load, defaults: DEFAULTS };
})();
