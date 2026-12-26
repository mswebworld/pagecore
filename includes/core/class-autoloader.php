<?php
/**
 * Class autoloader.
 *
 * Maps PageCore\Some_Class to class-some-class.php across a list of
 * registered directories. Modules add their own directories during discovery,
 * which is why the core bootstrap never has to name a module.
 *
 * One flat namespace rather than one per directory. The namespace is here to
 * stop this plugin's class names colliding with another plugin's, and
 * PageCore\ does that on its own; splitting it further would mean a use
 * statement at the top of every file to say what each one already says by
 * sitting where it sits, and a loader that has to agree with the directory
 * layout to work at all.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Filename-convention autoloader for the PageCore namespace.
 */
class Autoloader {

	/**
	 * Directories searched for class files, in registration order.
	 *
	 * @var string[]
	 */
	private static $paths = array();

	/**
	 * Whether the loader has been handed to spl_autoload_register.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register the loader.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$registered ) {
			return;
		}

		spl_autoload_register( array( __CLASS__, 'load' ) );

		self::$registered = true;
	}

	/**
	 * Add a directory to the search list.
	 *
	 * @param string $path      Absolute directory path.
	 * @param bool   $recursive Whether to add every subdirectory too.
	 * @return void
	 */
	public static function add_path( $path, $recursive = false ) {
		$path = untrailingslashit( $path );

		if ( ! $path || ! is_dir( $path ) ) {
			return;
		}

		if ( ! in_array( $path, self::$paths, true ) ) {
			self::$paths[] = $path;
		}

		if ( ! $recursive ) {
			return;
		}

		$children = glob( $path . '/*', GLOB_ONLYDIR );

		if ( ! $children ) {
			return;
		}

		foreach ( $children as $child ) {
			self::add_path( $child, true );
		}
	}

	/**
	 * The namespace every class this plugin defines lives in.
	 */
	const NAMESPACE_PREFIX = 'PageCore\\';

	/**
	 * Resolve and include a class file.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		if ( 0 !== strpos( $class_name, self::NAMESPACE_PREFIX ) ) {
			return;
		}

		$short = substr( $class_name, strlen( self::NAMESPACE_PREFIX ) );

		// Nothing nests below PageCore, so a name that does is not one of
		// ours and is not something to go looking on disk for.
		if ( '' === $short || false !== strpos( $short, '\\' ) ) {
			return;
		}

		$file = 'class-' . str_replace( '_', '-', strtolower( $short ) ) . '.php';

		foreach ( self::$paths as $path ) {
			$candidate = $path . '/' . $file;

			if ( is_readable( $candidate ) ) {
				require_once $candidate;

				return;
			}
		}
	}
}
