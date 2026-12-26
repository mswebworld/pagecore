<?php
/**
 * The demo library.
 *
 * The list of demos is written by hand in demos.json, and that list is what the
 * Demos screen shows: every demo appears with its name and screenshot the first
 * time the screen is opened, before anything has been fetched.
 *
 * Syncing adds to that list rather than replacing it. It reads each demo site's
 * own manifest for the things only that site knows — how many pages and images
 * it holds, which theme and plugins it needs — and merges them in. A demo whose
 * site cannot be reached keeps what the list already gave it instead of
 * disappearing, so an offline demo site is a missing detail, never a missing
 * demo.
 *
 * Screenshots are addresses, not files. They are hosted outside the plugin, so
 * adding demos never makes the plugin bigger.
 *
 * When the list moves to a remote index on pagecore.net, only read_list()
 * changes.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, caches and refreshes the list of importable demos.
 */
class Demo_Library {

	/**
	 * Option holding when a demo's manifest was last read.
	 */
	const CACHE_OPTION = 'pagecore_demo_library';

	/**
	 * Option prefix for one demo's manifest.
	 *
	 * Manifests are stored as they were published, one option per demo, so
	 * syncing several demos at the same time never has two requests writing
	 * the same option. Everything shown on screen is merged from them and from
	 * demos.json at read time, so editing demos.json takes effect immediately
	 * and never needs a re-sync.
	 */
	const MANIFEST_OPTION = 'pagecore_demo_manifest_';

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
		$this->module = $module;
	}

	/**
	 * The hand written list: demos.json, read and cleaned.
	 *
	 * @return array
	 */
	private function read_list() {
		$file = $this->module->get_dir() . 'demos.json';
		$list = array(
			'cardThumbnailBase'  => '',
			'thumbnailBase'      => '',
			'thumbnailLargeBase' => '',
			'thumbnailExtension' => 'jpg',
			'patternsBase'       => '',
			'imageHosts'         => array(),
			'pageOrder'          => array(),
			'demos'              => array(),
		);

		if ( ! is_readable( $file ) ) {
			return $list;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$decoded = json_decode( (string) file_get_contents( $file ), true );

		if ( ! is_array( $decoded ) ) {
			Logger::warning( 'demos.json could not be read as JSON.', array(), 'demos' );

			return $list;
		}

		if ( ! empty( $decoded['cardThumbnailBase'] ) ) {
			$list['cardThumbnailBase'] = trailingslashit( esc_url_raw( (string) $decoded['cardThumbnailBase'] ) );
		}

		if ( isset( $decoded['thumbnailBase'] ) ) {
			$list['thumbnailBase'] = trailingslashit( esc_url_raw( (string) $decoded['thumbnailBase'] ) );
		}

		if ( isset( $decoded['thumbnailLargeBase'] ) ) {
			$list['thumbnailLargeBase'] = trailingslashit( esc_url_raw( (string) $decoded['thumbnailLargeBase'] ) );
		}

		if ( ! empty( $decoded['patternsBase'] ) ) {
			$list['patternsBase'] = trailingslashit( esc_url_raw( (string) $decoded['patternsBase'] ) );
		}

		if ( ! empty( $decoded['thumbnailExtension'] ) ) {
			$list['thumbnailExtension'] = preg_replace(
				'/[^a-z0-9]/',
				'',
				strtolower( (string) $decoded['thumbnailExtension'] )
			);
		}

		if ( isset( $decoded['pageOrder'] ) && is_array( $decoded['pageOrder'] ) ) {
			$list['pageOrder'] = self::clean_page_order( $decoded['pageOrder'] );
		}

		if ( isset( $decoded['imageHosts'] ) && is_array( $decoded['imageHosts'] ) ) {
			foreach ( $decoded['imageHosts'] as $host ) {
				$host = untrailingslashit( esc_url_raw( (string) $host ) );

				if ( $host ) {
					$list['imageHosts'][] = $host;
				}
			}
		}

		if ( isset( $decoded['demos'] ) && is_array( $decoded['demos'] ) ) {
			$list['demos'] = $decoded['demos'];
		}

		return $list;
	}

	/**
	 * The address short thumbnail names hang off.
	 *
	 * Exposed so the Design Library can find a kit's page screenshots in the
	 * same folder the Demos screen takes its cards from.
	 *
	 * @return string Trailing slashed, or empty when the list sets none.
	 */
	public function get_thumbnail_base() {
		return $this->read_list()['thumbnailBase'];
	}

	/**
	 * The address the pattern files hang off.
	 *
	 * @return string Trailing slashed, or empty when the list sets none.
	 */
	public function get_patterns_base() {
		return $this->read_list()['patternsBase'];
	}

	/**
	 * The format kit screenshots are saved in.
	 *
	 * Written in the list rather than assumed, so changing the whole library to
	 * webp is one line here instead of a hunt through the code for ".jpg".
	 *
	 * @return string Extension without the dot.
	 */
	public function get_thumbnail_extension() {
		$ext = $this->read_list()['thumbnailExtension'];

		return $ext ? $ext : 'jpg';
	}

	/**
	 * The addresses pattern images may be copied from.
	 *
	 * @return string[]
	 */
	public function get_image_hosts() {
		return $this->read_list()['imageHosts'];
	}

	/**
	 * Every host this plugin's own configuration says may be fetched from.
	 *
	 * This is the trust root. Only addresses written on this site are here:
	 * the ones in demos.json, which ships with the plugin and lives on the
	 * customer's disk. Nothing read back from a demo or a pattern file
	 * contributes, because a host that can add itself to this list is not
	 * being trusted, it is being obeyed.
	 *
	 * @return string[] Addresses, which Trusted_Hosts reduces to host names.
	 */
	public function get_trusted_hosts() {
		$list  = $this->read_list();
		$hosts = array_merge(
			array( $list['patternsBase'], $list['cardThumbnailBase'], $list['thumbnailBase'], $list['thumbnailLargeBase'] ),
			$list['imageHosts']
		);

		foreach ( (array) $list['demos'] as $demo ) {
			if ( is_array( $demo ) && ! empty( $demo['url'] ) ) {
				$hosts[] = (string) $demo['url'];
			}
		}

		return array_values( array_filter( $hosts ) );
	}

	/**
	 * The order pages appear in when a kit is opened.
	 *
	 * A page whose slug is not named here follows the ones that are, which is
	 * what keeps a page with no kit image from leaving a hole in the grid.
	 *
	 * @return string[] Page slugs, in the order they should show.
	 */
	public function get_page_order() {
		return $this->read_list()['pageOrder'];
	}

	/**
	 * Reduce a written page order to a clean list of slugs.
	 *
	 * @param array $order Slugs as the list writes them.
	 * @return string[]
	 */
	private static function clean_page_order( $order ) {
		$clean = array();

		foreach ( $order as $slug ) {
			$slug = sanitize_title( (string) $slug );

			if ( $slug && ! in_array( $slug, $clean, true ) ) {
				$clean[] = $slug;
			}
		}

		return $clean;
	}

	/**
	 * The address full width kit screenshots hang off.
	 *
	 * The same shots as get_thumbnail_base(), at the width the Design Library
	 * shows when a kit is opened. Falls back to the small ones, so a list that
	 * only sets one base still works.
	 *
	 * @return string Trailing slashed, or empty when the list sets neither.
	 */
	public function get_thumbnail_large_base() {
		$list = $this->read_list();

		return $list['thumbnailLargeBase'] ? $list['thumbnailLargeBase'] : $list['thumbnailBase'];
	}

	/**
	 * Every demo on offer, as the list describes it.
	 *
	 * Pro kits are left out unless PageCore Pro is active, so importing and
	 * page fetching can never reach one by mistake. Syncing and the lists ask
	 * for them too: syncing so they are ready the moment Pro is activated, and
	 * the lists so they can be shown locked when Pro is being advertised.
	 *
	 * @param bool $include_pro Whether to include pro kits regardless.
	 * @return array[] One normalised entry per demo, each with a url and a slug.
	 */
	public function get_sources( $include_pro = false ) {
		$list = $this->read_list();

		$sources = $list['demos'];

		$clean = array();
		$urls  = array();
		$slugs = array();

		foreach ( $sources as $source ) {
			$entry = $this->normalize_source( (array) $source, $list['thumbnailBase'], $list['cardThumbnailBase'] );

			if ( ! $entry || isset( $urls[ $entry['url'] ] ) ) {
				continue;
			}

			// A pro kit is only offered where PageCore Pro is active, and
			// that is checked here, where every screen and the importer get
			// their demos, so none of them can offer one by mistake.
			if ( 'pro' === $entry['tier'] && ! $include_pro && ! Pro::is_active() ) {
				continue;
			}

			// Two demos sharing a slug would be one demo as far as the import
			// routes are concerned, so the second one is given its own.
			$slug = $entry['slug'];
			$n    = 2;

			while ( isset( $slugs[ $slug ] ) ) {
				$slug = $entry['slug'] . '-' . $n;
				++$n;
			}

			$entry['slug'] = $slug;

			$urls[ $entry['url'] ] = true;
			$slugs[ $slug ]        = true;

			$clean[] = $entry;
		}

		return $clean;
	}

	/**
	 * Clean up one hand written entry.
	 *
	 * An entry that names no screenshot gets its card from cardThumbnailBase,
	 * as <slug>.<thumbnailExtension>, so adding a demo to the list takes only
	 * a name, a slug and an address.
	 *
	 * @param array  $source         Entry as written in the list.
	 * @param string $thumbnail_base Address short thumbnail names hang off.
	 * @param string $card_base      Address kit card images hang off.
	 * @return array|null Null when there is no usable url.
	 */
	private function normalize_source( $source, $thumbnail_base, $card_base = '' ) {
		$url = isset( $source['url'] ) ? untrailingslashit( esc_url_raw( (string) $source['url'] ) ) : '';

		if ( ! $url ) {
			return null;
		}

		$name    = isset( $source['name'] ) ? sanitize_text_field( (string) $source['name'] ) : '';
		$slug    = isset( $source['slug'] ) ? sanitize_key( (string) $source['slug'] ) : '';
		$preview = isset( $source['preview'] ) ? esc_url_raw( (string) $source['preview'] ) : '';

		if ( ! $slug ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			$slug = sanitize_key( sanitize_title( $name ? $name : $host ) );
		}

		$thumbnail = isset( $source['thumbnail'] ) ? (string) $source['thumbnail'] : '';
		$thumbnail = '' !== trim( $thumbnail )
			? $this->thumbnail_url( $thumbnail, $thumbnail_base )
			: ( $card_base && $slug ? esc_url_raw( $card_base . $slug . '.' . $this->get_thumbnail_extension() ) : '' );

		return array(
			'url'         => $url,
			'slug'        => $slug,
			'name'        => $name,
			'description' => isset( $source['description'] ) ? sanitize_textarea_field( (string) $source['description'] ) : '',
			'categories'  => isset( $source['categories'] ) ? array_values( array_map( 'sanitize_text_field', (array) $source['categories'] ) ) : array(),
			'thumbnail'   => $thumbnail,
			'pageOrder'   => isset( $source['pageOrder'] ) && is_array( $source['pageOrder'] )
				? self::clean_page_order( $source['pageOrder'] )
				: array(),
			'preview'     => $preview ? untrailingslashit( $preview ) : $url,
			// Anything but pro is free, so an older demo that says nothing
			// stays free.
			'tier'        => isset( $source['tier'] ) && 'pro' === $source['tier'] ? 'pro' : 'free',
		);
	}

	/**
	 * Work out a screenshot's full address.
	 *
	 * A whole address is used as it stands. Anything else is treated as a file
	 * name hanging off thumbnailBase, so a list of three hundred demos does not
	 * repeat the same host three hundred times.
	 *
	 * @param string $thumbnail Value from the list.
	 * @param string $base      Address short names hang off.
	 * @return string Empty when the list gives no screenshot.
	 */
	private function thumbnail_url( $thumbnail, $base ) {
		$thumbnail = trim( (string) $thumbnail );

		if ( ! $thumbnail ) {
			return '';
		}

		if ( ! preg_match( '#^(https?:)?//#i', $thumbnail ) ) {
			if ( ! $base ) {
				return '';
			}

			$thumbnail = $base . ltrim( $thumbnail, '/' );
		}

		return esc_url_raw( $thumbnail );
	}

	/**
	 * What the screen shows for a demo nothing has been fetched for yet.
	 *
	 * Everything the demo site would have supplied is empty, and synced is
	 * false, which is how the card knows not to show counts it does not have.
	 *
	 * @param array $source Normalised list entry.
	 * @return array
	 */
	private function listing( $source ) {
		return array(
			'slug'            => $source['slug'],
			'name'            => $source['name'] ? $source['name'] : $source['slug'],
			'description'     => $source['description'],
			'thumbnail'       => $source['thumbnail'] ? $source['thumbnail'] : $this->placeholder_url(),
			'hasThumbnail'    => (bool) $source['thumbnail'],
			'preview'         => $source['preview'],
			'categories'      => $source['categories'],
			'source'          => $source['url'],
			'home'            => $source['url'],
			'uploadsBaseUrl'  => '',
			'theme'           => array(),
			'counts'          => array(),
			'hasSvg'          => false,
			'requiredPlugins' => array(),
			'updated'         => 0,
			'format'          => '',
			'stages'          => Demo_Wire::STAGES,
			'synced'          => false,
		);
	}

	/**
	 * One demo as the screen should show it, list and manifest combined.
	 *
	 * The list wins for everything a person curates — name, screenshot,
	 * description, categories, and the address Preview opens. The manifest wins
	 * for everything only the demo site can know.
	 *
	 * @param array $source   Normalised list entry.
	 * @param array $manifest Manifest as the demo site published it.
	 * @return array
	 */
	private function merge( $source, $manifest ) {
		$listing = $this->listing( $source );
		$demo    = array_merge( $listing, $this->shape( $manifest, $source['url'] ) );

		// Identity and curation stay with the list.
		$demo['slug']    = $listing['slug'];
		$demo['source']  = $source['url'];
		$demo['preview'] = $listing['preview'];
		$demo['synced']  = true;

		if ( $source['name'] ) {
			$demo['name'] = $source['name'];
		}

		if ( $source['description'] ) {
			$demo['description'] = $source['description'];
		}

		if ( $source['categories'] ) {
			$demo['categories'] = $source['categories'];
		}

		if ( $source['thumbnail'] ) {
			$demo['thumbnail']    = $source['thumbnail'];
			$demo['hasThumbnail'] = true;
		}

		if ( ! $demo['name'] ) {
			$demo['name'] = $listing['name'];
		}

		return $demo;
	}

	/**
	 * The manifest kept for one listed demo.
	 *
	 * Only counted when it was read from the address the list gives now, so a
	 * list entry that moves to another site is not shown the old site's details.
	 *
	 * @param array $source Normalised list entry.
	 * @return array|null Null when nothing has been read for it.
	 */
	private function cached_manifest( $source ) {
		$stored = get_option( self::MANIFEST_OPTION . $source['slug'], null );

		if ( ! is_array( $stored ) || ! isset( $stored['url'], $stored['manifest'] )
			|| $stored['url'] !== $source['url'] || ! is_array( $stored['manifest'] ) ) {
			return null;
		}

		return $stored['manifest'];
	}

	/**
	 * Keep the manifest a demo site published.
	 *
	 * @param array $source   Normalised list entry.
	 * @param array $manifest Manifest as published.
	 * @return void
	 */
	private function store_manifest( $source, $manifest ) {
		update_option(
			self::MANIFEST_OPTION . $source['slug'],
			array(
				'url'      => $source['url'],
				'manifest' => $manifest,
			),
			false
		);
	}

	/**
	 * When a demo's manifest was last read.
	 *
	 * @return int Unix timestamp, 0 when it never has been.
	 */
	private function synced_at() {
		$cached = get_option( self::CACHE_OPTION, array() );

		return is_array( $cached ) && isset( $cached['syncedAt'] ) ? (int) $cached['syncedAt'] : 0;
	}

	/**
	 * Record that a manifest was just read.
	 *
	 * Requests that run at the same time may each write this, and each writes
	 * the same thing, so whichever lands last is right.
	 *
	 * @return void
	 */
	private function mark_synced() {
		update_option( self::CACHE_OPTION, array( 'syncedAt' => time() ), false );
	}

	/**
	 * A listed demo by slug.
	 *
	 * @param string $slug        Demo slug.
	 * @param bool   $include_pro Whether to look among pro kits regardless.
	 * @return array|null Normalised list entry, or null when none has that slug.
	 */
	private function find_source( $slug, $include_pro = false ) {
		foreach ( $this->get_sources( $include_pro ) as $source ) {
			if ( $source['slug'] === $slug ) {
				return $source;
			}
		}

		return null;
	}

	/**
	 * One demo as the Demos screen should show it.
	 *
	 * @param array      $source   Normalised list entry.
	 * @param array|null $manifest Its kept manifest, if there is one.
	 * @return array|null Null when this site is not offered the demo.
	 */
	private function present( $source, $manifest ) {
		$is_pro = 'pro' === $source['tier'];

		// Not offered at all until Pro is active or being advertised.
		if ( $is_pro && ! Pro::show_pro_items() ) {
			return null;
		}

		$demo = is_array( $manifest ) ? $this->merge( $source, $manifest ) : $this->listing( $source );

		$demo['tier']   = $source['tier'];
		$demo['locked'] = $is_pro && ! Pro::is_active();

		return $demo;
	}

	/**
	 * The library as the Demos screen should show it.
	 *
	 * Built from the list every time, so it is never empty and never blocked on
	 * the network.
	 *
	 * @return array
	 */
	public function get_library() {
		$demos = array();

		foreach ( $this->get_sources( true ) as $source ) {
			$demo = $this->present( $source, $this->cached_manifest( $source ) );

			if ( $demo ) {
				$demos[] = $demo;
			}
		}

		return array(
			'demos'    => $demos,
			'syncedAt' => $this->synced_at(),
		);
	}

	/**
	 * Re-read one demo's manifest.
	 *
	 * One demo per request: the Demos screen asks for several at the same time,
	 * so syncing a long list never makes one long request. A demo site that
	 * cannot be reached keeps whatever was already known about it and is
	 * reported, so syncing can only ever add detail, never take a demo off the
	 * screen.
	 *
	 * @param string $slug Demo slug.
	 * @return array|null Keys: demo (as the screen shows it, or null), error,
	 *                    syncedAt. Null when no listed demo has that slug.
	 */
	public function sync_one( $slug ) {
		$source = $this->find_source( $slug, true );

		if ( ! $source ) {
			return null;
		}

		$client   = new Demo_Client( $source['url'] );
		$manifest = $client->get_manifest();
		$error    = null;

		if ( is_wp_error( $manifest ) ) {
			$error = array(
				'url'     => $source['url'],
				'name'    => $source['name'],
				'message' => $manifest->get_error_message(),
			);

			Logger::warning(
				sprintf( 'Could not read the demo manifest at %s: %s', $source['url'], $manifest->get_error_message() ),
				array(),
				'demos'
			);
		} else {
			$this->store_manifest( $source, $manifest );
			$this->mark_synced();
		}

		return array(
			'demo'     => $this->present( $source, $this->cached_manifest( $source ) ),
			'error'    => $error,
			'syncedAt' => $this->synced_at(),
		);
	}

	/**
	 * One demo by slug, guaranteed to carry its manifest.
	 *
	 * A demo can be listed by hand and imported without Sync library ever having
	 * been pressed, so anything that is about to import reads the manifest here
	 * rather than trusting the last sync to have fetched it.
	 *
	 * @param string $slug Demo slug.
	 * @return array|\WP_Error|null Null when no demo has that slug.
	 */
	public function resolve( $slug ) {
		$source = $this->find_source( $slug );

		if ( ! $source ) {
			return null;
		}

		$manifest = $this->cached_manifest( $source );

		if ( is_array( $manifest ) ) {
			return $this->merge( $source, $manifest );
		}

		$client   = new Demo_Client( $source['url'] );
		$manifest = $client->get_manifest();

		if ( is_wp_error( $manifest ) ) {
			return $manifest;
		}

		$this->store_manifest( $source, $manifest );

		if ( ! $this->synced_at() ) {
			$this->mark_synced();
		}

		return $this->merge( $source, $manifest );
	}

	/**
	 * Normalise a manifest for the screen.
	 *
	 * @param array  $manifest Manifest as published.
	 * @param string $url      Source site address.
	 * @return array
	 */
	private function shape( $manifest, $url ) {
		$thumbnail = isset( $manifest['thumbnail'] ) ? (string) $manifest['thumbnail'] : '';

		// Which plugins and theme may be installed is decided by PageCore's
		// own lists, not by the demo server; see Demo_Wire.
		$plugins = Demo_Wire::demo_plugins( isset( $manifest['requiredPlugins'] ) ? $manifest['requiredPlugins'] : array() );

		return array(
			'slug'            => isset( $manifest['slug'] ) ? sanitize_key( $manifest['slug'] ) : '',
			'name'            => isset( $manifest['name'] ) ? sanitize_text_field( $manifest['name'] ) : '',
			'description'     => isset( $manifest['description'] ) ? sanitize_textarea_field( $manifest['description'] ) : '',
			'thumbnail'       => $thumbnail ? esc_url_raw( $thumbnail ) : $this->placeholder_url(),
			'hasThumbnail'    => (bool) $thumbnail,
			'categories'      => isset( $manifest['categories'] ) ? array_map( 'sanitize_text_field', (array) $manifest['categories'] ) : array(),
			'home'            => untrailingslashit( esc_url_raw( isset( $manifest['home'] ) ? $manifest['home'] : $url ) ),
			'uploadsBaseUrl'  => isset( $manifest['uploadsBaseUrl'] ) ? esc_url_raw( $manifest['uploadsBaseUrl'] ) : '',
			'theme'           => Demo_Wire::demo_theme( isset( $manifest['theme'] ) ? $manifest['theme'] : array() ),
			'counts'          => isset( $manifest['counts'] ) ? array_map( 'intval', (array) $manifest['counts'] ) : array(),
			'hasSvg'          => ! empty( $manifest['hasSvg'] ),
			'requiredPlugins' => $plugins['supported'],
			'otherPlugins'    => $plugins['other'],
			'siteStyle'       => self::clean_site_style( isset( $manifest['siteStyle'] ) ? $manifest['siteStyle'] : array() ),
			'updated'         => isset( $manifest['updated'] ) ? (int) $manifest['updated'] : 0,
			'format'          => isset( $manifest['format'] ) ? (string) $manifest['format'] : '',
			'stages'          => isset( $manifest['stages'] ) ? array_map( 'sanitize_key', (array) $manifest['stages'] ) : Demo_Wire::STAGES,
		);
	}

	/**
	 * The Style Library style a demo says it uses, cleaned.
	 *
	 * @param mixed $style As the manifest writes it.
	 * @return array Keys: slug, name, fingerprint. Empty when none.
	 */
	private static function clean_site_style( $style ) {
		if ( ! is_array( $style ) || empty( $style['slug'] ) ) {
			return array();
		}

		$fingerprint = isset( $style['fingerprint'] ) ? (string) $style['fingerprint'] : '';

		return array(
			'slug'        => sanitize_key( (string) $style['slug'] ),
			'name'        => isset( $style['name'] ) ? sanitize_text_field( (string) $style['name'] ) : '',
			'fingerprint' => preg_match( '/^[a-f0-9]{32}$/', $fingerprint ) ? $fingerprint : '',
		);
	}

	/**
	 * Address of the bundled placeholder screenshot.
	 *
	 * @return string
	 */
	public function placeholder_url() {
		return $this->module->get_url( 'assets/demo-placeholder.svg' );
	}
}
