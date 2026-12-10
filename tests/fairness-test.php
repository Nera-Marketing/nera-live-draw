<?php
/**
 * Standalone test (no WordPress): php tests/fairness-test.php [vectors.json]
 * Writes test vectors (when a path is given) so tests/compare-js.mjs can check nera-proof.js agrees.
 */
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-fairness.php';

$fail = 0;
function check( $name, $cond ) { global $fail; echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $cond ) { $fail++; } }

// Known answer, computed independently from the formula in the original nera-proof.js header.
$seed = str_repeat( 'ab', 32 );
$r    = Nera_LD_Fairness::pick( range( 1, 10 ), $seed, '1234' );
check( 'known answer: 10 tickets, live 1234 => ticket 2', 2 === $r['ticket'] && 1 === $r['position'] );
check( 'seed fingerprint is sha256 of the hex text', hash( 'sha256', $seed ) === Nera_LD_Fairness::seed_fingerprint( $seed ) );

// Live number is a string: "0042" != "42".
$a = Nera_LD_Fairness::pick( range( 1, 5000 ), $seed, '0042' );
$b = Nera_LD_Fairness::pick( range( 1, 5000 ), $seed, '42' );
check( 'live number is hashed as text (0042 differs from 42)', $a['hmac'] !== $b['hmac'] );

// Order of input must not matter.
$t = range( 1, 300 ); $t2 = $t; shuffle( $t2 );
check( 'input order does not matter', Nera_LD_Fairness::pick( $t, $seed, '9' ) === Nera_LD_Fairness::pick( $t2, $seed, '9' ) );

// Round 2 excludes the round-1 winner and uses a different message.
$w1 = Nera_LD_Fairness::pick( range( 1, 50 ), $seed, '77', 1 );
$w2 = Nera_LD_Fairness::pick( range( 1, 50 ), $seed, '77', 2, array( $w1['ticket'] ) );
check( 'round 2 never repeats the round-1 ticket', $w2['ticket'] !== $w1['ticket'] && 49 === $w2['pool_count'] );
check( 'round 2 list hash is still the FULL list hash', $w1['list_hash'] === $w2['list_hash'] );

// Fair spread: every ticket reachable, no gross skew over many live numbers.
$count = array_fill( 1, 10, 0 );
for ( $i = 0; $i < 20000; $i++ ) { $count[ Nera_LD_Fairness::pick( range( 1, 10 ), $seed, (string) $i )['ticket'] ]++; }
check( 'distribution within 10% of uniform over 20k draws', ( max( $count ) - min( $count ) ) < 2000 * 0.2 );

// Rejections.
foreach ( array( array( 1, 2, '03' ), array( 1, 1 ), array( 'A1' ), array( 1.5 ), array( -3 ) ) as $bad ) {
	$threw = false;
	try { Nera_LD_Fairness::canonical( $bad ); } catch ( InvalidArgumentException $e ) { $threw = true; }
	check( 'rejects ' . json_encode( $bad ), $threw );
}
$threw = false; try { Nera_LD_Fairness::pick( array( 5 ), $seed, '1', 2, array( 5 ) ); } catch ( InvalidArgumentException $e ) { $threw = true; }
check( 'empty pool throws', $threw );

// verify() round trip, and tamper detection.
$tickets = range( 100, 400 ); $seed2 = Nera_LD_Fairness::new_seed();
$p1 = Nera_LD_Fairness::pick( $tickets, $seed2, '555', 1 );
$p2 = Nera_LD_Fairness::pick( $tickets, $seed2, '556', 2, array( $p1['ticket'] ) );
$rec = array( 'tickets' => $tickets, 'seed' => $seed2, 'seed_fp' => Nera_LD_Fairness::seed_fingerprint( $seed2 ), 'list_fp' => $p1['list_hash'],
	'picks' => array(
		array( 'n' => 1, 'live' => '555', 'ticket' => $p1['ticket'], 'hmac' => $p1['hmac'], 'excluded' => array() ),
		array( 'n' => 2, 'live' => '556', 'ticket' => $p2['ticket'], 'hmac' => $p2['hmac'], 'excluded' => array( $p1['ticket'] ) ),
	) );
check( 'verify() passes an honest record', Nera_LD_Fairness::verify( $rec )['ok'] );
$bad = $rec; $bad['tickets'][] = 999;
check( 'verify() fails when the list was changed', ! Nera_LD_Fairness::verify( $bad )['ok'] );
$bad = $rec; $bad['seed'] = Nera_LD_Fairness::new_seed();
check( 'verify() fails when the seed was swapped', ! Nera_LD_Fairness::verify( $bad )['ok'] );
$bad = $rec; $bad['picks'][0]['ticket'] = $p1['ticket'] + 1;
check( 'verify() fails when the winner was changed', ! Nera_LD_Fairness::verify( $bad )['ok'] );

if ( isset( $argv[1] ) ) {
	$vec = array();
	foreach ( array(
		array( range( 1, 10 ), '1234', 1, array() ),
		array( array_map( function ( $x ) { return $x * 3 + 1; }, range( 1, 4812 ) ), '7777', 1, array() ),
		array( array( 5, 3, 9, 1, 100000 ), '0042', 1, array() ),
		array( range( 1, 2399 ), 'abc 9', 1, array() ),
		array( array( 7 ), '1', 1, array() ),
		array( range( 1, 50 ), '77', 2, array( $w1['ticket'] ) ),
		array( range( 1, 1478 ), '31415', 3, array( 12, 900, 1001 ) ),
	) as $c ) {
		$vec[] = array( 't' => $c[0], 'live' => $c[1], 'round' => $c[2], 'exclude' => $c[3], 'seed' => $seed, 'php' => Nera_LD_Fairness::pick( $c[0], $seed, $c[1], $c[2], $c[3] ), 'seedfp' => hash( 'sha256', $seed ) );
	}
	file_put_contents( $argv[1], json_encode( $vec ) );
}
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
