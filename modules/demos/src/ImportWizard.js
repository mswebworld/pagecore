/**
 * The import wizard.
 *
 * Owns the four steps and the batched loop that drives the run. The browser
 * only coordinates: every request re-reads the stored run on the server, and
 * carries the step number it believes is next so a retry cannot import twice.
 */

import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import { Modal, Notice, Button, Flex } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import {
	fetchPreflight,
	startImport,
	setUpPlugin,
	stepImport,
	cancelImport,
	undoImport,
} from '@pagecore/admin/api';

import WizardSteps from './WizardSteps';
import PreflightStep from './steps/PreflightStep';
import DecisionsStep from './steps/DecisionsStep';
import ProgressStep from './steps/ProgressStep';
import FinishStep from './steps/FinishStep';

const OVER = [ 'done', 'cancelled', 'failed' ];

// Starting failed because something could not be reached, not because it was
// refused: the browser lost its connection, the answer came back broken, or
// this site could not read the demo server.
const RETRY_CODES = [ 'fetch_error', 'invalid_json', 'demo_unreachable' ];

/**
 * The wizard modal.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.demo       Demo to import.
 * @param {Object}   props.resume     A run to pick up rather than start.
 * @param {Function} props.onClose    Close the wizard.
 * @param {Function} props.onFinished Called when a run ends.
 * @return {Element} The modal.
 */
export default function ImportWizard( { demo, resume, onClose, onFinished } ) {
	const [ step, setStep ] = useState( resume ? 'progress' : 'preflight' );
	const [ report, setReport ] = useState( null );
	const [ loading, setLoading ] = useState( ! resume );
	const [ run, setRun ] = useState( resume || null );
	const [ starting, setStarting ] = useState( false );
	const [ cancelling, setCancelling ] = useState( false );
	const [ undoing, setUndoing ] = useState( false );
	const [ undone, setUndone ] = useState( null );
	const [ error, setError ] = useState( null );
	// The server's own words under a friendlier message, when there is one.
	const [ errorDetail, setErrorDetail ] = useState( null );
	const [ waiting, setWaiting ] = useState( null );

	// The loop reads these, so they must not be captured stale.
	const stopped = useRef( false );
	const running = useRef( false );
	// The step request on its way, so a stop can wait for it.
	const inFlight = useRef( null );

	useEffect( () => {
		if ( resume ) {
			return;
		}

		let cancelled = false;

		( async () => {
			try {
				const data = await fetchPreflight( demo.slug );

				if ( ! cancelled ) {
					setReport( data.preflight );
				}
			} catch ( preflightError ) {
				if ( ! cancelled ) {
					setError( preflightError.message );
				}
			} finally {
				if ( ! cancelled ) {
					setLoading( false );
				}
			}
		} )();

		return () => {
			cancelled = true;
		};
	}, [ demo, resume ] );

	// Leaving the page mid-run stops the import, so say so before it happens.
	useEffect( () => {
		const active = run && ! OVER.includes( run.state );

		if ( ! active ) {
			return;
		}

		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';

			return '';
		};

		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ run ] );

	const drive = useCallback(
		async ( from ) => {
			if ( running.current ) {
				return;
			}

			running.current = true;
			stopped.current = false;

			let current = from;

			try {
				while (
					! stopped.current &&
					! OVER.includes( current.state )
				) {
					inFlight.current = stepImport( current.id, current.step );

					const data = await inFlight.current;

					current = data.run;

					setRun( current );

					// Said by the server while another request has the run.
					setWaiting( data.waiting || null );

					// Another request has the run for now: ask again shortly
					// rather than straight away.
					if ( data.replayed && ! stopped.current ) {
						await new Promise( ( resolve ) =>
							setTimeout( resolve, 2000 )
						);
					}
				}
			} catch ( stepError ) {
				setError( stepError.message );

				current = { ...current, state: 'failed' };

				setRun( current );
			} finally {
				running.current = false;
				inFlight.current = null;

				setWaiting( null );
			}

			if ( OVER.includes( current.state ) ) {
				setStep( 'finish' );

				if ( onFinished ) {
					onFinished( current );
				}
			}
		},
		[ onFinished ]
	);

	useEffect( () => {
		if ( resume && ! OVER.includes( resume.state ) ) {
			drive( resume );
		}
		// Only ever on mount, for a resumed run.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const onStart = async ( decisions ) => {
		setStarting( true );
		setError( null );
		setErrorDetail( null );

		const { installPlugins, ...answers } = decisions;

		// With the box left ticked, WordPress is asked to install and activate
		// what the demo uses before anything is imported. It is WordPress's
		// own plugins endpoint that does it; PageCore's server code installs
		// and activates no plugin.
		if ( installPlugins ) {
			const wanted = ( report?.plugins?.pending || [] ).filter(
				( plugin ) => plugin.canInstall
			);

			for ( const plugin of wanted ) {
				try {
					await setUpPlugin( plugin );
				} catch ( pluginError ) {
					setError(
						sprintf(
							/* translators: 1: plugin name, 2: reason. */
							__(
								'WordPress could not get %1$s ready: %2$s Try again, or untick it to import without it.',
								'pagecore'
							),
							plugin.name,
							pluginError.message
						)
					);

					// What is installed may have changed, so a second try
					// starts from what is true now.
					try {
						const fresh = await fetchPreflight( demo.slug );

						setReport( fresh.preflight );
					} catch {
						// The message above already says what went wrong.
					}

					setStarting( false );

					return;
				}
			}
		}

		try {
			const data = await startImport( demo.slug, answers );

			setRun( data.run );
			setStep( 'progress' );

			drive( data.run );
		} catch ( startError ) {
			// A connection problem, here or at the demo server: nothing was
			// imported, and the same click usually works a moment later, so
			// say that first. The server's own words stay underneath.
			if ( RETRY_CODES.includes( startError.code ) ) {
				setError(
					sprintf(
						/* translators: %s: the import button's label, e.g. "Import Corporate 1". */
						__(
							'PageCore could not connect just now, so nothing was imported. This is usually a short connection problem: check your internet connection, then click “%s” to try again.',
							'pagecore'
						),
						sprintf(
							/* translators: %s: demo name. */
							__( 'Import %s', 'pagecore' ),
							demo.name
						)
					)
				);
				setErrorDetail( startError.message );
			} else {
				setError( startError.message );
			}

			// A plugin set up above is no longer waiting, so a second try must
			// not ask WordPress for it again.
			if ( installPlugins ) {
				try {
					const fresh = await fetchPreflight( demo.slug );

					setReport( fresh.preflight );
				} catch {
					// The message above already says what went wrong.
				}
			}
		} finally {
			setStarting( false );
		}
	};

	const onCancel = async () => {
		setCancelling( true );

		// Stop scheduling, and let the step already sent finish and be recorded
		// before the stop is sent. A stop the server saw while that step was
		// still working would be overwritten when the step saved.
		stopped.current = true;

		try {
			const last = inFlight.current
				? await inFlight.current.catch( () => null )
				: null;

			// That step finished the import, or failed it: there is nothing
			// left to stop, and the loop has already moved to the last step.
			if ( last && OVER.includes( last.run?.state ) ) {
				return;
			}

			const data = await cancelImport( run.id );

			setRun( data.run );
			setStep( 'finish' );

			if ( onFinished ) {
				onFinished( data.run );
			}
		} catch ( cancelError ) {
			setError( cancelError.message );
		} finally {
			setCancelling( false );
		}
	};

	const onUndo = async () => {
		setUndoing( true );

		try {
			const result = await undoImport( run.id );

			if ( onFinished ) {
				onFinished( null );
			}

			// A form WPForms could not delete stays, and so does anything
			// WordPress would not delete or put back. Say so before the page
			// reloads, or nobody would know why it is there.
			const removed = result?.removed || {};

			if (
				removed.keptForms?.length ||
				removed.failed ||
				removed.failedTerms ||
				removed.notRestored
			) {
				setUndone( result.message );
				setUndoing( false );

				return;
			}

			window.location.reload();
		} catch ( undoError ) {
			setError( undoError.message );

			setUndoing( false );
		}
	};

	const active = run && ! OVER.includes( run.state );

	// After a removal the page has to reload, however the wizard is closed.
	const reload = () => window.location.reload();

	let requestClose = onClose;

	if ( undone ) {
		requestClose = reload;
	} else if ( active ) {
		requestClose = () => {};
	}

	const title = {
		preflight: sprintf(
			/* translators: %s: demo name. */
			__( 'Step 1 of 4: check %s', 'pagecore' ),
			demo?.name || ''
		),
		decisions: __( 'Step 2 of 4: your options', 'pagecore' ),
		progress: __( 'Step 3 of 4: importing', 'pagecore' ),
		finish: __( 'Step 4 of 4: done', 'pagecore' ),
	}[ step ];

	return (
		<Modal
			title={ title }
			onRequestClose={ requestClose }
			shouldCloseOnClickOutside={ ! active }
			shouldCloseOnEsc={ ! active }
			isDismissible={ ! active }
			className="pagecore-wizard"
			size="large"
		>
			<WizardSteps current={ step } />

			{ 'preflight' === step && (
				<PreflightStep
					demo={ demo }
					report={ report }
					loading={ loading }
					error={ error }
					onContinue={ () => setStep( 'decisions' ) }
					onClose={ onClose }
				/>
			) }

			{ 'decisions' === step && report && (
				<DecisionsStep
					demo={ demo }
					report={ report }
					starting={ starting }
					error={ error }
					errorDetail={ errorDetail }
					onBack={ () => setStep( 'preflight' ) }
					onStart={ onStart }
				/>
			) }

			{ 'progress' === step && (
				<ProgressStep
					run={ run }
					error={ error }
					waiting={ waiting }
					cancelling={ cancelling }
					onCancel={ onCancel }
				/>
			) }

			{ 'finish' === step && undone && (
				<div className="pagecore-wizard__step">
					<Notice status="info" isDismissible={ false }>
						{ undone }
					</Notice>

					<Flex
						justify="flex-end"
						className="pagecore-wizard__actions"
					>
						<Button variant="primary" onClick={ reload }>
							{ __( 'Done', 'pagecore' ) }
						</Button>
					</Flex>
				</div>
			) }

			{ 'finish' === step && ! undone && (
				<FinishStep
					run={ run }
					undoing={ undoing }
					onUndo={ onUndo }
					onClose={ onClose }
				/>
			) }
		</Modal>
	);
}
