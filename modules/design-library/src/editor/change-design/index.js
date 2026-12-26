/**
 * Adds "Change design" to a selected section that carries a PageCore type.
 */

import { createHigherOrderComponent } from '@wordpress/compose';
import { addFilter } from '@wordpress/hooks';

import ChangeDesignPanel from './ChangeDesignPanel';
import { getType, isSection } from './labels';

const withChangeDesign = createHigherOrderComponent(
	( BlockEdit ) => ( props ) => {
		const type = props.isSelected ? getType( props.attributes ) : '';

		if ( ! type || ! isSection( props.clientId ) ) {
			return <BlockEdit { ...props } />;
		}

		return (
			<>
				<BlockEdit { ...props } />
				<ChangeDesignPanel
					clientId={ props.clientId }
					type={ type }
					attributes={ props.attributes }
				/>
			</>
		);
	},
	'withPagecoreChangeDesign'
);

addFilter( 'editor.BlockEdit', 'pagecore/change-design', withChangeDesign );
