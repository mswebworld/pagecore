/**
 * A pattern drawn as blocks, at the width it was designed for.
 *
 * The editor's own BlockPreview does the work, which is what makes the preview
 * show real theme styles rather than an approximation of them. Parsing is the
 * expensive half, so it is held until the markup actually changes.
 *
 * The PageCore theme's default tokens are laid over the top. Without them a
 * preview picks up whatever this site has been styled into, and the same
 * pattern looks different on every site that browses the library. The library
 * is meant to show what a pattern is, so it is drawn against the theme's own
 * defaults instead.
 */

import { BlockPreview } from '@wordpress/block-editor';
import { parse } from '@wordpress/blocks';
import { useMemo } from '@wordpress/element';

import { usePreviewStyles } from '../data/preview-styles';
import { applyScheme } from '../data/schemes';

/**
 * The width a pattern is laid out at before being scaled into its card.
 *
 * Patterns are designed against a desktop canvas, so previewing them at the
 * card's real width would reflow them into their mobile layout and show
 * something the person is not about to insert.
 */
const PREVIEW_WIDTH = 1400;

/**
 * Render block markup.
 *
 * @param {Object} props               Component props.
 * @param {string} props.content       Serialized block markup.
 * @param {number} props.viewportWidth Width to lay the blocks out at.
 * @param {string} props.scheme        Colour scheme slug.
 * @return {Element} The preview.
 */
export default function BlockPreviewFrame( {
	content,
	viewportWidth = PREVIEW_WIDTH,
	scheme = 'default',
} ) {
	const parsed = useMemo( () => parse( content || '' ), [ content ] );

	// Kept apart from parsing, so changing scheme does not parse again.
	const blocks = useMemo(
		() => applyScheme( parsed, scheme ),
		[ parsed, scheme ]
	);

	// Appended after the editor's own styles, so the tokens defined here win
	// on source order without needing to out-specify anything.
	const css = usePreviewStyles();
	const styles = useMemo( () => ( css ? [ { css } ] : undefined ), [ css ] );

	if ( ! blocks.length ) {
		return null;
	}

	return (
		<BlockPreview
			blocks={ blocks }
			viewportWidth={ viewportWidth }
			additionalStyles={ styles }
		/>
	);
}
