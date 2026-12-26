<?php
/**
 * Turning a style's tokens into what WordPress actually paints.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the active style by feeding it into the theme layer.
 *
 * WordPress stacks styles in three layers and the top one wins: the theme's own
 * theme.json at the bottom, then the theme layer that a plugin may add to, then
 * the record the Site Editor saves. A style is injected into the middle layer,
 * which means two useful things.
 *
 * It replaces the theme's palette rather than sitting beside it, so the colour
 * picker shows one set of swatches instead of a THEME group and a CUSTOM group
 * holding the same slugs at different values.
 *
 * And it is computed on every load from an option rather than written into the
 * database, so removing the option is a complete reset. There is no saved copy
 * to go stale, and a site that has switched styles five times resets exactly as
 * cleanly as one that has switched once.
 *
 * The layer above still wins, though, which is the one thing to watch: anything
 * somebody changed in the Site Editor outranks the style and will make a switch
 * look like it did nothing. Clear_user_overrides() is how that is dealt with,
 * and it is offered as a choice rather than done silently.
 */
class Style_Applier {

	/**
	 * The angle every gradient in the system is drawn at.
	 */
	private const GRADIENT_ANGLE = '135deg';

	/**
	 * The two ends of the radius scale, which are not design decisions.
	 *
	 * Zero is zero and "full" is round, in every style there will ever be, so
	 * they live here rather than being repeated in every style file.
	 */
	private const RADIUS_CONSTANTS = array(
		'pc-0'    => '0',
		'pc-full' => '1000px',
	);

	/**
	 * Colours that follow from the palette rather than being chosen per style.
	 *
	 * Written as theme.json rules so they can be merged underneath whatever a
	 * style says, which means a style that one day wants a different link colour
	 * just says so and wins.
	 *
	 * @return array
	 */
	private static function colour_rules() {
		return array(
			'color'    => array(
				'background' => 'var:preset|color|pc-background',
				'text'       => 'var:preset|color|pc-text',
			),
			'elements' => array(
				'button' => array(
					'color' => array(
						'background' => 'var:preset|color|pc-accent',
						'text'       => 'var:preset|color|pc-accent-text',
					),
				),
				'link'   => array(
					'color' => array(
						'text' => 'var:preset|color|pc-link',
					),
				),
			),
		);
	}

	/**
	 * Gradients, as slug => { name, from token, to token }.
	 *
	 * These are the theme's own four, written as the tokens they are built
	 * from rather than as colours. A style declares a palette; these follow
	 * from it, so there is nothing for a style file to carry and nothing that
	 * can drift out of step with the palette beside it.
	 *
	 * The tokens cannot be recovered from the theme's colours, which is why
	 * they are written down here: pc-background and pc-accent-text are both
	 * white in the theme, and pc-headings and pc-link are both the same dark.
	 * Reading the rule off the values would be a coin toss that only shows up
	 * as a wrong gradient once a style sets them to different colours.
	 */
	private const GRADIENT_RULES = array(
		'pc-accent-diagonal'       => array( 'Dark Accent', 'pc-accent', 'pc-accent-dark' ),
		'pc-section-diagonal'      => array( 'Section', 'pc-background', 'pc-section' ),
		'pc-accent-light-diagonal' => array( 'Accent Light', 'pc-accent-text', 'pc-accent-light' ),
		'pc-contrast-diagonal'     => array( 'Contrast', 'pc-background', 'pc-headings' ),
	);

	/**
	 * Photo fades, as slug => { name, gradient }.
	 *
	 * Shades laid over a cover photo so its text stays readable on it, carried
	 * by every style so a hero keeps its fade whichever style the site switches
	 * to. The dark two are black at different strengths, not palette colours,
	 * because a palette colour turns light on a dark style while the text on
	 * the photo stays white. The light one is the section colour, for text in
	 * the heading colour: those two switch together on a dark style.
	 */
	private const PHOTO_FADES = array(
		'pc-photo-fade-bottom' => array( 'Photo Fade Bottom', 'linear-gradient(0deg,rgba(0,0,0,0.85) 0%,rgba(0,0,0,0.6) 50%,rgba(0,0,0,0.3) 100%)' ),
		'pc-photo-fade-left'   => array( 'Photo Fade Left', 'linear-gradient(90deg,rgba(0,0,0,0.85) 0%,rgba(0,0,0,0.6) 50%,rgba(0,0,0,0.25) 100%)' ),
		'pc-section-fade-left' => array( 'Section Fade Left', 'linear-gradient(272deg,color-mix(in srgb,var(--wp--preset--color--pc-section) 0%,transparent) 0%,var(--wp--preset--color--pc-section) 61%)' ),
	);

	/**
	 * Duotones, as slug => { name, shadow token, highlight token }.
	 *
	 * Same idea, and the same reason for spelling the tokens out. Several are
	 * deliberate reversals of each other, which is why a pair that resolves to
	 * one colour twice is dropped rather than emitted - it would render as a
	 * flat block over the image instead of a duotone.
	 */
	private const DUOTONE_RULES = array(
		'pc-mono-light'          => array( 'White Light', 'pc-accent-text', 'pc-border' ),
		'pc-mono-dark'           => array( 'White', 'pc-background', 'pc-headings' ),
		'pc-mono-dark-alt'       => array( 'Dark', 'pc-headings', 'pc-background' ),
		'pc-accent-duo'          => array( 'Accent', 'pc-accent', 'pc-accent-dark' ),
		'pc-accent-duo-alt'      => array( 'Accent Dark', 'pc-accent-dark', 'pc-accent' ),
		'pc-accent-text-duo'     => array( 'Accent Text', 'pc-accent-text', 'pc-accent' ),
		'pc-accent-text-duo-alt' => array( 'Accent Text Alt', 'pc-accent', 'pc-accent-text' ),
	);

	/**
	 * Hook the active style into the theme layer.
	 *
	 * @return void
	 */
	public static function boot() {
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'inject' ) );
	}

	/**
	 * Merge the active style into the theme's own data.
	 *
	 * @param \WP_Theme_JSON_Data $data Theme layer.
	 * @return \WP_Theme_JSON_Data
	 */
	public static function inject( $data ) {
		$tokens = Style_Library::active_tokens();

		if ( ! is_array( $tokens ) || ! is_object( $data ) || ! method_exists( $data, 'update_with' ) ) {
			return $data;
		}

		$theme = method_exists( $data, 'get_data' ) ? (array) $data->get_data() : array();

		return $data->update_with( self::over_theme( self::to_theme_json( $tokens ), $theme ) );
	}

	/** Preset lists a style may speak about, as section => key. */
	private const PRESET_LISTS = array(
		array( 'color', 'palette' ),
		array( 'color', 'gradients' ),
		array( 'color', 'duotone' ),
		array( 'spacing', 'spacingSizes' ),
		array( 'typography', 'fontSizes' ),
		array( 'border', 'radiusSizes' ),
	);

	/**
	 * Lay a style's presets over the theme's rather than in place of them.
	 *
	 * WordPress replaces a preset list wholesale, which is right for the ones a
	 * style speaks about and wrong for the rest of the scale. The theme offers
	 * seven font sizes; a generated style describes five. Replacing the list
	 * deletes xxx-large and display, and every heading in existing content that
	 * asks for one is handed a CSS variable nothing defines - the declaration is
	 * dropped and the heading silently shrinks to whatever it inherits.
	 *
	 * So a style overrides the steps it has an opinion about and leaves the
	 * others where they were. A slug the style does not mention keeps the
	 * theme's value; a slug it adds is appended.
	 *
	 * @param array $style Style's theme.json.
	 * @param array $theme The theme layer as it stands.
	 * @return array
	 */
	private static function over_theme( array $style, array $theme ) {
		foreach ( self::PRESET_LISTS as $path ) {
			list( $section, $key ) = $path;

			$mine   = isset( $style['settings'][ $section ][ $key ] ) ? $style['settings'][ $section ][ $key ] : null;
			$theirs = isset( $theme['settings'][ $section ][ $key ] ) ? $theme['settings'][ $section ][ $key ] : null;

			if ( ! is_array( $mine ) || ! is_array( $theirs ) ) {
				continue;
			}

			$merged = array();

			/*
			 * In the theme layer a preset list is keyed by origin rather than
			 * being a plain list - fontSizes is array( 'theme' => array( … ) ).
			 * Only the theme's own bucket is wanted: "default" holds
			 * WordPress's built-in presets, which the theme switches off on
			 * purpose and which must not be reinstated here.
			 */
			$existing = isset( $theirs[0] ) ? $theirs : ( isset( $theirs['theme'] ) ? $theirs['theme'] : array() );

			foreach ( $existing as $preset ) {
				if ( is_array( $preset ) && isset( $preset['slug'] ) ) {
					$merged[ (string) $preset['slug'] ] = $preset;
				}
			}

			foreach ( $mine as $preset ) {
				if ( is_array( $preset ) && isset( $preset['slug'] ) ) {
					$merged[ (string) $preset['slug'] ] = $preset;
				}
			}

			$style['settings'][ $section ][ $key ] = array_values( $merged );
		}

		return self::keep_theme_fonts( $style, $theme );
	}

	/**
	 * Keep every font family name the theme uses, pointed at the style's fonts.
	 *
	 * The theme's own rules name its families by slug - the site title asks
	 * for "heading", form fields for "body", code for "mono" - and a style's
	 * families replace the theme's list wholesale. Left at that, those names
	 * stop existing: the browser drops the declaration and the site title
	 * comes out in the body font. So each theme family the style does not name
	 * stays, under its own slug: "heading" as the style's heading font, "body"
	 * as its body font, one that needs no font file (the system monospace
	 * stack) as the theme has it, and any other as the style's body font.
	 * They carry no font files of their own, so nothing more is downloaded.
	 *
	 * @param array $style Style's theme.json.
	 * @param array $theme The theme layer as it stands.
	 * @return array
	 */
	private static function keep_theme_fonts( array $style, array $theme ) {
		$mine   = isset( $style['settings']['typography']['fontFamilies'] ) ? $style['settings']['typography']['fontFamilies'] : null;
		$theirs = isset( $theme['settings']['typography']['fontFamilies'] ) ? $theme['settings']['typography']['fontFamilies'] : null;

		if ( ! is_array( $mine ) || ! $mine || ! is_array( $theirs ) ) {
			return $style;
		}

		$families = array();

		foreach ( $mine as $family ) {
			if ( is_array( $family ) && isset( $family['slug'], $family['fontFamily'] ) ) {
				$families[ (string) $family['slug'] ] = $family;
			}
		}

		if ( ! $families ) {
			return $style;
		}

		$body    = self::named_family( isset( $style['styles']['typography']['fontFamily'] ) ? $style['styles']['typography']['fontFamily'] : '', $families );
		$body    = $body ? $body : reset( $families );
		$heading = self::named_family( isset( $style['styles']['elements']['heading']['typography']['fontFamily'] ) ? $style['styles']['elements']['heading']['typography']['fontFamily'] : '', $families );
		$heading = $heading ? $heading : $body;

		// As in over_theme(), only the theme's own bucket.
		$existing = isset( $theirs[0] ) ? $theirs : ( isset( $theirs['theme'] ) ? $theirs['theme'] : array() );

		foreach ( $existing as $preset ) {
			if ( ! is_array( $preset ) || ! isset( $preset['slug'], $preset['fontFamily'] ) || isset( $families[ (string) $preset['slug'] ] ) ) {
				continue;
			}

			$slug = (string) $preset['slug'];

			if ( 'heading' === $slug ) {
				$to = $heading;
			} elseif ( 'body' !== $slug && empty( $preset['fontFace'] ) ) {
				$mine[] = $preset;

				continue;
			} else {
				$to = $body;
			}

			$mine[] = array(
				'slug'       => $slug,
				'name'       => sprintf( '%1$s (%2$s)', ucwords( str_replace( '-', ' ', $slug ) ), isset( $to['name'] ) ? $to['name'] : $to['slug'] ),
				'fontFamily' => $to['fontFamily'],
			);
		}

		$style['settings']['typography']['fontFamilies'] = $mine;

		return $style;
	}

	/**
	 * The style's family a font reference names.
	 *
	 * @param mixed $reference A value such as "var:preset|font-family|inter".
	 * @param array $families  The style's families, by slug.
	 * @return array|null
	 */
	private static function named_family( $reference, array $families ) {
		if ( ! is_string( $reference ) || ! preg_match( '/font-family(?:\||--)([a-z0-9-]+)/', $reference, $match ) ) {
			return null;
		}

		return isset( $families[ $match[1] ] ) ? $families[ $match[1] ] : null;
	}

	/**
	 * Convert a style's token set into theme.json shape.
	 *
	 * The library format keeps each token as a small object with its CSS
	 * variable name beside its value, which is readable and survives being
	 * looked at by a human. theme.json wants flat preset lists, so this is the
	 * translation between the two.
	 *
	 * @param array $tokens Style token set.
	 * @return array
	 */
	public static function to_theme_json( array $tokens ) {
		$settings = array();

		$palette = self::presets( isset( $tokens['colors']['palette'] ) ? $tokens['colors']['palette'] : array(), 'color' );
		if ( $palette ) {
			$settings['color']['palette'] = $palette;
		}

		$colours = self::palette_map( $tokens );

		$gradients = self::gradients( $colours, isset( $tokens['colors']['gradients'] ) ? $tokens['colors']['gradients'] : array() );
		if ( $gradients ) {
			$settings['color']['gradients'] = $gradients;
		}

		$duotone = self::duotones( $colours, isset( $tokens['colors']['duotone'] ) ? $tokens['colors']['duotone'] : array() );
		if ( $duotone ) {
			$settings['color']['duotone'] = $duotone;
		}

		$spacing = self::presets( isset( $tokens['spacing'] ) ? $tokens['spacing'] : array(), 'size' );
		if ( $spacing ) {
			// The theme's own scale is replaced rather than added to, so the
			// control offers one set of sizes and page content that names
			// pc-40 gets this style's idea of pc-40.
			$settings['spacing']['spacingSizes']        = $spacing;
			$settings['spacing']['defaultSpacingSizes'] = false;
		}

		$radii = self::radius_map( $tokens );
		if ( $radii ) {
			$settings['border']['radiusSizes'] = self::presets( $radii, 'size' );
		}

		$sizes = self::font_sizes( isset( $tokens['fontSizes'] ) ? $tokens['fontSizes'] : array() );
		if ( $sizes ) {
			$settings['typography']['fontSizes'] = $sizes;
		}

		$families = Style_Fonts::font_families( $tokens );
		if ( $families ) {
			$settings['typography']['fontFamilies'] = $families;
		}

		if ( isset( $tokens['layout'] ) && is_array( $tokens['layout'] ) ) {
			$settings['layout'] = $tokens['layout'];
		}

		$theme_json = array( 'version' => 3 );

		if ( $settings ) {
			$theme_json['settings'] = $settings;
		}

		$styles = self::rules( $tokens, $radii );

		if ( $styles ) {
			$theme_json['styles'] = $styles;
		}

		return $theme_json;
	}

	/**
	 * Flatten a token group into a theme.json preset list.
	 *
	 * @param array  $group     slug => { css_var, value }.
	 * @param string $value_key Key theme.json expects the value under.
	 * @return array
	 */
	private static function presets( $group, $value_key ) {
		if ( ! is_array( $group ) ) {
			return array();
		}

		$out = array();

		foreach ( $group as $slug => $token ) {
			$value = Style_Library::token_value( $token );

			if ( null === $value ) {
				continue;
			}

			$out[] = array(
				'slug'       => (string) $slug,
				'name'       => self::label( (string) $slug ),
				$value_key   => $value,
			);
		}

		return $out;
	}

	/**
	 * The style's palette as slug => colour.
	 *
	 * @param array $tokens Token set.
	 * @return array
	 */
	private static function palette_map( array $tokens ) {
		$palette = isset( $tokens['colors']['palette'] ) && is_array( $tokens['colors']['palette'] )
			? $tokens['colors']['palette']
			: array();

		$out = array();

		foreach ( $palette as $slug => $token ) {
			$value = Style_Library::token_value( $token );

			if ( is_string( $value ) && '' !== $value ) {
				$out[ (string) $slug ] = $value;
			}
		}

		return $out;
	}

	/**
	 * Build the gradients this palette implies, and the photo fades every
	 * style carries.
	 *
	 * @param array $colours  slug => colour.
	 * @param array $declared Anything the style wrote out longhand.
	 * @return array
	 */
	private static function gradients( array $colours, $declared ) {
		$out = array();

		foreach ( self::GRADIENT_RULES as $slug => $rule ) {
			list( $name, $from, $to ) = $rule;

			if ( ! isset( $colours[ $from ], $colours[ $to ] ) ) {
				continue;
			}

			$out[] = array(
				'slug'     => $slug,
				'name'     => $name,
				'gradient' => sprintf(
					'linear-gradient(%s, %s 0%%, %s 100%%)',
					self::GRADIENT_ANGLE,
					$colours[ $from ],
					$colours[ $to ]
				),
			);
		}

		foreach ( self::PHOTO_FADES as $slug => $fade ) {
			$out[] = array(
				'slug'     => $slug,
				'name'     => $fade[0],
				'gradient' => $fade[1],
			);
		}

		return self::with_declared( $out, $declared, 'gradient' );
	}

	/**
	 * Build the duotones this palette implies.
	 *
	 * @param array $colours  slug => colour.
	 * @param array $declared Anything the style wrote out longhand.
	 * @return array
	 */
	private static function duotones( array $colours, $declared ) {
		$out = array();

		foreach ( self::DUOTONE_RULES as $slug => $rule ) {
			list( $name, $shadow, $highlight ) = $rule;

			if ( ! isset( $colours[ $shadow ], $colours[ $highlight ] ) ) {
				continue;
			}

			// Two of the same colour is not a duotone, it is a flat fill.
			if ( 0 === strcasecmp( $colours[ $shadow ], $colours[ $highlight ] ) ) {
				continue;
			}

			$out[] = array(
				'slug'   => $slug,
				'name'   => $name,
				'colors' => array( $colours[ $shadow ], $colours[ $highlight ] ),
			);
		}

		return self::with_declared( $out, $declared, 'colors' );
	}

	/**
	 * Let a style overrule what was worked out for it.
	 *
	 * Nothing needs this today, and that is the point of having it: a style
	 * that one day wants a gradient of its own can say so without the rules
	 * here having to grow a special case.
	 *
	 * @param array  $generated Presets built from the palette.
	 * @param mixed  $declared  Token group the style wrote out longhand.
	 * @param string $value_key Key theme.json expects the value under.
	 * @return array
	 */
	private static function with_declared( array $generated, $declared, $value_key ) {
		$longhand = self::presets( $declared, $value_key );

		if ( ! $longhand ) {
			return $generated;
		}

		$by_slug = array();

		foreach ( $generated as $preset ) {
			$by_slug[ $preset['slug'] ] = $preset;
		}

		foreach ( $longhand as $preset ) {
			$by_slug[ $preset['slug'] ] = $preset;
		}

		return array_values( $by_slug );
	}

	/**
	 * Font sizes, which carry fluid settings the other groups do not.
	 *
	 * A size with no fluid range stays the size it says on every screen, as
	 * the theme's small and medium do. Left unsaid, WordPress would make it
	 * fluid on its own and shrink body text on phones.
	 *
	 * @param array $group Font size tokens.
	 * @return array
	 */
	private static function font_sizes( $group ) {
		if ( ! is_array( $group ) ) {
			return array();
		}

		$out = array();

		foreach ( $group as $slug => $token ) {
			$value = Style_Library::token_value( $token );

			if ( null === $value ) {
				continue;
			}

			$size = array(
				'slug' => (string) $slug,
				'name' => self::label( (string) $slug ),
				'size' => $value,
			);

			if ( is_array( $token ) && isset( $token['fluid']['min'], $token['fluid']['max'] ) ) {
				$size['fluid'] = array(
					'min' => $token['fluid']['min'],
					'max' => $token['fluid']['max'],
				);
			} else {
				$size['fluid'] = false;
			}

			$out[] = $size;
		}

		return $out;
	}

	/**
	 * Every radius this style offers, as slug => value.
	 *
	 * @param array $tokens Token set.
	 * @return array
	 */
	private static function radius_map( array $tokens ) {
		// "radii" was the original spelling. Styles imported under it are stored
		// in the site's own options, so both names are read.
		$declared = isset( $tokens['borderRadius'] ) ? $tokens['borderRadius'] : ( isset( $tokens['radii'] ) ? $tokens['radii'] : array() );
		$out      = self::RADIUS_CONSTANTS;

		if ( is_array( $declared ) ) {
			foreach ( $declared as $slug => $token ) {
				$value = Style_Library::token_value( $token );

				if ( is_string( $value ) && '' !== $value ) {
					$out[ (string) $slug ] = $value;
				}
			}
		}

		// Smallest first, with "full" last, however the pieces arrived.
		uksort(
			$out,
			static function ( $a, $b ) {
				$an = preg_match( '/(\d+)$/', $a, $m ) ? (int) $m[1] : PHP_INT_MAX;
				$bn = preg_match( '/(\d+)$/', $b, $m ) ? (int) $m[1] : PHP_INT_MAX;

				return $an === $bn ? strcmp( $a, $b ) : $an <=> $bn;
			}
		);

		return $out;
	}

	/**
	 * The styling rules a style carries, plus the ones that follow from it.
	 *
	 * @param array $tokens Token set.
	 * @param array $radii  slug => radius value.
	 * @return array
	 */
	private static function rules( array $tokens, array $radii ) {
		$declared = isset( $tokens['styles'] ) && is_array( $tokens['styles'] ) ? $tokens['styles'] : array();
		$out      = array();

		// The library nests root rules under "root"; theme.json puts them at the
		// top of styles alongside elements and blocks.
		if ( isset( $declared['root'] ) && is_array( $declared['root'] ) ) {
			$out = $declared['root'];
		}

		foreach ( array( 'elements', 'blocks' ) as $key ) {
			if ( isset( $declared[ $key ] ) && is_array( $declared[ $key ] ) ) {
				$out[ $key ] = $declared[ $key ];
			}
		}

		$out = self::beneath( $out, self::colour_rules() );

		/*
		 * Nothing here rounds images, covers or groups.
		 *
		 * A style owns the radius scale - what pc-8 resolves to - and the page
		 * owns which step each block asks for. Rounding every image from here
		 * takes the second decision away from the content, and no rule can tell
		 * a row of cards from a gallery butted edge to edge, where a radius is
		 * simply wrong. A block's only way to refuse would be an inline radius,
		 * which is the hardcoding the token scale exists to avoid.
		 *
		 * Buttons are the exception and keep theirs: pill against sharp is a
		 * decision the style makes, and a button is never in a gallery.
		 */

		return self::resolve_radius( $out, $radii );
	}

	/**
	 * Fill in what a style did not say, leaving what it did say alone.
	 *
	 * @param array $stated   What the style declared.
	 * @param array $defaults What follows from the palette.
	 * @return array
	 */
	private static function beneath( array $stated, array $defaults ) {
		foreach ( $defaults as $key => $value ) {
			if ( is_array( $value ) ) {
				$stated[ $key ] = self::beneath(
					isset( $stated[ $key ] ) && is_array( $stated[ $key ] ) ? $stated[ $key ] : array(),
					$value
				);
			} elseif ( ! isset( $stated[ $key ] ) ) {
				$stated[ $key ] = $value;
			}
		}

		return $stated;
	}

	/**
	 * Spell radius references the way the preset is actually named.
	 *
	 * The radius scale is declared as settings.border.radiusSizes, which
	 * WordPress publishes under the name "border-radius" - the variable is
	 * --wp--preset--border-radius--pc-4. Styles were written referring to
	 * "radius", which names nothing: the browser is handed a variable that was
	 * never defined, drops the declaration, and the corner comes out square.
	 *
	 * Rewriting the reference rather than replacing it with a number keeps the
	 * token intact, so the editor still shows a radius chosen from the scale and
	 * the value follows whatever scale the active style installs.
	 *
	 * A token this style has no value for is written out as a number instead,
	 * because an undefined variable is the failure this exists to prevent.
	 *
	 * @param mixed $node  Part of the styles tree.
	 * @param array $radii slug => radius value.
	 * @return mixed
	 */
	private static function resolve_radius( $node, array $radii ) {
		if ( is_array( $node ) ) {
			foreach ( $node as $key => $value ) {
				$node[ $key ] = self::resolve_radius( $value, $radii );
			}

			return $node;
		}

		if ( ! is_string( $node ) || ! preg_match( '/^var:preset\|(?:border-)?radius\|(.+)$/', $node, $match ) ) {
			return $node;
		}

		$slug = $match[1];

		if ( ! isset( $radii[ $slug ] ) ) {
			return $node;
		}

		return 'var:preset|border-radius|' . $slug;
	}

	/**
	 * A readable name for a slug, for the editor's tooltips.
	 *
	 * @param string $slug Token slug.
	 * @return string
	 */
	private static function label( $slug ) {
		$clean = preg_replace( '/^pc-/', '', $slug );

		return ucwords( str_replace( '-', ' ', $clean ) );
	}

	/* ---------------------------------------------------------------------
	 * The layer above
	 * ------------------------------------------------------------------ */

	/**
	 * Settings the Site Editor has saved that would outrank an applied style.
	 *
	 * @return array {
	 *     @type bool $has      Whether anything is saved at all.
	 *     @type array $what    Human readable list of what is saved.
	 *     @type bool $imported Whether it is still exactly what the last
	 *                          starter site import saved, untouched since.
	 * }
	 */
	public static function user_overrides() {
		$record   = self::read_user_record();
		$settings = isset( $record['settings'] ) && is_array( $record['settings'] ) ? $record['settings'] : array();
		$styles   = isset( $record['styles'] ) && is_array( $record['styles'] ) ? $record['styles'] : array();
		$what     = array();

		if ( ! empty( $settings['color'] ) || ! empty( $styles['color'] ) ) {
			$what[] = __( 'colours', 'pagecore' );
		}

		if ( ! empty( $settings['typography'] ) || ! empty( $styles['typography'] ) ) {
			$what[] = __( 'typography', 'pagecore' );
		}

		if ( ! empty( $settings['spacing'] ) || ! empty( $styles['spacing'] ) ) {
			$what[] = __( 'spacing', 'pagecore' );
		}

		if ( ! empty( $settings['layout'] ) ) {
			$what[] = __( 'content widths', 'pagecore' );
		}

		if ( ! empty( $styles['elements'] ) || ! empty( $styles['blocks'] ) || ! empty( $settings['blocks'] ) ) {
			$what[] = __( 'individual elements and blocks', 'pagecore' );
		}

		if ( ! empty( $styles['css'] ) ) {
			$what[] = __( 'custom CSS', 'pagecore' );
		}

		// Anything else the editor saved, such as borders or shadows. Clearing
		// empties the whole record, so the list says so rather than naming
		// only the parts above.
		$named = array( 'color', 'typography', 'spacing', 'layout', 'elements', 'blocks', 'css' );

		$saved = array_merge( array_keys( array_filter( $settings ) ), array_keys( array_filter( $styles ) ) );

		if ( array_diff( $saved, $named ) ) {
			$what[] = __( 'other settings', 'pagecore' );
		}

		return array(
			'has'      => ! empty( $what ),
			'what'     => $what,
			'imported' => ! empty( $what ) && self::is_as_imported( $record ),
		);
	}

	/**
	 * A short fingerprint of the editor's saved record, to tell later whether
	 * anything in it has changed.
	 *
	 * @param array|null $record The decoded record, or null to read the saved one.
	 * @return string
	 */
	public static function fingerprint( $record = null ) {
		return md5( (string) wp_json_encode( null === $record ? self::read_user_record() : $record ) );
	}

	/**
	 * Whether the editor's saved record is still exactly as the last starter
	 * site import left it, so what is in it came with the starter site.
	 *
	 * @param array $record The decoded record.
	 * @return bool
	 */
	private static function is_as_imported( array $record ) {
		$import = class_exists( __NAMESPACE__ . '\\Import_Record' ) ? Import_Record::read() : null;

		return isset( $import['stylesRecord'] ) && self::fingerprint( $record ) === $import['stylesRecord'];
	}

	/**
	 * Empty the Site Editor's saved styles.
	 *
	 * This is what the editor's own Styles → Reset does. It is offered beside a
	 * style switch because anything saved there sits above the style and will
	 * quietly win, making the switch look like it did nothing.
	 *
	 * @return void
	 */
	public static function clear_user_overrides() {
		if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
			return;
		}

		$post_id = (int) \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();

		if ( ! $post_id ) {
			return;
		}

		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => wp_json_encode(
						array(
							'version'                     => 3,
							'isGlobalStylesUserThemeJSON' => true,
						)
					),
				)
			)
		);
	}

	/**
	 * The Site Editor's saved record, decoded.
	 *
	 * @return array
	 */
	public static function read_user_record() {
		if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
			return array();
		}

		$post_id = (int) \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return array();
		}

		$decoded = json_decode( (string) $post->post_content, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Drop the caches that would otherwise keep serving the previous style.
	 *
	 * @return void
	 */
	public static function flush() {
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}

		if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
			\WP_Theme_JSON_Resolver::clean_cached_data();
		}
	}
}
