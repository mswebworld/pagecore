/**
 * Mount the Design Library button in the block editor header.
 *
 * The editor header has no slot a plugin can fill on the left hand side, so
 * the button is rendered into a node of our own placed after the toolbar's
 * last control. The header is built after this script runs and is rebuilt
 * whenever the editor remounts, so an observer puts the button back rather
 * than a one time query missing it.
 */

import { createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';

import LibraryButton from './LibraryButton';
import './change-design';

/**
 * Selectors the header toolbar has gone by, newest first.
 *
 * WordPress renamed these components over several releases and PageCore
 * supports more than one, so the first match wins rather than the newest name
 * being assumed.
 */
const TOOLBAR_SELECTORS = [
	'.editor-header__toolbar',
	'.edit-post-header__toolbar',
	'.edit-site-header-edit-mode__start',
	'.edit-post-header-toolbar',
];

const MOUNT_CLASS = 'pagecore-design-library__mount';

/**
 * The editor's header toolbar, whichever name this version uses.
 *
 * @return {HTMLElement|null} The toolbar, or null before the editor has drawn.
 */
function findToolbar() {
	for ( const selector of TOOLBAR_SELECTORS ) {
		const node = document.querySelector( selector );

		if ( node ) {
			return node;
		}
	}

	return null;
}

/**
 * Put the button in the toolbar, unless it is already there.
 *
 * @return {boolean} Whether a button is now mounted.
 */
function mount() {
	const toolbar = findToolbar();

	if ( ! toolbar ) {
		return false;
	}

	const existing = toolbar.querySelector( `.${ MOUNT_CLASS }` );

	if ( existing ) {
		// Re-rendering the toolbar re-inserts the editor's own controls around
		// any node it does not know about, which walks the button towards the
		// front. Putting it back costs nothing once it is already last, and the
		// move is a no-op that raises no further mutations.
		if ( toolbar.lastElementChild !== existing ) {
			toolbar.appendChild( existing );
		}

		return true;
	}

	const mountPoint = document.createElement( 'div' );
	mountPoint.className = MOUNT_CLASS;
	toolbar.appendChild( mountPoint );

	createRoot( mountPoint ).render( <LibraryButton /> );

	return true;
}

domReady( () => {
	mount();

	// The header lands a tick or two after the editor script runs, it is thrown
	// away and rebuilt when the editor switches between the post and the site
	// editor, and it reorders itself as the editor re-renders. Watching covers
	// all three with the same code, so it keeps running after the first mount.
	const observer = new window.MutationObserver( () => mount() );

	observer.observe( document.body, { childList: true, subtree: true } );
} );
