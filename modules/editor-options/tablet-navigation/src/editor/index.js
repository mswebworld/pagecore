/**
 * The Tablet Menu switch on the Navigation block.
 *
 * While the module is on, every Navigation block uses the menu button at
 * tablet widths, so the switch starts on. Turning it off for one block is
 * stored as a class rather than a new attribute. The block already saves and
 * prints its className, so there is nothing to register on the server,
 * nothing for block validation to trip over, and a page keeps rendering if
 * this module is switched off: the class simply stops matching a stylesheet.
 */

import { InspectorControls } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { createHigherOrderComponent } from '@wordpress/compose';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import {
	hasClassName,
	toggleClassName,
} from '@pagecore/block-editor/class-name';

const BLOCK_NAME = 'core/navigation';

/**
 * Class for a block that opts out. Matches the one in
 * assets/tablet-navigation.css.
 */
const OPT_OUT_CLASS = 'is-pc-no-tablet-navigation';

/**
 * The panel, for a selected Navigation block.
 *
 * The earlier breakpoint only has a menu button to move when the block's own
 * Overlay Menu setting is Mobile, so for any other setting the switch is
 * shown off and cannot be changed.
 *
 * @param {Object}   props               Block edit props.
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Attribute setter.
 * @return {Element} The panel.
 */
function TabletMenuPanel( { attributes, setAttributes } ) {
	const { className, overlayMenu = 'mobile' } = attributes;
	const applies = 'mobile' === overlayMenu;
	const optedOut = hasClassName( className, OPT_OUT_CLASS );

	let help = __(
		'Show the menu button at 960px wide and below, instead of only on phones.',
		'pagecore'
	);

	if ( ! applies ) {
		help = __(
			'Set Overlay Menu to Mobile to use the menu button on tablets.',
			'pagecore'
		);
	}

	return (
		<InspectorControls>
			<PanelBody title={ __( 'Tablet Menu', 'pagecore' ) }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Use the menu button on tablets', 'pagecore' ) }
					help={ help }
					checked={ applies && ! optedOut }
					disabled={ ! applies }
					onChange={ ( value ) =>
						setAttributes( {
							className: toggleClassName(
								className,
								OPT_OUT_CLASS,
								! value
							),
						} )
					}
				/>
			</PanelBody>
		</InspectorControls>
	);
}

const withTabletMenu = createHigherOrderComponent(
	( BlockEdit ) => ( props ) => {
		if ( BLOCK_NAME !== props.name || ! props.isSelected ) {
			return <BlockEdit { ...props } />;
		}

		return (
			<>
				<BlockEdit { ...props } />
				<TabletMenuPanel { ...props } />
			</>
		);
	},
	'withTabletMenu'
);

addFilter( 'editor.BlockEdit', 'pagecore/tablet-navigation', withTabletMenu );
