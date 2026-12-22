<?php
/**
 * The only place that writes winners into Lottery for WooCommerce.
 *
 * - fresh / rerun: LTY_Lottery_Winner::handle_lottery_winner() exactly like the manual draw (closed type "4"), told how many
 *                  winners this draw has so the competition finishes (and LFW sends its emails) on the last one.
 * - additional   : the competition is already finished, so handle_lottery_winner() would return early; we call the
 *                  two lower-level methods it uses, which leaves the earlier winners and the finished status alone.
 * - cleanup      : removes the earlier winners of a competition (rerun). Winner logs are deleted with LFW's own API
 *                  (details are kept in the ledger note), tickets return
 *                  to "buyer", winner orders are CANCELLED (never deleted), the competition goes back to "closed".
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Winner_Writer {

	/**
	 * @param int    $product_id Product ID.
	 * @param int    $ticket_id  Winning ticket post ID.
	 * @param string $mode       fresh|rerun|additional.
	 * @param int    $remaining  Winners this draw still has to record, this one included.
	 * @return array|WP_Error {winner_id, order_id}
	 */
	public static function commit( $product_id, $ticket_id, $mode, $remaining ) {
		$product = wc_get_product( $product_id );
		$ticket  = lty_get_lottery_ticket( $ticket_id );
		if ( ! lty_is_lottery_product( $product ) || ! is_object( $ticket ) ) {
			return new WP_Error( 'nera_ld_commit', __( 'Competition or ticket could not be loaded.', 'nera-live-draw' ) );
		}

		if ( 'additional' === $mode ) {
			$order_id  = LTY_Lottery_Winner::create_order_for_winners( $ticket->get_user_id(), $product, $ticket );
			$winner_id = LTY_Lottery_Winner::create_winner_logs( $order_id, $product, $ticket );
			if ( ! $winner_id ) {
				return new WP_Error( 'nera_ld_commit', __( 'The winner could not be recorded.', 'nera-live-draw' ) );
			}
			return array(
				'winner_id' => (int) $winner_id,
				'order_id'  => (int) $order_id,
			);
		}

		$before = (array) lty_get_lottery_winners_by_product_id( $product_id );
		// LFW finishes a competition once its own winner count is reached, then refuses more winners and emails everyone else
		// that they lost. The draw's count can differ (Settings), so override it on a copy that is never saved.
		$counted = clone $product;
		$counted->set_lty_winners_count( count( (array) $product->get_current_winner_ids() ) + (int) $remaining );
		LTY_Lottery_Winner::handle_lottery_winner( array( $ticket_id ), $counted, '4' );
		$after = (array) lty_get_lottery_winners_by_product_id( $product_id );
		$new   = array_values( array_diff( $after, $before ) );

		if ( ! $new ) {
			return new WP_Error( 'nera_ld_commit', __( 'Lottery for WooCommerce did not record a winner for this ticket.', 'nera-live-draw' ) );
		}
		$winner_id = (int) end( $new );
		$winner    = lty_get_lottery_winner( $winner_id );
		return array(
			'winner_id' => $winner_id,
			'order_id'  => is_object( $winner ) ? (int) $winner->get_order_id() : 0,
		);
	}

	/**
	 * @param int $product_id Product ID.
	 * @return array Summary of what was removed.
	 */
	public static function cleanup( $product_id ) {
		$product = wc_get_product( $product_id );
		$summary = array(
			'winners' => array(),
			'orders'  => array(),
		);
		if ( ! lty_is_lottery_product( $product ) ) {
			return $summary;
		}

		foreach ( (array) $product->get_current_winner_ids() as $winner_id ) {
			$winner = lty_get_lottery_winner( $winner_id );
			if ( ! is_object( $winner ) ) {
				continue;
			}
			$number   = (string) $winner->get_lottery_ticket_number();
			$order_id = (int) $winner->get_order_id();

			$ticket_ids = get_posts(
				array(
					'post_type'      => LTY_Register_Post_Types::LOTTERY_TICKET_POSTTYPE,
					'post_status'    => Nera_LD_Pool::STATUS_WINNER,
					'post_parent'    => $product->get_lottery_id(),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => 'lty_ticket_number',
							'value' => $number,
						),
					),
				)
			);
			foreach ( $ticket_ids as $tid ) {
				$t = lty_get_lottery_ticket( $tid );
				if ( is_object( $t ) ) {
					$t->update_status( Nera_LD_Pool::STATUS_BUYER );
				}
			}

			if ( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order && ! in_array( $order->get_status(), array( 'cancelled', 'refunded' ), true ) ) {
					$order->update_status( 'cancelled', __( 'Cancelled by Nera Live Draw: the competition was re-drawn and this winner was removed.', 'nera-live-draw' ) );
					$summary['orders'][] = $order_id;
				}
			}

			// Lottery for WooCommerce never registers its winner post status, so a trashed winner would still be listed
			// and counted by its own queries. Use its own delete API; the details are kept in our ledger (summary below).
			$summary['winners'][] = array(
				'winner_id' => (int) $winner_id,
				'ticket'    => $number,
				'order_id'  => $order_id,
				'name'      => (string) $winner->get_user_name(),
				'user_id'   => (int) $winner->get_user_id(),
			);
			lty_delete_lottery_winner( $winner_id );
		}

		$product->update_post_meta( 'lty_lottery_status', 'lty_lottery_closed' );
		$product->update_post_meta( 'lty_finished_date', '' );
		$product->update_post_meta( 'lty_finished_date_gmt', '' );
		clean_post_cache( $product_id );
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}
		return $summary;
	}
}
