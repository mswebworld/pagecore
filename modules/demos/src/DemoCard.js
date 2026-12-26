/**
 * One demo in the library: the screenshot, and the site's name under it.
 *
 * Import and Preview sit over the screenshot and appear on hover. They also
 * appear when either button has keyboard focus, and stay shown on a screen
 * with no hover at all, so neither a keyboard nor a finger has to find them
 * blind.
 */

import { Button } from '@wordpress/components';
import { __, _x, sprintf } from '@wordpress/i18n';

import settings from '@pagecore/admin/settings';

const demosSettings = settings.demos || {};

/**
 * Render one demo.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.demo     Demo from the library.
 * @param {boolean}  props.busy     Whether another import is running.
 * @param {Function} props.onImport Called with the demo when Import is pressed.
 * @return {Element} The card.
 */
export default function DemoCard( { demo, busy, onImport } ) {
	return (
		<div className="pagecore-demo-card">
			<div className="pagecore-demo-card__frame">
				<div
					className="pagecore-demo-card__shot"
					style={ { backgroundImage: `url( ${ demo.thumbnail } )` } }
					role="img"
					aria-label={ sprintf(
						/* translators: %s: demo name. */
						__( 'Home page of %s', 'pagecore' ),
						demo.name
					) }
				>
					{ 'pro' === demo.tier && (
						<span
							className="pagecore-demo-card__pro"
							title={ __( 'Included with PageCore Pro', 'pagecore' ) }
						>
							{ _x( 'PRO', 'premium demo marker', 'pagecore' ) }
						</span>
					) }
					{ ! demo.hasThumbnail && (
						<span className="pagecore-demo-card__badge">
							{ __( 'No screenshot yet', 'pagecore' ) }
						</span>
					) }
				</div>

				<div className="pagecore-demo-card__actions">
					{ demo.locked ? (
						// A pro demo on a site without PageCore Pro: it can be
						// previewed and bought, not imported. The server refuses
						// the import as well; this only says so up front.
						<Button
							variant="primary"
							href={ demosSettings.upgradeUrl }
							target="_blank"
							rel="noopener noreferrer"
							label={ sprintf(
								/* translators: %s: demo name. */
								__( 'Upgrade to Pro to import %s (opens in a new tab)', 'pagecore' ),
								demo.name
							) }
							showTooltip={ false }
							__next40pxDefaultSize
						>
							{ __( 'Upgrade to Pro', 'pagecore' ) }
						</Button>
					) : (
						<Button
							variant="primary"
							onClick={ () => onImport( demo ) }
							disabled={ busy }
							label={ sprintf(
								/* translators: %s: demo name. */
								__( 'Import %s', 'pagecore' ),
								demo.name
							) }
							showTooltip={ false }
							__next40pxDefaultSize
						>
							{ __( 'Import', 'pagecore' ) }
						</Button>
					) }
					{ demo.preview && (
						<Button
							variant="secondary"
							href={ demo.preview }
							target="_blank"
							rel="noreferrer noopener"
							label={ sprintf(
								/* translators: %s: demo name. */
								__( 'Preview %s (opens in a new tab)', 'pagecore' ),
								demo.name
							) }
							showTooltip={ false }
							__next40pxDefaultSize
						>
							{ __( 'Preview', 'pagecore' ) }
						</Button>
					) }
				</div>
			</div>

			<h2 className="pagecore-demo-card__title">{ demo.name }</h2>
		</div>
	);
}
