/**
 * Colour schemes a pattern can be previewed and inserted in.
 *
 * A scheme is a class on each of the pattern's top level groups. What the
 * class does is in css/color-schemes.css, which the plugin loads everywhere
 * blocks are drawn, so a pattern looks the same in the lightbox, the editor
 * and on the page.
 */

import { __ } from '@wordpress/i18n';

/**
 * The schemes, in the order the swatches show them.
 *
 * Swatch is the palette colour the section ends up behind, and is read from
 * the palette the previews are drawn in.
 */
export const SCHEMES = [
	{ slug: 'default', label: __( 'Default', 'pagecore' ), swatch: 'pc-background' },
	{ slug: 'soft', label: __( 'Soft', 'pagecore' ), swatch: 'pc-section' },
	{ slug: 'dark', label: __( 'Dark', 'pagecore' ), swatch: 'pc-headings' },
	{ slug: 'accent', label: __( 'Accent', 'pagecore' ), swatch: 'pc-accent' },
];

const PREFIX = 'pc-scheme-';

/**
 * Section styles and backgrounds that mean a pattern was written dark.
 *
 * A scheme re-points the light palette, so on a section that already uses
 * the dark end for its background it would turn the section over rather than
 * recolour it. Those patterns keep the colours they were designed in.
 */
const DARK_STYLES = [ 'is-style-pc-dark-section', 'is-style-pc-accent-section' ];
const DARK_BACKGROUNDS = [ 'pc-headings', 'pc-accent', 'pc-accent-dark' ];

/**
 * Whether a group has a background a scheme cannot recolour.
 *
 * @param {Object} attributes Block attributes.
 * @return {boolean} True when a scheme should leave it alone.
 */
function isWrittenDark( attributes ) {
	const classes = ( attributes.className || '' ).split( /\s+/ );

	if ( classes.some( ( name ) => DARK_STYLES.includes( name ) ) ) {
		return true;
	}

	if ( attributes.gradient || attributes.style?.color?.gradient ) {
		return true;
	}

	const inline = attributes.style?.color?.background || '';

	return DARK_BACKGROUNDS.some(
		( slug ) =>
			attributes.backgroundColor === slug ||
			inline === `var:preset|color|${ slug }`
	);
}

/**
 * Put blocks in a scheme.
 *
 * Only top level groups take it. A pattern whose outer block is a cover
 * already has its own image and overlay to be read against.
 *
 * @param {Object[]} blocks Parsed blocks.
 * @param {string}   scheme Scheme slug.
 * @return {Object[]} The blocks, as they are for the default scheme.
 */
export function applyScheme( blocks, scheme ) {
	if ( ! scheme || 'default' === scheme ) {
		return blocks;
	}

	return blocks.map( ( block ) => {
		if (
			'core/group' !== block.name ||
			isWrittenDark( block.attributes )
		) {
			return block;
		}

		const classes = ( block.attributes.className || '' )
			.split( /\s+/ )
			.filter( ( name ) => name && ! name.startsWith( PREFIX ) );

		return {
			...block,
			attributes: {
				...block.attributes,
				className: [ ...classes, PREFIX + scheme ].join( ' ' ),
			},
		};
	} );
}
