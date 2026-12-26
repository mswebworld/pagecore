/**
 * Putting a pattern or a page into the post being edited.
 *
 * Nothing here replaces what is already on the page, except changeDesign(),
 * and only because the person asked for it. A pattern goes in where the person
 * is working; a page template goes on the end. All of them sit on the undo
 * stack as one step.
 */

import apiFetch from '@wordpress/api-fetch';
import { parse } from '@wordpress/blocks';
import { dispatch, select } from '@wordpress/data';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as editorStore } from '@wordpress/editor';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

import { applyScheme } from './schemes';
import { getType, withLabel } from '../change-design/labels';

const BASE = '/pagecore/v1/design-library';

/**
 * Thrown when the person cancels an insert, so it is not reported as a failure.
 */
export class InsertCancelled extends Error {}

/**
 * Copy the images in and get back markup that points at this site's copies.
 *
 * On a site that does not take SVG, the first markup with SVG icons comes
 * back asking for a decision before anything is copied: use the SVG icons, or
 * use the placeholder icon. The question goes to askSvg, the markup is sent
 * again with the answer, and the server remembers it.
 *
 * @param {string}   content Serialized block markup.
 * @param {string}   kit     Kit the markup came from, for a page template. A
 *                           pattern belongs to no site and passes nothing.
 * @param {Function} askSvg  Resolves to 'svg', 'placeholder', or null to
 *                           cancel. Given the number of SVG icons.
 * @return {Promise<Object>} Keys: content, imported, placeholders, failed.
 */
async function prepare( content, kit, askSvg ) {
	const request = ( svg ) =>
		apiFetch( {
			path: `${ BASE }/prepare`,
			method: 'POST',
			data: { kit, content, svg },
		} );

	const prepared = await request( '' );

	if ( ! prepared.needsSvgDecision ) {
		return prepared;
	}

	const answer = await askSvg( prepared.svgCount );

	if ( ! answer ) {
		throw new InsertCancelled();
	}

	return request( answer );
}

/**
 * The nearest place these blocks are actually allowed to go.
 *
 * The block the person has selected may sit inside something that will not
 * take a whole section, a locked container or a block with its own allowed
 * list. Rather than refuse, walk up its ancestors until one accepts, and fall
 * back to the top level of the post.
 *
 * @param {Array}       blocks Blocks about to be inserted.
 * @param {string|null} from   Client id to start looking from.
 * @return {string|null|false} Root to insert into, or false when nowhere will.
 */
function findInsertTarget( blocks, from ) {
	const { canInsertBlockType, getBlockRootClientId } =
		select( blockEditorStore );

	const accepts = ( root ) =>
		blocks.every( ( block ) => canInsertBlockType( block.name, root ) );

	let current = from || null;

	while ( current ) {
		if ( accepts( current ) ) {
			return current;
		}

		current = getBlockRootClientId( current ) || null;
	}

	/*
	 * Nothing on the way up accepted it, so it goes at the top level of the
	 * post. This used to return false, which made insertPattern throw and put
	 * nothing anywhere.
	 *
	 * Refusing was the wrong call. A page template lands at the document root
	 * without consulting anybody, so a pattern being turned away for sitting
	 * in the wrong place makes the smaller of the two features the fussier
	 * one, and the person is told their pattern is the problem when their
	 * cursor was. Putting it at the end is always possible and always
	 * undoable, and the editor scrolls to it so it is not a silent landing.
	 */
	return null;
}

/**
 * The document the editor canvas is drawing in.
 *
 * Current WordPress renders the canvas inside an iframe, so a block element is
 * not in the page's own document. Older versions, and some editors, do not
 * iframe it, hence the fallback.
 *
 * @return {Document} The canvas document, or this one.
 */
function canvasDocument() {
	const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
	const inner = frame?.contentDocument || frame?.contentWindow?.document;

	return inner || document;
}

/**
 * Bring a freshly inserted block into view.
 *
 * Selection is deliberately left where it was, so without this an insert at
 * the end of a long page looks like nothing happened. The element does not
 * exist until the editor has rendered it, which is why this waits for it
 * rather than assuming a fixed delay is long enough.
 *
 * @param {string} clientId Block to scroll to.
 * @return {void}
 */
function scrollToBlock( clientId ) {
	if ( ! clientId ) {
		return;
	}

	const deadline = Date.now() + 4000;

	const attempt = () => {
		const node = canvasDocument().getElementById( `block-${ clientId }` );

		if ( node ) {
			const still = window.matchMedia(
				'(prefers-reduced-motion: reduce)'
			).matches;

			node.scrollIntoView( {
				behavior: still ? 'auto' : 'smooth',
				block: 'center',
			} );

			return;
		}

		if ( Date.now() < deadline ) {
			window.setTimeout( attempt, 100 );
		}
	};

	attempt();
}

/**
 * Insert blocks, or explain why they cannot go in.
 *
 * @param {Array}       blocks Blocks to insert.
 * @param {number|null} index  Position within the root, or null for the end.
 * @param {string|null} root   Client id to insert into, null for top level.
 * @return {Promise<void>} Settles once the blocks are in.
 */
async function put( blocks, index, root ) {
	const { insertBlocks } = dispatch( blockEditorStore );

	// The last argument keeps the editor's selection where it was. Without it
	// the canvas jumps to the new blocks and the person loses their place.
	await insertBlocks( blocks, index, root ?? undefined, false );

	scrollToBlock( blocks[ 0 ]?.clientId );
}

/**
 * What an insert brought with it, for the notice.
 *
 * @param {Object} prepared Answer from prepare().
 * @return {Object} Keys: imported, placeholders, failed, formPlugins.
 */
function summary( prepared ) {
	return {
		imported: prepared.imported || 0,
		placeholders: prepared.placeholders || 0,
		// Images that could not be copied in and show the placeholder image.
		failed: prepared.failed || 0,
		// Form plugins that are not active: their form block came in as a
		// marker, and the person needs to know what to do with it.
		formPlugins: prepared.formPlugins || [],
	};
}

/**
 * Insert a pattern where the person is working.
 *
 * @param {string}      content Serialized block markup.
 * @param {string}      scheme  Colour scheme slug.
 * @param {Function}    askSvg  Asks whether to use SVG icons; see prepare().
 * @param {Object|null} label   The section's type and design: { type, design }.
 * @return {Promise<Object>} Keys: imported, placeholders, failed.
 */
export async function insertPattern( content, scheme, askSvg, label = null ) {
	const prepared = await prepare( content, '', askSvg );
	const blocks = applyScheme( parse( prepared.content ), scheme );

	// The section's hidden label, so "Change design" knows what it is.
	if ( label?.type && blocks[ 0 ] ) {
		blocks[ 0 ].attributes.metadata = withLabel(
			blocks[ 0 ].attributes.metadata,
			label.type,
			label.design
		);
	}

	if ( ! blocks.length ) {
		return summary( {} );
	}

	const { getBlockInsertionPoint, getBlockCount } =
		select( blockEditorStore );

	const point = getBlockInsertionPoint();
	const target = findInsertTarget( blocks, point.rootClientId );

	// The insertion point's index only means anything within the root it came
	// from. Having walked somewhere else, go on the end of wherever we landed.
	const index =
		target === ( point.rootClientId ?? null )
			? point.index
			: getBlockCount( target ?? undefined );

	await put( blocks, index, target );

	return summary( prepared );
}

/**
 * Add a whole page template after everything already on the page.
 *
 * Appended rather than substituted: a template is another section to build
 * with, and quietly throwing away someone's work is not something a button
 * should do. An empty post simply receives it as its first content.
 *
 * @param {string}   kit     Kit slug.
 * @param {string}   content Serialized block markup.
 * @param {Function} askSvg  Asks whether to use SVG icons; see prepare().
 * @return {Promise<Object>} Keys: imported, placeholders, failed.
 */
export async function insertPage( kit, content, askSvg ) {
	const prepared = await prepare( content, kit, askSvg );
	const blocks = parse( prepared.content );

	if ( ! blocks.length ) {
		return summary( {} );
	}

	const { getBlockCount } = select( blockEditorStore );

	await put( blocks, getBlockCount(), null );

	return summary( prepared );
}

/**
 * The section's look, its style (is-style-*) and colour scheme (pc-scheme-*),
 * carried over to a new design, which drops its own.
 *
 * @param {string|undefined} className The new design's classes.
 * @param {string|undefined} from      The section's classes.
 * @return {string|undefined} Classes.
 */
function keepLook( className, from ) {
	const look =
		( from || '' ).match( /\b(?:is-style|pc-scheme)-[a-z0-9-]+/g ) || [];
	const rest = ( className || '' )
		.replace( /\b(?:is-style|pc-scheme)-[a-z0-9-]+/g, '' )
		.split( /\s+/ )
		.filter( Boolean );

	return [ ...rest, ...look ].join( ' ' ) || undefined;
}

/**
 * WordPress's own message at the bottom of the editor, with Undo.
 *
 * @param {string} message What happened.
 * @return {void}
 */
function undoNotice( message ) {
	dispatch( noticesStore ).createSuccessNotice( message, {
		type: 'snackbar',
		id: 'pagecore-change-design',
		actions: [
			{
				label: __( 'Undo', 'pagecore' ),
				onClick: () => dispatch( editorStore ).undo(),
			},
		],
	} );
}

/**
 * Change a section to another design, or add that design under it.
 *
 * The design goes through prepare() like any library insert, so its images are
 * copied into the Media Library. The section's look goes with it.
 *
 * In place, the section stays the same block: its settings and contents are
 * changed rather than the block swapped for a new one, so it stays selected
 * and the sidebar is not rebuilt (no flicker). Settings the new design does not
 * have are cleared, and the change is one undo step.
 *
 * @param {Object}   registry         The data registry, for the one-step batch.
 * @param {string}   clientId         The section.
 * @param {Object}   design           Library pattern: id, content.
 * @param {Object}   options          Options.
 * @param {boolean}  options.addBelow Add under the section instead of changing it.
 * @param {Function} options.askSvg   Asks whether to use SVG icons; see prepare().
 * @param {Function} options.onSwap   Told the new block's clientId just before
 *                                    the section is swapped for another block.
 * @return {Promise<void>} Settles once the change is made.
 */
export async function changeDesign(
	registry,
	clientId,
	design,
	{ addBelow, askSvg, onSwap }
) {
	const prepared = await prepare( design.content, '', askSvg );
	const editor = select( blockEditorStore );
	const now = editor.getBlock( clientId );
	let next = parse( prepared.content ).find( ( block ) => block.name );

	if ( ! next || ! now ) {
		return;
	}

	/**
	 * Filters the new design before it goes in, e.g. to carry the section's
	 * own text into it (PageCore Pro). Return the same block, changed or not.
	 *
	 * @param {Object} next The new design's block, parsed.
	 * @param {Object} now  The section as it is, with its inner blocks.
	 */
	next = applyFilters( 'pagecore.changeDesign.design', next, now );

	const type = getType( now.attributes );
	const {
		insertBlocks,
		replaceBlocks,
		updateBlockAttributes,
		replaceInnerBlocks,
	} = dispatch( blockEditorStore );

	next.attributes.className = keepLook(
		next.attributes.className,
		now.attributes.className
	);

	if ( addBelow ) {
		next.attributes.metadata = withLabel(
			next.attributes.metadata,
			type,
			design.id
		);

		// The section stays selected, so its sidebar is not rebuilt.
		await insertBlocks(
			next,
			editor.getBlockIndex( clientId ) + 1,
			editor.getBlockRootClientId( clientId ) || undefined,
			false
		);
		scrollToBlock( next.clientId );
		undoNotice(
			changeMessage( __( 'Design added below.', 'pagecore' ), next )
		);

		return;
	}

	next.attributes.metadata = withLabel(
		now.attributes.metadata,
		type,
		design.id
	);

	if ( now.name !== next.name ) {
		onSwap?.( next.clientId );
		replaceBlocks( clientId, next );
	} else {
		const cleared = Object.fromEntries(
			Object.keys( now.attributes ).map( ( key ) => [ key, undefined ] )
		);

		registry.batch( () => {
			updateBlockAttributes( clientId, {
				...cleared,
				...next.attributes,
			} );
			replaceInnerBlocks( clientId, next.innerBlocks, false );
		} );
	}

	undoNotice( changeMessage( __( 'Design changed.', 'pagecore' ), next ) );
}

/**
 * The message after a change, which other plugins may add to.
 *
 * @param {string} text  What happened.
 * @param {Object} block The new design's block.
 * @return {string} The message.
 */
function changeMessage( text, block ) {
	return applyFilters( 'pagecore.changeDesign.message', text, block );
}
