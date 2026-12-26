<?php
/**
 * Tablet Navigation module.
 *
 * Brings the Navigation block's overlay menu in at tablet widths, where
 * WordPress waits for phone widths.
 *
 * Nothing about the menu itself is replaced. The block already prints the
 * button, the overlay, the focus handling and the keyboard support at every
 * width, and hides whichever half does not apply with two rules at 600px. The
 * stylesheet moves those two rules to 960px for every Navigation block while
 * this module is on. A block can opt out with its Tablet Menu switch, which
 * adds one class, and a site with this module off is exactly what WordPress
 * draws.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * The overlay menu at tablet widths.
 */
class Tablet_Navigation_Module extends Module {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'tablet-navigation';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Tablet Navigation', 'pagecore' );
	}

	/**
	 * Module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Show the mobile menu button on tablets as well as phones, so long menus never wrap.', 'pagecore' );
	}

	/**
	 * After the Design Library in the list.
	 *
	 * @return int
	 */
	public function get_menu_position() {
		return 30;
	}

	/**
	 * The switch lives on the block, not on a screen of its own.
	 *
	 * @return bool
	 */
	public function has_screen() {
		return false;
	}

	/**
	 * On by default only under the PageCore theme.
	 *
	 * It changes every Navigation block on the site, and another theme's
	 * menus are that theme's to decide, so there it waits to be switched on.
	 * A choice made on the Settings screen is kept whichever theme is active.
	 *
	 * @return bool
	 */
	public function is_enabled_by_default() {
		return Theme_Setup::is_active();
	}

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'register_block_style' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
	}

	/**
	 * Attach the stylesheet to the Navigation block.
	 *
	 * WordPress then loads it only on pages that draw a Navigation block, and
	 * inside the editor canvas, where the tablet preview has to match.
	 *
	 * @return void
	 */
	public function register_block_style() {
		wp_enqueue_block_style(
			'core/navigation',
			array(
				'handle' => 'pagecore-tablet-navigation',
				'src'    => $this->get_url( 'assets/tablet-navigation.css' ),
				'path'   => $this->get_dir() . 'assets/tablet-navigation.css',
				'ver'    => PAGECORE_VERSION,
			)
		);
	}

	/**
	 * Load the switch into the block editor.
	 *
	 * @return void
	 */
	public function enqueue_editor() {
		pagecore()->assets()->enqueue_script( 'tablet-navigation-editor' );
	}
}
