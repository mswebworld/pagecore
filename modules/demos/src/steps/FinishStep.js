/**
 * Wizard step four: what happened, and what to do next.
 */

import { useState } from '@wordpress/element';
import {
	Button,
	Notice,
	Flex,
	ExternalLink,
	VisuallyHidden,
} from '@wordpress/components';
import { __, sprintf, _n } from '@wordpress/i18n';

import settings from '@pagecore/admin/settings';

const demosSettings = settings.demos || {};

/**
 * The finish step.
 *
 * @param {Object}   props         Component props.
 * @param {Object}   props.run     The finished run.
 * @param {Function} props.onClose Close the wizard.
 * @param {Function} props.onUndo  Remove everything this run created.
 * @param {boolean}  props.undoing Whether removal is in flight.
 * @return {Element} The step.
 */
export default function FinishStep( { run, onClose, onUndo, undoing } ) {
	// Removing is destructive, so it takes two presses rather than a browser
	// dialog, which is easy to dismiss without reading.
	const [ confirming, setConfirming ] = useState( false );

	const tally = run?.tally || {};
	const cancelled = 'cancelled' === run?.state;
	const failed = 'failed' === run?.state;
	const failures = run?.failures || [];

	// Items the importer deliberately passed over are not listed. Choosing PNG
	// means every SVG is substituted on purpose, and reporting that as "19
	// skipped" makes a clean import look like a fault report.
	const needsAttention = run?.notable || [];

	return (
		<div className="pagecore-wizard__step">
			{ ! cancelled && ! failed && (
				<Notice status="success" isDismissible={ false }>
					<strong>
						{ sprintf(
							/* translators: %s: demo name. */
							__( '%s is imported.', 'pagecore' ),
							run?.demoName || ''
						) }
					</strong>
				</Notice>
			) }

			{ cancelled && (
				<Notice status="warning" isDismissible={ false }>
					<strong>{ __( 'Import stopped.', 'pagecore' ) }</strong>
					<br />
					{ __(
						'Everything imported so far is still here. You can remove it below, which deletes only what this import created and what depends on it.',
						'pagecore'
					) }
				</Notice>
			) }

			{ failed && (
				<Notice status="error" isDismissible={ false }>
					<strong>
						{ __( 'The import could not finish.', 'pagecore' ) }
					</strong>
					<br />
					{ __(
						'What was imported before it stopped is still here and can be removed below.',
						'pagecore'
					) }
				</Notice>
			) }

			<p className="pagecore-wizard__result">
				{ sprintf(
					/* translators: %d: number of items imported. */
					_n(
						'%d item imported.',
						'%d items imported.',
						tally.imported || 0,
						'pagecore'
					),
					tally.imported || 0
				) }
			</p>

			{ failures.length > 0 && (
				<details className="pagecore-wizard__details" open>
					<summary>
						{ sprintf(
							/* translators: %d: number of items. */
							_n(
								'%d item could not be imported',
								'%d items could not be imported',
								failures.length,
								'pagecore'
							),
							failures.length
						) }
					</summary>
					<ul className="pagecore-wizard__reasons">
						{ failures.slice( 0, 20 ).map( ( item, index ) => (
							<li key={ index }>{ item.reason }</li>
						) ) }
					</ul>
				</details>
			) }

			{ needsAttention.length > 0 && (
				<details className="pagecore-wizard__details">
					<summary>
						{ sprintf(
							/* translators: %d: number of items. */
							_n(
								'%d thing worth knowing about',
								'%d things worth knowing about',
								needsAttention.length,
								'pagecore'
							),
							needsAttention.length
						) }
					</summary>
					<ul className="pagecore-wizard__reasons">
						{ needsAttention
							.slice( 0, 20 )
							.map( ( item, index ) => (
								<li key={ index }>{ item.reason }</li>
							) ) }
					</ul>
				</details>
			) }

			{ ! cancelled && ! failed && run.siteStyle?.applied && (
				<Notice
					status="info"
					isDismissible={ false }
					className="pagecore-wizard__style"
				>
					<strong>
						{ sprintf(
							/* translators: %s: style name. */
							__( 'The “%s” style is active now.', 'pagecore' ),
							run.siteStyle.name
						) }
					</strong>{ ' ' }
					{ __(
						'Colours, fonts and spacing come from the Style Library, so you can give the whole site a new look in one click.',
						'pagecore'
					) }{ ' ' }
					{ demosSettings.styleLibraryUrl && (
						<a href={ demosSettings.styleLibraryUrl }>
							{ __( 'View more styles', 'pagecore' ) }
						</a>
					) }
				</Notice>
			) }

			{ ! cancelled &&
				! failed &&
				'unavailable' === run.siteStyle?.reason && (
					<Notice status="info" isDismissible={ false }>
						{ sprintf(
							demosSettings.showPro
								? /* translators: %s: style name. */
								  __(
										'This demo was designed with the “%s” style, which comes with PageCore Pro. Your site is using the theme’s own style.',
										'pagecore'
								  )
								: /* translators: %s: style name. */
								  __(
										'This demo was designed with the “%s” style, which is not in your Style Library. Your site is using the theme’s own style.',
										'pagecore'
								  ),
							run.siteStyle.name
						) }{ ' ' }
						{ demosSettings.styleLibraryUrl && (
							<a href={ demosSettings.styleLibraryUrl }>
								{ __( 'Choose a style', 'pagecore' ) }
							</a>
						) }
						{ demosSettings.showPro && demosSettings.styleUpgradeUrl && (
							<>
								{ ' · ' }
								<a
									href={ demosSettings.styleUpgradeUrl }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ __( 'Get PageCore Pro', 'pagecore' ) }
								</a>
							</>
						) }
					</Notice>
				) }

			{ ! cancelled && ! failed && (
				<div className="pagecore-wizard__panel">
					<h3>{ __( 'What next', 'pagecore' ) }</h3>
					{ /* One row of buttons: easier to see and click than a list of links. */ }
					<div className="pagecore-wizard__next">
						<Button
							variant="secondary"
							href={ demosSettings.siteUrl }
							target="_blank"
							rel="noopener noreferrer"
							__next40pxDefaultSize
						>
							{ __( 'View your site', 'pagecore' ) }
							<span aria-hidden="true">&nbsp;↗</span>
							<VisuallyHidden>
								{ __( '(opens in a new tab)', 'pagecore' ) }
							</VisuallyHidden>
						</Button>
						<Button
							variant="secondary"
							href={ demosSettings.pagesUrl }
							__next40pxDefaultSize
						>
							{ __( 'Edit your pages', 'pagecore' ) }
						</Button>
						{ demosSettings.styleLibraryUrl && (
							<Button
								variant="secondary"
								href={ demosSettings.styleLibraryUrl }
								__next40pxDefaultSize
							>
								{ __(
									'Try another look in the Style Library',
									'pagecore'
								) }
							</Button>
						) }
						<Button
							variant="secondary"
							href={ demosSettings.stylesUrl }
							__next40pxDefaultSize
						>
							{ __( 'Change colours and fonts', 'pagecore' ) }
						</Button>
					</div>
				</div>
			) }

			{ ! cancelled && ! failed && demosSettings.reviewUrl && (
				<p className="pagecore-wizard__note">
					{ __(
						'A short, honest review on WordPress.org helps other people find PageCore.',
						'pagecore'
					) }{ ' ' }
					<ExternalLink href={ demosSettings.reviewUrl }>
						{ __( 'Write a review', 'pagecore' ) }
					</ExternalLink>
				</p>
			) }

			{ confirming && ( cancelled || failed ) && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'This removes everything this unfinished import created, with what depends on it, such as comments on its pages, messages sent through its forms and menu items that link to it, and puts your site settings back. Content the import did not create is not deleted.',
						'pagecore'
					) }
				</Notice>
			) }

			<Flex justify="flex-end" className="pagecore-wizard__actions">
				{ ( cancelled || failed ) && (
					<Button
						variant="tertiary"
						isDestructive
						onClick={ () =>
							confirming ? onUndo() : setConfirming( true )
						}
						disabled={ undoing }
					>
						{ undoing && __( 'Removing…', 'pagecore' ) }
						{ ! undoing &&
							( confirming
								? __( 'Yes, remove it', 'pagecore' )
								: __(
										'Remove what was imported',
										'pagecore'
									) ) }
					</Button>
				) }
				<Button
					variant="primary"
					onClick={ onClose }
					__next40pxDefaultSize
				>
					{ __( 'Done', 'pagecore' ) }
				</Button>
			</Flex>
		</div>
	);
}
