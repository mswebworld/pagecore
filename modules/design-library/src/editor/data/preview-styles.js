/**
 * The stylesheet previews are drawn against, shared down the tree.
 *
 * It arrives with the library rather than in the editor's boot data, so it is
 * not available until the lightbox has opened. Passed through context because
 * the only thing that wants it, the preview frame, sits three components below
 * the one that fetches it.
 */

import { createContext, useContext } from '@wordpress/element';

const PreviewStylesContext = createContext( '' );

export const PreviewStylesProvider = PreviewStylesContext.Provider;

/**
 * The PageCore theme's default tokens, as CSS.
 *
 * @return {string} Empty until the library has arrived.
 */
export function usePreviewStyles() {
	return useContext( PreviewStylesContext );
}
