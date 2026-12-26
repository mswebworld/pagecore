<?php
/**
 * Sanitizing block markup that came from somewhere else.
 *
 * A demo site is chosen by an administrator, which is not the same as being
 * trusted. Its manifest is public, unauthenticated and served over the network,
 * and a pattern file is a plain JSON document on a static host. Anything that
 * can reach either of those can decide what markup this site stores, and stored
 * markup in WordPress is rendered on the front end and loaded into the editor.
 * So markup arriving from outside is treated as hostile and rebuilt, not
 * inspected and waved through.
 *
 * Two passes, because block content is two things at once:
 *
 *   the markup   the HTML between the block delimiters, cut down to an
 *                allowlist of elements and attributes
 *   the block    the delimiters themselves, which carry a block name and a
 *                JSON attribute object the editor acts on
 *
 * Sanitizing only the first leaves a block called anything at all carrying an
 * attribute object of any shape, which the editor will happily hand to a render
 * callback. So the block name is checked against what this site can actually
 * render, and every attribute is walked for URLs and strings that should not be
 * there.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Rebuilds imported block markup as something safe to store.
 */
class Block_Sanitizer {

	/**
	 * Elements removed along with everything inside them.
	 *
	 * Dropping the tag alone would leave the contents behind as loose text,
	 * which for a script element means printing its source into the page.
	 */
	const STRIP_WITH_CONTENTS = array(
		'script',
		'style',
		'iframe',
		'object',
		'embed',
		'applet',
		'form',
		'input',
		'button',
		'select',
		'textarea',
		'option',
		'base',
		'link',
		'meta',
		'noscript',
		'frame',
		'frameset',
		'svg',
		'math',
	);

	/**
	 * URL schemes an imported document may point at.
	 *
	 * No data:, because a data URI is a document this site would serve from its
	 * own origin, and no javascript: for the obvious reason.
	 */
	const ALLOWED_PROTOCOLS = array( 'http', 'https', 'mailto', 'tel' );

	/**
	 * How deep an attribute object may nest before it is refused.
	 */
	const MAX_ATTRIBUTE_DEPTH = 10;

	/**
	 * Block names dropped in the last call, for reporting.
	 *
	 * @var string[]
	 */
	private $dropped = array();

	/**
	 * Sanitize a document of serialized block markup.
	 *
	 * @param string $content Serialized blocks, or classic HTML.
	 * @return string
	 */
	public function sanitize( $content ) {
		$content       = (string) $content;
		$this->dropped = array();

		if ( '' === trim( $content ) ) {
			return $content;
		}

		if ( ! has_blocks( $content ) ) {
			return self::sanitize_html( $content );
		}

		$blocks = $this->walk( parse_blocks( $content ) );

		return serialize_blocks( $blocks );
	}

	/**
	 * Block names that were refused in the last call.
	 *
	 * @return string[] Unique names, in the order they were first seen.
	 */
	public function get_dropped_blocks() {
		return array_values( array_unique( $this->dropped ) );
	}

	/**
	 * Sanitize a list of parsed blocks.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[]
	 */
	private function walk( $blocks ) {
		$clean = array();

		foreach ( (array) $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = isset( $block['blockName'] ) ? $block['blockName'] : null;

			// A null name is the free text between blocks, which has no
			// delimiters of its own and is only ever markup.
			if ( null !== $name && ! self::is_allowed_block( $name ) ) {
				$this->dropped[] = (string) $name;

				continue;
			}

			$clean[] = $this->sanitize_block( $block );
		}

		return $clean;
	}

	/**
	 * Sanitize one block and everything inside it.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	private function sanitize_block( $block ) {
		if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
			$block['attrs'] = self::sanitize_attributes( $block['attrs'] );
		} else {
			$block['attrs'] = array();
		}

		if ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
			$block['innerHTML'] = self::sanitize_html( $block['innerHTML'] );
		}

		if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				// A null entry marks where an inner block goes, and has to stay
				// null or serialization loses the child's position.
				if ( is_string( $chunk ) ) {
					$block['innerContent'][ $index ] = self::sanitize_html( $chunk );
				}
			}
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$block = $this->sanitize_inner_blocks( $block );
		}

		return $block;
	}

	/**
	 * Sanitize a block's children, keeping innerContent in step with them.
	 *
	 * innerContent holds one null marker per child, and serialize_block()
	 * hands the n-th marker the n-th child. A dropped child has to take its
	 * marker with it: otherwise the children after it each move up one place,
	 * and the last marker is left asking for a child that no longer exists.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	private function sanitize_inner_blocks( $block ) {
		$content = isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array();
		$markers = count( array_filter( $content, 'is_null' ) );

		// Not the shape parse_blocks() makes, so there is no marker to match
		// each child against. Sanitize the children and leave the rest.
		if ( count( $block['innerBlocks'] ) !== $markers ) {
			$block['innerBlocks'] = $this->walk( $block['innerBlocks'] );

			return $block;
		}

		$children = array_values( $block['innerBlocks'] );
		$kept     = array();
		$rebuilt  = array();
		$next     = 0;

		foreach ( $content as $chunk ) {
			if ( null !== $chunk ) {
				$rebuilt[] = $chunk;

				continue;
			}

			$clean = $this->walk( array( $children[ $next ] ) );
			++$next;

			if ( $clean ) {
				$kept[]    = $clean[0];
				$rebuilt[] = null;
			}
		}

		$block['innerBlocks']  = $kept;
		$block['innerContent'] = $rebuilt;

		return $block;
	}

	/**
	 * Whether this site is willing to store a block by that name.
	 *
	 * Registered blocks only. The import installs and activates the plugins a
	 * demo declares before any content stage runs, so a block belonging to one
	 * of them is registered by the time its markup arrives. A name nothing on
	 * this site can render is markup nobody asked for.
	 *
	 * @param string $name Block name.
	 * @return bool
	 */
	public static function is_allowed_block( $name ) {
		$name = (string) $name;

		if ( '' === $name || ! preg_match( '#^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$#', $name ) ) {
			return false;
		}

		$allowed = class_exists( 'WP_Block_Type_Registry' )
			&& \WP_Block_Type_Registry::get_instance()->is_registered( $name );

		/**
		 * Filter whether one block name may be imported.
		 *
		 * The hook for a block registered only in JavaScript, which the PHP
		 * registry cannot see.
		 *
		 * @param bool   $allowed Whether the block may be stored.
		 * @param string $name    Block name.
		 */
		return (bool) apply_filters( 'pagecore_allow_imported_block', $allowed, $name );
	}

	/**
	 * Sanitize a fragment of HTML from an imported document.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function sanitize_html( $html ) {
		$html = (string) $html;

		if ( '' === $html ) {
			return $html;
		}

		// Null bytes end a string for some of what runs downstream, so a tag
		// can be hidden behind one. Removed before anything parses this.
		$html = str_replace( "\0", '', $html );

		// Embeds from a few well known providers - a Google map on a contact
		// page, a YouTube video - are set aside, rebuilt from safe attributes
		// only, and put back once everything else has been cleaned.
		$embeds = array();
		$html   = self::set_aside_embeds( $html, $embeds );

		foreach ( self::STRIP_WITH_CONTENTS as $tag ) {
			$html = preg_replace(
				'#<' . $tag . '\b[^>]*>.*?</' . $tag . '\s*>#is',
				'',
				$html
			);

			// The same tag left unclosed, which a browser still acts on.
			$html = preg_replace( '#<' . $tag . '\b[^>]*/?>#i', '', (string) $html );
		}

		$html = self::strip_unsafe_urls( (string) $html );

		/*
		 * wp_kses does the rest, and does it properly: an element not on the
		 * list goes, an attribute not on the list goes, every on* handler goes
		 * with it because no allowlist names one, a style attribute is run
		 * through safecss_filter_attr, and href and src are checked against the
		 * protocols below.
		 */
		$html = wp_kses( (string) $html, self::allowed_html(), self::ALLOWED_PROTOCOLS );

		return $embeds ? strtr( $html, $embeds ) : $html;
	}

	/**
	 * Addresses an iframe may show, as regular expressions on its src.
	 *
	 * Every other iframe is removed, because an iframe can show any page at
	 * all. These are the providers people put on an ordinary site, each held
	 * to its embed address rather than the whole domain.
	 *
	 * @return string[]
	 */
	public static function trusted_embeds() {
		return array(
			'#^https://www\.google\.com/maps/embed\?#',
			'#^https://maps\.google\.com/maps\?.*\boutput=embed\b#',
			'#^https://www\.youtube(?:-nocookie)?\.com/embed/[A-Za-z0-9_-]+#',
			'#^https://player\.vimeo\.com/video/[0-9]+#',
		);
	}

	/**
	 * Swap each trusted iframe for a placeholder, remembering a clean copy.
	 *
	 * The copy is written here from scratch, not filtered: only the
	 * attributes named below survive, each checked for what it may hold, so
	 * nothing the source wrote into the tag - an event handler, a srcdoc, a
	 * name to target - comes along.
	 *
	 * @param string $html   HTML.
	 * @param array  $embeds Filled with placeholder => clean iframe.
	 * @return string The HTML with placeholders in place of trusted iframes.
	 */
	private static function set_aside_embeds( $html, array &$embeds ) {
		$patterns = self::trusted_embeds();

		if ( ! $patterns || false === stripos( $html, '<iframe' ) ) {
			return $html;
		}

		$token = 'pcembed' . wp_generate_password( 12, false );

		return (string) preg_replace_callback(
			'#<iframe\b([^>]*)>.*?</iframe\s*>#is',
			static function ( $match ) use ( $patterns, $token, &$embeds ) {
				$attributes = array();

				foreach ( wp_kses_hair( $match[1], array( 'https' ) ) as $name => $attribute ) {
					$attributes[ strtolower( $name ) ] = html_entity_decode( (string) $attribute['value'], ENT_QUOTES );
				}

				$src = isset( $attributes['src'] ) ? $attributes['src'] : '';

				$trusted = false;
				foreach ( $patterns as $pattern ) {
					if ( @preg_match( $pattern, $src ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a filtered pattern may be invalid.
						$trusted = true;
						break;
					}
				}

				// Not trusted: leave it for the strip below to remove.
				if ( ! $trusted ) {
					return $match[0];
				}

				$clean = array( 'src="' . esc_url( $src, array( 'https' ) ) . '"' );

				foreach ( array( 'width', 'height' ) as $size ) {
					if ( isset( $attributes[ $size ] ) && preg_match( '/^\d{1,4}%?$/', $attributes[ $size ] ) ) {
						$clean[] = $size . '="' . $attributes[ $size ] . '"';
					}
				}

				if ( ! empty( $attributes['title'] ) ) {
					$clean[] = 'title="' . esc_attr( $attributes['title'] ) . '"';
				}

				if ( isset( $attributes['loading'] ) && in_array( $attributes['loading'], array( 'lazy', 'eager' ), true ) ) {
					$clean[] = 'loading="' . $attributes['loading'] . '"';
				}

				if ( isset( $attributes['referrerpolicy'] ) && in_array( $attributes['referrerpolicy'], array( 'no-referrer', 'no-referrer-when-downgrade', 'origin', 'strict-origin', 'strict-origin-when-cross-origin' ), true ) ) {
					$clean[] = 'referrerpolicy="' . $attributes['referrerpolicy'] . '"';
				}

				if ( isset( $attributes['allowfullscreen'] ) ) {
					$clean[] = 'allowfullscreen';
				}

				if ( isset( $attributes['allow'] ) ) {
					$features = array_intersect(
						array_map( 'trim', explode( ';', strtolower( $attributes['allow'] ) ) ),
						array( 'fullscreen', 'picture-in-picture', 'encrypted-media', 'accelerometer', 'gyroscope', 'clipboard-write', 'web-share', 'autoplay' )
					);

					if ( $features ) {
						$clean[] = 'allow="' . implode( '; ', $features ) . '"';
					}
				}

				if ( ! empty( $attributes['style'] ) ) {
					$style = safecss_filter_attr( $attributes['style'] );

					if ( $style ) {
						$clean[] = 'style="' . esc_attr( $style ) . '"';
					}
				}

				$key            = $token . count( $embeds );
				$embeds[ $key ] = '<iframe ' . implode( ' ', $clean ) . '></iframe>';

				return $key;
			},
			$html
		);
	}

	/**
	 * Attributes whose value is fetched or followed.
	 */
	const URL_ATTRIBUTES = array(
		'href',
		'src',
		'srcset',
		'poster',
		'action',
		'formaction',
		'background',
		'cite',
		'data',
		'ping',
		'longdesc',
		'xlink:href',
	);

	/**
	 * Remove address attributes pointing at a scheme this site will not follow.
	 *
	 * wp_kses would catch these on its own, but not in a way that leaves the
	 * document tidy: given href="javascript:alert(1)" it strips the scheme it
	 * does not like and keeps what is left, so the link survives as
	 * href="alert(1)". That is harmless — it is a relative path now, and
	 * clicking it goes nowhere — but it is a broken link built out of an
	 * attack, and a reader finding it later has no way to tell which. The
	 * whole attribute goes instead.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function strip_unsafe_urls( $html ) {
		$names = implode( '|', array_map( 'preg_quote', self::URL_ATTRIBUTES ) );

		// Quoted values.
		$html = preg_replace_callback(
			'#\s(' . $names . ')\s*=\s*(["\'])(.*?)\2#is',
			static function ( $matches ) {
				return self::url_attribute_is_safe( $matches[1], $matches[3] ) ? $matches[0] : ' ';
			},
			$html
		);

		// Unquoted values, which a browser reads just as happily.
		return (string) preg_replace_callback(
			'#\s(' . $names . ')\s*=\s*([^\s"\'>]+)#is',
			static function ( $matches ) {
				return self::url_attribute_is_safe( $matches[1], $matches[2] ) ? $matches[0] : ' ';
			},
			(string) $html
		);
	}

	/**
	 * Whether one address attribute may stay.
	 *
	 * @param string $name  Attribute name.
	 * @param string $value Attribute value, as written in the markup.
	 * @return bool
	 */
	private static function url_attribute_is_safe( $name, $value ) {
		// srcset is a list, and one bad candidate spoils it.
		if ( 'srcset' === strtolower( $name ) ) {
			foreach ( explode( ',', $value ) as $candidate ) {
				$candidate = trim( $candidate );
				$candidate = preg_split( '/\s+/', $candidate )[0];

				if ( '' !== $candidate && ! self::scheme_is_allowed( $candidate ) ) {
					return false;
				}
			}

			return true;
		}

		return self::scheme_is_allowed( $value );
	}

	/**
	 * Whether an address carries a scheme this site is willing to follow.
	 *
	 * @param string $value Address as written.
	 * @return bool
	 */
	private static function scheme_is_allowed( $value ) {
		// Entities, whitespace and control characters between the scheme and
		// its colon are all ways of writing javascript: that a naive check
		// reads as something else. They come out before the test.
		$candidate = html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
		$candidate = preg_replace( '/[\x00-\x20\x7f]/', '', $candidate );
		$candidate = ltrim( (string) $candidate );

		if ( '' === $candidate ) {
			return true;
		}

		if ( ! preg_match( '#^([a-z][a-z0-9+.-]*):#i', $candidate, $scheme ) ) {
			// No scheme at all: a relative address, a fragment or a query.
			return true;
		}

		return in_array( strtolower( $scheme[1] ), self::ALLOWED_PROTOCOLS, true );
	}

	/**
	 * Elements and attributes imported markup may use.
	 *
	 * Built from the allowlist WordPress applies to post content, which is the
	 * same question already answered for an author who cannot use unfiltered
	 * HTML, with the handful of additions block markup relies on.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );

		$media = array(
			'src'      => true,
			'srcset'   => true,
			'sizes'    => true,
			'alt'      => true,
			'width'    => true,
			'height'   => true,
			'loading'  => true,
			'decoding' => true,
			'title'    => true,
		);

		$global = array(
			'class'  => true,
			'id'     => true,
			'style'  => true,
			'title'  => true,
			'role'   => true,
			'lang'   => true,
			'dir'    => true,
			'hidden' => true,
		);

		$allowed['img']     = array_merge( isset( $allowed['img'] ) ? $allowed['img'] : array(), $global, $media );
		$allowed['picture'] = $global;
		$allowed['source']  = array_merge(
			$global,
			array(
				'src'    => true,
				'srcset' => true,
				'sizes'  => true,
				'type'   => true,
				'media'  => true,
			)
		);
		$allowed['figure']     = $global;
		$allowed['figcaption'] = $global;
		$allowed['main']       = $global;
		$allowed['section']    = $global;
		$allowed['article']    = $global;
		$allowed['aside']      = $global;
		$allowed['header']     = $global;
		$allowed['footer']     = $global;
		$allowed['nav']        = $global;
		$allowed['time']       = array_merge( $global, array( 'datetime' => true ) );
		$allowed['hr']         = $global;
		$allowed['br']         = $global;

		if ( isset( $allowed['a'] ) ) {
			$allowed['a'] = array_merge(
				$allowed['a'],
				$global,
				array(
					'href'     => true,
					'rel'      => true,
					'target'   => true,
					'download' => true,
				)
			);
		}

		return $allowed;
	}

	/**
	 * Sanitize a block's attribute object.
	 *
	 * @param array $attributes Attributes.
	 * @param int   $depth      Current nesting depth.
	 * @return array
	 */
	public static function sanitize_attributes( $attributes, $depth = 0 ) {
		if ( $depth > self::MAX_ATTRIBUTE_DEPTH ) {
			return array();
		}

		$clean = array();

		foreach ( (array) $attributes as $key => $value ) {
			if ( ! is_string( $key ) && ! is_int( $key ) ) {
				continue;
			}

			if ( is_array( $value ) ) {
				$clean[ $key ] = self::sanitize_attributes( $value, $depth + 1 );

				continue;
			}

			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
				$clean[ $key ] = $value;

				continue;
			}

			if ( ! is_string( $value ) ) {
				// An object or a resource is not something the wire can carry,
				// so it is not something to try and repair.
				continue;
			}

			$clean[ $key ] = self::sanitize_attribute_string( (string) $key, $value );
		}

		return $clean;
	}

	/**
	 * Sanitize one string attribute value.
	 *
	 * @param string $key   Attribute name.
	 * @param string $value Value.
	 * @return string
	 */
	private static function sanitize_attribute_string( $key, $value ) {
		$value = str_replace( "\0", '', $value );

		/*
		 * WordPress's own preset syntax, which is not a URL however much the
		 * first colon makes it look like one. var:preset|spacing|large is how
		 * a block records "the theme's large spacing" instead of a literal
		 * value, and almost every attribute a block theme writes is full of
		 * them. Treating one as an address with an unusable scheme empties it,
		 * and a page whose every padding, colour and font size has been
		 * emptied still has all its blocks and looks nothing like the demo.
		 *
		 * Checked before anything else, and constrained to the characters the
		 * syntax actually uses, so it cannot be used to smuggle a second
		 * colon, a slash or a bracket past the rules below.
		 */
		if ( 0 === stripos( ltrim( $value ), 'var:' ) ) {
			// An allowlist, not an exemption: a value claiming to be a preset
			// has to look like one all the way to the end, so var: cannot be
			// used as a prefix to carry something else past this point.
			return preg_match( '#^var:[a-z0-9_.|-]+$#i', trim( $value ) ) ? trim( $value ) : '';
		}

		if ( self::looks_like_url( $key, $value ) ) {
			return self::sanitize_url( $value );
		}

		// Some attributes legitimately hold markup, such as a heading's own
		// content, so they get the same treatment the markup does.
		if ( false !== strpos( $value, '<' ) ) {
			return self::sanitize_html( $value );
		}

		// A value with no markup in it can still carry a scheme, because plenty
		// of blocks build a link out of one.
		if ( preg_match( '#^\s*(?:java\s*script|vb\s*script|data|blob|file)\s*:#i', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Whether an attribute holds an address.
	 *
	 * @param string $key   Attribute name.
	 * @param string $value Value.
	 * @return bool
	 */
	private static function looks_like_url( $key, $value ) {
		$url_keys = array_map( 'strtolower', Demo_Wire::url_attributes() );

		if ( in_array( strtolower( $key ), $url_keys, true ) ) {
			return true;
		}

		/*
		 * An address, rather than merely a string with a colon in it. Either
		 * it has an authority — scheme://host, or the protocol relative //host
		 * — or it is one of the two schemes that legitimately have no slashes.
		 *
		 * The earlier version treated any word before a colon as a scheme,
		 * which swept up every value that was not a URL at all. Nothing is
		 * lost by being precise here: a value carrying a scheme that should
		 * never run is caught by the explicit test below whether or not it
		 * looked like an address.
		 */
		return (bool) preg_match( '#^\s*(?:[a-z][a-z0-9+.-]*:)?//#i', $value )
			|| (bool) preg_match( '#^\s*(?:mailto|tel):#i', $value );
	}

	/**
	 * Reduce a URL to one this site is willing to store.
	 *
	 * @param string $url Candidate.
	 * @return string Empty when the scheme is not allowed.
	 */
	public static function sanitize_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		// A relative address, a fragment or a protocol relative one carries no
		// scheme of its own and takes this site's.
		if ( preg_match( '#^(?:/|\#|\?|\.)#', $url ) ) {
			return esc_url_raw( $url );
		}

		$clean = esc_url_raw( $url, self::ALLOWED_PROTOCOLS );

		return $clean ? $clean : '';
	}
}
