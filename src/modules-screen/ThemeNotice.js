/**
 * The notice at the top of Settings when the PageCore theme is not running.
 *
 * A warning alone leaves people to find the theme themselves, so the notice
 * carries the fix: Install and activate when the theme is not on the site,
 * Activate when it is. Afterwards the page reloads, because which modules
 * are available, and so the menu, depends on the theme.
 */

import { createInterpolateElement, useState } from '@wordpress/element';
import { Notice, Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { activateTheme } from '../admin/api';
import { theme } from '../admin/settings';

/**
 * The theme's page on WordPress.org.
 */
const THEME_URL = 'https://wordpress.org/themes/pagecore-fse/';

/**
 * Render the notice, or nothing when the theme is active.
 *
 * @return {Element|null} The notice.
 */
export default function ThemeNotice() {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );

	if ( ! theme || 'active' === theme.state ) {
		return null;
	}

	const name = theme.name || __( 'PageCore FSE', 'pagecore' );
	const isMissing = 'missing' === theme.state;

	// The theme name is a link to its page, so people can read what it is
	// before letting the button install it.
	const message = createInterpolateElement(
		isMissing
			? sprintf(
					/* translators: %s: theme name, wrapped in a link to its page. */
					__(
						'The <a>%s</a> theme is required and is not installed. The Style Library and other features need it to work.',
						'pagecore'
					),
					name
			  )
			: sprintf(
					/* translators: %s: theme name, wrapped in a link to its page. */
					__(
						'The <a>%s</a> theme is required and is installed but not active. The Style Library and other features need it to work.',
						'pagecore'
					),
					name
			  ),
		{
			a: (
				<a
					href={ THEME_URL }
					target="_blank"
					rel="noopener noreferrer"
					aria-label={ sprintf(
						/* translators: %s: theme name. */
						__( '%s (opens in a new tab)', 'pagecore' ),
						name
					) }
				/>
			),
		}
	);

	const run = async () => {
		setBusy( true );
		setError( null );

		try {
			await activateTheme();
			window.location.reload();
		} catch ( failure ) {
			setError( failure.message );
			setBusy( false );
		}
	};

	return (
		<Notice
			status="warning"
			isDismissible={ false }
			className="pagecore-theme-notice"
		>
			<p>{ message }</p>

			{ error && <p className="pagecore-theme-notice__error">{ error }</p> }

			{ theme.canFix ? (
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ run }
					__next40pxDefaultSize
				>
					{ busy && isMissing && __( 'Installing…', 'pagecore' ) }
					{ busy && ! isMissing && __( 'Activating…', 'pagecore' ) }
					{ ! busy &&
						isMissing &&
						__( 'Install and activate', 'pagecore' ) }
					{ ! busy && ! isMissing && __( 'Activate', 'pagecore' ) }
				</Button>
			) : (
				<p>
					{ theme.detail ||
						__(
							'Ask a site administrator to install and activate it.',
							'pagecore'
						) }
				</p>
			) }
		</Notice>
	);
}
