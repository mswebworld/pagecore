<?php
/**
 * Theme REST route.
 *
 * Backs the button on the Settings screen that installs and activates the
 * PageCore FSE theme. The work, and the checks on who may do it and where
 * the theme may come from, are Theme_Setup's.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * POST to install and activate the PageCore theme.
 */
class Theme_Rest extends Rest_Controller {

	/**
	 * Route base under the plugin namespace.
	 *
	 * @var string
	 */
	protected $rest_base = 'theme';

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'activate' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Install the theme if it is missing, then activate it.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function activate() {
		$result = Theme_Setup::install_and_activate();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( Theme_Setup::state() );
	}
}
