<?php
/**
 * Global styles hygiene.
 *
 * The Styles panel is stored as one JSON document, and WordPress writes the
 * preset arrays inside it — the colour palette, the font families, the spacing
 * scale — as plain lists:
 *
 *     "palette": [ { "slug": "base", "color": "#fff", "name": "Base" } ]
 *
 * Internally WordPress then keys those lists by origin (default, theme,
 * custom). Some plugins save that internal shape back to the post, which leaves
 * the document holding both at once: a few entries at numeric keys and the rest
 * under "custom". WordPress decides which shape it is looking at by testing for
 * key 0, so a mixed document is read as though the string key were itself a
 * preset. From there the Styles panel, and anything else reading the document,
 * warns about missing slugs on something that was never a preset at all.
 *
 * A demo is copied from a site PageCore does not control, onto a site it does
 * not control either, so what goes in is normalised rather than trusted: every
 * preset is read as one flat list, entries that could not be a preset are
 * dropped, and each surviving entry is given the slug and name that everything
 * downstream reads.
 *
 * The list is then saved under "custom", never at numeric keys. WordPress
 * reads both, but the filter it runs when the record is saved by someone who
 * may not post unfiltered HTML (a site administrator on a network) keeps only
 * the lists that are keyed by origin, and would drop a demo's presets.
 *
 * Nothing in a styles document has any use for HTML, so every value that
 * could be read as a tag is dropped before the document is saved.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a global styles document and puts it into the shape WordPress writes.
 */
class Global_Styles {

	/**
	 * Keys WordPress uses when it groups presets by where they came from.
	 */
	const ORIGINS = array( 'default', 'blocks', 'theme', 'custom' );

	/**
	 * Preset lists inside a settings node, as path segments.
	 */
	const PRESET_PATHS = array(
		array( 'color', 'palette' ),
		array( 'color', 'gradients' ),
		array( 'color', 'duotone' ),
		array( 'typography', 'fontFamilies' ),
		array( 'typography', 'fontSizes' ),
		array( 'spacing', 'spacingSizes' ),
	);

	/**
	 * Check and normalise a global styles document.
	 *
	 * @param string $content The post content, as JSON.
	 * @return string The document, or an empty string when it is not one.
	 */
	public static function normalize( $content ) {
		$decoded = json_decode( (string) $content, true );

		if ( ! is_array( $decoded ) ) {
			return '';
		}

		$decoded = self::without_markup( $decoded );

		if ( isset( $decoded['settings'] ) && is_array( $decoded['settings'] ) ) {
			$decoded['settings'] = self::normalize_settings( $decoded['settings'] );

			// Blocks carry their own settings, with the same presets in them.
			if ( isset( $decoded['settings']['blocks'] ) && is_array( $decoded['settings']['blocks'] ) ) {
				foreach ( $decoded['settings']['blocks'] as $block => $settings ) {
					if ( is_array( $settings ) ) {
						$decoded['settings']['blocks'][ $block ] = self::normalize_settings( $settings );
					}
				}
			}
		}

		// Encoded the way WordPress encodes this record, so that no "<", ">"
		// or "&" is stored as itself.
		$encoded = wp_json_encode( $decoded, JSON_HEX_TAG | JSON_HEX_AMP );

		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * Drop everything in a document that could be read as HTML.
	 *
	 * A styles document holds CSS values, names and slugs, and none of them
	 * needs a "<". Whatever carries one is removed, so nothing a demo sent can
	 * open or close a tag, wherever the value is later printed.
	 *
	 * Custom CSS is the one exception, because CSS has a use for "<" (a media
	 * query such as "width < 600px"). It stays unless it could end the style
	 * element it is printed in.
	 *
	 * @param array $node Document, or any part of it.
	 * @return array
	 */
	private static function without_markup( array $node ) {
		foreach ( $node as $key => $value ) {
			if ( is_string( $key ) && false !== strpos( $key, '<' ) ) {
				unset( $node[ $key ] );
			} elseif ( is_array( $value ) ) {
				$node[ $key ] = self::without_markup( $value );
			} elseif ( is_string( $value ) && ! ( 'css' === $key ? self::is_safe_css( $value ) : false === strpos( $value, '<' ) ) ) {
				unset( $node[ $key ] );
			}
		}

		return $node;
	}

	/**
	 * Whether custom CSS can be printed without ending its style element.
	 *
	 * The rule WordPress applies in the Styles panel, which a demo's document
	 * does not pass through. See
	 * WP_REST_Global_Styles_Controller::validate_custom_css().
	 *
	 * @param string $css Custom CSS.
	 * @return bool
	 */
	private static function is_safe_css( $css ) {
		if ( false !== stripos( $css, '</style' ) ) {
			return false;
		}

		// The same closing tag cut short at the very end, which the styles
		// printed after this one could complete.
		$last = strrpos( $css, '<' );

		return false === $last || 0 !== stripos( '</style', substr( $css, $last ) );
	}

	/**
	 * Normalise every preset list in one settings node.
	 *
	 * @param array $settings Settings node.
	 * @return array
	 */
	private static function normalize_settings( $settings ) {
		foreach ( self::PRESET_PATHS as $path ) {
			list( $group, $key ) = $path;

			if ( ! isset( $settings[ $group ][ $key ] ) || ! is_array( $settings[ $group ][ $key ] ) ) {
				continue;
			}

			$presets = self::flatten( $settings[ $group ][ $key ] );

			// A preset list that nothing survived would be read as an opt out of
			// the theme's own presets, so it is removed rather than left empty.
			if ( ! $presets ) {
				unset( $settings[ $group ][ $key ] );

				if ( ! $settings[ $group ] ) {
					unset( $settings[ $group ] );
				}

				continue;
			}

			$settings[ $group ][ $key ] = array( 'custom' => $presets );
		}

		return $settings;
	}

	/**
	 * Turn one preset list into a flat list of usable presets.
	 *
	 * Entries written directly in the list come first, then anything found under
	 * an origin key, because the document's own entries are the ones the demo
	 * meant. The first entry to claim a slug keeps it.
	 *
	 * @param array $presets Preset list, in any of the shapes described above.
	 * @return array[] A list, renumbered from zero.
	 */
	private static function flatten( $presets ) {
		$flat = array();

		foreach ( $presets as $key => $value ) {
			if ( is_int( $key ) ) {
				$flat[] = $value;
			}
		}

		foreach ( self::ORIGINS as $origin ) {
			if ( ! isset( $presets[ $origin ] ) || ! is_array( $presets[ $origin ] ) ) {
				continue;
			}

			foreach ( $presets[ $origin ] as $value ) {
				$flat[] = $value;
			}
		}

		$clean = array();
		$slugs = array();

		foreach ( $flat as $preset ) {
			$preset = self::normalize_preset( $preset );

			if ( ! $preset || isset( $slugs[ $preset['slug'] ] ) ) {
				continue;
			}

			$slugs[ $preset['slug'] ] = true;

			$clean[] = $preset;
		}

		return $clean;
	}

	/**
	 * Check and complete one preset.
	 *
	 * Every preset is addressed by slug, and the editor lists it by name, so an
	 * entry missing either is completed from the other rather than dropped. An
	 * entry with neither cannot be either addressed or shown, and is dropped.
	 *
	 * @param mixed $preset One entry from a preset list.
	 * @return array|null
	 */
	private static function normalize_preset( $preset ) {
		if ( ! is_array( $preset ) || ! $preset ) {
			return null;
		}

		$slug = isset( $preset['slug'] ) && is_scalar( $preset['slug'] ) ? (string) $preset['slug'] : '';
		$name = isset( $preset['name'] ) && is_scalar( $preset['name'] ) ? (string) $preset['name'] : '';

		if ( '' === $slug && '' === $name ) {
			return null;
		}

		if ( '' === $slug ) {
			$slug = sanitize_title( $name );
		}

		if ( '' === $slug ) {
			return null;
		}

		if ( '' === $name ) {
			$name = ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
		}

		$preset['slug'] = $slug;
		$preset['name'] = $name;

		return $preset;
	}
}
