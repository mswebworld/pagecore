/**
 * The lightbox: a top bar of tabs, and a tab's panel.
 */

import { Button, Spinner } from '@wordpress/components';
import {
	createPortal,
	useCallback,
	useEffect,
	useState,
} from '@wordpress/element';
import { dispatch } from '@wordpress/data';
import {
	useConstrainedTabbing,
	useFocusOnMount,
	useFocusReturn,
	useMergeRefs,
} from '@wordpress/compose';
import { store as noticesStore } from '@wordpress/notices';
import { __, sprintf, _n } from '@wordpress/i18n';

import SyncNotices from './components/SyncNotices';
import ThemeNotice from './components/ThemeNotice';
import { core } from './data/boot';
import PatternsTab from './tabs/PatternsTab';
import KitsTab from './tabs/KitsTab';
import FavoritesTab from './tabs/FavoritesTab';
import { useLibrary } from './data/library';
import { useFavorites } from './data/favorites';
import { PreviewStylesProvider } from './data/preview-styles';

const TABS = [
	{ name: 'patterns', title: __( 'Patterns', 'pagecore' ) },
	{ name: 'kits', title: __( 'Site Kits', 'pagecore' ) },
	{ name: 'favorites', title: __( 'Favorites', 'pagecore' ) },
];

/**
 * Render the library.
 *
 * @param {Object}   props         Component props.
 * @param {Function} props.onClose Called when the lightbox should go away.
 * @return {Element} The lightbox.
 */
export default function LibraryModal( { onClose } ) {
	const [ tab, setTab ] = useState( 'patterns' );

	const { library, isLoading, isSyncing, isPreparing, sync } = useLibrary();

	/*
	 * The lightbox says aria-modal, which promises that nothing outside it
	 * exists while it is open. These keep that promise: focus moves into the
	 * dialog when it opens, Tab cycles within it instead of walking out into
	 * the editor hidden underneath, and focus returns to the button that
	 * opened it on close.
	 */
	const dialogRef = useMergeRefs( [
		useConstrainedTabbing(),
		useFocusOnMount( 'firstElement' ),
		useFocusReturn(),
	] );
	const { favorites, isFavorite, toggle } = useFavorites();

	// Escape closes, which is what a lightbox is expected to do and what the
	// editor's own modals do.
	useEffect( () => {
		const onKeyDown = ( event ) => {
			if ( 'Escape' === event.key ) {
				onClose();
			}
		};

		document.addEventListener( 'keydown', onKeyDown );

		return () => document.removeEventListener( 'keydown', onKeyDown );
	}, [ onClose ] );

	// The page behind the lightbox must not scroll while it is covered.
	useEffect( () => {
		const previous = document.body.style.overflow;
		document.body.style.overflow = 'hidden';

		return () => {
			document.body.style.overflow = previous;
		};
	}, [] );

	/*
	 * Inserting happens behind the lightbox, so closing it is the only sign
	 * anything happened. The notice says what landed, and how many images came
	 * with it, since copying those in is the slow part, and how many icons and
	 * images are placeholders waiting to be replaced.
	 */
	const onInserted = useCallback(
		(
			title,
			{
				imported = 0,
				placeholders = 0,
				failed = 0,
				formPlugins = [],
			} = {}
		) => {
			let message = imported
				? sprintf(
						/* translators: 1: pattern or page name. 2: number of images. */
						_n(
							'%1$s inserted, with %2$d image copied to your media library.',
							'%1$s inserted, with %2$d images copied to your media library.',
							imported,
							'pagecore'
						),
						title,
						imported
					)
				: sprintf(
						/* translators: %s: pattern or page name. */
						__( '%s inserted.', 'pagecore' ),
						title
					);

			if ( placeholders ) {
				message +=
					' ' +
					sprintf(
						/* translators: %d: number of icons. */
						_n(
							'%d SVG icon is shown as a placeholder for you to replace.',
							'%d SVG icons are shown as a placeholder for you to replace.',
							placeholders,
							'pagecore'
						),
						placeholders
					);
			}

			dispatch( noticesStore ).createSuccessNotice( message, {
				type: 'snackbar',
			} );

			// An image whose copy failed shows the placeholder image. This
			// one stays until it is dismissed, so it is not missed.
			if ( failed ) {
				dispatch( noticesStore ).createWarningNotice(
					sprintf(
						/* translators: %d: number of images. */
						_n(
							'%d image could not be copied to your media library, so a placeholder image is shown in its place. Replace it with an image of your own.',
							'%d images could not be copied to your media library, so a placeholder image is shown in their place. Replace them with images of your own.',
							failed,
							'pagecore'
						),
						failed
					),
					{ id: 'pagecore-images-failed', isDismissible: true }
				);
			}

			// The page has a form block whose plugin is not active here. The
			// block is kept where the form belongs, so say what makes it
			// work. This one stays until it is dismissed.
			if ( formPlugins.length ) {
				dispatch( noticesStore ).createWarningNotice(
					sprintf(
						/* translators: 1: plugin name, such as WPForms Lite. */
						__(
							'This page has a contact form block that needs %1$s. Install and activate %1$s, then choose your form in that block. Until then the block shows as unsupported and visitors see nothing in its place.',
							'pagecore'
						),
						formPlugins.join( ', ' )
					),
					{ id: 'pagecore-form-plugin-needed', isDismissible: true }
				);
			}

			onClose();
		},
		[ onClose ]
	);

	/*
	 * A failed insert used to stop the spinner and say nothing, which reads as
	 * the button being broken. The notice outlives the lightbox closing.
	 */
	const onFailed = useCallback( ( message ) => {
		dispatch( noticesStore ).createErrorNotice( message, {
			type: 'snackbar',
		} );
	}, [] );

	/*
	 * The button this modal belongs to lives in the editor header, which is its
	 * own stacking context. Rendered in place the lightbox is trapped inside it
	 * and slides under the sidebar and the admin bar however high its z-index
	 * goes, so it is put on the body instead.
	 */
	return createPortal(
		<div
			className="pagecore-design-library__backdrop"
			// Clicking the dimmed area closes. Keyboard users have Escape,
			// handled above, so the backdrop itself is decorative.
			role="presentation"
			onMouseDown={ ( event ) => {
				if ( event.target === event.currentTarget ) {
					onClose();
				}
			} }
		>
			<div
				ref={ dialogRef }
				className="pagecore-design-library"
				role="dialog"
				aria-modal="true"
				aria-label={ __( 'PageCore Library', 'pagecore' ) }
			>
				<header className="pagecore-design-library__bar">
					<div className="pagecore-design-library__brand">
						<img
							className="pagecore-design-library__brand-mark"
							src={ `${ core().pluginUrl || '' }images/pagecore-symbol.png` }
							alt=""
							width="28"
							height="28"
						/>
						<span>{ __( 'PageCore Library', 'pagecore' ) }</span>
					</div>

					<nav
						className="pagecore-design-library__tabs"
						aria-label={ __(
							'PageCore Library sections',
							'pagecore'
						) }
					>
						{ TABS.map( ( { name, title } ) => (
							<button
								key={ name }
								type="button"
								className={
									'pagecore-design-library__tab' +
									( tab === name ? ' is-active' : '' )
								}
								aria-current={
									tab === name ? 'page' : undefined
								}
								onClick={ () => setTab( name ) }
							>
								{ title }
							</button>
						) ) }
					</nav>

					<div className="pagecore-design-library__bar-actions">
						{ isSyncing && <Spinner /> }
						<Button
							icon="update"
							label={ __( 'Refresh the library', 'pagecore' ) }
							disabled={ isSyncing }
							onClick={ sync }
						/>
						<Button
							icon="no-alt"
							label={ __( 'Close', 'pagecore' ) }
							onClick={ onClose }
						/>
					</div>
				</header>

				<ThemeNotice />
				<SyncNotices errors={ library?.errors } />

				<PreviewStylesProvider value={ library?.previewStyles || '' }>
					<div className="pagecore-design-library__body">
						{ 'patterns' === tab && (
							<PatternsTab
								library={ library }
								isLoading={ isLoading || isPreparing }
								onInserted={ onInserted }
								onFailed={ onFailed }
								isFavorite={ ( id ) =>
									isFavorite( id, 'pattern' )
								}
								onFavorite={ ( pattern ) =>
									toggle( pattern.id, 'pattern' )
								}
							/>
						) }
						{ 'kits' === tab && (
							<KitsTab
								library={ library }
								isLoading={ isLoading || isSyncing }
								onInserted={ onInserted }
								onFailed={ onFailed }
								isFavorite={ isFavorite }
								onFavorite={ toggle }
							/>
						) }
						{ 'favorites' === tab && (
							<FavoritesTab
								library={ library }
								favorites={ favorites }
								isLoading={ isLoading || isSyncing }
								onInserted={ onInserted }
								onFailed={ onFailed }
								isFavorite={ isFavorite }
								onFavorite={ toggle }
							/>
						) }
					</div>
				</PreviewStylesProvider>
			</div>
		</div>,
		document.body
	);
}
