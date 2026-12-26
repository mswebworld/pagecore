<?php
/**
 * Settings stage.
 *
 * Applies the demo's site settings, after taking a copy of every value it is
 * about to change so the site can be put back.
 *
 * Only the fixed list in Demo_Wire travels. A demo cannot reach any other
 * option, so importing one can never change how the site is administered.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Imports site settings.
 */
class Import_Settings {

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
	 * Apply the settings.
	 *
	 * @param int $page Page number.
	 * @return array|\WP_Error
	 */
	public function run( $page ) {
		$payload = $this->client->get_stage( 'settings', $page, 1 );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$item = isset( $payload['items'][0] ) ? $payload['items'][0] : array();

		$this->snapshot();

		$this->apply_options( isset( $item['options'] ) ? (array) $item['options'] : array() );

		$this->run->advance();

		return $payload;
	}

	/**
	 * Record the current value of everything about to change.
	 *
	 * @return void
	 */
	private function snapshot() {
		if ( $this->run->get( 'snapshot' ) ) {
			return;
		}

		$snapshot = array(
			'options' => array(),
		);

		foreach ( Demo_Wire::transferred_options() as $option ) {
			$snapshot['options'][ $option ] = get_option( $option );
		}

		$this->run->set( 'snapshot', $snapshot );

		// Stored before any setting changes, not with the rest of the step: a
		// request that died between the two would leave the demo's settings in
		// place and nothing to put the customer's back from.
		$this->run->save();

		$this->run->log( __( 'Saved the current site settings, so they can be restored.', 'pagecore' ) );
	}

	/**
	 * Write the demo's options.
	 *
	 * @param array $options Options from the wire.
	 * @return void
	 */
	private function apply_options( $options ) {
		$id_options = Demo_Wire::post_id_options();

		foreach ( Demo_Wire::transferred_options() as $name ) {
			if ( ! array_key_exists( $name, $options ) ) {
				continue;
			}

			$value = $options[ $name ];

			if ( in_array( $name, $id_options, true ) ) {
				$source_id = (int) $value;

				if ( ! $source_id ) {
					continue;
				}

				$value = $this->run->mapped_post( $source_id );

				if ( ! $value ) {
					$this->run->skip(
						$name,
						__( 'The page or image this setting points at was not imported.', 'pagecore' ),
						false
					);

					continue;
				}
			}

			$value = self::clean_option( $name, $value );

			if ( null === $value ) {
				$this->run->skip(
					$name,
					__( 'The demo sent a value this setting cannot hold, so the setting was left alone.', 'pagecore' ),
					false
				);

				continue;
			}

			update_option( $name, $value );
		}

		if ( ! empty( $options['show_on_front'] ) && 'page' === $options['show_on_front'] ) {
			$this->run->log( __( 'Set the front page.', 'pagecore' ) );
		}

		// Permalinks changed, so the rules have to be rebuilt or every imported
		// page returns a 404.
		flush_rewrite_rules( false );
	}

	/**
	 * Check one option's value against the shape that option holds.
	 *
	 * The list of options that travel is fixed, so the shape of each one is
	 * known here. The values are not: they were written by the demo. A
	 * permalink structure is the one that matters most, because it is not a
	 * label, it is a rewrite rule, and a value with the wrong characters in it
	 * takes every page on the site down with it.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value from the wire.
	 * @return mixed|null Null when the value cannot be used.
	 */
	private static function clean_option( $name, $value ) {
		switch ( $name ) {
			case 'blogname':
			case 'blogdescription':
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : null;

			case 'show_on_front':
				return in_array( $value, array( 'posts', 'page' ), true ) ? $value : null;

			case 'posts_per_page':
			case 'start_of_week':
			case 'page_on_front':
			case 'page_for_posts':
			case 'site_logo':
			case 'site_icon':
				return is_numeric( $value ) ? (int) $value : null;

			case 'permalink_structure':
				$structure = is_scalar( $value ) ? (string) $value : '';

				if ( '' === $structure ) {
					return '';
				}

				// Percent tags, slashes and plain words only.
				return preg_match( '#^[A-Za-z0-9%_/.-]+$#', $structure ) ? $structure : null;

			case 'date_format':
			case 'time_format':
				return is_scalar( $value ) && strlen( (string) $value ) <= 60
					? sanitize_text_field( (string) $value )
					: null;
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : null;
	}

	/**
	 * Put every setting this run changed back as it was.
	 *
	 * @param Import_Run $run Run to undo.
	 * @return bool
	 */
	public static function restore( Import_Run $run ) {
		$snapshot = $run->get( 'snapshot' );

		if ( ! is_array( $snapshot ) || empty( $snapshot['options'] ) ) {
			return false;
		}

		foreach ( $snapshot['options'] as $name => $value ) {
			update_option( $name, $value );
		}

		flush_rewrite_rules( false );

		return true;
	}
}
