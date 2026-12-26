<?php
/**
 * Activation.
 *
 * Deactivation has nothing to do and removes nothing. Data is only ever
 * removed by uninstall.php, and then only when the "remove all data" setting
 * is on.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the plugin activation hook.
 */
class Lifecycle {

	/**
	 * Seed the options the plugin expects to exist.
	 *
	 * @return void
	 */
	public static function activate() {
		add_option( Settings::CORE_OPTION, array(), '', true );
		add_option( Modules::STATE_OPTION, array(), '', true );
	}
}
