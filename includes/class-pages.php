<?php
/**
 * The two front-end pages created on activation, their shortcodes and rendering.
 *
 *   Live Draw   [nera_live_draw]   two states. LIVE: console + stage, allowed users only. RESULT: winners of the open session, public.
 *   Live Draws  [nera_live_draws]  stream embed, entries locked for the next draw, past draws and the public verification view.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Pages {

	const OPT_LIVE   = 'nera_ld_page_live';
	const OPT_PUBLIC = 'nera_ld_page_public';

	public static function init() {
		add_shortcode( 'nera_live_draw', array( __CLASS__, 'shortcode_live' ) );
		add_shortcode( 'nera_live_draws', array( __CLASS__, 'shortcode_public' ) );
		add_action( 'init', array( __CLASS__, 'rewrite' ), 20 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ), 1 );
		add_action( 'get_header', array( __CLASS__, 'capture_start' ), 1 );
		add_action( 'get_footer', array( __CLASS__, 'append_fallback' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/* ------------------------------------------------------------------ pages */

	public static function live_page_id() {
		return self::valid( (int) get_option( self::OPT_LIVE ) );
	}

	public static function public_page_id() {
		return self::valid( (int) get_option( self::OPT_PUBLIC ) );
	}

	private static function valid( $id ) {
		return ( $id && get_post_status( $id ) && 'trash' !== get_post_status( $id ) ) ? $id : 0;
	}

	/**
	 * Create the two pages once (reused if they already exist).
	 *
	 * @return void
	 */
	public static function create_pages() {
		self::ensure( self::OPT_LIVE, 'live-draw', __( 'Live Draw', 'nera-live-draw' ), '[nera_live_draw]' );
		self::ensure( self::OPT_PUBLIC, 'live-draw-results', __( 'Live Draw Results', 'nera-live-draw' ), '[nera_live_draws]' );
	}

	private static function ensure( $option, $slug, $title, $shortcode ) {
		if ( self::valid( (int) get_option( $option ) ) ) {
			return;
		}
		$found = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'name'           => $slug,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $found ) {
			update_option( $option, (int) $found[0], false );
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => '',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( $option, (int) $id, false );
		}
	}

	/* ------------------------------------------------ results URL: <page>/<winner-fingerprint> */

	public static function query_vars( $vars ) {
		$vars[] = 'nld_fp';
		$vars[] = 'nld_old';
		return $vars;
	}

	/** Pretty detail URL + one-time rename of the page created by earlier versions (Live Draws -> Live Draw Results). */
	public static function rewrite() {
		$id = self::public_page_id();
		if ( ! $id ) {
			return;
		}
		$post = get_post( $id );
		if ( $post && 'live-draws' === $post->post_name && 'Live Draws' === $post->post_title ) {
			wp_update_post( array( 'ID' => $id, 'post_title' => __( 'Live Draw Results', 'nera-live-draw' ), 'post_name' => 'live-draw-results' ) );
			delete_option( 'nera_ld_rewrite_sig' );
		}
		$uri = get_page_uri( $id );
		if ( ! $uri ) {
			return;
		}
		add_rewrite_rule( '^' . preg_quote( $uri, '#' ) . '/([a-fA-F0-9]{64})/?$', 'index.php?page_id=' . $id . '&nld_fp=$matches[1]', 'top' );
		// The old address (Live Draws) keeps working: it is redirected to the new one.
		add_rewrite_rule( '^live-draws/?$', 'index.php?page_id=' . $id . '&nld_old=1', 'top' );
		add_rewrite_rule( '^live-draws/([a-fA-F0-9]{64})/?$', 'index.php?page_id=' . $id . '&nld_fp=$matches[1]&nld_old=1', 'top' );
		if ( get_option( 'nera_ld_rewrite_sig' ) !== md5( $uri . '2' ) ) {
			flush_rewrite_rules( false );
			update_option( 'nera_ld_rewrite_sig', md5( $uri . '2' ), false );
		}
	}

	/** URL of one winner's detail page. */
	public static function winner_url( $fp ) {
		$id = self::public_page_id();
		return $id ? trailingslashit( get_permalink( $id ) ) . strtolower( $fp ) : '';
	}

	/* ------------------------------------------------- Page Components layout rows */

	const LAYOUT_LIVE   = 'NeraLiveDraw';
	const LAYOUT_PUBLIC = 'NeraLiveDraws';

	/** Layout name that holds the settings of a page ('' if the page is not one of ours). */
	public static function layout_for( $page ) {
		$page = (int) $page;
		if ( $page && $page === self::live_page_id() ) {
			return self::LAYOUT_LIVE;
		}
		if ( $page && $page === self::public_page_id() ) {
			return self::LAYOUT_PUBLIC;
		}
		return '';
	}

	/** All Page Components rows of a page. */
	public static function rows( $page ) {
		if ( ! $page || ! function_exists( 'get_field' ) ) {
			return array();
		}
		$rows = get_field( 'page_components', (int) $page );
		return is_array( $rows ) ? $rows : array();
	}

	/** The settings row (our layout) of a page, or an empty array. */
	public static function layout_row( $page ) {
		$layout = self::layout_for( $page );
		foreach ( self::rows( $page ) as $row ) {
			if ( $layout && isset( $row['acf_fc_layout'] ) && $layout === $row['acf_fc_layout'] ) {
				return $row;
			}
		}
		return array();
	}

	/** One value from the settings row. $name is the field name without the nld_ prefix. */
	public static function value( $page, $name ) {
		$row = self::layout_row( $page );
		return isset( $row[ 'nld_' . $name ] ) ? $row[ 'nld_' . $name ] : '';
	}

	/** Write values into the settings row (creates the layout row when missing). Keys without the nld_ prefix. */
	public static function save_values( $page, array $values ) {
		$layout = self::layout_for( $page );
		if ( ! $layout || ! function_exists( 'update_field' ) ) {
			return false;
		}
		$rows  = self::rows( $page );
		$found = false;
		foreach ( $rows as $i => $row ) {
			if ( isset( $row['acf_fc_layout'] ) && $layout === $row['acf_fc_layout'] ) {
				foreach ( $values as $k => $v ) {
					$rows[ $i ][ 'nld_' . $k ] = $v;
				}
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			$new = array( 'acf_fc_layout' => $layout );
			foreach ( $values as $k => $v ) {
				$new[ 'nld_' . $k ] = $v;
			}
			$rows[] = $new;
		}
		return (bool) update_field( 'page_components', $rows, (int) $page );
	}

	/* ---------------------------------------- render below the page components */

	private static $rendered = false;

	/** Which shortcode belongs to the current page (empty if it is not one of ours). */
	private static function shortcode_for_current() {
		if ( ! is_page() ) {
			return '';
		}
		$id = get_queried_object_id();
		if ( $id && $id === self::live_page_id() ) {
			return 'nera_live_draw';
		}
		if ( $id && $id === self::public_page_id() ) {
			return 'nera_live_draws';
		}
		return '';
	}

	/** Pre-rendered UI (built before the page output starts: shortcodes cannot run inside an output-buffer callback). */
	private static $html = '';

	/** Start of the page: build the draw UI and capture the output so it can go inside <main>. */
	public static function capture_start() {
		$tag = self::shortcode_for_current();
		if ( ! $tag || self::$rendered ) {
			return;
		}
		self::$html = '<div class="nld-after-components">' . do_shortcode( '[' . $tag . ']' ) . '</div>';
		ob_start( array( __CLASS__, 'inject' ) );
	}

	/** Put the UI right before the closing </main> (below the page components and any content). */
	public static function inject( $buffer ) {
		if ( '' === self::$html || self::$rendered ) {
			return $buffer;
		}
		$pos = strripos( $buffer, '</main>' );
		if ( false === $pos ) {
			return $buffer; // appended by append_fallback().
		}
		self::$rendered = true;
		return substr( $buffer, 0, $pos ) . self::$html . substr( $buffer, $pos );
	}

	/** Theme without a <main> element: print it before the footer instead. */
	public static function append_fallback() {
		if ( '' === self::$html || self::$rendered ) {
			return;
		}
		// The buffer has not been flushed yet: if it already holds </main> the callback will inject it.
		$buf = ob_get_contents();
		if ( false !== $buf && false !== stripos( $buf, '</main>' ) ) {
			return;
		}
		self::$rendered = true;
		echo self::$html; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* ------------------------------------------------------------- request */

	public static function is_live_page() {
		$id = self::live_page_id();
		return $id && is_page( $id );
	}

	/** True on the public Live Draws page while the mode is Live and the option is on (verify links excepted). */
	private static function public_locked() {
		$pub = self::public_page_id();
		return $pub && is_page( $pub ) && 'live' === Nera_LD_Settings::mode() && Nera_LD_Settings::get( 'redirect_public' ) && empty( $_GET['draw'] ) && ! get_query_var( 'nld_fp' ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	public static function template_redirect() {
		$pub_id = self::public_page_id();
		if ( $pub_id && get_query_var( 'nld_old' ) ) {
			$fp  = get_query_var( 'nld_fp' );
			$url = $fp ? self::winner_url( $fp ) : get_permalink( $pub_id );
			wp_safe_redirect( $_GET ? add_query_arg( array_map( 'rawurlencode', wp_unslash( $_GET ) ), $url ) : $url, 301 ); // phpcs:ignore WordPress.Security
			exit;
		}
		if ( $pub_id && is_page( $pub_id ) && ! empty( $_GET['draw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$row = Nera_LD_Draw_Service::row( absint( wp_unslash( $_GET['draw'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			$p   = $row ? (array) json_decode( $row['picks_json'], true ) : array();
			if ( $p && ! empty( $p[0]['hmac'] ) && in_array( $row['status'], array( 'complete', 'superseded' ), true ) ) {
				wp_safe_redirect( self::winner_url( $p[0]['hmac'] ), 301 );
				exit;
			}
		}
		// Optional: while the page mode is Live, send visitors of the public Live Draws page to the Live Draw page.
		$pub = self::public_page_id();
		if ( self::public_locked() ) {
			if ( Nera_LD_Access::allowed() && self::live_page_id() ) {
				wp_safe_redirect( get_permalink( self::live_page_id() ), 302 );
				exit;
			}
			// Everyone else: the public page shows "Access denied" while the page is Live.
			nocache_headers();
			status_header( 403 );
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
		if ( self::is_live_page() ) {
			// The live page is per-user and time-critical: never cache it.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			if ( ! Nera_LD_Access::allowed() ) {
				status_header( 403 );
			}
		}
	}

	/* ----------------------------------------------------------------- assets */

	public static function enqueue() {
		$live_page   = self::is_live_page();
		$public_page = self::public_page_id() && is_page( self::public_page_id() );
		if ( ! $live_page && ! $public_page ) {
			return;
		}

		wp_enqueue_style( 'nera-ld', NERA_LD_URL . 'assets/css/live-draw.css', array(), Nera_LD_Plugin::ver( 'assets/css/live-draw.css' ) );
		$base = array(
			'rest'  => esc_url_raw( rest_url( NERA_LD_REST_NS . '/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		);

		if ( $live_page && Nera_LD_Access::allowed() ) {
			$console = 'live' === Nera_LD_Settings::mode();
			if ( $console ) {
				wp_enqueue_style( 'nera-ld-player', NERA_LD_URL . 'assets/player/nera-draw.css', array(), Nera_LD_Plugin::ver( 'assets/player/nera-draw.css' ) );
				wp_enqueue_script( 'nera-ld-proof', NERA_LD_URL . 'assets/player/nera-proof.js', array(), Nera_LD_Plugin::ver( 'assets/player/nera-proof.js' ), true );
				wp_enqueue_script( 'nera-ld-player', NERA_LD_URL . 'assets/player/nera-draw.js', array(), Nera_LD_Plugin::ver( 'assets/player/nera-draw.js' ), true );
			}
			wp_enqueue_script( 'nera-ld-live', NERA_LD_URL . 'assets/js/live-draw.js', $console ? array( 'nera-ld-proof', 'nera-ld-player' ) : array(), Nera_LD_Plugin::ver( 'assets/js/live-draw.js' ), true );
			wp_localize_script(
				'nera-ld-live',
				'NeraLD',
				array_merge(
					$base,
					array(
						'mode'      => Nera_LD_Settings::mode(),
						'console'   => $console,
						'rehearsal' => (bool) Nera_LD_Settings::get( 'rehearsal' ),
						'showProof' => (bool) Nera_LD_Settings::get( 'show_proof' ),
						'allowMulti' => (bool) Nera_LD_Settings::get( 'allow_multi' ),
						'pack'      => $console ? Nera_LD_Stage_Config::build() : null,
						'comps'     => $console ? self::console_comps() : array(),
						'liveMin'   => (int) Nera_LD_Settings::get( 'live_min' ),
						'liveMax'   => (int) Nera_LD_Settings::get( 'live_max' ),
					)
				)
			);
		}

		if ( $public_page ) {
			wp_enqueue_script( 'nera-ld-proof', NERA_LD_URL . 'assets/player/nera-proof.js', array(), Nera_LD_Plugin::ver( 'assets/player/nera-proof.js' ), true );
			wp_enqueue_script( 'nera-ld-public', NERA_LD_URL . 'assets/js/live-draws.js', array( 'nera-ld-proof' ), Nera_LD_Plugin::ver( 'assets/js/live-draws.js' ), true );
			wp_localize_script( 'nera-ld-public', 'NeraLD', $base );
		}
	}

	/**
	 * Rows of the CMS competition repeater, with their live info.
	 *
	 * @return array[]
	 */
	public static function console_comps() {
		$page = self::live_page_id();
		$out  = array();
		if ( ! $page ) {
			return $out;
		}
		foreach ( (array) self::value( $page, 'competitions' ) as $row ) {
			$pid = isset( $row['nld_comp'] ) ? (int) ( is_object( $row['nld_comp'] ) ? $row['nld_comp']->ID : $row['nld_comp'] ) : 0;
			if ( ! $pid ) {
				continue;
			}
			$info = Nera_LD_Draw_Service::product_info( $pid );
			if ( is_wp_error( $info ) ) {
				continue;
			}
			$out[] = array(
				'product_id' => $pid,
				'title'      => $info['title'],
				'status'     => $info['status'],
				'has_winners' => $info['has_winners'],
				'mode'       => isset( $row['nld_run_mode'] ) ? (string) $row['nld_run_mode'] : 'fresh',
				'extra'      => isset( $row['nld_extra_winners'] ) ? (int) $row['nld_extra_winners'] : 1,
			);
		}
		return $out;
	}

	/* -------------------------------------------------------------- shortcodes */

	private static function f( $page, $name, $default = '' ) {
		$v = self::value( $page, $name );
		return ( is_string( $v ) && '' !== trim( $v ) ) ? $v : $default;
	}

	private static function fmt( $gmt ) {
		return $gmt ? wp_date( 'j M Y, H:i', strtotime( $gmt . ' UTC' ) ) : '';
	}

	/** Page title + description above the UI (the theme skips its own title when the page uses Page Components). */
	private static function header( $page, $intro_name = '' ) {
		// No page title here: the theme already prints the page's own H1. Only the optional description is ours.
		$intro = $intro_name ? self::f( $page, $intro_name ) : '';
		if ( ! $intro ) {
			return '';
		}
		return '<header class="nld-head"><p class="nld-intro">' . esc_html( $intro ) . '</p></header>';
	}

	/** The "Access denied" block (texts and button come from the Nera Live Draw component). */
	private static function denied( $page ) {
		echo '<div class="nld-denied" role="alert"><h2 class="nld-title">' . esc_html( self::f( $page, 'denied_title', __( 'Access denied', 'nera-live-draw' ) ) ) . '</h2><p>' . esc_html( self::f( $page, 'denied_text', __( 'You can only watch the live draw.', 'nera-live-draw' ) ) ) . '</p>';
		$link = self::value( $page, 'denied_link' );
		$url  = is_array( $link ) && ! empty( $link['url'] ) ? $link['url'] : '';
		if ( ! $url ) {
			// Fallbacks: the stream link of the results page, then the results page itself.
			$url = (string) self::value( self::public_page_id(), 'stream_url' );
			if ( ! $url && self::public_page_id() ) {
				$url = get_permalink( self::public_page_id() );
			}
		}
		if ( $url ) {
			$label  = is_array( $link ) && ! empty( $link['title'] ) ? $link['title'] : __( 'Watch the live draw', 'nera-live-draw' );
			$target = ( is_array( $link ) && ! empty( $link['target'] ) ) || false !== strpos( $url, '//' ) && 0 !== strpos( $url, home_url() ) ? ' target="_blank" rel="noopener"' : '';
			echo '<p class="nld-denied__cta"><a class="nld-btn nld-btn--primary" href="' . esc_url( $url ) . '"' . $target . '>' . esc_html( $label ) . '</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}

	public static function shortcode_live() {
		$page    = self::live_page_id();
		$mode    = Nera_LD_Settings::mode();
		$allowed = Nera_LD_Access::allowed();

		ob_start();
		echo '<div class="nld nld--live-page">';
		// The description is only for the live console, not for the denied or Result views.
		echo self::header( $page, ( 'live' === $mode && $allowed ) ? 'intro' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $allowed ) {
			// The Live Draw page is for allowed users only, in Live and Result mode alike.
			self::denied( $page );
		} elseif ( 'live' === $mode ) {
			self::console( $page );
		} else {
			self::result( $page );
		}
		echo '</div>';
		return ob_get_clean();
	}

	private static function console( $page ) {
		$missing = Nera_LD_Stage_Config::missing_media();
		if ( $missing ) {
			echo '<p class="nld-notice nld-notice--warn">' . esc_html(
				sprintf(
					/* translators: %s: list of missing video names */
					__( 'Stage videos missing (%s). Upload them in the page editor, tab "Stage media".', 'nera-live-draw' ),
					implode( ', ', $missing )
				)
			) . '</p>';
		}
		?>
		<div id="nld-stage" class="nld-stage-wrap"></div>
		<section class="nld-panel" aria-label="<?php esc_attr_e( 'Draw controls', 'nera-live-draw' ); ?>">
			<div class="nld-field">
				<label for="nld-comp"><?php esc_html_e( 'Competition', 'nera-live-draw' ); ?></label>
				<select id="nld-comp"></select>
				<div class="nld-hint" id="nld-comp-hint"></div>
			</div>
			<div class="nld-field">
				<label for="nld-live"><?php esc_html_e( 'Live number', 'nera-live-draw' ); ?></label>
				<input id="nld-live" type="text" inputmode="numeric" autocomplete="off">
				<div class="nld-hint"><?php esc_html_e( 'Ask a viewer to pick a number in the comments, then type it here.', 'nera-live-draw' ); ?></div>
			</div>
			<div class="nld-actions">
				<span class="nld-actions__spacer" aria-hidden="true">&nbsp;</span>
				<div class="nld-actions__row">
					<button type="button" class="nld-btn nld-btn--primary nld-btn--lg" id="nld-draw" disabled><?php esc_html_e( 'Draw', 'nera-live-draw' ); ?></button>
					<?php if ( Nera_LD_Settings::get( 'allow_multi' ) ) : ?>
						<button type="button" class="nld-btn nld-btn--lg" id="nld-next"><?php esc_html_e( 'Reset', 'nera-live-draw' ); ?></button>
					<?php endif; ?>
					<button type="button" class="nld-btn nld-btn--lg nld-btn--ghost" id="nld-full"><?php esc_html_e( 'Fullscreen', 'nera-live-draw' ); ?></button>
					<button type="button" class="nld-btn nld-btn--lg nld-btn--ghost" id="nld-mute" aria-pressed="false"><?php esc_html_e( 'Sound on', 'nera-live-draw' ); ?></button>
				</div>
				<div class="nld-keys" aria-label="<?php esc_attr_e( 'Keyboard shortcuts', 'nera-live-draw' ); ?>">
					<span><kbd>Space</kbd> <?php esc_html_e( 'draw', 'nera-live-draw' ); ?></span>
					<?php if ( Nera_LD_Settings::get( 'allow_multi' ) ) : ?>
						<span><kbd>R</kbd> <?php esc_html_e( 'reset', 'nera-live-draw' ); ?></span>
					<?php endif; ?>
					<span><kbd>F</kbd> <?php esc_html_e( 'fullscreen', 'nera-live-draw' ); ?></span>
				</div>
			</div>
			<div class="nld-footer">
				<div class="nld-message" id="nld-msg" role="status" aria-live="polite"></div>
			</div>
			<dl class="nld-proof" id="nld-proof"></dl>
		</section>
		<?php
	}

	/**
	 * Result state: winners of the open session (public).
	 */
	private static function result( $page ) {
		global $wpdb;
		$t     = Nera_LD_Database::draws();
		$sid   = Nera_LD_Sessions::open_id();
		$rows  = $sid ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE session_id = %d AND kind = 'live' AND status = 'complete' ORDER BY drawn_at ASC, id ASC", $sid ), ARRAY_A ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL
		$verify = Nera_LD_Pages::public_page_id() ? get_permalink( Nera_LD_Pages::public_page_id() ) : '';

		echo '<h2 class="nld-title">' . esc_html( self::f( $page, 'result_heading', __( 'Winners', 'nera-live-draw' ) ) ) . '</h2>';
		if ( ! $rows ) {
			echo '<p class="nld-notice">' . esc_html( self::f( $page, 'result_empty', __( 'The results will appear here after the live draw.', 'nera-live-draw' ) ) ) . '</p>';
			return;
		}
		echo '<div class="nld-results">';
		foreach ( $rows as $row ) {
			$v = Nera_LD_Draw_Service::view( $row, false );
			echo '<article class="nld-card"><header><h2 class="nld-card__title">' . esc_html( $v['title'] ) . '</h2><span class="nld-card__meta">' . esc_html( self::fmt( $v['drawn_at'] ) ) . '</span></header><ol class="nld-winners">';
			foreach ( $v['picks'] as $p ) {
				echo '<li><span class="nld-winners__name">' . esc_html( $p['name'] ) . '</span><span class="nld-winners__ticket">' . esc_html__( 'Ticket', 'nera-live-draw' ) . ' <b>' . esc_html( $p['ticket'] ) . '</b></span></li>';
			}
			echo '</ol><footer class="nld-card__foot">';
			echo '<span>' . esc_html__( 'Entries', 'nera-live-draw' ) . ': ' . esc_html( number_format_i18n( $v['ticket_count'] ) ) . '</span>';
			echo '<span class="nld-mono" title="' . esc_attr( $v['list_fp'] ) . '">' . esc_html( Nera_LD_Draw_Service::short( $v['list_fp'] ) ) . '</span>';
			if ( $verify ) {
				echo '<a class="nld-link" href="' . esc_url( add_query_arg( 'draw', (int) $v['id'], $verify ) ) . '">' . esc_html__( 'Verify this draw', 'nera-live-draw' ) . '</a>';
			}
			echo '</footer></article>';
		}
		echo '</div>';
	}

	/** Search + date filter (GET form). The Clear button only appears once a filter is applied. */
	private static function filter_form( $self, $q, $from, $to, $filtered ) {
		$label = '';
		if ( $from ) {
			$a     = wp_date( 'j M Y', strtotime( $from . ' 12:00 UTC' ) );
			$label = ( $to && $to !== $from ) ? $a . ' – ' . wp_date( 'j M Y', strtotime( $to . ' 12:00 UTC' ) ) : $a;
		}
		$today  = wp_date( 'Y-m-d' );
		$quick  = array(
			array( __( 'Today', 'nera-live-draw' ), $today, $today ),
			array( __( 'Last 7 days', 'nera-live-draw' ), wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS ), $today ),
			array( __( 'This month', 'nera-live-draw' ), wp_date( 'Y-m-01' ), $today ),
		);
		$to_eff = $to ? $to : $from;
		// When a quick chip already shows the range, the date chip stays neutral (no duplicate highlight).
		$quick_on = false;
		foreach ( $quick as $c ) {
			if ( $from === $c[1] && $to_eff === $c[2] ) {
				$quick_on = true;
			}
		}
		$show_date = $from && ! $quick_on;
		if ( $filtered ) {
			if ( '' !== $q && $from ) {
				/* translators: %s: search text */
				$summary = sprintf( __( 'Showing draws matching “%s” in this date range', 'nera-live-draw' ), $q );
			} elseif ( '' !== $q ) {
				/* translators: %s: search text */
				$summary = sprintf( __( 'Showing draws matching “%s”', 'nera-live-draw' ), $q );
			} else {
				$summary = __( 'Showing draws in this date range', 'nera-live-draw' );
			}
		}
		?>
		<form class="nld-filter" method="get" action="<?php echo esc_url( $self ); ?>" role="search">
			<div class="nld-filter__row">
				<label class="nld-filter__search">
					<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="1.9"/><path d="m20 20-3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
					<input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Search names, tickets, live numbers, fingerprints, competitions…', 'nera-live-draw' ); ?>" aria-label="<?php esc_attr_e( 'Search', 'nera-live-draw' ); ?>" autocomplete="off">
				</label>
				<button type="submit" class="nld-btn nld-btn--primary"><?php esc_html_e( 'Search', 'nera-live-draw' ); ?></button>
				<?php if ( $filtered ) : ?>
					<a class="nld-btn" href="<?php echo esc_url( $self ); ?>"><?php esc_html_e( 'Clear', 'nera-live-draw' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="nld-filter__chips">
				<?php
				foreach ( $quick as $c ) {
					$on  = $from === $c[1] && $to_eff === $c[2];
					$url = add_query_arg( array_filter( array( 'q' => $q, 'from' => $c[1], 'to' => $c[2] ), 'strlen' ), $self );
					echo '<a class="nld-chip' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( $c[0] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				?>
				<div class="nld-date<?php echo $show_date ? ' has-value' : ''; ?>" data-nld-date>
					<button type="button" class="nld-chip nld-date__btn" aria-label="<?php esc_attr_e( 'Pick a date or a date range', 'nera-live-draw' ); ?>" aria-expanded="false">
						<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M7 3v4M17 3v4M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/></svg>
						<span class="nld-date__label"><?php echo ( $show_date && $label ) ? esc_html( $label ) : esc_html__( 'Pick a date or range', 'nera-live-draw' ); ?></span>
					</button>
					<button type="button" class="nld-chip nld-date__x" data-nld-date-x aria-label="<?php esc_attr_e( 'Remove the date filter', 'nera-live-draw' ); ?>">&times;</button>
					<input type="hidden" name="from" value="<?php echo esc_attr( $from ); ?>">
					<input type="hidden" name="to" value="<?php echo esc_attr( $to ); ?>">
				</div>
				<?php if ( $filtered ) : ?>
					<span class="nld-filter__summary"><?php echo esc_html( $summary ); ?></span>
				<?php endif; ?>
			</div>
		</form>
		<?php
	}

	private static function pagination( $self, $pg, $pages, array $args ) {
		if ( $pages < 2 ) {
			return;
		}
		$args = array_filter( $args, 'strlen' );
		$link = static function ( $n ) use ( $self, $args ) {
			return esc_url( add_query_arg( $n > 1 ? array_merge( $args, array( 'pg' => $n ) ) : $args, $self ) );
		};
		echo '<nav class="nld-pager" aria-label="' . esc_attr__( 'Pagination', 'nera-live-draw' ) . '">';
		echo $pg > 1 ? '<a class="nld-pager__a" href="' . $link( $pg - 1 ) . '">&lsaquo; ' . esc_html__( 'Prev', 'nera-live-draw' ) . '</a>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		$show = array_unique( array_filter( array( 1, $pg - 1, $pg, $pg + 1, $pages ), static function ( $n ) use ( $pages ) { return $n >= 1 && $n <= $pages; } ) );
		sort( $show );
		$prev = 0;
		foreach ( $show as $n ) {
			if ( $n - $prev > 1 ) {
				echo '<span class="nld-pager__gap">…</span>';
			}
			echo $n === $pg ? '<span class="nld-pager__a is-current" aria-current="page">' . (int) $n . '</span>' : '<a class="nld-pager__a" href="' . $link( $n ) . '">' . (int) $n . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			$prev = $n;
		}
		echo $pg < $pages ? '<a class="nld-pager__a" href="' . $link( $pg + 1 ) . '">' . esc_html__( 'Next', 'nera-live-draw' ) . ' &rsaquo;</a>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</nav>';
	}

	public static function shortcode_public() {
		global $wpdb;
		$page = self::public_page_id();
		$t    = Nera_LD_Database::draws();
		$self = $page ? get_permalink( $page ) : '';

		ob_start();
		echo '<div class="nld nld--public">';
		if ( self::public_locked() ) {
			echo self::header( $page ); // phpcs:ignore WordPress.Security.EscapeOutput
			self::denied( self::live_page_id() );
			echo '</div>';
			return ob_get_clean();
		}
		echo self::header( $page, 'pub_intro' ); // phpcs:ignore WordPress.Security.EscapeOutput

		$fp = strtolower( (string) get_query_var( 'nld_fp' ) );
		if ( $fp ) {
			echo '<div class="nld-verify" data-nld-fp="' . esc_attr( $fp ) . '"><p class="nld-notice">' . esc_html__( 'Loading…', 'nera-live-draw' ) . '</p></div>';
			echo '<p class="nld-back"><a class="nld-link" href="' . esc_url( $self ) . '">&larr; ' . esc_html__( 'Back to live draw results', 'nera-live-draw' ) . '</a></p></div>';
			return ob_get_clean();
		}

		// No stream link yet: show nothing here (the page editor warns the admin instead).
		$stream = (string) self::value( $page, 'stream_url' );
		$embed  = Nera_LD_Embed::html( $stream, self::f( $page, 'stream_title' ) );
		if ( $embed ) {
			echo '<h2 class="nld-title">' . esc_html( self::f( $page, 'stream_title', __( 'Watch the live draw', 'nera-live-draw' ) ) ) . '</h2>';
			echo $embed; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		$q    = isset( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$from = isset( $_GET['from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['from'] ) ) ? wp_unslash( $_GET['from'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$to   = isset( $_GET['to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['to'] ) ) ? wp_unslash( $_GET['to'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		if ( $from && $to && $to < $from ) {
			list( $from, $to ) = array( $to, $from );
		}
		$filtered = ( '' !== $q || $from );

		self::filter_form( $self, $q, $from, $to, $filtered );

		$all   = Nera_LD_Search::public_rows( $q, $from, $to );
		$per   = max( 1, (int) Nera_LD_Settings::get( 'pub_per_page' ) );
		$pages = max( 1, (int) ceil( count( $all ) / $per ) );
		$pg    = isset( $_GET['pg'] ) ? max( 1, min( $pages, absint( wp_unslash( $_GET['pg'] ) ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$past  = array_slice( $all, ( $pg - 1 ) * $per, $per );
		$cols  = max( 1, min( 4, (int) Nera_LD_Settings::get( 'pub_columns' ) ) );

		$list_h = self::f( $page, 'past_heading', __( 'Draws', 'nera-live-draw' ) );
		if ( 'Past draws' === $list_h ) {
			$list_h = __( 'Draws', 'nera-live-draw' ); // The old default, still saved on existing pages.
		}
		echo '<h2 class="nld-h2">' . esc_html( $list_h ) . '</h2>';
		if ( ! $past ) {
			echo '<p class="nld-notice">' . esc_html( $filtered ? __( 'No draws match your search.', 'nera-live-draw' ) : __( 'No draws yet.', 'nera-live-draw' ) ) . '</p>';
		} else {
			echo '<div class="nld-results" style="--nld-cols:' . (int) $cols . '">';
			foreach ( $past as $row ) {
				$v = Nera_LD_Draw_Service::view( $row, false );
				echo '<article class="nld-card"><header><h3 class="nld-card__title">' . esc_html( $v['title'] ) . '</h3><span class="nld-card__meta">' . esc_html( self::fmt( $v['drawn_at'] ) ) . ( 'superseded' === $v['status'] ? ' · ' . esc_html__( 'replaced by a later draw', 'nera-live-draw' ) : '' ) . '</span></header><ol class="nld-winners">';
				foreach ( $v['picks'] as $p ) {
					echo '<li><span class="nld-winners__name">' . esc_html( $p['name'] ) . '</span><span class="nld-winners__ticket">' . esc_html__( 'Ticket', 'nera-live-draw' ) . ' <b>' . esc_html( $p['ticket'] ) . '</b></span><a class="nld-link nld-winners__verify" href="' . esc_url( self::winner_url( $p['hmac'] ) ) . '">' . esc_html__( 'Verify', 'nera-live-draw' ) . '</a></li>';
				}
				echo '</ol></article>';
			}
			echo '</div>';
			self::pagination( $self, $pg, $pages, array( 'q' => $q, 'from' => $from, 'to' => $to ) );
		}
		echo '</div>';
		return ob_get_clean();
	}
}
