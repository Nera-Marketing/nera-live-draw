<?php
/**
 * CMS fields (ACF local field groups) for the two pages, plus the competition picker rules.
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

final class Nera_LD_ACF_Fields {

	public static function init() {
		add_action( 'acf/init', array( __CLASS__, 'register_lookup' ) );
		add_filter( 'acf/load_field/key=field_page_components', array( __CLASS__, 'add_layouts' ) );
		add_filter( 'acf/fields/post_object/query/key=field_nld_comp', array( __CLASS__, 'comp_query' ), 10, 3 );
		add_filter( 'acf/validate_value/key=field_nld_overrides', array( __CLASS__, 'validate_overrides' ), 10, 4 );
		add_filter( 'acf/validate_value/key=field_nld_comp', array( __CLASS__, 'validate_comp' ), 10, 4 );
	}

	/**
	 * Only closed (and optionally failed) lottery competitions, plus finished ones so the "already has winners"
	 * popup can offer the re-run choices.
	 */
	public static function comp_query( $args, $field, $post_id ) {
		unset( $field, $post_id );
		$map  = array( 'closed' => 'lty_lottery_closed', 'failed' => 'lty_lottery_failed' );
		$want = array( 'lty_lottery_finished' );
		foreach ( (array) Nera_LD_Settings::get( 'eligible_statuses' ) as $s ) {
			if ( isset( $map[ $s ] ) ) {
				$want[] = $map[ $s ];
			}
		}
		$args['post_type']   = 'product';
		$args['post_status'] = 'publish';
		$args['meta_query']  = array(
			array(
				'key'     => '_lty_lottery_status',
				'value'   => $want,
				'compare' => 'IN',
			),
		);
		return $args;
	}

	public static function validate_overrides( $valid, $value, $field, $input ) {
		unset( $field, $input );
		if ( true !== $valid || '' === trim( (string) $value ) ) {
			return $valid;
		}
		$j = json_decode( (string) $value, true );
		if ( ! is_array( $j ) ) {
			return __( 'This is not valid JSON.', 'nera-live-draw' );
		}
		$bad = array_diff( array_keys( $j ), array_merge( Nera_LD_Stage_Config::OVERRIDABLE, array( 'brand' ) ) );
		if ( $bad ) {
			/* translators: %s: key list */
			return sprintf( __( 'Unknown keys: %s', 'nera-live-draw' ), implode( ', ', $bad ) );
		}
		return true;
	}

	/**
	 * Server-side guard for the competition picker (the popup is only a convenience).
	 */
	public static function validate_comp( $valid, $value, $field, $input ) {
		unset( $field, $input );
		if ( true !== $valid || ! $value ) {
			return $valid;
		}
		$info = Nera_LD_Draw_Service::product_info( (int) $value );
		if ( is_wp_error( $info ) ) {
			return $info->get_error_message();
		}
		if ( ! $info['eligible'] ) {
			return __( 'This competition is not closed yet.', 'nera-live-draw' );
		}
		return true;
	}

	private static function color( $name, $label, $default ) {
		return array(
			'key'           => 'field_nld_color_' . $name,
			'label'         => $label,
			'name'          => 'nld_color_' . $name,
			'type'          => 'color_picker',
			'default_value' => $default,
			'wrapper'       => array( 'width' => '33' ),
		);
	}

	private static function text( $name, $label, $default = '', $instr = '' ) {
		return array(
			'key'           => 'field_nld_' . $name,
			'label'         => $label,
			'name'          => 'nld_' . $name,
			'type'          => 'text',
			'default_value' => $default,
			'placeholder'   => $default,
			'instructions'  => $instr,
		);
	}

	private static function video( $name, $label, $instr ) {
		return array(
			'key'           => 'field_nld_video_' . $name,
			'label'         => $label,
			'name'          => 'nld_video_' . $name,
			'type'          => 'file',
			'return_format' => 'id',
			'library'       => 'all',
			'mime_types'    => 'mp4,webm',
			'instructions'  => $instr,
			'wrapper'       => array( 'width' => '50' ),
		);
	}

	/**
	 * Add our two layouts to the theme's Page Components flexible content (admin: only on our own pages).
	 *
	 * @param array $field The page_components field.
	 * @return array
	 */
	public static function add_layouts( $field ) {
		if ( ! isset( $field['layouts'] ) || ! is_array( $field['layouts'] ) ) {
			return $field;
		}
		$post = 0;
		if ( is_admin() ) {
			// phpcs:disable WordPress.Security.NonceVerification
			$post = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : ( isset( $_POST['post_ID'] ) ? absint( wp_unslash( $_POST['post_ID'] ) ) : 0 );
			// phpcs:enable
		}
		$live = Nera_LD_Pages::live_page_id();
		$pub  = Nera_LD_Pages::public_page_id();
		foreach ( self::layouts() as $layout ) {
			$page = 'NeraLiveDraw' === $layout['name'] ? $live : $pub;
			if ( ! $page || ( is_admin() && $post !== $page ) ) {
				continue;
			}
			$layout['sub_fields'] = array_map( array( __CLASS__, 'valid' ), $layout['sub_fields'] );
			$field['layouts'][ $layout['key'] ] = $layout;
		}
		return $field;
	}

	/**
	 * ACF's AJAX search finds a field by key. Fields that live inside a layout we add at runtime are not stored anywhere,
	 * so register the competition picker (same key) in a group that never shows, to make its search work.
	 */
	public static function register_lookup() {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		acf_add_local_field_group(
			array(
				'key'      => 'group_nld_lookup',
				'title'    => 'Nera Live Draw (lookup)',
				'fields'   => array(
					array(
						'key'           => 'field_nld_comp',
						'label'         => 'Competition',
						'name'          => 'nld_comp',
						'type'          => 'post_object',
						'post_type'     => array( 'product' ),
						'return_format' => 'id',
						'ui'            => 1,
					),
				),
				'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'nld-never' ) ) ),
			)
		);
	}

	/** Fill in the ACF defaults (_name, multiple, return_format…) the way local groups get them, recursively. */
	public static function valid( $f ) {
		if ( function_exists( 'acf_get_valid_field' ) ) {
			$subs = isset( $f['sub_fields'] ) ? $f['sub_fields'] : null;
			$f    = acf_get_valid_field( $f );
			if ( is_array( $subs ) ) {
				$f['sub_fields'] = array_map( array( __CLASS__, 'valid' ), $subs );
			}
		}
		return $f;
	}

	/** @return array[] the two layout definitions. */
	private static function layouts() {
		$d = Nera_LD_Stage_Config::defaults();
		$c = $d['copy'];

		$upload = (int) wp_max_upload_size();
		/* translators: %s: size like 8 MB */
		$limit = sprintf( __( 'Server upload limit: %s.', 'nera-live-draw' ), size_format( $upload ) );

		$out = array();

		{
			$out[] = array(
					'key'      => 'layout_nld_live',
					'name'     => 'NeraLiveDraw',
					'label'    => __( 'Nera Live Draw', 'nera-live-draw' ),
					'display'  => 'block',
					'min'      => '',
					'max'      => 1,
					'sub_fields' => array(
						array( 'key' => 'field_nld_tab_comps', 'label' => __( 'Competitions', 'nera-live-draw' ), 'type' => 'tab', 'name' => '' ),
						array(
							'key'          => 'field_nld_competitions',
							'label'        => __( 'Competitions for the next live', 'nera-live-draw' ),
							'name'         => 'nld_competitions',
							'type'         => 'repeater',
							'instructions' => __( 'Add the closed competitions you will draw. If a competition already has winners you will be asked what to do.', 'nera-live-draw' ),
							'layout'       => 'table',
							'button_label' => __( 'Add competition', 'nera-live-draw' ),
							'sub_fields'   => array(
								array(
									'key'           => 'field_nld_comp',
									'label'         => __( 'Competition', 'nera-live-draw' ),
									'name'          => 'nld_comp',
									'type'          => 'post_object',
									'post_type'     => array( 'product' ),
									'return_format' => 'id',
									'ui'            => 1,
									'required'      => 1,
								),
								array(
									'key'           => 'field_nld_run_mode',
									'label'         => __( 'If it already has winners', 'nera-live-draw' ),
									'name'          => 'nld_run_mode',
									'type'          => 'select',
									'choices'       => array(
										'fresh'      => __( 'No winners yet', 'nera-live-draw' ),
										'rerun'      => __( 'Clean up the old winners and draw again', 'nera-live-draw' ),
										'additional' => __( 'Keep the old winners and draw new ones', 'nera-live-draw' ),
									),
									'default_value' => 'fresh',
								),
								array(
									'key'           => 'field_nld_extra',
									'label'         => __( 'Extra winners', 'nera-live-draw' ),
									'name'          => 'nld_extra_winners',
									'type'          => 'number',
									'default_value' => 1,
									'min'           => 1,
									'max'           => 50,
									'instructions'  => __( 'Only used when keeping the old winners.', 'nera-live-draw' ),
								),
							),
						),
						array( 'key' => 'field_nld_tab_content', 'label' => __( 'Content', 'nera-live-draw' ), 'type' => 'tab', 'name' => '' ),
						self::text( 'heading', __( 'Page title', 'nera-live-draw' ), '', __( 'Leave empty to use the page title.', 'nera-live-draw' ) ),
						array( 'key' => 'field_nld_intro', 'label' => __( 'Description', 'nera-live-draw' ), 'name' => 'nld_intro', 'type' => 'textarea', 'rows' => 3, 'instructions' => __( 'Description shown under the page title, only on the Live (draw console) view.', 'nera-live-draw' ) ),
						self::text( 'result_heading', __( 'Result heading', 'nera-live-draw' ), 'Winners' ),
						self::text( 'denied_title', __( 'Access denied: title', 'nera-live-draw' ), 'Access denied', __( 'Shown to visitors who are not allowed while the page is in Live mode.', 'nera-live-draw' ) ),
						self::text( 'denied_text', __( 'Access denied: text', 'nera-live-draw' ), 'You can only watch the live draw.' ),
						array( 'key' => 'field_nld_denied_link', 'label' => __( 'Access denied: button link', 'nera-live-draw' ), 'name' => 'nld_denied_link', 'type' => 'link', 'return_format' => 'array', 'instructions' => __( 'Where the button goes (for example the Facebook or YouTube live). Leave empty to link to the Live Draws page.', 'nera-live-draw' ) ),
						self::text( 'result_empty', __( 'Text when there are no results yet', 'nera-live-draw' ), 'The results will appear here after the live draw.' ),
						self::text( 'copy_live', __( 'Stage: live badge', 'nera-live-draw' ), $c['live'] ),
						self::text( 'copy_eyebrow', __( 'Stage: eyebrow above the competition name', 'nera-live-draw' ), $c['eyebrow'] ),
						self::text( 'copy_waiting', __( 'Stage: waiting message', 'nera-live-draw' ), $c['waiting'] ),
						self::text( 'copy_congrats', __( 'Stage: congratulations line', 'nera-live-draw' ), $c['congrats'] ),
						self::text( 'copy_ticket', __( 'Stage: ticket word', 'nera-live-draw' ), $c['ticket'] ),
						self::text( 'reveal_label', __( 'Stage: label above the winning ticket', 'nera-live-draw' ), $d['reveal']['label'] ),
						array( 'key' => 'field_nld_tab_media', 'label' => __( 'Stage media', 'nera-live-draw' ), 'type' => 'tab', 'name' => '' ),
						self::video( 'intro', __( 'Intro video', 'nera-live-draw' ), __( 'Plays when Draw is pressed (countdown). MP4 or WebM. ', 'nera-live-draw' ) . $limit ),
						self::video( 'loop', __( 'Loop video', 'nera-live-draw' ), __( 'Loops on the reveal shot while the winner is shown.', 'nera-live-draw' ) ),
						self::video( 'outro', __( 'Outro video', 'nera-live-draw' ), __( 'Plays after the hold, then the end card shows the winner.', 'nera-live-draw' ) ),
						self::video( 'idle', __( 'Idle video (optional)', 'nera-live-draw' ), __( 'Muted loop shown before Draw is pressed.', 'nera-live-draw' ) ),
						array( 'key' => 'field_nld_poster', 'label' => __( 'Poster image', 'nera-live-draw' ), 'name' => 'nld_poster', 'type' => 'image', 'return_format' => 'id', 'preview_size' => 'medium', 'wrapper' => array( 'width' => '50' ), 'instructions' => __( 'Shown before the intro starts.', 'nera-live-draw' ) ),
						array( 'key' => 'field_nld_logo', 'label' => __( 'Logo', 'nera-live-draw' ), 'name' => 'nld_logo', 'type' => 'image', 'return_format' => 'id', 'preview_size' => 'thumbnail', 'wrapper' => array( 'width' => '50' ) ),
						array( 'key' => 'field_nld_tab_colors', 'label' => __( 'Stage colours', 'nera-live-draw' ), 'type' => 'tab', 'name' => '' ),
						self::color( 'accent', __( 'Accent', 'nera-live-draw' ), $d['brand']['accent'] ),
						self::color( 'accent_soft', __( 'Accent (soft)', 'nera-live-draw' ), $d['brand']['accentSoft'] ),
						self::color( 'text', __( 'Text', 'nera-live-draw' ), $d['brand']['text'] ),
						self::color( 'muted', __( 'Muted text', 'nera-live-draw' ), $d['brand']['muted'] ),
						self::color( 'live', __( 'Live badge', 'nera-live-draw' ), $d['brand']['live'] ),
						self::color( 'bg', __( 'Background', 'nera-live-draw' ), $d['brand']['bg'] ),
						array( 'key' => 'field_nld_tab_adv', 'label' => __( 'Advanced', 'nera-live-draw' ), 'type' => 'tab', 'name' => '' ),
						array(
							'key'          => 'field_nld_overrides',
							'label'        => __( 'Timing and layout overrides (JSON)', 'nera-live-draw' ),
							'name'         => 'nld_overrides',
							'type'         => 'textarea',
							'rows'         => 10,
							'instructions' => __( 'Leave empty to use the core defaults, which are tuned to the original demo video (10 s intro, footsteps at 3.55 s, 4.85 s and 6.28 s). If you upload a different video you will usually need to change "cues", "hold" and "endCard". Allowed keys: cues, countdown, reveal, hold, crossfade, endCard, brand.logoWidth. Example: {"cues":{"count":[3000,4000,5000]},"hold":4000}', 'nera-live-draw' ),
						),
					),
			);
		}

		{
			$out[] = array(
					'key'      => 'layout_nld_public',
					'name'     => 'NeraLiveDraws',
					'label'    => __( 'Nera Live Draw Results', 'nera-live-draw' ),
					'display'  => 'block',
					'min'      => '',
					'max'      => 1,
					'sub_fields' => array(
						array( 'key' => 'field_nld_stream_url', 'label' => __( 'Facebook or YouTube live link', 'nera-live-draw' ), 'name' => 'nld_stream_url', 'type' => 'url', 'instructions' => __( 'Paste the link of the live stream. The streaming platform serves the viewers.', 'nera-live-draw' ) ),
						self::text( 'stream_title', __( 'Stream heading', 'nera-live-draw' ), 'Watch the live draw' ),
						array( 'key' => 'field_nld_pub_intro', 'label' => __( 'Intro text', 'nera-live-draw' ), 'name' => 'nld_pub_intro', 'type' => 'textarea', 'rows' => 3 ),
						self::text( 'upcoming_heading', __( 'Heading: locked entries', 'nera-live-draw' ), 'Entries locked for the next draw' ),
						self::text( 'past_heading', __( 'Heading: past draws', 'nera-live-draw' ), 'Past draws' ),
					),
			);
		}

		// Every sub field belongs to its layout.
		foreach ( $out as $i => $layout ) {
			foreach ( $layout['sub_fields'] as $j => $sub ) {
				$out[ $i ]['sub_fields'][ $j ]['parent_layout'] = $layout['key'];
			}
		}
		return $out;
	}
}
