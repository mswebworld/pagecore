<?php
/**
 * Environment gate.
 *
 * Loaded before the autoloader, so this class must stand on its own and must not
 * reference any other plugin class.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the PHP and WordPress versions the plugin cannot run without.
 */
class Requirements {

	/**
	 * Whether every hard requirement is satisfied.
	 *
	 * @return bool
	 */
	public static function are_met() {
		// Compared directly rather than through failures(), which translates
		// its messages: this runs while the plugin file loads, and asking for
		// a translation that early makes WordPress log a warning.
		return version_compare( PHP_VERSION, PAGECORE_MIN_PHP, '>=' )
			&& version_compare( get_bloginfo( 'version' ), PAGECORE_MIN_WP, '>=' );
	}

	/**
	 * Human readable descriptions of every unmet requirement.
	 *
	 * @return string[]
	 */
	public static function failures() {
		$failures = array();

		if ( version_compare( PHP_VERSION, PAGECORE_MIN_PHP, '<' ) ) {
			$failures[] = sprintf(
				/* translators: 1: required PHP version, 2: PHP version running on this site. */
				__( 'PageCore needs PHP %1$s or newer. This site runs PHP %2$s.', 'pagecore' ),
				PAGECORE_MIN_PHP,
				PHP_VERSION
			);
		}

		if ( version_compare( get_bloginfo( 'version' ), PAGECORE_MIN_WP, '<' ) ) {
			$failures[] = sprintf(
				/* translators: 1: required WordPress version, 2: WordPress version running on this site. */
				__( 'PageCore needs WordPress %1$s or newer. This site runs WordPress %2$s.', 'pagecore' ),
				PAGECORE_MIN_WP,
				get_bloginfo( 'version' )
			);
		}

		return $failures;
	}

	/**
	 * Print the admin notice explaining why the plugin did not load.
	 *
	 * @return void
	 */
	public static function render_notice() {
		// The one capability check in the plugin that does not go through
		// Capabilities, because this class is loaded before the autoloader is
		// registered and cannot reach it.
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$failures = self::failures();

		if ( ! $failures ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'PageCore is installed but not running.', 'pagecore' );
		echo '</strong></p><ul style="list-style:disc;margin-left:20px">';

		foreach ( $failures as $failure ) {
			echo '<li>' . esc_html( $failure ) . '</li>';
		}

		echo '</ul></div>';
	}
}
