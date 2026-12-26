<?php
/**
 * The demo's look, from the Style Library.
 *
 * A demo site gets its colours, fonts and spacing from a style in PageCore's
 * Style Library, not from its Styles record. So the import does not copy that
 * look across; it finds the same style in this site's own library, adds it to
 * My Styles and makes it the site's style - exactly what someone would do by
 * hand on the Style Library screen. A site without PageCore Pro still gets a
 * pro-built demo's look when the free library holds an identical copy.
 *
 * What the site had before is kept, so removing the demo puts it back.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Applies a demo's Style Library style, and undoes it.
 */
class Import_Site_Style {

	/**
	 * Which style from this site's library a demo's style maps to.
	 *
	 * @param array $style The manifest's siteStyle: slug, name, fingerprint.
	 * @return array Keys: name, slug (here, empty when unavailable), reason
	 *               (empty, "none", "off" or "unavailable").
	 */
	public static function resolve( $style ) {
		$style = is_array( $style ) ? $style : array();
		$name  = isset( $style['name'] ) ? sanitize_text_field( (string) $style['name'] ) : '';

		if ( empty( $style['slug'] ) ) {
			return array(
				'name'   => $name,
				'slug'   => '',
				'reason' => 'none',
			);
		}

		// Switched off on Settings: the site owner does not want styles.
		if ( ! pagecore()->modules()->is_switched_on( 'site-styles' ) || ! class_exists( __NAMESPACE__ . '\\Style_Library' ) ) {
			return array(
				'name'   => $name,
				'slug'   => '',
				'reason' => 'off',
			);
		}

		$fingerprint = isset( $style['fingerprint'] ) && preg_match( '/^[a-f0-9]{32}$/', (string) $style['fingerprint'] ) ? (string) $style['fingerprint'] : '';
		$slug        = Style_Library::find_match( (string) $style['slug'], $fingerprint );

		return array(
			'name'   => $name,
			'slug'   => $slug,
			'reason' => $slug ? '' : 'unavailable',
		);
	}

	/**
	 * Add the demo's style to My Styles and make it the site's style.
	 *
	 * Never fails the import: the content is in, and a style that cannot be
	 * applied is reported on the last screen rather than stopping anything.
	 *
	 * @param Import_Run $run Run.
	 * @return void
	 */
	public static function apply( Import_Run $run ) {
		$match = self::resolve( $run->get( 'siteStyle', array() ) );

		$result = array(
			'name'    => $match['name'],
			'applied' => false,
			'reason'  => $match['reason'],
		);

		if ( ! $match['slug'] ) {
			if ( 'unavailable' === $match['reason'] ) {
				$run->log(
					sprintf(
						/* translators: %s: style name. */
						__( 'This demo uses the "%s" style, which is not in this site\'s Style Library, so the theme\'s own style stays.', 'pagecore' ),
						$match['name']
					)
				);
			}

			$run->set( 'siteStyleResult', $result );

			return;
		}

		// Kept once, from before the first attempt, so a retried stage cannot
		// record the demo's own style as "what was there before". Stored at
		// once, before the style and its fonts are fetched: a request that died
		// during the download would otherwise lose it.
		if ( null === $run->get( 'siteStyleBefore' ) ) {
			$run->set(
				'siteStyleBefore',
				array(
					'active'   => get_option( Style_Library::ACTIVE_OPTION, null ),
					'imported' => get_option( Style_Library::IMPORTED_OPTION, null ),
				)
			);

			$run->save();
		}

		$imported = Style_Library::is_imported( $match['slug'] )
			? Style_Library::imported()[ $match['slug'] ]
			: Style_Library::import( $match['slug'] );

		if ( is_wp_error( $imported ) ) {
			$result['reason'] = 'unavailable';
			$run->log( $imported->get_error_message() );
			$run->set( 'siteStyleResult', $result );

			return;
		}

		// The style's fonts, downloaded to this site the same way the Style
		// Library's own Import button does.
		Style_Fonts::install( (array) $imported['tokens'] );

		update_option( Style_Library::ACTIVE_OPTION, $match['slug'], false );
		Style_Applier::flush();

		$result['name']    = isset( $imported['name'] ) ? (string) $imported['name'] : $match['name'];
		$result['applied'] = true;
		$result['reason']  = '';

		$run->log(
			sprintf(
				/* translators: %s: style name. */
				__( 'Applied the "%s" style from the Style Library.', 'pagecore' ),
				$result['name']
			)
		);

		$run->set( 'siteStyleResult', $result );
	}

	/**
	 * Put back the style the site had before this run.
	 *
	 * @param Import_Run $run Run.
	 * @return void
	 */
	public static function restore( Import_Run $run ) {
		self::put_back( $run->get( 'siteStyleBefore' ) );
	}

	/**
	 * Put back a saved Style Library state.
	 *
	 * @param array|null $before Keys: active, imported. Null means nothing
	 *                           was changed, so nothing is restored.
	 * @return void
	 */
	public static function put_back( $before ) {
		if ( ! is_array( $before ) || ! class_exists( __NAMESPACE__ . '\\Style_Library' ) ) {
			return;
		}

		foreach ( array(
			Style_Library::ACTIVE_OPTION   => 'active',
			Style_Library::IMPORTED_OPTION => 'imported',
		) as $option => $key ) {
			// null means the option did not exist before the import.
			if ( ! array_key_exists( $key, $before ) || null === $before[ $key ] ) {
				delete_option( $option );
			} else {
				update_option( $option, $before[ $key ], false );
			}
		}

		Style_Applier::flush();
	}
}
