<?php
/**
 * Builds the pack object the player needs. Three sources are merged:
 *   1. core defaults        includes/config/stage-defaults.php  (timing, layout, fallback copy and colours)
 *   2. CMS fields           Live Draw page: copy, videos, poster, logo, colours, advanced overrides
 *   3. the site's own data  (competition title, entries, winner...) which the draw service passes to the player at runtime
 *
 * The font is never a field: the stage uses the child theme's --font-heading.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Stage_Config {

	/** Top-level keys the Advanced JSON may override. */
	const OVERRIDABLE = array( 'cues', 'countdown', 'reveal', 'hold', 'crossfade', 'endCard' );

	/**
	 * @return array
	 */
	public static function defaults() {
		return (array) include NERA_LD_DIR . 'includes/config/stage-defaults.php';
	}

	/**
	 * @param string $name Field name without the nld_ prefix.
	 * @return mixed
	 */
	private static function field( $name ) {
		$page = Nera_LD_Pages::live_page_id();
		return $page ? Nera_LD_Pages::value( $page, $name ) : '';
	}

	/**
	 * @param mixed $id Attachment ID (or array with ID).
	 * @return string URL or ''.
	 */
	private static function url( $id ) {
		if ( is_array( $id ) && isset( $id['ID'] ) ) {
			$id = $id['ID'];
		}
		$id = (int) $id;
		return $id ? (string) wp_get_attachment_url( $id ) : '';
	}

	/**
	 * Deep merge where non-empty overrides win.
	 */
	private static function merge( array $base, array $over ) {
		foreach ( $over as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) && array_values( $v ) !== $v ) {
				$base[ $k ] = self::merge( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * @return array Pack for NeraDraw.mount().
	 */
	public static function build() {
		$pack = self::defaults();

		foreach ( array( 'live', 'eyebrow', 'waiting', 'congrats', 'ticket' ) as $k ) {
			$v = self::field( 'copy_' . $k );
			if ( is_string( $v ) && '' !== trim( $v ) ) {
				$pack['copy'][ $k ] = wp_strip_all_tags( $v );
			}
		}
		$label = self::field( 'reveal_label' );
		if ( is_string( $label ) && '' !== trim( $label ) ) {
			$pack['reveal']['label'] = wp_strip_all_tags( $label );
		}

		$map = array(
			'accent'      => 'accent',
			'accent_soft' => 'accentSoft',
			'text'        => 'text',
			'muted'       => 'muted',
			'live'        => 'live',
			'bg'          => 'bg',
		);
		foreach ( $map as $field => $key ) {
			$v = self::field( 'color_' . $field );
			if ( is_string( $v ) && preg_match( '/^#[0-9a-fA-F]{3,8}$/', $v ) ) {
				$pack['brand'][ $key ] = $v;
			}
		}

		$clips = array();
		foreach ( array( 'intro', 'loop', 'outro', 'idle' ) as $c ) {
			$u = self::url( self::field( 'video_' . $c ) );
			if ( $u ) {
				$clips[ $c ] = $u;
			}
		}
		$poster = self::url( self::field( 'poster' ) );
		if ( $poster ) {
			$clips['poster'] = $poster;
		}
		$pack['clips'] = $clips;

		$logo = self::url( self::field( 'logo' ) );
		if ( $logo ) {
			$pack['brand']['logo'] = $logo;
		}

		// Advanced overrides (validated JSON, whitelisted keys only).
		$json = self::field( 'overrides' );
		if ( is_string( $json ) && '' !== trim( $json ) ) {
			$over = json_decode( $json, true );
			if ( is_array( $over ) ) {
				foreach ( $over as $k => $v ) {
					if ( in_array( $k, self::OVERRIDABLE, true ) && is_array( $v ) === is_array( $pack[ $k ] ) ) {
						$pack[ $k ] = is_array( $v ) && is_array( $pack[ $k ] ) ? self::merge( $pack[ $k ], $v ) : $v;
					}
				}
				if ( isset( $over['brand']['logoWidth'] ) && is_numeric( $over['brand']['logoWidth'] ) ) {
					$pack['brand']['logoWidth'] = (float) $over['brand']['logoWidth'];
				}
			}
		}

		// The child theme owns the font.
		$pack['brand']['fontCss'] = 'var(--font-heading, "Archivo"), system-ui, sans-serif';

		/**
		 * Last chance for a site to adjust the stage pack.
		 *
		 * @param array $pack Pack.
		 */
		return apply_filters( 'nera_ld_stage_pack', $pack );
	}

	/**
	 * Which media is still missing (for the admin notice).
	 *
	 * @return string[]
	 */
	public static function missing_media() {
		$p       = self::build();
		$missing = array();
		foreach ( array( 'intro', 'loop', 'outro' ) as $c ) {
			if ( empty( $p['clips'][ $c ] ) ) {
				$missing[] = $c;
			}
		}
		return $missing;
	}
}
