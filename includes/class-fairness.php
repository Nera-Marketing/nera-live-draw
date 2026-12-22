<?php
/**
 * Provably fair maths. Pure PHP, no WordPress dependency, so it can be unit-tested on its own.
 *
 * Must stay byte-for-byte compatible with assets/player/nera-proof.js (the browser verifier).
 *
 *   list        = every ticket, sorted, joined with "\n". Two modes, chosen from the list itself (nothing is stored):
 *                   numeric: every ticket is a plain whole number (no leading zero) -> integers sorted ascending.
 *                   text:    any other ticket ("A7", "007", "AB-12") -> all tickets are trimmed text, sorted by
 *                            UTF-8 byte order (strcmp). Lists that only hold whole numbers behave exactly as before.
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
	 * Is this ticket a plain whole number (no sign, no leading zero, digits only)?
	 *
	 * @param mixed $t Ticket.
	 * @return bool
	 */
	public static function is_plain_number( $t ) {
		$s = is_int( $t ) ? (string) $t : trim( (string) $t );
		return '' !== $s && ctype_digit( $s ) && ( 1 === strlen( $s ) || '0' !== $s[0] );
	}

	/**
	 * Ticket as stored in a pick / exclusion list: an integer when it is a plain whole number, else the trimmed text.
	 *
	 * @param mixed $t Ticket.
	 * @return int|string
	 */
	public static function normalize( $t ) {
		return self::is_plain_number( $t ) ? (int) trim( (string) $t ) : trim( (string) $t );
	}

	/**
	 * Canonical, unique, sorted ticket list. Numeric mode (all plain whole numbers) returns ints ascending; otherwise
	 * text mode returns trimmed strings in UTF-8 byte order. JS (nera-proof.js) applies the same rules.
	 *
	 * @param array $tickets Raw ticket numbers.
	 * @return array<int|string>
	 * @throws InvalidArgumentException When a ticket is empty, contains a line break, or is duplicated.
	 */
	public static function canonical( array $tickets ) {
		$numeric = true;
		$text    = array();
		foreach ( $tickets as $t ) {
			if ( is_array( $t ) || is_object( $t ) ) {
				throw new InvalidArgumentException( 'Ticket numbers must be text or numbers.' );
			}
			$s = is_int( $t ) ? (string) $t : trim( (string) $t );
			if ( '' === $s || false !== strpbrk( $s, "\r\n" ) ) {
				throw new InvalidArgumentException( 'Ticket numbers cannot be empty or contain line breaks (got "' . $s . '").' );
			}
			if ( $numeric && ! self::is_plain_number( $s ) ) {
				$numeric = false;
			}
			$text[] = $s;
		}
		if ( $numeric ) {
			$out = array_map( 'intval', $text );
			sort( $out, SORT_NUMERIC );
		} else {
			$out = $text;
			sort( $out, SORT_STRING ); // Binary (byte) comparison, never locale aware.
		}
		if ( count( $out ) !== count( array_unique( $out, SORT_STRING ) ) ) {
			throw new InvalidArgumentException( 'Duplicate ticket numbers in the entry list.' );
		}
		return $out;
	}

	/**
	 * @param array $canonical Output of canonical().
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
	 * Live number for draws where the host does not type one. Derived from the locked seed, not random per call: pressing
	 * Draw again after a failed request must give the same winner, never another one.
	 *
	 * @param string $seed      Secret seed.
	 * @param string $list_hash Entries fingerprint.
	 * @param int    $round     1-based winner round.
	 * @param int    $digits    Number of digits (1 to 32).
	 * @return string Digits only; leading zeros are kept because the number is hashed as text.
	 */
	public static function generated_live( $seed, $list_hash, $round, $digits ) {
		$bytes = hash_hmac( 'sha256', 'live-number:' . $list_hash . ':' . (int) $round, (string) $seed, true );
		$out   = '';
		for ( $i = 0; $i < max( 1, min( 32, (int) $digits ) ); $i++ ) {
			$out .= ord( $bytes[ $i ] ) % 10;
		}
		return $out;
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
	 * @param array  $tickets Full locked entry list (any order).
	 * @param string $seed    Secret seed.
	 * @param string $live    Live number string.
	 * @param int    $round   1-based winner round.
	 * @param array  $exclude Tickets removed from the pool (earlier winners, same-user tickets).
	 * @return array {list_hash, hmac, position, pool_count, ticket (int in numeric mode, string in text mode)}
	 * @throws InvalidArgumentException When the pool is empty.
	 */
	public static function pick( array $tickets, $seed, $live, $round = 1, array $exclude = array() ) {
		$sorted    = self::canonical( $tickets );
		$list_hash = self::list_hash( $sorted );
		$pool      = $sorted;
		if ( $exclude ) {
			$ex   = array_flip( array_map( 'strval', $exclude ) );
			$pool = array_values(
				array_filter(
					$sorted,
					static function ( $t ) use ( $ex ) {
						return ! isset( $ex[ (string) $t ] );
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
			'ticket'     => $pool[ $position ],
		);
	}

	/**
	 * Independent re-check of a stored draw. Used by the admin results screen and the public verify API.
	 *
	 * @param array $d {tickets:array, seed:string, seed_fp:string, list_fp:string, picks:array[]}
	 *                 Each pick: {n, live, ticket, excluded:array}.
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
				$checks['picks'][ (int) $p['n'] ] = ( (string) $p['ticket'] === (string) $r['ticket'] ) && ( ! isset( $p['hmac'] ) || hash_equals( (string) $p['hmac'], $r['hmac'] ) );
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
