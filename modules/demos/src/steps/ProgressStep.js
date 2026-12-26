/**
 * Wizard step three: the run itself.
 *
 * The instruction to leave the tab alone stays on screen for the whole run,
 * because that is when it matters.
 */

import { Button, Notice, Flex } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * The progress step.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.run        The run as last reported.
 * @param {Function} props.onCancel   Stop the run.
 * @param {boolean}  props.cancelling Whether a cancel is in flight.
 * @param {string}   props.error      Error that stopped the run.
 * @param {string}   props.waiting    Why the run is waiting, while it is.
 * @return {Element} The step.
 */
export default function ProgressStep( {
	run,
	onCancel,
	cancelling,
	error,
	waiting,
} ) {
	const percent = run?.percent || 0;
	const log = run?.log || [];

	return (
		<div className="pagecore-wizard__step">
			<Notice status="warning" isDismissible={ false }>
				<strong>
					{ __(
						'Importing. Keep this tab open and leave it on screen.',
						'pagecore'
					) }
				</strong>
				<br />
				{ __(
					'Do not refresh, do not use the Back button, and do not close this tab. The import runs from your browser, and leaving this page will stop it partway through.',
					'pagecore'
				) }
			</Notice>

			{ waiting && (
				<Notice status="info" isDismissible={ false }>
					{ waiting }
				</Notice>
			) }

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			<div className="pagecore-progress">
				<div
					className="pagecore-progress__bar"
					role="progressbar"
					aria-valuenow={ percent }
					aria-valuemin={ 0 }
					aria-valuemax={ 100 }
					aria-label={ __( 'Import progress', 'pagecore' ) }
				>
					<span style={ { width: `${ percent }%` } } />
				</div>

				<p className="pagecore-progress__status" aria-live="polite">
					<strong>{ run?.stageLabel }</strong>
					{ run?.totalPages > 1 && (
						<span>
							{ ' ' }
							{ sprintf(
								/* translators: 1: current batch, 2: total batches. */
								__( '(%1$d of %2$d)', 'pagecore' ),
								run.page,
								run.totalPages
							) }
						</span>
					) }
					<span className="pagecore-progress__percent">
						{ percent }%
					</span>
				</p>
			</div>

			<div className="pagecore-log" aria-live="polite">
				{ log
					.slice()
					.reverse()
					.slice( 0, 14 )
					.map( ( line, index ) => (
						<p
							key={ `${ line.time }-${ index }` }
							className={ `pagecore-log__line is-${ line.level }` }
						>
							{ line.message }
						</p>
					) ) }
			</div>

			<Flex justify="flex-end" className="pagecore-wizard__actions">
				<Button
					variant="tertiary"
					isDestructive
					onClick={ onCancel }
					disabled={ cancelling }
				>
					{ cancelling
						? __( 'Stopping…', 'pagecore' )
						: __( 'Stop the import', 'pagecore' ) }
				</Button>
			</Flex>
		</div>
	);
}
