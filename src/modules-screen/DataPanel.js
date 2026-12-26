/**
 * What deleting the plugin takes with it, as a switch alongside the modules.
 *
 * Off by default, so deleting the plugin by accident never takes anything
 * with it. uninstall.php reads it, and does nothing at all while it is off.
 */

import { Spinner, ToggleControl, VisuallyHidden } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { setRemoveAllData } from '../admin/api';
import { SettingRow, useSavedFlash } from './ModuleCard';

/**
 * Render the switch.
 *
 * @param {Object} props       Component props.
 * @param {Object} props.state Keys: removeAllData.
 * @return {Element|null} The row, or nothing when the state is unknown.
 */
export default function DataPanel( { state } ) {
	const [ data, setData ] = useState( state );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ saved, flashSaved ] = useSavedFlash();

	if ( ! data ) {
		return null;
	}

	const onToggle = async ( next ) => {
		setBusy( true );
		setError( null );

		try {
			setData( await setRemoveAllData( next ) );
			flashSaved();
		} catch ( failure ) {
			setError( failure.message );
		} finally {
			setBusy( false );
		}
	};

	const title = __( 'Remove Data on Delete', 'pagecore' );

	return (
		<SettingRow
			icon="trash"
			title={ title }
			off={ ! data.removeAllData }
			danger
			saved={ saved }
			description={ __(
				'When PageCore is deleted from the Plugins screen, also remove its settings, the demos it imported with what depends on them, and the fonts it downloaded. Content PageCore did not import stays.',
				'pagecore'
			) }
			control={
				busy ? (
					<Spinner />
				) : (
					<ToggleControl
						__nextHasNoMarginBottom
						checked={ !! data.removeAllData }
						label={ <VisuallyHidden>{ title }</VisuallyHidden> }
						onChange={ onToggle }
					/>
				)
			}
		>
			{ error && <p className="pagecore-setting__warning">{ error }</p> }
			{ ! error && data.removeAllData && (
				<p className="pagecore-setting__warning">
					{ __(
						'On: deleting the plugin will also delete the pages, images, menus, templates and contact forms its demo imports created, with the comments on those pages, the messages sent through those forms and any changes you made to them.',
						'pagecore'
					) }
				</p>
			) }
		</SettingRow>
	);
}
