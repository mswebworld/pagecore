/**
 * The hidden label on a page's top-level sections.
 *
 * It lives in the section's own block metadata, never in a class: categories
 * holds the section type ("pagecore-services"), pagecore.design the library
 * design the section is, when it is one. The layer name is never touched.
 * Visitors never see any of it; it is not in the page's HTML.
 */

import { select } from '@wordpress/data';
import { store as blockEditorStore } from '@wordpress/block-editor';

const PREFIX = 'pagecore-';

/**
 * The section's type, as the library category slug.
 *
 * @param {Object} attributes Block attributes.
 * @return {string} Category slug, or '' when the block carries no type.
 */
export function getType( attributes ) {
	const type = ( attributes?.metadata?.categories || [] ).find( ( slug ) =>
		slug.startsWith( PREFIX )
	);

	return type ? type.slice( PREFIX.length ) : '';
}

/**
 * The library design the section is.
 *
 * @param {Object} attributes Block attributes.
 * @return {string} Design id, or '' for a site's own section.
 */
export function getDesign( attributes ) {
	return attributes?.metadata?.pagecore?.design || '';
}

/**
 * Metadata carrying the label. Everything else the block had, a layer name
 * included, stays as it was.
 *
 * @param {Object|undefined} metadata The block's metadata.
 * @param {string}           type     Category slug.
 * @param {string}           design   Design id.
 * @return {Object} Metadata.
 */
export function withLabel( metadata, type, design ) {
	const others = ( metadata?.categories || [] ).filter(
		( slug ) => ! slug.startsWith( PREFIX )
	);

	return {
		...( metadata || {} ),
		categories: [ ...others, PREFIX + type ],
		pagecore: { ...( metadata?.pagecore || {} ), design },
	};
}

/**
 * Whether a block is a section: directly in the page's content, with or
 * without the template shown around it.
 *
 * @param {string} clientId Block.
 * @return {boolean} Whether it is a section.
 */
export function isSection( clientId ) {
	const { getBlockRootClientId, getBlockName } = select( blockEditorStore );
	const root = getBlockRootClientId( clientId );

	return ! root || 'core/post-content' === getBlockName( root );
}
