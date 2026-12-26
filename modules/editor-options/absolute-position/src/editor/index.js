/**
 * The Absolute switch, below the native Position control.
 *
 * WordPress builds the Position dropdown from a fixed list with no filter, so
 * an option cannot be added to it without reaching into the editor's own
 * components. The switch is placed in the Styles slot instead, which the
 * editor draws directly after the Position panel.
 *
 * Like the Tablet Menu switch, it is stored as a class, so the block's saved
 * markup changes in the one place people already expect it to, and nothing
 * breaks if this module is switched off.
 */

import { InspectorControls } from '@wordpress/block-editor';
import { hasBlockSupport } from '@wordpress/blocks';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { createHigherOrderComponent } from '@wordpress/compose';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import {
	hasClassName,
	toggleClassName,
} from '@pagecore/block-editor/class-name';

/**
 * Class the stylesheet looks for, in assets/absolute-position.css.
 */
const CLASS_NAME = 'is-pc-position-absolute';

/**
 * The panel, for a selected block that supports Position.
 *
 * A block cannot be Sticky or Fixed and Absolute at once. The switch will not
 * turn on while the native control holds one of those, and says why. It can
 * always be turned off.
 *
 * @param {Object}   props               Block edit props.
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Attribute setter.
 * @return {Element} The panel.
 */
function AbsolutePositionPanel( { attributes, setAttributes } ) {
	const { className, style } = attributes;
	const enabled = hasClassName( className, CLASS_NAME );
	const hasNativePosition = !! style?.position?.type;

	let help = __(
		'Takes the block out of the page flow, so it can sit over the content around it.',
		'pagecore'
	);

	if ( hasNativePosition ) {
		help = __(
			'Set Position to Default to use Absolute. Sticky and Fixed take priority.',
			'pagecore'
		);
	}

	return (
		<InspectorControls group="styles">
			<PanelBody
				title={ __( 'Absolute Position', 'pagecore' ) }
				initialOpen={ enabled }
			>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Absolute', 'pagecore' ) }
					help={ help }
					checked={ enabled }
					disabled={ ! enabled && hasNativePosition }
					onChange={ ( value ) =>
						setAttributes( {
							className: toggleClassName(
								className,
								CLASS_NAME,
								value
							),
						} )
					}
				/>
			</PanelBody>
		</InspectorControls>
	);
}

const withAbsolutePosition = createHigherOrderComponent(
	( BlockEdit ) => ( props ) => {
		if (
			! props.isSelected ||
			! hasBlockSupport( props.name, 'position' )
		) {
			return <BlockEdit { ...props } />;
		}

		return (
			<>
				<BlockEdit { ...props } />
				<AbsolutePositionPanel { ...props } />
			</>
		);
	},
	'withAbsolutePosition'
);

addFilter(
	'editor.BlockEdit',
	'pagecore/absolute-position',
	withAbsolutePosition
);
