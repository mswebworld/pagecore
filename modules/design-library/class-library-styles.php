<?php
/**
 * The stylesheet pattern previews are drawn against.
 *
 * A preview rendered with the current site's styles shows the pattern as it
 * would look after somebody has been editing this site for a month: their
 * palette, their fonts, their spacing. That is not what the library is for.
 * The library shows what a pattern is, so every preview is drawn against the
 * PageCore theme's own defaults, and two sites browsing the same library see
 * the same thing.
 *
 * Deliberately the theme's defaults rather than its global styles: a site that
 * has customised the theme has those changes stored as user data, and merging
 * them back in would defeat the point.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the CSS the preview iframe is given.
 */
class Library_Styles {

	/**
	 * Transient holding the generated stylesheet.
	 */
	const CACHE_KEY = 'pagecore_library_preview_css';

	/**
	 * How long the generated stylesheet is kept.
	 */
	const CACHE_LIFE = DAY_IN_SECONDS;

	/**
	 * The stylesheet, generating it when it is not already cached.
	 *
	 * Parsing a theme.json and walking it into CSS is not free, and the answer
	 * only changes when the theme or the site's PageCore style does, so it is
	 * cached against both.
	 *
	 * @return string CSS, or empty when the theme cannot be read.
	 */
	public function get() {
		$cached = get_transient( self::CACHE_KEY );

		if ( is_array( $cached ) && isset( $cached['css'], $cached['version'] ) ) {
			if ( $cached['version'] === $this->theme_version() ) {
				return (string) $cached['css'];
			}
		}

		$css = $this->build();

		set_transient(
			self::CACHE_KEY,
			array(
				'css'     => $css,
				'version' => $this->theme_version(),
			),
			self::CACHE_LIFE
		);

		return $css;
	}

	/**
	 * Throw away the cached stylesheet.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * The theme's own palette, which is what previews are drawn in.
	 *
	 * The swatches for the colour schemes show these, so a swatch and the
	 * previews it recolours agree.
	 *
	 * @return array Slug => colour.
	 */
	public function palette() {
		$data = class_exists( 'WP_Theme_JSON' ) ? $this->theme_data() : null;

		if ( ! $data ) {
			return array();
		}

		$settings = $data->get_settings();
		$palette  = array();

		foreach ( (array) ( $settings['color']['palette']['theme'] ?? array() ) as $color ) {
			if ( ! empty( $color['slug'] ) && ! empty( $color['color'] ) ) {
				$palette[ sanitize_key( $color['slug'] ) ] = sanitize_text_field( $color['color'] );
			}
		}

		return $palette;
	}

	/**
	 * Generate the stylesheet.
	 *
	 * @return string
	 */
	private function build() {
		if ( ! class_exists( 'WP_Theme_JSON' ) ) {
			return '';
		}

		$data = $this->theme_data();

		if ( ! $data ) {
			return '';
		}

		$css = $data->get_stylesheet( array( 'variables', 'presets', 'styles' ) );

		return is_string( $css ) ? $css : '';
	}

	/**
	 * The theme's own theme.json, merged onto WordPress's defaults.
	 *
	 * When the PageCore theme is the active one the resolver already holds
	 * exactly this, asked for without the user layer. When it is not active,
	 * and the plugin may well be running beside another theme, its theme.json
	 * is read from disk instead.
	 *
	 * @return \WP_Theme_JSON|null
	 */
	private function theme_data() {
		if ( get_stylesheet() === PAGECORE_THEME_SLUG || get_template() === PAGECORE_THEME_SLUG ) {
			// 'theme' is core plus the theme, and stops short of the user's own
			// changes, which is the layer we do not want.
			return \WP_Theme_JSON_Resolver::get_merged_data( 'theme' );
		}

		$decoded = $this->read_theme_json();

		if ( ! $decoded ) {
			return null;
		}

		$data = \WP_Theme_JSON_Resolver::get_core_data();
		$data->merge( new \WP_Theme_JSON( $decoded, 'theme' ) );

		return $data;
	}

	/**
	 * Read the PageCore theme's theme.json off disk.
	 *
	 * @return array|null
	 */
	private function read_theme_json() {
		$theme = wp_get_theme( PAGECORE_THEME_SLUG );

		if ( ! $theme->exists() ) {
			return null;
		}

		$file = $theme->get_stylesheet_directory() . '/theme.json';

		if ( ! is_readable( $file ) ) {
			return null;
		}

		$decoded = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( ! is_array( $decoded ) ) {
			Logger::warning(
				'The PageCore theme.json could not be read as JSON.',
				array( 'file' => $file ),
				'design-library'
			);

			return null;
		}

		// Handed over as it is: WP_Theme_JSON brings an older theme.json up to
		// the shape this WordPress expects when it is built from one.
		return $decoded;
	}

	/**
	 * What the cached stylesheet was generated from.
	 *
	 * @return string Theme version, whether it is the active theme, and a
	 *                fingerprint of the active Style Library style.
	 */
	private function theme_version() {
		$theme  = wp_get_theme( PAGECORE_THEME_SLUG );
		$active = ( get_stylesheet() === PAGECORE_THEME_SLUG ) ? 'active' : 'other';
		// The active Style Library style is merged into the theme layer (Style_Applier::inject()), so the CSS is made from it too.
		$style = class_exists( Style_Library::class ) ? md5( (string) wp_json_encode( Style_Library::active_tokens() ) ) : '';

		return ( $theme->exists() ? (string) $theme->get( 'Version' ) : 'none' )
			. ':' . $active . ':' . PAGECORE_VERSION . ':' . $style;
	}
}
