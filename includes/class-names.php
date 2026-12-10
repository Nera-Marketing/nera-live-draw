<?php
/**
 * Winner display names. The public name follows the "name format" setting; the full name and email are admin-only.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Names {

	/**
	 * @param int $ticket_id lty_lottery_ticket post ID.
	 * @return array {display, full, email, username, user_id}
	 */
	public static function for_ticket( $ticket_id ) {
		$user_id  = (int) get_post_meta( $ticket_id, 'lty_user_id', true );
		$username = (string) get_post_meta( $ticket_id, 'lty_user_name', true );
		$email    = (string) get_post_meta( $ticket_id, 'lty_user_email', true );
		$first    = '';
		$last     = '';

		if ( $user_id ) {
			$first = (string) get_user_meta( $user_id, 'first_name', true );
			$last  = (string) get_user_meta( $user_id, 'last_name', true );
			if ( '' === $first && '' === $last ) {
				$first = (string) get_user_meta( $user_id, 'billing_first_name', true );
				$last  = (string) get_user_meta( $user_id, 'billing_last_name', true );
			}
		}
		if ( '' === $first && '' === $last ) {
			$order_id = (int) get_post_meta( $ticket_id, 'lty_order_id', true );
			$order    = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
			if ( $order ) {
				$first = (string) $order->get_billing_first_name();
				$last  = (string) $order->get_billing_last_name();
			}
		}

		$full = trim( $first . ' ' . $last );
		if ( '' === $full ) {
			$full = $username;
		}

		$format = Nera_LD_Settings::get( 'name_format' );
		if ( 'username' === $format || '' === $full ) {
			$display = '' !== $username ? $username : $full;
		} elseif ( 'full' === $format ) {
			$display = $full;
		} else {
			$initial = '' !== $last ? self::initial( $last ) : '';
			$display = '' !== $first ? trim( $first . ( '' !== $initial ? ' ' . $initial . '.' : '' ) ) : $full;
		}

		return array(
			'display'  => $display,
			'full'     => $full,
			'email'    => $email,
			'username' => $username,
			'user_id'  => $user_id,
		);
	}

	/**
	 * @param string $s Surname.
	 * @return string
	 */
	private static function initial( $s ) {
		$s = trim( $s );
		return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $s, 0, 1 ) ) : strtoupper( substr( $s, 0, 1 ) );
	}
}
