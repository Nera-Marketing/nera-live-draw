// node tests/compare-js.mjs vectors.json  -> checks assets/player/nera-proof.js gives the same results as PHP
import fs from 'fs'; import vm from 'vm'; import path from 'path'; import { fileURLToPath } from 'url';
const here = path.dirname(fileURLToPath(import.meta.url));
const src = fs.readFileSync(path.join(here, '../assets/player/nera-proof.js'), 'utf8');
const ctx = { window: {}, crypto: globalThis.crypto, TextEncoder, Uint8Array, Promise, parseInt, isNaN, String }; vm.createContext(ctx); vm.runInContext(src, ctx);
const P = ctx.window.NeraProof; const v = JSON.parse(fs.readFileSync(process.argv[2], 'utf8')); let ok = 0;
for (const x of v) {
  const r = await P.pick({ tickets: x.t, serverSeed: x.seed, liveNumber: x.live, round: x.round, exclude: x.exclude });
  const same = r.listHash === x.php.list_hash && r.hmac === x.php.hmac && r.index === x.php.position && String(r.ticket) === String(x.php.ticket) && r.count === x.php.pool_count && (await P.sha256(x.seed)) === x.seedfp;
  console.log(x.t.length + ' tickets live=' + JSON.stringify(x.live) + ' round=' + x.round + ' ticket=' + r.ticket, same ? 'MATCH' : 'MISMATCH'); if (same) ok++;
}
console.log(ok + '/' + v.length); process.exit(ok === v.length ? 0 : 1);
