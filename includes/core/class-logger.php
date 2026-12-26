<?php
/**
 * Logging.
 *
 * Entries go to the PHP error log, and only when WP_DEBUG_LOG is on. Nothing
 * is stored in the database: a log nobody is shown has no business taking up
 * room there.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Channelled log used by every module.
 */
class Logger {

	/**
	 * Record an entry.
	 *
	 * @param string $message Human readable message. Not escaped here.
	 * @param string $level   One of debug, info, warning, error.
	 * @param array  $context Extra data written after the message.
	 * @param string $channel Channel name, usually the module id.
	 * @return void
	 */
	public static function log( $message, $level = 'info', $context = array(), $channel = 'core' ) {
		if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}

		$level = in_array( $level, array( 'debug', 'info', 'warning', 'error' ), true ) ? $level : 'info';
		$line  = sprintf( '[PageCore][%s][%s] %s', $channel, $level, (string) $message );

		if ( $context ) {
			$line .= ' ' . wp_json_encode( $context );
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( $line );
	}

	/**
	 * Record an informational entry.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @param string $channel Channel.
	 * @return void
	 */
	public static function info( $message, $context = array(), $channel = 'core' ) {
		self::log( $message, 'info', $context, $channel );
	}

	/**
	 * Record a warning.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @param string $channel Channel.
	 * @return void
	 */
	public static function warning( $message, $context = array(), $channel = 'core' ) {
		self::log( $message, 'warning', $context, $channel );
	}

	/**
	 * Record an error.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @param string $channel Channel.
	 * @return void
	 */
	public static function error( $message, $context = array(), $channel = 'core' ) {
		self::log( $message, 'error', $context, $channel );
	}
}
