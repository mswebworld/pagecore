/**
 * A preview that is not drawn until somebody can see it.
 *
 * Every preview is a whole block editor in an iframe. Mounting one per card
 * up front is what makes a large library lock the browser up, so a card holds
 * its place at an estimated height and only builds the real thing when it
 * comes near the viewport. Once built it stays built, because tearing previews
 * down as they scroll away would rebuild them on the way back.
 */

import { useEffect, useRef, useState } from '@wordpress/element';

import BlockPreviewFrame from './BlockPreviewFrame';
import { scrollRoot } from './Masonry';

/**
 * How far outside the viewport a card starts drawing, so it is ready by the
 * time it arrives.
 */
const ROOT_MARGIN = '600px';

/**
 * Render the placeholder, then the preview.
 *
 * @param {Object} props         Component props.
 * @param {string} props.content Serialized block markup.
 * @param {string} props.scheme  Colour scheme slug.
 * @return {Element} The preview, or the space it will take.
 */
export default function LazyPreview( { content, scheme } ) {
	const [ isVisible, setVisible ] = useState( false );
	const ref = useRef( null );

	useEffect( () => {
		if ( isVisible || ! ref.current ) {
			return undefined;
		}

		// Without IntersectionObserver every preview simply draws, which is
		// the old behaviour rather than a broken one.
		if ( ! window.IntersectionObserver ) {
			setVisible( true );

			return undefined;
		}

		const observer = new window.IntersectionObserver(
			( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					setVisible( true );
					observer.disconnect();
				}
			},
			// Against the scrolling panel, or the margin is clipped away and
			// a preview only starts building once it is already on screen.
			{ root: scrollRoot( ref.current ), rootMargin: ROOT_MARGIN }
		);

		observer.observe( ref.current );

		return () => observer.disconnect();
	}, [ isVisible ] );

	return (
		<div ref={ ref } className="pagecore-design-library__lazy">
			{ isVisible ? (
				<BlockPreviewFrame content={ content } scheme={ scheme } />
			) : (
				<span
					className="pagecore-design-library__lazy-placeholder"
					aria-hidden="true"
				/>
			) }
		</div>
	);
}
