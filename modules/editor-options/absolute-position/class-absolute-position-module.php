<?php
/**
 * Absolute Position module.
 *
 * Adds an Absolute switch beside the Position control WordPress gives blocks
 * that support it.
 *
 * The native control offers Default and Sticky from a list WordPress fixes in
 * place, with no filter to add to it, so the switch sits directly below it in
 * the Styles panel rather than inside it. It adds one class to the block,
 * which the stylesheet turns into position: absolute. Sticky and Fixed keep
 * working as they did, and take priority when a block has both.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * position: absolute for blocks that support Position.
 */
class Absolute_Position_Module extends Module {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'absolute-position';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Absolute Position', 'pagecore' );
	}

	/**
	 * Module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add an Absolute choice to a block’s Position setting, for badges, shapes and overlapping layouts.', 'pagecore' );
	}

	/**
	 * After Tablet Navigation in the list.
	 *
	 * @return int
	 */
	public function get_menu_position() {
		return 31;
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
	 * Attach hooks.
	 *
	 * The stylesheet is attached late on init, once every plugin has had the
	 * chance to register its blocks, because it goes to whichever blocks
	 * support Position rather than a fixed list.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'register_block_style' ), 99 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
	}

	/**
	 * Attach the stylesheet to every block that supports Position.
	 *
	 * WordPress then loads it only on pages that draw one of those blocks, and
	 * inside the editor canvas.
	 *
	 * @return void
	 */
	public function register_block_style() {
		$args = array(
			'handle' => 'pagecore-absolute-position',
			'src'    => $this->get_url( 'assets/absolute-position.css' ),
			'path'   => $this->get_dir() . 'assets/absolute-position.css',
			'ver'    => PAGECORE_VERSION,
		);

		foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $block_type ) {
			if ( block_has_support( $block_type, 'position' ) ) {
				wp_enqueue_block_style( $block_type->name, $args );
			}
		}
	}

	/**
	 * Load the switch into the block editor.
	 *
	 * @return void
	 */
	public function enqueue_editor() {
		pagecore()->assets()->enqueue_script( 'absolute-position-editor' );
	}
}
