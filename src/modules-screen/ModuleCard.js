/**
 * One row on the Settings screen: an icon, the name with its controls on the
 * same line, and the description under both. The switch stays beside the
 * name at every width, so on a phone it never drifts away from what it
 * switches.
 */

import {
	Button,
	CheckboxControl,
	ToggleControl,
	Spinner,
	VisuallyHidden,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Dashicons for the modules the plugin ships. A module another plugin adds
 * gets the generic one.
 */
const ICONS = {
	demos: 'layout',
	'design-library': 'screenoptions',
	'site-styles': 'art',
	'tablet-navigation': 'tablet',
	'absolute-position': 'move',
};

/**
 * How long "Saved" stays beside a setting, in milliseconds.
 */
const SAVED_FOR = 2500;

/**
 * The icon for a module.
 *
 * @param {string} id Module id.
 * @return {string} Dashicon name, without the dashicons- prefix.
 */
function iconFor( id ) {
	return ICONS[ id ] || 'admin-plugins';
}

/**
 * A short "Saved" after a change.
 *
 * A switch saves the moment it is flipped, with no button to press, so
 * without this nothing on screen says the change was kept.
 *
 * @return {Array} The flag, and the function that raises it for a moment.
 */
export function useSavedFlash() {
	const [ shown, setShown ] = useState( false );
	const timer = useRef();

	useEffect( () => () => clearTimeout( timer.current ), [] );

	const flash = () => {
		clearTimeout( timer.current );
		setShown( true );
		timer.current = setTimeout( () => setShown( false ), SAVED_FOR );
	};

	return [ shown, flash ];
}

/**
 * Render a single module with its switch.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.module   Module as returned by the REST route.
 * @param {boolean}  props.busy     Whether a toggle is in flight.
 * @param {boolean}  props.saved    Whether to show that a change was saved.
 * @param {Function} props.onToggle Called with the desired state.
 * @param {Function} props.onOption Called with id, option key and value.
 * @return {Element} The row.
 */
export default function ModuleCard( {
	module,
	busy,
	saved,
	onToggle,
	onOption,
} ) {
	const {
		id,
		label,
		description,
		enabled,
		available,
		unavailableReason,
		hasScreen,
		screenUrl,
		options = [],
	} = module;

	const helpText = ! available
		? unavailableReason ||
			__( 'This module cannot run on this site.', 'pagecore' )
		: null;

	return (
		<SettingRow
			icon={ iconFor( id ) }
			title={ label }
			description={ description }
			off={ ! enabled || ! available }
			saved={ saved }
			open={ enabled && available && hasScreen ? screenUrl : '' }
			control={
				busy ? (
					<Spinner />
				) : (
					<ToggleControl
						__nextHasNoMarginBottom
						checked={ !! enabled }
						disabled={ ! available }
						// The switch says on or off by itself, so the label is
						// for screen readers: the module's name, which is what
						// the switch turns on.
						label={ <VisuallyHidden>{ label }</VisuallyHidden> }
						onChange={ ( next ) => onToggle( id, next ) }
					/>
				)
			}
		>
			{ helpText && (
				<p className="pagecore-setting__warning">{ helpText }</p>
			) }
			{ enabled && available && !! options.length && (
				<div className="pagecore-setting__options">
					{ options.map( ( option ) => (
						<ModuleOption
							key={ option.key }
							option={ option }
							onChange={ ( value ) =>
								onOption( id, option.key, value )
							}
						/>
					) ) }
				</div>
			) }
		</SettingRow>
	);
}

/**
 * The shape every row on the screen shares.
 *
 * @param {Object}  props             Component props.
 * @param {string}  props.icon        Dashicon name, without the prefix.
 * @param {string}  props.title       Setting name.
 * @param {string}  props.description One line on what it does.
 * @param {string}  props.open        Address of its screen, or empty.
 * @param {Element} props.control     The switch, or what stands in for it.
 * @param {boolean} props.off         Whether the setting is switched off.
 * @param {boolean} props.danger      Whether being on deletes things.
 * @param {boolean} props.saved       Whether to show that a change was saved.
 * @param {Element} props.children    Anything under the description.
 * @return {Element} The row.
 */
export function SettingRow( {
	icon,
	title,
	description,
	open,
	control,
	off = false,
	danger = false,
	saved = false,
	children,
} ) {
	const classes = [ 'pagecore-setting' ];

	if ( off ) {
		classes.push( 'is-off' );
	}

	if ( danger ) {
		classes.push( 'is-danger' );
	}

	return (
		<div className={ classes.join( ' ' ) }>
			<span className="pagecore-setting__icon" aria-hidden="true">
				<span className={ `dashicons dashicons-${ icon }` } />
			</span>
			<div className="pagecore-setting__body">
				<div className="pagecore-setting__head">
					<div className="pagecore-setting__name">
						<h3 className="pagecore-setting__title">{ title }</h3>
						{ saved && (
							// Shown, not announced: the screen's own live
							// region already says what changed.
							<span
								className="pagecore-setting__saved"
								aria-hidden="true"
							>
								<span className="dashicons dashicons-yes" />
								{ __( 'Saved', 'pagecore' ) }
							</span>
						) }
					</div>
					<div className="pagecore-setting__controls">
						{ open && (
							<Button
								className="pagecore-setting__open"
								variant="tertiary"
								size="compact"
								href={ open }
							>
								{ __( 'Open', 'pagecore' ) }
								<VisuallyHidden> { title }</VisuallyHidden>
								<span
									className="dashicons dashicons-arrow-right-alt2"
									aria-hidden="true"
								/>
							</Button>
						) }
						<div className="pagecore-setting__switch">
							{ control }
						</div>
					</div>
				</div>
				{ description && (
					<p className="pagecore-setting__description">
						{ description }
					</p>
				) }
				{ children }
			</div>
		</div>
	);
}

/**
 * One of a module's own switches.
 *
 * The box moves as soon as it is clicked and stays disabled until the save
 * is over, so a slow request cannot be clicked into a different answer.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.option   Keys: key, label, help, value.
 * @param {Function} props.onChange Called with the new value; may be async.
 * @return {Element} The checkbox.
 */
function ModuleOption( { option, onChange } ) {
	const [ pending, setPending ] = useState( null );

	const onToggle = async ( next ) => {
		setPending( next );

		try {
			await onChange( next );
		} finally {
			setPending( null );
		}
	};

	return (
		<CheckboxControl
			__nextHasNoMarginBottom
			label={ option.label }
			help={ option.help || undefined }
			checked={ null === pending ? !! option.value : pending }
			disabled={ null !== pending }
			onChange={ onToggle }
		/>
	);
}
