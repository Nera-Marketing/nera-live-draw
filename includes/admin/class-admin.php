<?php
/**
 * wp-admin: "Nera Live Draw Results" (tabs: Results, Settings) and the competition popup on the Live Draw page editor.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Admin {

	const SLUG = 'nera-live-draw-results';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_nera_ld_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	public static function menu() {
		if ( ! Nera_LD_Access::allowed() ) {
			return;
		}
		add_menu_page(
			__( 'Nera Live Draw Results', 'nera-live-draw' ),
			__( 'Nera Live Draw', 'nera-live-draw' ),
			'read',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-awards',
			58
		);
	}

	public static function enqueue( $hook ) {
		if ( ! Nera_LD_Access::allowed() ) {
			return;
		}
		$rest = array(
			'rest'  => esc_url_raw( rest_url( NERA_LD_REST_NS . '/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		);

		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'nera-ld-admin', NERA_LD_URL . 'assets/css/admin.css', array(), NERA_LD_VERSION );
			wp_enqueue_script( 'nera-ld-admin', NERA_LD_URL . 'assets/js/admin-results.js', array(), NERA_LD_VERSION, true );
			wp_localize_script( 'nera-ld-admin', 'NeraLD', $rest );
			return;
		}

		// Competition popup on the Live Draw page editor.
		if ( in_array( $hook, array( 'post.php' ), true ) ) {
			$id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			if ( $id && $id === Nera_LD_Pages::live_page_id() ) {
				wp_enqueue_style( 'nera-ld-admin', NERA_LD_URL . 'assets/css/admin.css', array(), NERA_LD_VERSION );
				wp_enqueue_script( 'nera-ld-popup', NERA_LD_URL . 'assets/js/admin-popup.js', array( 'jquery' ), NERA_LD_VERSION, true );
				wp_localize_script( 'nera-ld-popup', 'NeraLD', $rest );
			}
		}
	}

	public static function notices() {
		if ( ! Nera_LD_Access::allowed() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'page' !== $screen->post_type ) {
			return;
		}
		$id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id && $id === Nera_LD_Pages::public_page_id() && '' === trim( (string) Nera_LD_Pages::value( $id, 'stream_url' ) ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Nera Live Draw: no Facebook or YouTube live link yet. Add it in the "Nera Live Draws" component below ("Facebook or YouTube live link"); until then the stream block is not shown on the page.', 'nera-live-draw' ) . '</p></div>';
		}
		if ( $id && $id === Nera_LD_Pages::live_page_id() ) {
			$missing = Nera_LD_Stage_Config::missing_media();
			if ( $missing ) {
				echo '<div class="notice notice-warning"><p>' . esc_html(
					sprintf(
						/* translators: %s: missing videos */
						__( 'Nera Live Draw: stage videos missing (%s). Upload them in the "Stage media" tab below.', 'nera-live-draw' ),
						implode( ', ', $missing )
					)
				) . '</p></div>';
			}
		}
	}

	public static function save_settings() {
		if ( ! Nera_LD_Access::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nera-live-draw' ), 403 );
		}
		check_admin_referer( 'nera_ld_save_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		Nera_LD_Settings::save( wp_unslash( $_POST['nld'] ?? array() ) );
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'settings', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render() {
		if ( ! Nera_LD_Access::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'nera-live-draw' ), 403 );
		}
		$tab = isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ? 'settings' : 'results'; // phpcs:ignore WordPress.Security.NonceVerification
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		echo '<div class="wrap nld-admin"><h1>' . esc_html__( 'Nera Live Draw Results', 'nera-live-draw' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper">';
		echo '<a class="nav-tab' . ( 'results' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html__( 'Results', 'nera-live-draw' ) . '</a>';
		echo '<a class="nav-tab' . ( 'settings' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', 'settings', $url ) ) . '">' . esc_html__( 'Settings', 'nera-live-draw' ) . '</a>';
		echo '</nav>';

		if ( 'settings' === $tab ) {
			self::settings_form();
		} else {
			self::results_shell();
		}
		echo '</div>';
	}

	private static function results_shell() {
		$mode = Nera_LD_Settings::mode();
		$live = Nera_LD_Pages::live_page_id();
		?>
		<div class="nld-admin__session" data-nld-session>
			<strong><?php esc_html_e( 'Live Draw page mode', 'nera-live-draw' ); ?></strong>
			<span class="nld-admin__switch" role="group">
				<button type="button" class="button<?php echo 'live' === $mode ? ' button-primary' : ''; ?>" data-nld-mode="live"><?php esc_html_e( 'Live', 'nera-live-draw' ); ?></button>
				<button type="button" class="button<?php echo 'result' === $mode ? ' button-primary' : ''; ?>" data-nld-mode="result"><?php esc_html_e( 'Result', 'nera-live-draw' ); ?></button>
			</span>
			<button type="button" class="button" data-nld-reset-session><?php esc_html_e( 'Reset session data', 'nera-live-draw' ); ?></button>
			<?php if ( $live ) : ?>
				<a href="<?php echo esc_url( get_permalink( $live ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Live Draw page', 'nera-live-draw' ); ?></a>
				<a href="<?php echo esc_url( get_edit_post_link( $live ) ); ?>"><?php esc_html_e( 'Edit in CMS', 'nera-live-draw' ); ?></a>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Live: only allowed users see the draw console. Result: public, shows the winners of the open session. Reset starts a new empty session; nothing is deleted from the results below.', 'nera-live-draw' ); ?></p>
		</div>
		<div class="nld-admin__bar">
			<input type="search" id="nld-q" class="regular-text" placeholder="<?php esc_attr_e( 'Search names, tickets, live numbers, fingerprints, order IDs, competitions, dates…', 'nera-live-draw' ); ?>" autocomplete="off">
			<span id="nld-count" class="nld-admin__count"></span>
		</div>
		<div id="nld-results" aria-live="polite"><p><?php esc_html_e( 'Loading…', 'nera-live-draw' ); ?></p></div>
		<div id="nld-pager" class="nld-admin__pager"></div>
		<?php
	}

	/** One settings row: label + help on the left, the control on the right. */
	private static function row( $label, $help, $control, $attrs = '' ) {
		echo '<div class="nld-row" ' . $attrs . '><div class="nld-row__label"><strong>' . esc_html( $label ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $help ) {
			echo '<span>' . esc_html( $help ) . '</span>';
		}
		echo '</div><div class="nld-row__control">' . $control . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/** An on/off switch (a checkbox underneath, so it posts like one). */
	private static function toggle( $name, $on, $text = '', $value = '1' ) {
		return '<label class="nld-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . checked( $on, true, false ) . '><span class="nld-switch__track" aria-hidden="true"></span>'
			. ( $text ? '<span class="nld-switch__text">' . esc_html( $text ) . '</span>' : '' ) . '</label>';
	}

	private static function select( $name, $current, array $options ) {
		$h = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $v => $label ) {
			$h .= '<option value="' . esc_attr( $v ) . '" ' . selected( $current, $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $h . '</select>';
	}

	private static function settings_form() {
		$s = Nera_LD_Settings::all();
		if ( ! empty( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'nera-live-draw' ) . '</p></div>';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nld-admin__form nld-settings">
			<input type="hidden" name="action" value="nera_ld_save_settings">
			<?php wp_nonce_field( 'nera_ld_save_settings' ); ?>

			<section class="nld-card">
				<h2><?php esc_html_e( 'Winners', 'nera-live-draw' ); ?></h2>
				<?php
				self::row( __( 'Allow multiple winners', 'nera-live-draw' ), __( 'Off: every competition draws exactly one winner, whatever the competition itself says.', 'nera-live-draw' ), self::toggle( 'nld[allow_multi]', ! empty( $s['allow_multi'] ), '' ), 'data-nld-master="multi"' );
				self::row(
					__( 'Winners per draw', 'nera-live-draw' ),
					__( 'How many winners a competition gets.', 'nera-live-draw' ),
					self::select(
						'nld[winners_mode]',
						$s['winners_mode'],
						array(
							'competition' => __( 'As set on each competition (Lottery → number of winners)', 'nera-live-draw' ),
							'fixed'       => __( 'Fixed number for every competition', 'nera-live-draw' ),
						)
					) . ' <input type="number" min="1" max="50" name="nld[winners_fixed]" value="' . esc_attr( $s['winners_fixed'] ) . '" class="small-text" data-nld-show-mode="fixed">',
					'data-nld-needs="multi"'
				);
				self::row(
					__( 'How several winners are drawn', 'nera-live-draw' ),
					'',
					self::select(
						'nld[multi_flow]',
						$s['multi_flow'],
						array(
							'sequential' => __( 'One at a time: a new live number for each winner (recommended)', 'nera-live-draw' ),
							'batch'      => __( 'All at once: one live number draws every winner', 'nera-live-draw' ),
						)
					),
					'data-nld-needs="multi"'
				);
				self::row(
					__( 'Winner name shown publicly', 'nera-live-draw' ),
					'',
					self::select(
						'nld[name_format]',
						$s['name_format'],
						array(
							'first_initial' => __( 'First name + surname initial (Sophie L.)', 'nera-live-draw' ),
							'full'          => __( 'Full name', 'nera-live-draw' ),
							'username'      => __( 'Username', 'nera-live-draw' ),
						)
					)
				);
				?>
			</section>

			<section class="nld-card">
				<h2><?php esc_html_e( 'Live draw', 'nera-live-draw' ); ?></h2>
				<?php
				self::row( __( 'Allowed user IDs', 'nera-live-draw' ), __( 'Only these users can open the live console, run a draw and reset the session. Separate several IDs with commas. Default: 1.', 'nera-live-draw' ), '<input type="text" name="nld[allowed_users]" value="' . esc_attr( implode( ', ', (array) $s['allowed_users'] ) ) . '" class="regular-text">' );
				self::row(
					__( 'Live number length', 'nera-live-draw' ),
					__( 'Digits 0-9 only.', 'nera-live-draw' ),
					'<input type="number" min="1" max="18" name="nld[live_min]" value="' . esc_attr( $s['live_min'] ) . '" class="small-text"> <span class="nld-dash">–</span> <input type="number" min="1" max="18" name="nld[live_max]" value="' . esc_attr( $s['live_max'] ) . '" class="small-text"> ' . esc_html__( 'digits', 'nera-live-draw' )
				);
				self::row(
					__( 'Competitions that can be chosen', 'nera-live-draw' ),
					'',
					'<div class="nld-stack">' . self::toggle( 'nld[eligible_statuses][]', in_array( 'closed', (array) $s['eligible_statuses'], true ), __( 'Closed', 'nera-live-draw' ), 'closed' )
					. self::toggle( 'nld[eligible_statuses][]', in_array( 'failed', (array) $s['eligible_statuses'], true ), __( 'Failed (minimum entries not reached)', 'nera-live-draw' ), 'failed' ) . '</div>'
				);
				?>
			</section>

			<section class="nld-card">
				<h2><?php esc_html_e( 'Pages', 'nera-live-draw' ); ?></h2>
				<?php
				self::row(
					__( 'Visitors when the page is Live', 'nera-live-draw' ),
					__( 'What people who are not allowed see on the Live Draw page while it is in Live mode.', 'nera-live-draw' ),
					self::select(
						'nld[outsider]',
						$s['outsider'],
						array(
							'message' => __( 'Show an "Access denied" message (403)', 'nera-live-draw' ),
							'result'  => __( 'Show the Result view instead', 'nera-live-draw' ),
							'home'    => __( 'Redirect to the home page', 'nera-live-draw' ),
						)
					)
				);
				self::row( __( 'Live Draws page while Live', 'nera-live-draw' ), __( 'When the mode is Live, allowed users are redirected from the Live Draws page to the Live Draw page and everyone else sees "Access denied". Verify links (?draw=ID) always work.', 'nera-live-draw' ), self::toggle( 'nld[redirect_public]', ! empty( $s['redirect_public'] ), '' ) );
				self::row( __( 'Draw details on the Live Draw page', 'nera-live-draw' ), __( 'Show the technical details (entries, fingerprints, seed, position, independent check) under the stage. Meant for understanding the mechanism, not for the audience.', 'nera-live-draw' ), self::toggle( 'nld[show_proof]', ! empty( $s['show_proof'] ), '' ) );
				?>
			</section>
			<section class="nld-card">
				<h2><?php esc_html_e( 'Live Draw Results page', 'nera-live-draw' ); ?></h2>
				<?php
				self::row( __( 'Items per row', 'nera-live-draw' ), __( 'How many draws sit side by side (1 to 4). Smaller screens show fewer.', 'nera-live-draw' ), '<input type="number" min="1" max="4" name="nld[pub_columns]" value="' . esc_attr( $s['pub_columns'] ) . '" class="small-text">' );
				self::row( __( 'Items per page', 'nera-live-draw' ), __( 'Draws shown before the pagination appears (1 to 100).', 'nera-live-draw' ), '<input type="number" min="1" max="100" name="nld[pub_per_page]" value="' . esc_attr( $s['pub_per_page'] ) . '" class="small-text">' );
				?>
			</section>
			<?php submit_button(); ?>
		</form>
		<?php
	}
}
