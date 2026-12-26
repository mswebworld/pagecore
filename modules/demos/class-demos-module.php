<?php
/**
 * Demos module.
 *
 * Adds the Demos screen and the import it drives.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * One click demo import.
 */
class Demos_Module extends Module {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'demos';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Starter Sites', 'pagecore' );
	}

	/**
	 * Module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Import complete starter websites with content, media and styles.', 'pagecore' );
	}

	/**
	 * First in the menu.
	 *
	 * @return int
	 */
	public function get_menu_position() {
		return 10;
	}

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function boot() {
		$rest = new Demos_Rest( $this );
		$rest->register();

		// The plugin's own configuration is the only thing that decides which
		// hosts may be fetched from, and this is where it says so.
		add_filter( 'pagecore_trusted_hosts', array( $this, 'trusted_hosts' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * The hosts demos.json and this site's settings say may be fetched from.
	 *
	 * @param string[] $hosts Hosts gathered so far.
	 * @return string[]
	 */
	public function trusted_hosts( $hosts ) {
		return array_merge( (array) $hosts, $this->library()->get_trusted_hosts() );
	}

	/**
	 * The demo library.
	 *
	 * @return Demo_Library
	 */
	public function library() {
		return new Demo_Library( $this );
	}

	/**
	 * Load the screen application.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( $hook_suffix !== pagecore()->admin_menu()->get_hook( $this->get_id() ) ) {
			return;
		}

		$library = $this->library()->get_library();
		$run     = Import_Run::current();

		pagecore()->assets()->enqueue_app(
			'demos',
			array(
				'demos' => array(
					'library'         => $library,
					'placeholder'     => $this->library()->placeholder_url(),
					'siteUrl'         => esc_url_raw( home_url() ),
					'stylesUrl'       => esc_url_raw( admin_url( 'site-editor.php?path=%2Fwp_global_styles' ) ),
					'pagesUrl'        => esc_url_raw( admin_url( 'edit.php?post_type=page' ) ),
					// The review link on the finish screen of a successful import.
					'reviewUrl'       => 'https://wordpress.org/support/plugin/pagecore/reviews/#new-post',
					// Unless the Style Library is switched off. Its switch, not
					// whether it can run now: it waits for the PageCore theme,
					// and the import this screen runs is what activates it.
					// Whether to mention PageCore Pro at all; see Pro::showcase().
					'showPro'         => Pro::showcase(),
					'upgradeUrl'      => Pro::upgrade_url(),
					'styleUpgradeUrl' => class_exists( __NAMESPACE__ . '\\Style_Library' ) ? esc_url_raw( Style_Library::upgrade_url() ) : '',
					'styleLibraryUrl' => pagecore()->modules()->is_switched_on( 'site-styles' )
						? esc_url_raw( pagecore()->modules()->get( 'site-styles' )->get_screen_url() )
						: '',
					'resumable'       => ( $run && ! $run->is_over() ) ? $run->to_array() : null,
					'lastRun'         => ( $run && $run->is_over() ) ? $run->to_array() : null,
				),
			)
		);
	}

	/**
	 * Render the screen mount point.
	 *
	 * @return void
	 */
	public function render_screen() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'Your account does not have permission to import demos.', 'pagecore' ) );
		}

		?>
		<div class="wrap pagecore-wrap">
			<div id="pagecore-demos-screen" class="pagecore-app">
				<h1><?php echo esc_html__( 'Starter Sites', 'pagecore' ); ?></h1>
				<p><?php echo esc_html__( 'Loading starter sites…', 'pagecore' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Remove everything this module created.
	 *
	 * Only ever called from uninstall.php with "remove all data" on.
	 *
	 * @return void
	 */
	public function uninstall() {
		// The settings a demo set (site title, front page, permalinks) and
		// any record the imports changed rather than created go back before
		// anything is deleted, in the order a replace uses, so "remove all
		// data" removes what PageCore added and returns what it borrowed.
		// An import that was stopped, or that failed, wrote no record, so
		// what it changed is put back from its own notes first, newest to
		// oldest, and the record of a finished demo after them.
		$settings_restored = false;

		foreach ( Import_Run::unfinished() as $unfinished ) {
			$settings_restored = Import_Settings::restore( $unfinished ) || $settings_restored;
			Import_Site_Style::restore( $unfinished );
		}

		$settings_restored = Import_Record::restore_settings() || $settings_restored;
		Import_Record::restore_site_style();

		// The stored rewrite rules were built for the demo's permalinks.
		// WordPress builds them again on this site's next request.
		if ( $settings_restored ) {
			delete_option( 'rewrite_rules' );
		}

		Provenance::remove();

		Import_Record::forget();

		global $wpdb;

		/*
		 * One option per import run, with a generated suffix, and one per
		 * demo whose manifest was read. Matched by prefix because there is no
		 * list of them anywhere else, and escaped so the prefix cannot be read
		 * as a wildcard.
		 */
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( Import_Run::OPTION_PREFIX ) . '%',
				$wpdb->esc_like( Demo_Library::MANIFEST_OPTION ) . '%'
			)
		);
		// phpcs:enable

		foreach ( (array) $names as $option ) {
			delete_option( $option );
		}

		delete_option( Import_Run::CURRENT_OPTION );
		delete_option( Demo_Library::CACHE_OPTION );
		delete_option( Import_Record::OPTION );
		delete_option( pagecore()->settings()->module_option_name( $this->get_id() ) );

		// The checksum this module stamps on every file it imports, so a
		// re-import can recognise it. Left behind it means nothing to anyone.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once, on uninstall.
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_pagecore_checksum' ) );
	}
}
