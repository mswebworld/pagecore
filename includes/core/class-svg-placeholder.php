<?php
/**
 * The pictures that stand in for an image a page could not bring with it.
 *
 * Whether a site accepts SVG files is its owner's decision. When a pattern, a
 * page or a demo brings SVG icons to a site that has said no, they are not left
 * pointing at the server they came from, where every page view would load them
 * from somebody else's host and the page would break whenever that host
 * changed. Each one becomes this plugin's own placeholder icon instead, which
 * the owner can replace with an icon of their choosing.
 *
 * An image that could not be copied in at all, after its download was tried
 * again, is treated the same way: it becomes the placeholder image, never a
 * broken image and never a picture loaded from the server it came from.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Where the placeholder icon is, and how a block is made to show it.
 */
class Svg_Placeholder {

	/**
	 * The icon, relative to the plugin.
	 */
	const FILE = 'images/svg-placeholder.svg';

	/**
	 * The picture for an image that could not be copied in, relative to the plugin.
	 */
	const IMAGE_FILE = 'images/image-placeholder.svg';

	/**
	 * Address of the placeholder icon.
	 *
	 * @return string
	 */
	public static function url() {
		return PAGECORE_URL . self::FILE;
	}

	/**
	 * Address of the placeholder image.
	 *
	 * @return string
	 */
	public static function image_url() {
		return PAGECORE_URL . self::IMAGE_FILE;
	}

	/**
	 * Whether an address is one of the placeholders.
	 *
	 * @param mixed $url Address.
	 * @return bool
	 */
	private static function is_placeholder( $url ) {
		return is_string( $url ) && in_array( $url, array( self::url(), self::image_url() ), true );
	}

	/**
	 * Whether markup mentions either placeholder.
	 *
	 * @param string $html Markup.
	 * @return bool
	 */
	private static function mentioned_in( $html ) {
		return false !== strpos( $html, self::url() ) || false !== strpos( $html, self::image_url() );
	}

	/**
	 * Take the attachment id off every block now showing a placeholder.
	 *
	 * The icon the placeholder replaced came with the id it had in the media
	 * library it was copied from, written into the block as an id attribute
	 * and onto the image as a wp-image-N class. On this site that number is
	 * some other attachment or none at all, and WordPress would read it as one:
	 * the editor would show that file's details and the front end would hand
	 * the placeholder that file's sizes. So both go, which leaves the block as
	 * it is when an image is given by address rather than chosen from the
	 * media library.
	 *
	 * @param string $content Serialized blocks.
	 * @return string
	 */
	public static function detach_ids( $content ) {
		$content = (string) $content;

		if ( ! self::mentioned_in( $content ) || ! has_blocks( $content ) ) {
			return $content;
		}

		return serialize_blocks( self::walk( parse_blocks( $content ) ) );
	}

	/**
	 * Detach ids in a list of blocks and everything inside them.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[]
	 */
	private static function walk( $blocks ) {
		foreach ( $blocks as $index => $block ) {
			$blocks[ $index ] = self::detach_block( $block );

			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $index ]['innerBlocks'] = self::walk( $block['innerBlocks'] );
			}
		}

		return $blocks;
	}

	/**
	 * Detach the ids on one block, when it shows a placeholder.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	private static function detach_block( $block ) {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		// An image or cover block, by its attribute or by its own markup.
		if ( ( isset( $attrs['url'] ) && self::is_placeholder( $attrs['url'] ) ) || self::markup_shows( $block ) ) {
			unset( $attrs['id'] );

			$block = self::strip_image_classes( $block );
		}

		// A media and text block names its image differently.
		if ( isset( $attrs['mediaUrl'] ) && self::is_placeholder( $attrs['mediaUrl'] ) ) {
			unset( $attrs['mediaId'] );
		}

		// A background image keeps its own id beside its address.
		if ( isset( $attrs['style']['background']['backgroundImage']['url'] )
			&& self::is_placeholder( $attrs['style']['background']['backgroundImage']['url'] ) ) {
			unset( $attrs['style']['background']['backgroundImage']['id'] );
		}

		$block['attrs'] = $attrs;

		return $block;
	}

	/**
	 * Whether a block's own markup holds an image showing a placeholder.
	 *
	 * @param array $block Parsed block.
	 * @return bool
	 */
	private static function markup_shows( $block ) {
		$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';

		if ( ! self::mentioned_in( $html ) ) {
			return false;
		}

		$tags = new \WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag( 'img' ) ) {
			if ( self::is_placeholder( $tags->get_attribute( 'src' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remove the wp-image-N class from every image showing a placeholder.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	private static function strip_image_classes( $block ) {
		$strip = static function ( $html ) {
			if ( ! is_string( $html ) || ! self::mentioned_in( $html ) ) {
				return $html;
			}

			$tags = new \WP_HTML_Tag_Processor( $html );

			while ( $tags->next_tag( 'img' ) ) {
				if ( ! self::is_placeholder( $tags->get_attribute( 'src' ) ) ) {
					continue;
				}

				foreach ( iterator_to_array( $tags->class_list() ) as $class ) {
					if ( preg_match( '/^wp-image-\d+$/', $class ) ) {
						$tags->remove_class( $class );
					}
				}
			}

			return $tags->get_updated_html();
		};

		if ( isset( $block['innerHTML'] ) ) {
			$block['innerHTML'] = $strip( $block['innerHTML'] );
		}

		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				$block['innerContent'][ $index ] = $strip( $chunk );
			}
		}

		return $block;
	}
}
