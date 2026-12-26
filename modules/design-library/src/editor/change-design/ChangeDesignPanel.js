/**
 * "Change design": the other designs of a section's type, in the section's
 * Styles tab, closed until opened (like Absolute Position).
 *
 * Not ticked, a click changes the section in place; ticked "Add below", the
 * design goes in under it. Either way WordPress's message offers Undo, and the
 * tick is remembered per person in WordPress's own preferences.
 */

import { BlockPreview, InspectorControls } from '@wordpress/block-editor';
import { parse } from '@wordpress/blocks';
import { CheckboxControl, PanelBody, Spinner } from '@wordpress/components';
import { useRefEffect } from '@wordpress/compose';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { displayShortcut } from '@wordpress/keycodes';
import { store as noticesStore } from '@wordpress/notices';
import { store as preferencesStore } from '@wordpress/preferences';

import { usePatterns } from '../data/patterns';
import { changeDesign, InsertCancelled } from '../data/insert';
import { useSvgChoice } from '../components/SvgChoice';
import { getDesign } from './labels';

const SCOPE = 'pagecore';
const KEY = 'changeDesignAddBelow';

/*
 * The two sections of a change that swapped the block (photo banner ↔ normal
 * box). WordPress rebuilds the sidebar for them, so Change design opens again
 * and scrolls back into view, also after Undo. Others start closed.
 */
let keepOpen = [];

/**
 * The panel.
 *
 * @param {Object} props            Props.
 * @param {string} props.clientId   The section.
 * @param {string} props.type       Its type, as a library category slug.
 * @param {Object} props.attributes Its attributes.
 * @return {Element} The panel.
 */
export default function ChangeDesignPanel( { clientId, type, attributes } ) {
	const [ open, setOpen ] = useState( () => keepOpen.includes( clientId ) );
	const addBelow = useSelect(
		( select ) => !! select( preferencesStore ).get( SCOPE, KEY ),
		[]
	);
	const { set } = useDispatch( preferencesStore );

	// Back into view in the rebuilt sidebar. Its designs load after it appears,
	// so it is tried again as it grows, until it is at the top of the sidebar or
	// fills half of it, or the person scrolls or clicks there themselves.
	const bringBack = useRefEffect(
		( node ) => {
			if ( ! keepOpen.includes( clientId ) ) {
				keepOpen = [];
				return;
			}
			const view = node.ownerDocument.defaultView;
			let area = node.parentElement;
			while (
				area &&
				! /auto|scroll/.test( view.getComputedStyle( area ).overflowY )
			) {
				area = area.parentElement;
			}
			if ( ! area ) {
				return;
			}
			const observer = new view.ResizeObserver( () => {
				const panel = node.getBoundingClientRect();
				const box = area.getBoundingClientRect();
				const shown =
					Math.min( panel.bottom, box.bottom ) -
					Math.max( panel.top, box.top );
				if ( panel.top <= box.top + 1 || shown >= box.height / 2 ) {
					stop();
				} else {
					node.scrollIntoView( { block: 'start' } );
				}
			} );
			const stop = () => {
				observer.disconnect();
				area.removeEventListener( 'wheel', stop );
				area.removeEventListener( 'pointerdown', stop );
			};
			area.addEventListener( 'wheel', stop );
			area.addEventListener( 'pointerdown', stop );
			observer.observe( node );

			return stop;
		},
		[ clientId ]
	);

	return (
		<InspectorControls group="styles">
			<PanelBody
				ref={ bringBack }
				title={ __( 'Change design', 'pagecore' ) }
				opened={ open }
				onToggle={ () => setOpen( ! open ) }
			>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __( 'Add below (keep this section)', 'pagecore' ) }
					checked={ addBelow }
					onChange={ ( value ) => set( SCOPE, KEY, value ) }
				/>
				{ /* Other plugins may add an option here (PageCore Pro: keep my text). */ }
				{ applyFilters(
					'pagecore.changeDesign.note',
					<p className="pagecore-change-design__note">
						{ sprintf(
							/* translators: %s: the undo keyboard shortcut, Ctrl+Z or ⌘Z. */
							__(
								'Changing the design brings its sample text. Press %s to undo.',
								'pagecore'
							),
							displayShortcut.primary( 'z' )
						) }
					</p>
				) }
				{ /* Only drawn while open, so the designs are fetched when asked for. */ }
				<Designs
					clientId={ clientId }
					type={ type }
					current={ getDesign( attributes ) }
					addBelow={ addBelow }
				/>
			</PanelBody>
		</InspectorControls>
	);
}

/**
 * The designs of the type, the current one marked.
 *
 * @param {Object}  props          Props.
 * @param {string}  props.clientId The section.
 * @param {string}  props.type     Its type.
 * @param {string}  props.current  The design it is, if it is one.
 * @param {boolean} props.addBelow Whether a click adds below.
 * @return {Element} The list.
 */
function Designs( { clientId, type, current, addBelow } ) {
	const registry = useRegistry();
	const [ svgQuestion, askSvg ] = useSvgChoice();
	const { createErrorNotice } = useDispatch( noticesStore );
	const categories = useMemo( () => [ { slug: type } ], [ type ] );
	const { patterns, isLoading } = usePatterns( categories, type );
	// The design being brought in: its thumbnail shows WordPress's spinner,
	// and no other click starts a second change meanwhile.
	const [ busy, setBusy ] = useState( '' );

	// Pro designs stay out until PageCore Pro is live.
	const designs = useMemo(
		() =>
			patterns
				.filter(
					( pattern ) => 'pro' !== pattern.tier && pattern.content
				)
				.map( ( pattern ) => ( {
					...pattern,
					blocks: parse( pattern.content ),
				} ) ),
		[ patterns ]
	);

	if ( isLoading && ! designs.length ) {
		return <Spinner />;
	}

	if ( ! designs.length ) {
		return (
			<p>{ __( 'No other designs of this type yet.', 'pagecore' ) }</p>
		);
	}

	const use = async ( design ) => {
		if ( busy ) {
			return;
		}
		setBusy( design.id );
		try {
			await changeDesign( registry, clientId, design, {
				addBelow,
				askSvg,
				onSwap: ( id ) => {
					keepOpen = [ clientId, id ];
				},
			} );
		} catch ( failure ) {
			if ( ! ( failure instanceof InsertCancelled ) ) {
				createErrorNotice(
					__(
						'The design could not be changed. Please try again.',
						'pagecore'
					),
					{ type: 'snackbar' }
				);
			}
		} finally {
			setBusy( '' );
		}
	};

	return (
		<>
			{ svgQuestion }
			{ designs.map( ( design ) => {
				const isCurrent = design.id === current;
				// Changing to the current design would only bring back its
				// sample text; adding it below is fine.
				const disabled = ( isCurrent && ! addBelow ) || !! busy;
				const isBusy = busy === design.id;

				return (
					<div
						key={ design.id }
						role="button"
						tabIndex={ disabled ? -1 : 0 }
						aria-disabled={ disabled }
						aria-busy={ isBusy }
						className={
							'pagecore-change-design__item' +
							( isCurrent ? ' is-current' : '' ) +
							( isBusy ? ' is-busy' : '' )
						}
						onClick={ () => ! disabled && use( design ) }
						onKeyDown={ ( event ) => {
							if (
								! disabled &&
								( 'Enter' === event.key || ' ' === event.key )
							) {
								event.preventDefault();
								use( design );
							}
						} }
					>
						<BlockPreview
							blocks={ design.blocks }
							viewportWidth={ 1200 }
						/>
						{ isBusy && <Spinner /> }
						<span className="pagecore-change-design__label">
							{ isCurrent
								? sprintf(
										/* translators: %s: design name. */
										__( '%s · current', 'pagecore' ),
										design.title
									)
								: design.title }
						</span>
					</div>
				);
			} ) }
		</>
	);
}
