# Nera Live Draw — context & glossary

Plugin slug `nera-live-draw-plugin`, REST namespace `nera-live-draw/v1`, option `nera_ld_settings`, tables `wp_nera_ld_sessions` / `wp_nera_ld_draws`.

## Glossary
- **Competition** – a Lottery for WooCommerce product (`lty_lottery`), eligible when closed/failed.
- **Entries / ticket list** – sorted, canonical list of ticket numbers (buyer status) of a competition. Locked at *prepare*.
- **Entries fingerprint (list_fp)** – SHA-256 of the canonical list. Published at lock.
- **Seed** – random secret generated at lock; only `seed_fp` (SHA-256) is public until the draw is complete.
- **Live number** – integer typed by the host (viewer chosen), `live_min..live_max` digits. With `show_live` off the field is hidden and the server derives it from the seed, entries fingerprint and round (`live_max` digits), so a retry never changes the winner.
- **Winner fingerprint** – the HMAC-SHA256 itself. Round 1: `HMAC(seed, "live:listFp")`; extra winners use round n `"live:listFp:n"` with earlier winners excluded.
- **Position** – `HMAC (as big int) mod pool_count` into the sorted (post-exclusion) list.
- **Session** – a Live Draw run (`wp_nera_ld_sessions`). "Reset session data" opens a new empty session; nothing is deleted.
- **Draw (ledger row)** – one per competition attempt in `wp_nera_ld_draws`; never deleted. Status: locked / complete / superseded / cancelled. Kind: live / rehearsal. Mode: fresh / rerun / additional.
- **Mode** – frontend page state *Live* (allowed users only) or *Result* (public winners of the open session).

## Code map
- `includes/class-fairness.php` ↔ `assets/player/nera-proof.js` must stay byte-identical in maths (`tests/fairness-test.php`, `tests/compare-js.mjs`).
- `class-draw-service.php` prepare/run/view; `class-winner-writer.php` LFW writes/cleanup; `class-pool.php` ticket collection.
- `class-stage-config.php` + `config/stage-defaults.php` core defaults; ACF (`class-acf-fields.php`) overrides.
- `class-rest.php` all endpoints; guarded by `Nera_LD_Access` except `public/draw/{id}` (no PII).
- Admin: `includes/admin/class-admin.php`, `assets/js/admin-results.js`, `admin-popup.js`.

## Operations
- `wp nera-live-draw seed-media <dir>` imports Dino's T-Rex videos/poster/logo into the Media Library and assigns the ACF fields (one-time; zip does not bundle videos).
- `wp nera-live-draw status`.

## Default stage media (added after 1.0.0)
- `assets/default-media/` ships intro/loop/outro (Dino T-Rex demo), poster and logo (~21 MB total).
- `Nera_LD_Default_Media::seed()` (class-default-media.php) runs on activation and once from `admin_init` (flag option `nera_ld_media_seeded`): sideloads the files into the Media Library and fills ONLY empty fields of the Nera Live Draw component. Never overwrites CMS choices. Clients replace them in the CMS.
- Fixes the "Stage videos missing" notice on fresh installs (e.g. staging). `wp nera-live-draw seed-media <dir>` remains for custom packs.

## Text ticket numbers (added after 1.0.1)
- Some Lottery for WooCommerce sites use text tickets (`A7`, `007`, `AB-12`). `Nera_LD_Fairness::canonical()` now has two modes, derived from the list itself (nothing extra stored):
  - numeric: every ticket is a plain whole number -> ints ascending (identical to 1.0.0/1.0.1, so old draws still verify);
  - text: any other ticket -> ALL tickets are trimmed text, sorted by UTF-8 byte order (`sort(SORT_STRING)` in PHP, byte comparison in `nera-proof.js`). Empty tickets, line breaks and duplicates are still rejected.
- Pick / exclusion lists store a ticket as int when it is a plain whole number, else as text (`Nera_LD_Fairness::normalize()`); comparisons are always done as strings. `tests/fairness-test.php` + `tests/compare-js.mjs` cover PHP/JS parity incl. Unicode.
