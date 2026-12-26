<?php
/**
 * Reference rewriting.
 *
 * Imported markup still points at the demo site: attachment ids that mean
 * something else here, and URLs on another domain. This class walks parsed
 * blocks and rewrites those references through the run's id and URL maps.
 *
 * Blocks are parsed and re-serialized rather than string-replaced. A string
 * replace cannot tell two uses of one value apart, so "48" inside an unrelated
 * attribute would be corrupted along with the image id that was meant.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites ids and URLs inside block content.
 */
class Block_Rewriter {

	/**
	 * The run holding the maps.
	 *
	 * @var Import_Run
	 */
	private $run;

	/**
	 * Source site address, without a trailing slash.
	 *
	 * @var string
	 */
	private $source_home;

	/**
	 * This site's address, without a trailing slash.
	 *
	 * @var string
	 */
	private $local_home;

	/**
	 * Address of the source site's themes folder, with a trailing slash.
	 *
	 * @var string
	 */
	private $source_themes;

	/**
	 * Address of this site's themes folder, with a trailing slash.
	 *
	 * @var string
	 */
	private $local_themes;

	/**
	 * Constructor.
	 *
	 * @param Import_Run $run Import run.
	 */
	public function __construct( Import_Run $run ) {
		$this->run         = $run;
		$this->source_home = untrailingslashit( (string) $run->get( 'home' ) );
		$this->local_home  = untrailingslashit( home_url() );

		// Files in the demo's copy of the theme become this site's copy of
		// it, wherever WordPress keeps themes here. Swapping the site address
		// alone gets that wrong where WordPress sits in its own folder or the
		// content folder was moved.
		$this->source_themes = $this->source_home ? $this->source_home . '/wp-content/themes/' : '';
		$this->local_themes  = trailingslashit( get_theme_root_uri() );
	}

	/**
	 * Rewrite a whole document of block markup.
	 *
	 * @param string $content Serialized blocks.
	 * @return string
	 */
	public function rewrite( $content ) {
		if ( '' === trim( (string) $content ) ) {
			return $content;
		}

		if ( ! has_blocks( $content ) ) {
			// Classic content: only the URLs and image classes can be rewritten.
			return $this->rewrite_html( $content );
		}

		$blocks = parse_blocks( $content );

		$blocks = array_map( array( $this, 'rewrite_block' ), $blocks );

		return serialize_blocks( $blocks );
	}

	/**
	 * Rewrite one block and everything inside it.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	private function rewrite_block( $block ) {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

		// Category filters are read from the block as the demo wrote it: the
		// general walk takes a Latest Posts category's id for a post's.
		if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
			$block['attrs'] = Demo_Wire::map_term_filters(
				$name,
				$this->rewrite_attributes( $block['attrs'], self::links_a_term( $block ) ),
				$block['attrs'],
				array( $this->run, 'mapped_term' )
			);
		}

		if ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
			$block['innerHTML'] = $this->rewrite_html( $block['innerHTML'] );
		}

		if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				if ( is_string( $chunk ) ) {
					$block['innerContent'][ $index ] = $this->rewrite_html( $chunk );
				}
			}
		}

		// An image or cover names its attachment twice, as its id and as the
		// image's wp-image-N class, and the editor rejects the block when the
		// two disagree. A demo can carry such a block, so the class is set to
		// the id the block now has.
		if ( in_array( $name, array( 'core/image', 'core/cover' ), true )
			&& isset( $block['attrs']['id'] ) && is_numeric( $block['attrs']['id'] ) && (int) $block['attrs']['id'] > 0 ) {
			$block = $this->match_image_class( $block, (int) $block['attrs']['id'] );
		}

		// The WPForms block names its form by id, held as a string.
		if ( WPForms_Import::BLOCK === $name && isset( $block['attrs']['formId'] ) ) {
			$local = $this->local_form_id( $block['attrs']['formId'] );

			if ( $local !== $block['attrs']['formId'] ) {
				$block['attrs']['formId'] = $local;
			}
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$block['innerBlocks'] = array_map( array( $this, 'rewrite_block' ), $block['innerBlocks'] );
		}

		return $block;
	}

	/**
	 * Whether a block's id is a term's rather than a post's.
	 *
	 * A menu link to a category names it by the same id attribute a link to a
	 * page uses, and only its kind tells the two apart.
	 *
	 * @param array $block Parsed block.
	 * @return bool
	 */
	private static function links_a_term( $block ) {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

		return in_array( $name, array( 'core/navigation-link', 'core/navigation-submenu' ), true )
			&& isset( $block['attrs']['kind'] ) && 'taxonomy' === $block['attrs']['kind'];
	}

	/**
	 * Make the image's wp-image-N class name the block's own id.
	 *
	 * Only the block's own markup is touched; the blocks inside a cover keep
	 * theirs.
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

		if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $index => $chunk ) {
				$block['innerContent'][ $index ] = $match( $chunk );
			}
		}

		return $block;
	}

	/**
	 * Rewrite a block's attributes.
	 *
	 * Walks nested arrays, because style and query attributes hold ids and URLs
	 * several levels down.
	 *
	 * @param array $attributes Attributes.
	 * @param bool  $term_ids   Whether the block's id names a term.
	 * @return array
	 */
	private function rewrite_attributes( $attributes, $term_ids = false ) {
		$id_keys   = Demo_Wire::id_attributes();
		$list_keys = Demo_Wire::id_list_attributes();
		$url_keys  = Demo_Wire::url_attributes();

		foreach ( $attributes as $key => $value ) {
			if ( is_array( $value ) ) {
				if ( in_array( (string) $key, $list_keys, true ) ) {
					$attributes[ $key ] = $this->rewrite_id_list( $value, (string) $key );

					continue;
				}

				$attributes[ $key ] = $this->rewrite_attributes( $value, $term_ids );

				continue;
			}

			if ( in_array( (string) $key, $id_keys, true ) && is_numeric( $value ) ) {
				$local = $this->rewrite_id( (int) $value, (string) $key, $term_ids );

				if ( null === $local ) {
					unset( $attributes[ $key ] );
				} else {
					$attributes[ $key ] = $local;
				}

				continue;
			}

			if ( in_array( (string) $key, $url_keys, true ) && is_string( $value ) ) {
				$attributes[ $key ] = $this->rewrite_url( $value );
			}

			// A block's own CSS (Advanced > Additional CSS) can name a file from
			// the demo, such as a mask or a background picture: the addresses in
			// it are swapped the same way as in the rest of the page.
			if ( 'css' === (string) $key && is_string( $value ) && false !== strpos( $value, 'http' ) ) {
				$attributes[ $key ] = $this->rewrite_url_inside_string( $value );
			}
		}

		return $attributes;
	}

	/**
	 * Rewrite an array of ids.
	 *
	 * @param array  $ids Ids.
	 * @param string $key Attribute name.
	 * @return array
	 */
	private function rewrite_id_list( $ids, $key ) {
		foreach ( $ids as $index => $id ) {
			if ( is_numeric( $id ) ) {
				$ids[ $index ] = $this->rewrite_id( (int) $id, $key );
			}
		}

		return $ids;
	}

	/**
	 * Map one object id.
	 *
	 * @param int    $id       Source id.
	 * @param string $key      Attribute name.
	 * @param bool   $term_ids Whether the block's id names a term.
	 * @return int|null Null when the attribute has to go.
	 */
	private function rewrite_id( $id, $key, $term_ids = false ) {
		if ( $id <= 0 ) {
			return $id;
		}

		$is_term = $term_ids || 'selectedTerms' === $key;
		$local   = $is_term ? $this->run->mapped_term( $id ) : $this->run->mapped_post( $id );

		if ( $local ) {
			return $local;
		}

		/*
		 * A synced pattern or menu block shows the content of whatever post
		 * its ref names, and WordPress does not check what kind of post that
		 * is. A demo's number left as it is would name one of this site's own
		 * posts, so a ref nothing was imported for is taken out. Not set to 0:
		 * the menu block reads 0 as the page being viewed.
		 */
		return 'ref' === $key ? null : $id;
	}

	/**
	 * Map one URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function rewrite_url( $url ) {
		if ( '' === $url ) {
			return $url;
		}

		$map = (array) $this->run->get( 'urlMap', array() );

		if ( isset( $map[ $url ] ) ) {
			return $map[ $url ];
		}

		if ( $this->source_themes && 0 === strpos( $url, $this->source_themes ) ) {
			return $this->local_themes . substr( $url, strlen( $this->source_themes ) );
		}

		// A media file that was not imported, or a page link: move it onto this
		// site so it at least resolves here.
		if ( $this->source_home && 0 === strpos( $url, $this->source_home ) ) {
			return $this->local_home . substr( $url, strlen( $this->source_home ) );
		}

		return $url;
	}

	/**
	 * Rewrite URLs and image classes inside a fragment of HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function rewrite_html( $html ) {
		if ( '' === $html ) {
			return $html;
		}

		$map = (array) $this->run->get( 'urlMap', array() );

		// Exact file URLs first: longest first, so a URL that is a prefix of
		// another cannot claim the wrong match.
		if ( $map ) {
			$sources = array_keys( $map );

			usort(
				$sources,
				static function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);

			foreach ( $sources as $source_url ) {
				if ( false !== strpos( $html, $source_url ) ) {
					$html = str_replace( $source_url, $map[ $source_url ], $html );
				}
			}
		}

		// wp-image-N classes, which WordPress uses to reconnect an img to its
		// attachment. A stale one points at whatever holds that id here.
		$html = preg_replace_callback(
			'/\bwp-image-(\d+)\b/',
			function ( $matches ) {
				$local = $this->run->mapped_post( (int) $matches[1] );

				if ( $local ) {
					return 'wp-image-' . $local;
				}

				return $matches[0];
			},
			$html
		);

		$html = $this->rewrite_form_shortcodes( $html );

		// Theme files first, then anything else still pointing at the demo
		// site, such as an internal link.
		if ( $this->source_themes && false !== strpos( $html, $this->source_themes ) ) {
			$html = str_replace( $this->source_themes, $this->local_themes, $html );
		}

		if ( $this->source_home && false !== strpos( $html, $this->source_home ) ) {
			$html = str_replace( $this->source_home, $this->local_home, $html );
		}

		return $html;
	}

	/**
	 * Point WPForms shortcodes at the forms imported here.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function rewrite_form_shortcodes( $html ) {
		if ( false === stripos( $html, '[' . WPForms_Import::SHORTCODE ) ) {
			return $html;
		}

		return (string) preg_replace_callback(
			'/(\[' . WPForms_Import::SHORTCODE . '(?=[\s\]\/])[^\]]*?\bid=)(["\']?)([^"\'\s\]]*)\2/i',
			function ( $matches ) {
				$local = $this->local_form_id( $matches[3] );
				$local = '' === $local ? '0' : $local;

				if ( $local === $matches[3] ) {
					return $matches[0];
				}

				return $matches[1] . $matches[2] . $local . $matches[2];
			},
			$html
		);
	}

	/**
	 * The local id for a form that a block or shortcode names by its demo id.
	 *
	 * A form this run imported is pointed at. Any other id is cleared, never
	 * left alone: it is the demo's number, and on this site it can belong to
	 * a different form altogether - one of the customer's own - which the
	 * page would then show. With no id, WPForms shows nothing.
	 *
	 * @param mixed $value Form id as the markup holds it.
	 * @return string Local id, or empty.
	 */
	private function local_form_id( $value ) {
		$source = is_scalar( $value ) ? trim( (string) $value ) : '';
		$id     = '' !== $source && ctype_digit( $source ) ? (int) $source : 0;

		if ( $id <= 0 ) {
			return '';
		}

		$mapped = $this->run->mapped_post( $id );

		if ( $mapped && WPForms_Import::POST_TYPE === get_post_type( $mapped ) ) {
			return (string) $mapped;
		}

		// Already this run's form: the page was rewritten once before.
		if ( WPForms_Import::POST_TYPE === get_post_type( $id )
			&& in_array( $id, array_map( 'intval', (array) $this->run->get( 'postMap', array() ) ), true ) ) {
			return (string) $id;
		}

		return '';
	}

	/**
	 * Rewrite a JSON document, such as a global styles record.
	 *
	 * @param string $json JSON text.
	 * @return string
	 */
	public function rewrite_json( $json ) {
		$decoded = json_decode( (string) $json, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return $json;
		}

		$decoded = $this->rewrite_json_node( $decoded );

		$encoded = wp_json_encode( $decoded );

		return false === $encoded ? $json : $encoded;
	}

	/**
	 * Walk a decoded JSON tree rewriting any URL it holds.
	 *
	 * @param mixed $node Node.
	 * @return mixed
	 */
	private function rewrite_json_node( $node ) {
		if ( is_array( $node ) ) {
			foreach ( $node as $key => $value ) {
				$node[ $key ] = $this->rewrite_json_node( $value );
			}

			return $node;
		}

		if ( is_string( $node ) && false !== strpos( $node, 'http' ) ) {
			return $this->rewrite_url_inside_string( $node );
		}

		return $node;
	}

	/**
	 * Rewrite a URL that sits inside a longer string, such as a CSS url().
	 *
	 * @param string $value String.
	 * @return string
	 */
	private function rewrite_url_inside_string( $value ) {
		$map = (array) $this->run->get( 'urlMap', array() );

		foreach ( $map as $source_url => $local_url ) {
			if ( false !== strpos( $value, $source_url ) ) {
				$value = str_replace( $source_url, $local_url, $value );
			}
		}

		if ( $this->source_themes && false !== strpos( $value, $this->source_themes ) ) {
			$value = str_replace( $this->source_themes, $this->local_themes, $value );
		}

		if ( $this->source_home && false !== strpos( $value, $this->source_home ) ) {
			$value = str_replace( $this->source_home, $this->local_home, $value );
		}

		return $value;
	}
}
