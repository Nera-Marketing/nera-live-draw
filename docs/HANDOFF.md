# Handoff — Nera Live Draw 1.0.2

## State
Built and verified locally on dino.test: 17 PHP fairness tests, 7/7 PHP↔JS parity, 62 service-level end-to-end checks, browser draw + public verify, Results search, ACF popup (3 buttons).

## Releases (as of 2026-12-10)
- Live Draw: 1.0.0 (first), 1.0.1 (bundled default stage media), 1.0.2 (text ticket numbers). Repo `Nera-Marketing/nera-live-draw`.
- Nera AIO: 1.0.6 (Live Draw in catalog), 1.0.7 (plugin icons in `assets/icon-*.png`), 1.0.8 (hide Nera plugin updates from Dashboard → Updates: `Plugin_Visibility` filter moved to priority 9999 because plugins loaded after AIO inject their PUC update at priority 10).
- How to release from this Windows machine: `release.sh <version>` with (a) `rsync` of msys64 removed from PATH (it copies into an empty dir), (b) `GH_TOKEN=$(gh auth token -u nera-tannguyen)` (the active gh account `cd-tannguyen` has no write access; `git push` works through the SSH host alias `github.com-nera`), (c) local git author `Tan Nguyen <tan@neramarketing.co.uk>` (global email on this machine is another company's). AIO clone lives in `D:\tmp\nera-ref-clones\nera-all-in-one`; its `origin` must be `git@github.com-nera:Nera-Marketing/nera-all-in-one.git`.
- Stage "Could not determine if updates are available ... HTTP 403" = GitHub anonymous API rate limit on the shared server IP, not a bug. Fix: wait, or define `NERA_AIO_GITHUB_TOKEN` (read-only token) in the site's wp-config.php.

## UI decision: Option C approved (2026-12-10), implemented, not released yet
- Results filter = pill search + Search/Clear, quick chips (Today / Last 7 days / This month, plain links), date chip with calendar and a x to drop the date, summary line when filtered. Draw detail = "Draw verified" header with 3 check pills, big winner ticket block, 2-column fingerprints (`.nld-vc*` in live-draw.css, rendered by live-draws.js). Mock-ups: `docs/design-options/` (option-c.html).
- Buttons/chips follow the theme primary; only the verified header is a fixed green (#0a6b46), grey while verifying, red on failure.
- FINAL access rules (after 1.0.3): `/live-draw/` always shows the video stage + console (Live and Result mode alike) to allowed users only (admin ID 1 + IDs in Settings); everyone else gets "Access denied" (403). `/live-draw-results/` is always public. The Live/Result mode stays only to mark the live session; the settings "Visitors when the page is Live" and "Live Draws page while Live" (redirect) were removed, as were the Result heading/empty-text component fields.
- The plugin no longer prints a page title (the theme prints the page H1); the "Page title" field was removed. The Live Draw page (/live-draw/) shows "Access denied" to everyone who is not allowed, in Live AND Result mode; the "Visitors when the page is Live" setting was removed (stored key `outsider` is now ignored).

## Not done / follow-ups
- GitHub repo `Nera-Marketing/nera-live-draw` (plugin slug/folder stays `nera-live-draw-plugin`). Release 1.0.0 cut with `release.sh`; AIO catalog entry released in AIO 1.0.6.
- Auto-lock on competition close is not implemented: locking happens at *prepare* from the Live Draw console.
- Test data on dino DB (test sessions/winners); clean backup: `D:/laragon/backups/dino/pre-live-draw-tests.sql`.
- Child theme `dino-comps-theme` has no reachable git remote.

## Gotchas
- LFW never registers `lty_publish`, so trashed winner posts still count; cleanup uses `lty_delete_lottery_winner`.
- Apache PHP is 8.3, CLI is 8.1.
- Never delete ledger rows; cleanup cancels orders (never deletes) and returns tickets to buyer status.
