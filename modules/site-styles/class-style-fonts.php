<?php
/**
 * The font files a style needs, and keeping track of who uses them.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads the fonts a style names and serves them to theme.json.
 *
 * Naming a font family in theme.json changes nothing on its own: the browser
 * falls back to whatever happens to be installed, and the site looks nothing
 * like the thumbnail. The files have to arrive too.
 *
 * They are fetched once, into uploads, and shared. Two styles that both use
 * Inter download it once and both point at the same copy, which is also why
 * deleting a font asks how many styles still want it.
 */
class Style_Fonts {

	/** Where the font files this module fetched are recorded. */
	const REGISTRY_OPTION = 'pagecore_site_styles_fonts';

	/** Largest font file that will be downloaded, in bytes. */
	const MAX_FONT_BYTES = 10485760;

	/**
	 * Base URL the font files are fetched from.
	 *
	 * Bundled styles name their faces relative to this.
	 *
	 * @return string
	 */
	public static function source_url() {
		return 'https://pagecore.net/pagecore-content/fonts/';
	}

	/**
	 * Where fetched fonts are kept.
	 *
	 * @return array {
	 *     @type string $dir Absolute path.
	 *     @type string $url Public URL.
	 * }
	 */
	public static function storage() {
		$uploads = wp_upload_dir();

		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . 'pagecore-styles/fonts/',
			'url' => trailingslashit( $uploads['baseurl'] ) . 'pagecore-styles/fonts/',
		);
	}

	/**
	 * What has been fetched, as slug => file list.
	 *
	 * @return array
	 */
	public static function registry() {
		$stored = get_option( self::REGISTRY_OPTION );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Fetch the font files a style names.
	 *
	 * A face that cannot be downloaded is skipped rather than failing the
	 * import: a style with one missing weight is still worth having, and the
	 * Fonts tab will show what arrived.
	 *
	 * @param array $tokens Style token set.
	 * @return array {
	 *     @type int   $fetched Files downloaded.
	 *     @type int   $skipped Files already present.
	 *     @type array $failed  Sources that could not be fetched.
	 * }
	 */
	public static function install( array $tokens ) {
		$faces   = isset( $tokens['fonts'] ) && is_array( $tokens['fonts'] ) ? $tokens['fonts'] : array();
		$storage = self::storage();
		$registry = self::registry();

		$result = array(
			'fetched' => 0,
			'skipped' => 0,
			'failed'  => array(),
		);

		if ( ! $faces ) {
			return $result;
		}

		if ( ! wp_mkdir_p( $storage['dir'] ) ) {
			$result['failed'][] = $storage['dir'];

			return $result;
		}

		foreach ( $faces as $family ) {
			$slug = isset( $family['slug'] ) ? sanitize_key( $family['slug'] ) : '';

			if ( '' === $slug || empty( $family['faces'] ) || ! is_array( $family['faces'] ) ) {
				continue;
			}

			$files = isset( $registry[ $slug ]['files'] ) && is_array( $registry[ $slug ]['files'] )
				? $registry[ $slug ]['files']
				: array();

			foreach ( $family['faces'] as $face ) {
				if ( empty( $face['src'] ) ) {
					continue;
				}

				// basename per segment: a src is "slug/file.woff2" and must not
				// be able to write outside the fonts folder.
				$relative = self::safe_relative( (string) $face['src'] );

				if ( '' === $relative ) {
					continue;
				}

				$target = $storage['dir'] . $relative;

				if ( file_exists( $target ) ) {
					++$result['skipped'];
					$files[ $relative ] = self::face_record( $face, $relative );
					continue;
				}

				if ( self::download( self::source_url() . $relative, $target ) ) {
					++$result['fetched'];
					$files[ $relative ] = self::face_record( $face, $relative );
				} else {
					$result['failed'][] = $relative;
				}
			}

			$registry[ $slug ] = array(
				'slug'       => $slug,
				'name'       => isset( $family['name'] ) ? (string) $family['name'] : $slug,
				'fontFamily' => isset( $family['fontFamily'] ) ? (string) $family['fontFamily'] : '',
				'files'      => $files,
			);
		}

		update_option( self::REGISTRY_OPTION, $registry, false );

		return $result;
	}

	/**
	 * One face, as the registry stores it.
	 *
	 * @param array  $face     Face from the style.
	 * @param string $relative Path within the fonts folder.
	 * @return array
	 */
	private static function face_record( array $face, $relative ) {
		return array(
			'src'        => $relative,
			'fontWeight' => isset( $face['fontWeight'] ) ? (string) $face['fontWeight'] : '400',
			'fontStyle'  => isset( $face['fontStyle'] ) ? (string) $face['fontStyle'] : 'normal',
		);
	}

	/**
	 * Keep a source path inside the fonts folder.
	 *
	 * @param string $src Declared source.
	 * @return string
	 */
	private static function safe_relative( $src ) {
		$parts = array_filter( array_map( 'basename', explode( '/', str_replace( '\\', '/', $src ) ) ) );

		if ( count( $parts ) < 2 ) {
			return '';
		}

		$file = array_pop( $parts );
		$slug = sanitize_key( array_pop( $parts ) );

		if ( '' === $slug || ! preg_match( '/\.(woff2|woff|ttf|otf)$/i', $file ) ) {
			return '';
		}

		return $slug . '/' . sanitize_file_name( $file );
	}

	/**
	 * Fetch one file.
	 *
	 * Through the plugin's own HTTP client, like every other request it makes:
	 * only to a configured host, with the plain PageCore user agent rather
	 * than WordPress's default one that names this site, and with a size
	 * ceiling, so a reply with no end cannot fill the disk.
	 *
	 * @param string $url    Source.
	 * @param string $target Destination path.
	 * @return bool
	 */
	private static function download( $url, $target ) {
		if ( ! wp_mkdir_p( dirname( $target ) ) ) {
			return false;
		}

		$result = pagecore()->http()->download_to_file( $url, $target, self::MAX_FONT_BYTES );

		if ( is_wp_error( $result ) ) {
			Logger::warning(
				'A style font could not be downloaded.',
				array(
					'url'   => $url,
					'error' => $result->get_error_message(),
				),
				'site-styles'
			);

			return false;
		}

		return true;
	}

	/**
	 * Font families for theme.json, pointing at whatever was fetched.
	 *
	 * A family with no files still ships its declaration, so the style's
	 * intended stack is used and the browser falls back sensibly rather than
	 * dropping to the theme's font.
	 *
	 * @param array $tokens Style token set.
	 * @return array
	 */
	public static function font_families( array $tokens ) {
		$declared = isset( $tokens['fontFamilies'] ) && is_array( $tokens['fontFamilies'] ) ? $tokens['fontFamilies'] : array();

		if ( ! $declared ) {
			return array();
		}

		$registry = self::registry();
		$storage  = self::storage();
		$out      = array();

		foreach ( $declared as $slug => $token ) {
			$stack = Style_Library::token_value( $token );

			if ( empty( $stack ) || ! is_string( $stack ) ) {
				continue;
			}

			$family = array(
				'slug'       => (string) $slug,
				'name'       => isset( $registry[ $slug ]['name'] ) ? $registry[ $slug ]['name'] : ucwords( str_replace( '-', ' ', (string) $slug ) ),
				'fontFamily' => $stack,
			);

			if ( ! empty( $registry[ $slug ]['files'] ) ) {
				$faces = array();

				foreach ( $registry[ $slug ]['files'] as $relative => $face ) {
					if ( ! file_exists( $storage['dir'] . $relative ) ) {
						continue;
					}

					$faces[] = array(
						'fontFamily' => $stack,
						'fontWeight' => isset( $face['fontWeight'] ) ? $face['fontWeight'] : '400',
						'fontStyle'  => isset( $face['fontStyle'] ) ? $face['fontStyle'] : 'normal',
						'src'        => array( $storage['url'] . $relative ),
					);
				}

				if ( $faces ) {
					$family['fontFace'] = $faces;
				}
			}

			$out[] = $family;
		}

		return $out;
	}

	/**
	 * @font-face rules so the admin can show each font in its own face.
	 *
	 * Without these the Fonts tab is a list of names set in the admin's own
	 * font, which tells you nothing about what you are about to delete. The
	 * files are already downloaded, so showing them costs one stylesheet.
	 *
	 * Only the upright faces are declared. An italic-only face would be picked
	 * for the specimen on some platforms and misrepresent the font.
	 *
	 * @return string
	 */
	public static function preview_css() {
		$storage = self::storage();
		$css     = '';

		foreach ( self::registry() as $slug => $font ) {
			foreach ( (array) $font['files'] as $relative => $face ) {
				if ( 'normal' !== ( isset( $face['fontStyle'] ) ? $face['fontStyle'] : 'normal' ) ) {
					continue;
				}

				if ( ! file_exists( $storage['dir'] . $relative ) ) {
					continue;
				}

				$css .= sprintf(
					"@font-face{font-family:'%s';font-style:normal;font-weight:%s;font-display:swap;src:url('%s');}\n",
					esc_attr( self::preview_family( $slug ) ),
					esc_attr( isset( $face['fontWeight'] ) ? $face['fontWeight'] : '400' ),
					esc_url( $storage['url'] . $relative )
				);
			}
		}

		return $css;
	}

	/**
	 * The family name the admin preview uses.
	 *
	 * Its own name, not the font's real one, so a specimen can never be served
	 * by a same-named font that happens to be installed on the viewer's machine
	 * - which would show the wrong thing and look convincing.
	 *
	 * @param string $slug Font slug.
	 * @return string
	 */
	public static function preview_family( $slug ) {
		return 'pcsf-' . $slug;
	}

	/**
	 * Which imported styles still want a font.
	 *
	 * @param string $slug Font slug.
	 * @return array Style names.
	 */
	public static function used_by( $slug ) {
		$names = array();

		foreach ( Style_Library::imported() as $style ) {
			$families = isset( $style['tokens']['fontFamilies'] ) ? $style['tokens']['fontFamilies'] : array();

			if ( is_array( $families ) && isset( $families[ $slug ] ) ) {
				$names[] = isset( $style['name'] ) ? $style['name'] : $style['slug'];
			}
		}

		return $names;
	}

	/**
	 * Delete a font's files and forget it.
	 *
	 * A font is forgotten only once its files are gone. A file the server
	 * would not delete stays listed under the font, so deleting it again
	 * tries that file again rather than leaving it where nothing points to it.
	 *
	 * @param string $slug Font slug.
	 * @return array|null Keys: removed (files deleted), left (files the server
	 *                    would not delete). Null when no such font is installed.
	 */
	public static function remove( $slug ) {
		$registry = self::registry();

		if ( ! isset( $registry[ $slug ] ) ) {
			return null;
		}

		$storage = self::storage();
		$removed = 0;
		$left    = array();

		foreach ( (array) $registry[ $slug ]['files'] as $relative => $file ) {
			// Only ever a file inside the fonts folder, whatever the stored
			// list says.
			if ( 0 !== validate_file( (string) $relative ) ) {
				continue;
			}

			$path = $storage['dir'] . $relative;

			if ( ! file_exists( $path ) ) {
				continue;
			}

			wp_delete_file( $path );

			if ( file_exists( $path ) ) {
				$left[ $relative ] = $file;
			} else {
				++$removed;
			}
		}

		if ( $left ) {
			$registry[ $slug ]['files'] = $left;
			update_option( self::REGISTRY_OPTION, $registry, false );

			return array(
				'removed' => $removed,
				'left'    => count( $left ),
			);
		}

		$folder = $storage['dir'] . sanitize_key( $slug );
		$fs     = pagecore()->filesystem()->fs();

		// Only once it is empty: a folder still holding a file another font
		// shares is left alone.
		if ( is_dir( $folder ) && ! is_wp_error( $fs ) && ! glob( trailingslashit( $folder ) . '*' ) ) {
			$fs->rmdir( $folder );
		}

		unset( $registry[ $slug ] );
		update_option( self::REGISTRY_OPTION, $registry, false );

		// With the last font gone, the two folders that held them go as well.
		// A style that brings a font in makes them again.
		if ( ! $registry && ! is_wp_error( $fs ) ) {
			$fonts = untrailingslashit( $storage['dir'] );

			foreach ( array( $fonts, dirname( $fonts ) ) as $empty ) {
				if ( is_dir( $empty ) && ! glob( trailingslashit( $empty ) . '*' ) ) {
					$fs->rmdir( $empty );
				}
			}
		}

		return array(
			'removed' => $removed,
			'left'    => 0,
		);
	}
}
