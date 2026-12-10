<?php
/**
 * REST API. Namespace: nera-live-draw/v1
 *
 * Allowed users only (cookie auth + REST nonce): state, prepare, run, check, mode, reset, admin/results.
 * Public: public/draws, public/draw/<id> (no personal data; the seed and entry list only once the draw is complete).
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_REST {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$guard = array( 'Nera_LD_Access', 'rest_permission' );

		register_rest_route( NERA_LD_REST_NS, '/state', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'state' ), 'permission_callback' => $guard, 'args' => array( 'product_id' => array( 'required' => true, 'sanitize_callback' => 'absint' ), 'rehearsal' => array( 'sanitize_callback' => 'rest_sanitize_boolean' ) ) ) );
		register_rest_route( NERA_LD_REST_NS, '/prepare', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'prepare' ), 'permission_callback' => $guard ) );
		register_rest_route( NERA_LD_REST_NS, '/run', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'run' ), 'permission_callback' => $guard ) );
		register_rest_route( NERA_LD_REST_NS, '/check', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'check' ), 'permission_callback' => $guard ) );
		register_rest_route( NERA_LD_REST_NS, '/mode', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'mode' ), 'permission_callback' => $guard ) );
		register_rest_route( NERA_LD_REST_NS, '/reset', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'reset' ), 'permission_callback' => $guard ) );
		register_rest_route( NERA_LD_REST_NS, '/admin/results', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'admin_results' ), 'permission_callback' => $guard ) );

		register_rest_route( NERA_LD_REST_NS, '/public/winner/(?P<fp>[a-fA-F0-9]{64})', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'public_winner' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( NERA_LD_REST_NS, '/public/draw/(?P<id>\d+)', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'public_draw' ), 'permission_callback' => '__return_true' ) );
	}

	/* ------------------------------------------------------------- admin */

	public static function state( WP_REST_Request $r ) {
		$pid  = (int) $r['product_id'];
		$info = Nera_LD_Draw_Service::product_info( $pid );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		$kind = $r['rehearsal'] ? 'rehearsal' : 'live';
		$open = Nera_LD_Draw_Service::open_row( $pid, $kind );
		return array(
			'info' => $info,
			'open' => $open ? Nera_LD_Draw_Service::view( $open, true ) : null,
		);
	}

	public static function prepare( WP_REST_Request $r ) {
		$res = Nera_LD_Draw_Service::prepare(
			absint( $r->get_param( 'product_id' ) ),
			sanitize_key( (string) $r->get_param( 'mode' ) ),
			absint( $r->get_param( 'extra' ) ),
			rest_sanitize_boolean( $r->get_param( 'rehearsal' ) ),
			rest_sanitize_boolean( $r->get_param( 'relock' ) )
		);
		return is_wp_error( $res ) ? self::err( $res ) : $res;
	}

	public static function run( WP_REST_Request $r ) {
		$res = Nera_LD_Draw_Service::run( absint( $r->get_param( 'draw_id' ) ), (string) $r->get_param( 'live' ) );
		return is_wp_error( $res ) ? self::err( $res ) : $res;
	}

	public static function check( WP_REST_Request $r ) {
		$info = Nera_LD_Draw_Service::product_info( absint( $r->get_param( 'product_id' ) ) );
		return is_wp_error( $info ) ? self::err( $info ) : $info;
	}

	public static function mode( WP_REST_Request $r ) {
		Nera_LD_Settings::set_mode( 'live' === $r->get_param( 'mode' ) ? 'live' : 'result' );
		return array( 'mode' => Nera_LD_Settings::mode() );
	}

	public static function reset() {
		$id = Nera_LD_Sessions::reset();
		return array( 'session_id' => $id );
	}

	public static function admin_results( WP_REST_Request $r ) {
		return Nera_LD_Search::results( (string) $r->get_param( 'q' ), max( 1, absint( $r->get_param( 'page' ) ) ) );
	}

	/* ------------------------------------------------------------ public */

	public static function public_winner( WP_REST_Request $r ) {
		$row = Nera_LD_Search::row_by_fingerprint( $r['fp'] );
		if ( ! $row ) {
			return new WP_Error( 'nera_ld_not_found', __( 'Draw not found.', 'nera-live-draw' ), array( 'status' => 404 ) );
		}
		$resp = self::public_draw( $r, $row );
		if ( ! is_wp_error( $resp ) ) {
			$d = $resp->get_data();
			foreach ( (array) ( $d['picks'] ?? array() ) as $p ) {
				if ( 0 === strcasecmp( $p['hmac'], $r['fp'] ) ) {
					$d['focus'] = (int) $p['n'];
				}
			}
			$resp->set_data( $d );
		}
		return $resp;
	}

	public static function public_draw( WP_REST_Request $r, $row = null ) {
		$row = $row ? $row : Nera_LD_Draw_Service::row( (int) $r['id'] );
		if ( ! $row || 'live' !== $row['kind'] || in_array( $row['status'], array( 'cancelled' ), true ) ) {
			return new WP_Error( 'nera_ld_not_found', __( 'Draw not found.', 'nera-live-draw' ), array( 'status' => 404 ) );
		}
		$v        = Nera_LD_Draw_Service::view( $row, false );
		$complete = in_array( $row['status'], array( 'complete', 'superseded' ), true );
		$out      = array(
			'id'          => $v['id'],
			'title'       => $v['title'],
			'status'      => $v['status'],
			'locked_at'   => $v['locked_at'],
			'drawn_at'    => $v['drawn_at'],
			'ticket_count' => $v['ticket_count'],
			'list_fp'     => $v['list_fp'],
			'seed_fp'     => $v['seed_fp'],
			'complete'    => $complete,
		);
		if ( $complete ) {
			$out['seed']    = $row['seed'];
			$out['tickets'] = (array) json_decode( $row['tickets_json'], true ); // Ints (numeric lists) or text, exactly as locked.
			$out['picks']   = array_map(
				static function ( $p ) {
					return array(
						'n'          => $p['n'],
						'live'       => $p['live'],
						'ticket'     => $p['ticket'],
						'name'       => $p['name'],
						'hmac'       => $p['hmac'],
						'position'   => $p['position'],
						'pool_count' => $p['pool_count'],
						'excluded'   => $p['excluded'],
					);
				},
				$v['picks']
			);
		}
		$resp = rest_ensure_response( $out );
		$resp->header( 'Cache-Control', $complete ? 'public, max-age=300' : 'no-store' );
		return $resp;
	}

	/**
	 * @param WP_Error $e Error.
	 * @return WP_Error
	 */
	private static function err( WP_Error $e ) {
		$data = $e->get_error_data();
		if ( ! is_array( $data ) || empty( $data['status'] ) ) {
			$e->add_data( array( 'status' => 400 ) );
		}
		return $e;
	}
}
