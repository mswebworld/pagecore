/**
 * The step indicator.
 *
 * Four numbered steps, always visible, so it is obvious how far along the
 * import is and how much is left. Nobody should have to guess whether pressing
 * the button starts something irreversible.
 */

import { __ } from '@wordpress/i18n';

const STEPS = [ 'preflight', 'decisions', 'progress', 'finish' ];

/**
 * Render the numbered steps.
 *
 * @param {Object} props         Component props.
 * @param {string} props.current Current step key.
 * @return {Element} The indicator.
 */
export default function WizardSteps( { current } ) {
	const labels = {
		preflight: __( 'Check', 'pagecore' ),
		decisions: __( 'Options', 'pagecore' ),
		progress: __( 'Import', 'pagecore' ),
		finish: __( 'Done', 'pagecore' ),
	};

	const index = STEPS.indexOf( current );

	return (
		<ol className="pagecore-steps">
			{ STEPS.map( ( step, position ) => {
				const done = position < index;
				const active = position === index;

				return (
					<li
						key={ step }
						className={ `pagecore-steps__item${
							done ? ' is-done' : ''
						}${ active ? ' is-active' : '' }` }
						aria-current={ active ? 'step' : undefined }
					>
						<span
							className="pagecore-steps__number"
							aria-hidden="true"
						>
							{ done ? '✓' : position + 1 }
						</span>
						<span className="pagecore-steps__label">
							{ labels[ step ] }
						</span>
					</li>
				);
			} ) }
		</ol>
	);
}
