<?php
/**
 * Default stage media. The plugin ships the demo videos / poster / logo in assets/default-media/ and, on activation,
 * uploads them to the Media Library and assigns them to the Nera Live Draw component, but only for fields that are still
 * empty (existing CMS choices are never overwritten). Clients replace them with their own files in the CMS.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

class Nera_LD_Default_Media {

	const FLAG = 'nera_ld_media_seeded';

	/** field name (no nld_ prefix) => file in assets/default-media/ and attachment title. */
	private static function files() {
		return array(
			'video_intro'  => array( 'intro.mp4', 'Intro (Live Draw)' ),
			'video_loop'   => array( 'loop.mp4', 'Loop (Live Draw)' ),
			'video_outro'  => array( 'outro.mp4', 'Outro (Live Draw)' ),
			'poster'       => array( 'poster.jpg', 'Poster (Live Draw)' ),
			'logo'         => array( 'logo.webp', 'Logo (Live Draw)' ),
		);
	}

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_seed' ) );
	}

	/** Retry once from the admin when activation could not seed (ACF not loaded yet, upload error, update from an older version). */
	public static function maybe_seed() {
		if ( get_option( self::FLAG ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		self::seed();
	}

	/**
	 * Upload the bundled files into empty fields. Sets the flag only when everything that was needed has been assigned.
	 *
	 * @return bool True when nothing is left to seed.
	 */
	public static function seed() {
		$page = Nera_LD_Pages::live_page_id();
		if ( ! $page || ! function_exists( 'update_field' ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$values = array();
		$failed = false;
		foreach ( self::files() as $field => $pair ) {
			if ( Nera_LD_Pages::value( $page, $field ) ) {
				continue; // Already set in the CMS.
			}
			$path = NERA_LD_DIR . 'assets/default-media/' . $pair[0];
			if ( ! is_readable( $path ) ) {
				continue;
			}
			$tmp = wp_tempnam( $pair[0] );
			if ( ! $tmp || ! copy( $path, $tmp ) ) {
				$failed = true;
				continue;
			}
			$id = media_handle_sideload( array( 'name' => $pair[0], 'tmp_name' => $tmp ), $page, $pair[1] );
			if ( is_wp_error( $id ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				$failed = true;
				continue;
			}
			$values[ $field ] = (int) $id;
		}
		if ( $values ) {
			Nera_LD_Pages::save_values( $page, $values ); // update_field() also returns false for "unchanged", so verify by reading back.
			foreach ( $values as $field => $id ) {
				if ( (int) Nera_LD_Pages::value( $page, $field ) !== $id ) {
					$failed = true;
				}
			}
		}
		if ( ! $failed ) {
			update_option( self::FLAG, 1, false );
		}
		return ! $failed;
	}
}
