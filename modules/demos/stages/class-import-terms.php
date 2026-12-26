<?php
/**
 * Terms stage.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Imports categories, tags and any other public taxonomy the demo publishes.
 */
class Import_Terms {

	/**
	 * Terms fetched per request.
	 */
	const BATCH = 50;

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
	 * @param int $page Page number.
	 * @return array|\WP_Error
	 */
	public function run( $page ) {
		$payload = $this->client->get_stage( 'terms', $page, self::BATCH );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		foreach ( $payload['items'] as $item ) {
			$this->import_one( $item );

			$this->run->advance();
		}

		if ( (int) $page >= (int) $payload['totalPages'] ) {
			$this->attach_late_parents();
		}

		return $payload;
	}

	/**
	 * Give each term whose parent came after it in the demo's list that parent.
	 *
	 * @return void
	 */
	private function attach_late_parents() {
		foreach ( (array) $this->run->get( 'lateParents', array() ) as $late ) {
			list( $term_id, $taxonomy, $source_parent ) = $late;

			$parent = $this->run->mapped_term( (int) $source_parent );

			if ( $parent ) {
				wp_update_term( (int) $term_id, (string) $taxonomy, array( 'parent' => $parent ) );
			}
		}

		$this->run->set( 'lateParents', null );
	}

	/**
	 * Import one term.
	 *
	 * @param array $item Term item.
	 * @return void
	 */
	private function import_one( $item ) {
		$taxonomy = isset( $item['taxonomy'] ) && is_scalar( $item['taxonomy'] )
			? sanitize_key( (string) $item['taxonomy'] )
			: '';
		$name     = isset( $item['name'] ) && is_scalar( $item['name'] )
			? sanitize_text_field( (string) $item['name'] )
			: '';
		$slug     = isset( $item['slug'] ) && is_scalar( $item['slug'] )
			? sanitize_title( (string) $item['slug'] )
			: '';

		if ( '' === $name ) {
			$this->run->skip(
				$slug ? $slug : $taxonomy,
				__( 'The demo sent a term with no name, so it was left out.', 'pagecore' ),
				false
			);

			return;
		}

		/*
		 * A taxonomy has to be one somebody registered on this site, and it has
		 * to be public. A private taxonomy is a plugin's internal bookkeeping,
		 * and a demo has no business writing into one.
		 */
		$registered = $taxonomy ? get_taxonomy( $taxonomy ) : null;

		if ( $registered && empty( $registered->public ) ) {
			$this->run->skip(
				$name,
				sprintf(
					/* translators: %s: taxonomy name. */
					__( 'The %s taxonomy is private on this site, so this term was left out.', 'pagecore' ),
					$taxonomy
				),
				false
			);

			return;
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			$this->run->skip(
				$name,
				sprintf(
					/* translators: %s: taxonomy name. */
					__( 'This site has no %s taxonomy, so this category was left out.', 'pagecore' ),
					$taxonomy
				),
				false
			);

			return;
		}

		// A term with this slug may already exist, either from a previous import
		// or because it is a WordPress default such as Uncategorized. Reuse it
		// rather than creating a near-duplicate.
		$existing = $slug ? get_term_by( 'slug', $slug, $taxonomy ) : false;

		if ( $existing && ! is_wp_error( $existing ) ) {
			$this->run->map_term( (int) $item['id'], (int) $existing->term_id );
			$this->run->skip(
				$name,
				__( 'A term with this slug already exists.', 'pagecore' )
			);

			return;
		}

		$source_parent = ! empty( $item['parent'] ) ? (int) $item['parent'] : 0;
		$parent        = $source_parent ? $this->run->mapped_term( $source_parent ) : 0;

		$created = wp_insert_term(
			$name,
			$taxonomy,
			array(
				'slug'        => $slug,
				'description' => isset( $item['description'] ) && is_scalar( $item['description'] )
					? sanitize_textarea_field( (string) $item['description'] )
					: '',
				'parent'      => $parent,
			)
		);

		if ( is_wp_error( $created ) ) {
			$this->run->fail(
				$name,
				sprintf(
					/* translators: 1: term name, 2: reason. */
					__( 'Could not import the term %1$s: %2$s', 'pagecore' ),
					$name,
					$created->get_error_message()
				)
			);

			return;
		}

		$term_id = (int) $created['term_id'];

		// A parent further down the demo's list is attached once every term
		// is in.
		if ( $source_parent && ! $parent ) {
			$late   = (array) $this->run->get( 'lateParents', array() );
			$late[] = array( $term_id, $taxonomy, $source_parent );

			$this->run->set( 'lateParents', $late );
		}

		$refused = Import_Meta::apply_to_term(
			$term_id,
			isset( $item['meta'] ) ? (array) $item['meta'] : array()
		);

		if ( $refused ) {
			Logger::info(
				sprintf(
					'Refused %1$d meta key(s) on imported term #%2$d: %3$s',
					count( $refused ),
					$term_id,
					implode( ', ', $refused )
				),
				array(),
				'demos'
			);
		}

		Provenance::stamp_term(
			$term_id,
			$this->run->get_id(),
			$this->run->get( 'demo' ),
			(int) $item['id'],
			$this->run->get( 'home' )
		);

		$this->run->map_term( (int) $item['id'], $term_id );
		$this->run->tally( 'imported' );
	}
}
