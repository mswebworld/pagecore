<?php
/**
 * The synced library, and the sync that fills it.
 *
 * A sync reads one demo per request: the editor asks for the demos the Demos
 * module lists, a few at a time, and each request reads one demo site and
 * stores what it found. No single request grows with the number of demos, so
 * a long list can never run into the server's time limit, and the lightbox
 * shows each kit as it arrives. Afterwards the lightbox reads only from here.
 *
 * Each demo is stored in an option of its own. Requests that run at the same
 * time each write their own option, so none of them can overwrite another's.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the library the lightbox reads.
 */
class Library_Store {

	/**
	 * Option holding when the library was last synced, and its categories.
	 */
	const OPTION = 'pagecore_design_library';

	/**
	 * Option prefix for one demo's kit, or for why it could not be read.
	 */
	const KIT_OPTION = 'pagecore_design_library_kit_';

	/**
	 * Shape of the stored payload, bumped when it stops being readable.
	 *
	 * 4: each kit is stored in an option of its own. A library stored before
	 * that is thrown away, which makes the next open sync, and a sync is what
	 * drops the held pattern files.
	 */
	const FORMAT = 4;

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
		$this->module = $module;
	}

	/**
	 * Everything the lightbox needs, as it was at the last sync.
	 *
	 * Also says which listed demos have never been read here (pending), and
	 * the order the list gives them in (sources), so the editor can read the
	 * missing ones and put each kit in its place as it arrives.
	 *
	 * @return array Keys: synced, kits, categories, errors, pending, sources.
	 */
	public function get() {
		$stored  = get_option( self::OPTION, array() );
		$current = is_array( $stored ) && self::FORMAT === ( $stored['format'] ?? 0 );

		$library = array(
			'synced'     => $current ? (int) ( $stored['synced'] ?? 0 ) : 0,
			'kits'       => array(),
			'categories' => $current ? (array) ( $stored['categories'] ?? array() ) : array(),
			'errors'     => array(),
			'pending'    => array(),
			'sources'    => array(),
		);

		foreach ( $this->all_sources() as $source ) {
			$library['sources'][] = $source['slug'];

			$entry = $this->entry( $source );

			if ( ! $entry ) {
				$library['pending'][] = $source['slug'];

				continue;
			}

			if ( isset( $entry['error'] ) ) {
				$library['errors'][] = $entry['error'];

				continue;
			}

			$kit = $this->present( $entry['kit'] );

			if ( $kit ) {
				$library['kits'][] = $kit;
			}
		}

		return $library;
	}

	/**
	 * Begin a sync: read the pattern categories again, and say which demos to read.
	 *
	 * The kits themselves are read by sync_kit(), one request per demo, which
	 * the editor sends alongside this one.
	 *
	 * @return array The library, as get() describes it.
	 */
	public function start() {
		// Sync is the only thing that reaches out. Dropping what was held means
		// the next read of a category fetches the current file rather than one
		// that happens to still be sitting in an option from months ago.
		$this->module->patterns()->flush();

		// A demo taken off the list would otherwise leave its kit stored.
		$listed = array();

		foreach ( $this->all_sources() as $source ) {
			$listed[] = self::KIT_OPTION . $source['slug'];
		}

		foreach ( $this->stored_kit_options() as $option ) {
			if ( ! in_array( $option, $listed, true ) ) {
				delete_option( $option );
			}
		}

		// Patterns do not come from the demos. They are published as files and
		// read a category at a time, so a sync only settles the kits and the
		// list of categories the sidebar shows.
		update_option(
			self::OPTION,
			array(
				'format'     => self::FORMAT,
				'synced'     => time(),
				'categories' => $this->module->patterns()->get_index()['categories'],
			),
			false
		);

		return $this->get();
	}

	/**
	 * Read one listed demo's library and store it.
	 *
	 * A demo that cannot be reached is stored as an error rather than as a kit,
	 * so the lightbox can say so, and it is not read again until somebody
	 * presses Sync.
	 *
	 * @param string $slug Demo slug, as the list gives it.
	 * @return array|null Keys: kit (as the lightbox shows it, or null), error.
	 *                    Null when no listed demo has that slug.
	 */
	public function sync_kit( $slug ) {
		$source = null;

		foreach ( $this->all_sources() as $candidate ) {
			if ( $candidate['slug'] === $slug ) {
				$source = $candidate;

				break;
			}
		}

		if ( ! $source ) {
			return null;
		}

		$client = new Library_Client( $source['url'] );
		$index  = $client->get_index();

		if ( is_wp_error( $index ) ) {
			// Shaped like the Demos screen's errors, so both screens can say
			// the same thing about the same failure.
			$error = array(
				'slug'    => $source['slug'],
				'name'    => $source['name'] ? $source['name'] : $source['slug'],
				'url'     => $source['url'],
				'message' => $index->get_error_message(),
			);

			Logger::warning(
				sprintf(
					'Could not read the library at %s: %s',
					$source['url'],
					$index->get_error_message()
				),
				array(),
				'design-library'
			);

			update_option( self::KIT_OPTION . $source['slug'], array( 'error' => $error ), false );

			return array(
				'kit'   => null,
				'error' => $error,
			);
		}

		$kit = $this->shape_kit( $source, $index );

		update_option( self::KIT_OPTION . $source['slug'], array( 'kit' => $kit ), false );

		return array(
			'kit'   => $this->present( $kit ),
			'error' => null,
		);
	}

	/**
	 * Forget the synced library.
	 *
	 * @return void
	 */
	public function clear() {
		delete_option( self::OPTION );

		foreach ( $this->stored_kit_options() as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * A stored kit as this site may see it.
	 *
	 * Every kit is stored, pro ones too, and who may see them is decided on
	 * each read rather than at sync: activating Pro shows its kits at once, and
	 * a lapsed licence stops offering them at once, neither waiting for
	 * somebody to press Sync.
	 *
	 * @param array $kit Kit as stored.
	 * @return array|null Null when this site is not offered the kit.
	 */
	private function present( $kit ) {
		$is_pro = 'pro' === ( $kit['tier'] ?? 'free' );

		if ( $is_pro && ! Pro::show_pro_items() ) {
			return null;
		}

		$kit['locked'] = $is_pro && ! Pro::is_active();

		return $kit;
	}

	/**
	 * What is stored for one listed demo.
	 *
	 * Only counted when it was read from the address the list gives now, so
	 * a list entry that moves to another site is read again rather than shown
	 * with the old site's pages.
	 *
	 * @param array $source Normalised list entry.
	 * @return array|null Keys: kit or error. Null when the demo was never read.
	 */
	private function entry( $source ) {
		$stored = get_option( self::KIT_OPTION . $source['slug'], null );

		if ( ! is_array( $stored ) ) {
			return null;
		}

		if ( isset( $stored['kit']['source'] ) && $stored['kit']['source'] === $source['url'] ) {
			return array( 'kit' => $stored['kit'] );
		}

		if ( isset( $stored['error']['url'] ) && $stored['error']['url'] === $source['url'] ) {
			return array( 'error' => $stored['error'] );
		}

		return null;
	}

	/**
	 * Every listed demo, pro ones too; present() decides who sees them.
	 *
	 * @return array[] Normalised list entries.
	 */
	private function all_sources() {
		$demos = pagecore()->modules()->get( 'demos' );

		return $demos instanceof Demos_Module ? $demos->library()->get_sources( true ) : array();
	}

	/**
	 * The name of every stored kit option, listed or not.
	 *
	 * @return string[]
	 */
	private function stored_kit_options() {
		global $wpdb;

		// Matched by prefix, escaped so the prefix cannot be read as a wildcard.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::KIT_OPTION ) . '%'
			)
		);
	}

	/**
	 * The demo sites to sync from.
	 *
	 * Owned by the Demos module, which is why this module reports itself
	 * unavailable when that one is switched off.
	 *
	 * @return array[] Normalised entries, each with url, slug and name.
	 */
	public function sources() {
		$demos = pagecore()->modules()->get( 'demos' );

		if ( ! $demos instanceof Demos_Module ) {
			return array();
		}

		return $demos->library()->get_sources();
	}

	/**
	 * Shape one demo as a kit card.
	 *
	 * @param array $source Normalised demos.json entry.
	 * @param array $index  Index as the demo published it.
	 * @return array
	 */
	private function shape_kit( $source, $index ) {
		$pages = array();

		foreach ( (array) ( $index['pages'] ?? array() ) as $page ) {
			// A page the demo described wrongly is left out, rather than
			// shown as a tile with no name that cannot be opened.
			if ( ! is_array( $page ) || ! isset( $page['id'] ) || ! is_int( $page['id'] ) || $page['id'] < 1
				|| ( isset( $page['title'] ) && ! is_string( $page['title'] ) )
				|| ( isset( $page['slug'] ) && ! is_string( $page['slug'] ) )
				|| ( isset( $page['link'] ) && ! is_string( $page['link'] ) ) ) {
				continue;
			}

			$pages[] = array(
				'id'      => (int) ( $page['id'] ?? 0 ),
				'title'   => (string) ( $page['title'] ?? '' ),
				'slug'    => (string) ( $page['slug'] ?? '' ),
				'link'    => esc_url_raw( (string) ( $page['link'] ?? '' ) ),
				// Each kit folder holds one image per page, named for the page.
				// The small one fills the sidebar tile, the large one is what
				// the preview beside it shows.
				'thumbnail' => $this->page_thumbnail( $source['slug'], (string) ( $page['slug'] ?? '' ), false ),
				'large'     => $this->page_thumbnail( $source['slug'], (string) ( $page['slug'] ?? '' ), true ),
			);
		}

		$pages = $this->order_pages( $pages, $source );

		return array(
			'slug'        => $source['slug'],
			'name'        => $source['name'] ? $source['name'] : ( isset( $index['name'] ) && is_string( $index['name'] ) ? $index['name'] : $source['slug'] ),
			'description' => $source['description'],
			'categories'  => $source['categories'],
			'home'        => esc_url_raw( isset( $index['home'] ) && is_string( $index['home'] ) ? $index['home'] : $source['url'] ),
			'source'      => $source['url'],
			'thumbnail'   => $source['thumbnail'],
			'updated'     => (int) ( $index['updated'] ?? 0 ),
			'tier'        => isset( $source['tier'] ) && 'pro' === $source['tier'] ? 'pro' : 'free',
			'pages'       => $pages,
		);
	}

	/**
	 * Put a kit's pages in the order the list asks for.
	 *
	 * A page named in the order comes first, in that order. Anything else, a
	 * page added to the demo since the list was written or one kept for
	 * testing, follows in the order the demo gave it. That is deliberate: those
	 * are the pages least likely to have a kit image, and letting them fall to
	 * the end keeps the empty tile out of the middle of the grid.
	 *
	 * @param array[] $pages  Pages as the demo published them.
	 * @param array   $source Normalised demos.json entry.
	 * @return array[]
	 */
	private function order_pages( $pages, $source ) {
		$order = ! empty( $source['pageOrder'] ) ? $source['pageOrder'] : $this->page_order();

		if ( ! $order ) {
			return $pages;
		}

		$ranked = array();

		foreach ( $pages as $position => $page ) {
			$rank = array_search( $page['slug'], $order, true );

			$ranked[] = array(
				// A page not in the list sorts after every page that is.
				'rank'     => false === $rank ? count( $order ) : $rank,
				'position' => $position,
				'page'     => $page,
			);
		}

		usort(
			$ranked,
			static function ( $a, $b ) {
				return $a['rank'] === $b['rank']
					? $a['position'] <=> $b['position']
					: $a['rank'] <=> $b['rank'];
			}
		);

		return wp_list_pluck( $ranked, 'page' );
	}

	/**
	 * The order pages should appear in, as the demos list writes it.
	 *
	 * @return string[]
	 */
	private function page_order() {
		$demos = pagecore()->modules()->get( 'demos' );

		if ( ! $demos instanceof Demos_Module ) {
			return array();
		}

		return $demos->library()->get_page_order();
	}

	/**
	 * Where a kit's page screenshot lives.
	 *
	 * The demos list points at the kit folder holding one image per page. A
	 * page with no image of its own falls back to nothing, and the card shows
	 * the placeholder instead.
	 *
	 * @param string $kit   Demo slug, which is also the kit folder name.
	 * @param string $page  Page slug.
	 * @param bool   $large Whether to point at the full width copy.
	 * @return string Empty when the list has no thumbnail base.
	 */
	private function page_thumbnail( $kit, $page, $large = false ) {
		if ( ! $kit || ! $page ) {
			return '';
		}

		$base = $large ? $this->thumbnail_large_base() : $this->thumbnail_base();

		if ( ! $base ) {
			return '';
		}

		return esc_url_raw( $base . $kit . '/' . $page . '.' . $this->thumbnail_extension() );
	}

	/**
	 * The format kit screenshots are saved in.
	 *
	 * @return string Extension without the dot.
	 */
	private function thumbnail_extension() {
		$demos = pagecore()->modules()->get( 'demos' );

		return $demos instanceof Demos_Module
			? $demos->library()->get_thumbnail_extension()
			: 'jpg';
	}

	/**
	 * The address kit screenshots hang off.
	 *
	 * Read from the same demos.json the Demos screen uses, so the two screens
	 * never disagree about where a kit's images are.
	 *
	 * @return string Trailing slashed, or empty.
	 */
	private function thumbnail_base() {
		$demos = pagecore()->modules()->get( 'demos' );

		if ( ! $demos instanceof Demos_Module ) {
			return '';
		}

		return $demos->library()->get_thumbnail_base();
	}

	/**
	 * The address full width kit screenshots hang off.
	 *
	 * @return string Trailing slashed, or empty.
	 */
	private function thumbnail_large_base() {
		$demos = pagecore()->modules()->get( 'demos' );

		if ( ! $demos instanceof Demos_Module ) {
			return '';
		}

		return $demos->library()->get_thumbnail_large_base();
	}
}
