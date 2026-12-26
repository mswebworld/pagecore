/**
 * Boot data handed to every PageCore application by PageCore\Assets.
 */

const settings = window.pageCore || {};

export default settings;

export const {
	restUrl = '',
	theme = { state: 'active', canFix: false, name: '' },
} = settings;
