/**
 * Asking whether to use the SVG icons before a pattern or page goes in.
 *
 * A design with SVG icons, on a site that does not take SVG uploads, can
 * either have its icons copied in, cleaned first, or put the placeholder icon
 * where each one was. Nothing is ever left loading from the server the design
 * came from. The question sits over the lightbox in place of the "Inserting…"
 * card, and nothing has been copied yet while it waits.
 *
 * It is asked once. The answer is remembered, it is the same choice as the
 * one on the PageCore Settings screen, and the question says so. It never
 * changes which files the site accepts as uploads.
 */

import { Button } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * The question itself.
 *
 * @param {Object}   props          Component props.
 * @param {number}   props.count    How many SVG icons the design uses.
 * @param {Function} props.onChoose Called with 'svg', 'placeholder' or null.
 * @return {Element} The card.
 */
function SvgChoice( { count, onChoose } ) {
	const first = useRef();

	useEffect( () => {
		first.current?.focus();
	}, [] );

	/*
	 * Escape answers the question as Cancel rather than closing the whole
	 * lightbox. The lightbox listens on the document too, so this listens in
	 * the capture phase, which runs first, and stops the key there.
	 */
	useEffect( () => {
		const onKeyDown = ( event ) => {
			if ( 'Escape' === event.key ) {
				event.stopPropagation();
				onChoose( null );
			}
		};

		document.addEventListener( 'keydown', onKeyDown, true );

		return () => document.removeEventListener( 'keydown', onKeyDown, true );
	}, [ onChoose ] );

	return (
		<div className="pagecore-design-library__busy">
			<div
				className="pagecore-design-library__busy-card pagecore-design-library__svg-choice"
				role="alertdialog"
				aria-modal="true"
				aria-labelledby="pagecore-svg-choice-title"
				aria-describedby="pagecore-svg-choice-text"
			>
				<h3 id="pagecore-svg-choice-title">
					{ __( 'Use the SVG icons?', 'pagecore' ) }
				</h3>
				<p id="pagecore-svg-choice-text">
					{ sprintf(
						/* translators: %d: number of SVG icons. */
						_n(
							'This design uses %d SVG icon, and this site does not allow SVG uploads.',
							'This design uses %d SVG icons, and this site does not allow SVG uploads.',
							count,
							'pagecore'
						),
						count
					) }
				</p>
				<p>
					{ __(
						'PageCore can copy these icons into your media library, cleaned first, without changing which files your site accepts as uploads. Or it can use a placeholder icon in their place, for you to replace with your own. Your answer is remembered, and you can change it under PageCore > Settings.',
						'pagecore'
					) }
				</p>
				<div className="pagecore-design-library__svg-choice-actions">
					<Button
						ref={ first }
						variant="primary"
						onClick={ () => onChoose( 'svg' ) }
						__next40pxDefaultSize
					>
						{ __( 'Use SVG icons', 'pagecore' ) }
					</Button>
					<Button
						variant="secondary"
						onClick={ () => onChoose( 'placeholder' ) }
						__next40pxDefaultSize
					>
						{ __( 'Use placeholder icons', 'pagecore' ) }
					</Button>
					<Button
						variant="tertiary"
						onClick={ () => onChoose( null ) }
						__next40pxDefaultSize
					>
						{ __( 'Cancel', 'pagecore' ) }
					</Button>
				</div>
			</div>
		</div>
	);
}

/**
 * The question, and a way to ask it from an insert.
 *
 * @return {Array} The card to render, or null; and ask( count ), which
 *                 resolves to the answer.
 */
export function useSvgChoice() {
	const [ pending, setPending ] = useState( null );
	const waiting = useRef( null );

	const ask = useCallback(
		( count ) =>
			new Promise( ( resolve ) => {
				waiting.current = resolve;
				setPending( { count } );
			} ),
		[]
	);

	const answer = useCallback( ( choice ) => {
		const resolve = waiting.current;

		waiting.current = null;
		setPending( null );

		if ( resolve ) {
			resolve( choice );
		}
	}, [] );

	// The lightbox closing mid-question counts as cancelling, so the insert
	// that asked is never left waiting.
	useEffect( () => () => waiting.current?.( null ), [] );

	const card = pending ? (
		<SvgChoice count={ pending.count } onChoose={ answer } />
	) : null;

	return [ card, ask ];
}
