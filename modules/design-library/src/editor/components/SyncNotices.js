/**
 * What a sync could not reach.
 *
 * The library is fetched once and then held until somebody presses Sync, which
 * is deliberate: a customer's site should not be calling home on a timer. The
 * cost of that is that a failure is quiet. Nothing retries, and what is on
 * screen is whatever last worked, so unless the failure is said out loud
 * somebody browses a stale library believing it is current.
 */

import { Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Render one notice per demo that could not be read.
 *
 * @param {Object} props        Component props.
 * @param {Array}  props.errors Failures from the last sync.
 * @return {Element|null} The notices, or nothing when the last sync was clean.
 */
export default function SyncNotices( { errors } ) {
	if ( ! errors || ! errors.length ) {
		return null;
	}

	return (
		<div className="pagecore-design-library__sync-errors">
			{ errors.map( ( item ) => (
				<Notice
					key={ item.url || item.slug }
					status="warning"
					isDismissible={ false }
				>
					{ sprintf(
						/* translators: 1: demo name, 2: reason it failed. */
						__(
							'%1$s could not be read, so it is missing below or out of date. %2$s',
							'pagecore'
						),
						item.name || item.slug,
						item.message
					) }
				</Notice>
			) ) }
		</div>
	);
}
