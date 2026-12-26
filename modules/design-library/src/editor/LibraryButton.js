/**
 * The header button, and the lightbox it opens.
 */

import { Button } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import LibraryModal from './LibraryModal';
import { boot, core } from './data/boot';

/**
 * Render the button.
 *
 * @return {Element} Button, plus the lightbox while it is open.
 */
export default function LibraryButton() {
	const [ isOpen, setOpen ] = useState( false );

	// Opening on a new page is a site option on the PageCore screen, so it
	// is read once here rather than watched.
	useEffect( () => {
		if ( boot().autoOpen && isNewPost() ) {
			setOpen( true );
		}
	}, [] );

	return (
		<>
			<Button
				className="pagecore-design-library__button"
				variant="primary"
				icon={ <LibraryIcon /> }
				onClick={ () => setOpen( true ) }
				__next40pxDefaultSize
			>
				{ __( 'PageCore Library', 'pagecore' ) }
			</Button>
			{ isOpen && <LibraryModal onClose={ () => setOpen( false ) } /> }
		</>
	);
}

/**
 * Whether the editor was opened on a page that has never been saved.
 *
 * @return {boolean} True on post-new.php.
 */
function isNewPost() {
	return window.location.pathname.endsWith( '/post-new.php' );
}

/**
 * The mark on the button: the white PageCore symbol, for the blue button.
 *
 * A PNG rather than an SVG: at 20px it renders smoother than the vector.
 *
 * @return {Element} The symbol image.
 */
function LibraryIcon() {
	return (
		<img
			className="pagecore-design-library__button-mark"
			src={ `${ core().pluginUrl || '' }images/pagecore-symbol-dark.png` }
			alt=""
			width="20"
			height="20"
		/>
	);
}
