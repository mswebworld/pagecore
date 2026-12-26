/**
 * Read and write one class in a block's className attribute.
 *
 * The block editor keeps every class a block carries in one space separated
 * string, the same one the Additional CSS class(es) field edits. A switch that
 * is stored as a class has to leave everything else in that string exactly as
 * the person typed it.
 */

/**
 * The classes in a className attribute.
 *
 * @param {string|undefined} className Attribute value.
 * @return {string[]} Classes, without empty entries.
 */
function tokens( className ) {
	return ( className || '' ).split( /\s+/ ).filter( Boolean );
}

/**
 * Whether a className attribute carries one class.
 *
 * @param {string|undefined} className Attribute value.
 * @param {string}           name      Class to look for.
 * @return {boolean} Whether it is present.
 */
export function hasClassName( className, name ) {
	return tokens( className ).includes( name );
}

/**
 * Add or remove one class, keeping the rest in their order.
 *
 * @param {string|undefined} className Attribute value.
 * @param {string}           name      Class to add or remove.
 * @param {boolean}          add       Whether the class should be present.
 * @return {string|undefined} The new value, or undefined when nothing is
 *                            left, so the attribute is dropped rather than
 *                            saved empty.
 */
export function toggleClassName( className, name, add ) {
	const rest = tokens( className ).filter( ( item ) => item !== name );

	if ( add ) {
		rest.push( name );
	}

	return rest.length ? rest.join( ' ' ) : undefined;
}
