<?php
/**
 * One import run.
 *
 * Holds everything that has to survive between the browser's batched requests:
 * where the run has got to, the id map built so far, the options it changed,
 * and the log. Because it is stored rather than held in memory, a run survives
 * a closed tab and can be resumed or removed cleanly.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Persistent state for an import.
 */
class Import_Run {

	/**
	 * Option name prefix. One option per run.
	 */
	const OPTION_PREFIX = 'pagecore_import_run_';

	/**
	 * Option holding the id of the run to offer on the next admin load.
	 */
	const CURRENT_OPTION = 'pagecore_import_current';

	/**
	 * Lock name prefix. One lock per run, while a request is working on it.
	 */
	const LOCK_PREFIX = 'pagecore_import_lock_';

	/**
	 * How long a lock is honoured when the request that took it never let go.
	 *
	 * A request that ends, even in a fatal error, lets go itself. Only one whose
	 * process is killed outright leaves its lock behind, and the run can be
	 * taken again after this long, as with WordPress's own update lock.
	 */
	const LOCK_TIMEOUT = 15 * MINUTE_IN_SECONDS;

	/**
	 * Stages in the order they run.
	 *
	 * The object stages come first, then one rewrite pass over everything once
	 * the id map is complete, then settings, which point at pages.
	 */
	const PLAN = array(
		'prepare',
		'terms',
		'plugin-content',
		'media',
		'patterns',
		'content',
		'navigation',
		'templates',
		'styles',
		'rewrite',
		'settings',
		'finish',
	);

	/**
	 * Entries kept in the run log.
	 */
	const MAX_LOG = 400;

	/**
	 * Run id.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Run data.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Constructor.
	 *
	 * @param string $id   Run id.
	 * @param array  $data Run data.
	 */
	private function __construct( $id, $data ) {
		$this->id   = $id;
		$this->data = $data;
	}

	/**
	 * Start a new run.
	 *
	 * One demo is kept on a site at a time, so one set of run notes is. The
	 * notes of imports that finished go now: the record holds what a finished
	 * import needs put back. A run that was stopped, or that failed, wrote no
	 * record, so its notes stay until this run has put back what it changed;
	 * see Importer::prepare().
	 *
	 * @param array $demo      Demo as shaped by the library.
	 * @param array $decisions The customer's answers.
	 * @return Import_Run
	 */
	public static function create( $demo, $decisions ) {
		$id         = wp_generate_uuid4();
		$unfinished = array();

		foreach ( self::stored_names() as $name ) {
			$earlier = self::load( substr( $name, strlen( self::OPTION_PREFIX ) ) );

			if ( $earlier && 'done' !== $earlier->get( 'state' ) ) {
				$unfinished[ $earlier->get_id() ] = (int) $earlier->get( 'updatedAt', 0 );

				continue;
			}

			delete_option( $name );
		}

		// Newest first, so the oldest notes are the last put back.
		arsort( $unfinished );

		$run = new self(
			$id,
			array(
				'id'             => $id,
				'demo'           => isset( $demo['slug'] ) ? $demo['slug'] : '',
				'demoName'       => isset( $demo['name'] ) ? $demo['name'] : '',
				'home'           => isset( $demo['home'] ) ? untrailingslashit( $demo['home'] ) : '',
				'uploadsBaseUrl' => isset( $demo['uploadsBaseUrl'] ) ? untrailingslashit( $demo['uploadsBaseUrl'] ) : '',
				'counts'         => isset( $demo['counts'] ) ? $demo['counts'] : array(),
				'theme'          => isset( $demo['theme'] ) ? $demo['theme'] : array(),
				'requiredPlugins' => isset( $demo['requiredPlugins'] ) ? $demo['requiredPlugins'] : array(),
				'siteStyle'      => isset( $demo['siteStyle'] ) ? $demo['siteStyle'] : array(),
				'decisions'      => $decisions,
				'unfinished'     => array_keys( $unfinished ),
				'state'          => 'running',
				'stage'          => self::PLAN[0],
				'page'           => 1,
				'totalPages'     => 1,
				'step'           => 0,
				'progress'       => array(
					'done'  => 0,
					'total' => isset( $demo['counts']['total'] ) ? (int) $demo['counts']['total'] : 0,
				),
				'tally'          => array(
					'imported' => 0,
					'skipped'  => 0,
					'notable'  => 0,
					'failed'   => 0,
				),
				'postMap'        => array(),
				'termMap'        => array(),
				'urlMap'         => array(),
				'aliases'        => array(),
				'snapshot'       => array(),
				'notable'        => array(),
				'failures'       => array(),
				'log'            => array(),
				'updatedAt'      => time(),
				'finishedAt'     => 0,
			)
		);

		$run->save();

		update_option( self::CURRENT_OPTION, $id, false );

		return $run;
	}

	/**
	 * Load an existing run.
	 *
	 * @param string $id Run id.
	 * @return Import_Run|null
	 */
	public static function load( $id ) {
		if ( ! $id || ! wp_is_uuid( $id, 4 ) ) {
			return null;
		}

		$data = get_option( self::OPTION_PREFIX . $id, null );

		if ( ! is_array( $data ) ) {
			return null;
		}

		return new self( $id, $data );
	}

	/**
	 * Runs that were stopped or that failed, newest first.
	 *
	 * Such a run wrote no record, so what it changed is only in its own notes.
	 *
	 * @return Import_Run[]
	 */
	public static function unfinished() {
		$runs = array();

		foreach ( self::stored_names() as $name ) {
			$run = self::load( substr( $name, strlen( self::OPTION_PREFIX ) ) );

			if ( $run && 'done' !== $run->get( 'state' ) ) {
				$runs[] = $run;
			}
		}

		usort(
			$runs,
			static function ( $a, $b ) {
				return (int) $b->get( 'updatedAt', 0 ) <=> (int) $a->get( 'updatedAt', 0 );
			}
		);

		return $runs;
	}

	/**
	 * The option name of every stored run.
	 *
	 * @return string[]
	 */
	private static function stored_names() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Option names by prefix, which the options API cannot list.
		return (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::OPTION_PREFIX ) . '%'
			)
		);
	}

	/**
	 * Take a run for this request.
	 *
	 * A step, a stop and a removal each take the run before they read it, so
	 * two of them never work on it at the same time. Without this a stop that
	 * arrives while a step is still working is overwritten when that step
	 * saves, and a removal can miss what the step is still creating.
	 *
	 * @param string $id      Run id.
	 * @param int    $timeout Seconds after which a lock left by a request that
	 *                        died is taken over.
	 * @return bool Whether this request has the run.
	 */
	public static function lock( $id, $timeout = self::LOCK_TIMEOUT ) {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		$name = self::LOCK_PREFIX . $id;

		if ( ! \WP_Upgrader::create_lock( $name, $timeout ) ) {
			return false;
		}

		// Let go when this request ends, however it ends.
		register_shutdown_function( array( 'WP_Upgrader', 'release_lock' ), $name );

		return true;
	}

	/**
	 * Take the right to start an import on this site, for this request.
	 *
	 * Starting reads whether an import is running and then creates one, and
	 * two starts at the same moment would both find none and both begin. The
	 * lock is short, because a start takes a moment, so one left by a request
	 * that died blocks nothing for long.
	 *
	 * @return bool Whether this request may start an import.
	 */
	public static function lock_start() {
		return self::lock( 'start', MINUTE_IN_SECONDS );
	}

	/**
	 * The run the site should offer to resume, if any.
	 *
	 * @return Import_Run|null
	 */
	public static function current() {
		$id = get_option( self::CURRENT_OPTION, '' );

		return $id ? self::load( $id ) : null;
	}

	/**
	 * Persist the run.
	 *
	 * Not autoloaded: a run holds an id map and a log, and no other request
	 * needs them.
	 *
	 * @return void
	 */
	public function save() {
		$this->data['updatedAt'] = time();

		update_option( self::OPTION_PREFIX . $this->id, $this->data, false );
	}

	/**
	 * Delete the run record. Imported content is untouched.
	 *
	 * @return void
	 */
	public function forget() {
		delete_option( self::OPTION_PREFIX . $this->id );

		if ( get_option( self::CURRENT_OPTION, '' ) === $this->id ) {
			delete_option( self::CURRENT_OPTION );
		}
	}

	/**
	 * Run id.
	 *
	 * @return string
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Read a field.
	 *
	 * @param string $key     Field name.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $default;
	}

	/**
	 * Write a field.
	 *
	 * @param string $key   Field name.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public function set( $key, $value ) {
		$this->data[ $key ] = $value;
	}

	/**
	 * One of the customer's decisions.
	 *
	 * @param string $key     Decision name.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function decision( $key, $default = null ) {
		$decisions = (array) $this->get( 'decisions', array() );

		return array_key_exists( $key, $decisions ) ? $decisions[ $key ] : $default;
	}

	/**
	 * Record that a source object became a local object.
	 *
	 * @param int $source_id Id on the demo site.
	 * @param int $local_id  Id on this site.
	 * @return void
	 */
	public function map_post( $source_id, $local_id ) {
		$map                         = (array) $this->get( 'postMap', array() );
		$map[ (string) $source_id ] = (int) $local_id;

		$this->set( 'postMap', $map );
	}

	/**
	 * Local id for a source post id.
	 *
	 * @param int $source_id Id on the demo site.
	 * @return int Zero when the object was not imported.
	 */
	public function mapped_post( $source_id ) {
		$map = (array) $this->get( 'postMap', array() );
		$key = (string) (int) $source_id;

		return isset( $map[ $key ] ) ? (int) $map[ $key ] : 0;
	}

	/**
	 * Record a term mapping.
	 *
	 * @param int $source_id Id on the demo site.
	 * @param int $local_id  Id on this site.
	 * @return void
	 */
	public function map_term( $source_id, $local_id ) {
		$map                        = (array) $this->get( 'termMap', array() );
		$map[ (string) $source_id ] = (int) $local_id;

		$this->set( 'termMap', $map );
	}

	/**
	 * Local id for a source term id.
	 *
	 * @param int $source_id Id on the demo site.
	 * @return int
	 */
	public function mapped_term( $source_id ) {
		$map = (array) $this->get( 'termMap', array() );
		$key = (string) (int) $source_id;

		return isset( $map[ $key ] ) ? (int) $map[ $key ] : 0;
	}

	/**
	 * Record that a source file URL became a local one.
	 *
	 * @param string $source_url Source URL.
	 * @param string $local_url  Local URL.
	 * @return void
	 */
	public function map_url( $source_url, $local_url ) {
		$map                = (array) $this->get( 'urlMap', array() );
		$map[ $source_url ] = $local_url;

		foreach ( $this->equivalent_urls( $source_url ) as $equivalent ) {
			$map[ $equivalent ] = $local_url;
		}

		$this->set( 'urlMap', $map );
	}

	/**
	 * Other addresses the demo site serves the same file at.
	 *
	 * A demo on a subdirectory network answers for its uploads both under its
	 * own path (example.com/demo/wp-content/uploads/sites/8) and under the
	 * network root (example.com/wp-content/uploads/sites/8). The media list
	 * names one form and the markup may use the other, so both are mapped.
	 *
	 * @param string $source_url Source file URL.
	 * @return string[]
	 */
	private function equivalent_urls( $source_url ) {
		$home    = (string) $this->get( 'home', '' );
		$uploads = (string) $this->get( 'uploadsBaseUrl', '' );
		$path    = untrailingslashit( (string) wp_parse_url( $home, PHP_URL_PATH ) );

		if ( '' === $path || '' === $uploads ) {
			return array();
		}

		$root = substr( $home, 0, -strlen( $path ) );

		if ( 0 === strpos( $uploads, $home . '/' ) ) {
			$long = $uploads;
		} elseif ( 0 === strpos( $uploads, $root . '/' ) ) {
			$long = $home . substr( $uploads, strlen( $root ) );
		} else {
			return array();
		}

		$short = $root . substr( $long, strlen( $home ) );

		foreach ( array( array( $long, $short ), array( $short, $long ) ) as $pair ) {
			if ( 0 === strpos( $source_url, $pair[0] . '/' ) ) {
				return array( $pair[1] . substr( $source_url, strlen( $pair[0] ) ) );
			}
		}

		return array();
	}

	/**
	 * Note that one source object stands in for another.
	 *
	 * Used when the customer chooses PNG over SVG: the SVG is never imported,
	 * and every reference to it resolves to the PNG that was.
	 *
	 * The skipped object's own file URL is recorded too. Markup refers to a file
	 * by URL as well as by id, and an unmapped URL would be rewritten onto this
	 * domain and point at a file that was never imported.
	 *
	 * @param int    $from_source_id Object that was not imported.
	 * @param int    $to_source_id   Object that was.
	 * @param string $from_url       File URL of the object that was not imported.
	 * @return void
	 */
	public function alias( $from_source_id, $to_source_id, $from_url = '' ) {
		$aliases                             = (array) $this->get( 'aliases', array() );
		$aliases[ (string) $from_source_id ] = (int) $to_source_id;

		$this->set( 'aliases', $aliases );

		if ( $from_url ) {
			$urls                             = (array) $this->get( 'aliasUrls', array() );
			$urls[ (string) $from_source_id ] = $from_url;

			$this->set( 'aliasUrls', $urls );
		}
	}

	/**
	 * Resolve recorded aliases into the post map.
	 *
	 * Run once the media stage is complete, when both members of every pair are
	 * known.
	 *
	 * @return void
	 */
	public function resolve_aliases() {
		$urls = (array) $this->get( 'aliasUrls', array() );

		foreach ( (array) $this->get( 'aliases', array() ) as $from => $to ) {
			$local = $this->mapped_post( $to );

			if ( ! $local ) {
				continue;
			}

			$this->map_post( (int) $from, $local );

			// Point the skipped file's URL at the one that stood in for it, so
			// markup that names the file rather than its id resolves too.
			if ( isset( $urls[ (string) $from ] ) ) {
				$local_url = wp_get_attachment_url( $local );

				if ( $local_url ) {
					$this->map_url( $urls[ (string) $from ], $local_url );
				}
			}
		}
	}

	/**
	 * Count one outcome.
	 *
	 * @param string $outcome One of imported, skipped, failed.
	 * @return void
	 */
	public function tally( $outcome ) {
		$tally = (array) $this->get( 'tally', array() );

		$tally[ $outcome ] = ( isset( $tally[ $outcome ] ) ? (int) $tally[ $outcome ] : 0 ) + 1;

		$this->set( 'tally', $tally );
	}

	/**
	 * Advance the progress bar by one object.
	 *
	 * @return void
	 */
	public function advance() {
		$progress = (array) $this->get( 'progress', array() );

		$progress['done'] = ( isset( $progress['done'] ) ? (int) $progress['done'] : 0 ) + 1;

		$this->set( 'progress', $progress );
	}

	/**
	 * Record that an object was not imported.
	 *
	 * Two different things wear the word "skipped", and only one of them is
	 * worth a customer's attention.
	 *
	 * Expected: the importer did exactly what was asked. Choosing PNG means
	 * every SVG is deliberately passed over for its PNG twin; a file already in
	 * the library is reused rather than duplicated. Reporting these as "19
	 * skipped" reads like a fault report when nothing is wrong, so they are
	 * counted but never shown.
	 *
	 * Notable: something the customer would want to know, such as a vector with
	 * no PNG version when SVG was declined. These are shown.
	 *
	 * @param string $what     What was skipped.
	 * @param string $reason   Why, in the same plain language as the rest of the run.
	 * @param bool   $expected Whether this is the importer doing as it was told.
	 * @return void
	 */
	public function skip( $what, $reason, $expected = true ) {
		$this->tally( 'skipped' );

		if ( $expected ) {
			return;
		}

		$notable = (array) $this->get( 'notable', array() );

		$notable[] = array(
			'what'   => $what,
			'reason' => $reason,
		);

		$this->set( 'notable', array_slice( $notable, -100 ) );

		$this->tally( 'notable' );
	}

	/**
	 * Record that an object could not be imported.
	 *
	 * One failure never stops a run.
	 *
	 * @param string $what   What failed.
	 * @param string $reason Why.
	 * @return void
	 */
	public function fail( $what, $reason ) {
		$failures = (array) $this->get( 'failures', array() );

		$failures[] = array(
			'what'   => $what,
			'reason' => $reason,
			'stage'  => $this->get( 'stage' ),
		);

		$this->set( 'failures', array_slice( $failures, -200 ) );

		$this->tally( 'failed' );

		$this->log( $reason, 'warning' );
	}

	/**
	 * Add a line to the run log.
	 *
	 * @param string $message Message.
	 * @param string $level   One of info, warning, error.
	 * @return void
	 */
	public function log( $message, $level = 'info' ) {
		$log = (array) $this->get( 'log', array() );

		$log[] = array(
			'time'    => time(),
			'level'   => $level,
			'stage'   => $this->get( 'stage' ),
			'message' => (string) $message,
		);

		$this->set( 'log', array_slice( $log, - self::MAX_LOG ) );

		Logger::log( $message, $level, array( 'run' => $this->id ), 'demos' );
	}

	/**
	 * Move to the next stage in the plan.
	 *
	 * @return void
	 */
	public function next_stage() {
		$index = array_search( $this->get( 'stage' ), self::PLAN, true );

		if ( false === $index || $index + 1 >= count( self::PLAN ) ) {
			$this->set( 'stage', 'finish' );

			return;
		}

		$this->set( 'stage', self::PLAN[ $index + 1 ] );
		$this->set( 'page', 1 );
		$this->set( 'totalPages', 1 );
	}

	/**
	 * Whether the run has stopped, for any reason.
	 *
	 * @return bool
	 */
	public function is_over() {
		return in_array( $this->get( 'state' ), array( 'done', 'cancelled', 'failed' ), true );
	}

	/**
	 * The shape the browser receives after every step.
	 *
	 * The id map and the snapshot are deliberately left out: they are large and
	 * the browser has no use for them.
	 *
	 * @return array
	 */
	public function to_array() {
		$progress = (array) $this->get( 'progress', array() );
		$total    = max( 1, (int) ( isset( $progress['total'] ) ? $progress['total'] : 1 ) );
		$done     = (int) ( isset( $progress['done'] ) ? $progress['done'] : 0 );

		return array(
			'id'         => $this->id,
			'demo'       => $this->get( 'demo' ),
			'demoName'   => $this->get( 'demoName' ),
			'state'      => $this->get( 'state' ),
			'stageLabel' => self::stage_label( $this->get( 'stage' ) ),
			'page'       => (int) $this->get( 'page', 1 ),
			'totalPages' => (int) $this->get( 'totalPages', 1 ),
			'step'       => (int) $this->get( 'step', 0 ),
			'percent'    => min( 100, (int) round( ( $done / $total ) * 100 ) ),
			'progress'   => $progress,
			'tally'      => $this->get( 'tally' ),
			'notable'    => $this->get( 'notable', array() ),
			'failures'   => $this->get( 'failures' ),
			'log'        => array_slice( (array) $this->get( 'log', array() ), -60 ),
			'decisions'  => $this->get( 'decisions' ),
			// The Style Library style the finished import applied, or why not.
			'siteStyle'  => $this->get( 'siteStyleResult' ),
		);
	}

	/**
	 * Plain language name for a stage.
	 *
	 * @param string $stage Stage name.
	 * @return string
	 */
	public static function stage_label( $stage ) {
		$labels = array(
			'prepare'    => __( 'Getting ready', 'pagecore' ),
			'terms'      => __( 'Importing categories and tags', 'pagecore' ),
			'plugin-content' => __( 'Importing forms', 'pagecore' ),
			'media'      => __( 'Importing images', 'pagecore' ),
			'patterns'   => __( 'Importing patterns', 'pagecore' ),
			'content'    => __( 'Importing pages and posts', 'pagecore' ),
			'navigation' => __( 'Importing menus', 'pagecore' ),
			'templates'  => __( 'Importing templates', 'pagecore' ),
			'styles'     => __( 'Importing colours, fonts and spacing', 'pagecore' ),
			'rewrite'    => __( 'Reconnecting images and links', 'pagecore' ),
			'settings'   => __( 'Applying site settings', 'pagecore' ),
			'finish'     => __( 'Finishing up', 'pagecore' ),
		);

		return isset( $labels[ $stage ] ) ? $labels[ $stage ] : $stage;
	}
}
