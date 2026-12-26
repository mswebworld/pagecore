<?php
/**
 * The pattern library, read a category at a time.
 *
 * Patterns do not belong to a demo site. A pattern may have been lifted from
 * one, or may exist nowhere else at all, so they are published as files rather
 * than fetched from a site: one index naming the categories, and one file per
 * category holding that category's patterns.
 *
 * That shape is also what keeps the popup quick. Nothing but the index is read
 * when the library opens, and a category's markup only arrives when somebody
 * asks to see it.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the published pattern files.
 */
class Library_Patterns {

	/**
	 * Option holding the index.
	 */
	const INDEX_CACHE = 'pagecore_library_pattern_index';

	/**
	 * Option prefix for one category's patterns.
	 *
	 * Options with no lifetime, for the same reason the network expansion uses
	 * them: a customer site fetches a category the first time somebody opens
	 * it, and then not again until they press Sync.
	 */
	const CATEGORY_CACHE = 'pagecore_library_patterns_';

	/**
	 * The index: the categories on offer and where images may come from.
	 *
	 * @return array Keys: imageHosts, categories. Empty when unreachable.
	 */
	public function get_index() {
		$cached = get_option( self::INDEX_CACHE, null );

		if ( is_array( $cached ) ) {
			return $this->visible_index( $cached );
		}

		$data = $this->fetch( 'index.json' );

		if ( is_wp_error( $data ) ) {
			return $this->empty_index();
		}

		$demos  = pagecore()->modules()->get( 'demos' );
		$listed = $demos instanceof Demos_Module ? $demos->library()->get_image_hosts() : array();

		$index = array(
			// Configuration's own list first, then whatever the remote index
			// adds, which get_image_hosts() filters down to what is trusted.
			'imageHosts' => array_values(
				array_unique(
					array_merge( $listed, $this->clean_hosts( $data['imageHosts'] ?? array() ) )
				)
			),
			'categories' => $this->clean_categories( $data['categories'] ?? array() ),
		);

		update_option( self::INDEX_CACHE, $index, false );

		return $this->visible_index( $index );
	}

	/**
	 * The index as this site should see it.
	 *
	 * Without PageCore Pro, and until Pro is on sale, pro patterns are not
	 * offered at all - see Pro::show_pro_items() - so the counts leave them
	 * out and a category holding nothing else is not listed.
	 *
	 * The shop category is listed only while WooCommerce is active: its
	 * sections are WooCommerce blocks, which a site without it cannot show.
	 *
	 * @param array $index Keys: imageHosts, categories.
	 * @return array
	 */
	private function visible_index( $index ) {
		$show_pro   = Pro::show_pro_items();
		$categories = array();

		foreach ( (array) $index['categories'] as $category ) {
			if ( ! $this->is_offered( (string) ( $category['slug'] ?? '' ) ) ) {
				continue;
			}

			if ( ! $show_pro ) {
				$category['count'] = max( 0, (int) $category['count'] - (int) ( $category['pro'] ?? 0 ) );
				$category['pro']   = 0;
			}

			if ( $category['count'] > 0 ) {
				$categories[] = $category;
			}
		}

		$index['categories'] = $categories;

		return $index;
	}

	/**
	 * Whether a category's sections can work on this site.
	 *
	 * Shop sections are built from WooCommerce blocks. Without WooCommerce
	 * those blocks are unknown here, the cleaning in shape() would drop them,
	 * and the sections would arrive empty, so the category is left out until
	 * WooCommerce is active.
	 *
	 * @param string $category Category slug.
	 * @return bool
	 */
	private function is_offered( $category ) {
		return 'shop' !== $category || class_exists( 'WooCommerce' );
	}

	/**
	 * One category's patterns, markup included.
	 *
	 * @param string $category Category slug.
	 * @return array[] Empty when the category is unknown or unreachable.
	 */
	public function get_category( $category ) {
		$category = sanitize_key( $category );

		// Checked before the cache is read or written, so sections cleaned
		// without WooCommerce are never stored.
		if ( ! $category || ! $this->is_offered( $category ) || ! $this->is_known( $category ) ) {
			return array();
		}

		$key    = self::CATEGORY_CACHE . $category;
		$cached = get_option( $key, null );

		if ( is_array( $cached ) ) {
			return $this->visible_patterns( $this->with_pro_markup( $cached ) );
		}

		$data = $this->fetch( $category . '.json' );

		if ( is_wp_error( $data ) ) {
			return array();
		}

		$patterns = array();

		foreach ( (array) ( $data['patterns'] ?? array() ) as $pattern ) {
			$shaped = $this->shape( $pattern, $category );

			if ( $shaped ) {
				$patterns[] = $shaped;
			}
		}

		update_option( $key, $patterns, false );

		return $this->visible_patterns( $this->with_pro_markup( $patterns ) );
	}

	/**
	 * Leave out pro patterns where they are not to be offered.
	 *
	 * @param array[] $patterns Shaped patterns.
	 * @return array[]
	 */
	private function visible_patterns( $patterns ) {
		if ( Pro::show_pro_items() ) {
			return $patterns;
		}

		return array_values(
			array_filter(
				$patterns,
				static function ( $pattern ) {
					return 'pro' !== $pattern['tier'];
				}
			)
		);
	}

	/**
	 * Give pro patterns their markup, when PageCore Pro is here to supply it.
	 *
	 * The public files carry no pro markup, only a screenshot, so a free site
	 * has nothing it could insert. PageCore Pro ships the markup in its own
	 * folder and names that folder through pagecore_design_library_pattern_sources.
	 * It is filled in on every read rather than stored with the category, so
	 * activating or removing Pro takes effect at once, without a Sync.
	 *
	 * @param array[] $patterns Shaped patterns.
	 * @return array[]
	 */
	private function with_pro_markup( $patterns ) {
		$module = pagecore()->modules()->get( 'design-library' );

		if ( ! $module instanceof Design_Library_Module || ! $module->has_pro() ) {
			return $patterns;
		}

		$markup = $this->pro_markup();

		foreach ( $patterns as $i => $pattern ) {
			if ( 'pro' === $pattern['tier'] && '' === $pattern['content'] && isset( $markup[ $pattern['id'] ] ) ) {
				$patterns[ $i ]['content'] = $markup[ $pattern['id'] ];
			}
		}

		return $patterns;
	}

	/**
	 * Pro markup from the folders PageCore Pro names, id => sanitized markup.
	 *
	 * @return string[]
	 */
	private function pro_markup() {
		static $markup = null;

		if ( null !== $markup ) {
			return $markup;
		}

		$markup = array();

		/**
		 * Folders holding a patterns.json of pro pattern markup.
		 *
		 * PageCore Pro adds its modules/design-library/patterns/ folder here.
		 *
		 * @param string[] $dirs Absolute folder paths.
		 */
		$dirs = (array) apply_filters( 'pagecore_design_library_pattern_sources', array() );

		foreach ( $dirs as $dir ) {
			$file = trailingslashit( (string) $dir ) . 'patterns.json';

			if ( ! is_readable( $file ) ) {
				continue;
			}

			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.

			foreach ( (array) ( $data['patterns'] ?? array() ) as $pattern ) {
				$id = sanitize_key( (string) ( $pattern['id'] ?? '' ) );

				if ( ! $id || isset( $markup[ $id ] ) ) {
					continue;
				}

				// The same allowlist the public files go through: it is
				// written into a customer's page either way.
				$content = ( new Block_Sanitizer() )->sanitize( (string) ( $pattern['content'] ?? '' ) );

				if ( '' !== trim( $content ) ) {
					$markup[ $id ] = $content;
				}
			}
		}

		return $markup;
	}

	/**
	 * The sites a pattern may load images from.
	 *
	 * An address outside this list is left exactly as the pattern wrote it, so
	 * a pattern cannot make the site fetch from somewhere nobody chose.
	 *
	 * @return string[]
	 */
	public function get_image_hosts() {
		/*
		 * The index is a file on a remote host, so the hosts it names are a
		 * suggestion, not a permission. Anything configuration has not already
		 * vouched for is dropped here rather than being fetched from.
		 */
		return array_values(
			array_filter(
				$this->get_index()['imageHosts'],
				static function ( $host ) {
					return Trusted_Hosts::is_trusted( $host );
				}
			)
		);
	}

	/**
	 * Forget every cached file.
	 *
	 * @return void
	 */
	public function flush() {
		// The categories are read before the index goes, because the index is
		// the only record of which category files were ever fetched.
		// The stored index, not get_index(): that hides pro-only categories,
		// and their cached files have to go too.
		$stored = get_option( self::INDEX_CACHE, null );

		foreach ( (array) ( is_array( $stored ) ? $stored['categories'] : $this->get_index()['categories'] ) as $category ) {
			delete_option( self::CATEGORY_CACHE . $category['slug'] );
		}

		delete_option( self::INDEX_CACHE );
	}

	/**
	 * Where the pattern files are published.
	 *
	 * @return string Trailing slashed.
	 */
	public function get_base() {
		/*
		 * Read from demos.json rather than written into the code. Everything
		 * else the library fetches is addressed from that file, and an address
		 * compiled into a class is one somebody has to edit a PHP file to
		 * change, and one that ships pointing at whatever the last developer
		 * had running locally.
		 */
		$demos = pagecore()->modules()->get( 'demos' );
		$base  = $demos instanceof Demos_Module ? $demos->library()->get_patterns_base() : '';

		return $base ? trailingslashit( esc_url_raw( $base ) ) : '';
	}

	/**
	 * Where the pattern images are published.
	 *
	 * Patterns are written pointing at images in a folder beside the pattern
	 * files, with no attachment ids, and each image is copied into the media
	 * library of the site a pattern is inserted into.
	 *
	 * @return string Trailing slashed, or empty when no base is set.
	 */
	public function get_image_base() {
		$base = $this->get_base();

		return $base ? trailingslashit( esc_url_raw( $base . 'images/' ) ) : '';
	}

	/**
	 * Whether a slug is one the index names.
	 *
	 * Checked before fetching, so a made up slug cannot be used to request an
	 * arbitrary file from wherever the patterns are published.
	 *
	 * @param string $category Category slug.
	 * @return bool
	 */
	private function is_known( $category ) {
		foreach ( $this->get_index()['categories'] as $known ) {
			if ( $known['slug'] === $category ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Fetch and decode one published file.
	 *
	 * @param string $file File name under the base address.
	 * @return array|\WP_Error
	 */
	private function fetch( $file ) {
		$base = $this->get_base();

		if ( ! $base ) {
			return new \WP_Error(
				'pagecore_no_pattern_base',
				__( 'No address is set for the pattern library.', 'pagecore' )
			);
		}

		$data = pagecore()->http()->get_json( $base . $file );

		if ( is_wp_error( $data ) ) {
			Logger::warning(
				'A pattern file could not be read.',
				array(
					'file'  => $file,
					'error' => $data->get_error_message(),
				),
				'design-library'
			);

			return $data;
		}

		if ( ! is_array( $data ) ) {
			return new \WP_Error(
				'pagecore_bad_pattern_file',
				__( 'That pattern file could not be read as JSON.', 'pagecore' )
			);
		}

		return $data;
	}

	/**
	 * Shape one published pattern for the grid.
	 *
	 * @param array  $pattern  Pattern as the file writes it.
	 * @param string $category Category it was read from.
	 * @return array|null Null when it carries no markup, unless it is a pro
	 *                    pattern with a screenshot to show instead.
	 */
	private function shape( $pattern, $category ) {
		$content = (string) ( $pattern['content'] ?? '' );
		$is_pro  = 'pro' === ( $pattern['tier'] ?? '' );

		// A screenshot, only ever from thumbs/ beside the pattern files.
		$thumb     = (string) ( $pattern['thumbnail'] ?? '' );
		$thumbnail = preg_match( '#^thumbs/[a-z0-9-]+\.(?:webp|png|jpe?g)$#', $thumb ) && $this->get_base() ? $this->get_base() . $thumb : '';

		if ( '' === trim( $content ) ) {
			if ( ! $is_pro || ! $thumbnail ) {
				return null;
			}

			return $this->describe( $pattern, $category, '', $thumbnail );
		}

		/*
		 * A pattern file is a JSON document on a static host. Nothing about
		 * where it is published makes its markup trustworthy, and this markup
		 * is previewed in the editor and then written into a customer's page,
		 * so it is rebuilt from an allowlist here, once, before it is stored
		 * in the option the library reads from.
		 */
		$sanitizer = new Block_Sanitizer();
		$content   = $sanitizer->sanitize( $content );

		if ( '' === trim( $content ) ) {
			return null;
		}

		$dropped = $sanitizer->get_dropped_blocks();

		if ( $dropped ) {
			Logger::warning(
				'Blocks this site cannot render were removed from a library pattern.',
				array(
					'category' => $category,
					'blocks'   => implode( ', ', $dropped ),
				),
				'design-library'
			);
		}

		return $this->describe( $pattern, $category, $content, $thumbnail );
	}

	/**
	 * The fields the grid reads, cleaned.
	 *
	 * @param array  $pattern   Pattern as the file writes it.
	 * @param string $category  Category it was read from.
	 * @param string $content   Sanitized markup, empty for a pro pattern the
	 *                          public file only describes.
	 * @param string $thumbnail Screenshot address, or empty.
	 * @return array
	 */
	private function describe( $pattern, $category, $content, $thumbnail ) {
		$id = sanitize_key( (string) ( $pattern['id'] ?? '' ) );

		return array(
			'id'        => $id ? $id : $category . '-' . md5( $content . $thumbnail ),
			'title'     => sanitize_text_field( (string) ( $pattern['title'] ?? '' ) ),
			'category'  => $category,
			// Anything but pro is free, so a file written before tiers existed
			// offers everything it holds rather than locking it.
			'tier'      => 'pro' === ( $pattern['tier'] ?? '' ) ? 'pro' : 'free',
			'keywords'  => array_values(
				array_map( 'sanitize_text_field', (array) ( $pattern['keywords'] ?? array() ) )
			),
			// Where the design came from and what it looks like. All optional,
			// so a file written before they existed still reads.
			'kit'       => sanitize_key( (string) ( $pattern['kit'] ?? '' ) ),
			'kitName'   => sanitize_text_field( (string) ( $pattern['kitName'] ?? '' ) ),
			'page'      => sanitize_key( (string) ( $pattern['page'] ?? '' ) ),
			'added'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $pattern['added'] ?? '' ) ) ? $pattern['added'] : '',
			'tags'      => array_values(
				array_map( 'sanitize_text_field', (array) ( $pattern['tags'] ?? array() ) )
			),
			'thumbnail' => esc_url_raw( $thumbnail ),
			'content'   => $content,
		);
	}

	/**
	 * Reduce the index's category list to what the sidebar needs.
	 *
	 * @param array $categories As the file writes them.
	 * @return array[]
	 */
	private function clean_categories( $categories ) {
		$clean = array();

		foreach ( (array) $categories as $category ) {
			$slug = sanitize_key( (string) ( $category['slug'] ?? '' ) );

			if ( ! $slug ) {
				continue;
			}

			$clean[] = array(
				'slug'  => $slug,
				'name'  => sanitize_text_field( (string) ( $category['name'] ?? $slug ) ),
				'count' => (int) ( $category['count'] ?? 0 ),
				'pro'   => (int) ( $category['pro'] ?? 0 ),
			);
		}

		return $clean;
	}

	/**
	 * Reduce the index's image hosts to clean addresses.
	 *
	 * @param array $hosts As the file writes them.
	 * @return string[]
	 */
	private function clean_hosts( $hosts ) {
		$clean = array();

		foreach ( (array) $hosts as $host ) {
			$host = untrailingslashit( esc_url_raw( (string) $host ) );

			if ( $host ) {
				$clean[] = $host;
			}
		}

		return $clean;
	}

	/**
	 * An index nothing could be read into.
	 *
	 * @return array
	 */
	private function empty_index() {
		return array(
			'imageHosts' => array(),
			'categories' => array(),
		);
	}
}
