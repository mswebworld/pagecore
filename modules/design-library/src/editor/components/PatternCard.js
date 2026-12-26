/**
 * One pattern in the grid: a live preview, with Insert and a heart on hover.
 *
 * A pro pattern carries a badge. Without PageCore Pro it is still shown, so
 * somebody can see what they would get, but Insert becomes a link to upgrade.
 */

import { Button } from '@wordpress/components';
import { __, _x, sprintf } from '@wordpress/i18n';

import LazyPreview from './LazyPreview';
import { boot } from '../data/boot';

/**
 * Render one pattern.
 *
 * @param {Object}   props             Component props.
 * @param {Object}   props.pattern     Pattern from the library.
 * @param {string}   props.scheme      Colour scheme slug.
 * @param {boolean}  props.isFavorite  Whether it is already saved.
 * @param {boolean}  props.isInserting Whether this pattern is being inserted.
 * @param {Function} props.onInsert    Called with the pattern.
 * @param {Function} props.onFavorite  Called with the pattern.
 * @return {Element} The card.
 */
export default function PatternCard( {
	pattern,
	scheme,
	isFavorite,
	isInserting,
	onInsert,
	onFavorite,
} ) {
	const isPro = 'pro' === pattern.tier;
	const { hasPro, upgradeUrl } = boot();
	const isLocked = isPro && ! hasPro;

	return (
		<div className="pagecore-design-library__card">
			<div className="pagecore-design-library__card-preview">
				{ pattern.content ? (
					<LazyPreview content={ pattern.content } scheme={ scheme } />
				) : (
					// A pro pattern on a site without PageCore Pro arrives
					// with no markup, only a screenshot of it.
					<img
						className="pagecore-design-library__card-thumbnail"
						src={ pattern.thumbnail }
						alt=""
						loading="lazy"
						decoding="async"
					/>
				) }
			</div>

			{ isPro && (
				<span
					className="pagecore-design-library__pro"
					title={ __( 'Included with PageCore Pro', 'pagecore' ) }
				>
					{ _x( 'PRO', 'premium pattern marker', 'pagecore' ) }
				</span>
			) }

			{ /*
			 * The dock: a dark bar that floats up over the foot of the
			 * preview. Dark rather than a white fade so it reads the same on
			 * light and dark patterns alike, and it names the pattern, since
			 * the preview alone does not.
			 */ }
			<div className="pagecore-design-library__card-actions">
				<span className="pagecore-design-library__card-title">
					{ pattern.title }
				</span>

				<Button
					className="pagecore-design-library__heart"
					icon="heart"
					isPressed={ isFavorite }
					label={
						isFavorite
							? sprintf(
									/* translators: %s: name of the pattern, page or site being saved. */
									__(
										'Remove %s from favorites',
										'pagecore'
									),
									pattern.title
								)
							: sprintf(
									/* translators: %s: name of the pattern, page or site being saved. */
									__( 'Add %s to favorites', 'pagecore' ),
									pattern.title
								)
					}
					onClick={ () => onFavorite( pattern ) }
				/>

				{ isLocked ? (
					<Button
						className="pagecore-design-library__insert is-upgrade"
						variant="primary"
						icon="lock"
						href={ upgradeUrl }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __( 'Upgrade to Pro', 'pagecore' ) }
					</Button>
				) : (
					<Button
						className="pagecore-design-library__insert"
						variant="primary"
						icon="plus"
						isBusy={ isInserting }
						disabled={ isInserting }
						onClick={ () => onInsert( pattern ) }
					>
						{ __( 'Insert', 'pagecore' ) }
					</Button>
				) }
			</div>
		</div>
	);
}
