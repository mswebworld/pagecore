/**
 * The Patterns tab: categories on the left, a masonry of live previews right,
 * filled a row at a time as it is scrolled.
 */

import { Spinner } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import Sidebar from './Sidebar';
import BusyOverlay from '../components/BusyOverlay';
import EmptyState from '../components/EmptyState';
import Masonry from '../components/Masonry';
import PatternCard from '../components/PatternCard';
import { useSvgChoice } from '../components/SvgChoice';
import { InsertCancelled, insertPattern } from '../data/insert';
import { usePatterns } from '../data/patterns';

/**
 * Render the tab.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.library    The synced library.
 * @param {boolean}  props.isLoading  Whether the library is still arriving.
 * @param {Function} props.onInserted Called once something has been inserted.
 * @param {Function} props.onFailed   Called with a message when it could not be.
 * @param {Function} props.isFavorite Asked whether one pattern is saved.
 * @param {Function} props.onFavorite Called with a pattern to save or unsave.
 * @return {Element} The tab.
 */
export default function PatternsTab( {
	library,
	isLoading,
	onInserted,
	onFailed,
	isFavorite,
	onFavorite,
} ) {
	const [ search, setSearch ] = useState( '' );
	const [ category, setCategory ] = useState( 'all' );
	const [ scheme, setScheme ] = useState( 'default' );
	const [ inserting, setInserting ] = useState( null );
	const [ insertingTitle, setInsertingTitle ] = useState( '' );
	const [ svgQuestion, askSvg ] = useSvgChoice();

	const categories = useMemo( () => library?.categories || [], [ library ] );

	// Only the chosen category's markup is fetched, and "all" walks the
	// categories in turn rather than asking for everything at once.
	const { patterns, isLoading: isFetching } = usePatterns(
		categories,
		category
	);

	const sidebarCategories = useMemo(
		() => [
			{
				slug: 'all',
				name: __( 'All', 'pagecore' ),
				count: categories.reduce(
					( total, item ) => total + ( item.count || 0 ),
					0
				),
			},
			...categories,
		],
		[ categories ]
	);

	const visible = useMemo( () => {
		const term = search.trim().toLowerCase();

		if ( ! term ) {
			return patterns;
		}

		// Keywords are searched alongside the title, so a pattern can be found
		// by what it is for rather than only by what it was named.
		return patterns.filter(
			( pattern ) =>
				pattern.title.toLowerCase().includes( term ) ||
				( pattern.keywords || [] ).some( ( keyword ) =>
					keyword.toLowerCase().includes( term )
				)
		);
	}, [ patterns, search ] );

	const onInsert = async ( pattern ) => {
		setInserting( pattern.id );
		setInsertingTitle( pattern.title );

		try {
			const result = await insertPattern(
				pattern.content,
				scheme,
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

	return (
		<div className="pagecore-design-library__split">
			{ busy }
			<Sidebar
				search={ search }
				onSearch={ setSearch }
				categories={ sidebarCategories }
				selected={ category }
				onSelect={ setCategory }
				scheme={ scheme }
				onScheme={ setScheme }
				palette={ library?.palette }
			/>

			<div className="pagecore-design-library__panel">
				{ ( isLoading || isFetching ) && (
					<div className="pagecore-design-library__loading">
						<Spinner />
					</div>
				) }

				{ ! isLoading && ! isFetching && ! patterns.length && (
					<EmptyState
						title={ __( 'No patterns yet', 'pagecore' ) }
						description={ __(
							'No patterns have been published yet. Press refresh once the pattern library has something in it.',
							'pagecore'
						) }
					/>
				) }

				{ ! isLoading &&
					! isFetching &&
					!! patterns.length &&
					! visible.length && (
						<EmptyState
							title={ __( 'Nothing matches', 'pagecore' ) }
							description={ __(
								'No pattern in this category matches what you searched for.',
								'pagecore'
							) }
						/>
					) }

				{ !! visible.length && (
					<Masonry
						items={ visible }
						getKey={ ( pattern ) => pattern.id }
						resetKey={ `${ category }|${ search.trim() }` }
						renderItem={ ( pattern ) => (
							<PatternCard
								pattern={ pattern }
								scheme={ scheme }
								isFavorite={ isFavorite( pattern.id ) }
								isInserting={ inserting === pattern.id }
								onInsert={ onInsert }
								onFavorite={ onFavorite }
							/>
						) }
					/>
				) }
			</div>
		</div>
	);
}
