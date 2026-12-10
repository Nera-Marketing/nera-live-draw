<?php
/**
 * Live sessions. A session is one live show. "Reset" closes the open session and starts a fresh empty one,
 * so the Result page starts clean while every draw stays in the ledger.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Sessions {

	/**
	 * @return int Open session id, or 0 (never creates one; safe for public pages).
	 */
	public static function open_id() {
		global $wpdb;
		$t = Nera_LD_Database::sessions();
		return (int) $wpdb->get_var( "SELECT id FROM {$t} WHERE ended_at IS NULL ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * @return int Open session id (creates one if none).
	 */
	public static function current_id() {
		global $wpdb;
		$t  = Nera_LD_Database::sessions();
		$id = self::open_id();
		if ( $id ) {
			return $id;
		}
		$wpdb->insert(
			$t,
			array(
				'started_at'  => gmdate( 'Y-m-d H:i:s' ),
				'started_by'  => get_current_user_id(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Close the open session and open a new empty one.
	 *
	 * @return int New session id.
	 */
	public static function reset() {
		global $wpdb;
		$t = Nera_LD_Database::sessions();
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET ended_at = %s, ended_by = %d WHERE ended_at IS NULL", gmdate( 'Y-m-d H:i:s' ), get_current_user_id() ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return self::current_id();
	}
}
