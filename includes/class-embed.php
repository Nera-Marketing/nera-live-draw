<?php
/**
 * Turns a pasted YouTube or Facebook link into a safe iframe. Only those hosts are accepted.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_Embed {

	/**
	 * @param string $url Pasted link.
	 * @return string Embed URL or '' when the link is not a supported stream.
	 */
	public static function src( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) ) {
			return '';
		}
		$host = strtolower( preg_replace( '/^(www\.|m\.)/', '', $parts['host'] ) );
		$path = isset( $parts['path'] ) ? $parts['path'] : '';

		if ( in_array( $host, array( 'youtube.com', 'youtube-nocookie.com' ), true ) || 'youtu.be' === $host ) {
			$id = '';
			if ( 'youtu.be' === $host ) {
				$id = trim( $path, '/' );
			} elseif ( preg_match( '#^/(?:live|embed|shorts)/([A-Za-z0-9_-]{6,20})#', $path, $m ) ) {
				$id = $m[1];
			} elseif ( isset( $parts['query'] ) ) {
				parse_str( $parts['query'], $q );
				$id = isset( $q['v'] ) ? (string) $q['v'] : '';
			}
			return preg_match( '/^[A-Za-z0-9_-]{6,20}$/', $id ) ? 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0' : '';
		}

		if ( in_array( $host, array( 'facebook.com', 'fb.watch', 'fb.com' ), true ) ) {
			return 'https://www.facebook.com/plugins/video.php?show_text=false&href=' . rawurlencode( $url );
		}
		return '';
	}

	/**
	 * @param string $url   Pasted link.
	 * @param string $title Accessible title.
	 * @return string HTML.
	 */
	public static function html( $url, $title = '' ) {
		$src = self::src( $url );
		if ( ! $src ) {
			return '';
		}
		return '<div class="nld-embed"><iframe src="' . esc_url( $src ) . '" title="' . esc_attr( $title ? $title : __( 'Live stream', 'nera-live-draw' ) ) . '" loading="lazy" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
	}
}
