/**
 * Mount the Modules screen.
 */

import { createRoot } from '@wordpress/element';

import ModulesScreen from './ModulesScreen';

document.addEventListener( 'DOMContentLoaded', () => {
	const container = document.getElementById( 'pagecore-modules-screen' );

	if ( ! container ) {
		return;
	}

	container.innerHTML = '';

	createRoot( container ).render( <ModulesScreen /> );
} );
