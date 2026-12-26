/**
 * What the lightbox shows while something is being inserted.
 *
 * Copying a page's images in takes seconds, and the editor's own snackbars
 * render underneath the lightbox, so without this the only sign of work is a
 * small spinner on a button. People read that as a broken button and press it
 * again. This covers the lightbox, says what is happening, and swallows the
 * clicks that would otherwise start a second insert.
 */

import { Spinner } from '@wordpress/components';

/**
 * Render the cover.
 *
 * @param {Object} props         Component props.
 * @param {string} props.message What is being done.
 * @return {Element} The cover.
 */
export default function BusyOverlay( { message } ) {
	return (
		<div
			className="pagecore-design-library__busy"
			role="alert"
			aria-live="assertive"
		>
			<div className="pagecore-design-library__busy-card">
				<Spinner />
				<p>{ message }</p>
			</div>
		</div>
	);
}
