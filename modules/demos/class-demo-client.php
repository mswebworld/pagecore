<?php
/**
 * Client for one demo site.
 *
 * Every read of a remote demo goes through here.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a demo site's public endpoints.
 */
class Demo_Client {

	/**
	 * Most pages one stage may say it has.
	 *
	 * Far beyond any demo (10,000 images at five a page), and there only so a
	 * corrupt count cannot keep an import asking forever.
	 */
	const MAX_PAGES = 2000;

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
	 * Fetch the manifest.
	 *
	 * @return array|\WP_Error
	 */
	public function get_manifest() {
		$data = pagecore()->http()->get_json( $this->endpoint( 'demo' ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! is_array( $data ) || empty( $data['format'] ) || ! is_scalar( $data['format'] ) ) {
			return new \WP_Error(
				'pagecore_not_a_demo',
				sprintf(
					/* translators: %s: site address. */
					__( '%s does not publish a PageCore demo.', 'pagecore' ),
					$this->home
				),
				array( 'status' => 502 )
			);
		}

		if ( version_compare( (string) $data['format'], Demo_Wire::FORMAT, '>' ) ) {
			return new \WP_Error(
				'pagecore_format_too_new',
				sprintf(
					/* translators: 1: site address, 2: format version. */
					__( '%1$s publishes demo format %2$s, which this version of PageCore cannot read. Update PageCore.', 'pagecore' ),
					$this->home,
					$data['format']
				),
				array( 'status' => 502 )
			);
		}

		return $data;
	}

	/**
	 * Fetch one page of one stage.
	 *
	 * @param string $stage    Stage name.
	 * @param int    $page     Page number.
	 * @param int    $per_page Page size.
	 * @return array|\WP_Error
	 */
	public function get_stage( $stage, $page = 1, $per_page = 25 ) {
		$page     = max( 1, (int) $page );
		$per_page = max( 1, (int) $per_page );

		$url = add_query_arg(
			array(
				'page'     => $page,
				'per_page' => $per_page,
			),
			$this->endpoint( 'demo/stage/' . sanitize_key( $stage ) )
		);

		$data = pagecore()->http()->get_json( $url );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! self::is_readable_stage( $data, $page, $per_page ) ) {
			return new \WP_Error(
				'pagecore_bad_stage',
				sprintf(
					/* translators: 1: stage name, 2: page number. */
					__( 'The demo returned an unreadable %1$s stage (page %2$d). Nothing from that part was imported. Try again later.', 'pagecore' ),
					$stage,
					$page
				),
				array( 'status' => 502 )
			);
		}

		return $data;
	}

	/**
	 * Whether one page of a stage is what was asked for, before any of it is
	 * written.
	 *
	 * The page has to be the one requested, hold no more items than asked
	 * for, each of them an object, and say how many pages there are. A stage
	 * with nothing in it may say none. Anything else would be imported wrong,
	 * or counted as finished when it is not.
	 *
	 * @param mixed $data     Decoded answer.
	 * @param int   $page     Page requested.
	 * @param int   $per_page Items requested.
	 * @return bool
	 */
	private static function is_readable_stage( $data, $page, $per_page ) {
		if ( ! is_array( $data ) || ! isset( $data['items'], $data['page'], $data['totalPages'] ) ) {
			return false;
		}

		$items = $data['items'];
		$pages = $data['totalPages'];

		if ( ! is_array( $items ) || array_values( $items ) !== $items || count( $items ) > $per_page ) {
			return false;
		}

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				return false;
			}
		}

		if ( ! is_int( $data['page'] ) || $page !== $data['page'] ) {
			return false;
		}

		if ( ! is_int( $pages ) || $pages < 0 || $pages > self::MAX_PAGES || ( 0 === $pages && $items ) ) {
			return false;
		}

		return $page <= max( 1, $pages );
	}

	/**
	 * Download one of the demo's files.
	 *
	 * @param string $url         Absolute file URL on the demo site.
	 * @param string $destination Local path to write to.
	 * @return string|\WP_Error
	 */
	public function download( $url, $destination ) {
		return pagecore()->http()->download_to_file( $url, $destination, Http::SIZE_MEDIA );
	}

	/**
	 * The demo site address.
	 *
	 * @return string
	 */
	public function get_home() {
		return $this->home;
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
