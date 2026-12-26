/**
 * Finding a page by what it is, not only by what one site happened to call it.
 *
 * Starter sites name the same page differently: one site's Services page is
 * another's "What We Do", one's Portfolio is another's "Case Studies". Someone
 * searching for "service" wants all of them, so each group below is a set of
 * names for one kind of page, and a search that points at a group matches
 * every page named by any member of it.
 */

/**
 * Names for the same kind of page, lower case.
 */
const GROUPS = [
	[ 'home', 'homepage', 'front page', 'landing' ],
	[ 'about', 'about us', 'who we are', 'our story', 'company', 'studio' ],
	[
		'service',
		'services',
		'what we do',
		'programme',
		'programmes',
		'program',
		'programs',
		'solutions',
		'offerings',
		'capabilities',
		'expertise',
	],
	[
		'project',
		'projects',
		'portfolio',
		'work',
		'our work',
		'case study',
		'case studies',
		'showcase',
		'gallery',
	],
	[ 'contact', 'contact us', 'get in touch', 'enquiry', 'inquiry', 'reach us' ],
	[ 'blog', 'news', 'journal', 'articles', 'insights', 'posts' ],
	[ 'pricing', 'prices', 'plans', 'packages', 'rates' ],
	[ 'faq', 'faqs', 'questions', 'help' ],
];

/**
 * Shorter than this, a term is not taken to mean a kind of page. Two letters
 * such as "wo" would otherwise pull in every portfolio through "work".
 */
const MIN_LENGTH = 3;

/**
 * Whether a title contains a phrase as whole words, so "work" does not match
 * "Networks".
 *
 * @param {string} title  Lower case title.
 * @param {string} phrase Lower case phrase.
 * @return {boolean} True when it does.
 */
function hasPhrase( title, phrase ) {
	const escaped = phrase.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );

	return new RegExp( `(^|[^a-z0-9])${ escaped }($|[^a-z0-9])` ).test(
		title
	);
}

/**
 * Every name a search term stands for: the term itself, plus each group it
 * points at. A term points at a group when it starts one of the group's names
 * ("serv") or contains one ("our services").
 *
 * @param {string} term Search term.
 * @return {Object} Keys: term (normalised), names (group members).
 */
export function expandTerm( term ) {
	const clean = ( term || '' ).trim().toLowerCase().replace( /\s+/g, ' ' );
	const names = new Set();

	if ( clean.length >= MIN_LENGTH ) {
		GROUPS.forEach( ( group ) => {
			const points = group.some(
				( name ) => name.startsWith( clean ) || hasPhrase( clean, name )
			);

			if ( points ) {
				group.forEach( ( name ) => names.add( name ) );
			}
		} );
	}

	return { term: clean, names: [ ...names ] };
}

/**
 * Whether a page title answers a search.
 *
 * @param {string} title    Page title.
 * @param {Object} expanded What expandTerm() returned.
 * @return {boolean} True when it does.
 */
export function titleMatches( title, expanded ) {
	const lower = ( title || '' ).toLowerCase();

	if ( ! expanded.term ) {
		return true;
	}

	if ( lower.includes( expanded.term ) ) {
		return true;
	}

	return expanded.names.some( ( name ) => hasPhrase( lower, name ) );
}
