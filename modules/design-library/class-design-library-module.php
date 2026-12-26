<?php
/**
 * Design Library module.
 *
 * Puts a button in the block editor header that opens the pattern, kit and
 * favourite library over the whole screen.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * The library the block editor reaches for.
 */
class Design_Library_Module extends Module {

	/**
	 * Module setting: open the library by itself on a new page.
	 */
	const AUTO_OPEN_SETTING = 'auto_open';

	/**
	 * User meta holding the patterns, pages and kits this person saved.
	 */
	const FAVORITES_META = 'pagecore_design_library_favorites';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'design-library';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Design Library', 'pagecore' );
	}

	/**
	 * Module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Insert ready-made sections and complete pages from the PageCore Library button in the editor.', 'pagecore' );
	}

	/**
	 * After Demos in the menu.
	 *
	 * @return int
	 */
	public function get_menu_position() {
		return 20;
	}

	/**
	 * The library lives in the editor, not on a screen of its own.
	 *
	 * @return bool
	 */
	public function has_screen() {
		return false;
	}

	/**
	 * The switch shown on this module's card.
	 *
	 * @return array[]
	 */
	public function get_options() {
		return array(
			array(
				'key'     => self::AUTO_OPEN_SETTING,
				'label'   => __( 'Open the Design Library automatically on new pages', 'pagecore' ),
				'help'    => __( 'Opens the library when anyone starts a new page or post.', 'pagecore' ),
				'default' => false,
			),
		);
	}

	/**
	 * The stylesheet pattern previews are drawn against.
	 *
	 * @return Library_Styles
	 */
	public function styles() {
		return new Library_Styles();
	}

	/**
	 * The published pattern library.
	 *
	 * @return Library_Patterns
	 */
	public function patterns() {
		return new Library_Patterns();
	}

	/**
	 * The synced library.
	 *
	 * @return Library_Store
	 */
	public function store() {
		return new Library_Store( $this );
	}

	/**
	 * The library has nowhere to read from without the Demos module.
	 *
	 * The demo sites, their addresses and their kit images are all described by
	 * demos.json, which that module owns.
	 *
	 * @return bool
	 */
	public function is_available() {
		return pagecore()->modules()->is_enabled( 'demos' );
	}

	/**
	 * Why the module cannot run.
	 *
	 * @return string
	 */
	public function get_unavailable_reason() {
		return __( 'Switch the Starter Sites module on first. The Design Library reads its patterns and kits from the demo sites that module lists.', 'pagecore' );
	}

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function boot() {
		$rest = new Design_Library_Rest( $this );
		$rest->register();

		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );

		// A theme switch or an update changes what the defaults are.
		add_action( 'switch_theme', array( Library_Styles::class, 'flush' ) );
		add_action( 'upgrader_process_complete', array( Library_Styles::class, 'flush' ) );
	}

	/**
	 * Load the library application into the block editor.
	 *
	 * The post types the button is hidden on are filterable, because a form or
	 * another builder's post type has no use for a page pattern.
	 *
	 * @return void
	 */
	public function enqueue_editor() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}

		if ( ! $this->is_supported_screen() ) {
			return;
		}

		pagecore()->assets()->enqueue_app(
			'design-library-editor',
			array(
				'designLibrary' => array(
					'autoOpen'   => (bool) $this->get_setting( self::AUTO_OPEN_SETTING, false ),
					'hasPro'     => $this->has_pro(),
					'upgradeUrl' => $this->upgrade_url(),
					// Whether the PageCore theme, or a child of it, is running.
					// The styles are that theme's section styles, so they are
					// only offered with it, and without it the popup says the
					// designs may not look as they do in the previews.
					'themeActive' => Theme_Setup::is_active(),
				),
			)
		);
	}

	/**
	 * Whether this site may insert pro patterns.
	 *
	 * Pro patterns are listed for everyone, so somebody can see what they
	 * would get, and only inserted where PageCore Pro is running. The markup
	 * is on a public server either way; this decides what the popup offers,
	 * not who can read a file.
	 *
	 * @return bool
	 */
	public function has_pro() {
		return Pro::is_active();
	}

	/**
	 * Where a locked pattern's Upgrade button goes.
	 *
	 * @return string
	 */
	public function upgrade_url() {
		return Pro::upgrade_url();
	}

	/**
	 * Whether the editor being loaded should carry the button.
	 *
	 * @return bool
	 */
	private function is_supported_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}

		$screen = get_current_screen();

		if ( ! $screen instanceof \WP_Screen ) {
			return false;
		}

		// The site editor has no post type of its own and is always supported.
		if ( 'site-editor' === $screen->base ) {
			return true;
		}

		// Everywhere but the editor for a saved pattern.
		return 'wp_block' !== $screen->post_type;
	}

	/**
	 * Remove everything this module created on the current site.
	 *
	 * The user meta it keeps is not touched here. Users are shared by every
	 * site on a network, so that meta is not this site's to remove;
	 * uninstall.php removes it once, after every site has been through here.
	 *
	 * @return void
	 */
	public function uninstall() {
		global $wpdb;

		$this->store()->clear();

		// Every cached pattern category, which is one option each and named
		// for a category this site may no longer be able to list.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$cached = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( Library_Patterns::CATEGORY_CACHE ) . '%'
			)
		);
		// phpcs:enable

		foreach ( (array) $cached as $option ) {
			delete_option( $option );
		}

		delete_option( Library_Patterns::INDEX_CACHE );

		Library_Styles::flush();

		// The note recording which demo image a library insert copied.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once, on uninstall.
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => Library_Media::SOURCE_META ) );

		delete_option( pagecore()->settings()->module_option_name( $this->get_id() ) );
	}
}
