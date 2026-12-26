<?php
/**
 * SVG sanitization.
 *
 * An SVG is executable XML. That a demo site is trusted says nothing about
 * whether its vectors are safe to serve from a customer's domain, so every
 * file is rebuilt from a parsed tree and only what is named here survives.
 *
 * The rule is an allowlist, in both directions, and that is the whole design.
 * A list of dangerous things is a list of the attacks somebody has already
 * thought of: it was <script>, then onload, then xlink:href="javascript:",
 * then <set attributeName="href">, then -moz-binding, and each of those was
 * added to somebody's blocklist after it worked. A list of safe things does
 * not have that shape. An element nobody named is dropped whether or not
 * anyone has worked out what to do with it yet, and the same for an
 * attribute, a CSS property and a URL scheme.
 *
 * What that costs is real and worth stating: an SVG using something legitimate
 * that is not on these lists loses it. Animation is the obvious one, and it is
 * excluded deliberately, because an animation can rewrite another element's
 * attributes after the document has loaded, which puts every other rule here
 * back up for negotiation.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Rebuilds an SVG document from an allowlist of what is safe.
 */
class Svg_Sanitizer {

	/**
	 * The SVG namespace, the only one elements may be in.
	 */
	const NS_SVG = 'http://www.w3.org/2000/svg';

	/**
	 * The XLink namespace, for the older form of href.
	 */
	const NS_XLINK = 'http://www.w3.org/1999/xlink';

	/**
	 * The XML namespace, for xml:space and xml:lang.
	 */
	const NS_XML = 'http://www.w3.org/XML/1998/namespace';

	/**
	 * Largest file this will try to parse, in bytes.
	 *
	 * A parser is a place to spend somebody else's memory, and no icon or
	 * illustration needs more than this.
	 */
	const MAX_BYTES = 3145728;

	/**
	 * Elements that may appear in a sanitized document.
	 *
	 * Structure, shapes, text, paint servers, clipping and filters. No
	 * animation, no scripting, no foreign content, no external documents.
	 */
	const ALLOWED_ELEMENTS = array(
		// Structure.
		'svg',
		'g',
		'defs',
		'symbol',
		'use',
		'switch',
		'title',
		'desc',
		'style',
		'a',
		// Shapes.
		'path',
		'rect',
		'circle',
		'ellipse',
		'line',
		'polyline',
		'polygon',
		// Text.
		'text',
		'tspan',
		'textpath',
		// Paint servers.
		'lineargradient',
		'radialgradient',
		'stop',
		'pattern',
		// Clipping, masking and markers.
		'clippath',
		'mask',
		'marker',
		// Raster content, restricted to inline data by the href rule.
		'image',
		// Filters.
		'filter',
		'feblend',
		'fecolormatrix',
		'fecomponenttransfer',
		'fecomposite',
		'feconvolvematrix',
		'fediffuselighting',
		'fedisplacementmap',
		'fedistantlight',
		'fedropshadow',
		'feflood',
		'fefunca',
		'fefuncb',
		'fefuncg',
		'fefuncr',
		'fegaussianblur',
		'femerge',
		'femergenode',
		'femorphology',
		'feoffset',
		'fepointlight',
		'fespecularlighting',
		'fespotlight',
		'fetile',
		'feturbulence',
	);

	/**
	 * Elements that count as actually drawing something.
	 */
	const DRAWABLE_ELEMENTS = array(
		'path',
		'rect',
		'circle',
		'ellipse',
		'line',
		'polyline',
		'polygon',
		'text',
		'textpath',
		'tspan',
		'use',
		'image',
	);

	/**
	 * Attributes that may appear on any allowed element.
	 *
	 * One list rather than a list per element. An attribute that is safe on a
	 * rect is safe on a circle, and the browser ignores the ones that do not
	 * apply, so a per-element map would be longer, harder to check and no
	 * safer. href is absent because it is handled separately: what makes it
	 * safe is its value, not its name.
	 *
	 * @return string[]
	 */
	public static function allowed_attributes() {
		return array(
			// Identity and presentation.
			'id',
			'class',
			'style',
			'transform',
			'transform-origin',
			'opacity',
			'color',
			'display',
			'visibility',
			'overflow',
			'mix-blend-mode',
			'isolation',
			'paint-order',
			'shape-rendering',
			'image-rendering',
			'text-rendering',
			'vector-effect',
			// Fill and stroke.
			'fill',
			'fill-opacity',
			'fill-rule',
			'stroke',
			'stroke-opacity',
			'stroke-width',
			'stroke-linecap',
			'stroke-linejoin',
			'stroke-dasharray',
			'stroke-dashoffset',
			'stroke-miterlimit',
			// References to other parts of the same document.
			'clip-path',
			'clip-rule',
			'mask',
			'filter',
			'marker-start',
			'marker-mid',
			'marker-end',
			// Geometry.
			'x',
			'y',
			'x1',
			'y1',
			'x2',
			'y2',
			'cx',
			'cy',
			'r',
			'rx',
			'ry',
			'fx',
			'fy',
			'fr',
			'd',
			'points',
			'width',
			'height',
			'dx',
			'dy',
			'rotate',
			'pathlength',
			// Viewport.
			'viewbox',
			'preserveaspectratio',
			'version',
			'baseprofile',
			'xmlns',
			// Text.
			'font-family',
			'font-size',
			'font-size-adjust',
			'font-style',
			'font-variant',
			'font-weight',
			'font-stretch',
			'letter-spacing',
			'word-spacing',
			'text-anchor',
			'text-decoration',
			'dominant-baseline',
			'alignment-baseline',
			'baseline-shift',
			'writing-mode',
			'direction',
			'unicode-bidi',
			'white-space',
			'textlength',
			'lengthadjust',
			'startoffset',
			'method',
			'spacing',
			'side',
			// Paint servers.
			'gradientunits',
			'gradienttransform',
			'spreadmethod',
			'offset',
			'stop-color',
			'stop-opacity',
			'patternunits',
			'patterncontentunits',
			'patterntransform',
			// Clipping, masking and markers.
			'clippathunits',
			'maskunits',
			'maskcontentunits',
			'markerwidth',
			'markerheight',
			'markerunits',
			'refx',
			'refy',
			'orient',
			// Filters.
			'filterunits',
			'primitiveunits',
			'in',
			'in2',
			'result',
			'mode',
			'type',
			'values',
			'operator',
			'radius',
			'stddeviation',
			'flood-color',
			'flood-opacity',
			'lighting-color',
			'surfacescale',
			'specularconstant',
			'specularexponent',
			'diffuseconstant',
			'kernelmatrix',
			'kernelunitlength',
			'order',
			'divisor',
			'bias',
			'targetx',
			'targety',
			'edgemode',
			'preservealpha',
			'xchannelselector',
			'ychannelselector',
			'scale',
			'basefrequency',
			'numoctaves',
			'seed',
			'stitchtiles',
			'tablevalues',
			'slope',
			'intercept',
			'amplitude',
			'exponent',
			'k1',
			'k2',
			'k3',
			'k4',
			'azimuth',
			'elevation',
			'pointsatx',
			'pointsaty',
			'pointsatz',
			'limitingconeangle',
			'z',
			// Accessibility.
			'role',
			'aria-label',
			'aria-labelledby',
			'aria-describedby',
			'aria-hidden',
			'lang',
		);
	}

	/**
	 * CSS properties a style attribute or a style element may set.
	 *
	 * The presentation attributes above, written the other way round. Nothing
	 * that loads a document, binds behaviour or positions an element outside
	 * its own drawing.
	 *
	 * @return string[]
	 */
	public static function allowed_css_properties() {
		return array(
			'fill',
			'fill-opacity',
			'fill-rule',
			'stroke',
			'stroke-opacity',
			'stroke-width',
			'stroke-linecap',
			'stroke-linejoin',
			'stroke-dasharray',
			'stroke-dashoffset',
			'stroke-miterlimit',
			'opacity',
			'color',
			'display',
			'visibility',
			'overflow',
			'clip-path',
			'clip-rule',
			'mask',
			'filter',
			'marker-start',
			'marker-mid',
			'marker-end',
			'mix-blend-mode',
			'isolation',
			'paint-order',
			'shape-rendering',
			'vector-effect',
			'transform',
			'transform-origin',
			'font-family',
			'font-size',
			'font-style',
			'font-variant',
			'font-weight',
			'font-stretch',
			'letter-spacing',
			'word-spacing',
			'text-anchor',
			'text-decoration',
			'dominant-baseline',
			'alignment-baseline',
			'baseline-shift',
			'writing-mode',
			'direction',
			'white-space',
			'stop-color',
			'stop-opacity',
			'flood-color',
			'flood-opacity',
			'lighting-color',
		);
	}

	/**
	 * Functions a value may call.
	 *
	 * A value is not just a word, it is a small expression language, and the
	 * parentheses in it are calls. Checking the characters is not enough:
	 * expression(alert(1)) is nothing but letters and brackets. So the calls
	 * themselves are named, and a value calling anything else is dropped
	 * whole rather than picked apart.
	 *
	 * @return string[]
	 */
	public static function allowed_css_functions() {
		return array(
			// Referring to another part of this document.
			'url',
			'var',
			// Colour.
			'rgb',
			'rgba',
			'hsl',
			'hsla',
			'hwb',
			'lab',
			'lch',
			'oklab',
			'oklch',
			'color',
			'color-mix',
			// Arithmetic.
			'calc',
			'min',
			'max',
			'clamp',
			// Transforms.
			'matrix',
			'matrix3d',
			'translate',
			'translatex',
			'translatey',
			'translate3d',
			'scale',
			'scalex',
			'scaley',
			'rotate',
			'skew',
			'skewx',
			'skewy',
			// Filter primitives, for the filter property.
			'blur',
			'brightness',
			'contrast',
			'drop-shadow',
			'grayscale',
			'hue-rotate',
			'invert',
			'opacity',
			'saturate',
			'sepia',
		);
	}

	/**
	 * Whether this server can clean SVG files at all.
	 *
	 * Cleaning reads the file with PHP's DOM extension. A server without it
	 * cannot check an SVG, so it takes none.
	 *
	 * @return bool
	 */
	public static function can_clean() {
		return class_exists( '\DOMDocument' );
	}

	/**
	 * Sanitize SVG markup.
	 *
	 * @param string $svg Raw markup.
	 * @return string|\WP_Error Sanitized markup.
	 */
	public static function sanitize( $svg ) {
		$svg = (string) $svg;

		if ( '' === trim( $svg ) ) {
			return new \WP_Error( 'pagecore_svg_empty', __( 'The SVG file is empty.', 'pagecore' ) );
		}

		if ( strlen( $svg ) > self::MAX_BYTES ) {
			return new \WP_Error(
				'pagecore_svg_too_large',
				sprintf(
					/* translators: %s: formatted file size. */
					__( 'The SVG is larger than %s, which is more than an image needs, so it was refused.', 'pagecore' ),
					size_format( self::MAX_BYTES )
				)
			);
		}

		// A gzip magic number is an .svgz in disguise. Compressed SVG is not
		// supported, because supporting it means decompressing an untrusted
		// file before anything has been able to look at it.
		if ( 0 === strncmp( $svg, "\x1f\x8b", 2 ) ) {
			return new \WP_Error(
				'pagecore_svg_compressed',
				__( 'This is a compressed SVG. Save it as a plain .svg file and try again.', 'pagecore' )
			);
		}

		if ( ! self::looks_like_svg( $svg ) ) {
			return new \WP_Error(
				'pagecore_svg_not_svg',
				__( 'This file is named as an SVG but its contents are not one.', 'pagecore' )
			);
		}

		// A doctype or entity declaration is the entry point for billion-laughs
		// and external-entity attacks. Such a document is refused, not repaired.
		if ( preg_match( '/<!DOCTYPE/i', $svg ) || preg_match( '/<!ENTITY/i', $svg ) ) {
			return new \WP_Error( 'pagecore_svg_doctype', __( 'The SVG declares a doctype or entity and was refused.', 'pagecore' ) );
		}

		// Script in any of its plain forms means the file was not made as an
		// icon. It is refused rather than cleaned, so the customer hears of it.
		if ( preg_match( '/<script\b|\son[a-z]+\s*=|javascript\s*:/i', $svg ) ) {
			return new \WP_Error( 'pagecore_svg_script', __( 'This icon contained script, so it was left out to keep your site safe.', 'pagecore' ) );
		}

		// Without PHP's DOM extension nothing can be checked, so nothing is
		// let through. DOM is built on libxml, so this also covers the calls
		// below.
		if ( ! self::can_clean() ) {
			return new \WP_Error(
				'pagecore_svg_dom_missing',
				__( 'SVG icons cannot be checked on this server because PHP’s DOM extension is not installed, so they were not imported.', 'pagecore' )
			);
		}

		$previous = libxml_use_internal_errors( true );

		libxml_clear_errors();

		$document                      = new \DOMDocument();
		$document->preserveWhiteSpace  = false;
		$document->strictErrorChecking = false;

		// LIBXML_NONET blocks every network fetch the parser might attempt, and
		// entities are deliberately left unexpanded.
		$loaded = $document->loadXML( $svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return new \WP_Error( 'pagecore_svg_invalid', __( 'The SVG is not valid XML.', 'pagecore' ) );
		}

		if ( $document->doctype ) {
			return new \WP_Error( 'pagecore_svg_doctype', __( 'The SVG declares a doctype and was refused.', 'pagecore' ) );
		}

		$root = $document->documentElement;

		if ( ! $root || 'svg' !== strtolower( $root->localName ) ) {
			return new \WP_Error( 'pagecore_svg_no_root', __( 'The file has no SVG root element.', 'pagecore' ) );
		}

		if ( $root->namespaceURI && self::NS_SVG !== $root->namespaceURI ) {
			return new \WP_Error( 'pagecore_svg_no_root', __( 'The file has no SVG root element.', 'pagecore' ) );
		}

		self::clean_element( $root );

		if ( ! self::has_drawable_content( $root ) ) {
			return new \WP_Error( 'pagecore_svg_empty_result', __( 'Nothing renderable was left after sanitization.', 'pagecore' ) );
		}

		$clean = $document->saveXML( $root );

		if ( ! is_string( $clean ) || '' === trim( $clean ) ) {
			return new \WP_Error( 'pagecore_svg_write', __( 'The sanitized SVG could not be written.', 'pagecore' ) );
		}

		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $clean;
	}

	/**
	 * Whether markup opens as an SVG document.
	 *
	 * Checked on the bytes rather than on the extension or the media type the
	 * uploader claimed, because both of those are written by whoever sent the
	 * file.
	 *
	 * @param string $markup File contents.
	 * @return bool
	 */
	public static function looks_like_svg( $markup ) {
		$head = substr( (string) $markup, 0, 1024 );

		// Past an XML declaration, a byte order mark and any leading space,
		// the first tag has to be the svg element itself.
		$head = preg_replace( '/^\xEF\xBB\xBF/', '', $head );
		$head = preg_replace( '/<\?xml[^>]*\?>/i', '', (string) $head );
		$head = preg_replace( '/<!--.*?-->/s', '', (string) $head );

		return (bool) preg_match( '/^\s*<svg[\s>]/i', (string) $head );
	}

	/**
	 * Whether a file on disk is an SVG this plugin will handle.
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function is_svg_file( $path ) {
		if ( ! is_string( $path ) || ! is_readable( $path ) ) {
			return false;
		}

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( ! $handle ) {
			return false;
		}

		$head = fread( $handle, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return self::looks_like_svg( (string) $head );
	}

	/**
	 * Sanitize an SVG file in place.
	 *
	 * @param string $path Absolute path to the file.
	 * @return true|\WP_Error
	 */
	public static function sanitize_file( $path ) {
		if ( ! is_string( $path ) || ! is_readable( $path ) ) {
			return new \WP_Error( 'pagecore_svg_unreadable', __( 'The SVG file could not be read.', 'pagecore' ) );
		}

		if ( filesize( $path ) > self::MAX_BYTES ) {
			return new \WP_Error(
				'pagecore_svg_too_large',
				sprintf(
					/* translators: %s: formatted file size. */
					__( 'The SVG is larger than %s, which is more than an image needs, so it was refused.', 'pagecore' ),
					size_format( self::MAX_BYTES )
				)
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$clean = self::sanitize( (string) file_get_contents( $path ) );

		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $path, $clean ) ) {
			return new \WP_Error( 'pagecore_svg_write', __( 'The sanitized SVG could not be written.', 'pagecore' ) );
		}

		return true;
	}

	/**
	 * Keep only what is allowed on one element and everything under it.
	 *
	 * @param \DOMElement $element Element to clean.
	 * @return void
	 */
	private static function clean_element( \DOMElement $element ) {
		// Iterate over a snapshot: removing nodes mutates the live child list.
		$children = array();

		foreach ( $element->childNodes as $child ) {
			$children[] = $child;
		}

		foreach ( $children as $child ) {
			// A comment can hide markup from a reader without hiding it from a
			// parser, and a processing instruction is executable in its own
			// right. Neither draws anything.
			if ( XML_COMMENT_NODE === $child->nodeType || XML_PI_NODE === $child->nodeType ) {
				$element->removeChild( $child );

				continue;
			}

			if ( XML_CDATA_SECTION_NODE === $child->nodeType ) {
				// Only a style element has any use for CDATA, and its contents
				// are rewritten below.
				if ( 'style' !== strtolower( $element->localName ) ) {
					$element->removeChild( $child );
				}

				continue;
			}

			if ( XML_ELEMENT_NODE !== $child->nodeType ) {
				continue;
			}

			$name = strtolower( $child->localName );

			// Anything not on the list goes, with its contents. An element
			// nobody named is one nothing here can reason about, so keeping
			// what is inside it would be keeping the part that was hidden.
			if ( ! in_array( $name, self::ALLOWED_ELEMENTS, true ) ) {
				$element->removeChild( $child );

				continue;
			}

			// An allowed name in another namespace is a different element that
			// happens to share a word, which is exactly how a blocklist is got
			// around.
			if ( $child->namespaceURI && self::NS_SVG !== $child->namespaceURI ) {
				$element->removeChild( $child );

				continue;
			}

			if ( 'style' === $name ) {
				$css = self::clean_css( $child->textContent );

				if ( '' === trim( $css ) ) {
					$element->removeChild( $child );

					continue;
				}

				// Its own attributes are held to the same list as any other
				// element's, or an event handler could ride in on it.
				self::clean_attributes( $child );

				$child->textContent = $css;

				continue;
			}

			self::clean_attributes( $child );
			self::clean_element( $child );
		}

		self::clean_attributes( $element );
	}

	/**
	 * Keep only the allowed attributes on one element.
	 *
	 * @param \DOMElement $element Element.
	 * @return void
	 */
	private static function clean_attributes( \DOMElement $element ) {
		$attributes = array();

		foreach ( $element->attributes as $attribute ) {
			$attributes[] = $attribute;
		}

		$allowed = self::allowed_attributes();
		$tag     = strtolower( $element->localName );

		foreach ( $attributes as $attribute ) {
			$name  = strtolower( $attribute->nodeName );
			$local = strtolower( $attribute->localName );
			$value = (string) $attribute->nodeValue;
			$ns    = $attribute->namespaceURI;

			// href, in either of its two spellings, is judged on its value.
			if ( 'href' === $local && ( ! $ns || self::NS_XLINK === $ns ) ) {
				if ( ! self::is_safe_reference( $value, $tag ) ) {
					$element->removeAttributeNode( $attribute );
				}

				continue;
			}

			// xml:space and xml:lang are the only namespaced attributes kept,
			// and the xmlns declarations the document needs to stay valid.
			if ( $ns && self::NS_XML === $ns ) {
				if ( ! in_array( $local, array( 'space', 'lang' ), true ) ) {
					$element->removeAttributeNode( $attribute );
				}

				continue;
			}

			if ( 'xmlns' === $local || 0 === strpos( $name, 'xmlns:' ) ) {
				// A namespace declaration for anything but SVG and XLink is a
				// door held open for elements that were just removed.
				if ( ! in_array( $value, array( self::NS_SVG, self::NS_XLINK ), true ) ) {
					$element->removeAttributeNode( $attribute );
				}

				continue;
			}

			// Anything else carrying a namespace is foreign, whatever it is
			// called. That covers every on* handler spelled through a prefix.
			if ( $ns && self::NS_SVG !== $ns ) {
				$element->removeAttributeNode( $attribute );

				continue;
			}

			if ( 'style' === $local ) {
				$cleaned = self::clean_css_declarations( $value );

				if ( '' === trim( $cleaned ) ) {
					$element->removeAttributeNode( $attribute );
				} else {
					$attribute->nodeValue = htmlspecialchars( $cleaned, ENT_QUOTES );
				}

				continue;
			}

			if ( ! in_array( $local, $allowed, true ) ) {
				$element->removeAttributeNode( $attribute );

				continue;
			}

			// An allowed attribute with a value that reaches outside the
			// document. fill, filter, clip-path and the rest all take url().
			if ( ! self::is_safe_value( $value ) ) {
				$element->removeAttributeNode( $attribute );
			}
		}
	}

	/**
	 * Whether an allowed attribute's value stays inside the document.
	 *
	 * @param string $value Attribute value.
	 * @return bool
	 */
	private static function is_safe_value( $value ) {
		if ( preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value ) ) {
			return false;
		}

		if ( preg_match( '#(java|vb|live)\s*script\s*:|mocha\s*:|data\s*:|blob\s*:|file\s*:#i', $value ) ) {
			return false;
		}

		// Every call in the value has to be one that was named. This is what
		// stops expression(), which is letters and brackets like any other.
		if ( preg_match_all( '/([A-Za-z][A-Za-z0-9-]*)\s*\(/', $value, $calls ) ) {
			$allowed = self::allowed_css_functions();

			foreach ( $calls[1] as $call ) {
				if ( ! in_array( strtolower( $call ), $allowed, true ) ) {
					return false;
				}
			}
		}

		// url() is how a gradient, mask or filter is referenced, and a
		// fragment is the only target that does not leave the file.
		if ( preg_match_all( '/url\(\s*([\'"]?)([^)]*)\1\s*\)/i', $value, $matches ) ) {
			foreach ( $matches[2] as $target ) {
				if ( 0 !== strpos( trim( $target ), '#' ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Whether a reference may stay in the document.
	 *
	 * Internal fragment references are how gradients, masks and symbols work,
	 * so they are preserved; anything reaching off the document is not, with
	 * one exception that is not a resource load: an inline raster inside an
	 * <image>, which is data the file already carries. A link to anywhere
	 * else, even one somebody would have to click, does not stay: an icon has
	 * no use for one, and no outside address is left in what is imported.
	 *
	 * @param string $value   Reference value.
	 * @param string $element Owning element name.
	 * @return bool
	 */
	private static function is_safe_reference( $value, $element ) {
		$value = trim( $value );

		if ( '' === $value ) {
			return false;
		}

		if ( preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value ) ) {
			return false;
		}

		if ( 0 === strpos( $value, '#' ) ) {
			return (bool) preg_match( '/^#[A-Za-z_][\w.:-]*$/', $value );
		}

		// An inline raster inside an <image> is data, not code. Narrow on
		// purpose: image/svg+xml is excluded, because a nested SVG would go
		// unsanitized behind a base64 wrapper.
		if ( 'image' === $element
			&& preg_match( '#^data:image/(png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+/=\s]+$#i', $value ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Rebuild a stylesheet from the declarations that are allowed.
	 *
	 * Rule by rule, not by deleting the parts that look wrong. At-rules are
	 * dropped whole: @import fetches another document, and the rest are either
	 * useless in a static image or a way to smuggle declarations past a check
	 * that only looked at the top level.
	 *
	 * @param string $css CSS text.
	 * @return string
	 */
	public static function clean_css( $css ) {
		$css = (string) $css;

		if ( '' === trim( $css ) ) {
			return '';
		}

		// Comments can split a keyword in half, so they go before anything is
		// matched rather than after.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = str_replace( array( "\0", '\\' ), '', $css );

		$out = '';

		if ( ! preg_match_all( '/([^{}]+)\{([^{}]*)\}/s', $css, $rules, PREG_SET_ORDER ) ) {
			return '';
		}

		foreach ( $rules as $rule ) {
			$selector = trim( $rule[1] );

			// An at-rule, which this refuses rather than tries to understand.
			if ( '' === $selector || false !== strpos( $selector, '@' ) ) {
				continue;
			}

			if ( ! preg_match( '/^[A-Za-z0-9_\-#.,:()\[\]="\'\s>+~*]+$/', $selector ) ) {
				continue;
			}

			$declarations = self::clean_css_declarations( $rule[2] );

			if ( '' === $declarations ) {
				continue;
			}

			$out .= $selector . '{' . $declarations . '}';
		}

		return $out;
	}

	/**
	 * Rebuild a run of declarations from the properties that are allowed.
	 *
	 * @param string $css Declarations, as found in a style attribute or a rule.
	 * @return string
	 */
	public static function clean_css_declarations( $css ) {
		$css = str_replace( array( "\0", '\\' ), '', (string) $css );
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );

		$allowed = self::allowed_css_properties();
		$kept    = array();

		foreach ( explode( ';', $css ) as $declaration ) {
			if ( ! strpos( $declaration, ':' ) ) {
				continue;
			}

			list( $property, $value ) = explode( ':', $declaration, 2 );

			$property = strtolower( trim( $property ) );
			$value    = trim( $value );

			if ( ! in_array( $property, $allowed, true ) || '' === $value ) {
				continue;
			}

			if ( ! self::is_safe_value( $value ) ) {
				continue;
			}

			// Whatever is left has to look like a value: words, numbers,
			// units, colours, commas and a url(#fragment).
			if ( ! preg_match( '/^[A-Za-z0-9\s#%.,()\'"_\/+-]*$/', $value ) ) {
				continue;
			}

			$kept[] = $property . ':' . $value;
		}

		return $kept ? implode( ';', $kept ) : '';
	}

	/**
	 * Whether anything is left that would actually paint.
	 *
	 * @param \DOMElement $root SVG root.
	 * @return bool
	 */
	private static function has_drawable_content( \DOMElement $root ) {
		foreach ( self::DRAWABLE_ELEMENTS as $name ) {
			if ( $root->getElementsByTagName( $name )->length > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Read an SVG's intrinsic pixel size.
	 *
	 * WordPress cannot measure an SVG, so without this the media library and
	 * the editor treat it as zero by zero and it renders at the wrong size.
	 *
	 * @param string $svg Markup.
	 * @return array Width and height in pixels, zero when unknown.
	 */
	public static function intrinsic_size( $svg ) {
		$size = array(
			'width'  => 0,
			'height' => 0,
		);

		if ( ! preg_match( '/<svg\b[^>]*>/i', (string) $svg, $tag ) ) {
			return $size;
		}

		if ( preg_match( '/\bwidth\s*=\s*["\']([\d.]+)/i', $tag[0], $w )
			&& preg_match( '/\bheight\s*=\s*["\']([\d.]+)/i', $tag[0], $h ) ) {
			$size['width']  = (int) round( (float) $w[1] );
			$size['height'] = (int) round( (float) $h[1] );
		}

		if ( ( ! $size['width'] || ! $size['height'] )
			&& preg_match( '/\bviewBox\s*=\s*["\']\s*[\d.-]+[ ,]+[\d.-]+[ ,]+([\d.]+)[ ,]+([\d.]+)/i', $tag[0], $box ) ) {
			$size['width']  = (int) round( (float) $box[1] );
			$size['height'] = (int) round( (float) $box[2] );
		}

		return $size;
	}
}
