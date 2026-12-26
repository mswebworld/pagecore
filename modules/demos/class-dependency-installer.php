<?php
/**
 * Theme and plugin installation.
 *
 * A demo is written for one theme, and that theme is set up here as part of
 * the run, when the customer's account is allowed to.
 *
 * Plugins are not handled here at all. PageCore's code installs and
 * activates no plugin: when the customer leaves the box ticked, the wizard
 * asks WordPress's own plugins endpoint to do it, in their browser and with
 * their permissions, before the run starts.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and activates the theme a demo is built for.
 */
class Dependency_Installer {

	/**
	 * The run.
	 *
	 * @var Import_Run
	 */
	private $run;

	/**
	 * Constructor.
	 *
	 * @param Import_Run $run Run.
	 */
	public function __construct( Import_Run $run ) {
		$this->run = $run;
	}

	/**
	 * Make sure the demo's theme is installed and active.
	 *
	 * @param array $theme Theme block from the manifest.
	 * @return true|\WP_Error
	 */
	public function ensure_theme( $theme ) {
		$slug = isset( $theme['slug'] ) ? sanitize_key( $theme['slug'] ) : '';

		if ( ! $slug ) {
			return new \WP_Error( 'pagecore_no_theme_slug', __( 'The demo did not say which theme it needs.', 'pagecore' ) );
		}

		if ( get_stylesheet() === $slug ) {
			return true;
		}

		// Checked again here, whatever the demo list said: only a theme Page
		// Core approves is ever installed or switched to by an import.
		$approved = Demo_Wire::approved_themes();

		if ( ! isset( $approved[ $slug ] ) ) {
			return new \WP_Error(
				'pagecore_theme_not_supported',
				sprintf(
					/* translators: %s: theme name. */
					__( 'This demo is built for the %s theme, which PageCore does not install. Install and activate it yourself if you want to use this demo.', 'pagecore' ),
					$slug
				)
			);
		}

		$theme['name'] = $approved[ $slug ];

		// The same permission Appearance > Themes asks for. An import must
		// not become a way to change the theme for someone who cannot.
		if ( ! Capabilities::can( 'switch_themes' ) ) {
			return new \WP_Error(
				'pagecore_cannot_switch_themes',
				__( 'This demo needs a different theme, and your account cannot change the theme.', 'pagecore' )
			);
		}

		$installed = wp_get_theme( $slug );

		if ( ! $installed->exists() ) {
			$result = $this->install_theme( $theme );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$installed = wp_get_theme( $slug );
		}

		// On a network, a site may only use themes the network allows it,
		// unless the person importing is the one who decides that.
		if ( ! Theme_Setup::allowed_here( $installed ) ) {
			return new \WP_Error(
				'pagecore_theme_not_allowed',
				Theme_Setup::not_allowed_message( isset( $theme['name'] ) && $theme['name'] ? $theme['name'] : $slug )
			);
		}

		switch_theme( $slug );

		if ( get_stylesheet() !== $slug ) {
			return new \WP_Error(
				'pagecore_theme_switch_failed',
				sprintf(
					/* translators: %s: theme name. */
					__( 'The %s theme could not be activated.', 'pagecore' ),
					$slug
				)
			);
		}

		$this->run->log(
			sprintf(
				/* translators: %s: theme name. */
				__( 'Activated the %s theme.', 'pagecore' ),
				isset( $theme['name'] ) && $theme['name'] ? $theme['name'] : $slug
			)
		);

		return true;
	}

	/**
	 * Install the demo's theme from WordPress.org.
	 *
	 * Only from the WordPress.org theme directory, never from the demo site:
	 * a demo names the theme it needs, and WordPress.org supplies the code.
	 *
	 * @param array $theme Theme block from the manifest.
	 * @return true|\WP_Error
	 */
	private function install_theme( $theme ) {
		$slug = sanitize_key( $theme['slug'] );

		$this->run->log(
			sprintf(
				/* translators: %s: theme name. */
				__( 'Installing the %s theme from WordPress.org.', 'pagecore' ),
				isset( $theme['name'] ) && $theme['name'] ? $theme['name'] : $slug
			)
		);

		return Theme_Setup::install_from_directory( $slug, new Silent_Upgrader_Skin() );
	}
}
