<?php
/**
 * Plugin Name: Nera – Live Draw
 * Plugin URI:  https://github.com/Nera-Marketing/nera-live-draw
 * Description: Verifiable live draw for lottery competitions: locked entry list, secret seed with published fingerprints, host-entered live number, HMAC-SHA256 winner, public verification.
 * Version: 1.0.3
 * Author: Nera
 * Text Domain: nera-live-draw
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 *
 * @package Nera_Live_Draw
 */

defined( 'ABSPATH' ) || exit;

define( 'NERA_LD_VERSION', '1.0.3' );
define( 'NERA_LD_FILE', __FILE__ );
define( 'NERA_LD_DIR', plugin_dir_path( __FILE__ ) );
define( 'NERA_LD_URL', plugin_dir_url( __FILE__ ) );
define( 'NERA_LD_REST_NS', 'nera-live-draw/v1' );

/**
 * GitHub updates (Plugin Update Checker v5.5), same pattern as the other Nera plugins.
 *
 * Disable: `define( 'NERA_LD_DISABLE_GITHUB_UPDATES', true );`
 * Private repo: `define( 'NERA_LD_GITHUB_TOKEN', 'ghp_...' );`
 * Repo URL: `define( 'NERA_LD_GITHUB_REPO_URL', 'https://github.com/Owner/repo/' );` or filter `nera_ld_github_repo_url`.
 */
require_once NERA_LD_DIR . 'includes/github-updates.php';
nera_ld_bootstrap_plugin_update_checker( __FILE__ );

foreach ( array(
	'class-fairness',
	'class-settings',
	'class-access',
	'class-database',
	'class-sessions',
	'class-names',
	'class-pool',
	'class-winner-writer',
	'class-draw-service',
	'class-stage-config',
	'class-acf-fields',
	'class-embed',
	'class-pages',
	'class-default-media',
	'class-rest',
	'class-search',
	'admin/class-admin',
	'class-plugin',
) as $nera_ld_file ) {
	require_once NERA_LD_DIR . 'includes/' . $nera_ld_file . '.php';
}
unset( $nera_ld_file );

register_activation_hook( __FILE__, array( 'Nera_LD_Plugin', 'activate' ) );

add_action( 'plugins_loaded', array( 'Nera_LD_Plugin', 'boot' ), 20 );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once NERA_LD_DIR . 'includes/class-cli.php';
}
