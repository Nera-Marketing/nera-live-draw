<?php
/**
 * Core stage defaults: everything that is NOT client content. These come from the original Nera Interactive Draw
 * demo pack (timing and layout tuned to its 10 s intro) and are used whenever the CMS does not override them
 * (CMS → Live Draw page → Advanced). Text, images, videos and colours are CMS fields, not defined here
 * (except as fallback English copy so the stage is never blank).
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

return array(
	'cues'      => array(
		'count' => array( 3550, 4850, 6280 ), // ms into the intro for 3, 2, 1.
	),
	'countdown' => array(
		'y'    => 16,
		'size' => 17,
	),
	'reveal'    => array(
		'x'          => 50,
		'y'          => 60,
		'w'          => 25,
		'tilt'       => 55,
		'nameSize'   => 3.5,
		'ticketSize' => 4.6,
		'label'      => 'Winning ticket',
		'labelY'     => 46,
		'nameAt'     => 900,
		'ticketAt'   => 1500,
		'show'       => 'ticket', // ticket|both.
	),
	'hold'      => 5200,
	'crossfade' => 320,
	'endCard'   => array(
		'delay' => 8300,
		'y'     => 7,
		'x'     => 26,
		'w'     => 47,
	),
	'brand'     => array(
		'accent'     => '#E8C46A',
		'accentSoft' => '#F4DCA4',
		'text'       => '#F2F7F4',
		'muted'      => '#A9BDB4',
		'live'       => '#A6FF3D',
		'bg'         => '#050A08',
		'logoWidth'  => 10,
	),
	'copy'      => array(
		'live'     => 'Live draw',
		'eyebrow'  => 'Tonight’s draw',
		'waiting'  => 'The draw is about to begin',
		'congrats' => 'Congratulations',
		'ticket'   => 'Ticket',
	),
);
