/**
 * What a panel shows when it has nothing to show.
 */

/**
 * Render the message.
 *
 * @param {Object} props             Component props.
 * @param {string} props.title       Short heading.
 * @param {string} props.description A sentence saying what would fill the space.
 * @return {Element} The message.
 */
export default function EmptyState( { title, description } ) {
	return (
		<div className="pagecore-design-library__empty">
			<h3>{ title }</h3>
			<p>{ description }</p>
		</div>
	);
}
