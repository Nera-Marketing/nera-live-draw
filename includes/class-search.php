<?php
/**
 * Data for the admin "Nera Live Draw Results" screen: sessions → competitions (draws) → winners, with a quick search
 * across every stored value (names, emails, tickets, live numbers, fingerprints, order IDs, dates...).
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Search {

	const PER_PAGE = 10; // Sessions per page.

	/**
	 * @param string $q    Search text ('' = everything).
	 * @param int    $page 1-based page of sessions.
	 * @return array
	 */
	public static function results( $q, $page = 1 ) {
		global $wpdb;
		$q  = trim( (string) $q );
		$dt = Nera_LD_Database::draws();
		$st = Nera_LD_Database::sessions();

		$rows = $wpdb->get_results( "SELECT * FROM {$dt} WHERE status <> 'cancelled' ORDER BY id DESC LIMIT 3000", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$sess = array();
		foreach ( (array) $wpdb->get_results( "SELECT * FROM {$st} ORDER BY id DESC", ARRAY_A ) as $s ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$sess[ (int) $s['id'] ] = $s;
		}

		$groups = array();
		$hits   = 0;
		foreach ( (array) $rows as $row ) {
			$matched = array();
			if ( '' !== $q ) {
				$matched = self::match( $row, $q, isset( $sess[ (int) $row['session_id'] ] ) ? $sess[ (int) $row['session_id'] ] : null );
				if ( ! $matched ) {
					continue;
				}
			}
			$hits++;
			$sid = (int) $row['session_id'];
			if ( ! isset( $groups[ $sid ] ) ) {
				$groups[ $sid ] = array(
					'id'         => $sid,
					'started_at' => $sid && isset( $sess[ $sid ] ) ? $sess[ $sid ]['started_at'] : null,
					'ended_at'   => $sid && isset( $sess[ $sid ] ) ? $sess[ $sid ]['ended_at'] : null,
					'open'       => $sid && isset( $sess[ $sid ] ) && null === $sess[ $sid ]['ended_at'],
					'draws'      => array(),
				);
			}
			$groups[ $sid ]['draws'][] = self::draw_view( $row, $matched );
		}

		// Sessions newest first; "locked, not drawn yet" (id 0) last.
		krsort( $groups );
		if ( isset( $groups[0] ) ) {
			$z = $groups[0];
			unset( $groups[0] );
			$groups[0] = $z;
		}
		$list  = array_values( $groups );
		$total = count( $list );
		$list  = array_slice( $list, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );

		foreach ( $list as &$g ) {
			$g['winners'] = 0;
			foreach ( $g['draws'] as $d ) {
				if ( 'live' === $d['kind'] && in_array( $d['status'], array( 'complete', 'superseded' ), true ) ) {
					$g['winners'] += count( $d['picks'] );
				}
			}
		}
		unset( $g );

		return array(
			'q'        => $q,
			'page'     => $page,
			'pages'    => (int) max( 1, ceil( $total / self::PER_PAGE ) ),
			'sessions' => $list,
			'sessions_total' => $total,
			'draws_total'    => $hits,
			'tz'       => wp_timezone_string(),
		);
	}

	/**
	 * @param array $row  Draw row.
	 * @param array $matched Matched field labels.
	 * @return array
	 */
	private static function draw_view( array $row, array $matched ) {
		$v           = Nera_LD_Draw_Service::view( $row, true );
		$v['matched'] = $matched;
		unset( $v['idle'] );
		$v['verify'] = null;
		if ( in_array( $row['status'], array( 'complete', 'superseded' ), true ) ) {
			$res         = Nera_LD_Fairness::verify(
				array(
					'tickets' => (array) json_decode( $row['tickets_json'], true ),
					'seed'    => $row['seed'],
					'seed_fp' => $row['seed_fp'],
					'list_fp' => $row['list_fp'],
					'picks'   => (array) json_decode( $row['picks_json'], true ),
				)
			);
			$v['verify'] = array( 'ok' => (bool) $res['ok'], 'checks' => $res['checks'] );
		}
		return $v;
	}

	/**
	 * Which fields of this draw contain $q?
	 *
	 * @param array      $row     Draw row.
	 * @param array|null $session Session row.
	 * @return string[] Labels of the matching fields.
	 */
	private static function match( array $row, $q, $session ) {
		$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q ) : strtolower( $q );
		$has    = static function ( $v ) use ( $needle ) {
			$v = (string) $v;
			return '' !== $v && false !== strpos( function_exists( 'mb_strtolower' ) ? mb_strtolower( $v ) : strtolower( $v ), $needle );
		};
		$out      = array();
		$complete = in_array( $row['status'], array( 'complete', 'superseded' ), true );

		$fields = array(
			__( 'Competition', 'nera-live-draw' )              => html_entity_decode( get_the_title( (int) $row['product_id'] ), ENT_QUOTES, 'UTF-8' ),
			__( 'Product ID', 'nera-live-draw' )               => (string) $row['product_id'],
			__( 'Draw ID', 'nera-live-draw' )                  => '#' . $row['id'],
			__( 'Session', 'nera-live-draw' )                  => '#' . $row['session_id'],
			__( 'Entries fingerprint', 'nera-live-draw' )      => $row['list_fp'],
			__( 'Draw (seed) fingerprint', 'nera-live-draw' )  => $row['seed_fp'],
			__( 'Status', 'nera-live-draw' )                   => $row['status'] . ' ' . $row['kind'],
			__( 'Date', 'nera-live-draw' )                     => wp_date( 'j M Y H:i d/m/Y Y-m-d', strtotime( ( $row['drawn_at'] ? $row['drawn_at'] : $row['locked_at'] ) . ' UTC' ) ),
		);
		if ( $complete ) {
			$fields[ __( 'Seed', 'nera-live-draw' ) ] = $row['seed']; // The seed is searchable only once revealed.
		}
		foreach ( $fields as $label => $value ) {
			if ( $has( $value ) ) {
				$out[] = $label;
			}
		}

		foreach ( (array) json_decode( $row['picks_json'], true ) as $p ) {
			$pf = array(
				__( 'Winner name', 'nera-live-draw' )          => ( isset( $p['name'] ) ? $p['name'] : '' ) . ' ' . ( isset( $p['full_name'] ) ? $p['full_name'] : '' ),
				__( 'Winner email', 'nera-live-draw' )         => isset( $p['email'] ) ? $p['email'] : '',
				__( 'Winning ticket', 'nera-live-draw' )       => (string) $p['ticket'],
				__( 'Live number', 'nera-live-draw' )          => (string) $p['live'],
				__( 'Winner fingerprint (HMAC)', 'nera-live-draw' ) => $p['hmac'],
				__( 'Order', 'nera-live-draw' )                => isset( $p['order_id'] ) ? '#' . $p['order_id'] . ' ' . $p['order_id'] : '',
			);
			foreach ( $pf as $label => $value ) {
				if ( $has( $value ) ) {
					$out[] = $label . ' (#' . $p['n'] . ')';
				}
			}
		}

		// A ticket number typed into the box: is it in this competition's locked entry list?
		if ( '' !== $q && strlen( $q ) <= 40 && ! preg_match( '/\s/', $q ) ) {
			$list = (array) json_decode( $row['tickets_json'], true );
			if ( in_array( $q, array_map( 'strval', $list ), true ) ) {
				/* translators: %s: ticket number */
				$out[] = sprintf( __( 'Ticket %s is in the locked entry list', 'nera-live-draw' ), $q );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Public list: completed live draws, filtered by a text and/or a date range (site time zone). Only data that is
	 * public on the Live Draw Results page is searchable (no emails, order IDs or user IDs).
	 *
	 * @param string $q    Text.
	 * @param string $from Y-m-d or ''.
	 * @param string $to   Y-m-d or '' (empty with $from = that single day).
	 * @return array[] Draw rows, newest first.
	 */
	public static function public_rows( $q, $from, $to ) {
		global $wpdb;
		$dt   = Nera_LD_Database::draws();
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$dt} WHERE kind = 'live' AND status IN ('complete','superseded') ORDER BY drawn_at DESC, id DESC LIMIT 3000", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$q    = strtolower( trim( (string) $q ) );
		$to   = $to ? $to : $from;
		$out  = array();
		foreach ( $rows as $row ) {
			$ts   = strtotime( $row['drawn_at'] . ' UTC' );
			$day  = wp_date( 'Y-m-d', $ts );
			if ( $from && ( $day < $from || $day > $to ) ) {
				continue;
			}
			if ( '' !== $q ) {
				$hay = array( html_entity_decode( get_the_title( (int) $row['product_id'] ), ENT_QUOTES, 'UTF-8' ), $row['list_fp'], $row['seed_fp'], wp_date( 'j M Y d/m/Y Y-m-d H:i', $ts ) );
				foreach ( (array) json_decode( $row['picks_json'], true ) as $p ) {
					array_push( $hay, (string) $p['ticket'], (string) $p['live'], (string) $p['hmac'], (string) $p['name'] );
				}
				$hit = false;
				foreach ( $hay as $h ) {
					if ( false !== strpos( strtolower( $h ), $q ) ) {
						$hit = true;
						break;
					}
				}
				if ( ! $hit ) {
					continue;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Draw row that holds a winner fingerprint (the public detail URL).
	 *
	 * @param string $fp 64 hex characters.
	 * @return array|null
	 */
	public static function row_by_fingerprint( $fp ) {
		global $wpdb;
		$fp = strtolower( (string) $fp );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $fp ) ) {
			return null;
		}
		$dt  = Nera_LD_Database::draws();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE kind = 'live' AND status IN ('complete','superseded') AND picks_json LIKE %s ORDER BY id DESC LIMIT 1", '%' . $wpdb->esc_like( $fp ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? $row : null;
	}
}
