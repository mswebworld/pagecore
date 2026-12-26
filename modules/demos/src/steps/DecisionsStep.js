/**
 * Step 2: options.
 *
 * Two questions at most, and only when they apply. There is no "reset the
 * site" choice: PageCore removes what PageCore imported, with what depends
 * on it, and nothing else.
 */

import { useState } from '@wordpress/element';
import {
	Button,
	Notice,
	RadioControl,
	CheckboxControl,
	Flex,
	Spinner,
} from '@wordpress/components';
import { __, sprintf, _n } from '@wordpress/i18n';

/**
 * Turn the previous import's post type counts into plain sentences.
 *
 * Someone about to replace a demo should see what actually goes, in the words
 * they would use themselves, not a post type name. That includes what goes
 * with it: the messages sent through its forms and the comments on its pages.
 *
 * @param {Object} byType Counts keyed by post type.
 * @param {number} terms  Number of categories and tags the demo imported.
 * @return {string[]} One line per kind of thing.
 */
function describeRemoval( byType = {}, terms = 0 ) {
	const labels = {
		// translators: %d: number of pages.
		page: ( n ) => sprintf( _n( '%d page', '%d pages', n, 'pagecore' ), n ),
		// translators: %d: number of posts.
		post: ( n ) => sprintf( _n( '%d post', '%d posts', n, 'pagecore' ), n ),
		attachment: ( n ) =>
			// translators: %d: number of images.
			sprintf( _n( '%d image', '%d images', n, 'pagecore' ), n ),
		wp_template: ( n ) =>
			sprintf(
				// translators: %d: number of page templates.
				_n( '%d page template', '%d page templates', n, 'pagecore' ),
				n
			),
		wp_template_part: ( n ) =>
			sprintf(
				// translators: %d: number of header and footer parts.
				_n(
					'%d header or footer part',
					'%d header and footer parts',
					n,
					'pagecore'
				),
				n
			),
		wp_navigation: ( n ) =>
			// translators: %d: number of menus.
			sprintf( _n( '%d menu', '%d menus', n, 'pagecore' ), n ),
		wp_block: ( n ) =>
			sprintf(
				// translators: %d: number of saved patterns.
				_n( '%d saved pattern', '%d saved patterns', n, 'pagecore' ),
				n
			),
		wpforms: ( n ) =>
			sprintf(
				// translators: %d: number of contact forms.
				_n(
					'%d contact form, with every message sent through it',
					'%d contact forms, with every message sent through them',
					n,
					'pagecore'
				),
				n
			),
	};

	const lines = Object.keys( labels )
		.filter( ( type ) => byType[ type ] > 0 )
		.map( ( type ) => labels[ type ]( byType[ type ] ) );

	if ( terms > 0 ) {
		lines.push(
			sprintf(
				// translators: %d: number of categories and tags.
				_n(
					'%d category or tag',
					'%d categories and tags',
					terms,
					'pagecore'
				),
				terms
			)
		);
	}

	if ( byType.page > 0 || byType.post > 0 ) {
		lines.push(
			__( 'Any comments left on those pages and posts', 'pagecore' )
		);
	}

	return lines;
}

/**
 * Step two.
 *
 * @param {Object}   props             Component props.
 * @param {Object}   props.demo        The demo being imported.
 * @param {Object}   props.report      Pre-flight report.
 * @param {Function} props.onStart     Called with the decisions.
 * @param {Function} props.onBack      Return to the check.
 * @param {boolean}  props.starting    Whether the run is being created.
 * @param {string}   props.error       Error from a failed start.
 * @param {string}   props.errorDetail The server's own words, under a friendlier error.
 * @return {Element} The step.
 */
export default function DecisionsStep( {
	demo,
	report,
	onStart,
	onBack,
	starting,
	error,
	errorDetail,
} ) {
	const { previous, svg, size, theme, plugins } = report;

	const willInstall = ( plugins.pending || [] ).filter(
		( plugin ) => plugin.canInstall
	);
	// Whether any of them has to be fetched, or all are here and only inactive.
	const needsInstalling = willInstall.some(
		( plugin ) => ! plugin.installed
	);
	const themeNeedsSetup = theme && 'active' !== theme.state && theme.canFix;

	const pluginNames = willInstall
		.map( ( plugin ) => plugin.name )
		.join( ', ' );
	const pluginsLabel = needsInstalling
		? sprintf(
				/* translators: %s: comma separated plugin names. */
				__( 'Install and activate %s', 'pagecore' ),
				pluginNames
			)
		: sprintf(
				/* translators: %s: comma separated plugin names. */
				__( 'Activate %s', 'pagecore' ),
				pluginNames
			);

	// One demo at a time: importing this one removes the demo already here,
	// so the import waits until that has been agreed to.
	const [ agreed, setAgreed ] = useState( false );
	// The SVG icons by default, so the demo imports as it was designed: most
	// people click straight through, every file is sanitized, and the site's
	// upload rule is not touched.
	const [ svgChoice, setSvgChoice ] = useState( 'svg' );
	const [ installPlugins, setInstallPlugins ] = useState( true );

	// Asked once. A site that already takes SVG, or where the choice was made
	// before, on an earlier import or in the Design Library, is not asked; nor
	// is a server that cannot check SVG, where the PNG versions are used.
	const needsSvgAnswer =
		svg.demoHasSvg && svg.canClean && ! svg.allowedOnSite && ! svg.choice;

	return (
		<div className="pagecore-wizard__step pagecore-wizard__step--options">
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
					{ errorDetail && (
						<span className="pagecore-wizard__detail">
							{ errorDetail }
						</span>
					) }
				</Notice>
			) }

			{ previous.exists && (
				<div className="pagecore-wizard__panel">
					<h3>
						{ sprintf(
							/* translators: %s: name of the demo already on the site. */
							__(
								'The %s demo is currently on this site',
								'pagecore'
							),
							previous.demoName || previous.demo
						) }
					</h3>

					<Notice status="warning" isDismissible={ false }>
						<strong>
							{ sprintf(
								/* translators: 1: name of the demo already on the site, 2: name of the demo being imported. */
								__(
									'If you import %2$s, everything that was imported for the %1$s demo is removed from this site first.',
									'pagecore'
								),
								previous.demoName || previous.demo,
								demo.name
							) }
						</strong>
						<p className="pagecore-wizard__removal">
							{ __(
								'These go, and the new demo takes their place:',
								'pagecore'
							) }
						</p>
						<ul className="pagecore-wizard__removal-list">
							{ describeRemoval(
								previous.byType,
								previous.terms
							).map( ( line ) => (
								<li key={ line }>{ line }</li>
							) ) }
							<li>
								{ __(
									'The colours, fonts and spacing in the Styles panel',
									'pagecore'
								) }
							</li>
							<li>
								{ __(
									'The front page, site title and the other settings the demo set',
									'pagecore'
								) }
							</li>
						</ul>
						<p className="pagecore-wizard__removal">
							{ __(
								'Any changes you made to those pages go with them, and so do menu items that link to them. Your own pages, posts and forms stay, though they can lose links or images that pointed at what is removed. Once the import starts this cannot be undone.',
								'pagecore'
							) }
						</p>
					</Notice>

					<CheckboxControl
						__nextHasNoMarginBottom
						label={ sprintf(
							/* translators: %s: name of the demo already on the site. */
							__(
								'I agree: remove the %s demo and import this one.',
								'pagecore'
							),
							previous.demoName || previous.demo
						) }
						checked={ agreed }
						onChange={ setAgreed }
					/>
				</div>
			) }

			{ needsSvgAnswer && (
				<div className="pagecore-wizard__panel pagecore-wizard__svg">
					<h3>
						{ sprintf(
							/* translators: %d: number of SVG icons. */
							_n(
								'This demo has %d SVG icon',
								'This demo has %d SVG icons',
								svg.svgCount,
								'pagecore'
							),
							svg.svgCount
						) }
					</h3>
					<p>
						{ __(
							'WordPress does not allow SVG uploads on this site.',
							'pagecore'
						) }
					</p>

					<RadioControl
						selected={ svgChoice }
						options={ [
							{
								label: __(
									'Use SVG, cleaned first (recommended)',
									'pagecore'
								),
								value: 'svg',
							},
							{
								label: __( 'Use PNG versions', 'pagecore' ),
								value: 'png',
							},
						] }
						onChange={ setSvgChoice }
					/>

					<p className="pagecore-wizard__note">
						{
							{
								svg: __(
									'Your upload settings stay the same.',
									'pagecore'
								),
								png: __(
									'Icons without a PNG version get a placeholder.',
									'pagecore'
								),
							}[ svgChoice ]
						}{ ' ' }
						{ __(
							'Asked once: change it in PageCore > Settings > Advanced.',
							'pagecore'
						) }
					</p>
				</div>
			) }

			{ /* One box: what comes in, what is set up first, and the one choice about it. */ }
			<div className="pagecore-summary">
				<h3 className="pagecore-summary__title">
					{ __( 'What gets imported', 'pagecore' ) }
				</h3>
				<p className="pagecore-summary__line">
					{ sprintf(
						/* translators: 1: number of pages and posts, e.g. "5 pages and posts", 2: number of images, e.g. "48 images". */
						__(
							'%1$s, %2$s, menus, page templates, header and footer, the colours, fonts and spacing, and the front page, site title and permalinks.',
							'pagecore'
						),
						sprintf(
							/* translators: %d: number of pages. */
							_n(
								'%d page and post',
								'%d pages and posts',
								size.content,
								'pagecore'
							),
							size.content
						),
						sprintf(
							/* translators: %d: number of images. */
							_n(
								'%d image',
								'%d images',
								size.media,
								'pagecore'
							),
							size.media
						)
					) }
					{ ! previous.exists && (
						<>
							{ ' ' }
							<strong>
								{ __(
									'Nothing on your site is removed.',
									'pagecore'
								) }
							</strong>
						</>
					) }
				</p>

				{ themeNeedsSetup && (
					<p className="pagecore-summary__line">
						{ 'missing' === theme.state
							? sprintf(
									/* translators: %s: theme name. */
									__(
										'First the %s theme is installed and activated: the demo is built for it.',
										'pagecore'
									),
									theme.name
								)
							: sprintf(
									/* translators: %s: theme name. */
									__(
										'First the %s theme is activated: the demo is built for it.',
										'pagecore'
									),
									theme.name
								) }
					</p>
				) }

				{ willInstall.length > 0 && (
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ pluginsLabel }
						help={ __(
							'For the contact form. Untick to import without it.',
							'pagecore'
						) }
						checked={ installPlugins }
						onChange={ setInstallPlugins }
					/>
				) }
			</div>

			<Flex justify="flex-end" className="pagecore-wizard__actions">
				<Button variant="tertiary" onClick={ onBack }>
					{ __( 'Back', 'pagecore' ) }
				</Button>
				<Button
					variant="primary"
					disabled={ starting || ( previous.exists && ! agreed ) }
					isBusy={ starting }
					onClick={ () =>
						onStart( {
							svg: needsSvgAnswer ? svgChoice : '',
							installPlugins,
						} )
					}
					__next40pxDefaultSize
				>
					{ /* Setting up a plugin first can take a while: show that it is working. */ }
					{ starting && <Spinner /> }
					{ starting
						? __( 'Starting…', 'pagecore' )
						: sprintf(
								/* translators: %s: demo name. */
								__( 'Import %s', 'pagecore' ),
								demo.name
							) }
				</Button>
			</Flex>
		</div>
	);
}
