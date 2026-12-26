/**
 * The patterns, pages and kits this person has saved.
 */

import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';

const BASE = '/pagecore/v1/design-library';

/**
 * Hold the saved list, and expose a way to add to or take from it.
 *
 * The heart is drawn from local state straight away and the request is sent
 * after, because waiting for a round trip to fill in a heart feels broken. A
 * failure puts the list back the way the server has it.
 *
 * @return {Object} Keys: favorites, isFavorite, toggle.
 */
export function useFavorites() {
	const [ favorites, setFavorites ] = useState( [] );

	useEffect( () => {
		let cancelled = false;

		apiFetch( { path: `${ BASE }/favorites` } )
			.then( ( next ) => {
				if ( ! cancelled ) {
					setFavorites( next || [] );
				}
			} )
			.catch( () => {} );

		return () => {
			cancelled = true;
		};
	}, [] );

	const isFavorite = useCallback(
		( id, type = 'pattern' ) =>
			favorites.some(
				( favorite ) => favorite.type === type && favorite.id === id
			),
		[ favorites ]
	);

	const toggle = useCallback(
		( id, type = 'pattern' ) => {
			const previous = favorites;
			const next = isFavorite( id, type )
				? favorites.filter(
						( favorite ) =>
							! ( favorite.type === type && favorite.id === id )
					)
				: [ ...favorites, { type, id } ];

			setFavorites( next );

			apiFetch( {
				path: `${ BASE }/favorites`,
				method: 'POST',
				data: { type, id, status: ! isFavorite( id, type ) },
			} )
				.then( ( saved ) => setFavorites( saved || next ) )
				.catch( () => setFavorites( previous ) );
		},
		[ favorites, isFavorite ]
	);

	return { favorites, isFavorite, toggle };
}
