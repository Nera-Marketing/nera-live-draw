<?php
/**
 * WP-CLI helpers (setup only, not a feature of the plugin UI).
 *
 *   wp nera-live-draw seed-media <dir>   Upload the stage videos / poster / logo found in <dir> to the Media Library and
 *                                        assign them to the Live Draw page fields. <dir> holds a demo-pack layout:
 *                                        pack.json (read for the file names) + the files it points to. Used to seed Dino's
 *                                        T-Rex videos; other clients upload their own in the CMS.
 *   wp nera-live-draw status             Show pages, mode, session and dependency state.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

class Nera_LD_CLI {

	/**
	 * Upload stage media from a pack folder and assign it to the Live Draw page.
	 *
	 * ## OPTIONS
	 *
	 * <dir>
	 * : Folder containing pack.json and the files it references.
	 *
	 * @subcommand seed-media
	 *
	 * @param array $args Positional args: <dir>.
	 */
	public function seed_media( $args ) {
		$dir = isset( $args[0] ) ? rtrim( str_replace( chr( 92 ), '/', $args[0] ), '/' ) : '';
		if ( ! $dir || ! is_dir( $dir ) || ! is_readable( $dir . '/pack.json' ) ) {
			WP_CLI::error( 'Give the folder that contains pack.json.' );
		}
		$page = Nera_LD_Pages::live_page_id();
		if ( ! $page ) {
			WP_CLI::error( 'The Live Draw page does not exist. Activate the plugin first.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$pack  = json_decode( (string) file_get_contents( $dir . '/pack.json' ), true );
		$clips = isset( $pack['clips'] ) ? (array) $pack['clips'] : array();
		$map   = array(
			'intro'  => array( 'video_intro', isset( $clips['intro'] ) ? $clips['intro'] : '' ),
			'loop'   => array( 'video_loop', isset( $clips['loop'] ) ? $clips['loop'] : '' ),
			'outro'  => array( 'video_outro', isset( $clips['outro'] ) ? $clips['outro'] : '' ),
			'idle'   => array( 'video_idle', isset( $clips['idle'] ) ? $clips['idle'] : '' ),
			'poster' => array( 'poster', isset( $clips['poster'] ) ? $clips['poster'] : '' ),
			'logo'   => array( 'logo', isset( $pack['brand']['logo'] ) ? $pack['brand']['logo'] : '' ),
		);

		$values = array();
		foreach ( $map as $label => $pair ) {
			list( $key, $file ) = $pair;
			if ( '' === $file ) {
				continue;
			}
			$path = $dir . '/' . ltrim( $file, '/' );
			if ( ! is_readable( $path ) ) {
				WP_CLI::warning( "Skipped $label: $file not found." );
				continue;
			}
			$tmp = wp_tempnam( basename( $path ) );
			copy( $path, $tmp );
			$id = media_handle_sideload( array( 'name' => basename( $path ), 'tmp_name' => $tmp ), $page, ucfirst( $label ) . ' (Live Draw)' );
			if ( is_wp_error( $id ) ) {
				@unlink( $tmp ); // phpcs:ignore
				WP_CLI::warning( "Failed $label: " . $id->get_error_message() );
				continue;
			}
			$values[ $key ] = (int) $id;
			WP_CLI::success( "$label -> attachment $id" );
		}
		if ( $values ) {
			Nera_LD_Pages::save_values( $page, $values );
			WP_CLI::success( 'Assigned to the Nera Live Draw component on the Live Draw page.' );
		}
	}

	public function status() {
		$rows = array(
			array( 'item' => 'Live Draw page', 'value' => Nera_LD_Pages::live_page_id() . ' ' . ( Nera_LD_Pages::live_page_id() ? get_permalink( Nera_LD_Pages::live_page_id() ) : '' ) ),
			array( 'item' => 'Live Draws page', 'value' => Nera_LD_Pages::public_page_id() . ' ' . ( Nera_LD_Pages::public_page_id() ? get_permalink( Nera_LD_Pages::public_page_id() ) : '' ) ),
			array( 'item' => 'Mode', 'value' => Nera_LD_Settings::mode() ),
			array( 'item' => 'Open session', 'value' => (string) Nera_LD_Sessions::open_id() ),
			array( 'item' => 'Missing deps', 'value' => implode( ', ', Nera_LD_Plugin::missing() ) ?: 'none' ),
			array( 'item' => 'Missing stage videos', 'value' => implode( ', ', Nera_LD_Stage_Config::missing_media() ) ?: 'none' ),
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'value' ) );
	}
}

WP_CLI::add_command( 'nera-live-draw', 'Nera_LD_CLI' );
