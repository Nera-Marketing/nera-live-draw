<?php
/**
 * Provably fair maths. Pure PHP, no WordPress dependency, so it can be unit-tested on its own.
 *
 * Must stay byte-for-byte compatible with assets/player/nera-proof.js (the browser verifier).
 *
 *   list        = every ticket number as a whole number, sorted ascending, joined with "\n"
 *   list_hash   = sha256(list)                                  (entries fingerprint)
 *   seed        = 32 random bytes as 64 hex chars               (secret until the draw is complete)
 *   seed_fp     = sha256(seed_hex_string)                       (published before the draw)
 *   message     = live . ":" . list_hash                        (round 1)
 *               = live . ":" . list_hash . ":" . round          (round >= 2, extra winners)
 *   hmac        = hash_hmac('sha256', message, seed_hex_string) (the winner fingerprint)
 *   position    = hexdec(first 13 hex digits of hmac) % count(pool)
 *   winner      = pool[position]  where pool = sorted list minus already-excluded tickets
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Fairness {

	/**
	 * Ticket numbers as unique, ascending integers. Throws on anything that is not a plain whole number,
	 * because JS and PHP could otherwise sort or hash it differently.
	 *
	 * @param array $tickets Raw ticket numbers.
	 * @return int[]
	 * @throws InvalidArgumentException When a ticket is not a plain whole number or is duplicated.
	 */
	public static function canonical( array $tickets ) {
		$out = array();
		foreach ( $tickets as $t ) {
			$s = is_int( $t ) ? (string) $t : trim( (string) $t );
			if ( '' === $s || ! ctype_digit( $s ) || ( strlen( $s ) > 1 && '0' === $s[0] ) ) {
				throw new InvalidArgumentException( 'Ticket numbers must be plain whole numbers (got "' . $s . '").' );
			}
			$out[] = (int) $s;
		}
		sort( $out, SORT_NUMERIC );
		if ( count( $out ) !== count( array_unique( $out ) ) ) {
			throw new InvalidArgumentException( 'Duplicate ticket numbers in the entry list.' );
		}
		return $out;
	}

	/**
	 * @param int[] $canonical Output of canonical().
	 * @return string
	 */
	public static function list_hash( array $canonical ) {
		return hash( 'sha256', implode( "\n", $canonical ) );
	}

	/**
	 * @return string 64 hex chars.
	 */
	public static function new_seed() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * @param string $seed Seed (hex string, hashed as text).
	 * @return string
	 */
	public static function seed_fingerprint( $seed ) {
		return hash( 'sha256', (string) $seed );
	}

	/**
	 * @param string $live      Live number, exactly as typed.
	 * @param string $list_hash Entries fingerprint.
	 * @param int    $round     1 for the first winner.
	 * @return string
	 */
	public static function message( $live, $list_hash, $round = 1 ) {
		$msg = $live . ':' . $list_hash;
		if ( $round > 1 ) {
			$msg .= ':' . $round;
		}
		return $msg;
	}

	/**
	 * Pick one winner.
	 *
	 * @param int[]  $tickets Full locked entry list (any order).
	 * @param string $seed    Secret seed.
	 * @param string $live    Live number string.
	 * @param int    $round   1-based winner round.
	 * @param int[]  $exclude Ticket numbers removed from the pool (earlier winners, same-user tickets).
	 * @return array {list_hash, hmac, position, pool_count, ticket}
	 * @throws InvalidArgumentException When the pool is empty.
	 */
	public static function pick( array $tickets, $seed, $live, $round = 1, array $exclude = array() ) {
		$sorted    = self::canonical( $tickets );
		$list_hash = self::list_hash( $sorted );
		$pool      = $sorted;
		if ( $exclude ) {
			$ex   = array_flip( array_map( 'intval', $exclude ) );
			$pool = array_values(
				array_filter(
					$sorted,
					static function ( $t ) use ( $ex ) {
						return ! isset( $ex[ $t ] );
					}
				)
			);
		}
		if ( ! $pool ) {
			throw new InvalidArgumentException( 'No entries left to draw from.' );
		}
		$hmac     = hash_hmac( 'sha256', self::message( (string) $live, $list_hash, (int) $round ), (string) $seed );
		$position = hexdec( substr( $hmac, 0, 13 ) ) % count( $pool );

		return array(
			'list_hash'  => $list_hash,
			'hmac'       => $hmac,
			'position'   => (int) $position,
			'pool_count' => count( $pool ),
			'ticket'     => (int) $pool[ $position ],
		);
	}

	/**
	 * Independent re-check of a stored draw. Used by the admin results screen and the public verify API.
	 *
	 * @param array $d {tickets:int[], seed:string, seed_fp:string, list_fp:string, picks:array[]}
	 *                 Each pick: {n, live, ticket, excluded:int[]}.
	 * @return array {ok:bool, checks:array}
	 */
	public static function verify( array $d ) {
		$checks = array(
			'seed_matches_fingerprint' => false,
			'list_matches_fingerprint' => false,
			'picks'                    => array(),
		);
		try {
			$sorted                                = self::canonical( $d['tickets'] );
			$checks['seed_matches_fingerprint']    = hash_equals( (string) $d['seed_fp'], self::seed_fingerprint( $d['seed'] ) );
			$checks['list_matches_fingerprint']    = hash_equals( (string) $d['list_fp'], self::list_hash( $sorted ) );
			foreach ( (array) $d['picks'] as $p ) {
				$r                    = self::pick( $sorted, $d['seed'], (string) $p['live'], (int) $p['n'], isset( $p['excluded'] ) ? (array) $p['excluded'] : array() );
				$checks['picks'][ (int) $p['n'] ] = ( (int) $p['ticket'] === $r['ticket'] ) && ( ! isset( $p['hmac'] ) || hash_equals( (string) $p['hmac'], $r['hmac'] ) );
			}
		} catch ( Exception $e ) {
			return array(
				'ok'     => false,
				'checks' => $checks,
				'error'  => $e->getMessage(),
			);
		}
		$ok = $checks['seed_matches_fingerprint'] && $checks['list_matches_fingerprint'] && ! in_array( false, $checks['picks'], true );
		return array(
			'ok'     => $ok,
			'checks' => $checks,
		);
	}
}
