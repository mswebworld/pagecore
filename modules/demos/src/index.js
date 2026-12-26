/**
 * Mount the Demos screen.
 */

import { createRoot } from '@wordpress/element';

import DemosScreen from './DemosScreen';

document.addEventListener( 'DOMContentLoaded', () => {
	const container = document.getElementById( 'pagecore-demos-screen' );

	if ( ! container ) {
		return;
	}

	container.innerHTML = '';

	createRoot( container ).render( <DemosScreen /> );
} );
