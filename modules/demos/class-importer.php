<?php
/**
 * The importer.
 *
 * Advances a run by one batch per call. The browser drives it, but the browser
 * never decides anything: every call re-reads the stored run and works out for
 * itself what comes next.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Runs one step of an import.
 */
class Importer {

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
	 * @param Import_Run $run Run.
	 */
	public function __construct( Import_Run $run ) {
		$this->run    = $run;
		$this->client = new Demo_Client( $run->get( 'home' ) );
	}

	/**
	 * Advance the run by one batch.
	 *
	 * @return array|\WP_Error The run as the browser should see it.
	 */
	public function step() {
		if ( $this->run->is_over() ) {
			return $this->run->to_array();
		}

		$stage = $this->run->get( 'stage' );
		$page  = (int) $this->run->get( 'page', 1 );

		$result = $this->run_stage( $stage, $page );

		if ( is_wp_error( $result ) ) {
			// A stage that cannot be read at all is fatal for the run; a single
			// object that fails is not, and never reaches here.
			$this->run->set( 'state', 'failed' );
			$this->run->log( $result->get_error_message(), 'error' );
			$this->run->set( 'step', (int) $this->run->get( 'step', 0 ) + 1 );
			$this->run->save();
			$this->forget_originals();

			return $result;
		}

		$this->advance( $result );

		$this->run->set( 'step', (int) $this->run->get( 'step', 0 ) + 1 );
		$this->run->save();

		return $this->run->to_array();
	}

	/**
	 * Run one stage for one page.
	 *
	 * @param string $stage Stage name.
	 * @param int    $page  Page number.
	 * @return array|\WP_Error
	 */
	private function run_stage( $stage, $page ) {
		switch ( $stage ) {
			case 'prepare':
				return $this->prepare();

			case 'terms':
				$importer = new Import_Terms( $this->run, $this->client );

				return $importer->run( $page );

			case 'media':
				$importer = new Import_Media( $this->run, $this->client );

				return $importer->run( $page );

			case 'plugin-content':
			case 'patterns':
			case 'content':
			case 'navigation':
			case 'templates':
			case 'styles':
				$importer = new Import_Objects( $this->run, $this->client );

				return $importer->run( $stage, $page );

			case 'rewrite':
				$importer = new Import_Rewrite( $this->run );

				return $importer->run( $page );

			case 'settings':
				$importer = new Import_Settings( $this->run, $this->client );

				return $importer->run( $page );

			case 'finish':
				return $this->finish();
		}

		return new \WP_Error(
			'pagecore_unknown_stage',
			__( 'The import reached a stage it does not know how to run.', 'pagecore' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * First stage: the theme, and the demo already here, before anything is written.
	 *
	 * @return array
	 */
	private function prepare() {
		$this->run->log(
			sprintf(
				/* translators: %s: demo name. */
				__( 'Starting the %s import.', 'pagecore' ),
				$this->run->get( 'demoName' )
			)
		);

		// The theme has to be right before templates or styles are touched.
		// Plugins are never installed or activated here: the wizard has
		// WordPress do that before the run starts, when the customer asked,
		// and content that needs one that is not active is left out and named.
		$installer = new Dependency_Installer( $this->run );

		$theme = (array) $this->run->get( 'theme', array() );

		if ( $theme ) {
			$ready = $installer->ensure_theme( $theme );

			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
		}

		/*
		 * One demo at a time: whatever an earlier import left on this site
		 * goes before this one comes in, and the site is put back to how it
		 * was before that import first.
		 *
		 * An import that was stopped, or that failed, never wrote a record of
		 * itself, so what it changed is only in its own notes. Those are put
		 * back first, newest to oldest, and the record of a finished demo
		 * after them.
		 */
		foreach ( (array) $this->run->get( 'unfinished', array() ) as $id ) {
			$unfinished = Import_Run::load( (string) $id );

			if ( ! $unfinished ) {
				continue;
			}

			Import_Settings::restore( $unfinished );
			Import_Site_Style::restore( $unfinished );

			$unfinished->forget();
		}

		$previous = Import_Record::summary();

		/*
		 * Replacing is not "delete the old demo and import the new one".
		 * It is "put the site back to how it was before the old demo, then
		 * import the new one", and the difference shows up everywhere the
		 * first reading leaves something behind: the old demo's site title
		 * and permalink structure, its front page setting pointing at a
		 * page about to be deleted, and the customer's own Styles record
		 * still holding the old demo's palette.
		 *
		 * So the whole of the previous import is undone first, in the
		 * order its pieces depend on each other, and only then does
		 * anything new get written.
		 */
		Import_Record::restore_settings();
		Import_Record::restore_site_style();

		// remove() restores what the previous import only changed before
		// it deletes what that import created, so the customer's own
		// styles record comes back rather than going with the demo.
		$removed = Provenance::remove();

		Import_Record::forget();

		// Settings were just rewritten, so the rules that were built from
		// them no longer match.
		flush_rewrite_rules( false );

		delete_transient( 'global_styles_' . get_stylesheet() );
		delete_transient( 'gutenberg_global_styles_' . get_stylesheet() );

		if ( $previous && $previous['demoName'] ) {
			$this->run->log(
				sprintf(
					/* translators: 1: previous demo name, 2: number of objects, 3: number of terms. */
					__( 'Put the site back to how it was before the %1$s demo: removed the %2$d items and %3$d terms it imported, with what depended on them, such as their comments and the messages sent through its forms, and restored your settings and styles.', 'pagecore' ),
					$previous['demoName'],
					$removed['posts'],
					$removed['terms']
				)
			);
		} elseif ( $removed['posts'] || $removed['terms'] || ! empty( $removed['restored'] ) ) {
			$this->run->log(
				sprintf(
					/* translators: 1: number of objects, 2: number of terms. */
					__( 'Put the site back to how it was before the earlier demo: removed the %1$d items and %2$d terms it imported, with what depended on them, such as their comments and the messages sent through its forms, and restored your settings and styles.', 'pagecore' ),
					$removed['posts'],
					$removed['terms']
				)
			);
		}

		// A form the earlier demo brought in that is still here, because
		// WPForms was not active or would not delete it, is worth knowing
		// about.
		foreach ( $removed['keptForms'] as $form ) {
			$this->run->skip( $form['title'], Provenance::kept_form_message( $form ), false );
		}

		// So is anything else WordPress would not delete or put back. The new
		// demo still comes in: what was left keeps its stamp for next time.
		$leftover = Provenance::leftover_message( $removed );

		if ( '' !== $leftover ) {
			$this->run->log( $leftover, 'warning' );
		}

		if ( ! empty( $removed['restored'] ) ) {
			$this->run->log(
				sprintf(
					/* translators: %d: number of records. */
					_n(
						'Put back %d record the previous demo had changed rather than created.',
						'Put back %d records the previous demo had changed rather than created.',
						$removed['restored'],
						'pagecore'
					),
					$removed['restored']
				)
			);
		}

		return array(
			'page'       => 1,
			'totalPages' => 1,
			'items'      => array(),
		);
	}

	/**
	 * Last stage: clear caches and settle the site.
	 *
	 * @return array
	 */
	private function finish() {
		flush_rewrite_rules( false );

		delete_transient( 'global_styles_' . get_stylesheet() );
		delete_transient( 'gutenberg_global_styles_' . get_stylesheet() );

		$this->reset_editor_rendering_mode();

		wp_cache_flush();

		// Last, once the theme is in and the content is on the site: the
		// demo's look, from this site's own Style Library.
		Import_Site_Style::apply( $this->run );

		$tally = (array) $this->run->get( 'tally', array() );

		$this->run->set( 'state', 'done' );
		$this->run->set( 'finishedAt', time() );
		$this->run->set( 'rewriteQueue', null );
		$this->forget_originals();

		// The inventory of what this import put on the site. Removing the demo
		// reads it back, so it is written before the run is reported as done.
		$this->run->save();

		Import_Record::write( $this->run );

		$failed = isset( $tally['failed'] ) ? (int) $tally['failed'] : 0;

		$this->run->log(
			$failed
				? sprintf(
					/* translators: 1: imported count, 2: failed count. */
					__( 'Finished. %1$d items imported, %2$d could not be imported.', 'pagecore' ),
					isset( $tally['imported'] ) ? $tally['imported'] : 0,
					$failed
				)
				: sprintf(
					/* translators: %d: imported count. */
					__( 'Finished. %d items imported.', 'pagecore' ),
					isset( $tally['imported'] ) ? $tally['imported'] : 0
				)
		);

		return array(
			'page'       => 1,
			'totalPages' => 1,
			'items'      => array(),
		);
	}

	/**
	 * Forget how the editor was told to display this theme's pages.
	 *
	 * The block editor remembers, per person and per theme, whether a page
	 * opens showing its own blocks or showing the whole template with the
	 * content locked inside it. It is stored as
	 * core.renderingModes[ stylesheet ][ page ].
	 *
	 * An import replaces every page that theme had, so a mode recorded
	 * against it beforehand describes a site that no longer exists. Left
	 * alone it is the difference between opening the imported About page and
	 * seeing its sections, exactly as the demo has them, and seeing Title and
	 * Content with everything folded inside — the same content, presented as
	 * somebody else's site once was. Nobody would connect that to a setting
	 * they touched once, on a different theme, weeks earlier.
	 *
	 * Only the entry for this theme goes. Another theme's preference, and
	 * every other editor preference, is left exactly as it was.
	 *
	 * @return void
	 */
	private function reset_editor_rendering_mode() {
		global $wpdb;

		$stylesheet = get_stylesheet();
		$key        = $wpdb->get_blog_prefix() . 'persisted_preferences';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", $key )
		);

		$cleared = 0;

		foreach ( (array) $rows as $row ) {
			$prefs = maybe_unserialize( $row->meta_value );
			$json  = false;

			// The editor writes this through the REST API, which can leave it
			// as a JSON string rather than a serialized array. Both shapes
			// are read, and each is written back as it was found.
			if ( is_string( $prefs ) && '' !== trim( $prefs ) ) {
				$decoded = json_decode( $prefs, true );

				if ( is_array( $decoded ) ) {
					$prefs = $decoded;
					$json  = true;
				}
			}

			if ( ! is_array( $prefs ) || ! isset( $prefs['core']['renderingModes'][ $stylesheet ] ) ) {
				continue;
			}

			unset( $prefs['core']['renderingModes'][ $stylesheet ] );

			if ( empty( $prefs['core']['renderingModes'] ) ) {
				unset( $prefs['core']['renderingModes'] );
			}

			update_user_meta( (int) $row->user_id, $key, $json ? wp_json_encode( $prefs ) : $prefs );

			++$cleared;
		}

		if ( $cleared ) {
			$this->run->log(
				__( 'Set the editor back to showing page content, so imported pages open the way the demo has them.', 'pagecore' )
			);
		}
	}

	/**
	 * Decide what the run does next.
	 *
	 * @param array $result Page information the stage returned.
	 * @return void
	 */
	private function advance( $result ) {
		if ( 'finish' === $this->run->get( 'stage' ) ) {
			return;
		}

		$page  = isset( $result['page'] ) ? (int) $result['page'] : 1;
		$pages = isset( $result['totalPages'] ) ? (int) $result['totalPages'] : 1;

		$this->run->set( 'totalPages', $pages );

		if ( $page < $pages ) {
			$this->run->set( 'page', $page + 1 );

			return;
		}

		$this->run->next_stage();
	}

	/**
	 * Stop a run without undoing it.
	 *
	 * The wizard lets the step in flight finish before it asks, and the run's
	 * lock turns a stop away while any step is working, so everything imported
	 * so far is recorded and the partial import is exactly as identifiable as a
	 * complete one, and can be removed with one click. A run that has already
	 * finished or failed is left as it is.
	 *
	 * @return array
	 */
	public function cancel() {
		if ( $this->run->is_over() ) {
			return $this->run->to_array();
		}

		$this->run->set( 'state', 'cancelled' );
		$this->run->set( 'finishedAt', time() );
		$this->run->log( __( 'Import cancelled. Everything imported so far is still here, and can be removed in one click.', 'pagecore' ), 'warning' );
		$this->run->save();
		$this->forget_originals();

		return $this->run->to_array();
	}

	/**
	 * Drop the demo markup the objects stages kept for the rewrite stage.
	 *
	 * Only one import runs on a site at a time, so every copy still here is
	 * this run's.
	 *
	 * @return void
	 */
	private function forget_originals() {
		delete_metadata( 'post', 0, Import_Rewrite::META_ORIGINAL, '', true );
	}

	/**
	 * Remove everything this run created, and put the settings back.
	 *
	 * @return array
	 */
	public function undo() {
		/*
		 * Order matters here, and it is the order that makes the rollback
		 * honest rather than approximate.
		 *
		 * remove() restores the records this run changed without creating —
		 * the site's own styles among them — before it deletes the ones it
		 * did create.
		 */
		$removed = Provenance::remove( array( 'run' => $this->run->get_id() ) );

		Import_Settings::restore( $this->run );
		Import_Site_Style::restore( $this->run );

		flush_rewrite_rules( false );

		delete_transient( 'global_styles_' . get_stylesheet() );
		delete_transient( 'gutenberg_global_styles_' . get_stylesheet() );

		wp_cache_flush();

		// The record describes one import: the last one that finished. A run
		// that was stopped never wrote one, so removing it must not throw away
		// the record of a demo imported before it, which is what lets that
		// demo's own settings be put back later.
		$record = Import_Record::summary();

		if ( ! $record || $record['runId'] === $this->run->get_id() ) {
			Import_Record::forget();
		}

		$this->run->forget();

		return $removed;
	}
}
