<?php
/**
 * Bringing PageCore's own SVG icons in.
 *
 * WordPress blocks SVG uploads because an SVG can carry script. PageCore
 * never changes that rule for the site. What it does is narrower: while it is
 * copying one of its own icons in, from a starter site or a design, the SVG
 * type is let through for that one piece of work, for an administrator, and
 * the file is sanitized before it is stored. When the work ends the site
 * accepts exactly what it accepted before.
 *
 * Whether to bring the icons in at all is the customer's choice, asked once
 * and remembered: yes, or no, in which case a PNG or a placeholder icon is
 * used. A site that already accepts SVG uploads some other way is not asked.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the customer's choice, and lets PageCore's own SVGs in, sanitized.
 */
class Svg_Support {

	/**
	 * The module whose settings hold the choice.
	 */
	const OWNER = 'demos';

	/**
	 * Setting holding the choice: 'yes', 'no', or empty when never asked.
	 */
	const SETTING = 'svg_icons';

	/**
	 * Whether the filters are currently attached.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Whether this site already accepts SVG uploads from the current user.
	 *
	 * Another plugin, or the site's own configuration, allows them. PageCore
	 * has no say in that and does not need to ask anything.
	 *
	 * @return bool
	 */
	public static function site_allows() {
		$mimes = get_allowed_mime_types();

		return ! empty( $mimes['svg'] );
	}

	/**
	 * What the customer chose about PageCore's SVG icons.
	 *
	 * @return string 'yes', 'no', or empty when they have not been asked.
	 */
	public static function choice() {
		$module = pagecore()->modules()->get( self::OWNER );
		$choice = $module ? (string) $module->get_setting( self::SETTING, '' ) : '';

		return in_array( $choice, array( 'yes', 'no' ), true ) ? $choice : '';
	}

	/**
	 * Remember the customer's choice.
	 *
	 * @param bool $use Whether to bring the SVG icons in.
	 * @return bool False when the module holding the setting is missing.
	 */
	public static function set_choice( $use ) {
		$module = pagecore()->modules()->get( self::OWNER );

		if ( ! $module ) {
			return false;
		}

		$module->set_setting( self::SETTING, $use ? 'yes' : 'no' );

		return true;
	}

	/**
	 * Whether PageCore should bring its SVG icons in right now.
	 *
	 * @return bool
	 */
	public static function wanted() {
		return Svg_Sanitizer::can_clean() && ( self::site_allows() || 'yes' === self::choice() );
	}

	/**
	 * Settle what one starter site import does with SVG icons.
	 *
	 * The answer from the wizard only counts when there was a question: on a
	 * site that already takes SVG, or where the choice is already made, the
	 * wizard asks nothing and whatever arrives is ignored. A first answer is
	 * remembered, and only for a demo that really has SVG icons, so nobody's
	 * choice is recorded for a question they were never shown.
	 *
	 * @param string $answer   'svg', 'png', or empty when nothing was asked.
	 * @param bool   $has_svg  Whether the demo has SVG files.
	 * @return string 'svg' or 'png'.
	 */
	public static function decide( $answer, $has_svg ) {
		// SVG cannot be cleaned on this server, so the PNG versions are used.
		// Nothing is remembered: on a server that can, the answer still counts.
		if ( ! Svg_Sanitizer::can_clean() ) {
			return 'png';
		}

		if ( self::site_allows() ) {
			return 'svg';
		}

		$choice = self::choice();

		if ( '' !== $choice ) {
			return 'yes' === $choice ? 'svg' : 'png';
		}

		$decision = 'svg' === $answer ? 'svg' : 'png';

		if ( $has_svg && in_array( $answer, array( 'svg', 'png' ), true ) ) {
			self::set_choice( 'svg' === $decision );
		}

		return $decision;
	}

	/**
	 * Attach the filters.
	 *
	 * @return void
	 */
	private static function activate() {
		if ( self::$active ) {
			return;
		}

		self::$active = true;

		add_filter( 'upload_mimes', array( __CLASS__, 'allow_mime' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'check_filetype' ), 10, 4 );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'sanitize_upload' ) );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'add_svg_dimensions' ), 10, 2 );
	}

	/**
	 * Detach the filters.
	 *
	 * @return void
	 */
	private static function deactivate() {
		if ( ! self::$active ) {
			return;
		}

		self::$active = false;

		remove_filter( 'upload_mimes', array( __CLASS__, 'allow_mime' ) );
		remove_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'check_filetype' ), 10 );
		remove_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'sanitize_upload' ) );
		remove_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'add_svg_dimensions' ), 10 );
	}

	/**
	 * Permit the SVG media type, for administrators only.
	 *
	 * Plain .svg only. There used to be an .svgz entry beside it, and it was
	 * never supported: nothing in this plugin decompresses one, so the file
	 * was stored exactly as it arrived, unread and unsanitized, which is the
	 * one outcome every other path here exists to prevent. A compressed SVG is
	 * now refused and the person is told to save it uncompressed.
	 *
	 * @param array $mimes Allowed types.
	 * @return array
	 */
	public static function allow_mime( $mimes ) {
		if ( ! self::may_upload() ) {
			return $mimes;
		}

		$mimes['svg'] = 'image/svg+xml';

		unset( $mimes['svgz'] );

		return $mimes;
	}

	/**
	 * Whether the current request may upload an SVG.
	 *
	 * Administrators only.
	 *
	 * @return bool
	 */
	private static function may_upload() {
		return Capabilities::current_user_can_manage();
	}

	/**
	 * Let a .svg file through the extension check, if it really is one.
	 *
	 * The name and the media type both come from whoever sent the file, so
	 * neither is enough on its own. The bytes are read before this says yes.
	 *
	 * @param array  $checked  Result so far.
	 * @param string $file     Path to the file.
	 * @param string $filename Original filename.
	 * @param array  $mimes    Allowed types.
	 * @return array
	 */
	public static function check_filetype( $checked, $file, $filename, $mimes ) {
		unset( $mimes );

		if ( ! empty( $checked['type'] ) ) {
			return $checked;
		}

		if ( ! preg_match( '/\.svg$/i', (string) $filename ) ) {
			return $checked;
		}

		// The same people allow_mime() admits, and nobody else. Declaring a
		// type here is what WordPress's upload check trusts, so without this
		// anyone who can upload files would get an SVG in on its contents.
		if ( ! self::may_upload() ) {
			return $checked;
		}

		if ( ! Svg_Sanitizer::is_svg_file( $file ) ) {
			// Named .svg, is not an SVG. Say nothing here and let WordPress's
			// own check refuse it, rather than declaring a type for it.
			return $checked;
		}

		$checked['ext']             = 'svg';
		$checked['type']            = 'image/svg+xml';
		$checked['proper_filename'] = $filename;

		return $checked;
	}

	/**
	 * Sanitize an SVG before it is stored.
	 *
	 * A file that cannot be made safe is rejected rather than stored, so an
	 * unsanitized SVG can never reach the uploads directory. Attached to the
	 * sideload step, which is how PageCore copies a file in.
	 *
	 * @param array $file File being copied in.
	 * @return array
	 */
	public static function sanitize_upload( $file ) {
		if ( empty( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) ) {
			return $file;
		}

		$name = isset( $file['name'] ) ? (string) $file['name'] : '';

		if ( preg_match( '/\.svgz$/i', $name ) ) {
			$file['error'] = __( 'PageCore does not accept compressed SVG files.', 'pagecore' );

			return $file;
		}

		$is_svg = ( isset( $file['type'] ) && 'image/svg+xml' === $file['type'] )
			|| preg_match( '/\.svg$/i', $name )
			|| Svg_Sanitizer::is_svg_file( $file['tmp_name'] );

		if ( ! $is_svg ) {
			return $file;
		}

		$clean = Svg_Sanitizer::sanitize_file( $file['tmp_name'] );

		if ( is_wp_error( $clean ) ) {
			$file['error'] = $clean->get_error_message();
		}

		return $file;
	}

	/**
	 * Give an SVG attachment its intrinsic dimensions.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment id.
	 * @return array
	 */
	public static function add_svg_dimensions( $metadata, $attachment_id ) {
		if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $metadata;
		}

		$file = get_attached_file( $attachment_id );

		if ( ! $file || ! is_readable( $file ) ) {
			return $metadata;
		}

		// Only the opening tag is needed, so the whole file is never held in
		// memory to measure it.
		$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( ! $handle ) {
			return $metadata;
		}

		$head = fread( $handle, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$size = Svg_Sanitizer::intrinsic_size( (string) $head );

		if ( ! $size['width'] || ! $size['height'] ) {
			return $metadata;
		}

		$metadata = is_array( $metadata ) ? $metadata : array();

		$metadata['width']  = $size['width'];
		$metadata['height'] = $size['height'];
		$metadata['file']   = _wp_relative_upload_path( $file );
		$metadata['sizes']  = isset( $metadata['sizes'] ) ? $metadata['sizes'] : array();

		return $metadata;
	}

	/**
	 * Run a callback with SVG permitted, and only for as long as it runs.
	 *
	 * @param callable $callback Work to do.
	 * @return mixed Whatever the callback returns.
	 */
	public static function during( $callback ) {
		$was_active = self::$active;

		self::activate();

		try {
			return $callback();
		} finally {
			if ( ! $was_active ) {
				self::deactivate();
			}
		}
	}
}
