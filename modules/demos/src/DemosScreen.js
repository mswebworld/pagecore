/**
 * PageCore -> Demos.
 */

import { useState, useCallback } from '@wordpress/element';
import { Button, Notice, Spinner, Flex } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { fetchDemos, syncDemo } from '@pagecore/admin/api';
import { runLimited } from '@pagecore/admin/run-limited';
import settings from '@pagecore/admin/settings';

import DemoCard from './DemoCard';
import ImportWizard from './ImportWizard';

const demosSettings = settings.demos || {};

/**
 * Format a sync timestamp.
 *
 * @param {number} seconds Unix timestamp.
 * @return {string} Human readable time.
 */
function formatSynced( seconds ) {
	if ( ! seconds ) {
		return __( 'never', 'pagecore' );
	}

	return new Date( seconds * 1000 ).toLocaleString();
}

/**
 * The Demos screen.
 *
 * @return {Element} The screen.
 */
export default function DemosScreen() {
	const initial = demosSettings.library || { demos: [], syncedAt: 0 };

	const [ library, setLibrary ] = useState( initial );
	const [ syncing, setSyncing ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ syncErrors, setSyncErrors ] = useState( [] );
	const [ active, setActive ] = useState( null );
	const [ resume, setResume ] = useState( demosSettings.resumable || null );
	const [ lastRun, setLastRun ] = useState( demosSettings.lastRun || null );

	// One demo per request, a few at a time, each card updated as its demo
	// answers.
	const sync = useCallback( async () => {
		setSyncing( true );
		setError( null );
		setSyncErrors( [] );

		await runLimited(
			( library.demos || [] ).map( ( demo ) => demo.slug ),
			async ( slug ) => {
				try {
					const result = await syncDemo( slug );

					setLibrary( ( current ) => ( {
						...current,
						syncedAt: result.syncedAt,
						demos: result.demo
							? current.demos.map( ( demo ) =>
									demo.slug === slug ? result.demo : demo
								)
							: current.demos,
					} ) );

					if ( result.error ) {
						setSyncErrors( ( current ) => [
							...current,
							result.error,
						] );
					}
				} catch ( syncError ) {
					setError( syncError.message );
				}
			}
		);

		setSyncing( false );
	}, [ library.demos ] );

	const reload = useCallback( async () => {
		try {
			setLibrary( await fetchDemos() );
		} catch ( loadError ) {
			setError( loadError.message );
		}
	}, [] );

	const demos = library.demos || [];
	const importRunning = !! resume;

	return (
		<div className="pagecore-demos">
			<Flex
				justify="space-between"
				align="center"
				className="pagecore-demos__head"
				wrap
			>
				<h1 className="wp-heading-inline">
					{ __( 'Starter Sites', 'pagecore' ) }
				</h1>
				<Flex justify="flex-end" gap={ 3 } expanded={ false }>
					<span className="pagecore-demos__synced">
						{ sprintf(
							/* translators: %s: date and time. */
							__( 'Library synced %s', 'pagecore' ),
							formatSynced( library.syncedAt )
						) }
					</span>
					<Button
						variant="secondary"
						onClick={ sync }
						disabled={ syncing }
						__next40pxDefaultSize
					>
						{ syncing
							? __( 'Syncing…', 'pagecore' )
							: __( 'Sync library', 'pagecore' ) }
					</Button>
				</Flex>
			</Flex>

			<p className="pagecore-demos__intro">
				{ __(
					'Import a complete demo: pages, images, menus, templates, and the colours, fonts and spacing that go with them. Removing a demo deletes only what PageCore imported, with what depends on it.',
					'pagecore'
				) }
			</p>

			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }

			{ syncErrors.map( ( item ) => (
				<Notice
					key={ item.url }
					status="warning"
					isDismissible={ false }
				>
					{ sprintf(
						/* translators: 1: site address, 2: reason. */
						__( 'Could not read %1$s: %2$s', 'pagecore' ),
						item.url,
						item.message
					) }
				</Notice>
			) ) }

			{ resume && (
				<Notice status="warning" isDismissible={ false }>
					<strong>
						{ __( 'An import was interrupted.', 'pagecore' ) }
					</strong>
					<br />
					{ sprintf(
						/* translators: 1: demo name, 2: percent complete. */
						__(
							'The %1$s import stopped at %2$d%%. You can carry on from where it stopped, or remove what was imported and start again. Removing deletes only what this import created and what depends on it.',
							'pagecore'
						),
						resume.demoName,
						resume.percent
					) }
					<br />
					<Button
						variant="primary"
						onClick={ () => setActive( { resume } ) }
						__next40pxDefaultSize
					>
						{ __( 'Carry on', 'pagecore' ) }
					</Button>
				</Notice>
			) }

			{ lastRun && 'done' === lastRun.state && (
				<Notice status="info" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: demo name. */
						__(
							'The %s demo is imported on this site. Importing another replaces it.',
							'pagecore'
						),
						lastRun.demoName
					) }
				</Notice>
			) }

			{ ! demos.length && ! syncing && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'No demos yet. Press Sync library to read them from the demo sites.',
						'pagecore'
					) }
				</Notice>
			) }

			{ syncing && ! demos.length && (
				<p>
					<Spinner /> { __( 'Reading demos…', 'pagecore' ) }
				</p>
			) }

			<div className="pagecore-demos__grid">
				{ demos.map( ( demo ) => (
					<DemoCard
						key={ demo.slug }
						demo={ demo }
						busy={ importRunning }
						onImport={ ( chosen ) => setActive( { demo: chosen } ) }
					/>
				) ) }
			</div>

			{ active && (
				<ImportWizard
					demo={
						active.demo || {
							slug: active.resume?.demo,
							name: active.resume?.demoName,
						}
					}
					resume={ active.resume }
					onClose={ () => {
						setActive( null );
						reload();
					} }
					onFinished={ ( run ) => {
						setResume( null );
						setLastRun( run );
					} }
				/>
			) }
		</div>
	);
}
