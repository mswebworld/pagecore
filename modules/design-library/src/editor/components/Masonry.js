/**
 * A masonry grid that reads left to right, a few rows at a time.
 *
 * CSS columns fill the first column top to bottom before starting the second,
 * so a category's patterns ran down one side of the grid and the last column
 * was left holding whatever came at the end. Here the cards are dealt across
 * the columns in turn instead - the first three make the first row, the next
 * three the second - and each column still stacks at its cards' own heights.
 *
 * Only a few rows are drawn to begin with. More are added as the bottom of the
 * grid comes near, so a category of forty patterns does not build forty cards
 * before the first one can be looked at.
 */

import { useViewportMatch } from '@wordpress/compose';
import {
	Fragment,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';

/**
 * Rows added each time the bottom of the grid comes into range.
 */
const ROWS_PER_BATCH = 3;

/**
 * How far below the visible area the next rows start drawing.
 */
const ROOT_MARGIN = '800px';

/**
 * The element the grid scrolls inside.
 *
 * The observer has to be given the scrolling panel as its root. Measured
 * against the window instead, the panel clips the grid's bottom edge and the
 * margin never gets the chance to draw ahead.
 *
 * @param {Element} element Somewhere inside the panel.
 * @return {Element|null} The panel, or null for the window.
 */
export function scrollRoot( element ) {
	return element?.closest( '.pagecore-design-library__panel' ) || null;
}

/**
 * Render the grid.
 *
 * @param {Object}   props            Component props.
 * @param {Array}    props.items      Everything that may be shown, in order.
 * @param {Function} props.renderItem Called with one item, returns its card.
 * @param {Function} props.getKey     Called with one item, returns its key.
 * @param {string}   props.resetKey   Changes when the list means something
 *                                    else, which starts it from the top again.
 * @return {Element} The grid.
 */
export default function Masonry( { items, renderItem, getKey, resetKey = '' } ) {
	// The same breakpoints the stylesheet used for its column counts.
	const isWide = useViewportMatch( 'wide' );
	const isMedium = useViewportMatch( 'medium' );
	const columns = isWide ? 3 : isMedium ? 2 : 1;
	const batch = columns * ROWS_PER_BATCH;

	const [ count, setCount ] = useState( batch );
	const sentinel = useRef( null );

	// A new category or a new search is a new list, so it starts from a
	// single batch again. More arriving for the same list, as "All" does
	// category by category, keeps what has already been drawn.
	useEffect( () => {
		setCount( batch );
	}, [ resetKey, batch ] );

	const shown = Math.min( count, items.length );
	const hasMore = shown < items.length;

	useEffect( () => {
		if ( ! hasMore || ! sentinel.current ) {
			return undefined;
		}

		if ( ! window.IntersectionObserver ) {
			setCount( items.length );

			return undefined;
		}

		// Recreated after every batch, and an observer reports straight away
		// when it starts, so a short batch that leaves the bottom still in
		// range is followed by the next without waiting for a scroll.
		const observer = new window.IntersectionObserver(
			( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					observer.disconnect();
					setCount( ( previous ) => previous + batch );
				}
			},
			{ root: scrollRoot( sentinel.current ), rootMargin: ROOT_MARGIN }
		);

		observer.observe( sentinel.current );

		return () => observer.disconnect();
	}, [ hasMore, shown, batch, items.length ] );

	const dealt = useMemo( () => {
		const lists = Array.from( { length: columns }, () => [] );

		items.slice( 0, shown ).forEach( ( item, index ) => {
			lists[ index % columns ].push( item );
		} );

		return lists;
	}, [ items, shown, columns ] );

	return (
		<>
			<div className="pagecore-design-library__masonry">
				{ dealt.map( ( list, column ) => (
					<div
						key={ column }
						className="pagecore-design-library__masonry-column"
					>
						{ list.map( ( item ) => (
							<Fragment key={ getKey( item ) }>
								{ renderItem( item ) }
							</Fragment>
						) ) }
					</div>
				) ) }
			</div>

			{ hasMore && (
				<div
					ref={ sentinel }
					className="pagecore-design-library__masonry-more"
					aria-hidden="true"
				/>
			) }
		</>
	);
}
