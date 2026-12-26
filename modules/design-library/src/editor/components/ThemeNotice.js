/**
 * Said when the PageCore theme is not the one running.
 *
 * The patterns and kits are drawn with that theme's spacing, colours and
 * section styles. They still insert under any other theme, but they will not
 * look like their previews, and it is better to say so than to let somebody
 * find out after building a page.
 */

import { Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { boot, core } from '../data/boot';

/**
 * Render the notice, or nothing when the PageCore theme is active.
 *
 * @return {Element|null} The notice.
 */
export default function ThemeNotice() {
	const [ dismissed, setDismissed ] = useState( false );

	if ( boot().themeActive || dismissed ) {
		return null;
	}

	return (
		<div className="pagecore-design-library__theme-notice">
			<Notice
				status="info"
				onRemove={ () => setDismissed( true ) }
				actions={ [
					{
						label: __( 'Go to Themes', 'pagecore' ),
						url: `${ core().adminUrl || '' }themes.php`,
						variant: 'link',
					},
				] }
			>
				{ __(
					'These designs are made for the PageCore theme. With your current theme, spacing and colours may look different from the previews.',
					'pagecore'
				) }
			</Notice>
		</div>
	);
}
