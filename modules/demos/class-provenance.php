<?php
/**
 * Provenance.
 *
 * Every object an import creates is stamped with the run that created it, the
 * demo it came from and its id on that demo. This is what makes "remove the
 * previous demo" safe: only stamped objects are ever candidates for deletion,
 * so content the customer made cannot be reached by the destructive path.
 *
 * It replaces the idea of importing at fixed post ids, which would have
 * overwritten whatever already occupied those ids.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Stamps, finds and removes imported objects.
 */
class Provenance {

	/**
	 * Stamp a post.
	 *
	 * @param int    $post_id   Local post id.
	 * @param string $run_id    Import run id.
	 * @param string $demo      Demo slug.
	 * @param int    $source_id Id on the demo site.
	 * @param string $home      Demo site address.
	 * @return void
	 */
	public static function stamp_post( $post_id, $run_id, $demo, $source_id, $home ) {
		update_post_meta( $post_id, Demo_Wire::META_RUN, $run_id );
		update_post_meta( $post_id, Demo_Wire::META_DEMO, $demo );
		update_post_meta( $post_id, Demo_Wire::META_SOURCE_ID, (int) $source_id );
		update_post_meta( $post_id, Demo_Wire::META_SOURCE_HOME, $home );
	}

	/**
	 * Record that an import changed an object that was already here.
	 *
	 * The distinction this keeps is the whole of the rollback story. An object
	 * PageCore created can be deleted when the demo is removed, because
	 * deleting it puts the site back. An object that was already here cannot:
	 * the site's own global styles record is one per theme, so a demo does not
	 * add one, it overwrites the one the customer has been editing. Marking
	 * that as created would mean "remove the demo" deleted the customer's
	 * palette, fonts and custom CSS and called it cleaning up.
	 *
	 * So it is stamped as modified, with a copy of what it held, and rollback
	 * puts the copy back instead of deleting the record.
	 *
	 * @param int    $post_id  Local post id.
	 * @param string $run_id   Import run id.
	 * @param string $demo     Demo slug.
	 * @param string $previous The object's content before this run touched it.
	 * @return void
	 */
	public static function stamp_modified( $post_id, $run_id, $demo, $previous ) {
		// Never both. A record that was already here is not one this import
		// created, and the removal path reads exactly that difference.
		if ( get_post_meta( $post_id, Demo_Wire::META_RUN, true ) ) {
			return;
		}

		update_post_meta( $post_id, Demo_Wire::META_MODIFIED_RUN, $run_id );
		update_post_meta( $post_id, Demo_Wire::META_MODIFIED_DEMO, $demo );

		// A record still holding an original keeps it. That is the case when
		// an earlier import's changes could not be put back: what the record
		// holds now is that demo's, and the customer's own is the saved one.
		if ( ! metadata_exists( 'post', $post_id, Demo_Wire::META_PREVIOUS_CONTENT ) ) {
			update_post_meta( $post_id, Demo_Wire::META_PREVIOUS_CONTENT, wp_slash( (string) $previous ) );
		}
	}

	/**
	 * Posts an import changed without creating.
	 *
	 * @param array $args Optional 'run' and 'demo' filters.
	 * @return int[]
	 */
	public static function find_modified( $args = array() ) {
		$ids = self::stamped_post_ids( Demo_Wire::META_MODIFIED_RUN, isset( $args['run'] ) ? $args['run'] : '' );

		if ( ! empty( $args['demo'] ) ) {
			$ids = array_values(
				array_filter(
					$ids,
					static function ( $id ) use ( $args ) {
						return get_post_meta( $id, Demo_Wire::META_MODIFIED_DEMO, true ) === $args['demo'];
					}
				)
			);
		}

		return $ids;
	}

	/**
	 * Put every object an import changed back as it was.
	 *
	 * Nothing is deleted here, ever. These are the customer's records; the
	 * worst this can do is restore content that was already theirs.
	 *
	 * A record that cannot be put back keeps its stamp and its saved original,
	 * so the next attempt can try again.
	 *
	 * @param array $args Optional 'run' and 'demo' filters.
	 * @return array Keys: restored, failed. How many objects were put back,
	 *               and how many could not be.
	 */
	public static function restore_modified( $args = array() ) {
		$restored = 0;
		$failed   = 0;

		foreach ( self::find_modified( $args ) as $post_id ) {
			// Re-check the stamp rather than trusting the query, and refuse to
			// touch anything that also claims to have been created by us.
			if ( ! get_post_meta( $post_id, Demo_Wire::META_MODIFIED_RUN, true )
				|| get_post_meta( $post_id, Demo_Wire::META_RUN, true ) ) {
				continue;
			}

			$previous = get_post_meta( $post_id, Demo_Wire::META_PREVIOUS_CONTENT, true );
			$updated  = is_string( $previous )
				? wp_update_post(
					array(
						'ID'           => (int) $post_id,
						'post_content' => wp_slash( $previous ),
					),
					true
				)
				: null;

			if ( ! $updated || is_wp_error( $updated ) ) {
				Logger::warning( sprintf( 'Could not put back the %1$s #%2$d an import had changed. It keeps its saved original for the next attempt.', get_post_type( $post_id ), $post_id ), array(), 'demos' );

				++$failed;

				continue;
			}

			delete_post_meta( $post_id, Demo_Wire::META_MODIFIED_RUN );
			delete_post_meta( $post_id, Demo_Wire::META_MODIFIED_DEMO );
			delete_post_meta( $post_id, Demo_Wire::META_PREVIOUS_CONTENT );

			++$restored;
		}

		return array(
			'restored' => $restored,
			'failed'   => $failed,
		);
	}

	/**
	 * Stamp a term.
	 *
	 * @param int    $term_id   Local term id.
	 * @param string $run_id    Import run id.
	 * @param string $demo      Demo slug.
	 * @param int    $source_id Id on the demo site.
	 * @param string $home      Demo site address.
	 * @return void
	 */
	public static function stamp_term( $term_id, $run_id, $demo, $source_id, $home ) {
		update_term_meta( $term_id, Demo_Wire::META_RUN, $run_id );
		update_term_meta( $term_id, Demo_Wire::META_DEMO, $demo );
		update_term_meta( $term_id, Demo_Wire::META_SOURCE_ID, (int) $source_id );
		update_term_meta( $term_id, Demo_Wire::META_SOURCE_HOME, $home );
	}

	/**
	 * Post ids created by PageCore, optionally narrowed.
	 *
	 * @param array $args Optional 'run' and 'demo' filters.
	 * @return int[]
	 */
	public static function find_posts( $args = array() ) {
		$ids = self::stamped_post_ids( Demo_Wire::META_RUN, isset( $args['run'] ) ? $args['run'] : '' );

		if ( ! empty( $args['demo'] ) ) {
			$ids = array_values(
				array_filter(
					$ids,
					static function ( $id ) use ( $args ) {
						return get_post_meta( $id, Demo_Wire::META_DEMO, true ) === $args['demo'];
					}
				)
			);
		}

		return $ids;
	}

	/**
	 * Term ids created by PageCore, optionally narrowed.
	 *
	 * @param array $args Optional 'run' and 'demo' filters.
	 * @return int[]
	 */
	public static function find_terms( $args = array() ) {
		global $wpdb;

		$run = isset( $args['run'] ) ? (string) $args['run'] : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Every term with the stamp, whatever its taxonomy; no API reads meta across all of them.
		if ( '' !== $run ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value = %s",
					Demo_Wire::META_RUN,
					$run
				)
			);
		} else {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s",
					Demo_Wire::META_RUN
				)
			);
		}
		// phpcs:enable

		$ids = array_map( 'intval', (array) $ids );

		if ( ! empty( $args['demo'] ) ) {
			$ids = array_values(
				array_filter(
					$ids,
					static function ( $id ) use ( $args ) {
						return get_term_meta( $id, Demo_Wire::META_DEMO, true ) === $args['demo'];
					}
				)
			);
		}

		return $ids;
	}

	/**
	 * Ids of every post carrying a stamp, of any type and in any status.
	 *
	 * Read straight from the meta table: an imported attachment, template or
	 * font face is as much a candidate as a page, and no query API reaches all
	 * of them at once without a type or status list that could miss one.
	 *
	 * @param string $key Stamp meta key.
	 * @param string $run Optional run id the stamp must hold.
	 * @return int[]
	 */
	private static function stamped_post_ids( $key, $run = '' ) {
		global $wpdb;

		$run = (string) $run;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- See above; the result is used once, for a removal or a count.
		if ( '' !== $run ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
					$key,
					$run
				)
			);
		} else {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
					$key
				)
			);
		}
		// phpcs:enable

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * How many objects a previous import left behind.
	 *
	 * @return array
	 */
	public static function summarise() {
		$posts = self::find_posts();
		$terms = self::find_terms();

		$by_type = array();

		foreach ( $posts as $id ) {
			$type = get_post_type( $id );

			if ( ! $type ) {
				continue;
			}

			$by_type[ $type ] = isset( $by_type[ $type ] ) ? $by_type[ $type ] + 1 : 1;
		}

		return array(
			'posts'    => count( $posts ),
			'terms'    => count( $terms ),
			'modified' => count( self::find_modified() ),
			'byType'   => $by_type,
		);
	}

	/**
	 * Delete one form a demo brought in, through WPForms.
	 *
	 * Removing a starter site removes all of it, so the form goes together
	 * with whatever visitors sent through it: WPForms deletes a form's entries
	 * with the form. The confirmation before a replace says so.
	 *
	 * A form is only ever deleted through WPForms. One WPForms cannot be asked
	 * to delete, because it is not active, or that WPForms will not delete, is
	 * left in place, still stamped, so a later cleanup can finish the job the
	 * proper way.
	 *
	 * @param int $form_id Local form id.
	 * @return array|null Null when the form was deleted; otherwise what was kept and why.
	 */
	private static function remove_form( $form_id ) {
		$reason = WPForms_Import::is_active() ? 'refused' : 'inactive';

		if ( 'refused' === $reason && self::delete_imported_form( $form_id ) ) {
			return null;
		}

		$kept = array(
			'id'     => (int) $form_id,
			'title'  => get_the_title( $form_id ),
			'reason' => $reason,
		);

		Logger::warning(
			sprintf(
				'Could not delete the imported WPForms form "%1$s" (#%2$d): %3$s It was left in place.',
				$kept['title'],
				$kept['id'],
				'inactive' === $reason ? 'WPForms is not active.' : 'WPForms did not delete it.'
			),
			array(),
			'demos'
		);

		return $kept;
	}

	/**
	 * Delete a form this plugin brought in, through WPForms.
	 *
	 * WPForms checks that the account may delete forms. Uninstalling from the
	 * command line runs as nobody, so WPForms would refuse and every demo's
	 * form would stay behind. During an uninstall with nobody signed in, and
	 * for this one form only, WPForms is told the answer is yes. Whoever runs
	 * an uninstall from the command line already controls the site; the form
	 * still goes through WPForms, entries and hooks included. Anybody signed
	 * in is asked about as WPForms asks.
	 *
	 * @param int $form_id Local form id, stamped by an import.
	 * @return bool Whether WPForms deleted it.
	 */
	private static function delete_imported_form( $form_id ) {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) || get_current_user_id() ) {
			return WPForms_Import::delete_form( $form_id );
		}

		$allow = static function ( $can, $caps, $id = 0 ) use ( $form_id ) {
			return (int) $id === (int) $form_id && in_array( 'delete_form_single', (array) $caps, true ) ? true : $can;
		};

		add_filter( 'wpforms_current_user_can', $allow, 10, 3 );

		try {
			return WPForms_Import::delete_form( $form_id );
		} finally {
			remove_filter( 'wpforms_current_user_can', $allow, 10 );
		}
	}

	/**
	 * What to tell the customer about an imported form that was left in place.
	 *
	 * @param array $form One entry of remove()'s 'keptForms'.
	 * @return string
	 */
	public static function kept_form_message( $form ) {
		if ( 'inactive' === $form['reason'] ) {
			return sprintf(
				/* translators: %s: form title. */
				__( 'The form "%s" was left in place, because WPForms is not active and a form is only deleted through WPForms.', 'pagecore' ),
				$form['title']
			);
		}

		return sprintf(
			/* translators: %s: form title. */
			__( 'The form "%s" was left in place, because WPForms did not delete it.', 'pagecore' ),
			$form['title']
		);
	}

	/**
	 * Take an import's stamp off a post, so it is the customer's from now on.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function unstamp_post( $post_id ) {
		foreach ( array( Demo_Wire::META_RUN, Demo_Wire::META_DEMO, Demo_Wire::META_SOURCE_ID, Demo_Wire::META_SOURCE_HOME ) as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}

	/**
	 * Delete everything a previous import created.
	 *
	 * Only stamped objects are deleted, so nothing that was not imported can
	 * be picked out here even if the arguments are wrong. What WordPress or
	 * WPForms deletes along with an imported object goes with it: comments on
	 * an imported post, menu items pointing at it, a form's entries.
	 *
	 * The counts are of what is actually gone, checked after each attempt
	 * rather than taken from what the delete call answered. An object that
	 * is still there is logged, counted as failed, and keeps its stamp, so
	 * the next import finds it again.
	 *
	 * @param array $args Optional 'run' and 'demo' filters.
	 * @return array Counts of what was removed; 'failed', 'failedTerms' and
	 *               'notRestored', what could not be deleted or put back; and
	 *               'keptForms': the imported forms that were left in place,
	 *               each with id, title and reason ('inactive' or 'refused').
	 */
	public static function remove( $args = array() ) {
		$removed = array(
			'posts'       => 0,
			'terms'       => 0,
			'restored'    => 0,
			'keptForms'   => array(),
			'failed'      => 0,
			'failedTerms' => 0,
			'notRestored' => 0,
		);

		// Before anything is deleted, put back what was only changed. Doing it
		// first means a failure halfway through deletion still leaves the
		// customer's own records as they found them.
		$restored               = self::restore_modified( $args );
		$removed['restored']    = $restored['restored'];
		$removed['notRestored'] = $restored['failed'];

		$forms = array();

		foreach ( self::find_posts( $args ) as $post_id ) {
			// Re-check the stamp: nothing is deleted on the strength of the
			// query alone, and nothing that was here before the import is a
			// candidate however it came to be listed.
			if ( ! get_post_meta( $post_id, Demo_Wire::META_RUN, true )
				|| get_post_meta( $post_id, Demo_Wire::META_MODIFIED_RUN, true ) ) {
				continue;
			}

			$type = get_post_type( $post_id );

			// Forms go last. Deleting a page that embeds one makes WPForms
			// rewrite the form's list of locations, and on a form already
			// gone that write leaves a stray row behind.
			if ( WPForms_Import::POST_TYPE === $type ) {
				$forms[] = $post_id;

				continue;
			}

			if ( 'attachment' === $type ) {
				wp_delete_attachment( $post_id, true );
			} else {
				wp_delete_post( $post_id, true );
			}

			if ( get_post( $post_id ) ) {
				Logger::warning( sprintf( 'Could not delete the imported %1$s #%2$d. It was left in place.', $type, $post_id ), array(), 'demos' );

				++$removed['failed'];
			} else {
				++$removed['posts'];
			}
		}

		foreach ( $forms as $form_id ) {
			$kept = self::remove_form( $form_id );

			if ( $kept ) {
				$removed['keptForms'][] = $kept;
			} else {
				++$removed['posts'];
			}
		}

		foreach ( self::find_terms( $args ) as $term_id ) {
			if ( ! get_term_meta( $term_id, Demo_Wire::META_RUN, true ) ) {
				continue;
			}

			$term = get_term( $term_id );

			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}

			// A term WordPress refuses, such as the default category, is
			// still there afterwards, whatever the call answered.
			wp_delete_term( $term_id, $term->taxonomy );

			clean_term_cache( $term_id, $term->taxonomy );

			if ( get_term( $term_id, $term->taxonomy ) ) {
				Logger::warning( sprintf( 'Could not delete the imported %1$s term #%2$d. It was left in place.', $term->taxonomy, $term_id ), array(), 'demos' );

				++$removed['failedTerms'];
			} else {
				++$removed['terms'];
			}
		}

		return $removed;
	}

	/**
	 * What a removal could not do, in words, or nothing when it did it all.
	 *
	 * Whatever was left keeps PageCore's stamp, and the next import removes
	 * every stamped object it finds, so that is when it is tried again.
	 *
	 * @param array $removed What remove() returned.
	 * @return string
	 */
	public static function leftover_message( $removed ) {
		$parts = array();
		$left  = (int) $removed['failed'] + (int) $removed['failedTerms'];

		if ( $left ) {
			$parts[] = sprintf(
				/* translators: %d: number of items. */
				_n(
					'%d imported item could not be deleted and was left in place.',
					'%d imported items could not be deleted and were left in place.',
					$left,
					'pagecore'
				),
				$left
			);
		}

		if ( $removed['notRestored'] ) {
			$parts[] = sprintf(
				/* translators: %d: number of records. */
				_n(
					'%d record of yours that the demo had changed could not be put back yet.',
					'%d of your records that the demo had changed could not be put back yet.',
					$removed['notRestored'],
					'pagecore'
				),
				$removed['notRestored']
			);
		}

		if ( ! $parts ) {
			return '';
		}

		$parts[] = __( 'PageCore tries again the next time a demo is imported.', 'pagecore' );

		return implode( ' ', $parts );
	}
}
