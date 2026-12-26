<?php
/**
 * Plugin-wide settings route.
 *
 * Settings that belong to the plugin rather than to any one module. Today
 * that is one switch: whether deleting the plugin also removes what it
 * stored, which uninstall.php reads.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and changes the plugin's own settings.
 */
class Settings_Rest extends Rest_Controller {

	/**
	 * Route prefix.
	 *
	 * @var string
	 */
	protected $rest_base = 'settings';

	/**
	 * Attach routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_state' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'removeAllData' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Change whether deleting the plugin removes its data.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function update_state( $request ) {
		$remove = (bool) $request->get_param( 'removeAllData' );

		pagecore()->settings()->set( 'remove_all_data', $remove );

		Logger::info(
			$remove
				? 'Deleting the plugin will now remove its data.'
				: 'Deleting the plugin will now leave its data in place.',
			array(),
			'core'
		);

		return rest_ensure_response( self::state() );
	}

	/**
	 * The settings, for the screen and for boot data alike.
	 *
	 * @return array Keys: removeAllData.
	 */
	public static function state() {
		return array(
			'removeAllData' => pagecore()->settings()->should_remove_all_data(),
		);
	}
}
