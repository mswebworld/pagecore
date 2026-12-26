<?php
/**
 * The hosts this site is willing to fetch from.
 *
 * Everything PageCore downloads — a demo's manifest, its pages, its images,
 * the pattern files behind the editor's library — arrives
 * from somewhere named in a document. Which document matters enormously.
 *
 * demos.json ships with the plugin and lives on the customer's own disk, so an
 * address written there was put there by whoever installed the plugin. An
 * address in a manifest or a pattern index arrived over the
 * network from a machine this site does not control. Letting the second kind
 * decide where the site connects next is the whole of server-side request
 * forgery: one compromised demo host, or one hostile answer on the way to it,
 * and the site is fetching whatever it is pointed at, from inside the
 * customer's network, with the customer's credentials to their own metadata
 * service.
 *
 * So the trust runs one way only. This class answers "may we fetch from this
 * host", and the answer comes from configuration, never from a response. A
 * remote answer can name a host that is already trusted; it can never add one.
 *
 * Only the exact host counts. Listing example.com does not allow
 * demos.example.com: a subdomain can be run by somebody else, so each one
 * has to be written into the configuration itself.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which hosts PageCore may connect to.
 */
class Trusted_Hosts {

	/**
	 * Resolved host list for this request.
	 *
	 * @var string[]|null
	 */
	private static $hosts = null;

	/**
	 * Every host configuration says this site may fetch from.
	 *
	 * @return string[] Lower case host names, no ports.
	 */
	public static function all() {
		if ( null !== self::$hosts ) {
			return self::$hosts;
		}

		/**
		 * Filter the hosts PageCore may fetch from.
		 *
		 * Handlers must return addresses that came from configuration on this
		 * site — demos.json, a site setting, or a constant. A handler that
		 * returns a host it read out of a remote response defeats the point of
		 * this list.
		 *
		 * @param string[] $hosts Host names or URLs.
		 */
		$supplied = (array) apply_filters( 'pagecore_trusted_hosts', array() );

		$hosts = array();

		foreach ( $supplied as $entry ) {
			$host = self::host_of( $entry );

			if ( $host && ! in_array( $host, $hosts, true ) ) {
				$hosts[] = $host;
			}
		}

		self::$hosts = $hosts;

		return self::$hosts;
	}

	/**
	 * Whether a URL points at a host configuration named.
	 *
	 * @param string $url Absolute URL, or a bare host name.
	 * @return bool
	 */
	public static function is_trusted( $url ) {
		$host = self::host_of( $url );

		if ( ! $host ) {
			return false;
		}

		return in_array( $host, self::all(), true );
	}

	/**
	 * The host part of a URL, or a bare host name as given.
	 *
	 * @param string $value URL or host.
	 * @return string Lower case, empty when there is nothing usable.
	 */
	public static function host_of( $value ) {
		$value = strtolower( trim( (string) $value ) );

		// A browser reads "\" in an address as "/" and PHP does not, so the
		// two would name different hosts for the same address.
		if ( '' === $value || false !== strpos( $value, '\\' ) ) {
			return '';
		}

		if ( false !== strpos( $value, '//' ) ) {
			$value = (string) wp_parse_url( $value, PHP_URL_HOST );
		} elseif ( false !== strpos( $value, '/' ) ) {
			$value = (string) wp_parse_url( '//' . $value, PHP_URL_HOST );
		}

		// A port, a trailing dot, or the credentials form user@host.
		$value = preg_replace( '/:\d+$/', '', (string) $value );
		$value = trim( (string) $value, '.' );

		if ( false !== strpos( $value, '@' ) ) {
			return '';
		}

		return preg_match( '/^[a-z0-9._\-\[\]:]+$/', $value ) ? $value : '';
	}
}
