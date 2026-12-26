/**
 * Work through a list a few items at a time.
 *
 * Syncing reads one demo site per request. Sending them all at once would ask
 * a small host for more PHP workers than it has, and sending them one after
 * another would add every demo's wait to the next, so a few run together.
 */

/**
 * How many requests run at the same time.
 */
const AT_ONCE = 4;

/**
 * Run a task for every item, at most `limit` at a time.
 *
 * A task that fails does not stop the others; each task reports its own
 * failure.
 *
 * @param {Array}    items Items, in the order to start them.
 * @param {Function} task  Called with one item, returns a promise.
 * @param {number}   limit Most tasks running at once.
 * @return {Promise<void>} Settles once every task has.
 */
export async function runLimited( items, task, limit = AT_ONCE ) {
	const queue = [ ...items ];

	const worker = async () => {
		while ( queue.length ) {
			try {
				await task( queue.shift() );
			} catch {
				// Reported by the task itself.
			}
		}
	};

	await Promise.all(
		Array.from( { length: Math.min( limit, queue.length ) }, worker )
	);
}
