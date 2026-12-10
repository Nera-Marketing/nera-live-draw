<?php
/**
 * Plugin settings (single option) and the live/result mode switch.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Settings {

	const OPTION      = 'nera_ld_settings';
	const MODE_OPTION = 'nera_ld_mode';

	/**
	 * @return array
	 */
	public static function defaults() {
		return array(
			'winners_mode'      => 'competition', // competition|fixed.
			'winners_fixed'     => 1,
			'allow_multi'       => 1,
			'multi_flow'        => 'sequential',  // sequential|batch.
			'allowed_users'     => array( 1 ),
			'live_min'          => 1,
			'live_max'          => 12,
			'name_format'       => 'first_initial', // first_initial|full|username.
			'eligible_statuses' => array( 'closed' ), // closed|failed.
			'rehearsal'         => 0,
			'show_proof'        => 0,
			'redirect_public'   => 0,
			'pub_columns'       => 3,
			'pub_per_page'      => 12,
			'outsider'          => 'message',      // result|message|home.
		);
	}

	/**
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitise and store settings from a posted form.
	 *
	 * @param array $in Raw input.
	 * @return array Stored settings.
	 */
	public static function save( array $in ) {
		$d   = self::defaults();
		$out = array();

		$out['winners_mode']  = isset( $in['winners_mode'] ) && 'fixed' === $in['winners_mode'] ? 'fixed' : 'competition';
		$out['winners_fixed'] = max( 1, min( 50, (int) ( isset( $in['winners_fixed'] ) ? $in['winners_fixed'] : $d['winners_fixed'] ) ) );
		$out['allow_multi']   = empty( $in['allow_multi'] ) ? 0 : 1;
		$out['multi_flow']    = isset( $in['multi_flow'] ) && 'batch' === $in['multi_flow'] ? 'batch' : 'sequential';

		$ids = array();
		foreach ( preg_split( '/[\s,]+/', isset( $in['allowed_users'] ) ? (string) $in['allowed_users'] : '' ) as $id ) {
			if ( ctype_digit( $id ) && (int) $id > 0 && get_userdata( (int) $id ) ) {
				$ids[] = (int) $id;
			}
		}
		$out['allowed_users'] = $ids ? array_values( array_unique( $ids ) ) : array( 1 );

		$min             = max( 1, min( 18, (int) ( isset( $in['live_min'] ) ? $in['live_min'] : 1 ) ) );
		$max             = max( $min, min( 18, (int) ( isset( $in['live_max'] ) ? $in['live_max'] : 12 ) ) );
		$out['live_min'] = $min;
		$out['live_max'] = $max;

		$fmt                = isset( $in['name_format'] ) ? $in['name_format'] : '';
		$out['name_format'] = in_array( $fmt, array( 'first_initial', 'full', 'username' ), true ) ? $fmt : 'first_initial';

		$st                       = isset( $in['eligible_statuses'] ) ? (array) $in['eligible_statuses'] : array( 'closed' );
		$st                       = array_values( array_intersect( $st, array( 'closed', 'failed' ) ) );
		$out['eligible_statuses'] = $st ? $st : array( 'closed' );

		$out['rehearsal'] = empty( $in['rehearsal'] ) ? 0 : 1;
		$out['show_proof'] = empty( $in['show_proof'] ) ? 0 : 1;
		$out['redirect_public'] = empty( $in['redirect_public'] ) ? 0 : 1;
		$out['pub_columns']     = isset( $in['pub_columns'] ) ? max( 1, min( 4, (int) $in['pub_columns'] ) ) : 3;
		$out['pub_per_page']    = isset( $in['pub_per_page'] ) ? max( 1, min( 100, (int) $in['pub_per_page'] ) ) : 12;
		$o                = isset( $in['outsider'] ) ? $in['outsider'] : '';
		$out['outsider']  = in_array( $o, array( 'result', 'message', 'home' ), true ) ? $o : 'message';

		update_option( self::OPTION, $out, false );
		return $out;
	}

	/**
	 * @return string live|result
	 */
	public static function mode() {
		return 'live' === get_option( self::MODE_OPTION, 'result' ) ? 'live' : 'result';
	}

	/**
	 * @param string $mode live|result.
	 * @return void
	 */
	public static function set_mode( $mode ) {
		update_option( self::MODE_OPTION, 'live' === $mode ? 'live' : 'result', false );
	}
}
