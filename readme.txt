=== Nera Live Draw ===
Contributors: nera
Tags: woocommerce, lottery, live draw, competition, verifiable
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later

Verifiable live draw for Lottery for WooCommerce competitions: stage player, public verify page and a results ledger.

== Description ==

**Nera Live Draw** lets a host pick competition winners live on stream. The ticket list and a secret seed are fingerprinted (SHA-256) before the draw; the winner is HMAC-SHA256(seed, live number + list fingerprint) mapped onto the sorted ticket list. After the draw the seed is published and anyone can verify the result in the browser.

* Live Draw page (user ID 1 only while live) with Live / Result modes.
* Live Draws public page: Facebook/YouTube embed, locked fingerprints, past draws and a verify view.
* Nera Live Draw Results admin page: sessions, competitions, winners, quick search and settings.
* Winners are written through Lottery for WooCommerce (`handle_lottery_winner`).

**Requires** WooCommerce and Lottery for WooCommerce. ACF Pro is used for the Live Draw page fields.

== Installation ==

1. Activate WooCommerce, Lottery for WooCommerce and ACF Pro.
2. Upload and activate **Nera Live Draw**; two pages are created.
3. Edit the Live Draw page to choose competitions, content and stage media.

== Changelog ==

= 1.0.0 =
* New: first release.
