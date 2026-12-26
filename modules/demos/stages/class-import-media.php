<?php
/**
 * Media stage.
 *
 * Copies the demo's files into this site's media library, records the local id
 * and URL for each one, and honours the customer's SVG decision by importing
 * one member of each SVG/PNG pair and never both.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Imports attachments.
 */
class Import_Media {

	/**
	 * Files fetched per request. Media is the expensive stage, so batches are
	 * small; the browser makes more of them.
	 */
	const BATCH = 5;

	/**
	 * The run.
	 *
	 * @var Import_Run
	 */
	private $run;

	/**
	 * The demo client.
	 *
	 * @var Demo_Client
	 */
	private $client;

	/**
	 * Constructor.
	 *
	 * @param Import_Run  $run    Run.
	 * @param Demo_Client $client Client.
	 */
	public function __construct( Import_Run $run, Demo_Client $client ) {
		$this->run    = $run;
		$this->client = $client;
	}

	/**
	 * Import one batch.
	 *
	 * @param int $page Page of the source stage to fetch.
	 * @return array|\WP_Error Page information.
	 */
	public function run( $page ) {
		$payload = $this->client->get_stage( 'media', $page, self::BATCH );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$svg_choice = $this->run->decision( 'svg', 'png' );

		$this->require_media_functions();

		$import = function () use ( $payload, $svg_choice ) {
			foreach ( $payload['items'] as $item ) {
				$this->import_one( $item, $svg_choice );

				$this->run->advance();
			}
		};

		if ( 'png' === $svg_choice ) {
			$import();
		} else {
			// The SVG type is let through for exactly as long as this batch
			// takes, and every SVG in it is sanitized before it is stored.
			Svg_Support::during( $import );
		}

		// Once every file has been seen, the pairs can be resolved: a reference
		// to a vector that was not imported now resolves to the one that was.
		if ( (int) $payload['page'] >= (int) $payload['totalPages'] ) {
			$this->run->resolve_aliases();
		}

		return $payload;
	}

	/**
	 * Import one attachment.
	 *
	 * @param array  $item       Media item from the wire.
	 * @param string $svg_choice One of enable, once, png.
	 * @return void
	 */
	private function import_one( $item, $svg_choice ) {
		$source_id = (int) $item['id'];
		$mime      = isset( $item['mime'] ) && is_scalar( $item['mime'] ) ? strtolower( (string) $item['mime'] ) : '';
		$filename  = isset( $item['filename'] ) && is_scalar( $item['filename'] )
			? sanitize_file_name( (string) $item['filename'] )
			: '';

		/*
		 * The media type the demo claims decides what this site will take.
		 * Anything outside the list is refused before a byte is fetched, so a
		 * demo cannot put a file type nobody planned for into the library, and
		 * the type is checked again by WordPress against the file itself once
		 * it has been downloaded.
		 */
		if ( ! in_array( $mime, Demo_Wire::importable_mime_types(), true ) ) {
			$this->run->skip(
				$filename ? $filename : (string) $source_id,
				sprintf(
					/* translators: 1: file name, 2: media type. */
					__( '%1$s was left out. PageCore does not import %2$s files.', 'pagecore' ),
					$filename ? $filename : __( 'A file', 'pagecore' ),
					$mime ? $mime : __( 'unknown', 'pagecore' )
				),
				false
			);

			return;
		}

		if ( '' === $filename ) {
			$this->run->skip(
				(string) $source_id,
				__( 'The demo sent a file with no usable name, so it was left out.', 'pagecore' ),
				false
			);

			return;
		}

		$item['filename'] = $filename;

		$is_svg      = 'image/svg+xml' === $mime;
		$is_pair_png = ! empty( $item['svgSourceId'] );

		if ( $is_svg && 'png' === $svg_choice ) {
			if ( ! empty( $item['pngFallbackId'] ) ) {
				// The PNG twin is in this same list, so record the substitution
				// and let it be imported on its own turn.
				$this->run->alias( $source_id, (int) $item['pngFallbackId'], $item['url'] );
				// Exactly what the customer asked for, so it is not reported.
				$this->run->skip(
					$item['filename'],
					__( 'Used the PNG version instead, as you chose.', 'pagecore' )
				);

				return;
			}

			// No PNG twin. The placeholder icon takes its place, so the page
			// neither loads it from the demo nor shows a broken image, and the
			// customer is told so they can put an icon of their own there.
			$this->placeholder( $item, Svg_Placeholder::url() );

			$this->run->skip(
				$item['filename'],
				__( 'This icon is only available as an SVG, and SVG was declined, so a placeholder icon is shown in its place. Replace it with an icon of your own.', 'pagecore' ),
				false
			);

			return;
		}

		if ( $is_pair_png && 'png' !== $svg_choice ) {
			// The SVG twin is being imported, so its PNG stand-in is not needed.
			$this->run->alias( $source_id, (int) $item['svgSourceId'], $item['url'] );
			$this->run->skip(
				$item['filename'],
				__( 'The SVG version was imported instead.', 'pagecore' )
			);

			return;
		}

		$existing = $this->find_by_checksum( $item );

		if ( $existing ) {
			$this->run->map_post( $source_id, $existing );
			$this->map_url( $item, $existing );
			// Reusing a file the site already has is the right outcome, not a
			// shortfall, so it is counted but not reported.
			$this->run->skip(
				$item['filename'],
				__( 'Already in the media library.', 'pagecore' )
			);

			return;
		}

		$local_id = $this->sideload( $item );

		if ( is_wp_error( $local_id ) ) {
			/*
			 * The download was already tried again. A picture that still could
			 * not be copied in is not left pointing at the demo, and does not
			 * show as a broken image: a placeholder takes its place, for the
			 * customer to replace. Any other file keeps its address on this site.
			 */
			$stand_in = '';

			if ( $is_svg ) {
				$stand_in = Svg_Placeholder::url();
			} elseif ( 0 === strpos( $mime, 'image/' ) ) {
				$stand_in = Svg_Placeholder::image_url();
			}

			if ( '' !== $stand_in ) {
				$this->placeholder( $item, $stand_in );

				$this->run->fail(
					$item['filename'],
					sprintf(
						/* translators: 1: file name, 2: reason. */
						__( 'Could not import %1$s, so a placeholder is shown in its place. Replace it with an image of your own. Reason: %2$s', 'pagecore' ),
						$item['filename'],
						$local_id->get_error_message()
					)
				);

				return;
			}

			$this->run->fail(
				$item['filename'],
				sprintf(
					/* translators: 1: name of the file, page or other item that failed, 2: reason. */
					__( 'Could not import %1$s: %2$s', 'pagecore' ),
					$item['filename'],
					$local_id->get_error_message()
				)
			);

			return;
		}

		$this->run->map_post( $source_id, $local_id );
		$this->map_url( $item, $local_id );
		$this->run->tally( 'imported' );
	}

	/**
	 * Fetch and store one file.
	 *
	 * @param array $item Media item.
	 * @return int|\WP_Error Local attachment id.
	 */
	private function sideload( $item ) {
		if ( empty( $item['url'] ) ) {
			return new \WP_Error( 'pagecore_no_url', __( 'The demo did not give an address for this file.', 'pagecore' ) );
		}

		$temp = wp_tempnam( $item['filename'] );

		if ( ! $temp ) {
			return new \WP_Error( 'pagecore_tempfile', __( 'A temporary file could not be created.', 'pagecore' ) );
		}

		$downloaded = $this->client->download( $item['url'], $temp );

		if ( is_wp_error( $downloaded ) ) {
			wp_delete_file( $temp );

			return $downloaded;
		}

		$file_array = array(
			'name'     => $item['filename'],
			'tmp_name' => $temp,
		);

		/*
		 * media_handle_sideload moves the file into uploads, checks the type
		 * against the file rather than against what the demo said, and builds
		 * _wp_attached_file and _wp_attachment_metadata from the bytes that
		 * actually arrived. That is the only way those two are ever written
		 * here. The demo's own copies of them are refused on the way in: they
		 * describe a file on another server, and believing them would leave
		 * this site holding an attachment pointing at a path it never wrote.
		 */
		$attachment_id = media_handle_sideload(
			$file_array,
			0,
			null,
			array(
				'post_title'   => isset( $item['title'] ) && is_scalar( $item['title'] )
					? sanitize_text_field( (string) $item['title'] )
					: $item['filename'],
				'post_name'    => isset( $item['slug'] ) && is_scalar( $item['slug'] )
					? sanitize_title( (string) $item['slug'] )
					: '',
				'post_excerpt' => isset( $item['caption'] ) && is_scalar( $item['caption'] )
					? Block_Sanitizer::sanitize_html( (string) $item['caption'] )
					: '',
				'post_content' => isset( $item['description'] ) && is_scalar( $item['description'] ) && ! self::is_bare_url( (string) $item['description'] )
					? Block_Sanitizer::sanitize_html( (string) $item['description'] )
					: '',
				'post_date'    => $this->clean_date( isset( $item['date'] ) ? $item['date'] : '' ),
			)
		);

		if ( file_exists( $temp ) ) {
			wp_delete_file( $temp );
		}

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		$attachment_id = (int) $attachment_id;

		$this->ensure_metadata( $attachment_id );

		if ( ! empty( $item['alt'] ) && is_scalar( $item['alt'] ) ) {
			update_post_meta(
				$attachment_id,
				'_wp_attachment_image_alt',
				sanitize_text_field( (string) $item['alt'] )
			);
		}

		if ( ! empty( $item['checksum'] ) && is_scalar( $item['checksum'] ) ) {
			$checksum = preg_replace( '/[^a-f0-9]/i', '', (string) $item['checksum'] );

			if ( $checksum ) {
				update_post_meta( $attachment_id, '_pagecore_checksum', $checksum );
			}
		}

		$refused = Import_Meta::apply_to_post(
			$attachment_id,
			isset( $item['meta'] ) ? (array) $item['meta'] : array(),
			'attachment'
		);

		if ( $refused ) {
			Logger::info(
				sprintf(
					'Refused %1$d meta key(s) on imported attachment #%2$d: %3$s',
					count( $refused ),
					$attachment_id,
					implode( ', ', $refused )
				),
				array(),
				'demos'
			);
		}

		Provenance::stamp_post(
			$attachment_id,
			$this->run->get_id(),
			$this->run->get( 'demo' ),
			(int) $item['id'],
			$this->run->get( 'home' )
		);

		return (int) $attachment_id;
	}

	/**
	 * Make sure the attachment's metadata was built here, from the local file.
	 *
	 * media_handle_sideload generates it, but a host that cannot read the file
	 * back, or an image library that refuses the format, can leave it empty.
	 * An attachment with no metadata renders at the wrong size and cannot be
	 * cleaned up properly, and the answer is to generate it again locally,
	 * never to accept the demo's copy.
	 *
	 * @param int $attachment_id Local attachment id.
	 * @return void
	 */
	private function ensure_metadata( $attachment_id ) {
		$existing = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );

		if ( is_array( $existing ) && $existing ) {
			return;
		}

		$file = get_attached_file( $attachment_id );

		if ( ! $file || ! file_exists( $file ) ) {
			return;
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $file );

		if ( is_array( $metadata ) && $metadata ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}
	}

	/**
	 * A date the wire is allowed to set.
	 *
	 * @param mixed $date Value from the wire.
	 * @return string Empty when it is not a date, which means "now".
	 */
	private function clean_date( $date ) {
		$date = is_scalar( $date ) ? trim( (string) $date ) : '';

		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) ? $date : '';
	}

	/**
	 * Find a file already in the library with the same contents.
	 *
	 * Stops a re-run from multiplying files.
	 *
	 * @param array $item Media item.
	 * @return int Local id, or zero.
	 */
	private function find_by_checksum( $item ) {
		if ( empty( $item['checksum'] ) || ! is_scalar( $item['checksum'] ) ) {
			return 0;
		}

		$checksum = preg_replace( '/[^a-f0-9]/i', '', (string) $item['checksum'] );

		if ( ! $checksum ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed lookup per file while an import runs; the answer changes as files arrive, so it is not cached.
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_pagecore_checksum' AND meta_value = %s LIMIT 1",
				$checksum
			)
		);

		return $id && get_post( $id ) ? (int) $id : 0;
	}

	/**
	 * Record the source URL to local URL mapping for this file.
	 *
	 * The demo's markup can show a resized copy rather than the file itself:
	 * an image inserted at Large size names photo-1024x683.webp. WordPress made
	 * the same sizes here when the file arrived, so each copy's address on the
	 * demo is mapped to the copy of the same size on this site.
	 *
	 * @param array $item     Media item.
	 * @param int   $local_id Local attachment id.
	 * @return void
	 */
	private function map_url( $item, $local_id ) {
		$local_url = wp_get_attachment_url( $local_id );

		if ( ! $local_url || empty( $item['url'] ) ) {
			return;
		}

		$this->run->map_url( $item['url'], $local_url );

		$meta = wp_get_attachment_metadata( $local_id );

		if ( empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
			return;
		}

		// Resized copies are named after the original, not a "-scaled" file.
		$source_dir  = dirname( (string) $item['url'] );
		$source_name = preg_replace( '/-scaled$/', '', pathinfo( (string) $item['url'], PATHINFO_FILENAME ) );
		$local_dir   = dirname( $local_url );

		foreach ( $meta['sizes'] as $size ) {
			if ( empty( $size['file'] ) || empty( $size['width'] ) || empty( $size['height'] ) ) {
				continue;
			}

			$this->run->map_url(
				$source_dir . '/' . $source_name . '-' . (int) $size['width'] . 'x' . (int) $size['height'] . '.' . pathinfo( (string) $size['file'], PATHINFO_EXTENSION ),
				$local_dir . '/' . $size['file']
			);
		}
	}

	/**
	 * Whether a description is nothing but a web address.
	 *
	 * WordPress writes the file's own address into the description of an
	 * image it crops, such as a site icon. On this site that would be the
	 * demo's address, so such a description is left empty instead.
	 *
	 * @param string $text Description from the demo.
	 * @return bool
	 */
	private static function is_bare_url( $text ) {
		$text = trim( $text );

		return '' !== $text && ! preg_match( '/\s/', $text ) && (bool) preg_match( '#^https?://#i', $text );
	}

	/**
	 * Show a placeholder wherever the demo used a picture that was not
	 * imported.
	 *
	 * The rewrite stage swaps the address, and takes the demo's attachment id
	 * off every block that ends up showing the placeholder.
	 *
	 * @param array  $item     Media item.
	 * @param string $stand_in Address of the placeholder to show.
	 * @return void
	 */
	private function placeholder( $item, $stand_in ) {
		if ( ! empty( $item['url'] ) && is_string( $item['url'] ) ) {
			$this->run->map_url( $item['url'], $stand_in );
		}
	}

	/**
	 * Load the admin file handling functions this stage needs.
	 *
	 * @return void
	 */
	private function require_media_functions() {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
	}
}
