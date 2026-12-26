/**
 * The Pages tab: a grid of demo sites, each opening on its own pages.
 *
 * Searching looks through the pages as well as the sites, because what
 * somebody types is usually the page they want - "about", "contact" - and a
 * site's name rarely contains it. Matching pages come first, from every site.
 */

import { SearchControl, Spinner } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import EmptyState from '../components/EmptyState';
import KitCard from '../components/KitCard';
import KitDetail from '../components/KitDetail';
import PageCard from '../components/PageCard';
import { expandTerm, titleMatches } from '../data/page-search';

/**
 * Render the tab.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.library    The synced library.
 * @param {boolean}  props.isLoading  Whether the library is still arriving.
 * @param {Function} props.onInserted Called once a page has been laid down.
 * @param {Function} props.onFailed   Called with a message when it could not be.
 * @param {Function} props.isFavorite Asked whether one item is saved.
 * @param {Function} props.onFavorite Called with an id and a type.
 * @return {Element} The tab.
 */
export default function KitsTab( {
	library,
	isLoading,
	onInserted,
	onFailed,
	isFavorite,
	onFavorite,
} ) {
	const [ search, setSearch ] = useState( '' );
	const [ openKit, setOpenKit ] = useState( null );
	const [ openPage, setOpenPage ] = useState( null );

	const kits = useMemo( () => library?.kits || [], [ library ] );
	const term = search.trim().toLowerCase();

	const visible = useMemo( () => {
		if ( ! term ) {
			return kits;
		}

		return kits.filter( ( kit ) =>
			kit.name.toLowerCase().includes( term )
		);
	}, [ kits, term ] );

	// Only while searching; without a term the sites are the way in. A term
	// is read for the kind of page it means, so "service" also finds a site
	// whose services page is called "What We Do".
	const pages = useMemo( () => {
		if ( ! term ) {
			return [];
		}

		const expanded = expandTerm( term );

		return kits.flatMap( ( kit ) =>
			( kit.pages || [] )
				.filter( ( page ) => titleMatches( page.title, expanded ) )
				.map( ( page ) => ( {
					...page,
					kit: kit.slug,
					kitName: kit.name,
				} ) )
		);
	}, [ kits, term ] );

	const open = ( kitSlug, pageId = null ) => {
		setOpenPage( pageId );
		setOpenKit( kitSlug );
	};

	// The open kit is held by slug rather than by value, so a refresh that
	// brings back a changed kit does not leave a stale copy on screen.
	const current = openKit
		? kits.find( ( kit ) => kit.slug === openKit ) || null
		: null;

	if ( current ) {
		return (
			<KitDetail
				kit={ current }
				pageId={ openPage }
				onBack={ () => open( null ) }
				onInserted={ onInserted }
				onFailed={ onFailed }
				isFavorite={ isFavorite }
				onFavorite={ onFavorite }
			/>
		);
	}

	return (
		<div className="pagecore-design-library__panel">
			<div className="pagecore-design-library__panel-head">
				<SearchControl
					value={ search }
					onChange={ setSearch }
					placeholder={ __( 'Search…', 'pagecore' ) }
					label={ __( 'Search pages and sites', 'pagecore' ) }
					__nextHasNoMarginBottom
				/>
			</div>

			{ isLoading && (
				<div className="pagecore-design-library__loading">
					<Spinner />
				</div>
			) }

			{ ! isLoading && ! kits.length && (
				<EmptyState
					title={ __( 'No kits yet', 'pagecore' ) }
					description={ __(
						'A kit is a demo site with its pages. Press refresh to sync the library from the demo sites the Starter Sites screen lists.',
						'pagecore'
					) }
				/>
			) }

			{ ! isLoading &&
				!! kits.length &&
				! visible.length &&
				! pages.length && (
					<EmptyState
						title={ __( 'Nothing matches', 'pagecore' ) }
						description={ __(
							'No page or site matches what you searched for.',
							'pagecore'
						) }
					/>
				) }

			{ ! isLoading && !! pages.length && (
				<section className="pagecore-design-library__section">
					<h3>{ __( 'Pages', 'pagecore' ) }</h3>
					<div className="pagecore-design-library__kits">
						{ pages.map( ( page ) => {
							const key = `${ page.kit }:${ page.id }`;

							return (
								<PageCard
									key={ key }
									page={ page }
									kitName={ page.kitName }
									isFavorite={ isFavorite( key, 'page' ) }
									onOpen={ () => open( page.kit, page.id ) }
									onFavorite={ () =>
										onFavorite( key, 'page' )
									}
								/>
							);
						} ) }
					</div>
				</section>
			) }

			{ !! visible.length && (
				<section className="pagecore-design-library__section">
					{ /* Headed only when there are pages above to tell apart. */ }
					{ !! pages.length && <h3>{ __( 'Sites', 'pagecore' ) }</h3> }
					<div className="pagecore-design-library__kits">
						{ visible.map( ( kit ) => (
							<KitCard
								key={ kit.slug }
								kit={ kit }
								isFavorite={ isFavorite( kit.slug, 'kit' ) }
								onOpen={ () => open( kit.slug ) }
								onFavorite={ () =>
									onFavorite( kit.slug, 'kit' )
								}
							/>
						) ) }
					</div>
				</section>
			) }
		</div>
	);
}
