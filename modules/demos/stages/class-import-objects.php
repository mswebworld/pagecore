<?php
/**
 * Object stages.
 *
 * Handles every stage whose items are posts: synced patterns, pages and posts,
 * navigation, templates and template parts, and the global styles record.
 *
 * Content is stored with its references pointing at what has been imported so
 * far, and the demo's own markup is kept beside it. The rewrite stage rewrites
 * that markup again once every object exists and the id map is complete,
 * because a reference can point at an object that had not been imported yet.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Imports posts of every kind.
 */
class Import_Objects {

	/**
	 * Objects fetched per request.
	 */
	const BATCH = 10;

	/**
	 * The run.
	 *
	 * @var Import_Run
	 */
	private $run;

	/**
	 * The demo client.
	 *
	 * @var Demo_Client
	 */
	private $client;

	/**
	 * Constructor.
	 *
	 * @param Import_Run  $run    Run.
	 * @param Demo_Client $client Client.
	 */
	public function __construct( Import_Run $run, Demo_Client $client ) {
		$this->run    = $run;
		$this->client = $client;
	}

	/**
	 * Import one batch of one stage.
	 *
	 * @param string $stage Stage name.
	 * @param int    $page  Page number.
	 * @return array|\WP_Error
	 */
	public function run( $stage, $page ) {
		$payload = $this->client->get_stage( $stage, $page, self::BATCH );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		foreach ( $payload['items'] as $item ) {
			$this->import_one( $item, $stage );

			$this->run->advance();
		}

		return $payload;
	}

	/**
	 * Import one object.
	 *
	 * @param array  $item  Object item.
	 * @param string $stage Stage that asked for it.
	 * @return void
	 */
	private function import_one( $item, $stage ) {
		$type  = isset( $item['type'] ) ? (string) $item['type'] : '';
		$title = isset( $item['title'] ) && is_scalar( $item['title'] ) ? (string) $item['title'] : '';

		/*
		 * The stage is the only part of this exchange decided here. Everything
		 * in the answer was written by the other end, so an item is only
		 * created if its type is one this stage is supposed to carry. That
		 * refuses a post type nobody plans for, and it refuses a page arriving
		 * in the templates stage, which is how an object would be created
		 * somewhere the plan never looks.
		 */
		// Content that belongs to a plugin this site does not have active,
		// such as a WPForms form: say which plugin, not that the demo sent
		// something odd.
		$owner = 'plugin-content' === $stage ? self::inactive_plugin_for( $type ) : '';

		if ( '' !== $owner ) {
			$this->run->skip(
				$title ? $title : $type,
				sprintf(
					/* translators: 1: item title, 2: plugin name. */
					__( '%1$s was left out, because %2$s is not active on this site. Activate %2$s and import the demo again to bring it in.', 'pagecore' ),
					$title ? $title : __( 'An item', 'pagecore' ),
					$owner
				),
				false
			);

			return;
		}

		if ( ! Demo_Wire::stage_allows_type( $stage, $type, (array) $this->run->get( 'requiredPlugins', array() ) ) ) {
			$this->run->skip(
				$title ? $title : $type,
				sprintf(
					/* translators: 1: item title, 2: post type name, 3: stage name. */
					__( '%1$s was left out. The demo sent it as a %2$s during the %3$s stage, which is not a kind of content that stage carries.', 'pagecore' ),
					$title ? $title : __( 'An item', 'pagecore' ),
					$type ? $type : __( 'unknown type', 'pagecore' ),
					$stage
				),
				false
			);

			return;
		}

		if ( ! post_type_exists( $type ) ) {
			$this->run->skip(
				$title,
				sprintf(
					/* translators: 1: item title, 2: post type name. */
					__( '%1$s was left out, because this site has no %2$s content type. That usually means the plugin it belongs to is not active.', 'pagecore' ),
					$title,
					$type
				),
				false
			);

			return;
		}

		if ( 'wp_global_styles' === $type ) {
			$this->import_global_styles( $item );

			return;
		}

		$replaces = $this->find_replaceable( $item );

		// A form is a JSON document, not block markup, and is saved through
		// WPForms' own form handler rather than as a page is.
		if ( WPForms_Import::POST_TYPE === $type ) {
			$this->import_form( $item, $title, $replaces );

			return;
		}

		/*
		 * Saved with every reference already pointing at this site's copy of
		 * what it names, so nothing published here carries a demo's number,
		 * which would name one of this site's own posts. A reference to
		 * something not imported yet is left out for now; the rewrite stage
		 * finishes the job from the demo's own markup, kept beside the object
		 * until the import ends.
		 */
		$original = $this->clean_content( $item, $title );

		$postarr = array(
			'post_type'      => $type,
			'post_status'    => 'publish',
			'post_title'     => sanitize_text_field( $title ),
			'post_name'      => sanitize_title( isset( $item['slug'] ) ? (string) $item['slug'] : '' ),
			'post_content'   => Svg_Placeholder::detach_ids( ( new Block_Rewriter( $this->run ) )->rewrite( $original ) ),
			'post_excerpt'   => isset( $item['excerpt'] ) ? sanitize_textarea_field( (string) $item['excerpt'] ) : '',
			'menu_order'     => isset( $item['menuOrder'] ) ? (int) $item['menuOrder'] : 0,
			'comment_status' => $this->clean_status( isset( $item['commentStatus'] ) ? $item['commentStatus'] : '' ),
			'ping_status'    => $this->clean_status( isset( $item['pingStatus'] ) ? $item['pingStatus'] : '' ),
			'post_date'      => $this->clean_date( isset( $item['date'] ) ? $item['date'] : '' ),
		);

		/*
		 * A parent that came earlier in the run is already known and can be
		 * set now. One that has not arrived yet is recorded as the demo's own
		 * id and resolved by the rewrite stage, the same way a featured image
		 * is.
		 *
		 * It is written to its own meta key rather than into post_parent,
		 * because a source id and a local id are both just numbers: a later
		 * pass cannot look at post_parent and tell whether it has already
		 * been translated. Guessing is what left every font face attached to
		 * the wrong family.
		 */
		$pending_parent = 0;

		if ( ! empty( $item['parent'] ) ) {
			$mapped = $this->run->mapped_post( (int) $item['parent'] );

			if ( $mapped ) {
				$postarr['post_parent'] = $mapped;
			} else {
				$pending_parent = (int) $item['parent'];
			}
		}

		if ( $replaces ) {
			$postarr['ID'] = $replaces;
		}

		$local_id = self::insert_post( $postarr );

		if ( is_wp_error( $local_id ) ) {
			$this->run->fail(
				$title,
				sprintf(
					/* translators: 1: name of the file, page or other item that failed, 2: reason. */
					__( 'Could not import %1$s: %2$s', 'pagecore' ),
					$title,
					$local_id->get_error_message()
				)
			);

			return;
		}

		$local_id = (int) $local_id;

		if ( $pending_parent ) {
			update_post_meta( $local_id, '_pagecore_pending_parent', $pending_parent );
		}

		update_post_meta( $local_id, Import_Rewrite::META_ORIGINAL, wp_slash( $original ) );

		$this->apply_meta( $local_id, $item, $type );
		$this->apply_terms( $local_id, $item );

		Provenance::stamp_post(
			$local_id,
			$this->run->get_id(),
			$this->run->get( 'demo' ),
			(int) $item['id'],
			$this->run->get( 'home' )
		);

		$this->run->map_post( (int) $item['id'], $local_id );
		$this->run->tally( 'imported' );
	}

	/**
	 * Import one WPForms form.
	 *
	 * The form is stamped and mapped like any other object, so the pages
	 * that embed it can be pointed at it and removing the demo removes it.
	 *
	 * @param array  $item     Object item.
	 * @param string $title    Item title.
	 * @param int    $replaces Form this demo created before, or zero.
	 * @return void
	 */
	private function import_form( $item, $title, $replaces ) {
		/*
		 * The form this demo brought in last time is refreshed in place,
		 * unless visitors have used it (or WPForms cannot say). Their messages
		 * are the customer's, and so are any changes made to the form since:
		 * it is left exactly as it is and stops being the demo's, and the
		 * demo's form comes in as a new one.
		 */
		if ( $replaces && 0 !== WPForms_Import::entry_count( $replaces ) ) {
			Provenance::unstamp_post( $replaces );

			$this->run->skip(
				$title,
				sprintf(
					/* translators: %s: form title. */
					__( 'The form "%s" from your earlier import of this demo has messages sent through it, so it was left exactly as it is, messages and all, and is one of your own forms now. The demo\'s form was added as a new form.', 'pagecore' ),
					get_the_title( $replaces )
				),
				false
			);

			$replaces = 0;
		}

		$local_id = WPForms_Import::save( $this->run, $item, $replaces );

		if ( is_wp_error( $local_id ) ) {
			$this->run->fail(
				$title,
				sprintf(
					/* translators: 1: name of the file, page or other item that failed, 2: reason. */
					__( 'Could not import %1$s: %2$s', 'pagecore' ),
					$title,
					$local_id->get_error_message()
				)
			);

			return;
		}

		Provenance::stamp_post(
			$local_id,
			$this->run->get_id(),
			$this->run->get( 'demo' ),
			(int) $item['id'],
			$this->run->get( 'home' )
		);

		$this->run->map_post( (int) $item['id'], $local_id );
		$this->run->tally( 'imported' );
	}

	/**
	 * The global styles record is one per theme, not one per import.
	 *
	 * This is the record behind the editor's Styles panel: the colour palette,
	 * typography, spacing scale and custom CSS. A demo that imports its pages
	 * but not this renders with the theme's defaults and looks wrong in a way
	 * that is hard to diagnose, so it is treated as content, not as a setting.
	 *
	 * @param array $item Global styles item.
	 * @return void
	 */
	private function import_global_styles( $item ) {
		$stylesheet = get_stylesheet();
		$slug       = 'wp-global-styles-' . $stylesheet;

		/*
		 * A site has one styles record per theme it has ever used, and the
		 * demo publishes all of them. Only one describes the demo, and the
		 * rest are leftovers: an empty record from whatever theme the site
		 * was on before. They all arrive in this stage, and this method
		 * writes every one of them to the same local record, so the last to
		 * arrive wins. When the last one is a leftover, importing a demo
		 * ends with the site's colours, fonts and spacing erased by an empty
		 * document, and the log cheerfully saying it imported the styles.
		 *
		 * So the record has to be the one belonging to the theme the demo is
		 * built for. Its own slug says which theme that is.
		 */
		$theme = (array) $this->run->get( 'theme', array() );
		$wanted = isset( $theme['slug'] ) && $theme['slug'] ? (string) $theme['slug'] : $stylesheet;
		$came_from = isset( $item['slug'] ) && is_string( $item['slug'] )
			? preg_replace( '/^wp-global-styles-/', '', $item['slug'] )
			: '';

		if ( '' !== $came_from && $came_from !== $wanted ) {
			$this->run->skip(
				__( 'Site styles', 'pagecore' ),
				sprintf(
					/* translators: %s: theme slug the styles record belongs to. */
					__( 'The demo also sent a styles record left over from the %s theme. It was left out, because it is not the one this demo is built with.', 'pagecore' ),
					$came_from
				)
			);

			return;
		}

		$content = Global_Styles::normalize(
			isset( $item['content'] ) && is_string( $item['content'] ) ? $item['content'] : ''
		);

		if ( '' === $content ) {
			$this->run->skip(
				__( 'Site styles', 'pagecore' ),
				__( 'The demo\'s styles record could not be read, so it was left out.', 'pagecore' )
			);

			return;
		}

		$existing = get_posts(
			array(
				'post_type'        => 'wp_global_styles',
				'name'             => $slug,
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		$postarr = array(
			'post_type'    => 'wp_global_styles',
			'post_status'  => 'publish',
			'post_title'   => 'Custom Styles',
			'post_name'    => $slug,
			'post_content' => $content,
		);

		$replacing = $existing ? (int) $existing[0] : 0;
		$previous  = '';

		/*
		 * Second guard, for a demo whose record slugs do not line up with the
		 * theme it declares. A document holding nothing but the version
		 * markers is not styling, and must never be written over one that is.
		 */
		if ( $replacing && self::is_empty_styles( $postarr['post_content'] )
			&& ! self::is_empty_styles( (string) get_post_field( 'post_content', $replacing ) ) ) {
			$this->run->skip(
				__( 'Site styles', 'pagecore' ),
				__( 'The demo sent an empty styles record, which would have erased the styles already imported. It was left out.', 'pagecore' )
			);

			return;
		}

		// A record a previous PageCore import created is already ours, so
		// this run takes it over rather than treating the last import's work
		// as something belonging to the customer.
		$ours = $replacing && get_post_meta( $replacing, Demo_Wire::META_RUN, true );

		if ( $replacing ) {
			$postarr['ID'] = $replacing;
			$previous      = (string) get_post_field( 'post_content', $replacing );
		}

		$local_id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $local_id ) ) {
			$this->run->fail(
				__( 'Site styles', 'pagecore' ),
				sprintf(
					/* translators: %s: reason. */
					__( 'Could not import the site styles: %s', 'pagecore' ),
					$local_id->get_error_message()
				)
			);

			return;
		}

		$local_id = (int) $local_id;

		wp_set_object_terms( $local_id, $stylesheet, 'wp_theme', false );

		/*
		 * There is one styles record per theme, so importing a demo's styles
		 * either creates the site's record or overwrites the one the customer
		 * already had. Those are not the same event and they cannot roll back
		 * the same way.
		 *
		 * A record this import created is ours to delete. A record that was
		 * already here is the customer's, holding whatever palette, fonts and
		 * custom CSS they had been working on, and stamping it as ours would
		 * mean "remove the demo" deleted it. So it is stamped as changed, with
		 * a copy of what it held, and rollback writes the copy back.
		 */
		if ( $replacing && ! $ours ) {
			Provenance::stamp_modified(
				$local_id,
				$this->run->get_id(),
				$this->run->get( 'demo' ),
				$previous
			);

			$this->run->log( __( 'Replaced the site styles: colours, typography and spacing. Your previous styles were saved, and removing this demo puts them back.', 'pagecore' ) );
		} else {
			// Either nothing was here, or what was here is a previous
			// import's. Both are ours to remove when the demo is removed.
			Provenance::stamp_post(
				$local_id,
				$this->run->get_id(),
				$this->run->get( 'demo' ),
				(int) $item['id'],
				$this->run->get( 'home' )
			);

			$this->run->log( __( 'Imported the site styles: colours, typography and spacing.', 'pagecore' ) );
		}

		$this->run->map_post( (int) $item['id'], $local_id );
		$this->run->tally( 'imported' );
	}

	/**
	 * Whether a global styles document actually styles anything.
	 *
	 * WordPress writes a record holding only the version markers when a theme
	 * has been activated but never customised.
	 *
	 * @param string $content The document, as JSON.
	 * @return bool
	 */
	private static function is_empty_styles( $content ) {
		$decoded = json_decode( (string) $content, true );

		if ( ! is_array( $decoded ) ) {
			return '' === trim( (string) $content );
		}

		$meaningful = array_diff_key(
			$decoded,
			array_flip( array( 'version', 'isGlobalStylesUserThemeJSON' ) )
		);

		foreach ( $meaningful as $value ) {
			if ( ! empty( $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * An object this import should overwrite rather than duplicate.
	 *
	 * Templates and template parts are addressed by slug within a theme, so a
	 * second import of the same demo must replace them, not add a second
	 * template with the same slug. Only records this plugin created are ever
	 * replaced. Anything this run already created is replaced too.
	 *
	 * @param array $item Object item.
	 * @return int Local id to overwrite, or zero.
	 */
	private function find_replaceable( $item ) {
		// A step cut short after saving some of its objects, but before the
		// run recorded them, runs again. What it saved the first time is found
		// by this run's stamp and updated, not created a second time.
		$again = $this->find_this_run( $item );

		if ( $again ) {
			return $again;
		}

		if ( in_array( $item['type'], Demo_Wire::plugin_post_types( $this->run->get( 'requiredPlugins', array() ) ), true ) ) {
			return $this->find_previous_import( $item );
		}

		if ( ! in_array( $item['type'], array( 'wp_template', 'wp_template_part' ), true ) ) {
			return 0;
		}

		$found = get_posts(
			array(
				'post_type'      => $item['type'],
				'name'           => $item['slug'],
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => get_stylesheet(),
					),
				),
			)
		);

		if ( ! $found ) {
			return 0;
		}

		$candidate = (int) $found[0];

		return get_post_meta( $candidate, Demo_Wire::META_RUN, true ) ? $candidate : 0;
	}

	/**
	 * An object this run already created, by its id on the demo site.
	 *
	 * @param array $item Object item.
	 * @return int Local id, or zero.
	 */
	private function find_this_run( $item ) {
		$found = get_posts(
			array(
				'post_type'      => $item['type'],
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => Demo_Wire::META_RUN,
						'value' => $this->run->get_id(),
					),
					array(
						'key'   => Demo_Wire::META_SOURCE_ID,
						'value' => (int) $item['id'],
					),
				),
			)
		);

		return $found ? (int) $found[0] : 0;
	}

	/**
	 * An object this run's demo created here before, by its id on the demo site.
	 *
	 * @param array $item Object item.
	 * @return int Local id, or zero.
	 */
	private function find_previous_import( $item ) {
		$found = get_posts(
			array(
				'post_type'      => $item['type'],
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => Demo_Wire::META_SOURCE_ID,
						'value' => (int) $item['id'],
					),
					array(
						'key'   => Demo_Wire::META_DEMO,
						'value' => $this->run->get( 'demo' ),
					),
				),
			)
		);

		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Copy the part of the object's meta this site is willing to store.
	 *
	 * Nothing is written because the demo sent it. A key has to be on the
	 * allowlist and its value has to fit the shape that key is declared to
	 * hold; everything else is counted and named in the run log rather than
	 * being dropped in silence, so a demo that needs a key nobody allowed for
	 * is a thing somebody can see and fix.
	 *
	 * The featured image is stored as the demo's id for now; the rewrite stage
	 * maps it once every attachment exists.
	 *
	 * @param int    $local_id Local post id.
	 * @param array  $item     Object item.
	 * @param string $type     Post type.
	 * @return void
	 */
	private function apply_meta( $local_id, $item, $type ) {
		$meta = isset( $item['meta'] ) ? (array) $item['meta'] : array();

		$refused = Import_Meta::apply_to_post( $local_id, $meta, $type );

		if ( $refused ) {
			Logger::info(
				sprintf(
					'Refused %1$d meta key(s) on imported %2$s #%3$d: %4$s',
					count( $refused ),
					$type,
					$local_id,
					implode( ', ', $refused )
				),
				array(),
				'demos'
			);
		}

		if ( ! empty( $item['thumbnailId'] ) ) {
			update_post_meta( $local_id, '_pagecore_pending_thumbnail', (int) $item['thumbnailId'] );
		}
	}

	/**
	 * The object's markup, rebuilt as something safe to store.
	 *
	 * @param array  $item  Object item.
	 * @param string $title Item title, for the report.
	 * @return string
	 */
	private function clean_content( $item, $title ) {
		$content = isset( $item['content'] ) && is_string( $item['content'] ) ? $item['content'] : '';

		if ( '' === $content ) {
			return '';
		}

		$sanitizer = new Block_Sanitizer();
		$clean     = $sanitizer->sanitize( $content );
		$dropped   = $sanitizer->get_dropped_blocks();

		if ( $dropped ) {
			$this->run->skip(
				$title,
				sprintf(
					/* translators: 1: item title, 2: comma separated block names. */
					__( '%1$s came with blocks this site cannot render, and they were left out: %2$s', 'pagecore' ),
					$title,
					implode( ', ', $dropped )
				),
				false
			);
		}

		return $clean;
	}

	/**
	 * A comment or ping status the wire is allowed to set.
	 *
	 * @param mixed $status Value from the wire.
	 * @return string
	 */
	private function clean_status( $status ) {
		return 'open' === $status ? 'open' : 'closed';
	}

	/**
	 * A post date the wire is allowed to set.
	 *
	 * @param mixed $date Value from the wire.
	 * @return string Empty when it is not a date, which means "now".
	 */
	private function clean_date( $date ) {
		$date = is_scalar( $date ) ? trim( (string) $date ) : '';

		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) ? $date : '';
	}

	/**
	 * Attach the object's terms.
	 *
	 * @param int   $local_id Local post id.
	 * @param array $item     Object item.
	 * @return void
	 */
	private function apply_terms( $local_id, $item ) {
		foreach ( (array) ( isset( $item['terms'] ) ? $item['terms'] : array() ) as $taxonomy => $source_ids ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$local_ids = array();

			foreach ( (array) $source_ids as $source_id ) {
				$mapped = $this->run->mapped_term( (int) $source_id );

				if ( $mapped ) {
					$local_ids[] = $mapped;
				}
			}

			if ( $local_ids ) {
				wp_set_object_terms( $local_id, $local_ids, $taxonomy, false );
			}
		}

		// Templates belong to a theme, and the theme here is the local one.
		if ( in_array( $item['type'], array( 'wp_template', 'wp_template_part' ), true ) ) {
			wp_set_object_terms( $local_id, get_stylesheet(), 'wp_theme', false );
		}

		if ( 'wp_template_part' === $item['type'] && ! empty( $item['area'] ) && is_scalar( $item['area'] ) ) {
			wp_set_object_terms( $local_id, sanitize_key( (string) $item['area'] ), 'wp_template_part_area', false );
		}

		if ( 'wp_block' === $item['type'] && ! empty( $item['patternCategories'] ) ) {
			$categories = array_values(
				array_filter(
					array_map(
						static function ( $category ) {
							return is_scalar( $category ) ? sanitize_text_field( (string) $category ) : '';
						},
						(array) $item['patternCategories']
					)
				)
			);

			if ( $categories ) {
				wp_set_object_terms( $local_id, $categories, 'wp_pattern_category', false );
			}
		}
	}

	/**
	 * Save an imported post.
	 *
	 * The markup has already been through Block_Sanitizer, which keeps an
	 * iframe only when it shows a trusted embed such as a Google map. On a
	 * multisite network a site administrator cannot post unfiltered HTML, so
	 * WordPress would strip that map again on save; for the length of this
	 * one save it may keep iframes, and nothing else changes.
	 *
	 * @param array $postarr Post fields, unslashed.
	 * @return int|\WP_Error
	 */
	private static function insert_post( array $postarr ) {
		return self::with_embeds(
			static function () use ( $postarr ) {
				return wp_insert_post( wp_slash( $postarr ), true );
			}
		);
	}

	/**
	 * The plugin a content type belongs to, when that plugin is not active.
	 *
	 * @param string $type Post type the item claims to be.
	 * @return string Plugin name, or empty when the type is not one a known
	 *                plugin owns or the plugin is active.
	 */
	private static function inactive_plugin_for( $type ) {
		if ( '' === (string) $type || post_type_exists( $type ) ) {
			return '';
		}

		foreach ( Demo_Wire::plugin_signatures() as $slug => $signature ) {
			if ( in_array( $type, (array) ( isset( $signature['postTypes'] ) ? $signature['postTypes'] : array() ), true ) ) {
				return isset( $signature['name'] ) ? (string) $signature['name'] : (string) $slug;
			}
		}

		return '';
	}

	/**
	 * Run a save with trusted embeds allowed through WordPress's filter.
	 *
	 * Every save of imported content needs this, not only the first: the
	 * rewrite stage saves pages again once their image addresses point at
	 * this site, and without it a site administrator on a network would lose
	 * the demo's map at that point.
	 *
	 * @param callable $save The save to run.
	 * @return mixed Whatever the save returns.
	 */
	public static function with_embeds( callable $save ) {
		$allow_embeds = static function ( $tags, $context ) {
			if ( 'post' === $context ) {
				$tags['iframe'] = array(
					'src'             => true,
					'width'           => true,
					'height'          => true,
					'title'           => true,
					'loading'         => true,
					'referrerpolicy'  => true,
					'allowfullscreen' => true,
					'allow'           => true,
					'style'           => true,
				);
			}

			return $tags;
		};

		add_filter( 'wp_kses_allowed_html', $allow_embeds, 10, 2 );

		try {
			return $save();
		} finally {
			remove_filter( 'wp_kses_allowed_html', $allow_embeds, 10 );
		}
	}
}
