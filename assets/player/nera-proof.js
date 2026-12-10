/* Nera Interactive Draw: provably fair draw.

   The same method Spin To Win uses, applied to a competition draw.

   1. When the competition closes, the entry list is locked. Its fingerprint
      (SHA-256 of the canonical list) is published.
   2. Before the draw, the site makes a secret random server seed and publishes
      its fingerprint (SHA-256 of the seed). The seed is now fixed and can't be
      swapped without the fingerprint changing.
   3. At the draw, a live number nobody could know in advance is added: for
      example one a viewer types into the stream comments.
   4. winner = HMAC-SHA256(key = server seed, message = live number + ":" +
      entry list fingerprint). The first 13 hex digits (52 bits) are read as
      a whole number, and the remainder after dividing by the number of
      entries is the position of the winning ticket in the sorted list.
   5. After the draw the seed is revealed. Anyone can hash it, compare it with
      the fingerprint shown before the draw, and re-run step 4 to get the same
      ticket.

   Extra winners (Nera Live Draw): see pick() below.

   Canonical entry list: every ticket number in the draw (paid and postal),
   sorted, joined with "\n". When every ticket is a plain whole number they are
   integers sorted ascending; if any ticket is text (A7, 007) all tickets are
   treated as text and sorted by UTF-8 byte order. The bias
   from taking a 52 bit number modulo the entry count is below one in a
   hundred million for any realistic draw.

   PHP produces identical results, so the server can pick and this file can
   verify (or the other way round):

     $list  = implode("\n", $tickets);            // ints, sorted ascending
     $lhash = hash('sha256', $list);
     $mac   = hash_hmac('sha256', $live . ':' . $lhash, $serverSeedHex);
     $index = hexdec(substr($mac, 0, 13)) % count($tickets);
     $winningTicket = $tickets[$index];

   In production the server seed is generated and stored on the server and
   never sent to the browser until the draw is complete. The demo page makes
   it in the browser only so the whole flow can be seen in one place. */
(function () {
  'use strict';

  var enc = new TextEncoder();

  function hex(buf) {
    var bytes = new Uint8Array(buf);
    var out = '';
    for (var i = 0; i < bytes.length; i++) { out += ('0' + bytes[i].toString(16)).slice(-2); }
    return out;
  }

  function sha256(str) {
    return crypto.subtle.digest('SHA-256', enc.encode(str)).then(hex);
  }

  function hmac(keyText, msg) {
    return crypto.subtle
      .importKey('raw', enc.encode(keyText), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign'])
      .then(function (key) { return crypto.subtle.sign('HMAC', key, enc.encode(msg)); })
      .then(hex);
  }

  function seed(bytes) {
    var a = new Uint8Array(bytes || 32);
    crypto.getRandomValues(a);
    return hex(a.buffer);
  }

  function isPlain(t) { return /^(0|[1-9][0-9]*)$/.test(String(t).trim()); }

  /* Same rules as Nera_LD_Fairness::canonical() in PHP.
     numeric mode: every ticket is a plain whole number -> integers, ascending.
     text mode:    any other ticket ("A7", "007") -> trimmed strings in UTF-8 byte order. */
  function canonical(tickets) {
    var s = tickets.map(function (t) { return String(t).trim(); });
    var numeric = s.every(isPlain);
    if (numeric) {
      return s.map(function (t) { return parseInt(t, 10); }).sort(function (a, b) { return a - b; });
    }
    var pairs = s.map(function (t) { return { t: t, b: enc.encode(t) }; });
    pairs.sort(function (x, y) {
      var n = Math.min(x.b.length, y.b.length);
      for (var i = 0; i < n; i++) { if (x.b[i] !== y.b[i]) { return x.b[i] - y.b[i]; } }
      return x.b.length - y.b.length;
    });
    return pairs.map(function (p) { return p.t; });
  }

  function listHash(tickets) {
    return sha256(canonical(tickets).join('\n'));
  }

  /* Extra winners (Nera Live Draw): round 1 is the original single-winner formula.
     Round n >= 2 hashes live + ":" + list fingerprint + ":" + n, and the pool is the
     sorted list minus `exclude` (earlier winners, and other tickets of the same player
     when the competition requires unique winners). The list fingerprint is always the
     fingerprint of the FULL locked list. */
  function pick(o) {
    var sorted = canonical(o.tickets);
    if (!sorted.length) { return Promise.reject(new Error('No entries')); }
    var round = o.round && o.round > 1 ? o.round : 1;
    var ex = {};
    (o.exclude || []).forEach(function (t) { ex[String(t).trim()] = true; });
    var pool = sorted.filter(function (t) { return !ex[String(t)]; });
    if (!pool.length) { return Promise.reject(new Error('No entries left')); }
    var lh;
    return sha256(sorted.join('\n'))
      .then(function (h) { lh = h; return hmac(o.serverSeed, String(o.liveNumber) + ':' + lh + (round > 1 ? ':' + round : '')); })
      .then(function (mac) {
        var n = parseInt(mac.slice(0, 13), 16);
        var index = n % pool.length;
        return { listHash: lh, hmac: mac, index: index, ticket: pool[index], count: pool.length, round: round };
      });
  }

  function verify(o) {
    return Promise.all([sha256(o.serverSeed), pick(o)]).then(function (r) {
      var checks = {
        seedMatchesFingerprint: r[0] === o.seedFingerprint,
        listMatchesFingerprint: !o.listFingerprint || r[1].listHash === o.listFingerprint,
        ticketMatches: String(r[1].ticket) === String(o.ticket).trim()
      };
      return {
        ok: checks.seedMatchesFingerprint && checks.listMatchesFingerprint && checks.ticketMatches,
        checks: checks,
        result: r[1]
      };
    });
  }

  window.NeraProof = {
    sha256: sha256,
    hmac: hmac,
    seed: seed,
    canonical: canonical,
    listHash: listHash,
    fingerprint: sha256,
    pick: pick,
    verify: verify
  };
})();
