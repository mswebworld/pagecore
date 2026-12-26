/**
 * The Patterns tab's left hand column: search, categories, then the colour
 * scheme the patterns are shown and inserted in.
 */

import { SearchControl, Tooltip } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { boot } from '../data/boot';
import { SCHEMES } from '../data/schemes';

/**
 * Render the sidebar.
 *
 * @param {Object}   props            Component props.
 * @param {string}   props.search     Current search term.
 * @param {Function} props.onSearch   Called with a new search term.
 * @param {Object[]} props.categories Categories, each with name, slug and count.
 * @param {string}   props.selected   Slug of the chosen category.
 * @param {Function} props.onSelect   Called with a category slug.
 * @param {string}   props.scheme     Slug of the chosen colour scheme.
 * @param {Function} props.onScheme   Called with a scheme slug.
 * @param {Object}   props.palette    Preview palette, slug => colour.
 * @return {Element} The sidebar.
 */
export default function Sidebar( {
	search,
	onSearch,
	categories,
	selected,
	onSelect,
	scheme,
	onScheme,
	palette,
} ) {
	const enabled = !! boot().themeActive;

	return (
		<div className="pagecore-design-library__sidebar">
			<SearchControl
				value={ search }
				onChange={ onSearch }
				placeholder={ __( 'Search…', 'pagecore' ) }
				label={ __( 'Search patterns', 'pagecore' ) }
				__nextHasNoMarginBottom
			/>

			<ul className="pagecore-design-library__categories">
				{ categories.map( ( category ) => (
					<li key={ category.slug }>
						<button
							type="button"
							className={
								'pagecore-design-library__category' +
								( selected === category.slug
									? ' is-active'
									: '' )
							}
							aria-current={
								selected === category.slug ? 'true' : undefined
							}
							onClick={ () => onSelect( category.slug ) }
						>
							<span className="pagecore-design-library__category-name">
								{ category.name }
							</span>
							{ category.count > 0 && (
								<span className="pagecore-design-library__category-count">
									{ category.count }
								</span>
							) }
						</button>
					</li>
				) ) }
			</ul>

			<div
				className="pagecore-design-library__schemes"
				role="group"
				aria-labelledby="pagecore-design-library-schemes-label"
			>
				<span
					id="pagecore-design-library-schemes-label"
					className="pagecore-design-library__schemes-label"
				>
					{ __( 'Styles:', 'pagecore' ) }
				</span>

				{ SCHEMES.map( ( { slug, label, swatch } ) => (
					<Tooltip key={ slug } text={ label }>
						<button
							type="button"
							className={
								'pagecore-design-library__scheme' +
								( enabled && scheme === slug
									? ' is-active'
									: '' )
							}
							aria-label={ label }
							aria-pressed={ enabled && scheme === slug }
							// aria-disabled rather than disabled, so the
							// tooltip still says why on hover.
							aria-disabled={ ! enabled || undefined }
							onClick={ () => enabled && onScheme( slug ) }
						>
							<span
								className="pagecore-design-library__scheme-swatch"
								style={
									palette?.[ swatch ]
										? { backgroundColor: palette[ swatch ] }
										: undefined
								}
							/>
						</button>
					</Tooltip>
				) ) }
			</div>
		</div>
	);
}
