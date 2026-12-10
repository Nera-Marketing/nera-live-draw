# Handoff — Nera Live Draw 1.0.0

## State
Built and verified locally on dino.test: 17 PHP fairness tests, 7/7 PHP↔JS parity, 62 service-level end-to-end checks, browser draw + public verify, Results search, ACF popup (3 buttons).

## Not done / follow-ups
- GitHub repo `Nera-Marketing/nera-live-draw` (plugin slug/folder stays `nera-live-draw-plugin`). Release 1.0.0 cut with `release.sh`; AIO catalog entry released in AIO 1.0.6.
- Auto-lock on competition close is not implemented: locking happens at *prepare* from the Live Draw console.
- Test data on dino DB (test sessions/winners); clean backup: `D:/laragon/backups/dino/pre-live-draw-tests.sql`.
- Child theme `dino-comps-theme` has no reachable git remote.

## Gotchas
- LFW never registers `lty_publish`, so trashed winner posts still count; cleanup uses `lty_delete_lottery_winner`.
- Apache PHP is 8.3, CLI is 8.1.
- Never delete ledger rows; cleanup cancels orders (never deletes) and returns tickets to buyer status.
