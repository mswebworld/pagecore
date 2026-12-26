<?php
/**
 * Admin menu.
 *
 * One top level PageCore menu, the Modules screen first, then a submenu for
 * every enabled module that declares one. Modules are read from the registry,
 * never listed here.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the PageCore admin menu.
 */
class Admin_Menu {

	/**
	 * Slug of the top level menu, and of the Modules screen.
	 */
	const SLUG = 'pagecore';

	/**
	 * Where the menu sits in the admin sidebar.
	 */
	const POSITION = 58;

	/**
	 * Registered screen hook suffixes, keyed by module id.
	 *
	 * @var array
	 */
	private $hooks = array();

	/**
	 * Attach the menu hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_menu_icon_style' ) );
		add_action( 'admin_head', array( $this, 'send_referrer_policy' ) );
	}

	/**
	 * Size the PNG menu icon on every admin screen.
	 *
	 * WordPress prints an image menu icon at its natural size, so the 128px
	 * white symbol is held to the 20px a dashicon takes, and kept at full
	 * opacity rather than the dimmed look WordPress gives image icons.
	 *
	 * @return void
	 */
	public function enqueue_menu_icon_style() {
		wp_register_style( 'pagecore-admin-menu', false, array(), PAGECORE_VERSION );
		wp_enqueue_style( 'pagecore-admin-menu' );
		wp_add_inline_style(
			'pagecore-admin-menu',
			'#adminmenu .toplevel_page_' . self::SLUG . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1}'
		);
	}

	/**
	 * Stop PageCore's own screens telling the screenshot hosts who is looking.
	 *
	 * Demo screenshots are addresses, not files, so the browser fetches each
	 * one from wherever the demo list points. That request carries whatever
	 * referrer the page allows, and the admin's default is to send this site's
	 * address with it. Nobody asked for that, and nothing about serving an
	 * image needs it, so on PageCore's own screens no referrer is sent at
	 * all. Only these screens, because the policy applies to the whole
	 * document and the rest of the admin is not this plugin's to change.
	 *
	 * @return void
	 */
	public function send_referrer_policy() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! isset( $screen->id ) || false === strpos( (string) $screen->id, self::SLUG ) ) {
			return;
		}

		echo '<meta name="referrer" content="no-referrer">' . "\n";
	}

	/**
	 * Register the top level menu and every module submenu.
	 *
	 * @return void
	 */
	public function add_menus() {
		$capability = Capabilities::manage();

		add_menu_page(
			__( 'PageCore', 'pagecore' ),
			__( 'PageCore', 'pagecore' ),
			$capability,
			self::SLUG,
			array( pagecore()->modules_screen(), 'render' ),
			$this->menu_icon(),
			self::POSITION
		);

		$this->hooks['__modules'] = add_submenu_page(
			self::SLUG,
			__( 'Settings', 'pagecore' ),
			__( 'Settings', 'pagecore' ),
			$capability,
			self::SLUG,
			array( pagecore()->modules_screen(), 'render' )
		);

		foreach ( pagecore()->modules()->enabled() as $id => $module ) {
			if ( ! $module->has_screen() || ! Capabilities::current_user_can_manage() ) {
				continue;
			}

			$this->hooks[ $id ] = add_submenu_page(
				self::SLUG,
				$module->get_label(),
				$module->get_menu_title(),
				$capability,
				$module->get_screen_slug(),
				array( $module, 'render_screen' )
			);
		}
	}

	/**
	 * Load the Modules screen application on its own screen only.
	 *
	 * Module screens enqueue their own assets from their own boot(), so a module
	 * never pays for another module's JavaScript.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( ! isset( $this->hooks['__modules'] ) || $hook_suffix !== $this->hooks['__modules'] ) {
			return;
		}

		pagecore()->assets()->enqueue_app(
			'modules-screen',
			array(
				'modules' => pagecore()->modules()->to_array(),
				// Sent with the screen so the SVG panel can decide whether to
				// show itself without a second request.
				'svg'     => Svg_Rest::state(),
				'data'    => Settings_Rest::state(),
			)
		);
	}

	/**
	 * Hook suffix for a module's screen, once the menu has been built.
	 *
	 * A module compares this against the current hook to decide whether to
	 * enqueue its assets.
	 *
	 * @param string $module_id Module id.
	 * @return string
	 */
	public function get_hook( $module_id ) {
		return isset( $this->hooks[ $module_id ] ) ? $this->hooks[ $module_id ] : '';
	}

	/**
	 * The white PageCore symbol as the menu icon, for the dark sidebar.
	 *
	 * A PNG rather than an SVG: at 20px it renders smoother than the vector.
	 *
	 * @return string
	 */
	private function menu_icon() {
		return PAGECORE_URL . 'images/pagecore-symbol-dark.png';
	}
}
