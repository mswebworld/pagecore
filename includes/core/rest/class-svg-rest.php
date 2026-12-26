<?php
/**
 * The choice about PageCore's SVG icons, for the Settings screen.
 *
 * The first import or insert that needs an SVG icon asks whether to use them,
 * and the answer is remembered. A decision that can only be made once is not
 * really a choice, so the Settings screen carries the same switch and it goes
 * both ways.
 *
 * It is not the site's upload rule and never changes it. A site that accepts
 * SVG uploads because another plugin or a snippet says so stays that way
 * whatever this switch reads, which is why the state reported here says both
 * what the customer chose and what the site already accepts.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sets the choice about PageCore's SVG icons.
 */
class Svg_Rest extends Rest_Controller {

	/**
	 * Route prefix.
	 *
	 * @var string
	 */
	protected $rest_base = 'svg';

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
						'use' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Remember whether to use PageCore's SVG icons.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_state( $request ) {
		$use = (bool) $request->get_param( 'use' );

		if ( ! class_exists( Svg_Support::class ) || ! Svg_Support::set_choice( $use ) ) {
			return new \WP_Error(
				'pagecore_svg_no_owner',
				__( 'The module that holds this setting is not installed.', 'pagecore' ),
				array( 'status' => 409 )
			);
		}

		return rest_ensure_response( self::state() );
	}

	/**
	 * The SVG picture, for the screen and for boot data alike.
	 *
	 * @return array|null Keys: choice, allowedOnSite. Null when the module
	 *                    that holds the choice is not installed.
	 */
	public static function state() {
		if ( ! class_exists( Svg_Support::class ) ) {
			return null;
		}

		return array(
			'choice'        => Svg_Support::choice(),
			'allowedOnSite' => Svg_Support::site_allows(),
		);
	}
}
