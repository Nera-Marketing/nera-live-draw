<?php
/**
 * Bootstrap.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Plugin {

	/**
	 * Asset version: plugin version + file modification time, so a changed CSS/JS file is never served from a stale browser or CDN cache.
	 *
	 * @param string $rel Path inside the plugin, e.g. assets/css/live-draw.css.
	 * @return string
	 */
	public static function ver( $rel ) {
		$t = @filemtime( NERA_LD_DIR . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return NERA_LD_VERSION . ( $t ? '.' . $t : '' );
	}

	public static function activate() {
		Nera_LD_Database::install();
		Nera_LD_Pages::create_pages();
		Nera_LD_Default_Media::seed();
		if ( false === get_option( Nera_LD_Settings::MODE_OPTION, false ) ) {
			add_option( Nera_LD_Settings::MODE_OPTION, 'result', '', false );
		}
	}

	/**
	 * @return string[] Missing dependencies.
	 */
	public static function missing() {
		$m = array();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$m[] = 'WooCommerce';
		}
		if ( ! class_exists( 'LTY_Lottery_Winner' ) || ! function_exists( 'lty_get_valid_winner_lottery_tickets' ) ) {
			$m[] = 'Lottery for WooCommerce';
		}
		return $m;
	}

	public static function boot() {
		load_plugin_textdomain( 'nera-live-draw', false, dirname( plugin_basename( NERA_LD_FILE ) ) . '/languages' );

		$missing = self::missing();
		if ( $missing ) {
			add_action(
				'admin_notices',
				static function () use ( $missing ) {
					echo '<div class="notice notice-error"><p>' . esc_html(
						sprintf(
							/* translators: %s: plugin names */
							__( 'Nera Live Draw needs these plugins to be active: %s.', 'nera-live-draw' ),
							implode( ', ', $missing )
						)
					) . '</p></div>';
				}
			);
			return;
		}

		add_action( 'plugins_loaded', array( 'Nera_LD_Database', 'maybe_upgrade' ), 30 );
		add_action(
			'init',
			static function () {
				if ( ! function_exists( 'acf_add_local_field_group' ) ) {
					add_action(
						'admin_notices',
						static function () {
							echo '<div class="notice notice-warning"><p>' . esc_html__( 'Nera Live Draw: Advanced Custom Fields Pro is needed for the page fields.', 'nera-live-draw' ) . '</p></div>';
						}
					);
				}
				// Pages may have been trashed: recreate on next admin load.
				if ( is_admin() && ( ! Nera_LD_Pages::live_page_id() || ! Nera_LD_Pages::public_page_id() ) ) {
					Nera_LD_Pages::create_pages();
				}
			},
			20
		);

		Nera_LD_ACF_Fields::init();
		Nera_LD_Pages::init();
		Nera_LD_REST::init();
		Nera_LD_Admin::init();
		Nera_LD_Default_Media::init();
	}
}
