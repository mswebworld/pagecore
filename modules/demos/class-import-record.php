<?php
/**
 * The import record.
 *
 * What the last finished import must leave behind once its run is gone: the
 * demo's name, the run it came from, the site settings as they were before it,
 * and the Style Library style as it was before it.
 *
 * What the import created is not listed here. Every object it created carries
 * the run's stamp, and removing a demo finds them by that stamp (see
 * Provenance). A record the import changed rather than created, such as the
 * customer's own Styles record, carries its previous contents on itself.
 *
 * The record lives in an option and nowhere else. The settings in it are the
 * customer's own, so it stays in the database, where it is not reachable from
 * the web, and no copy of it is written to a file.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the record of what is currently imported.
 */
class Import_Record {

	/**
	 * Option holding the full record, rollback data included.
	 *
	 * Not autoloaded: it is read only when a demo is replaced or removed, and by
	 * the pre-flight check for the name of the demo already here.
	 */
	const OPTION = 'pagecore_import_record';

	/**
	 * Build and store the record for a finished run.
	 *
	 * @param Import_Run $run Run.
	 * @return void
	 */
	public static function write( Import_Run $run ) {
		update_option( self::OPTION, self::build( $run ), false );
	}

	/**
	 * What has to be remembered about a finished run.
	 *
	 * @param Import_Run $run Run.
	 * @return array
	 */
	private static function build( Import_Run $run ) {
		$snapshot = (array) $run->get( 'snapshot', array() );
		$settings = array();

		foreach ( Demo_Wire::transferred_options() as $option ) {
			$settings[ $option ] = array(
				'before' => isset( $snapshot['options'][ $option ] ) ? $snapshot['options'][ $option ] : null,
			);
		}

		return array(
			'demoName'     => $run->get( 'demoName' ),
			'runId'        => $run->get_id(),
			// What each setting the import replaced held before it. Null means
			// the setting did not exist.
			'settings'     => $settings,
			// The Style Library's active style and My Styles, as they were
			// before. Null when the import did not touch them.
			'siteStyle'    => array(
				'before' => $run->get( 'siteStyleBefore' ),
			),
			// The editor's saved styles as this import left them. The Style
			// Library compares with it, so a design that came with the
			// starter site is not called the customer's own change.
			'stylesRecord' => class_exists( __NAMESPACE__ . '\\Style_Applier' ) ? Style_Applier::fingerprint() : '',
		);
	}

	/**
	 * Read the current record.
	 *
	 * @return array|null
	 */
	public static function read() {
		$stored = get_option( self::OPTION, null );

		return is_array( $stored ) && $stored ? $stored : null;
	}

	/**
	 * The demo's name and the run it came from.
	 *
	 * @return array|null
	 */
	public static function summary() {
		$record = self::read();

		if ( ! $record ) {
			return null;
		}

		return array(
			'demoName' => isset( $record['demoName'] ) ? $record['demoName'] : '',
			'runId'    => isset( $record['runId'] ) ? $record['runId'] : '',
		);
	}

	/**
	 * Delete the record.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * Put back the Style Library style the site had before the recorded import.
	 *
	 * Read from the record rather than the run, for the same reason as the
	 * settings: a demo can be replaced long after its run option has gone.
	 *
	 * @return bool Whether anything was restored.
	 */
	public static function restore_site_style() {
		$record = self::read();

		if ( ! $record || ! isset( $record['siteStyle']['before'] ) ) {
			return false;
		}

		Import_Site_Style::put_back( $record['siteStyle']['before'] );

		return true;
	}

	/**
	 * Put the site settings back to what the recorded import found.
	 *
	 * The other half of removing a demo. Deleting what an import created
	 * leaves the site pointing at a front page that no longer exists, with the
	 * demo's name in the title bar and the demo's permalink structure, which
	 * is not "removed" by any reading of the word. Read from the record rather
	 * than the run, because a demo can be replaced long after its run option
	 * has gone.
	 *
	 * @return bool Whether anything was restored.
	 */
	public static function restore_settings() {
		$record = self::read();

		if ( ! $record || empty( $record['settings'] ) || ! is_array( $record['settings'] ) ) {
			return false;
		}

		$restored = false;

		foreach ( $record['settings'] as $name => $entry ) {
			// Only an entry that says what the setting held before can put
			// anything back.
			if ( ! is_string( $name ) || ! is_array( $entry ) || ! array_key_exists( 'before', $entry ) ) {
				continue;
			}

			if ( ! in_array( $name, Demo_Wire::transferred_options(), true ) ) {
				continue;
			}

			// null means the option did not exist before the import.
			if ( null === $entry['before'] ) {
				delete_option( $name );
			} else {
				update_option( $name, $entry['before'] );
			}

			$restored = true;
		}

		return $restored;
	}
}
