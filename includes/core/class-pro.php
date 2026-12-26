<?php
/**
 * PageCore Pro, as the free plugin sees it.
 *
 * Two questions, answered in one place so every screen gives the same answer:
 *
 *   is_active()  Is PageCore Pro installed, with a licence it accepts? Then
 *                pro styles, patterns and kits are simply available.
 *   showcase()   Should the free plugin show what Pro would add - PRO badges,
 *                locked cards, Upgrade buttons - to a site without it?
 *
 * showcase() is off. PageCore Pro is not on sale yet, and a free plugin must
 * not advertise something that cannot be bought, so until it is, a free site
 * sees no pro items and no upgrade prompts at all - only what it can use. The
 * release that launches Pro turns this on with one line, and every place that
 * shows or hides a pro item already asks here.
 *
 * PageCore Pro plugs in through these filters and nothing else:
 *
 *   pagecore_has_pro                         Pro decides whether it is active,
 *                                            e.g. from its licence.
 *   pagecore_upgrade_url                     Where Upgrade buttons go.
 *   pagecore_style_sources                   Add pro styles.
 *   pagecore_design_library_pattern_sources  Add pro pattern markup.
 *   pagecore_register_modules                Add screens, such as its licence page.
 *
 * Names reserved for PageCore Pro, never used by the free plugin: options
 * starting pagecore_pro_, the REST namespace pagecore-pro/v1, the screen slug
 * pagecore-license and the text domain pagecore-pro.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Whether PageCore Pro is here, and whether to mention it.
 */
class Pro {

	/**
	 * Is PageCore Pro installed and willing to run?
	 *
	 * PageCore Pro answers through pagecore_has_pro, so it can tie the answer
	 * to its licence. Present at all is the default.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filter whether PageCore Pro is active on this site.
		 *
		 * @param bool $active True when PageCore Pro is loaded.
		 */
		return (bool) apply_filters( 'pagecore_has_pro', defined( 'PAGECORE_PRO_VERSION' ) );
	}

	/**
	 * Should a site without Pro be shown what Pro would add?
	 *
	 * Off until PageCore Pro is on sale. See the file header.
	 *
	 * @return bool
	 */
	public static function showcase() {
		return false;
	}

	/**
	 * Whether a pro item should be offered at all on this site.
	 *
	 * Unlocked when Pro is active, shown locked when the showcase is on, and
	 * not shown otherwise.
	 *
	 * @return bool
	 */
	public static function show_pro_items() {
		return self::is_active() || self::showcase();
	}

	/**
	 * Where every Upgrade button goes.
	 *
	 * This plugin names no address of its own; PageCore Pro supplies one
	 * through the filter.
	 *
	 * @return string Empty when nothing has supplied one.
	 */
	public static function upgrade_url() {
		/**
		 * Filter the PageCore Pro page every Upgrade button links to.
		 *
		 * @param string $url Upgrade URL.
		 */
		return esc_url_raw( (string) apply_filters( 'pagecore_upgrade_url', '' ) );
	}
}
