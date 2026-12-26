/**
 * One kit in the grid: its home page shot, its name, and how many pages it has.
 */

import { Button } from '@wordpress/components';
import { __, _x, sprintf, _n } from '@wordpress/i18n';

/**
 * Render one kit.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.kit        Kit from the library.
 * @param {boolean}  props.isFavorite Whether it is already saved.
 * @param {Function} props.onOpen     Called with the kit.
 * @param {Function} props.onFavorite Called with the kit.
 * @return {Element} The card.
 */
export default function KitCard( { kit, isFavorite, onOpen, onFavorite } ) {
	const count = kit.pages.length;

	return (
		<div className="pagecore-design-library__kit">
			{ 'pro' === kit.tier && (
				<span
					className="pagecore-design-library__pro"
					title={ __( 'Included with PageCore Pro', 'pagecore' ) }
				>
					{ _x( 'PRO', 'premium kit marker', 'pagecore' ) }
				</span>
			) }

			<button
				type="button"
				className="pagecore-design-library__kit-shot"
				style={
					kit.thumbnail
						? { backgroundImage: `url( ${ kit.thumbnail } )` }
						: undefined
				}
				onClick={ () => onOpen( kit ) }
			>
				<span className="screen-reader-text">
					{ sprintf(
						/* translators: %s: kit name. */
						__( 'Open the %s kit', 'pagecore' ),
						kit.name
					) }
				</span>
			</button>

			<div className="pagecore-design-library__kit-foot">
				<div>
					<h3 className="pagecore-design-library__kit-name">
						{ kit.name }
					</h3>
					<p className="pagecore-design-library__kit-count">
						{ sprintf(
							/* translators: %d: number of pages. */
							_n(
								'%d Template',
								'%d Templates',
								count,
								'pagecore'
							),
							count
						) }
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
									kit.name
								)
							: sprintf(
									/* translators: %s: name of the pattern, page or site being saved. */
									__( 'Add %s to favorites', 'pagecore' ),
									kit.name
								)
					}
					onClick={ () => onFavorite( kit ) }
				/>
			</div>
		</div>
	);
}
