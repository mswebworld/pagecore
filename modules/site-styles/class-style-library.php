<?php
/**
 * The catalogue of styles, and the ones this site has imported.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the style catalogue and keeps track of what has been imported.
 *
 * The catalogue is an index file listing every style with just enough to draw a
 * card - name, thumbnail, preview URL, accent - and a separate file per style
 * holding the tokens themselves. Only the file for a style somebody actually
 * imports is ever read, so a library of fifty styles costs one small index.
 *
 * Styles arrive from one or more sources. This plugin registers itself as the
 * "pagecore" source and anything else may add its own through the
 * pagecore_style_sources filter - which is how PageCore Pro ships premium
 * styles without this plugin having to know they exist, and without the free
 * plugin ever carrying a file it is not entitled to.
 *
 * A source declares where its files live, so every lookup goes through the
 * entry rather than through a global path. That is also what lets thumbnails
 * move to a server later: a source is just a different pair of locations.
 */
class Style_Library {

	/** Styles imported into this site, as slug => token set. */
	const IMPORTED_OPTION = 'pagecore_site_styles_imported';

	/** The slug currently applied, if any. */
	const ACTIVE_OPTION = 'pagecore_site_styles_active';

	/**
	 * Where this plugin's own styles live.
	 *
	 * @return string
	 */
	public static function dir() {
		return trailingslashit( PAGECORE_DIR . 'modules/site-styles/styles' );
	}

	/**
	 * Public URL for this plugin's own styles.
	 *
	 * @return string
	 */
	public static function url() {
		return trailingslashit( PAGECORE_URL . 'modules/site-styles/styles' );
	}

	/* ---------------------------------------------------------------------
	 * Sources
	 * ------------------------------------------------------------------ */

	/**
	 * Every place styles are read from.
	 *
	 * @return array id => { dir, url, tier, label }.
	 */
	public static function sources() {
		$sources = array(
			'pagecore' => array(
				'dir'   => self::dir(),
				'url'   => self::url(),
				'tier'  => 'free',
				'label' => __( 'Free', 'pagecore' ),
			),
		);

		/**
		 * Filter the places styles are read from.
		 *
		 * A source is an array of dir, url, tier and label. PageCore Pro adds
		 * one pointing at its own styles folder; nothing else is required of it.
		 *
		 * @param array $sources id => source.
		 */
		$sources = (array) apply_filters( 'pagecore_style_sources', $sources );

		$clean = array();

		foreach ( $sources as $id => $source ) {
			if ( ! is_array( $source ) || empty( $source['dir'] ) || empty( $source['url'] ) ) {
				continue;
			}

			$tier = isset( $source['tier'] ) ? sanitize_key( $source['tier'] ) : 'free';

			$clean[ sanitize_key( $id ) ] = array(
				'dir'   => trailingslashit( (string) $source['dir'] ),
				'url'   => trailingslashit( (string) $source['url'] ),
				'tier'  => 'pro' === $tier ? 'pro' : 'free',
				'label' => isset( $source['label'] ) ? (string) $source['label'] : ucfirst( $tier ),
			);
		}

		return $clean;
	}

	/**
	 * One source.
	 *
	 * @param string $id Source id.
	 * @return array|null
	 */
	public static function source( $id ) {
		$all = self::sources();

		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * The source an entry came from.
	 *
	 * @param array $entry Catalogue entry.
	 * @return array|null
	 */
	public static function source_of( $entry ) {
		if ( ! is_array( $entry ) || empty( $entry['source'] ) ) {
			return null;
		}

		return self::source( (string) $entry['source'] );
	}

	/**
	 * Which tier a style belongs to.
	 *
	 * Read off the entry rather than looked up, so it survives the source being
	 * deactivated - an imported pro style still knows what it is.
	 *
	 * @param array $entry Catalogue entry or imported record.
	 * @return string free|pro
	 */
	public static function tier( $entry ) {
		return ( is_array( $entry ) && isset( $entry['tier'] ) && 'pro' === $entry['tier'] ) ? 'pro' : 'free';
	}

	/**
	 * Is anything registered at this tier?
	 *
	 * @param string $tier free|pro.
	 * @return bool
	 */
	public static function has_tier( $tier ) {
		foreach ( self::sources() as $source ) {
			if ( $source['tier'] === $tier ) {
				return true;
			}
		}

		return false;
	}

	/* ---------------------------------------------------------------------
	 * The catalogue
	 * ------------------------------------------------------------------ */

	/**
	 * Every style on offer, from every source.
	 *
	 * Where two sources offer the same slug the first one wins. Sources are
	 * merged, not stacked: a premium plugin should not be able to quietly
	 * replace a free style with something else of the same name.
	 *
	 * @return array
	 */
	public static function catalogue() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array();

		foreach ( self::sources() as $id => $source ) {
			$file = $source['dir'] . 'index.json';

			if ( ! is_readable( $file ) ) {
				continue;
			}

			$decoded = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			if ( ! isset( $decoded['styles'] ) || ! is_array( $decoded['styles'] ) ) {
				continue;
			}

			foreach ( $decoded['styles'] as $entry ) {
				if ( ! isset( $entry['slug'] ) ) {
					continue;
				}

				$slug = (string) $entry['slug'];

				if ( isset( $cache[ $slug ] ) ) {
					continue;
				}

				$entry['source'] = $id;
				$entry['tier']   = $source['tier'];

				$cache[ $slug ] = $entry;
			}
		}

		/*
		 * Ordered by catalogue number rather than by source, so the grid counts
		 * 001, 002, 003 however many plugins the styles arrived from. Grouping
		 * by source instead would put the numbers out of sequence, which reads
		 * as a fault rather than as a grouping - and the tier filter is already
		 * there for anyone who wants them separated.
		 */
		uasort(
			$cache,
			static function ( $a, $b ) {
				$an = self::number( null, $a );
				$bn = self::number( null, $b );

				if ( $an === $bn ) {
					return strcmp( (string) $a['slug'], (string) $b['slug'] );
				}

				// Unnumbered styles sort last rather than first.
				if ( '' === $an || '' === $bn ) {
					return '' === $an ? 1 : -1;
				}

				// Numeric, or style-10 would sort between style-1 and style-2.
				return (int) $an <=> (int) $bn;
			}
		);

		return $cache;
	}

	/**
	 * One catalogue entry.
	 *
	 * @param string $slug Style slug.
	 * @return array|null
	 */
	public static function entry( $slug ) {
		$all = self::catalogue();

		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * Read a style's tokens from the library.
	 *
	 * @param string $slug Style slug.
	 * @return array|null
	 */
	public static function read( $slug ) {
		$entry  = self::entry( $slug );
		$source = self::source_of( $entry );

		if ( ! $entry || ! $source || ! isset( $entry['file'] ) ) {
			return null;
		}

		// basename() so a crafted index cannot walk out of the styles folder.
		$file = $source['dir'] . 'json/' . basename( (string) $entry['file'] );

		if ( ! is_readable( $file ) ) {
			return null;
		}

		$decoded = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * What a token holds.
	 *
	 * Tokens used to be written as { css_var, value }, with the CSS variable
	 * name spelled out beside the value although it is only ever the slug with
	 * a fixed prefix on the front. They are now written as the value alone,
	 * which is about a third off the size of every style file.
	 *
	 * Both shapes are read here. A site that imported a style before the change
	 * has the old shape stored in its own options, and that style is what its
	 * design currently is - it has to keep working.
	 *
	 * A bare array is a value rather than a wrapper: a duotone is a pair of
	 * colours, and a font size carrying fluid settings still arrives as
	 * { value, fluid }.
	 *
	 * @param mixed $token Token as written.
	 * @return mixed The value, or null if there is not one.
	 */
	public static function token_value( $token ) {
		if ( is_array( $token ) && array_key_exists( 'value', $token ) ) {
			return $token['value'];
		}

		return is_array( $token ) && ! $token ? null : $token;
	}

	/**
	 * Is this background colour dark?
	 *
	 * Read the way contrast is: a colour on which white text reads better than
	 * black is dark. Anything that is not a plain hex colour gives null, so a
	 * value that cannot be read never leads to a warning.
	 *
	 * @param mixed $colour Colour, e.g. "#0F0F10".
	 * @return bool|null
	 */
	public static function is_dark( $colour ) {
		if ( ! is_string( $colour ) || ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim( $colour ), $m ) ) {
			return null;
		}

		$hex = 3 === strlen( $m[1] ) ? preg_replace( '/(.)/', '$1$1', $m[1] ) : $m[1];
		$lum = 0;

		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}

		return $lum < 0.179;
	}

	/**
	 * The catalogue number a style carries.
	 *
	 * Taken from the slug, which is the style's file name. That is deliberately
	 * the style's identity rather than its position in a list: a library that
	 * gains or loses entries must not renumber the rest, or a demo naming
	 * "Style 003" would come to mean something else. A file name is as fixed as
	 * a field inside the file, and unlike a field it cannot disagree with the
	 * copies of itself that used to be kept in the index and in every imported
	 * record.

	 * A number written into a style is still honoured, because styles imported
	 * before this was derived have one stored in the site's own options.
	 *
	 * @param array      $tokens Style token set.
	 * @param array|null $entry  Catalogue entry or imported record, if there is one.
	 * @return string
	 */
	public static function number( $tokens, $entry = null ) {
		if ( is_array( $tokens ) && ! empty( $tokens['number'] ) ) {
			return (string) $tokens['number'];
		}

		if ( is_array( $entry ) && ! empty( $entry['number'] ) ) {
			return (string) $entry['number'];
		}

		$slug = '';

		if ( is_array( $entry ) && ! empty( $entry['slug'] ) ) {
			$slug = (string) $entry['slug'];
		} elseif ( is_array( $tokens ) && ! empty( $tokens['slug'] ) ) {
			$slug = (string) $tokens['slug'];
		}

		return self::number_from_slug( $slug );
	}

	/**
	 * The number inside a slug, padded the way the library shows it.
	 *
	 * style-1 becomes 001. Padding is display only - it is what makes a column
	 * of cards line up and what a demo refers to.
	 *
	 * @param string $slug Style slug.
	 * @return string
	 */
	public static function number_from_slug( $slug ) {
		if ( ! preg_match( '/(\d+)$/', (string) $slug, $match ) ) {
			return '';
		}

		return str_pad( (string) (int) $match[1], 3, '0', STR_PAD_LEFT );
	}

	/**
	 * How a style is labelled: "Style 003".
	 *
	 * @param string $number Catalogue number.
	 * @return string
	 */
	public static function label( $number ) {
		if ( '' === (string) $number ) {
			return '';
		}

		/* translators: %s: style catalogue number, e.g. 003. */
		return sprintf( __( 'Style %s', 'pagecore' ), $number );
	}

	/**
	 * Where thumbnails are served from.
	 *
	 * Thumbnails are the heavy part of a style - around 28 KB against 5 KB for
	 * the style itself - so they are the part kept off the plugin. The styles
	 * ship inside it, which is what makes a premium style premium and what
	 * keeps the Library working when this server cannot be reached: a card that
	 * cannot fetch its picture draws itself from the palette instead, and
	 * importing is unaffected.
	 *
	 * @return string
	 */
	public static function thumb_base() {
		return 'https://pagecore.net/pagecore-content/styles/';
	}

	/**
	 * The thumbnail URL for a style.
	 *
	 * @param array $entry Catalogue entry.
	 * @return string
	 */
	public static function thumb_url( array $entry ) {
		if ( empty( $entry['thumb'] ) ) {
			return '';
		}

		return self::thumb_base() . self::tier( $entry ) . '/' . rawurlencode( basename( (string) $entry['thumb'] ) );
	}

	/**
	 * What a card needs to draw itself without its picture.
	 *
	 * @param array $entry Catalogue entry or imported record.
	 * @return array
	 */
	public static function card( $entry ) {
		return ( is_array( $entry ) && isset( $entry['card'] ) && is_array( $entry['card'] ) ) ? $entry['card'] : array();
	}

	/**
	 * How many premium styles exist, according to the free index.
	 *
	 * A number, not a list. The free plugin says how much more there is
	 * without carrying anything about what it is.
	 *
	 * @return int
	 */
	public static function pro_count() {
		$file = self::dir() . 'index.json';

		if ( ! is_readable( $file ) ) {
			return 0;
		}

		$decoded = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return isset( $decoded['pro_count'] ) ? max( 0, (int) $decoded['pro_count'] ) : 0;
	}

	/**
	 * Where the Upgrade button goes.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		return Pro::upgrade_url();
	}

	/* ---------------------------------------------------------------------
	 * Imported styles
	 * ------------------------------------------------------------------ */

	/**
	 * Everything this site has imported.
	 *
	 * @return array slug => token set.
	 */
	public static function imported() {
		$stored = get_option( self::IMPORTED_OPTION );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Is this style already here?
	 *
	 * @param string $slug Style slug.
	 * @return bool
	 */
	public static function is_imported( $slug ) {
		$imported = self::imported();

		return isset( $imported[ $slug ] );
	}

	/**
	 * Copy a style out of the library and into this site.
	 *
	 * The thumbnail is stored as a finished URL rather than a filename. An
	 * imported style has to keep working after its source is deactivated, and a
	 * filename alone would be unresolvable once the plugin that knew where to
	 * look is gone - My Styles would show the user's live style as a blank box.
	 *
	 * @param string $slug Style slug.
	 * @return array|\WP_Error The imported token set.
	 */
	public static function import( $slug ) {
		$tokens = self::read( $slug );

		if ( ! $tokens ) {
			return new \WP_Error( 'pagecore_style_missing', __( 'That style could not be read from the library.', 'pagecore' ) );
		}

		$entry    = self::entry( $slug );
		$imported = self::imported();

		$imported[ $slug ] = array(
			'slug'      => $slug,
			'name'      => isset( $tokens['name'] ) ? $tokens['name'] : $slug,
			'number'    => self::number( $tokens, $entry ),
			'tier'      => self::tier( $entry ),
			'thumb'     => isset( $entry['thumb'] ) ? $entry['thumb'] : '',
			'thumb_url' => $entry ? self::thumb_url( $entry ) : '',
			'card'      => self::card( $entry ),
			'preview'   => isset( $entry['preview'] ) ? $entry['preview'] : '',
			'imported'  => time(),
			'tokens'    => $tokens,
		);

		update_option( self::IMPORTED_OPTION, $imported, false );

		return $imported[ $slug ];
	}

	/**
	 * The thumbnail for something already imported.
	 *
	 * Asks the catalogue first, so moving the thumbnails reaches styles that
	 * were imported before the move. The URL stored at import time is the
	 * fallback, which is what lets a style outlive its source.
	 *
	 * @param array $style Imported record.
	 * @return string
	 */
	public static function imported_thumb_url( array $style ) {
		$entry = isset( $style['slug'] ) ? self::entry( (string) $style['slug'] ) : null;

		if ( $entry ) {
			return self::thumb_url( $entry );
		}

		return ! empty( $style['thumb_url'] ) ? (string) $style['thumb_url'] : '';
	}

	/**
	 * The preview address for something already imported.
	 *
	 * The same rule as the thumbnail: the catalogue's current answer while the
	 * style is still in it, so a demo that moved or was retired stops being
	 * linked, and the stored copy once the source has gone.
	 *
	 * @param array $style Imported record.
	 * @return string
	 */
	public static function imported_preview_url( array $style ) {
		$entry = isset( $style['slug'] ) ? self::entry( (string) $style['slug'] ) : null;

		if ( $entry ) {
			return isset( $entry['preview'] ) ? (string) $entry['preview'] : '';
		}

		return ! empty( $style['preview'] ) ? (string) $style['preview'] : '';
	}

	/**
	 * Remove an imported style.
	 *
	 * A style that is currently applied is deactivated first, so the site is
	 * never left pointing at something that is no longer here.
	 *
	 * @param string $slug Style slug.
	 * @return void
	 */
	public static function forget( $slug ) {
		$imported = self::imported();
		unset( $imported[ $slug ] );
		update_option( self::IMPORTED_OPTION, $imported, false );

		if ( self::active_slug() === $slug ) {
			delete_option( self::ACTIVE_OPTION );
		}
	}

	/**
	 * A short fingerprint of what a style looks like.
	 *
	 * Two styles with the same colours, fonts and everything else get the same
	 * fingerprint whatever they are called or numbered, so a demo built with a
	 * pro style can still be matched to an identical free copy.
	 *
	 * @param array $tokens Token set, as read() returns it.
	 * @return string 32 hex characters.
	 */
	public static function fingerprint( array $tokens ) {
		unset( $tokens['name'] );

		$sort = static function ( $value ) use ( &$sort ) {
			if ( ! is_array( $value ) ) {
				return $value;
			}

			// Lists keep their order; only named keys are sorted.
			if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
				ksort( $value );
			}

			return array_map( $sort, $value );
		};

		return md5( (string) wp_json_encode( $sort( $tokens ) ) );
	}

	/**
	 * The style in this site's library that a demo's style maps to.
	 *
	 * The same slug first, whatever version of it this site has: a style keeps
	 * its slug when its file is updated (its side padding, say), so a demo built
	 * with an older or newer copy still gets this site's version. Otherwise any
	 * style with the same fingerprint, which is how a free copy of a pro style
	 * is found on a site without PageCore Pro.
	 *
	 * @param string $slug        Slug the style had where it came from.
	 * @param string $fingerprint Its fingerprint().
	 * @return string Slug here, or empty when nothing here matches.
	 */
	public static function find_match( $slug, $fingerprint ) {
		$slug = sanitize_key( (string) $slug );

		if ( $slug && self::entry( $slug ) && self::read( $slug ) ) {
			return $slug;
		}

		if ( ! $fingerprint ) {
			return '';
		}

		foreach ( self::catalogue() as $entry ) {
			$candidate = isset( $entry['slug'] ) ? (string) $entry['slug'] : '';
			$tokens    = $candidate ? self::read( $candidate ) : null;

			if ( $tokens && self::fingerprint( $tokens ) === $fingerprint ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * The slug currently applied.
	 *
	 * @return string
	 */
	public static function active_slug() {
		return (string) get_option( self::ACTIVE_OPTION, '' );
	}

	/**
	 * The token set currently applied, if any.
	 *
	 * @return array|null
	 */
	public static function active_tokens() {
		$slug = self::active_slug();

		if ( '' === $slug ) {
			return null;
		}

		$imported = self::imported();

		return isset( $imported[ $slug ]['tokens'] ) ? $imported[ $slug ]['tokens'] : null;
	}
}
