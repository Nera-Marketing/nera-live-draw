<?php
/**
 * Builds the entry list for a competition from the Lottery for WooCommerce data, using the same ticket
 * selection as the plugin's own manual draw (lty_get_valid_winner_lottery_tickets).
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Pool {

	const STATUS_BUYER  = 'lty_ticket_buyer';
	const STATUS_WINNER = 'lty_ticket_winner';

	/**
	 * Map of the lottery plugin's status meta to our short names.
	 *
	 * @param int $product_id Product ID.
	 * @return string closed|failed|finished|started|other
	 */
	public static function status( $product_id ) {
		$raw = (string) get_post_meta( $product_id, '_lty_lottery_status', true );
		$map = array(
			'lty_lottery_closed'   => 'closed',
			'lty_lottery_failed'   => 'failed',
			'lty_lottery_finished' => 'finished',
			'lty_lottery_started'  => 'started',
		);
		return isset( $map[ $raw ] ) ? $map[ $raw ] : 'other';
	}

	/**
	 * @param object $product        Lottery product.
	 * @param bool   $include_winners Include tickets that already won (re-run and rehearsal).
	 * @return array {numbers:int[]|string[], ids:array<int,int>, owners:array<int,string>}
	 */
	public static function collect( $product, $include_winners = false ) {
		$ids = (array) lty_get_valid_winner_lottery_tickets( $product );

		if ( $include_winners ) {
			$args = array(
				'post_type'      => LTY_Register_Post_Types::LOTTERY_TICKET_POSTTYPE,
				'post_status'    => self::STATUS_WINNER,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'post_parent'    => $product->get_lottery_id(),
			);
			if ( false !== $product->get_lty_relisted_date_gmt() ) {
				$args['date_query'][] = array(
					'column' => 'post_date_gmt',
					'after'  => $product->get_lty_relisted_date_gmt(),
				);
			}
			$ids = array_merge( $ids, (array) get_posts( $args ) );
		}

		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		return self::describe( $ids );
	}

	/**
	 * @param int[] $ids Ticket post IDs.
	 * @return array
	 */
	public static function describe( array $ids ) {
		global $wpdb;
		$numbers = array();
		$by_id   = array();
		$owners  = array();
		$keys    = array( 'lty_ticket_number', 'lty_user_id', 'lty_user_email' );
		$meta    = array();

		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$in   = implode( ',', array_map( 'intval', $chunk ) );
			$rows = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$in}) AND meta_key IN ('" . implode( "','", $keys ) . "')" ); // phpcs:ignore WordPress.DB.PreparedSQL
			foreach ( (array) $rows as $r ) {
				$meta[ (int) $r->post_id ][ $r->meta_key ] = $r->meta_value;
			}
		}

		foreach ( $ids as $id ) {
			$num = isset( $meta[ $id ]['lty_ticket_number'] ) ? trim( (string) $meta[ $id ]['lty_ticket_number'] ) : '';
			if ( '' === $num ) {
				continue;
			}
			$uid   = isset( $meta[ $id ]['lty_user_id'] ) ? (int) $meta[ $id ]['lty_user_id'] : 0;
			$email = isset( $meta[ $id ]['lty_user_email'] ) ? strtolower( trim( (string) $meta[ $id ]['lty_user_email'] ) ) : '';

			$numbers[]              = $num;
			$by_id[ $num ]          = $id;
			$owners[ $num ]         = $uid ? 'u:' . $uid : ( $email ? 'e:' . $email : 't:' . $id );
		}

		return array(
			'numbers' => $numbers,
			'ids'     => $by_id,
			'owners'  => $owners,
		);
	}
}
