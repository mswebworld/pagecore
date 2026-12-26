<?php
/**
 * Rewrite stage.
 *
 * One pass over everything this run created, reconnecting each reference in
 * the demo's own markup through the completed id and URL maps. It runs after
 * every object exists, because a reference can point forwards as easily as
 * backwards.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reconnects imported content to the objects it points at.
 */
class Import_Rewrite {

	/**
	 * Objects rewritten per request.
	 */
	const BATCH = 15;

	/**
	 * Meta key holding an object's markup as the demo sent it, until the
	 * import finishes.
	 */
	const META_ORIGINAL = '_pagecore_source_content';

	/**
	 * The run.
	 *
	 * @var Import_Run
	 */
	private $run;

	/**
	 * Constructor.
	 *
	 * @param Import_Run $run Run.
	 */
	public function __construct( Import_Run $run ) {
		$this->run = $run;
	}

	/**
	 * Rewrite one batch.
	 *
	 * @param int $page Page number.
	 * @return array Page information in the same shape as a source stage.
	 */
	public function run( $page ) {
		$all = $this->run->get( 'rewriteQueue', null );

		if ( null === $all ) {
			// Everything created by this run, attachments excluded: an image
			// holds no references to rewrite.
			// Records this run changed without creating need rewriting too:
			// the site's own styles record holds the demo's image addresses
			// once the styles stage has written to it.
			$candidates = array_unique(
				array_merge(
					Provenance::find_posts( array( 'run' => $this->run->get_id() ) ),
					Provenance::find_modified( array( 'run' => $this->run->get_id() ) )
				)
			);

			$all = array_values(
				array_filter(
					$candidates,
					static function ( $id ) {
						return 'attachment' !== get_post_type( $id );
					}
				)
			);

			$this->run->set( 'rewriteQueue', $all );
		}

		$total  = count( $all );
		$offset = ( max( 1, (int) $page ) - 1 ) * self::BATCH;
		$slice  = array_slice( $all, $offset, self::BATCH );

		$rewriter = new Block_Rewriter( $this->run );

		foreach ( $slice as $post_id ) {
			$this->rewrite_post( $post_id, $rewriter );

			$this->run->advance();
		}

		return array(
			'page'       => (int) $page,
			'totalPages' => max( 1, (int) ceil( $total / self::BATCH ) ),
			'total'      => $total,
			'items'      => $slice,
		);
	}

	/**
	 * Rewrite one object.
	 *
	 * @param int               $post_id  Local post id.
	 * @param Block_Rewriter $rewriter Rewriter.
	 * @return void
	 */
	private function rewrite_post( $post_id, Block_Rewriter $rewriter ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return;
		}

		// A form is WPForms' own JSON, not markup. It was rebuilt for this
		// site when it was imported and holds nothing left to rewrite.
		if ( WPForms_Import::POST_TYPE === $post->post_type ) {
			return;
		}

		$is_styles = 'wp_global_styles' === $post->post_type;

		// From the demo's own markup where it was kept. The saved content
		// already has this site's numbers in it, and one of those can be a
		// demo's number too, which a second pass would translate again.
		$source = metadata_exists( 'post', $post_id, self::META_ORIGINAL )
			? (string) get_post_meta( $post_id, self::META_ORIGINAL, true )
			: $post->post_content;

		$content = $is_styles
			? Global_Styles::normalize( $rewriter->rewrite_json( $source ) )
			: Svg_Placeholder::detach_ids( $rewriter->rewrite( $source ) );

		// An empty answer for a styles record means it could not be read, and
		// what is already saved stays.
		if ( $content !== $post->post_content && ! ( $is_styles && '' === $content ) ) {
			// Saved the way the import first saved it, so a demo's map
			// survives for a network site administrator too.
			Import_Objects::with_embeds(
				static function () use ( $post_id, $content ) {
					return wp_update_post(
						array(
							'ID'           => $post_id,
							'post_content' => wp_slash( $content ),
						)
					);
				}
			);
		}

		$this->apply_thumbnail( $post_id );
		$this->rewrite_parent( $post );
	}

	/**
	 * Turn the recorded source featured image id into the local one.
	 *
	 * @param int $post_id Local post id.
	 * @return void
	 */
	private function apply_thumbnail( $post_id ) {
		$pending = (int) get_post_meta( $post_id, '_pagecore_pending_thumbnail', true );

		if ( ! $pending ) {
			return;
		}

		$local = $this->run->mapped_post( $pending );

		if ( $local ) {
			update_post_meta( $post_id, '_thumbnail_id', $local );
		}

		delete_post_meta( $post_id, '_pagecore_pending_thumbnail' );
	}

	/**
	 * Attach a child to a parent that had not been imported yet.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	private function rewrite_parent( \WP_Post $post ) {
		/*
		 * Only objects carrying the pending marker are touched. The import
		 * sets post_parent directly whenever it already knows the local id,
		 * and records the demo's own id here when it does not.
		 *
		 * This used to read post_parent and translate it if it happened to
		 * match a source id, which is a guess that cannot be made safely: a
		 * source id and a local id are both just numbers, and where they
		 * overlap an already-correct parent is translated a second time. That
		 * attached every imported font face to the wrong font family, so
		 * every family ended up with no faces and none of the demo's fonts
		 * loaded.
		 */
		$pending = (int) get_post_meta( $post->ID, '_pagecore_pending_parent', true );

		if ( ! $pending ) {
			return;
		}

		$mapped = $this->run->mapped_post( $pending );

		if ( $mapped && $mapped !== (int) $post->post_parent ) {
			// WordPress saves the content again here too.
			$post_id = $post->ID;

			Import_Objects::with_embeds(
				static function () use ( $post_id, $mapped ) {
					return wp_update_post(
						array(
							'ID'          => $post_id,
							'post_parent' => $mapped,
						)
					);
				}
			);
		}

		delete_post_meta( $post->ID, '_pagecore_pending_parent' );
	}
}
