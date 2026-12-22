<?php
/**
 * Lock + draw. Everything that changes state goes through here.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Draw_Service {

	const BUSY_TTL = 90; // Seconds before a stuck draw lock is ignored.

	/* ------------------------------------------------------------------ rows */

	/**
	 * @param int $id Draw ID.
	 * @return array|null
	 */
	public static function row( $id ) {
		global $wpdb;
		$t = Nera_LD_Database::draws();
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $r ? $r : null;
	}

	/**
	 * Open (locked, unfinished) live draw for a product, if any.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $kind       live|rehearsal.
	 * @return array|null
	 */
	public static function open_row( $product_id, $kind = 'live' ) {
		global $wpdb;
		$t = Nera_LD_Database::draws();
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE product_id = %d AND kind = %s AND status = 'locked' ORDER BY id DESC LIMIT 1", $product_id, $kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $r ? $r : null;
	}

	/**
	 * @param int   $id   Draw ID.
	 * @param array $data Columns.
	 * @return void
	 */
	private static function update( $id, array $data ) {
		global $wpdb;
		$wpdb->update( Nera_LD_Database::draws(), $data, array( 'id' => (int) $id ) );
	}

	/* ------------------------------------------------------------ competition */

	/**
	 * What the CMS popup and the console need to know about a competition.
	 *
	 * @param int $product_id Product ID.
	 * @return array|WP_Error
	 */
	public static function product_info( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! function_exists( 'lty_is_lottery_product' ) || ! lty_is_lottery_product( $product ) ) {
			return new WP_Error( 'nera_ld_not_lottery', __( 'This product is not a lottery competition.', 'nera-live-draw' ), array( 'status' => 400 ) );
		}
		$winner_ids = (array) $product->get_current_winner_ids();
		$winners    = array();
		foreach ( $winner_ids as $wid ) {
			$w = lty_get_lottery_winner( $wid );
			if ( is_object( $w ) ) {
				$winners[] = array(
					'ticket' => (string) $w->get_lottery_ticket_number(),
					'name'   => (string) $w->get_user_name(),
				);
			}
		}
		$status   = Nera_LD_Pool::status( $product_id );
		$eligible = in_array( $status, (array) Nera_LD_Settings::get( 'eligible_statuses' ), true ) || ( $winners && 'finished' === $status );

		return array(
			'product_id'      => (int) $product_id,
			'title'           => html_entity_decode( get_the_title( $product_id ), ENT_QUOTES, 'UTF-8' ),
			'status'          => $status,
			'eligible'        => $eligible,
			'has_winners'     => (bool) $winners,
			'winners'         => $winners,
			'winners_count'   => (int) $product->get_lty_winners_count(),
			'unique_winners'  => 'yes' === $product->get_lty_lottery_unique_winners(),
		);
	}

	/**
	 * @param int    $product_id Product ID.
	 * @param string $mode       fresh|rerun|additional.
	 * @param int    $extra      Extra winners (additional mode).
	 * @param int    $info_count Competition's own winners count.
	 * @return int
	 */
	private static function requested_winners( $mode, $extra, $info_count ) {
		$s = Nera_LD_Settings::all();
		if ( 'additional' === $mode ) {
			$n = max( 1, (int) $extra );
		} elseif ( 'fixed' === $s['winners_mode'] ) {
			$n = (int) $s['winners_fixed'];
		} else {
			$n = max( 1, (int) $info_count );
		}
		return empty( $s['allow_multi'] ) ? 1 : min( 50, max( 1, $n ) );
	}

	/* ------------------------------------------------------------------- lock */

	/**
	 * Lock the entry list and create the secret seed. Idempotent: an already-locked draw is returned untouched
	 * (the seed is never regenerated) unless $relock is true.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $mode       fresh|rerun|additional.
	 * @param int    $extra      Extra winners for additional mode.
	 * @param bool   $rehearsal  Rehearsal draw (touches nothing in Lottery for WooCommerce).
	 * @param bool   $relock     Cancel an existing lock and start again with a new seed.
	 * @return array|WP_Error Draw view.
	 */
	public static function prepare( $product_id, $mode = 'fresh', $extra = 1, $rehearsal = false, $relock = false ) {
		$info = self::product_info( $product_id );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		if ( $rehearsal && ! Nera_LD_Settings::get( 'rehearsal' ) ) {
			return new WP_Error( 'nera_ld_rehearsal_off', __( 'Rehearsal mode is switched off in Settings.', 'nera-live-draw' ), array( 'status' => 400 ) );
		}
		if ( ! $info['eligible'] ) {
			return new WP_Error( 'nera_ld_not_eligible', __( 'This competition is not closed, so it cannot be drawn yet.', 'nera-live-draw' ), array( 'status' => 409 ) );
		}
		$mode = in_array( $mode, array( 'fresh', 'rerun', 'additional' ), true ) ? $mode : 'fresh';
		if ( $info['has_winners'] && 'fresh' === $mode && ! $rehearsal ) {
			if ( Nera_LD_Settings::get( 'allow_multi' ) ) {
				// Multiple winners are allowed: keep the old winners and draw new ones (the CMS can choose "clean up" instead).
				$mode = 'additional';
			} else {
				return new WP_Error( 'nera_ld_needs_decision', __( 'This competition already has winners and multiple winners are switched off in Settings. Choose how to handle it in the page editor.', 'nera-live-draw' ), array( 'status' => 409 ) );
			}
		}
		if ( ! $info['has_winners'] ) {
			$mode = 'fresh';
		}
		$kind = $rehearsal ? 'rehearsal' : 'live';

		$existing = self::open_row( $product_id, $kind );
		if ( $existing && ! $relock ) {
			return self::view( $existing, true );
		}
		if ( $existing ) {
			self::update( (int) $existing['id'], array( 'status' => 'cancelled', 'note' => 'Re-locked by user ' . get_current_user_id() ) );
		}

		$product = wc_get_product( $product_id );
		$pool    = Nera_LD_Pool::collect( $product, $rehearsal || 'rerun' === $mode );
		try {
			$canonical = Nera_LD_Fairness::canonical( $pool['numbers'] );
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'nera_ld_bad_tickets', $e->getMessage(), array( 'status' => 422 ) );
		}
		if ( ! $canonical ) {
			return new WP_Error( 'nera_ld_no_tickets', __( 'This competition has no entries to draw from.', 'nera-live-draw' ), array( 'status' => 409 ) );
		}

		$seed      = Nera_LD_Fairness::new_seed();
		$requested = self::requested_winners( $mode, $extra, $info['winners_count'] );
		// One win per person: there cannot be more winners than entrants.
		$most = $info['unique_winners'] ? count( array_unique( $pool['owners'] ) ) : count( $canonical );
		if ( $requested > $most ) {
			$requested = $most;
		}
		$flow = Nera_LD_Settings::get( 'multi_flow' );

		global $wpdb;
		$ok = $wpdb->insert(
			Nera_LD_Database::draws(),
			array(
				'product_id'     => (int) $product_id,
				'kind'           => $kind,
				'mode'           => $rehearsal ? 'fresh' : $mode,
				'status'         => 'locked',
				'requested'      => $requested,
				'flow'           => 'batch' === $flow ? 'batch' : 'sequential',
				'unique_winners' => $info['unique_winners'] ? 1 : 0,
				'seed'           => $seed,
				'seed_fp'        => Nera_LD_Fairness::seed_fingerprint( $seed ),
				'list_fp'        => Nera_LD_Fairness::list_hash( $canonical ),
				'ticket_count'   => count( $canonical ),
				'tickets_json'   => wp_json_encode( $canonical ),
				'owners_json'    => wp_json_encode( $pool['owners'] ),
				'ids_json'       => wp_json_encode( $pool['ids'] ),
				'picks_json'     => '[]',
				'locked_at'      => gmdate( 'Y-m-d H:i:s' ),
				'locked_by'      => get_current_user_id(),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'nera_ld_db', __( 'The draw could not be saved.', 'nera-live-draw' ), array( 'status' => 500 ) );
		}
		return self::view( self::row( (int) $wpdb->insert_id ), true );
	}

	/* ------------------------------------------------------------------- draw */

	/**
	 * Press Draw. Picks the next winner (or all remaining winners in "batch" flow).
	 *
	 * @param int    $draw_id Draw ID.
	 * @param string $live    Live number exactly as typed. Must be empty when the field is switched off in Settings (one is generated).
	 * @return array|WP_Error
	 */
	public static function run( $draw_id, $live ) {
		$row = self::row( $draw_id );
		if ( ! $row || 'locked' !== $row['status'] ) {
			return new WP_Error( 'nera_ld_not_locked', __( 'This draw is not waiting for a winner.', 'nera-live-draw' ), array( 'status' => 409 ) );
		}

		$min  = (int) Nera_LD_Settings::get( 'live_min' );
		$max  = (int) Nera_LD_Settings::get( 'live_max' );
		$live  = trim( (string) $live );
		$typed = (bool) Nera_LD_Settings::get( 'show_live' );
		if ( $typed === ( '' === $live ) ) {
			// The page was opened before the setting changed. Never swap a number the host already announced.
			return new WP_Error( 'nera_ld_live_changed', __( 'The Live number setting changed since this page was opened. Nothing was drawn. Reload the page to continue.', 'nera-live-draw' ), array( 'status' => 409 ) );
		}
		if ( $typed && ! preg_match( '/^[0-9]{' . $min . ',' . $max . '}$/', $live ) ) {
			/* translators: 1: min digits, 2: max digits */
			return new WP_Error( 'nera_ld_live_number', sprintf( __( 'The live number must be %1$d to %2$d digits (0-9 only).', 'nera-live-draw' ), $min, $max ), array( 'status' => 422 ) );
		}

		if ( ! self::acquire( (int) $row['id'] ) ) {
			return new WP_Error( 'nera_ld_busy', __( 'A draw is already running for this competition.', 'nera-live-draw' ), array( 'status' => 409 ) );
		}

		try {
			$row = self::row( $draw_id ); // Re-read inside the lock.
			if ( 'locked' !== $row['status'] ) {
				return new WP_Error( 'nera_ld_not_locked', __( 'This draw is not waiting for a winner.', 'nera-live-draw' ), array( 'status' => 409 ) );
			}
			if ( ! $typed ) {
				$round = count( (array) json_decode( $row['picks_json'], true ) ) + 1;
				$live  = Nera_LD_Fairness::generated_live( $row['seed'], $row['list_fp'], $round, $max );
			}
			$result = self::run_locked( $row, $live );
		} finally {
			self::release( (int) $draw_id );
		}
		return $result;
	}

	/**
	 * @param array  $row  Draw row (locked, mutex held).
	 * @param string $live Validated live number.
	 * @return array|WP_Error
	 */
	private static function run_locked( array $row, $live ) {
		$kind      = $row['kind'];
		$mode      = $row['mode'];
		$product   = (int) $row['product_id'];
		$tickets   = (array) json_decode( $row['tickets_json'], true );
		$ids       = (array) json_decode( $row['ids_json'], true );
		$owners    = (array) json_decode( $row['owners_json'], true );
		$picks     = (array) json_decode( $row['picks_json'], true );
		$requested = (int) $row['requested'];
		$unique    = (bool) $row['unique_winners'];

		// Guard: a real draw on a competition that gained winners since the lock must not silently double up.
		if ( 'live' === $kind ) {
			$info = self::product_info( $product );
			if ( is_wp_error( $info ) ) {
				return $info;
			}
			if ( 'fresh' === $mode && $info['has_winners'] && ! $picks ) {
				return new WP_Error( 'nera_ld_needs_decision', __( 'This competition now has winners. Reload the page to continue.', 'nera-live-draw' ), array( 'status' => 409 ) );
			}
		}

		$need = 'batch' === $row['flow'] ? $requested - count( $picks ) : 1;
		$need = max( 1, min( $need, $requested - count( $picks ) ) );

		// Excluded so far: earlier winners of THIS draw (and their other tickets for unique-winner competitions).
		$excluded = array();
		foreach ( $picks as $p ) {
			$excluded[] = Nera_LD_Fairness::normalize( $p['ticket'] );
			if ( $unique && isset( $owners[ $p['ticket'] ] ) ) {
				$excluded = array_merge( $excluded, self::tickets_of( $owners, $owners[ $p['ticket'] ] ) );
			}
		}
		$excluded = array_values( array_unique( $excluded ) );

		// 1. Compute every pick first (pure maths, nothing written).
		$new = array();
		for ( $i = 0; $i < $need; $i++ ) {
			$n = count( $picks ) + count( $new ) + 1;
			try {
				$r = Nera_LD_Fairness::pick( $tickets, $row['seed'], $live, $n, $excluded );
			} catch ( InvalidArgumentException $e ) {
				return new WP_Error( 'nera_ld_pool', __( 'There are no entries left to draw from.', 'nera-live-draw' ), array( 'status' => 409 ) );
			}
			$ticket_id = isset( $ids[ $r['ticket'] ] ) ? (int) $ids[ $r['ticket'] ] : 0;
			$new[]     = array(
				'n'          => $n,
				'live'       => $live,
				'hmac'       => $r['hmac'],
				'position'   => $r['position'],
				'pool_count' => $r['pool_count'],
				'ticket'     => $r['ticket'],
				'excluded'   => $excluded,
				'ticket_id'  => $ticket_id,
			);
			$excluded[] = $r['ticket'];
			if ( $unique && isset( $owners[ $r['ticket'] ] ) ) {
				$excluded = array_merge( $excluded, self::tickets_of( $owners, $owners[ $r['ticket'] ] ) );
			}
			$excluded = array_values( array_unique( array_map( array( 'Nera_LD_Fairness', 'normalize' ), $excluded ) ) );
		}

		// 2. Validate the picked tickets still exist in the right state (live draws only). Nothing written yet.
		if ( 'live' === $kind ) {
			foreach ( $new as $p ) {
				$status = $p['ticket_id'] ? get_post_status( $p['ticket_id'] ) : false;
				$ok     = Nera_LD_Pool::STATUS_BUYER === $status || ( 'rerun' === $mode && Nera_LD_Pool::STATUS_WINNER === $status );
				if ( ! $ok ) {
					return new WP_Error( 'nera_ld_ticket_changed', __( 'The picked ticket changed since the list was locked (removed or refunded). Nothing was recorded. Re-lock the competition and draw again.', 'nera-live-draw' ), array( 'status' => 409 ) );
				}
			}
		}

		// 3. Commit.
		$note = (string) $row['note'];
		if ( 'live' === $kind && 'rerun' === $mode && false === strpos( $note, 'cleaned' ) ) {
			$summary = Nera_LD_Winner_Writer::cleanup( $product );
			self::supersede_previous( $product, (int) $row['id'] );
			$note   .= ( $note ? "\n" : '' ) . 'cleaned: ' . wp_json_encode( $summary );
		}

		$when      = gmdate( 'Y-m-d H:i:s' );
		$recorded  = array();
		foreach ( $new as $p ) {
			$names = Nera_LD_Names::for_ticket( $p['ticket_id'] );
			if ( 'live' === $kind ) {
				$c = Nera_LD_Winner_Writer::commit( $product, $p['ticket_id'], $mode, $requested - count( $picks ) );
				if ( is_wp_error( $c ) ) {
					// Keep what was already recorded so the ledger matches Lottery for WooCommerce.
					self::update( (int) $row['id'], array( 'picks_json' => wp_json_encode( $picks ), 'note' => $note ) );
					return $c;
				}
				$p['winner_id'] = $c['winner_id'];
				$p['order_id']  = $c['order_id'];
			}
			$p['name']      = $names['display'];
			$p['full_name'] = $names['full'];
			$p['email']     = $names['email'];
			$p['user_id']   = $names['user_id'];
			$p['at']        = $when;
			$picks[]        = $p;
			$recorded[]     = $p;
		}

		$done = count( $picks ) >= $requested;
		$data = array(
			'picks_json' => wp_json_encode( $picks ),
			'note'       => $note,
			'session_id' => (int) $row['session_id'] ? (int) $row['session_id'] : Nera_LD_Sessions::current_id(),
		);
		if ( $done ) {
			$data['status']   = 'complete';
			$data['drawn_at'] = $when;
		}
		self::update( (int) $row['id'], $data );

		$fresh = self::row( (int) $row['id'] );
		return array(
			'draw'  => self::view( $fresh, true ),
			'picks' => array_map(
				function ( $p ) use ( $fresh, $when ) {
					return self::player_payload( $fresh, $p, $when );
				},
				$recorded
			),
			'done'  => $done,
		);
	}

	/**
	 * @param array $owners Map ticket => owner key.
	 * @param string $key   Owner key.
	 * @return array<int|string>
	 */
	private static function tickets_of( array $owners, $key ) {
		$out = array();
		foreach ( $owners as $ticket => $o ) {
			if ( $o === $key ) {
				$out[] = Nera_LD_Fairness::normalize( $ticket );
			}
		}
		return $out;
	}

	/**
	 * Mark earlier complete live draws of this product as superseded (re-run). They stay in the ledger.
	 *
	 * @param int $product_id Product ID.
	 * @param int $except_id  The new draw.
	 * @return void
	 */
	private static function supersede_previous( $product_id, $except_id ) {
		global $wpdb;
		$t = Nera_LD_Database::draws();
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'superseded' WHERE product_id = %d AND kind = 'live' AND status = 'complete' AND id <> %d", $product_id, $except_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/* ---------------------------------------------------------------- mutex */

	private static function acquire( $id ) {
		global $wpdb;
		$t   = Nera_LD_Database::draws();
		$now = gmdate( 'Y-m-d H:i:s' );
		$old = gmdate( 'Y-m-d H:i:s', time() - self::BUSY_TTL );
		$n   = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET busy_at = %s WHERE id = %d AND (busy_at IS NULL OR busy_at < %s)", $now, $id, $old ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return 1 === (int) $n;
	}

	private static function release( $id ) {
		global $wpdb;
		$t = Nera_LD_Database::draws();
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET busy_at = NULL WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/* ----------------------------------------------------------------- views */

	/**
	 * @param string $h Hash.
	 * @return string
	 */
	public static function short( $h ) {
		return substr( $h, 0, 10 ) . '…' . substr( $h, -6 );
	}

	/**
	 * Text for the stage while waiting.
	 *
	 * @param array $row Draw row.
	 * @return array {title, meta, proofLine}
	 */
	public static function idle_payload( array $row ) {
		return array(
			'title'     => html_entity_decode( get_the_title( (int) $row['product_id'] ), ENT_QUOTES, 'UTF-8' ),
			/* translators: %s: formatted entry count */
			'meta'      => sprintf( __( '%s entries · entries closed and locked', 'nera-live-draw' ), number_format_i18n( (int) $row['ticket_count'] ) ),
			'proofLine' => sprintf(
				/* translators: 1: entry list fingerprint, 2: seed fingerprint */
				__( 'Entry list fingerprint %1$s · Draw seed fingerprint %2$s', 'nera-live-draw' ),
				'<b>' . esc_html( self::short( $row['list_fp'] ) ) . '</b>',
				'<b>' . esc_html( self::short( $row['seed_fp'] ) ) . '</b>'
			),
		);
	}

	/**
	 * What the player needs to animate one winner. The seed is only mentioned once the draw is complete.
	 *
	 * @param array  $row  Draw row (fresh).
	 * @param array  $pick Pick.
	 * @param string $when GMT datetime.
	 * @return array
	 */
	public static function player_payload( array $row, array $pick, $when ) {
		$complete = 'complete' === $row['status'];
		$seed_txt = $complete
			? sprintf( /* translators: %s: seed */ __( 'Seed %s', 'nera-live-draw' ), '<b>' . esc_html( self::short( $row['seed'] ) ) . '</b>' )
			: sprintf( /* translators: %s: seed fingerprint */ __( 'Seed fingerprint %s', 'nera-live-draw' ), '<b>' . esc_html( self::short( $row['seed_fp'] ) ) . '</b>' );

		return array(
			'n'         => (int) $pick['n'],
			'name'      => $pick['name'],
			'ticket'    => (string) $pick['ticket'],
			'endMeta'   => sprintf( /* translators: %s: date */ __( 'Drawn %s', 'nera-live-draw' ), wp_date( 'j M Y, H:i', strtotime( $when . ' UTC' ) ) ),
			'proofLine' => $seed_txt . ' · ' . sprintf( /* translators: %s: live number */ __( 'Live number %s', 'nera-live-draw' ), '<b>' . esc_html( $pick['live'] ) . '</b>' )
				. ' · ' . sprintf( /* translators: %s: winner fingerprint (HMAC) */ __( 'Winner fingerprint %s', 'nera-live-draw' ), '<b>' . esc_html( self::short( $pick['hmac'] ) ) . '</b>' )
				. ' · ' . sprintf( /* translators: %s: entries */ __( 'Picked from %s entries by HMAC-SHA256', 'nera-live-draw' ), esc_html( number_format_i18n( (int) $pick['pool_count'] ) ) )
				. ( $complete ? '' : ' · ' . __( 'Seed revealed when the draw is complete', 'nera-live-draw' ) ),
			'hmac'      => $pick['hmac'],
		);
	}

	/**
	 * Admin/console view of a draw row. NEVER includes the seed unless the draw is complete.
	 *
	 * @param array $row   Row.
	 * @param bool  $admin Include admin-only fields (full name, email, order).
	 * @return array
	 */
	public static function view( array $row, $admin = false ) {
		$complete = 'complete' === $row['status'] || 'superseded' === $row['status'];
		$picks    = (array) json_decode( $row['picks_json'], true );
		$out_p    = array();
		foreach ( $picks as $p ) {
			$q = array(
				'n'          => (int) $p['n'],
				'live'       => $p['live'],
				'hmac'       => $p['hmac'],
				'position'   => (int) $p['position'],
				'pool_count' => (int) $p['pool_count'],
				'ticket'     => (string) $p['ticket'],
				'name'       => $p['name'],
				'excluded'   => isset( $p['excluded'] ) ? array_map( array( 'Nera_LD_Fairness', 'normalize' ), (array) $p['excluded'] ) : array(),
				'at'         => $p['at'],
			);
			if ( $admin ) {
				$q['full_name'] = isset( $p['full_name'] ) ? $p['full_name'] : '';
				$q['email']     = isset( $p['email'] ) ? $p['email'] : '';
				$q['order_id']  = isset( $p['order_id'] ) ? (int) $p['order_id'] : 0;
				$q['winner_id'] = isset( $p['winner_id'] ) ? (int) $p['winner_id'] : 0;
				$q['user_id']   = isset( $p['user_id'] ) ? (int) $p['user_id'] : 0;
			}
			$out_p[] = $q;
		}

		$v = array(
			'id'           => (int) $row['id'],
			'session_id'   => (int) $row['session_id'],
			'product_id'   => (int) $row['product_id'],
			'title'        => html_entity_decode( get_the_title( (int) $row['product_id'] ), ENT_QUOTES, 'UTF-8' ),
			'kind'         => $row['kind'],
			'mode'         => $row['mode'],
			'status'       => $row['status'],
			'requested'    => (int) $row['requested'],
			'flow'         => $row['flow'],
			'ticket_count' => (int) $row['ticket_count'],
			'list_fp'      => $row['list_fp'],
			'seed_fp'      => $row['seed_fp'],
			'locked_at'    => $row['locked_at'],
			'drawn_at'     => $row['drawn_at'],
			'picks'        => $out_p,
			'idle'         => self::idle_payload( $row ),
		);
		if ( $complete ) {
			$v['seed'] = $row['seed'];
		}
		return $v;
	}
}
