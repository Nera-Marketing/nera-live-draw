# Architecture decisions

1. **Ledger separate from sessions.** Draws persist forever in custom tables; "reset" only opens a new session. Admin Results is unaffected by reset.
2. **HMAC is the winner fingerprint.** Formula taken verbatim from the demo package; the plugin owns `nera-proof.js`.
3. **Multiple winners via rounds.** Winner 1 uses the original message; winner n uses `live:listFp:n` with earlier winners excluded, so every winner is independently verifiable.
4. **Winners written through LFW** (`handle_lottery_winner`, closed type 4) to behave like a manual draw; extra winners use `create_order_for_winners` + `create_winner_logs`. The product passed in is an unsaved copy whose winner count is the current winners plus those this draw still has to record, because LFW finishes the competition and sends its winner and no-luck emails when that count is reached.
5. **Winner cleanup uses `lty_delete_lottery_winner`** (trash is not enough, see HANDOFF). Orders are cancelled, never deleted.
6. **Access = allowed user IDs setting, default `[1]`**, enforced on page and every live REST route. Result and public verify are public and PII-free.
7. **Seed is never serialised** until the draw is complete/superseded.
8. **No import/export of fingerprints/packs**; core defaults in `config/stage-defaults.php`, CMS (ACF) overrides, site data built by the backend. Stage font comes from the child theme (`--font-heading`).
9. **Mutex via `busy_at`** column prevents double draws.
10. **CMS fields are Page Components layouts, not a field group.** Layouts `NeraLiveDraw` and `NeraLiveDraws` (max 1 each) are added to the theme's `page_components` flexible content via `acf/load_field/key=field_page_components` (only offered on our own pages). Settings are read from the row (`Nera_LD_Pages::value/layout_row`). The theme cannot render unknown layouts, so the plugin prints the UI right after the components (`get_footer` fallback, or `the_content` when the page has no components). Page body stays empty. Follow-up: a theme filter for external component dirs would let the layout render in place.
