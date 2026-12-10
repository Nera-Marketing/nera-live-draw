<?php
/**
 * Who may use the live console and the admin results screen. Default: user ID 1 only (Settings → allowed users).
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Access {

	/**
	 * @param int|null $user_id Defaults to the current user.
	 * @return bool
	 */
	public static function allowed( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( $user_id <= 0 ) {
			return false;
		}
		$list = (array) Nera_LD_Settings::get( 'allowed_users' );
		return in_array( $user_id, array_map( 'intval', $list ), true );
	}

	/**
	 * REST permission callback: logged in, allowed user, valid REST nonce (cookie auth requires it).
	 *
	 * @return bool|WP_Error
	 */
	public static function rest_permission() {
		if ( ! self::allowed() ) {
			return new WP_Error( 'nera_ld_forbidden', __( 'You are not allowed to run live draws.', 'nera-live-draw' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
		}
		return true;
	}
}
