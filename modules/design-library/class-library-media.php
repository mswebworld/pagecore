<?php
/**
 * Bringing a pattern's images with it.
 *
 * A pattern inserted straight from a demo points every image at the demo site.
 * That looks right until the demo moves, goes private or is taken down, and
 * then the customer's page quietly breaks. So each image is copied into this
 * site's own media library on the way in and the markup is rewritten to match.
 *
 * The full import has a rewriter of its own, but it works from an id map built
 * by a whole import run. Inserting one pattern has no run behind it, so this
 * does the smaller job directly.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Copies a pattern's images in and rewrites it to use them.
 */
class Library_Media {

	/**
	 * Attachment meta recording where an image was copied from.
	 *
	 * Lets a second insert of the same pattern reuse the first insert's copy
	 * instead of filling the media library with duplicates.
	 */
	const SOURCE_META = '_pagecore_library_source';

	/**
	 * Block attributes that hold an image address.
	 *
	 * @var string[]
	 */
	private static $url_attributes = array( 'url', 'src', 'mediaLink' );

	/**
	 * Addresses images may be copied from, without trailing slashes.
	 *
	 * A list rather than one address because a pattern does not belong to a
	 * site: it may carry images from any of the hosts the pattern library
	 * names. A page template still passes the single demo it came from.
	 *
	 * @var string[]
	 */
	private $hosts;

	/**
	 * Folders outside an uploads directory that images may be copied from,
	 * trailing slashed.
	 *
	 * Pattern images are not in any site's media library. They sit in a plain
	 * folder beside the pattern files, so "anything under wp-content/uploads"
	 * does not find them and they are named here instead.
	 *
	 * @var string[]
	 */
	private $folders = array();

	/**
	 * Source URL to local attachment id, for this request.
	 *
	 * @var array<string,int>
	 */
	private $imported = array();

	/**
	 * SVG addresses replaced with the placeholder icon, for this request.
	 *
	 * @var array<string,bool>
	 */
	private $placeholders = array();

	/**
	 * Image addresses that could not be copied in and were replaced with the
	 * placeholder image, for this request.
	 *
	 * @var array<string,bool>
	 */
	private $failed = array();

	/**
	 * Constructor.
	 *
	 * @param string|string[] $hosts   One address, or the addresses images may
	 *                                 be copied from.
	 * @param string[]        $folders Addresses of folders images may also be
	 *                                 copied from, uploads or not.
	 */
	public function __construct( $hosts, $folders = array() ) {
		foreach ( (array) $folders as $folder ) {
			$folder = trailingslashit( (string) $folder );

			// The same rule as the hosts below: configuration decides where
			// this site may fetch from, never the markup.
			if ( '/' !== $folder && Trusted_Hosts::is_trusted( $folder ) ) {
				$this->folders[] = $folder;
			}
		}

		$this->hosts = array();

		foreach ( (array) $hosts as $host ) {
			$host = untrailingslashit( (string) $host );

			if ( ! $host ) {
				continue;
			}

			/*
			 * A pattern names the addresses its images live at, and a pattern
			 * came from a file on somebody else's server. So the list is cut
			 * down to hosts this site was configured to fetch from before any
			 * of it is used: a pattern cannot make this site request something
			 * nobody chose, and an image on a host nobody chose is simply left
			 * pointing where it was.
			 */
			if ( ! Trusted_Hosts::is_trusted( $host ) ) {
				Logger::warning(
					'A pattern named an image host this site is not configured to fetch from. It was ignored.',
					array( 'host' => $host ),
					'design-library'
				);

				continue;
			}

			$this->hosts[] = $host;
		}
	}

	/**
	 * Copy in every image the markup uses, and point the markup at the copies.
	 *
	 * An image that cannot be fetched, even after its download is tried again,
	 * becomes the placeholder image rather than being removed or left pointing
	 * at the server it came from, so a pattern with one unreachable image still
	 * inserts and loads nothing from elsewhere. An SVG that is not copied in
	 * becomes the placeholder icon.
	 *
	 * @param string $content Serialized block markup.
	 * @return string Markup using this site's own media.
	 */
	public function localize( $content ) {
		$content = (string) $content;

		if ( '' === trim( $content ) ) {
			return $content;
		}

		$blocks = parse_blocks( $content );
		$blocks = $this->walk( $blocks );

		$content = serialize_blocks( $blocks );

		// Anything the attribute pass did not reach: a background image in a
		// style rule, an <img> written by hand, a link to the full size file.
		$content = $this->replace_remaining_urls( $content );

		$stand_ins = array_merge(
			array_fill_keys( array_keys( $this->placeholders ), Svg_Placeholder::url() ),
			array_fill_keys( array_keys( $this->failed ), Svg_Placeholder::image_url() )
		);

		if ( ! $stand_ins ) {
			return $content;
		}

		// strtr() tries the longest address first, so one address can never
		// be cut short by another.
		$content = strtr( $content, $stand_ins );

		return Svg_Placeholder::detach_ids( $content );
	}

	/**
	 * How many images were copied in.
	 *
	 * @return int
	 */
	public function get_imported_count() {
		return count( array_filter( $this->imported ) );
	}

	/**
	 * How many SVG icons were replaced with the placeholder.
	 *
	 * @return int
	 */
	public function get_placeholder_count() {
		return count( $this->placeholders );
	}

	/**
	 * How many images could not be copied in and show the placeholder image.
	 *
	 * @return int
	 */
	public function get_failed_count() {
		return count( $this->failed );
	}

	/**
	 * How many SVG files the markup would bring into the media library.
	 *
	 * Only files this would copy and has not copied before count: an SVG the
	 * site already holds is reused whatever the SVG setting says.
	 *
	 * @param string $content Serialized block markup.
	 * @return int
	 */
	public function count_svg( $content ) {
		$found = array();

		foreach ( $this->roots() as $root ) {
			if ( preg_match_all( '#' . preg_quote( $root, '#' ) . '[^\s"\'\\\\)]+?\.svg#i', (string) $content, $matches ) ) {
				$found = array_merge( $found, $matches[0] );
			}
		}

		$count = 0;

		foreach ( array_unique( $found ) as $url ) {
			$url = $this->normalize( $url );

			if ( $url && ! $this->find_existing( $url ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * How many files the markup would add to the media library.
	 *
	 * Only files this would copy and has not copied before count: an image the
	 * site already holds is reused, not added. An SVG counts only when it is
	 * to be copied in, not when it becomes the placeholder icon.
	 *
	 * @param string $content  Serialized block markup.
	 * @param bool   $with_svg Whether SVG files would be copied in.
	 * @return int
	 */
	public function count_new_files( $content, $with_svg ) {
		$found = array();

		foreach ( $this->roots() as $root ) {
			$pattern = '#' . preg_quote( $root, '#' )
				. '[^\s"\'\\\\)]+?\.(?:jpg|jpeg|png|gif|webp|avif|svg)#i';

			if ( preg_match_all( $pattern, (string) $content, $matches ) ) {
				$found = array_merge( $found, $matches[0] );
			}
		}

		$count = 0;

		foreach ( array_unique( $found ) as $url ) {
			$url = $this->normalize( $url );

			if ( ! $url || ( ! $with_svg && $this->is_svg( $url ) ) ) {
				continue;
			}

			if ( ! $this->find_existing( $url ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Rewrite a list of blocks and everything inside them.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[]
	 */
	private function walk( $blocks ) {
		foreach ( $blocks as $index => $block ) {
			$blocks[ $index ] = $this->rewrite_block( $block );

			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $index ]['innerBlocks'] = $this->walk( $block['innerBlocks'] );
			}
		}

		return $blocks;
	}

	/**
	 * Rewrite one block's image attributes and the markup that echoes them.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	private function rewrite_block( $block ) {
		$attributes = isset( $block['attrs'] ) && is_array( $block['attrs'] )
			? $block['attrs']
			: array();

		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

		foreach ( self::$url_attributes as $key ) {
			if ( empty( $attributes[ $key ] ) || ! is_string( $attributes[ $key ] ) ) {
				continue;
			}

			$old_url = $attributes[ $key ];
			$new_id  = $this->import( $old_url );

			if ( ! $new_id ) {
				continue;
			}

			$new_url = $this->url_for( $new_id, $name, $attributes );

			if ( ! $new_url ) {
				continue;
			}

			$attributes[ $key ] = $new_url;

			// An image block carries the attachment id beside the address, and
			// the rendered markup repeats it as a wp-image-N class.
			$old_id = isset( $attributes['id'] ) ? (int) $attributes['id'] : 0;

			if ( 'url' === $key && $old_id ) {
				$attributes['id'] = $new_id;

				$block = $this->replace_in_markup(
					$block,
					array(
						'wp-image-' . $old_id => 'wp-image-' . $new_id,
					)
				);
			}

			$block = $this->replace_in_markup( $block, array( $old_url => $new_url ) );

			/*
			 * A library pattern is written with no ids at all, because an id
			 * only means something in the media library it came from. Once the
			 * image is in this site's library it has one, and the block is
			 * given it exactly as the editor would have: the id attribute, and
			 * the wp-image-N class on the image. Without the class the editor
			 * reads the saved markup as not matching the block and offers to
			 * "attempt recovery".
			 */
			if ( 'url' === $key && ! $old_id && in_array( $name, array( 'core/image', 'core/cover' ), true ) ) {
				$attributes['id'] = $new_id;

				$block = $this->add_image_class( $block, $new_url, 'wp-image-' . $new_id );
			}

			if ( 'url' === $key && in_array( $name, array( 'core/image', 'core/cover' ), true ) ) {
				$block = $this->match_image_class( $block, $new_id );
			}
		}

		/*
		 * An image block keeps its address in the markup, not in its
		 * attributes, so the loop above never sees it. Left to the text pass
		 * at the end, the address would be swapped and the id kept, pointing
		 * the block at whatever attachment happens to have that id here.
		 */
		if ( 'core/image' === $name && empty( $attributes['url'] ) ) {
			$old_url = $this->image_src( $block );
			$new_id  = $old_url ? $this->import( $old_url ) : 0;
			$new_url = $new_id ? $this->url_for( $new_id, $name, $attributes ) : '';

			if ( $new_url ) {
				$old_id           = isset( $attributes['id'] ) ? (int) $attributes['id'] : 0;
				$attributes['id'] = $new_id;

				if ( $old_id ) {
					$block = $this->replace_in_markup(
						$block,
						array( 'wp-image-' . $old_id => 'wp-image-' . $new_id )
					);
				}

				$block = $this->replace_in_markup( $block, array( $old_url => $new_url ) );

				if ( ! $old_id ) {
					$block = $this->add_image_class( $block, $new_url, 'wp-image-' . $new_id );
				}

				$block = $this->match_image_class( $block, $new_id );
			}
		}

		$attributes = $this->rewrite_background( $attributes );

		// A gallery holds a list of ids rather than one.
		if ( ! empty( $attributes['ids'] ) && is_array( $attributes['ids'] ) ) {
			$attributes['ids'] = $this->rewrite_id_list( $attributes['ids'] );
		}

		$block['attrs'] = $attributes;

		return $block;
	}

	/**
	 * The address a block should point at for a copied image.
	 *
	 * An image block names the size it shows, and picking an image from the
	 * media library points it at that size's file rather than the original.
	 * Doing the same here keeps an inserted pattern from loading a full size
	 * photograph into a card a few hundred pixels wide.
	 *
	 * @param int    $id         Local attachment id.
	 * @param string $name       Block name.
	 * @param array  $attributes Block attributes.
	 * @return string Empty when the attachment has no address.
	 */
	private function url_for( $id, $name, $attributes ) {
		$size = isset( $attributes['sizeSlug'] ) ? (string) $attributes['sizeSlug'] : '';

		if ( 'core/image' === $name && $size && 'full' !== $size ) {
			$sized = wp_get_attachment_image_url( $id, $size );

			if ( $sized ) {
				return (string) $sized;
			}
		}

		return (string) wp_get_attachment_url( $id );
	}

	/**
	 * Copy in a block's background image and record the attachment it became.
	 *
	 * A background image lives in the block's style attribute rather than in
	 * its markup - WordPress draws it when the page renders - so the attribute
	 * is the only thing to rewrite. The id is what the editor's background
	 * control stores beside the address when an image is chosen from the
	 * media library.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	private function rewrite_background( $attributes ) {
		$image = $attributes['style']['background']['backgroundImage'] ?? null;

		if ( ! is_array( $image ) || empty( $image['url'] ) || ! is_string( $image['url'] ) ) {
			return $attributes;
		}

		$new_id = $this->import( $image['url'] );

		if ( ! $new_id ) {
			return $attributes;
		}

		$new_url = (string) wp_get_attachment_url( $new_id );

		if ( ! $new_url ) {
			return $attributes;
		}

		$image['url']    = $new_url;
		$image['id']     = $new_id;
		$image['source'] = 'file';

		if ( empty( $image['title'] ) ) {
			$image['title'] = (string) get_the_title( $new_id );
		}

		$attributes['style']['background']['backgroundImage'] = $image;

		return $attributes;
	}

	/**
	 * The address of the first image in a block's own markup.
	 *
	 * @param array $block Parsed block.
	 * @return string Empty when there is none.
	 */
	private function image_src( $block ) {
		$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';

		if ( false === strpos( $html, '<img' ) ) {
			return '';
		}

		$tags = new \WP_HTML_Tag_Processor( $html );

		if ( ! $tags->next_tag( 'img' ) ) {
			return '';
		}

		$src = $tags->get_attribute( 'src' );

		return is_string( $src ) ? $src : '';
	}

	/**
	 * Add a class to the image in a block's own markup.
	 *
	 * The image is found by the address it now points at, so a block holding
	 * more than one image only ever marks the one that belongs to the id.
	 *
	 * @param array  $block Parsed block.
	 * @param string $url   Address the image points at.
	 * @param string $class Class to add.
	 * @return array
	 */
	private function add_image_class( $block, $url, $class ) {
		$mark = static function ( $html ) use ( $url, $class ) {
			if ( ! is_string( $html ) || false === strpos( $html, '<img' ) ) {
				return $html;
			}

			$tags = new \WP_HTML_Tag_Processor( $html );

			while ( $tags->next_tag( 'img' ) ) {
				if ( $url === $tags->get_attribute( 'src' ) ) {
					$tags->add_class( $class );
				}
			}

			return $tags->get_updated_html();
		};

		if ( isset( $block['innerHTML'] ) ) {
			$block['innerHTML'] = $mark( $block['innerHTML'] );
		}

		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				$block['innerContent'][ $index ] = $mark( $chunk );
			}
		}

		return $block;
	}

	/**
	 * Make the image's wp-image-N class name the block's own id.
	 *
	 * The editor rebuilds an image or cover block's markup from its attributes
	 * and compares the two, so a class naming another id than the block's is
	 * "unexpected content". A demo can carry one, from an image swapped in the
	 * editor that kept the old class, and copying the image in is the moment
	 * to put it right. Only the block's own markup is touched; the blocks
	 * inside a cover keep theirs.
	 *
	 * @param array $block Parsed block.
	 * @param int   $id    The block's attachment id.
	 * @return array
	 */
	private function match_image_class( $block, $id ) {
		$match = static function ( $html ) use ( $id ) {
			return is_string( $html )
				? preg_replace( '/\bwp-image-\d+\b/', 'wp-image-' . (int) $id, $html )
				: $html;
		};

		if ( isset( $block['innerHTML'] ) ) {
			$block['innerHTML'] = $match( $block['innerHTML'] );
		}

		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				$block['innerContent'][ $index ] = $match( $chunk );
			}
		}

		return $block;
	}

	/**
	 * Map a list of attachment ids onto the local copies, where they exist.
	 *
	 * An id with no copy is kept, because dropping it would silently shorten
	 * the gallery.
	 *
	 * @param array $ids Attachment ids on the demo.
	 * @return array
	 */
	private function rewrite_id_list( $ids ) {
		foreach ( $ids as $index => $id ) {
			$local = $this->local_id_for_remote( (int) $id );

			if ( $local ) {
				$ids[ $index ] = $local;
			}
		}

		return $ids;
	}

	/**
	 * The local copy of a demo attachment, when one has been made this request.
	 *
	 * @param int $remote_id Attachment id on the demo.
	 * @return int Zero when nothing matches.
	 */
	private function local_id_for_remote( $remote_id ) {
		foreach ( $this->imported as $url => $local_id ) {
			if ( ! $local_id ) {
				continue;
			}

			// The demo names its files by id nowhere, so the only link between
			// the two is the address the block carried.
			if ( false !== strpos( $url, '/' . $remote_id . '/' ) ) {
				return (int) $local_id;
			}
		}

		return 0;
	}

	/**
	 * Swap strings inside a block's own markup, not its children's.
	 *
	 * @param array $block        Parsed block.
	 * @param array $replacements Old string to new string.
	 * @return array
	 */
	private function replace_in_markup( $block, $replacements ) {
		$search  = array_keys( $replacements );
		$replace = array_values( $replacements );

		if ( ! empty( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
			$block['innerHTML'] = str_replace( $search, $replace, $block['innerHTML'] );
		}

		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				if ( is_string( $chunk ) ) {
					$block['innerContent'][ $index ] = str_replace( $search, $replace, $chunk );
				}
			}
		}

		return $block;
	}

	/**
	 * Copy in any demo image the attribute pass left behind.
	 *
	 * @param string $content Markup.
	 * @return string
	 */
	private function replace_remaining_urls( $content ) {
		$found = array();

		foreach ( $this->roots() as $root ) {
			$pattern = '#' . preg_quote( $root, '#' )
				. '[^\s"\'\\\\)]+?\.(?:jpg|jpeg|png|gif|webp|avif|svg)#i';

			if ( preg_match_all( $pattern, $content, $matches ) ) {
				$found = array_merge( $found, $matches[0] );
			}
		}

		if ( ! $found ) {
			return $content;
		}

		foreach ( array_unique( $found ) as $url ) {
			$id = $this->import( $url );

			if ( ! $id ) {
				continue;
			}

			$new_url = (string) wp_get_attachment_url( $id );

			if ( $new_url ) {
				$content = str_replace( $url, $new_url, $content );
			}
		}

		return $content;
	}

	/**
	 * Every address prefix an image may be copied from.
	 *
	 * A trusted host's uploads directory, which is where a demo's images are,
	 * and any folder named outright, which is where the pattern images are.
	 *
	 * A demo in a subfolder of a network (example.com/demo) serves its uploads
	 * under the network root as well (example.com/wp-content/uploads/sites/8),
	 * and its pages may use either address, so both count. Same host either
	 * way, so nothing outside what was already trusted becomes reachable.
	 *
	 * @return string[]
	 */
	private function roots() {
		$roots = $this->folders;

		foreach ( $this->hosts as $host ) {
			$roots[] = $host . '/wp-content/uploads/';

			$path = untrailingslashit( (string) wp_parse_url( $host, PHP_URL_PATH ) );

			if ( '' !== $path && strlen( $host ) > strlen( $path ) ) {
				$roots[] = substr( $host, 0, -strlen( $path ) ) . '/wp-content/uploads/';
			}
		}

		return array_values( array_unique( $roots ) );
	}

	/**
	 * Copy one image in, or find the copy already made.
	 *
	 * @param string $url Address on the demo site.
	 * @return int Attachment id, or zero when it is not ours to copy or failed.
	 */
	private function import( $url ) {
		$url = $this->normalize( $url );

		if ( ! $url ) {
			return 0;
		}

		if ( array_key_exists( $url, $this->imported ) ) {
			return (int) $this->imported[ $url ];
		}

		$existing = $this->find_existing( $url );

		if ( $existing ) {
			$this->imported[ $url ] = $existing;

			return $existing;
		}

		$id = $this->sideload( $url );

		// A failure is remembered as zero so one unreachable image is not
		// fetched again for every block that uses it.
		$this->imported[ $url ] = $id;

		return $id;
	}

	/**
	 * Whether an address is an image on the demo this pattern came from.
	 *
	 * Anything else, an icon on a CDN or an address already local, is left
	 * exactly as it is.
	 *
	 * @param string $url Candidate address.
	 * @return string The address, or empty when it is not ours to copy.
	 */
	private function normalize( $url ) {
		$url  = trim( (string) $url );
		$ours = false;

		foreach ( $this->roots() as $root ) {
			if ( 0 === strpos( $url, $root ) ) {
				$ours = true;

				break;
			}
		}

		// A path that climbs out of the folder it was checked against is not
		// in that folder, whatever it starts with.
		if ( $ours && false !== strpos( (string) wp_parse_url( $url, PHP_URL_PATH ), '..' ) ) {
			$ours = false;
		}

		if ( $ours && $this->is_own_upload( $url ) ) {
			$ours = false;
		}

		if ( ! $ours ) {
			return '';
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( ! preg_match( '/\.(jpg|jpeg|png|gif|webp|avif|svg)$/i', $path ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Whether an address is already in this site's own media library.
	 *
	 * A site on the same host as the images it inserts - a demo network
	 * inserting into one of its own sites - would otherwise take the copy it
	 * has just made for another remote image, fetch it from itself and store
	 * it a second time, pointing the block at the duplicate.
	 *
	 * @param string $url Candidate address.
	 * @return bool
	 */
	private function is_own_upload( $url ) {
		$uploads = wp_get_upload_dir();
		$own     = ! empty( $uploads['baseurl'] ) ? trailingslashit( (string) $uploads['baseurl'] ) : '';

		if ( ! $own || 0 !== strpos( $url, $own ) ) {
			return false;
		}

		// The main site's uploads folder also holds every other site's, under
		// sites/N/, and those are somebody else's images.
		if ( is_multisite() && is_main_site() && 0 === strpos( substr( $url, strlen( $own ) ), 'sites/' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * An earlier insert's copy of this image, if there is one.
	 *
	 * @param string $url Address on the demo site.
	 * @return int Attachment id, or zero.
	 */
	private function find_existing( $url ) {
		$found = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				// phpcs:disable WordPress.DB.SlowDBQuery -- One lookup per image inserted, so an image already copied is reused rather than copied again.
				'meta_key'         => self::SOURCE_META,
				'meta_value'       => $url,
				// phpcs:enable
				'suppress_filters' => false,
			)
		);

		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Fetch an image and add it to the media library.
	 *
	 * @param string $url Address on the demo site.
	 * @return int Attachment id, or zero when it could not be fetched.
	 */
	private function sideload( $url ) {
		/*
		 * An SVG is a document, not a picture: it can carry script, event
		 * handlers and references to anywhere. The demo import sanitizes
		 * every one it takes, and inserting a pattern has to hold the same
		 * line.
		 *
		 * Leaving it to WordPress to refuse the upload is not enough. Plenty of
		 * sites already permit SVG because some other plugin says so, and on
		 * one of those the file would be stored exactly as it arrived.
		 */
		if ( $this->is_svg( $url ) ) {
			$id = 0;

			if ( Svg_Support::wanted() ) {
				// Sanitizes on the way in, and puts the filters back afterwards.
				$id = Svg_Support::during(
					function () use ( $url ) {
						return $this->put_in_library( $url );
					}
				);
			} else {
				Logger::info(
					'A pattern icon was replaced with the placeholder icon because SVG icons are not being used on this site.',
					array( 'url' => $url ),
					'design-library'
				);
			}

			/*
			 * An SVG that is not copied in is never left pointing at the
			 * server it came from. It becomes the placeholder icon, which the
			 * person can replace with one of their own.
			 */
			if ( ! $id ) {
				$this->placeholders[ $url ] = true;
			}

			return $id;
		}

		$id = $this->put_in_library( $url );

		// A picture that could not be copied in is not left pointing at the
		// server it came from either. It becomes the placeholder image.
		if ( ! $id ) {
			$this->failed[ $url ] = true;
		}

		return $id;
	}

	/**
	 * Whether an address points at an SVG.
	 *
	 * @param string $url Address on the source site.
	 * @return bool
	 */
	private function is_svg( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		return (bool) preg_match( '/\.svg$/i', $path );
	}

	/**
	 * Fetch a file and add it to the media library.
	 *
	 * @param string $url Address on the source site.
	 * @return int Attachment id, or zero when it could not be fetched.
	 */
	private function put_in_library( $url ) {
		// An attachment takes WordPress's own upload permission, whatever
		// capability PageCore has been given. The prepare route refuses
		// first with a clear message; this is the line nothing gets past.
		if ( ! Capabilities::can( 'upload_files' ) ) {
			return 0;
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$temp = wp_tempnam( $name );

		if ( ! $temp ) {
			return 0;
		}

		$downloaded = pagecore()->http()->download_to_file( $url, $temp, Http::SIZE_MEDIA );

		if ( is_wp_error( $downloaded ) ) {
			wp_delete_file( $temp );

			Logger::warning(
				'A pattern image could not be fetched.',
				array(
					'url'   => $url,
					'error' => $downloaded->get_error_message(),
				),
				'design-library'
			);

			return 0;
		}

		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $temp,
			),
			0
		);

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $temp );

			Logger::warning(
				'A pattern image could not be added to the media library.',
				array(
					'url'   => $url,
					'error' => $id->get_error_message(),
				),
				'design-library'
			);

			return 0;
		}

		update_post_meta( $id, self::SOURCE_META, $url );

		return (int) $id;
	}
}
