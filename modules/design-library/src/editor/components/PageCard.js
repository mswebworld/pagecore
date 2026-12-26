/**
 * One saved page: its screenshot, which kit it belongs to, and a way in.
 */

import { Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Render one page.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.page       Page from a kit.
 * @param {string}   props.kitName    The kit the page belongs to.
 * @param {boolean}  props.isFavorite Whether it is saved.
 * @param {Function} props.onOpen     Called with the page.
 * @param {Function} props.onFavorite Called with the page.
 * @return {Element} The card.
 */
export default function PageCard( {
	page,
	kitName,
	isFavorite,
	onOpen,
	onFavorite,
} ) {
	return (
		<div className="pagecore-design-library__kit">
			<button
				type="button"
				className="pagecore-design-library__kit-shot"
				style={
					page.thumbnail
						? { backgroundImage: `url( ${ page.thumbnail } )` }
						: undefined
				}
				onClick={ () => onOpen( page ) }
			>
				<span className="screen-reader-text">
					{ sprintf(
						/* translators: %s: page name. */
						__( 'Open the %s page', 'pagecore' ),
						page.title
					) }
				</span>
			</button>

			<div className="pagecore-design-library__kit-foot">
				<div>
					<h3 className="pagecore-design-library__kit-name">
						{ page.title }
					</h3>
					<p className="pagecore-design-library__kit-count">
						{ kitName }
					</p>
				</div>

				<Button
					className="pagecore-design-library__heart"
					icon={ isFavorite ? 'heart' : 'star-empty' }
					isPressed={ isFavorite }
					label={
						isFavorite
							? sprintf(
									/* translators: %s: name of the pattern, page or site being saved. */
									__(
										'Remove %s from favorites',
										'pagecore'
									),
									page.title
								)
							: sprintf(
									/* translators: %s: name of the pattern, page or site being saved. */
									__( 'Add %s to favorites', 'pagecore' ),
									page.title
								)
					}
					onClick={ () => onFavorite( page ) }
				/>
			</div>
		</div>
	);
}
