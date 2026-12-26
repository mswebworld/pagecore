/**
 * PageCore's SVG icons, as a switch alongside the modules.
 *
 * Not a module, but the same kind of thing from the screen's point of view: one
 * choice with one switch. It sits last because it is housekeeping rather than
 * a feature, and because an import or an insert is usually what first sets it.
 *
 * It decides what PageCore does with its own icons. It is not the site's
 * upload rule and never changes it.
 */

import { Spinner, ToggleControl, VisuallyHidden } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { setSvgIcons } from '../admin/api';
import { SettingRow, useSavedFlash } from './ModuleCard';

/**
 * Render the switch.
 *
 * @param {Object} props       Component props.
 * @param {Object} props.state Keys: choice ('yes', 'no' or empty), allowedOnSite.
 * @return {Element|null} The row, or nothing when the state is unknown.
 */
export default function SvgPanel( { state } ) {
	const [ svg, setSvg ] = useState( state );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ saved, flashSaved ] = useSavedFlash();

	if ( ! svg ) {
		return null;
	}

	const onToggle = async ( next ) => {
		setBusy( true );
		setError( null );

		try {
			setSvg( await setSvgIcons( next ) );
			flashSaved();
		} catch ( failure ) {
			setError( failure.message );
		} finally {
			setBusy( false );
		}
	};

	const title = __( 'SVG Icons', 'pagecore' );

	// A site that already accepts SVG uploads gets the icons whatever was
	// chosen here, so the switch shows that and cannot be moved.
	const inUse = svg.allowedOnSite || 'yes' === svg.choice;

	return (
		<SettingRow
			icon="format-image"
			title={ title }
			description={ __(
				'Use the SVG icons that come with starter sites and designs. Each one is cleaned of anything unsafe before it is saved. With this off, a PNG or a placeholder icon is used instead.',
				'pagecore'
			) }
			off={ ! inUse }
			saved={ saved }
			control={
				busy ? (
					<Spinner />
				) : (
					<ToggleControl
						__nextHasNoMarginBottom
						checked={ inUse }
						disabled={ !! svg.allowedOnSite }
						label={ <VisuallyHidden>{ title }</VisuallyHidden> }
						onChange={ onToggle }
					/>
				)
			}
		>
			<Note svg={ svg } error={ error } />
		</SettingRow>
	);
}

/**
 * The quiet line under the description.
 *
 * Deliberately plain text rather than a Notice. None of this needs a coloured
 * banner; it is a detail you read if you are looking, not an alarm.
 *
 * @param {Object} props       Component props.
 * @param {Object} props.svg   Current SVG state.
 * @param {string} props.error Message from a failed switch, if any.
 * @return {Element|null} The line, or nothing when there is nothing to add.
 */
function Note( { svg, error } ) {
	if ( error ) {
		return <p className="pagecore-setting__warning">{ error }</p>;
	}

	if ( svg.allowedOnSite ) {
		return (
			<p className="pagecore-setting__note">
				{ __(
					'This site already accepts SVG uploads, so the icons are used. PageCore does not control that setting.',
					'pagecore'
				) }
			</p>
		);
	}

	if ( ! svg.choice ) {
		return (
			<p className="pagecore-setting__note">
				{ __(
					'Not chosen yet. PageCore asks the first time a starter site or a design has SVG icons.',
					'pagecore'
				) }
			</p>
		);
	}

	return (
		<p className="pagecore-setting__note">
			{ __(
				'This does not change which files your site accepts as uploads.',
				'pagecore'
			) }
		</p>
	);
}
