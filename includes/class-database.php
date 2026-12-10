<?php
/**
 * Custom tables. Sessions group draws into live shows; draws are the permanent ledger.
 * Nothing in these tables is ever deleted by the plugin (Reset only closes the open session).
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Database {

	const DB_VERSION = '1';

	public static function sessions() {
		global $wpdb;
		return $wpdb->prefix . 'nera_ld_sessions';
	}

	public static function draws() {
		global $wpdb;
		return $wpdb->prefix . 'nera_ld_draws';
	}

	/**
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$s       = self::sessions();
		$d       = self::draws();

		dbDelta(
			"CREATE TABLE {$s} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				started_at datetime NOT NULL,
				ended_at datetime NULL DEFAULT NULL,
				started_by bigint(20) unsigned NOT NULL DEFAULT 0,
				ended_by bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY ended_at (ended_at)
			) {$charset};"
		);

		// picks_json: one object per winner {n, live, hmac, position, pool_count, ticket, excluded[], ticket_id, user_id,
		// name (public display), full_name + email (admin only), order_id, winner_id, at}.
		dbDelta(
			"CREATE TABLE {$d} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				session_id bigint(20) unsigned NOT NULL DEFAULT 0,
				product_id bigint(20) unsigned NOT NULL,
				kind varchar(12) NOT NULL DEFAULT 'live',
				mode varchar(12) NOT NULL DEFAULT 'fresh',
				status varchar(14) NOT NULL DEFAULT 'locked',
				requested smallint(5) unsigned NOT NULL DEFAULT 1,
				flow varchar(12) NOT NULL DEFAULT 'sequential',
				unique_winners tinyint(1) NOT NULL DEFAULT 0,
				seed char(64) NOT NULL,
				seed_fp char(64) NOT NULL,
				list_fp char(64) NOT NULL,
				ticket_count int(10) unsigned NOT NULL DEFAULT 0,
				tickets_json longtext NOT NULL,
				owners_json longtext NULL,
				ids_json longtext NULL,
				picks_json longtext NULL,
				note text NULL,
				busy_at datetime NULL DEFAULT NULL,
				locked_at datetime NOT NULL,
				locked_by bigint(20) unsigned NOT NULL DEFAULT 0,
				drawn_at datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY product_id (product_id),
				KEY session_id (session_id),
				KEY status (status)
			) {$charset};"
		);

		update_option( 'nera_ld_db_version', self::DB_VERSION, false );
	}

	/**
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'nera_ld_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}
}
