/**
 * PageCore -> Settings.
 *
 * Lists every discovered module and lets an administrator switch each on or
 * off. Switching off never removes data, and the copy says so, because that
 * guarantee is the reason the screen is safe to use.
 *
 * One section per group, each a heading and a line on what it holds, over a
 * panel of rows. Which group a module sits in is decided here by its id;
 * anything not listed goes under Advanced, so a new module always shows up
 * somewhere.
 */

import { useEffect, useRef, useState, useCallback } from '@wordpress/element';
import { Notice, Spinner, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { fetchModules, updateModule, updateModuleOption } from '../admin/api';
import settings from '../admin/settings';
import DataPanel from './DataPanel';
import ModuleCard from './ModuleCard';
import SvgPanel from './SvgPanel';
import ThemeNotice from './ThemeNotice';

/**
 * The groups, in order, and the module ids each holds, in order.
 */
const GROUPS = [
	{
		key: 'content',
		title: __( 'Content & Design', 'pagecore' ),
		description: __(
			'Build pages from starter sites, ready-made sections and site-wide styles.',
			'pagecore'
		),
		ids: [ 'demos', 'design-library', 'site-styles' ],
	},
	{
		key: 'editor',
		title: __( 'Editor', 'pagecore' ),
		description: __(
			'Extra options for blocks in the editor.',
			'pagecore'
		),
		ids: [ 'tablet-navigation', 'absolute-position' ],
	},
];

/**
 * How long "Saved" stays beside a module, in milliseconds.
 */
const SAVED_FOR = 2500;

/**
 * Split the modules into the groups above, and the rest.
 *
 * @param {Object[]} modules Modules from the REST route.
 * @return {Object} Keys: groups (each with its modules), advanced.
 */
function groupModules( modules ) {
	const byId = new Map( modules.map( ( module ) => [ module.id, module ] ) );
	const placed = new Set();

	const groups = GROUPS.map( ( group ) => ( {
		...group,
		modules: group.ids
			.filter( ( id ) => byId.has( id ) )
			.map( ( id ) => {
				placed.add( id );

				return byId.get( id );
			} ),
	} ) );

	return {
		groups,
		advanced: modules.filter( ( module ) => ! placed.has( module.id ) ),
	};
}

/**
 * The Modules application.
 *
 * @return {Element} The screen.
 */
export default function ModulesScreen() {
	// PageCore\Assets hands over the module list with the page, so the first paint
	// needs no request. The fetch that follows keeps it honest.
	const [ modules, setModules ] = useState( settings.modules || [] );
	const [ loading, setLoading ] = useState( ! settings.modules );
	const [ error, setError ] = useState( null );
	const [ busyId, setBusyId ] = useState( null );
	const [ savedId, setSavedId ] = useState( null );
	const [ status, setStatus ] = useState( '' );
	const [ menuStale, setMenuStale ] = useState( false );
	const savedTimer = useRef();

	const load = useCallback( async () => {
		setLoading( true );
		setError( null );

		try {
			const data = await fetchModules();
			setModules( data.modules || [] );
		} catch ( fetchError ) {
			setError( fetchError.message );
		} finally {
			setLoading( false );
		}
	}, [] );

	useEffect( () => {
		if ( ! settings.modules ) {
			load();
		}
	}, [ load ] );

	useEffect( () => () => clearTimeout( savedTimer.current ), [] );

	const flashSaved = ( id ) => {
		clearTimeout( savedTimer.current );
		setSavedId( id );
		savedTimer.current = setTimeout( () => setSavedId( null ), SAVED_FOR );
	};

	const onToggle = async ( id, enabled ) => {
		setBusyId( id );
		setError( null );
		setStatus( '' );

		try {
			const data = await updateModule( id, enabled );

			setModules( ( current ) =>
				current.map( ( item ) =>
					item.id === id ? data.module || item : item
				)
			);

			// The admin menu was built before this request, so a module with a
			// screen of its own has no submenu until the page reloads. A module
			// without one changes nothing in the menu, and asking for a reload
			// there would only push the page down under the cursor.
			if ( data.module?.hasScreen ) {
				setMenuStale( true );
			}

			flashSaved( id );

			setStatus(
				enabled
					? __( 'Module switched on.', 'pagecore' )
					: __(
							'Module switched off. Nothing it created has been removed.',
							'pagecore'
						)
			);
		} catch ( toggleError ) {
			setError( toggleError.message );
		} finally {
			setBusyId( null );
		}
	};

	const onOption = async ( id, key, value ) => {
		setError( null );
		setStatus( '' );

		try {
			const data = await updateModuleOption( id, key, value );

			setModules( ( current ) =>
				current.map( ( item ) =>
					item.id === id ? data.module || item : item
				)
			);

			flashSaved( id );
			setStatus( __( 'Setting saved.', 'pagecore' ) );
		} catch ( optionError ) {
			setError( optionError.message );
		}
	};

	const { groups, advanced } = groupModules( modules );

	const renderRow = ( module ) => (
		<ModuleCard
			key={ module.id }
			module={ module }
			busy={ busyId === module.id }
			saved={ savedId === module.id }
			onToggle={ onToggle }
			onOption={ onOption }
		/>
	);

	return (
		<div className="pagecore-modules">
			<div className="pagecore-modules__header">
				<h1 className="wp-heading-inline">
					{ __( 'Settings', 'pagecore' ) }
				</h1>

				<p className="pagecore-modules__intro">
					{ __(
						'Turn on only the PageCore features you need. Turning one off never removes what it created.',
						'pagecore'
					) }
				</p>
			</div>

			<ThemeNotice />

			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }

			{ menuStale && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Reload this page to update the PageCore menu.',
						'pagecore'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => window.location.reload() }
					>
						{ __( 'Reload now', 'pagecore' ) }
					</Button>
				</Notice>
			) }

			<div className="screen-reader-text" aria-live="polite">
				{ status }
			</div>

			{ loading && ! modules.length && (
				<p>
					<Spinner /> { __( 'Loading modules…', 'pagecore' ) }
				</p>
			) }

			{ ! loading && ! modules.length && (
				<Notice status="info" isDismissible={ false }>
					{ __( 'No modules are installed yet.', 'pagecore' ) }
				</Notice>
			) }

			{ !! modules.length &&
				groups.map(
					( group ) =>
						!! group.modules.length && (
							<section
								key={ group.key }
								className="pagecore-section"
								aria-labelledby={ `pagecore-settings-${ group.key }` }
							>
								<div className="pagecore-section__header">
									<h2
										id={ `pagecore-settings-${ group.key }` }
										className="pagecore-section__title"
									>
										{ group.title }
									</h2>
									<p className="pagecore-section__description">
										{ group.description }
									</p>
								</div>
								<div className="pagecore-panel">
									{ group.modules.map( renderRow ) }
								</div>
							</section>
						)
				) }

			{ !! modules.length && (
				/*
				 * Collapsed by default: these are the switches a site sets once,
				 * if ever. Open from the start while deleting the plugin would
				 * take data with it, so that choice is never out of sight. A
				 * native details element, so opening it needs no script and
				 * works from the keyboard.
				 */
				<details
					className="pagecore-section pagecore-section--advanced"
					open={ !! settings.data?.removeAllData }
				>
					<summary className="pagecore-section__header">
						<span
							className="pagecore-section__chevron dashicons dashicons-arrow-right-alt2"
							aria-hidden="true"
						/>
						<h2 className="pagecore-section__title">
							{ __( 'Advanced', 'pagecore' ) }
						</h2>
						<span className="pagecore-section__description">
							{ __(
								'Media uploads, and what happens to PageCore’s data when it is deleted.',
								'pagecore'
							) }
						</span>
					</summary>
					<div className="pagecore-panel">
						{ advanced.map( renderRow ) }
						<SvgPanel state={ settings.svg } />
						<DataPanel state={ settings.data } />
					</div>
				</details>
			) }
		</div>
	);
}
