/**
 * One kit opened: the chosen page shown large, with its siblings beside it.
 *
 * Inserting adds the page after whatever is already on the post rather than
 * standing in for it, which is why there is nothing to confirm.
 *
 * The preview is the kit's own screenshot rather than the page drawn as
 * blocks. A page is a whole composition, and rendering one live means fetching
 * tens of kilobytes of markup and laying it out in a frame narrower than it
 * was designed for, which reads worse than the picture of it. Patterns are
 * small enough to be worth drawing for real, and they still are.
 */

import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import BusyOverlay from './BusyOverlay';
import EmptyState from './EmptyState';
import { useSvgChoice } from './SvgChoice';
import { fetchContent } from '../data/library';
import { InsertCancelled, insertPage } from '../data/insert';
import { boot } from '../data/boot';

/**
 * Render the kit.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.kit        Kit from the library.
 * @param {Function} props.onBack     Called to return to the grid.
 * @param {Function} props.onInserted Called once a page has been laid down.
 * @param {Function} props.onFailed   Called with a message when it could not be.
 * @param {Function} props.isFavorite Asked whether the kit is saved.
 * @param {Function} props.onFavorite Called with the kit.
 * @param {number}   props.pageId     Page to open on, or the first when unset.
 * @return {Element} The detail view.
 */
export default function KitDetail( {
	kit,
	onBack,
	onInserted,
	onFailed,
	isFavorite,
	onFavorite,
	pageId,
} ) {
	const [ selected, setSelected ] = useState(
		kit.pages.find( ( page ) => page.id === pageId ) ||
			kit.pages[ 0 ] ||
			null
	);
	const [ isInserting, setInserting ] = useState( false );
	const [ svgQuestion, askSvg ] = useSvgChoice();

	const saved = isFavorite( kit.slug, 'kit' );
	const shot = selected?.large || selected?.thumbnail || '';

	/*
	 * The markup is only wanted at the moment it is inserted, so it is fetched
	 * then rather than held for every page somebody clicks through.
	 */
	const onInsert = async () => {
		setInserting( true );

		try {
			const page = await fetchContent( kit.slug, selected.id );
			const result = await insertPage( kit.slug, page.content, askSvg );

			onInserted( selected.title, result );
		} catch ( failure ) {
			if ( failure instanceof InsertCancelled ) {
				return;
			}

			// Without this the spinner simply stops and the person is left
			// guessing whether anything happened.
			onFailed(
				failure?.message ||
					__( 'That template could not be inserted.', 'pagecore' )
			);
		} finally {
			setInserting( false );
		}
	};

	return (
		<div className="pagecore-design-library__detail">
			{ isInserting &&
				( svgQuestion || (
					<BusyOverlay
						message={ sprintf(
							/* translators: %s: page name. */
							__( 'Inserting the %s template…', 'pagecore' ),
							selected?.title || ''
						) }
					/>
				) ) }
			<div className="pagecore-design-library__detail-head">
				<Button
					icon="arrow-left-alt2"
					variant="tertiary"
					onClick={ onBack }
					__next40pxDefaultSize
				>
					{ __( 'Back', 'pagecore' ) }
				</Button>
				<h2 className="pagecore-design-library__panel-title">
					{ kit.name }
				</h2>
			</div>

			<div className="pagecore-design-library__detail-body">
				<div className="pagecore-design-library__detail-preview">
					{ shot ? (
						<img
							src={ shot }
							/*
							 * The screenshot host is somewhere else, and
							 * serving an image does not need to be told
							 * which site asked for it.
							 */
							referrerPolicy="no-referrer"
							alt={ sprintf(
								/* translators: %s: page name. */
								__( 'The %s page', 'pagecore' ),
								selected.title
							) }
						/>
					) : (
						<EmptyState
							title={ __( 'No screenshot', 'pagecore' ) }
							description={ __(
								'This page has no image in the kit folder yet.',
								'pagecore'
							) }
						/>
					) }
				</div>

				<div className="pagecore-design-library__detail-side">
					<div className="pagecore-design-library__detail-side-head">
						<h3>
							{ sprintf(
								/* translators: %d: number of pages. */
								__( 'Pages (%d)', 'pagecore' ),
								kit.pages.length
							) }
						</h3>
						<Button
							icon={ saved ? 'heart' : 'star-empty' }
							variant="tertiary"
							onClick={ () => onFavorite( kit.slug, 'kit' ) }
						>
							{ saved
								? __( 'Saved', 'pagecore' )
								: __( 'Add to favorites', 'pagecore' ) }
						</Button>
					</div>

					<div className="pagecore-design-library__detail-pages">
						{ kit.pages.map( ( page ) => {
							const pageId = `${ kit.slug }:${ page.id }`;
							const pageSaved = isFavorite( pageId, 'page' );

							return (
								<div
									key={ page.id }
									className={
										'pagecore-design-library__page' +
										( selected?.id === page.id
											? ' is-active'
											: '' )
									}
								>
									<button
										type="button"
										className="pagecore-design-library__page-open"
										onClick={ () => setSelected( page ) }
									>
										<span
											className="pagecore-design-library__page-shot"
											style={
												page.thumbnail
													? {
															backgroundImage: `url( ${ page.thumbnail } )`,
														}
													: undefined
											}
										/>
										<span className="pagecore-design-library__page-name">
											{ page.title }
										</span>
									</button>

									<Button
										className="pagecore-design-library__heart pagecore-design-library__page-heart"
										icon={
											pageSaved ? 'heart' : 'star-empty'
										}
										isPressed={ pageSaved }
										label={
											pageSaved
												? __(
														'Remove this page from favorites',
														'pagecore'
													)
												: __(
														'Add this page to favorites',
														'pagecore'
													)
										}
										onClick={ () =>
											onFavorite( pageId, 'page' )
										}
									/>
								</div>
							);
						} ) }
					</div>

					<div className="pagecore-design-library__detail-actions">
						<Button
							variant="secondary"
							href={ selected?.link }
							target="_blank"
							rel="noreferrer noopener"
							disabled={ ! selected }
							__next40pxDefaultSize
						>
							{ __( 'Live Preview', 'pagecore' ) }
						</Button>
						{ kit.locked ? (
							// A pro kit on a site without PageCore Pro: it can
							// be browsed and previewed, and bought, not inserted.
							<Button
								variant="primary"
								href={ boot().upgradeUrl }
								target="_blank"
								rel="noopener noreferrer"
								__next40pxDefaultSize
							>
								{ __( 'Upgrade to Pro', 'pagecore' ) }
							</Button>
						) : (
							<Button
								variant="primary"
								isBusy={ isInserting }
								disabled={ isInserting || ! selected }
								onClick={ onInsert }
								__next40pxDefaultSize
							>
								{ isInserting
									? __( 'Inserting…', 'pagecore' )
									: __( 'Insert Template', 'pagecore' ) }
							</Button>
						) }
					</div>
				</div>
			</div>
		</div>
	);
}
