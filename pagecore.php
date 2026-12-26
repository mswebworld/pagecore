<?php
/**
 * Plugin Name:       PageCore – Designer-Made Starter Sites for the Block Editor
 * Plugin URI:        https://pagecore.net/
 * Description:       Your next website is already built. Import it in a few clicks, swap sections and restyle it anytime. Core Gutenberg blocks, no page builder.
 * Version:           1.0.3
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            Mahesh Patel
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pagecore
 * Domain Path:       /languages
 *
 * @package PageCore
 */

defined( 'ABSPATH' ) || exit;

/*
 * Every class this plugin defines lives under the PageCore namespace, and the
 * constants below are spelled out in full. Both used to be PC_: short, and
 * short is the problem. A prefix that brief is one somebody else will pick
 * too, and two plugins defining PC_Http or PC_VERSION do not coexist, they
 * fatal. This file is the only one that still speaks the global namespace,
 * because WordPress calls it there.
 */
use PageCore\Autoloader;
use PageCore\Plugin;
use PageCore\Requirements;

define( 'PAGECORE_VERSION', '1.0.3' );
define( 'PAGECORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'PAGECORE_URL', plugin_dir_url( __FILE__ ) );

/** Minimum environment. Checked before anything else loads. */
define( 'PAGECORE_MIN_PHP', '7.4' );
define( 'PAGECORE_MIN_WP', '7.0' );

/** The one REST namespace every module routes under. */
define( 'PAGECORE_REST_NAMESPACE', 'pagecore/v1' );

/**
 * The version of the hooks and data other plugins build on - PageCore Pro
 * above all. Raised only when one of them changes in a way an existing add-on
 * would notice, so an add-on can ask for the version it was written against
 * instead of guessing from PAGECORE_VERSION.
 */
define( 'PAGECORE_API_VERSION', 1 );

/** The theme this plugin companions. */
define( 'PAGECORE_THEME_SLUG', 'pagecore-fse' );

require_once PAGECORE_DIR . 'includes/core/class-requirements.php';

if ( ! Requirements::are_met() ) {
	add_action( 'admin_notices', array( Requirements::class, 'render_notice' ) );
	add_action( 'network_admin_notices', array( Requirements::class, 'render_notice' ) );

	return;
}

require_once PAGECORE_DIR . 'includes/core/class-autoloader.php';

Autoloader::init();
Autoloader::add_path( PAGECORE_DIR . 'includes/core' );
Autoloader::add_path( PAGECORE_DIR . 'includes/core/rest' );

register_activation_hook( __FILE__, array( PageCore\Lifecycle::class, 'activate' ) );

/**
 * Access the plugin container.
 *
 * Every service and module is reached from here, so nothing needs a global.
 *
 * @return \PageCore\Plugin
 */
function pagecore() {
	return Plugin::instance();
}

pagecore();
