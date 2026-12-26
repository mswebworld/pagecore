<?php
/**
 * A skin for WP_Upgrader that prints nothing.
 *
 * The core upgraders write progress straight to the output buffer, which would
 * land in the middle of a REST response. Everything is collected and reported
 * through the run's own log instead.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_Upgrader_Skin' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
}

/**
 * Swallows upgrader output.
 */
class Silent_Upgrader_Skin extends \WP_Upgrader_Skin {

	/**
	 * Print nothing before the work starts.
	 *
	 * @return void
	 */
	public function header() {}

	/**
	 * Print nothing after it.
	 *
	 * @return void
	 */
	public function footer() {}

	/**
	 * Print no progress message.
	 *
	 * @param string|array|\WP_Error $errors Message.
	 * @param mixed                 ...$args Extra arguments.
	 * @return void
	 */
	public function feedback( $errors, ...$args ) {
		unset( $errors, $args );
	}

	/**
	 * Print no error. The installer's own result carries it to the caller.
	 *
	 * @param string|\WP_Error $errors Error.
	 * @return void
	 */
	public function error( $errors ) {
		unset( $errors );
	}
}
