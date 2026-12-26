<?php
/**
 * The section colour schemes a Design Library insert can carry.
 *
 * The Design Library writes the scheme onto a pattern as a class, and the class
 * outlives the library: switching the module off must not turn a dark section
 * back into a light one. So the stylesheet belongs to the plugin, and loads
 * wherever blocks are drawn.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Loads css/color-schemes.css.
 */
class Color_Schemes {

	/**
	 * Stylesheet handle.
	 */
	const HANDLE = 'pagecore-color-schemes';

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public static function register() {
		// The front end and the editor canvas both, which is what this hook is.
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Enqueue the stylesheet.
	 *
	 * @return void
	 */
	public static function enqueue() {
		wp_enqueue_style( self::HANDLE, PAGECORE_URL . 'css/color-schemes.css', array(), Assets::file_version( PAGECORE_DIR . 'css/color-schemes.css' ) );
	}

	/**
	 * The stylesheet's contents, for a preview drawn outside the page.
	 *
	 * @return string
	 */
	public static function css() {
		$file = PAGECORE_DIR . 'css/color-schemes.css';

		return is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
