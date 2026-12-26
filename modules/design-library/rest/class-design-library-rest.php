<?php
/**
 * Design Library routes.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * What the lightbox asks the site for.
 */
class Design_Library_Rest extends Rest_Controller {

	/**
	 * Route prefix.
	 *
	 * @var string
	 */
	protected $rest_base = 'design-library';

	/**
	 * Most items one person may keep in their favorites.
	 */
	const MAX_FAVORITES = 500;

	/**
	 * Owning module.
	 *
	 * @var Design_Library_Module
	 */
	private $module;

	/**
	 * Store the module.
	 *
	 * @param Design_Library_Module $module Owning module.
	 */
	public function __construct( Design_Library_Module $module ) {
		parent::__construct();

		$this->module = $module;
	}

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
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_library' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/sync',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'sync' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/sync/kit',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'sync_kit' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'kit' => array(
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
			'/' . $this->rest_base . '/patterns',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_patterns' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'category' => array(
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
			'/' . $this->rest_base . '/content',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_content' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'kit' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						),
						'id'  => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/prepare',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'prepare' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'kit'     => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_key',
						),
						'content' => array(
							'type'     => 'string',
							'required' => true,
						),
						// The answer to "use the SVG icons?", once the person has given it.
						'svg'     => array(
							'type'    => 'string',
							'default' => '',
							'enum'    => array( '', 'svg', 'placeholder' ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/favorites',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_favorites' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'toggle_favorite' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'type'   => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'pattern', 'page', 'kit' ),
						),
						'id'     => array(
							'type'     => 'string',
							'required' => true,
						),
						'status' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Serve the synced library.
	 *
	 * Nothing is fetched here. On a site that has never synced, and for a
	 * listed demo that has never been read, the editor reads what is missing
	 * itself, one demo per request, the first time the library is opened.
	 * Everything else in the library is fetched on first use and then held
	 * until somebody presses Sync, and this is the same rule: without it a
	 * fresh install opens the lightbox on an empty grid and has to be told to
	 * press a button before the feature does anything. After this first time
	 * nothing reaches out again on its own.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_library( $request ) {
		unset( $request );

		return rest_ensure_response( $this->with_preview_styles( $this->module->store()->get() ) );
	}

	/**
	 * Begin a sync: the pattern categories, and which demos to read.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function sync( $request ) {
		unset( $request );

		return rest_ensure_response( $this->module->store()->start() );
	}

	/**
	 * Read one demo's library again.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function sync_kit( $request ) {
		$result = $this->module->store()->sync_kit( (string) $request->get_param( 'kit' ) );

		if ( null === $result ) {
			return new \WP_Error(
				'pagecore_unknown_kit',
				__( 'That kit is not one this site knows about.', 'pagecore' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Add the stylesheet previews are drawn against.
	 *
	 * Attached to the response rather than kept in the stored library, because
	 * it is generated from the theme and has no business being written into an
	 * option beside the synced demos. Sent with the library rather than in the
	 * editor's boot data so that an editor nobody opens the library in does not
	 * carry thirty kilobytes of CSS it never uses.
	 *
	 * @param array $library The library as the store holds it.
	 * @return array
	 */
	private function with_preview_styles( $library ) {
		$styles = $this->module->styles();

		// The colour schemes ride along, so a preview can be shown in one.
		$library['previewStyles'] = $styles->get() . Color_Schemes::css();
		$library['palette']       = $styles->palette();

		return $library;
	}

	/**
	 * Serve one category's patterns.
	 *
	 * A category at a time, because the whole library's markup is far more
	 * than anyone looks at in one sitting.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_patterns( $request ) {
		return rest_ensure_response(
			array(
				'category' => (string) $request->get_param( 'category' ),
				'patterns' => $this->module->patterns()->get_category(
					(string) $request->get_param( 'category' )
				),
			)
		);
	}

	/**
	 * Fetch the markup of one page or pattern from its demo.
	 *
	 * Proxied rather than fetched by the browser, because the demo site is on
	 * another origin and, on a real network, may not be reachable from it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_content( $request ) {
		$kit = (string) $request->get_param( 'kit' );

		foreach ( $this->module->store()->sources() as $source ) {
			if ( $source['slug'] !== $kit ) {
				continue;
			}

			$id      = (int) $request->get_param( 'id' );
			$client  = new Library_Client( $source['url'] );
			$payload = $client->get_content( $id );

			if ( is_wp_error( $payload ) ) {
				return $payload;
			}

			// The demo wrote this markup and this site is about to render it
			// in the editor's preview, so it is rebuilt from an allowlist
			// before it goes anywhere near a browser. Nothing else the demo
			// sent is passed on: the editor needs the markup and no more.
			return rest_ensure_response(
				array(
					'id'      => $id,
					'content' => $this->clean_library_content( $payload['content'] ),
				)
			);
		}

		return new \WP_Error(
			'pagecore_unknown_kit',
			__( 'That kit is not one this site knows about.', 'pagecore' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Copy a pattern's images in and hand back markup that uses them.
	 *
	 * Done on the way in rather than on the way out, so nothing is fetched for
	 * a pattern somebody only looked at.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function prepare( $request ) {
		$kit = (string) $request->get_param( 'kit' );

		/*
		 * A page template belongs to the demo it came from, so its images are
		 * copied from there. A pattern belongs to nothing, so its images are
		 * copied from whichever hosts the pattern library names, and anything
		 * else in its markup is left alone.
		 */
		$folders = array();

		if ( $kit ) {
			$hosts = $this->home_for_kit( $kit );

			if ( ! $hosts ) {
				return new \WP_Error(
					'pagecore_unknown_kit',
					__( 'That kit is not one this site knows about.', 'pagecore' ),
					array( 'status' => 404 )
				);
			}
		} else {
			$hosts = $this->module->patterns()->get_image_hosts();

			// The folder beside the pattern files that their images live in.
			$folders = array_filter( array( $this->module->patterns()->get_image_base() ) );
		}

		/*
		 * The markup arrives back from the browser, which got it from a demo
		 * or a pattern file. It has been sanitized once already on the way
		 * out, and it is sanitized again here, because what comes back is not
		 * necessarily what went out and this is the call that writes images
		 * into the media library and hands markup to the editor to insert.
		 */
		$content = $this->clean_library_content( $request->get_param( 'content' ) );

		// A form block whose plugin is not active is only a marker. The
		// editor is told, so it can say what the customer needs to do.
		$form_plugins = Demo_Wire::inactive_form_plugins( $content );

		$media = new Library_Media( $hosts, $folders );

		/*
		 * Copying an image in creates a Media Library attachment, which takes
		 * WordPress's own upload permission, whatever capability PageCore has
		 * been given. Markup with nothing new to copy needs no such permission,
		 * and neither does an SVG that becomes the placeholder icon. Checked
		 * before the SVG question, so a choice is never recorded for nothing.
		 */
		$answer     = (string) $request->get_param( 'svg' );
		$copies_svg = Svg_Support::wanted() || ( Svg_Sanitizer::can_clean() && '' === Svg_Support::choice() && 'svg' === $answer );

		if ( ! Capabilities::can( 'upload_files' ) && $media->count_new_files( $content, $copies_svg ) ) {
			return new \WP_Error(
				'pagecore_cannot_upload_files',
				__( 'This design copies images into the Media Library, and your account is not allowed to upload files. Ask an administrator for upload permission.', 'pagecore' ),
				array( 'status' => 403 )
			);
		}

		/*
		 * SVG icons on a site that does not take SVG. Whether to bring them
		 * in is the customer's choice, so the first time they are asked
		 * before anything is copied: use the SVG icons, or have each one
		 * replaced with the placeholder. The answer is remembered, so the
		 * question is not asked again; the Settings screen can change it.
		 * Nothing is left pointing at the server the icons came from. A server
		 * that cannot check SVG is not asked: its icons become placeholders.
		 */
		$svg_count = ( Svg_Sanitizer::can_clean() && ! Svg_Support::wanted() && '' === Svg_Support::choice() ) ? $media->count_svg( $content ) : 0;

		if ( $svg_count ) {
			if ( 'svg' === $answer ) {
				Svg_Support::set_choice( true );
			} elseif ( 'placeholder' === $answer ) {
				Svg_Support::set_choice( false );
			} else {
				return rest_ensure_response(
					array(
						'needsSvgDecision' => true,
						'svgCount'         => $svg_count,
					)
				);
			}
		}

		$content = $media->localize( $content );

		if ( $kit ) {
			$content = $this->localize_demo_links( $content, $hosts );
		}

		return rest_ensure_response(
			array(
				'content'      => $content,
				'imported'     => $media->get_imported_count(),
				'placeholders' => $media->get_placeholder_count(),
				'failed'       => $media->get_failed_count(),
				'formPlugins'  => $form_plugins,
			)
		);
	}

	/**
	 * Move what a kit page still points at on its demo onto this site.
	 *
	 * Its images were copied in already. What is left is links to the demo's
	 * other pages and files in the demo's copy of the theme, and neither may
	 * stay pointing at the demo: the theme's files become this site's copy of
	 * the theme, and anything else on the demo's address moves to this site's
	 * address, as an import does.
	 *
	 * Only the demo's address as a whole is matched, so one kit's address can
	 * never be found inside another's.
	 *
	 * @param string $content Serialized block markup.
	 * @param string $home    The kit's demo address.
	 * @return string
	 */
	private function localize_demo_links( $content, $home ) {
		$home = untrailingslashit( (string) $home );

		if ( '' === $home || false === strpos( $content, $home ) ) {
			return $content;
		}

		$content = str_replace(
			$home . '/wp-content/themes/',
			trailingslashit( get_theme_root_uri() ),
			$content
		);

		return (string) preg_replace(
			'#' . preg_quote( $home, '#' ) . '(?=[/?\#"\'\s<)]|$)#',
			untrailingslashit( home_url() ),
			$content
		);
	}

	/**
	 * Library markup rebuilt from the allowlist, with any form left unset.
	 *
	 * A kit page can hold a form block from a plugin PageCore knows, which
	 * today means WPForms. While that plugin is not active its block is not
	 * registered, and the sanitizer would drop it, taking the form's place on
	 * the page with it. For this one call, and only for the form blocks in
	 * PageCore's own list, the block is let through. Demo_Wire then clears
	 * the demo site's form number from it, and from any form shortcode, and
	 * strips an unregistered form block down to that unset form, so the
	 * customer finds it where the form belongs and chooses a form of their
	 * own once the plugin is active.
	 *
	 * A Query Loop's or Latest Posts block's category filter is taken out
	 * too, because no categories come with library markup.
	 *
	 * Nothing else changes: every other unregistered block is still dropped,
	 * and a demo import does not come this way.
	 *
	 * @param mixed $content Markup from a demo, a pattern file or the browser.
	 * @return string Clean markup.
	 */
	private function clean_library_content( $content ) {
		$forms = array_keys( Demo_Wire::form_blocks() );
		$allow = static function ( $allowed, $name ) use ( $forms ) {
			return $allowed || in_array( $name, $forms, true );
		};

		add_filter( 'pagecore_allow_imported_block', $allow, 10, 2 );

		try {
			$sanitizer = new Block_Sanitizer();
			$clean     = $sanitizer->sanitize( (string) $content );
		} finally {
			remove_filter( 'pagecore_allow_imported_block', $allow, 10 );
		}

		return Demo_Wire::detach_term_filters( Demo_Wire::detach_forms( $clean ) );
	}

	/**
	 * The demo address behind a kit slug.
	 *
	 * @param string $kit Kit slug.
	 * @return string Empty when the kit is not listed.
	 */
	private function home_for_kit( $kit ) {
		foreach ( $this->module->store()->sources() as $source ) {
			if ( $source['slug'] === $kit ) {
				return $source['url'];
			}
		}

		return '';
	}

	/**
	 * Everything this person has saved.
	 *
	 * Kept per person rather than per site, so two editors working on the same
	 * site do not overwrite each other's list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_favorites( $request ) {
		unset( $request );

		return rest_ensure_response( $this->read_favorites() );
	}

	/**
	 * Save or unsave one item.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function toggle_favorite( $request ) {
		$type   = (string) $request->get_param( 'type' );
		$id     = sanitize_text_field( (string) $request->get_param( 'id' ) );
		$status = (bool) $request->get_param( 'status' );

		// Ids are short slugs. Anything longer, or a list grown past what
		// anyone saves by hand, is refused rather than stored.
		if ( '' === $id || strlen( $id ) > 191 ) {
			return new \WP_Error(
				'pagecore_bad_favorite',
				__( 'That item cannot be saved.', 'pagecore' ),
				array( 'status' => 400 )
			);
		}

		$favorites = $this->read_favorites();
		$kept      = array();

		foreach ( $favorites as $favorite ) {
			if ( $favorite['type'] === $type && $favorite['id'] === $id ) {
				continue;
			}

			$kept[] = $favorite;
		}

		if ( $status && count( $kept ) >= self::MAX_FAVORITES ) {
			return new \WP_Error(
				'pagecore_too_many_favorites',
				__( 'Your favorites list is full. Remove something from it first.', 'pagecore' ),
				array( 'status' => 400 )
			);
		}

		if ( $status ) {
			$kept[] = array(
				'type' => $type,
				'id'   => $id,
			);
		}

		update_user_meta(
			get_current_user_id(),
			Design_Library_Module::FAVORITES_META,
			$kept
		);

		return rest_ensure_response( $kept );
	}

	/**
	 * This person's saved items, as a clean list.
	 *
	 * @return array[]
	 */
	private function read_favorites() {
		$stored = get_user_meta(
			get_current_user_id(),
			Design_Library_Module::FAVORITES_META,
			true
		);

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$favorites = array();

		foreach ( $stored as $favorite ) {
			if ( ! is_array( $favorite ) || empty( $favorite['type'] ) || empty( $favorite['id'] ) ) {
				continue;
			}

			$favorites[] = array(
				'type' => (string) $favorite['type'],
				'id'   => (string) $favorite['id'],
			);
		}

		return $favorites;
	}
}
