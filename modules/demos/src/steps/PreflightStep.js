/**
 * Step 1: check.
 *
 * Deliberately quiet. A site where everything is in order gets one line and a
 * button, because there is nothing for the user to decide yet. Only what needs
 * attention is shown: a missing plugin, a real blocker, or a demo big enough
 * that the run will take a while.
 */

import { Button, Notice, Spinner, Flex } from '@wordpress/components';
import { __, sprintf, _n } from '@wordpress/i18n';
import { createInterpolateElement } from '@wordpress/element';

import settings from '@pagecore/admin/settings';

const demosSettings = settings.demos || {};

/**
 * Step one.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.demo       The demo being imported.
 * @param {Object}   props.report     Pre-flight report.
 * @param {boolean}  props.loading    Whether checks are still running.
 * @param {string}   props.error      Error from the check request.
 * @param {Function} props.onContinue Move to the options step.
 * @param {Function} props.onClose    Close the wizard.
 * @return {Element} The step.
 */
export default function PreflightStep( {
	demo,
	report,
	loading,
	error,
	onContinue,
	onClose,
} ) {
	if ( loading ) {
		return (
			<div className="pagecore-wizard__loading">
				<Spinner />
				<p>{ __( 'Checking this site…', 'pagecore' ) }</p>
			</div>
		);
	}

	if ( error || ! report ) {
		return (
			<div className="pagecore-wizard__step">
				<Notice status="error" isDismissible={ false }>
					{ error || __( 'The check could not run.', 'pagecore' ) }
				</Notice>
				<Flex justify="flex-end" className="pagecore-wizard__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Close', 'pagecore' ) }
					</Button>
				</Flex>
			</div>
		);
	}

	const {
		blockers,
		warnings,
		canImport,
		plugins,
		size,
		previous,
		theme,
		siteStyle,
	} = report;

	const pending = plugins.pending || [];

	// Split by whether the import can fix it. Things it will handle are worth
	// a calm heads-up; things it cannot are the only real warnings here.
	const willInstall = pending.filter( ( plugin ) => plugin.canInstall );
	const cannotInstall = pending.filter( ( plugin ) => ! plugin.canInstall );

	const themeNeedsSetup = theme && 'active' !== theme.state && theme.canFix;

	// The demo's look comes from a Style Library style, applied at the end.
	const styleWillApply = !! siteStyle?.slug;
	const styleUnavailable = 'unavailable' === siteStyle?.reason;

	const setUpFirst =
		themeNeedsSetup ||
		willInstall.length > 0 ||
		styleWillApply ||
		styleUnavailable;

	const nothingToReport =
		canImport &&
		! blockers.length &&
		! warnings.length &&
		! cannotInstall.length &&
		! setUpFirst &&
		! size.heavy;

	return (
		<div className="pagecore-wizard__step">
			{ blockers.map( ( check ) => (
				<Notice key={ check.id } status="error" isDismissible={ false }>
					<strong>{ check.label }</strong>
					<br />
					{ check.detail }
				</Notice>
			) ) }

			{ setUpFirst && (
				<Notice status="info" isDismissible={ false }>
					<strong>
						{ __(
							'PageCore will set these up for you first:',
							'pagecore'
						) }
					</strong>
					<ul className="pagecore-wizard__plugins">
						{ themeNeedsSetup && (
							<li>
								{ 'missing' === theme.state
									? sprintf(
											/* translators: %s: theme name. */
											__(
												'The “%s” theme, which this demo is built for, will be installed and activated.',
												'pagecore'
											),
											theme.name
										)
									: sprintf(
											/* translators: %s: theme name. */
											__(
												'The “%s” theme is already here and will be activated.',
												'pagecore'
											),
											theme.name
										) }
							</li>
						) }
						{ willInstall.map( ( plugin ) => (
							<li key={ plugin.slug }>
								{ plugin.installed
									? sprintf(
											/* translators: %s: plugin name. */
											__(
												'This demo uses the “%s” plugin, which is installed but not active. It can be activated for you: you choose on the next step.',
												'pagecore'
											),
											plugin.name
										)
									: sprintf(
											/* translators: %s: plugin name. */
											__(
												'This demo uses the “%s” plugin. It can be installed and activated for you: you choose on the next step.',
												'pagecore'
											),
											plugin.name
										) }
							</li>
						) ) }
						{ styleWillApply && (
							<li>
								{ createInterpolateElement(
									sprintf(
										/* translators: %s: style name, linked to the Style Library. */
										__(
											'The “<link>%s</link>” style from the Style Library will be applied, so your site looks like the demo.',
											'pagecore'
										),
										siteStyle.name
									),
									{
										// A new tab, so the import waiting here is not left behind.
										// The style name becomes the link text. The Style Library
										// screen is only there once the theme is active.
										link: demosSettings.styleLibraryUrl &&
										'active' === theme?.state ? (
											// eslint-disable-next-line jsx-a11y/anchor-has-content
											<a
												href={
													demosSettings.styleLibraryUrl
												}
												target="_blank"
												rel="noopener noreferrer"
											/>
										) : (
											<span />
										),
									}
								) }
							</li>
						) }
						{ styleUnavailable && (
							<li>
								{ sprintf(
									demosSettings.showPro
										? /* translators: %s: style name. */
											__(
												'This demo uses the “%s” style, which comes with PageCore Pro. Your site keeps the theme’s own style, and you can pick another in the Style Library.',
												'pagecore'
											)
										: /* translators: %s: style name. */
											__(
												'This demo uses the “%s” style, which is not in your Style Library. Your site keeps the theme’s own style, and you can pick another in the Style Library.',
												'pagecore'
											),
									siteStyle.name
								) }
							</li>
						) }
					</ul>
				</Notice>
			) }

			{ cannotInstall.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					<strong>
						{ _n(
							'This demo uses a plugin that is not ready on this site, and your account cannot set it up.',
							'This demo uses plugins that are not ready on this site, and your account cannot set them up.',
							cannotInstall.length,
							'pagecore'
						) }
					</strong>
					<ul className="pagecore-wizard__plugins">
						{ cannotInstall.map( ( plugin ) => (
							<li key={ plugin.slug }>{ plugin.name }</li>
						) ) }
					</ul>
					{ _n(
						'You can still import: the parts of the demo that need it, such as the contact form, are left out. To include them, ask an administrator to install and activate it first, then import the demo.',
						'You can still import: the parts of the demo that need them, such as the contact form, are left out. To include them, ask an administrator to install and activate them first, then import the demo.',
						cannotInstall.length,
						'pagecore'
					) }
				</Notice>
			) }

			{ warnings.map( ( check ) => (
				<Notice
					key={ check.id }
					status="warning"
					isDismissible={ false }
				>
					<strong>{ check.label }</strong>
					<br />
					{ check.detail }
				</Notice>
			) ) }

			{ size.heavy && (
				<Notice status="info" isDismissible={ false }>
					{ sprintf(
						/* translators: 1: number of images, 2: estimated minutes. */
						__(
							'This is a large demo: %1$d images. Expect it to take around %2$d minutes, and keep the tab open while it runs.',
							'pagecore'
						),
						size.media,
						size.minutes
					) }
				</Notice>
			) }

			{ nothingToReport && (
				<Notice status="success" isDismissible={ false }>
					{ __(
						'Everything this demo needs is ready on this site.',
						'pagecore'
					) }
				</Notice>
			) }

			<div className="pagecore-summary">
				<h3 className="pagecore-summary__title">{ demo.name }</h3>
				<p className="pagecore-summary__line">
					{ sprintf(
						/* translators: 1: number of pages, 2: number of images. */
						__(
							'%1$d pages and %2$d images, with the menus, templates, colours and fonts that go with them.',
							'pagecore'
						),
						size.content,
						size.media
					) }
				</p>
				{ previous.exists && (
					<p className="pagecore-summary__line">
						{ sprintf(
							/* translators: %s: name of the demo already on the site. */
							__(
								'The %s demo is already imported here. Importing this one removes it; the next step shows what goes.',
								'pagecore'
							),
							previous.demoName || previous.demo
						) }
					</p>
				) }
			</div>

			<Flex justify="flex-end" className="pagecore-wizard__actions">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'pagecore' ) }
				</Button>
				<Button
					variant="primary"
					onClick={ onContinue }
					disabled={ ! canImport }
					__next40pxDefaultSize
				>
					{ __( 'Next', 'pagecore' ) }
				</Button>
			</Flex>
		</div>
	);
}
