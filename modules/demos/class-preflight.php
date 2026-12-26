<?php
/**
 * Pre-flight checks.
 *
 * Reports what is true about this site before anything is written. Blockers
 * stop a run; warnings are shown, acknowledged and passed.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * Environment and site checks run before an import.
 */
class Preflight {

	/**
	 * The demo being considered.
	 *
	 * @var array
	 */
	private $demo;

	/**
	 * Constructor.
	 *
	 * @param array $demo Demo as shaped by the library.
	 */
	public function __construct( $demo ) {
		$this->demo = $demo;
	}

	/**
	 * Run every check.
	 *
	 * Everything is still checked, because a silent failure halfway through an
	 * import is worse than a slow screen. Only what actually needs the user's
	 * attention is separated out for display: a site where everything passes
	 * should be told so in one line and left alone.
	 *
	 * @return array
	 */
	public function run() {
		$checks = array_merge(
			$this->check_theme(),
			$this->check_capability(),
			$this->check_filesystem(),
			$this->check_image_support(),
			$this->check_limits(),
			$this->check_reachable(),
			$this->check_other_plugins()
		);

		$blockers = array_values(
			array_filter(
				$checks,
				static function ( $check ) {
					return 'blocker' === $check['level'] && ! $check['passed'];
				}
			)
		);

		$warnings = array_values(
			array_filter(
				$checks,
				static function ( $check ) {
					return 'warning' === $check['level'] && ! $check['passed'];
				}
			)
		);

		return array(
			'blockers'  => $blockers,
			'warnings'  => $warnings,
			'canImport' => empty( $blockers ),
			'theme'     => $this->theme_state(),
			'plugins'   => $this->required_plugins(),
			'size'      => $this->size(),
			'previous'  => $this->previous_import(),
			'svg'       => $this->svg_state(),
			// The Style Library style the import will apply, found in this
			// site's own library.
			'siteStyle' => Import_Site_Style::resolve( isset( $this->demo['siteStyle'] ) ? $this->demo['siteStyle'] : array() ),
		);
	}

	/**
	 * Plugins this demo needs, and whether they are ready.
	 *
	 * The one thing worth showing on an otherwise clean pre-flight screen: a
	 * missing plugin is the difference between a demo that renders and one that
	 * does not, and it is the user's to fix.
	 *
	 * @return array
	 */
	private function required_plugins() {
		$required = isset( $this->demo['requiredPlugins'] ) ? (array) $this->demo['requiredPlugins'] : array();

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$installed = array();

		foreach ( array_keys( get_plugins() ) as $file ) {
			$installed[ dirname( $file ) ] = array(
				'file'   => $file,
				'active' => is_plugin_active( $file ),
			);
		}

		$list = array();

		foreach ( $required as $plugin ) {
			$slug = isset( $plugin['slug'] ) ? sanitize_key( $plugin['slug'] ) : '';

			if ( ! $slug ) {
				continue;
			}

			$state = isset( $installed[ $slug ] ) ? $installed[ $slug ] : null;

			// Another plugin already doing the job, such as WPForms Pro.
			$alternative = Demo_Wire::active_alternative( $slug );

			if ( $alternative ) {
				$state = $installed[ dirname( $alternative ) ];
			}

			$source = isset( $plugin['source'] ) ? $plugin['source'] : 'wordpress.org';

			$entry = array(
				'slug'      => $slug,
				'name'      => isset( $plugin['name'] ) ? $plugin['name'] : $slug,
				'source'    => $source,
				'detected'  => ! empty( $plugin['detected'] ),
				'installed' => (bool) $state,
				'active'    => $state ? (bool) $state['active'] : false,
			);

			// Installed already: activating is all that is left. Otherwise only
			// a wordpress.org plugin can be fetched without the owner's help.
			// Either way it is WordPress that does it, through its own plugins
			// endpoint and with this account's permissions, when the customer
			// leaves the box ticked and starts the import. PageCore's own
			// code installs and activates no plugin.
			$entry['canInstall'] = $state
				? Capabilities::can( 'activate_plugins' )
				: ( 'wordpress.org' === $source && Capabilities::can( 'install_plugins' ) && Capabilities::can( 'activate_plugins' ) );

			// How WordPress's plugins endpoint names an installed plugin: its
			// file without the extension, such as wpforms-lite/wpforms.
			$entry['plugin'] = $state ? (string) preg_replace( '/\.php$/', '', $state['file'] ) : '';

			$list[] = $entry;
		}

		$pending = array_values(
			array_filter(
				$list,
				static function ( $plugin ) {
					return ! $plugin['active'];
				}
			)
		);

		return array(
			'required' => $list,
			'pending'  => $pending,
		);
	}

	/**
	 * Whether this demo is big enough to be worth mentioning.
	 *
	 * A handful of pages imports in seconds and needs no warning at all. Media
	 * is what makes a run long, so that is what the threshold watches.
	 *
	 * @return array
	 */
	private function size() {
		$counts  = isset( $this->demo['counts'] ) ? (array) $this->demo['counts'] : array();
		$media   = isset( $counts['media'] ) ? (int) $counts['media'] : 0;
		$content = isset( $counts['content'] ) ? (int) $counts['content'] : 0;

		// Roughly five files a second on a modest host, rounded up to whole
		// minutes so the estimate is never optimistic.
		$minutes = max( 1, (int) ceil( ( $media + $content ) / 120 ) );

		return array(
			'media'   => $media,
			'content' => $content,
			'total'   => isset( $counts['total'] ) ? (int) $counts['total'] : 0,
			'minutes' => $minutes,
			'heavy'   => ( $media > 150 || $content > 30 ),
		);
	}

	/**
	 * One check result.
	 *
	 * @param string $id      Identifier.
	 * @param string $label   What was checked.
	 * @param bool   $passed  Whether it passed.
	 * @param string $level   blocker, warning or info.
	 * @param string $detail  Plain language explanation.
	 * @return array
	 */
	private function check( $id, $label, $passed, $level, $detail = '' ) {
		return array(
			'id'     => $id,
			'label'  => $label,
			'passed' => (bool) $passed,
			'level'  => $level,
			'detail' => $detail,
		);
	}

	/**
	 * Plugins the demo uses that PageCore does not install.
	 *
	 * They are named so the customer knows, never installed. The import can
	 * still go ahead; the parts that need them will not work until the
	 * customer adds them.
	 *
	 * @return array[]
	 */
	private function check_other_plugins() {
		$checks = array();
		$others = isset( $this->demo['otherPlugins'] ) ? (array) $this->demo['otherPlugins'] : array();

		foreach ( $others as $plugin ) {
			$slug = isset( $plugin['slug'] ) ? sanitize_key( (string) $plugin['slug'] ) : '';

			if ( '' === $slug ) {
				continue;
			}

			$checks[] = $this->check(
				'other-plugin-' . $slug,
				__( 'A plugin PageCore does not install', 'pagecore' ),
				false,
				'warning',
				Demo_Wire::other_plugin_message( isset( $plugin['name'] ) && $plugin['name'] ? (string) $plugin['name'] : $slug )
			);
		}

		return $checks;
	}

	/**
	 * The theme must match: templates and styles are theme specific.
	 *
	 * @return array[]
	 */
	private function check_theme() {
		$state = $this->theme_state();

		// Only a blocker when the site cannot get to the right theme by itself.
		// Otherwise the import installs or activates it, and says so first.
		$passed = ( 'active' === $state['state'] ) || $state['canFix'];

		return array(
			$this->check(
				'theme',
				__( 'The theme this demo is built for', 'pagecore' ),
				$passed,
				'blocker',
				$state['detail']
			),
		);
	}

	/**
	 * Whether the demo's theme is active, installed, or absent.
	 *
	 * @return array
	 */
	private function theme_state() {
		// Cleaned the way the installer cleans it, because the manifest wrote it.
		$required = isset( $this->demo['theme']['slug'] ) ? sanitize_key( (string) $this->demo['theme']['slug'] ) : PAGECORE_THEME_SLUG;
		$name     = ( isset( $this->demo['theme']['name'] ) && $this->demo['theme']['name'] )
			? $this->demo['theme']['name']
			: $required;

		if ( get_stylesheet() === $required ) {
			return array(
				'state'  => 'active',
				'slug'   => $required,
				'name'   => $name,
				'canFix' => true,
				'detail' => sprintf(
					/* translators: %s: theme name. */
					__( '%s is active on this site.', 'pagecore' ),
					$name
				),
			);
		}

		// Only a theme PageCore approves is installed or switched to. Any
		// other is the customer's to set up, so the import waits for it.
		if ( ! array_key_exists( $required, Demo_Wire::approved_themes() ) ) {
			return array(
				'state'  => 'unsupported',
				'slug'   => $required,
				'name'   => $name,
				'canFix' => false,
				'detail' => sprintf(
					/* translators: %s: theme name. */
					__( 'This demo is built for the %s theme, which PageCore does not install. Install and activate it yourself if you want to use this demo.', 'pagecore' ),
					$name
				),
			);
		}

		$installed = wp_get_theme( $required );

		if ( $installed->exists() ) {
			if ( ! Theme_Setup::allowed_here( $installed ) ) {
				return array(
					'state'  => 'installed',
					'slug'   => $required,
					'name'   => $name,
					'canFix' => false,
					'detail' => sprintf(
						/* translators: %s: theme name. */
						__( '%s is installed but not enabled for this site. A network administrator can enable it under Network Admin, Themes.', 'pagecore' ),
						$name
					),
				);
			}

			return array(
				'state'  => 'installed',
				'slug'   => $required,
				'name'   => $name,
				'canFix' => Capabilities::can( 'switch_themes' ),
				'detail' => Capabilities::can( 'switch_themes' )
					? sprintf(
						/* translators: %s: theme name. */
						__( '%s is installed here and will be activated during the import.', 'pagecore' ),
						$name
					)
					: sprintf(
						/* translators: %s: theme name. */
						__( 'This demo needs the %s theme, and your account cannot change themes.', 'pagecore' ),
						$name
					),
			);
		}

		// Installed from WordPress.org, never from the demo site.
		$can_install = Capabilities::can( 'install_themes' );

		return array(
			'state'  => 'missing',
			'slug'   => $required,
			'name'   => $name,
			'canFix' => $can_install,
			'detail' => $can_install
				? sprintf(
					/* translators: %s: theme name. */
					__( '%s is not on this site yet, and will be installed from WordPress.org and activated during the import.', 'pagecore' ),
					$name
				)
				: sprintf(
					/* translators: %s: theme name. */
					__( 'This demo needs the %s theme, which is not on this site and cannot be installed by your account.', 'pagecore' ),
					$name
				),
		);
	}

	/**
	 * The user must be allowed to write content and change settings, and to
	 * upload the demo's images.
	 *
	 * @return array[]
	 */
	private function check_capability() {
		$passed = Capabilities::current_user_can_import();

		$checks = array(
			$this->check(
				'capability',
				__( 'Your account can import', 'pagecore' ),
				$passed,
				'blocker',
				$passed
					? __( 'You can create content and change site settings.', 'pagecore' )
					: __( 'Importing creates content and changes site settings, which your account cannot do.', 'pagecore' )
			),
		);

		// The demo's images go into the media library, which is WordPress's
		// upload_files. Only asked when the manifest counts any, so a demo
		// without images is not held up by it.
		$media = isset( $this->demo['counts']['media'] ) ? (int) $this->demo['counts']['media'] : 0;

		if ( $media > 0 ) {
			$can_upload = Capabilities::can( 'upload_files' );

			$checks[] = $this->check(
				'upload',
				__( 'Your account can upload media', 'pagecore' ),
				$can_upload,
				'blocker',
				$can_upload
					? __( 'The demo’s images can be added to the media library.', 'pagecore' )
					: __( 'Your account does not have permission to upload the media required by this starter site.', 'pagecore' )
			);
		}

		// On a network, WordPress removes custom CSS that a site
		// administrator saves, so a starter site's design effects (shadows,
		// blur, hover) are lost when one imports it. Said before the import,
		// so it can be handed to the network administrator instead.
		if ( is_multisite() ) {
			$keeps_css = Capabilities::can( 'unfiltered_html' );

			$checks[] = $this->check(
				'custom-css',
				__( 'Design effects', 'pagecore' ),
				$keeps_css,
				'warning',
				$keeps_css
					? __( 'The starter site’s design effects will be kept.', 'pagecore' )
					: __( 'Some design effects need your network admin to import this site. On a network, WordPress removes custom CSS when a site admin imports it.', 'pagecore' )
			);
		}

		return $checks;
	}

	/**
	 * Uploads must be writable, with room for the demo's files.
	 *
	 * @return array[]
	 */
	private function check_filesystem() {
		$filesystem = pagecore()->filesystem();
		$writable   = $filesystem->uploads_writable();
		$free       = $filesystem->free_space();

		// No manifest figure for total bytes, so estimate generously: a demo of
		// this many files is very unlikely to exceed it.
		$media_count = isset( $this->demo['counts']['media'] ) ? (int) $this->demo['counts']['media'] : 0;
		$estimate    = $media_count * 400 * KB_IN_BYTES;

		$checks = array(
			$this->check(
				'uploads',
				__( 'The uploads folder is writable', 'pagecore' ),
				$writable,
				'blocker',
				$writable
					? __( 'Images can be saved.', 'pagecore' )
					: __( 'Images cannot be saved, so the import would fail partway through.', 'pagecore' )
			),
		);

		if ( null !== $free ) {
			$enough = $free > $estimate;

			$checks[] = $this->check(
				'disk',
				__( 'There is room on disk', 'pagecore' ),
				$enough,
				'blocker',
				$enough
					? sprintf(
						/* translators: %s: formatted disk space. */
						__( '%s free.', 'pagecore' ),
						size_format( $free )
					)
					: sprintf(
						/* translators: 1: free space, 2: estimated need. */
						__( 'Only %1$s free, and this demo needs roughly %2$s.', 'pagecore' ),
						size_format( $free ),
						size_format( $estimate )
					)
			);
		}

		return $checks;
	}

	/**
	 * An image library must be present to make thumbnails.
	 *
	 * @return array[]
	 */
	private function check_image_support() {
		$has_library = extension_loaded( 'gd' ) || extension_loaded( 'imagick' );

		$checks = array(
			$this->check(
				'image-library',
				__( 'An image library is installed', 'pagecore' ),
				$has_library,
				'blocker',
				$has_library
					? __( 'Thumbnails can be generated.', 'pagecore' )
					: __( 'Neither GD nor Imagick is available, so WordPress cannot resize the demo’s images.', 'pagecore' )
			),
		);

		$webp = function_exists( 'wp_image_editor_supports' )
			&& wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );

		$checks[] = $this->check(
			'webp',
			__( 'WebP images are supported', 'pagecore' ),
			$webp,
			'warning',
			$webp
				? __( 'WebP images will render correctly.', 'pagecore' )
				: __( 'This host cannot resize WebP. Those images will import at full size only.', 'pagecore' )
		);

		if ( ! empty( $this->demo['hasSvg'] ) ) {
			$checks[] = $this->check(
				'svg-cleaning',
				__( 'SVG icons can be checked', 'pagecore' ),
				Svg_Sanitizer::can_clean(),
				'warning',
				__( 'PHP’s DOM extension is not installed, so SVG icons cannot be checked. Their PNG versions are used instead.', 'pagecore' )
			);
		}

		return $checks;
	}

	/**
	 * Memory and execution time affect how fast the run goes, not whether it can.
	 *
	 * @return array[]
	 */
	private function check_limits() {
		$memory    = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$enough    = $memory <= 0 || $memory >= 128 * MB_IN_BYTES;
		$max_time  = (int) ini_get( 'max_execution_time' );
		$time_okay = 0 === $max_time || $max_time >= 30;

		return array(
			$this->check(
				'memory',
				__( 'PHP has enough memory', 'pagecore' ),
				$enough,
				'warning',
				$enough
					? __( 'Images can be resized comfortably.', 'pagecore' )
					: sprintf(
						/* translators: %s: memory limit. */
						__( 'The memory limit is %s. The import will use smaller batches and take longer.', 'pagecore' ),
						size_format( $memory )
					)
			),
			$this->check(
				'time',
				__( 'PHP has enough time per request', 'pagecore' ),
				$time_okay,
				'warning',
				$time_okay
					? __( 'Each batch has time to finish.', 'pagecore' )
					: sprintf(
						/* translators: %d: seconds. */
						__( 'Requests are cut off after %d seconds, so the import runs in smaller pieces.', 'pagecore' ),
						$max_time
					)
			),
		);
	}

	/**
	 * The demo site has to be reachable, or nothing can be read from it.
	 *
	 * @return array[]
	 */
	private function check_reachable() {
		$client   = new Demo_Client( isset( $this->demo['home'] ) ? $this->demo['home'] : '' );
		$manifest = $client->get_manifest();
		$passed   = ! is_wp_error( $manifest );

		return array(
			$this->check(
				'reachable',
				__( 'The demo site is reachable', 'pagecore' ),
				$passed,
				'blocker',
				$passed
					? sprintf(
						/* translators: %s: demo site address. */
						__( 'Reached %s.', 'pagecore' ),
						$client->get_home()
					)
					: $manifest->get_error_message()
			),
		);
	}

	/**
	 * A previous PageCore import, if there is one.
	 *
	 * @return array
	 */
	private function previous_import() {
		$summary = Provenance::summarise();

		if ( ! $summary['posts'] && ! $summary['terms'] ) {
			return array( 'exists' => false );
		}

		// Which demo, and when, from any one imported object.
		$posts = Provenance::find_posts();
		$demo  = $posts ? get_post_meta( $posts[0], Demo_Wire::META_DEMO, true ) : '';
		$when  = $posts ? get_post_field( 'post_date', $posts[0] ) : '';

		// The record knows the demo's proper name; the stamp only knows its
		// slug. An import that was stopped wrote no record, so its own notes
		// are asked next.
		$record = Import_Record::summary();
		$name   = ( $record && ! empty( $record['demoName'] ) ) ? $record['demoName'] : '';

		if ( '' === $name ) {
			$run  = Import_Run::current();
			$name = ( $run && $run->get( 'demo' ) === $demo && $run->get( 'demoName' ) ) ? $run->get( 'demoName' ) : $demo;
		}

		return array(
			'exists'   => true,
			'demo'     => $demo,
			'demoName' => $name,
			'when'     => $when,
			'posts'    => $summary['posts'],
			'terms'    => $summary['terms'],
			'byType'   => $summary['byType'],
		);
	}

	/**
	 * Whether the demo has SVG icons, and whether there is anything to ask.
	 *
	 * @return array
	 */
	private function svg_state() {
		return array(
			'demoHasSvg'    => ! empty( $this->demo['hasSvg'] ),
			'svgCount'      => isset( $this->demo['counts']['svg'] ) ? (int) $this->demo['counts']['svg'] : 0,
			'allowedOnSite' => Svg_Support::site_allows(),
			'choice'        => Svg_Support::choice(),
			// Without it the question is not asked: the answer could not be used.
			'canClean'      => Svg_Sanitizer::can_clean(),
		);
	}
}
