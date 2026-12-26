<?php
/**
 * Reads one demo site's Design Library endpoints.
 *
 * The demos module has a client of its own for the import wire. This one
 * speaks only to the three library routes, so the two can move apart without
 * one breaking the other.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * One demo site, as the library sees it.
 */
class Library_Client {

	/**
	 * Demo site address, without a trailing slash.
	 *
	 * @var string
	 */
	private $home;

	/**
	 * Constructor.
	 *
	 * @param string $home Demo site address.
	 */
	public function __construct( $home ) {
		$this->home = untrailingslashit( (string) $home );
	}

	/**
	 * The demo's index: categories and pages, no markup.
	 *
	 * @return array|\WP_Error
	 */
	public function get_index() {
		$data = pagecore()->http()->get_json( $this->endpoint( 'demo/library' ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		// A format that is not plain text or a number, or pages that are not a
		// list, is not an index this site can read.
		if ( ! is_array( $data ) || empty( $data['format'] ) || ! is_scalar( $data['format'] )
			|| ( isset( $data['pages'] ) && ( ! is_array( $data['pages'] ) || array_values( $data['pages'] ) !== $data['pages'] ) ) ) {
			return new \WP_Error(
				'pagecore_no_library',
				sprintf(
					/* translators: %s: site address. */
					__( '%s does not publish a Design Library.', 'pagecore' ),
					$this->home
				),
				array( 'status' => 502 )
			);
		}

		return $data;
	}

	/**
	 * The markup of one page or pattern on the demo.
	 *
	 * @param int $id Post id on the demo site.
	 * @return array|\WP_Error
	 */
	public function get_content( $id ) {
		$data = pagecore()->http()->get_json(
			$this->endpoint( 'demo/library/content/' . (int) $id )
		);

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		// Block markup is text. Anything else would reach the page as the
		// word "Array" or a stray number. Empty text is a page with nothing
		// on it, which is allowed.
		if ( ! is_array( $data ) || ! isset( $data['content'] ) || ! is_string( $data['content'] ) ) {
			return new \WP_Error(
				'pagecore_no_content',
				__( 'That item could not be read from the demo.', 'pagecore' ),
				array( 'status' => 502 )
			);
		}

		return $data;
	}

	/**
	 * Build an endpoint URL.
	 *
	 * @param string $path Route path under the plugin namespace.
	 * @return string
	 */
	private function endpoint( $path ) {
		return $this->home . '/wp-json/' . PAGECORE_REST_NAMESPACE . '/' . ltrim( $path, '/' );
	}
}
