/**
 * The Favorites tab: everything saved, filtered by what kind of thing it is.
 *
 * Only ids are stored, so each one is looked back up in the synced library.
 * Anything that no longer resolves, a pattern deleted on its demo since it was
 * saved, is left out rather than drawn as a blank.
 */

import { SearchControl, SelectControl, Spinner } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import BusyOverlay from '../components/BusyOverlay';
import EmptyState from '../components/EmptyState';
import KitCard from '../components/KitCard';
import KitDetail from '../components/KitDetail';
import PageCard from '../components/PageCard';
import Masonry from '../components/Masonry';
import PatternCard from '../components/PatternCard';
import { useSvgChoice } from '../components/SvgChoice';
import { InsertCancelled, insertPattern } from '../data/insert';
import { usePatterns } from '../data/patterns';

const TYPES = [
	{ value: 'all', label: __( 'All', 'pagecore' ) },
	{ value: 'pattern', label: __( 'Pattern', 'pagecore' ) },
	{ value: 'page', label: __( 'Pages', 'pagecore' ) },
	{ value: 'kit', label: __( 'Site Kits', 'pagecore' ) },
];

/**
 * Render the tab.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.library    The synced library.
 * @param {boolean}  props.isLoading  Whether the library is still arriving.
 * @param {Array}    props.favorites  What this person has saved.
 * @param {Function} props.onInserted Called once something has been inserted.
 * @param {Function} props.onFailed   Called with a message when it could not be.
 * @param {Function} props.isFavorite Asked whether one item is saved.
 * @param {Function} props.onFavorite Called with an id and a type.
 * @return {Element} The tab.
 */
export default function FavoritesTab( {
	library,
	isLoading,
	favorites,
	onInserted,
	onFailed,
	isFavorite,
	onFavorite,
} ) {
	const [ search, setSearch ] = useState( '' );
	const [ type, setType ] = useState( 'all' );
	const [ inserting, setInserting ] = useState( null );
	const [ insertingTitle, setInsertingTitle ] = useState( '' );
	const [ svgQuestion, askSvg ] = useSvgChoice();
	const [ openKit, setOpenKit ] = useState( null );
	const [ openPage, setOpenPage ] = useState( null );

	const kits = useMemo( () => library?.kits || [], [ library ] );
	// Favourited patterns can be in any category, so every category has to be
	// loaded before a saved one can be found again.
	const categories = useMemo( () => library?.categories || [], [ library ] );
	const { patterns } = usePatterns( categories, 'all' );

	// A saved page is stored as "<kit>:<id>", because a page id is only unique
	// on the demo it came from.
	const pages = useMemo( () => {
		const all = [];

		kits.forEach( ( kit ) => {
			kit.pages.forEach( ( page ) => {
				all.push( { ...page, kit: kit.slug, kitName: kit.name } );
			} );
		} );

		return all;
	}, [ kits ] );

	const saved = useMemo( () => {
		const term = search.trim().toLowerCase();
		const matches = ( title ) =>
			! term || title.toLowerCase().includes( term );

		const result = { pattern: [], page: [], kit: [] };

		( favorites || [] ).forEach( ( favorite ) => {
			if ( 'pattern' === favorite.type ) {
				const found = patterns.find(
					( pattern ) => pattern.id === favorite.id
				);

				if ( found && matches( found.title ) ) {
					result.pattern.push( found );
				}
			}

			if ( 'kit' === favorite.type ) {
				const found = kits.find( ( kit ) => kit.slug === favorite.id );

				if ( found && matches( found.name ) ) {
					result.kit.push( found );
				}
			}

			if ( 'page' === favorite.type ) {
				const found = pages.find(
					( page ) => `${ page.kit }:${ page.id }` === favorite.id
				);

				if ( found && matches( found.title ) ) {
					result.page.push( found );
				}
			}
		} );

		return result;
	}, [ favorites, patterns, kits, pages, search ] );

	const total = saved.pattern.length + saved.page.length + saved.kit.length;

	const shows = ( kind ) => 'all' === type || type === kind;

	const onInsertPattern = async ( pattern ) => {
		setInserting( pattern.id );
		setInsertingTitle( pattern.title );

		try {
			const result = await insertPattern(
				pattern.content,
				'default',
				askSvg,
				{ type: pattern.category, design: pattern.id }
			);

			onInserted( pattern.title, result );
		} catch ( failure ) {
			if ( failure instanceof InsertCancelled ) {
				return;
			}

			onFailed(
				failure?.message ||
					__( 'That pattern could not be inserted.', 'pagecore' )
			);
		} finally {
			setInserting( null );
		}
	};

	const busy =
		!! inserting &&
		( svgQuestion || (
			<BusyOverlay
				message={ sprintf(
					/* translators: %s: pattern name. */
					__( 'Inserting the %s pattern…', 'pagecore' ),
					insertingTitle
				) }
			/>
		) );

	const current = openKit
		? kits.find( ( kit ) => kit.slug === openKit ) || null
		: null;

	if ( current ) {
		return (
			<KitDetail
				kit={ current }
				pageId={ openPage }
				onBack={ () => setOpenKit( null ) }
				onInserted={ onInserted }
				onFailed={ onFailed }
				isFavorite={ isFavorite }
				onFavorite={ onFavorite }
			/>
		);
	}

	return (
		<div className="pagecore-design-library__panel">
			{ busy }
			<div className="pagecore-design-library__panel-head">
				<h2 className="pagecore-design-library__panel-title">
					{ __( 'My Favorites', 'pagecore' ) }
				</h2>

				<div className="pagecore-design-library__panel-filters">
					<SelectControl
						value={ type }
						options={ TYPES }
						onChange={ setType }
						label={ __( 'Filter by type', 'pagecore' ) }
						hideLabelFromVision
						__nextHasNoMarginBottom
					/>
					<SearchControl
						value={ search }
						onChange={ setSearch }
						placeholder={ __( 'Search…', 'pagecore' ) }
						label={ __( 'Search favorites', 'pagecore' ) }
						__nextHasNoMarginBottom
					/>
				</div>
			</div>

			{ isLoading && (
				<div className="pagecore-design-library__loading">
					<Spinner />
				</div>
			) }

			{ ! isLoading && ! total && (
				<EmptyState
					title={
						search
							? __( 'Nothing matches', 'pagecore' )
							: __( 'Nothing saved yet', 'pagecore' )
					}
					description={
						search
							? __(
									'Nothing you have saved matches what you searched for.',
									'pagecore'
								)
							: __(
									'Press the heart on a pattern, page or kit and it is kept here for you.',
									'pagecore'
								)
					}
				/>
			) }

			{ ! isLoading && shows( 'kit' ) && !! saved.kit.length && (
				<section className="pagecore-design-library__section">
					<h3>{ __( 'Site Kits', 'pagecore' ) }</h3>
					<div className="pagecore-design-library__kits">
						{ saved.kit.map( ( kit ) => (
							<KitCard
								key={ kit.slug }
								kit={ kit }
								isFavorite
								onOpen={ () => {
									setOpenPage( null );
									setOpenKit( kit.slug );
								} }
								onFavorite={ () =>
									onFavorite( kit.slug, 'kit' )
								}
							/>
						) ) }
					</div>
				</section>
			) }

			{ ! isLoading && shows( 'page' ) && !! saved.page.length && (
				<section className="pagecore-design-library__section">
					<h3>{ __( 'Pages', 'pagecore' ) }</h3>
					<div className="pagecore-design-library__kits">
						{ saved.page.map( ( page ) => (
							<PageCard
								key={ `${ page.kit }:${ page.id }` }
								page={ page }
								kitName={ page.kitName }
								isFavorite
								onOpen={ () => {
									setOpenPage( page.id );
									setOpenKit( page.kit );
								} }
								onFavorite={ () =>
									onFavorite(
										`${ page.kit }:${ page.id }`,
										'page'
									)
								}
							/>
						) ) }
					</div>
				</section>
			) }

			{ ! isLoading && shows( 'pattern' ) && !! saved.pattern.length && (
				<section className="pagecore-design-library__section">
					<h3>{ __( 'Patterns', 'pagecore' ) }</h3>
					<Masonry
						items={ saved.pattern }
						getKey={ ( pattern ) => pattern.id }
						renderItem={ ( pattern ) => (
							<PatternCard
								pattern={ pattern }
								isFavorite
								isInserting={ inserting === pattern.id }
								onInsert={ onInsertPattern }
								onFavorite={ () =>
									onFavorite( pattern.id, 'pattern' )
								}
							/>
						) }
					/>
				</section>
			) }
		</div>
	);
}
