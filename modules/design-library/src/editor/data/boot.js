/**
 * The data PHP handed the application.
 *
 * Read through a function rather than at module scope, so a bundle that loads
 * before the inline script cannot capture an undefined window.pageCore.
 */

/**
 * This module's slice of the boot data.
 *
 * @return {Object} Keys: autoOpen.
 */
export function boot() {
	const data = window.pageCore || {};

	return data.designLibrary || {};
}

/**
 * The whole boot payload, for the parts every PageCore application shares.
 *
 * @return {Object} Keys: restUrl, adminUrl, pluginUrl, and more.
 */
export function core() {
	return window.pageCore || {};
}
