/**
 * The synced library, and the calls that read or refresh it.
 */

import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';

import { runLimited } from '@pagecore/admin/run-limited';

const BASE = '/pagecore/v1/design-library';

/**
 * Read the library as the last sync left it.
 *
 * @return {Promise<Object>} Keys: synced, kits, categories, errors, pending,
 *                           sources, previewStyles, palette.
 */
function fetchLibrary() {
	return apiFetch( { path: BASE } );
}

/**
 * Begin a sync: the pattern categories are read again.
 *
 * @return {Promise<Object>} Keys: synced, categories, sources.
 */
function startSync() {
	return apiFetch( { path: `${ BASE }/sync`, method: 'POST' } );
}

/**
 * Failures where this site's answer never arrived whole: the connection
 * dropped, or a busy server cut the request off and sent an error page
 * instead. The same codes the import wizard calls connection problems.
 */
const RETRY_CODES = [ 'fetch_error', 'invalid_json' ];

/**
 * How many more times such a request is tried, and how long to wait first.
 */
const RETRIES = 2;
const RETRY_WAIT = 2000;

/**
 * Read one demo's library again.
 *
 * A request that dropped is usually fine a moment later, so it is tried
 * again before the demo is reported as unreadable, rather than leaving that
 * to somebody pressing "Refresh the library".
 *
 * @param {string} slug    Kit slug.
 * @param {number} retries Tries left after this one.
 * @return {Promise<Object>} Keys: kit, error.
 */
function syncKit( slug, retries = RETRIES ) {
	return apiFetch( {
		path: `${ BASE }/sync/kit`,
		method: 'POST',
		data: { kit: slug },
	} ).catch( ( error ) => {
		if ( ! retries || ! RETRY_CODES.includes( error?.code ) ) {
			throw error;
		}

		return new Promise( ( resolve ) =>
			setTimeout( resolve, RETRY_WAIT )
		).then( () => syncKit( slug, retries - 1 ) );
	} );
}

/**
 * The library with one demo's answer in it.
 *
 * The kit takes its place in the order the list gives, so cards do not jump
 * about as the others arrive; a failure replaces any earlier one for it.
 *
 * @param {Object} library The library on screen.
 * @param {string} slug    Kit slug.
 * @param {Object} answer  Keys: kit, error.
 * @return {Object} The new library.
 */
function withKit( library, slug, answer ) {
	const order = library?.sources || [];
	const kits = ( library?.kits || [] ).filter( ( kit ) => kit.slug !== slug );
	const errors = ( library?.errors || [] ).filter(
		( item ) => item.slug !== slug
	);

	if ( answer.kit ) {
		kits.push( answer.kit );
		kits.sort(
			( a, b ) => order.indexOf( a.slug ) - order.indexOf( b.slug )
		);
	}

	if ( answer.error ) {
		errors.push( answer.error );
	}

	return {
		...library,
		kits,
		errors,
		pending: ( library?.pending || [] ).filter( ( item ) => item !== slug ),
	};
}

/**
 * Fetch one category's patterns.
 *
 * A category at a time: the whole library's markup is far more than anybody
 * looks at in one sitting, and holding it all would put the popup back where
 * it started.
 *
 * @param {string} category Category slug.
 * @return {Promise<Object>} Keys: category, patterns.
 */
export function fetchPatterns( category ) {
	return apiFetch( {
		path: `${ BASE }/patterns?category=${ encodeURIComponent( category ) }`,
	} );
}

/**
 * Fetch the block markup of one page or pattern.
 *
 * Proxied through this site, because the demo is on another origin.
 *
 * @param {string} kit Kit slug.
 * @param {number} id  Post id on the demo site.
 * @return {Promise<Object>} Keys: id, content.
 */
export function fetchContent( kit, id ) {
	return apiFetch( {
		path: `${ BASE }/content?kit=${ encodeURIComponent( kit ) }&id=${ id }`,
	} );
}

/**
 * Hold the library, and expose a way to refresh it.
 *
 * The first time the library is opened on a site, and for any listed demo
 * never read here, the missing demos are read straight away, one request per
 * demo and a few at a time, each kit shown as it arrives.
 *
 * @return {Object} Keys: library, isLoading, isSyncing, isPreparing, error,
 *                  sync. isPreparing is true until a sync's pattern categories
 *                  are in.
 */
export function useLibrary() {
	const [ library, setLibrary ] = useState( null );
	const [ isLoading, setLoading ] = useState( true );
	const [ isSyncing, setSyncing ] = useState( false );
	const [ isPreparing, setPreparing ] = useState( false );
	const [ error, setError ] = useState( null );
	const mounted = useRef( true );

	// Read the given demos. With fresh, the pattern categories are read again
	// too, which is what pressing Sync means; that request runs beside the
	// demos rather than before them.
	const read = useCallback( async ( slugs, fresh ) => {
		const update = ( change ) => mounted.current && setLibrary( change );

		setSyncing( true );
		setPreparing( fresh );
		setError( null );

		const categories = fresh
			? startSync()
					.then( ( base ) =>
						update( ( current ) => ( {
							...current,
							synced: base.synced,
							categories: base.categories,
							sources: base.sources,
						} ) )
					)
					.catch( ( next ) => mounted.current && setError( next ) )
					.finally( () => mounted.current && setPreparing( false ) )
			: Promise.resolve();

		const kits = runLimited( slugs, ( slug ) =>
			syncKit( slug )
				.then( ( answer ) =>
					update( ( current ) => withKit( current, slug, answer ) )
				)
				.catch( ( next ) =>
					update( ( current ) =>
						withKit( current, slug, {
							error: {
								slug,
								name: slug,
								url: '',
								message: next.message,
							},
						} )
					)
				)
		);

		await Promise.all( [ categories, kits ] );

		if ( mounted.current ) {
			setSyncing( false );
		}
	}, [] );

	useEffect( () => {
		mounted.current = true;

		fetchLibrary()
			.then( ( next ) => {
				if ( ! mounted.current ) {
					return;
				}

				setLibrary( next );
				setLoading( false );

				if ( ! next.synced ) {
					read( next.sources || [], true );
				} else if ( next.pending?.length ) {
					read( next.pending, false );
				}
			} )
			.catch( ( next ) => {
				if ( mounted.current ) {
					setError( next );
					setLoading( false );
				}
			} );

		return () => {
			mounted.current = false;
		};
	}, [ read ] );

	const sync = useCallback(
		() => read( library?.sources || [], true ),
		[ read, library ]
	);

	return { library, isLoading, isSyncing, isPreparing, error, sync };
}
