/**
 * REST client.
 *
 * WordPress already configures api-fetch with the REST nonce inside wp-admin.
 * The address is PageCore's own (restUrl), in the form WordPress answers under
 * every permalink setting, because an import changes the permalinks while the
 * screen stays open. Errors are normalised to an Error carrying the message the
 * server wrote, because those messages are written to be read by the user.
 */

import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

import { restUrl } from './settings';

/**
 * Perform a request against the plugin namespace.
 *
 * @param {string} path    Route path, beginning with a slash.
 * @param {Object} options api-fetch options.
 * @return {Promise<any>} Parsed response body.
 */
export async function request( path, options = {} ) {
	try {
		return await apiFetch( { url: restUrl + path, ...options } );
	} catch ( error ) {
		const normalised = new Error(
			error && error.message
				? error.message
				: __( 'PageCore could not reach the server.', 'pagecore' )
		);

		// The code as well, so a screen can tell a connection problem, which
		// is worth trying again, from a refusal, which is not. No answer at
		// all is a connection problem too.
		normalised.code = error && error.code ? error.code : 'fetch_error';

		throw normalised;
	}
}

/**
 * Fetch every module and its current state.
 *
 * @return {Promise<{modules: Array}>} Module list.
 */
export function fetchModules() {
	return request( '/modules' );
}

/**
 * Install the PageCore theme if it is missing, then activate it.
 *
 * @return {Promise<Object>} The theme's new state.
 */
export function activateTheme() {
	return request( '/theme', { method: 'POST' } );
}

/**
 * Switch one module on or off.
 *
 * @param {string}  id      Module id.
 * @param {boolean} enabled Desired state.
 * @return {Promise<Object>} Updated module.
 */
export function updateModule( id, enabled ) {
	return request( `/modules/${ id }`, {
		method: 'POST',
		data: { enabled },
	} );
}

/**
 * Change one of a module's own options.
 *
 * @param {string}  id    Module id.
 * @param {string}  key   Option key.
 * @param {boolean} value New value.
 * @return {Promise<Object>} Updated module.
 */
export function updateModuleOption( id, key, value ) {
	return request( `/modules/${ id }/options`, {
		method: 'POST',
		data: { key, value },
	} );
}

/**
 * The demo library as last synced.
 *
 * @return {Promise<Object>} Library.
 */
export function fetchDemos() {
	return request( '/demos' );
}

/**
 * Re-read one demo's manifest from its source site.
 *
 * @param {string} slug Demo slug.
 * @return {Promise<Object>} Keys: demo, error, syncedAt.
 */
export function syncDemo( slug ) {
	return request( '/demos/sync', { method: 'POST', data: { slug } } );
}

/**
 * Run the checks for one demo.
 *
 * @param {string} slug Demo slug.
 * @return {Promise<Object>} Demo and pre-flight report.
 */
export function fetchPreflight( slug ) {
	return request( `/demos/${ slug }/preflight` );
}

/**
 * Begin an import.
 *
 * @param {string} slug      Demo slug.
 * @param {Object} decisions Answers from the decisions step.
 * @return {Promise<Object>} The new run.
 */
export function startImport( slug, decisions ) {
	return request( `/demos/${ slug }/start`, {
		method: 'POST',
		data: decisions,
	} );
}

/**
 * Ask WordPress to make a plugin a demo uses ready: installed from
 * WordPress.org if it is missing, and active.
 *
 * This is WordPress's own plugins endpoint, not one of PageCore's. WordPress
 * does the installing and the activating, with the permissions of the person
 * signed in, exactly as its Plugins screen would.
 *
 * @param {Object}  plugin           Entry from the pre-flight report.
 * @param {string}  plugin.slug      WordPress.org slug.
 * @param {string}  plugin.plugin    Installed plugin's name on the endpoint.
 * @param {boolean} plugin.installed Whether it is already on the site.
 * @return {Promise<Object>} The plugin, as WordPress describes it.
 */
export async function setUpPlugin( plugin ) {
	try {
		if ( plugin.installed && plugin.plugin ) {
			return await apiFetch( {
				path: `/wp/v2/plugins/${ plugin.plugin }`,
				method: 'POST',
				data: { status: 'active' },
			} );
		}

		return await apiFetch( {
			path: '/wp/v2/plugins',
			method: 'POST',
			data: { slug: plugin.slug, status: 'active' },
		} );
	} catch ( error ) {
		throw new Error(
			error && error.message
				? error.message
				: __( 'PageCore could not reach the server.', 'pagecore' )
		);
	}
}

/**
 * Advance a run by one batch.
 *
 * @param {string} id           Run id.
 * @param {number} expectedStep The step number the browser believes is next.
 * @return {Promise<Object>} The run.
 */
export function stepImport( id, expectedStep ) {
	return request( `/demos/run/${ id }/step`, {
		method: 'POST',
		data: { expectedStep },
	} );
}

/**
 * Stop a run, leaving what it imported in place.
 *
 * @param {string} id Run id.
 * @return {Promise<Object>} The run.
 */
export function cancelImport( id ) {
	return request( `/demos/run/${ id }/cancel`, { method: 'POST' } );
}

/**
 * Remove everything a run created.
 *
 * @param {string} id Run id.
 * @return {Promise<Object>} What was removed.
 */
export function undoImport( id ) {
	return request( `/demos/run/${ id }`, { method: 'DELETE' } );
}

/**
 * Remember whether to use PageCore's SVG icons.
 *
 * @param {boolean} use Whether the SVG icons are brought in.
 * @return {Promise<Object>} The SVG state as it now stands.
 */
export function setSvgIcons( use ) {
	return request( '/svg', {
		method: 'POST',
		data: { use },
	} );
}

/**
 * Choose whether deleting the plugin also removes its data.
 *
 * @param {boolean} removeAllData Whether uninstalling removes everything.
 * @return {Promise<Object>} The settings as they now stand.
 */
export function setRemoveAllData( removeAllData ) {
	return request( '/settings', {
		method: 'POST',
		data: { removeAllData },
	} );
}
