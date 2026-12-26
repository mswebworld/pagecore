/**
 * Style Library: show that an action is under way.
 *
 * Importing a style downloads its fonts before the page comes back, which can
 * take a few seconds, and until now the button gave no sign of it. The button
 * that was pressed shows a spinner and its busy label, every other action on
 * the screen waits, and a second click sends nothing.
 *
 * It listens for the form being submitted rather than the button being
 * clicked, so an action whose confirmation was cancelled changes nothing. The
 * labels come from the markup, where they are translated.
 */
( function () {
	const screen = document.querySelector( '.pagecore-styles' );

	if ( ! screen ) {
		return;
	}

	let working = false;

	screen.addEventListener( 'submit', function ( event ) {
		const form = event.target;

		if ( ! form || ! form.hasAttribute( 'data-pagecore-busy' ) ) {
			return;
		}

		if ( working ) {
			event.preventDefault();
			return;
		}

		working = true;

		const label = form.getAttribute( 'data-pagecore-busy' );
		const button =
			event.submitter || form.querySelector( 'button[type="submit"]' );
		const holder = form.closest(
			'.pagecore-style-actions, .pagecore-font-actions'
		);

		screen.classList.add( 'is-busy' );
		form.classList.add( 'is-busy' );

		// A control that only shows on hover stays in sight while it works.
		if ( holder ) {
			holder.classList.add( 'is-busy' );
		}

		// Every other action waits. The pressed button is not disabled, so
		// the browser still sends the form exactly as it was.
		screen
			.querySelectorAll(
				'form[data-pagecore-busy] button[type="submit"]'
			)
			.forEach( function ( other ) {
				if ( other !== button ) {
					other.disabled = true;
				}
			} );

		if ( button ) {
			const spinner = document.createElement( 'span' );

			spinner.className = 'pagecore-busy-spinner';
			spinner.setAttribute( 'aria-hidden', 'true' );

			// Busy, not disabled: WordPress greys out a button marked
			// aria-disabled, and this one should keep its own colours while
			// it spins. A second press is stopped above.
			button.classList.add( 'is-busy' );
			button.setAttribute( 'aria-busy', 'true' );

			// The remove button is a small round x, with room for the
			// spinner only; its accessible name says what is happening.
			if ( form.classList.contains( 'pagecore-style-remove' ) ) {
				button.textContent = '';
				button.setAttribute( 'aria-label', label );
			} else {
				button.textContent = label;
			}

			button.insertBefore( spinner, button.firstChild );
		}

		// Said aloud as well, for anyone not watching the button.
		const status = document.createElement( 'p' );

		status.className = 'screen-reader-text';
		status.setAttribute( 'role', 'status' );
		screen.appendChild( status );
		status.textContent = label;
	} );

	// Coming back to this page with the browser's Back button can restore it
	// exactly as it was left, mid-action. A fresh copy shows the real state.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted && working ) {
			window.location.reload();
		}
	} );
} )();
