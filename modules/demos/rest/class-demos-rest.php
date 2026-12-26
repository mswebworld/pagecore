<?php
/**
 * Demos routes.
 *
 * All private. Every one re-checks capability, and the step route also checks
 * that the caller is where it thinks it is, so a duplicated or retried request
 * cannot import anything twice.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints behind the Demos screen.
 */
class Demos_Rest extends Rest_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'demos';

	/**
	 * The owning module.
	 *
	 * @var Demos_Module
	 */
	private $module;

	/**
	 * Constructor.
	 *
	 * @param Demos_Module $module Owning module.
	 */
	public function __construct( Demos_Module $module ) {
		parent::__construct();

		$this->module = $module;
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// Reading the library only needs the plugin's own capability. Starting
		// or undoing an import writes content and changes site settings, so it
		// needs WordPress's import capability as well.
		$private  = array( $this, 'check_permission' );
		$importer = array( $this, 'check_import_permission' );

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_library' ),
					'permission_callback' => $private,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/sync',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'sync' ),
					'permission_callback' => $private,
					'args'                => array(
						'slug' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[a-z0-9_-]+)/preflight',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'preflight' ),
					'permission_callback' => $private,
					'args'                => array(
						'slug' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[a-z0-9_-]+)/start',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'start' ),
					'permission_callback' => $importer,
					'args'                => array(
						'slug'      => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						),
						// The answer to "use the SVG icons?", when the wizard asked.
						'svg'      => array(
							'type'    => 'string',
							'default' => '',
							'enum'    => array( '', 'svg', 'png' ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/run/(?P<id>[a-f0-9-]{36})/step',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'step' ),
					'permission_callback' => $importer,
					'args'                => array(
						'id'           => array(
							'type'     => 'string',
							'required' => true,
						),
						'expectedStep' => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/run/(?P<id>[a-f0-9-]{36})',
			array(
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'undo' ),
					'permission_callback' => $importer,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/run/(?P<id>[a-f0-9-]{36})/cancel',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'cancel' ),
					'permission_callback' => $importer,
				),
			)
		);
	}

	/**
	 * Permission for a route that writes content or changes settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function check_import_permission( $request ) {
		$allowed = $this->check_permission( $request );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		if ( ! Capabilities::current_user_can_import() ) {
			return $this->error(
				'cannot_import',
				__( 'Importing creates content and changes site settings, which your account cannot do.', 'pagecore' ),
				rest_authorization_required_code()
			);
		}

		return true;
	}

	/**
	 * The cached library.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_library( $request ) {
		unset( $request );

		return $this->ok( $this->module->library()->get_library() );
	}

	/**
	 * Re-read one demo's manifest.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function sync( $request ) {
		$result = $this->module->library()->sync_one( $request->get_param( 'slug' ) );

		if ( null === $result ) {
			return $this->error( 'unknown_demo', __( 'That demo is not in the library.', 'pagecore' ), 404 );
		}

		return $this->ok( $result );
	}

	/**
	 * Run the checks for one demo.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preflight( $request ) {
		$demo = $this->module->library()->resolve( $request->get_param( 'slug' ) );

		if ( is_wp_error( $demo ) ) {
			return $this->unreachable( $demo );
		}

		if ( ! $demo ) {
			return $this->error( 'unknown_demo', __( 'That demo is not in the library.', 'pagecore' ), 404 );
		}

		$preflight = new Preflight( $demo );

		return $this->ok(
			array(
				'demo'      => $demo,
				'preflight' => $preflight->run(),
			)
		);
	}

	/**
	 * Begin an import.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start( $request ) {
		$demo = $this->module->library()->resolve( $request->get_param( 'slug' ) );

		if ( is_wp_error( $demo ) ) {
			return $this->unreachable( $demo );
		}

		if ( ! $demo ) {
			return $this->error( 'unknown_demo', __( 'That demo is not in the library.', 'pagecore' ), 404 );
		}

		$preflight = new Preflight( $demo );
		$checks    = $preflight->run();

		if ( empty( $checks['canImport'] ) ) {
			return $this->error(
				'preflight_failed',
				__( 'This site cannot import that demo yet. Check the pre-flight report.', 'pagecore' ),
				409,
				array( 'preflight' => $checks )
			);
		}

		// Taken after the pre-flight, which reads the demo server, so the
		// lock only covers the check below and the creation of the run.
		if ( ! Import_Run::lock_start() ) {
			return $this->error(
				'import_start_busy',
				__( 'Another import is starting on this site right now. Wait a moment, then reload this page.', 'pagecore' ),
				409
			);
		}

		$existing_run = Import_Run::current();

		if ( $existing_run && ! $existing_run->is_over() ) {
			return $this->error(
				'run_in_progress',
				__( 'An import is already running. Finish or cancel it first.', 'pagecore' ),
				409,
				array( 'run' => $existing_run->to_array() )
			);
		}

		$run = Import_Run::create(
			$demo,
			array(
				'svg' => Svg_Support::decide( (string) $request->get_param( 'svg' ), ! empty( $demo['hasSvg'] ) ),
			)
		);

		return $this->ok( array( 'run' => $run->to_array() ) );
	}

	/**
	 * Advance a run by one batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function step( $request ) {
		$id     = (string) $request->get_param( 'id' );
		$locked = Import_Run::lock( $id );
		$run    = Import_Run::load( $id );

		if ( ! $run ) {
			return $this->error( 'unknown_run', __( 'That import no longer exists.', 'pagecore' ), 404 );
		}

		$expected = (int) $request->get_param( 'expectedStep' );
		$actual   = (int) $run->get( 'step', 0 );

		// A retried or duplicated request asks for a step that has already been
		// taken, or another request is working on the run right now. Hand back
		// where it stands rather than doing anything.
		if ( ! $locked || $expected !== $actual ) {
			$answer = array(
				'run'      => $run->to_array(),
				'replayed' => true,
			);

			// Another request has the run. Usually that is a step still
			// working, which lets go within seconds; one the server killed
			// outright holds it until its lock runs out. The wizard keeps
			// asking by itself either way, and this says why it waits.
			if ( ! $locked ) {
				$minutes = (int) ( Import_Run::LOCK_TIMEOUT / MINUTE_IN_SECONDS );

				$answer['waiting'] = sprintf(
					/* translators: %d: number of minutes. */
					_n(
						'PageCore is waiting for an earlier step of this import to finish, and carries on by itself when it does. If the server stopped that step, this can take up to %d minute.',
						'PageCore is waiting for an earlier step of this import to finish, and carries on by itself when it does. If the server stopped that step, this can take up to %d minutes.',
						$minutes,
						'pagecore'
					),
					$minutes
				);
			}

			return $this->ok( $answer );
		}

		$importer = new Importer( $run );
		$result   = $importer->step();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->ok( array( 'run' => $result ) );
	}

	/**
	 * Stop a run, leaving what it imported in place.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function cancel( $request ) {
		$id = (string) $request->get_param( 'id' );

		if ( ! Import_Run::lock( $id ) ) {
			return $this->busy();
		}

		$run = Import_Run::load( $id );

		if ( ! $run ) {
			return $this->error( 'unknown_run', __( 'That import no longer exists.', 'pagecore' ), 404 );
		}

		$importer = new Importer( $run );

		return $this->ok( array( 'run' => $importer->cancel() ) );
	}

	/**
	 * Remove everything a run created.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo( $request ) {
		$id = (string) $request->get_param( 'id' );

		if ( ! Import_Run::lock( $id ) ) {
			return $this->busy();
		}

		$run = Import_Run::load( $id );

		if ( ! $run ) {
			return $this->error( 'unknown_run', __( 'That import no longer exists.', 'pagecore' ), 404 );
		}

		$importer = new Importer( $run );
		$removed  = $importer->undo();

		$message = sprintf(
			/* translators: 1: number of items, 2: number of terms. */
			__( 'Removed %1$d items and %2$d terms, and put your site settings back.', 'pagecore' ),
			$removed['posts'],
			$removed['terms']
		);

		if ( ! empty( $removed['restored'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of records. */
				_n(
					'%d record the demo changed rather than created, such as your Styles, was restored rather than deleted.',
					'%d records the demo changed rather than created, such as your Styles, were restored rather than deleted.',
					$removed['restored'],
					'pagecore'
				),
				$removed['restored']
			);
		}

		foreach ( $removed['keptForms'] as $form ) {
			$message .= ' ' . Provenance::kept_form_message( $form );
		}

		$leftover = Provenance::leftover_message( $removed );

		if ( '' !== $leftover ) {
			$message .= ' ' . $leftover;
		}

		return $this->ok(
			array(
				'removed' => $removed,
				'message' => $message,
			)
		);
	}

	/**
	 * Another request is working on the run, so this one waits its turn.
	 *
	 * @return \WP_Error
	 */
	private function busy() {
		return $this->error(
			'import_busy',
			__( 'PageCore is still finishing a step of this import. Try again in a moment.', 'pagecore' ),
			409
		);
	}

	/**
	 * The demo is listed, but its site did not answer.
	 *
	 * A demo can be listed by hand long before its site is publishing, so this
	 * says which of the two is missing rather than claiming the demo is unknown.
	 *
	 * @param \WP_Error $error Why the manifest could not be read.
	 * @return \WP_Error
	 */
	private function unreachable( \WP_Error $error ) {
		return $this->error(
			'demo_unreachable',
			sprintf(
				/* translators: %s: reason the demo site could not be read. */
				__( 'PageCore could not read that demo site. Check that it is online and that its Demo Source module is switched on and publishing. (%s)', 'pagecore' ),
				$error->get_error_message()
			),
			502
		);
	}
}
