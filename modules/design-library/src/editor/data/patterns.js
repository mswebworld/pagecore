/**
 * Patterns, fetched a category at a time and kept for as long as the lightbox
 * is open.
 *
 * "All" does not mean one enormous request. It means the categories are
 * fetched in turn, and the grid fills in as they arrive, so the first patterns
 * are on screen long before the last category has been asked for.
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';

import { fetchPatterns } from './library';

/**
 * Hold the patterns for whichever category is being looked at.
 *
 * @param {Array}  categories Categories from the library index.
 * @param {string} selected   Chosen category slug, or 'all'.
 * @return {Object} Keys: patterns, isLoading.
 */
export function usePatterns( categories, selected ) {
	const [ loaded, setLoaded ] = useState( {} );
	const [ isLoading, setLoading ] = useState( false );

	// Categories already fetched are never fetched again, and a fetch still in
	// flight is not started twice when the grid re-renders.
	const inFlight = useRef( {} );

	const load = useCallback( async ( slug ) => {
		if ( inFlight.current[ slug ] ) {
			return inFlight.current[ slug ];
		}

		const request = fetchPatterns( slug )
			.then( ( response ) => {
				setLoaded( ( previous ) => ( {
					...previous,
					[ slug ]: response.patterns || [],
				} ) );
			} )
			.catch( () => {
				// A category that cannot be read is recorded as empty rather
				// than retried on every render.
				setLoaded( ( previous ) => ( { ...previous, [ slug ]: [] } ) );
			} );

		inFlight.current[ slug ] = request;

		return request;
	}, [] );

	useEffect( () => {
		const wanted =
			'all' === selected
				? categories.map( ( category ) => category.slug )
				: [ selected ];

		const missing = wanted.filter( ( slug ) => ! loaded[ slug ] );

		if ( ! missing.length ) {
			setLoading( false );

			return;
		}

		setLoading( true );

		// In turn rather than all at once, so the first category paints while
		// the rest are still coming.
		( async () => {
			for ( const slug of missing ) {
				await load( slug );
			}

			setLoading( false );
		} )();
	}, [ categories, selected, loaded, load ] );

	const wanted =
		'all' === selected
			? categories.map( ( category ) => category.slug )
			: [ selected ];

	const patterns = wanted.flatMap( ( slug ) => loaded[ slug ] || [] );

	return { patterns, isLoading };
}
