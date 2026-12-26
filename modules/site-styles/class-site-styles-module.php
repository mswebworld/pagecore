<?php
/**
 * Site Styles module.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * A library of ready-made styles, independent of any demo.
 *
 * Browse the library, import what you like, and set one as the site's style.
 * Nothing here is tied to demo content: a site that never imports a demo can
 * still change how it looks, and a site that has imported one can change its
 * style without touching its pages.
 *
 * That separation is the point. A style applied this way replaces the theme's
 * palette and type scale rather than sitting on top of them, so switching is a
 * clean swap and removing is a complete reset.
 */
class Site_Styles_Module extends Module {

	/**
	 * Module id, which is also its directory name.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'site-styles';
	}

	/**
	 * @return string
	 */
	public function get_label() {
		return __( 'Style Library', 'pagecore' );
	}

	/**
	 * @return string
	 */
	public function get_description() {
		return __( 'Restyle the whole site with ready-made colours, fonts and spacing, without touching your content.', 'pagecore' );
	}


	/**
	 * Only with the PageCore theme active. The styles are written for it, so
	 * under any other theme picking one would change nothing on the site.
	 *
	 * @return bool
	 */
	public function has_screen() {
		return Theme_Setup::is_active();
	}

	/**
	 * No card on the Settings screen either while another theme is active:
	 * there would be nothing behind its switch.
	 *
	 * @return bool
	 */
	public function is_listed() {
		return Theme_Setup::is_active();
	}

	/**
	 * @return void
	 */
	public function boot() {
		/*
		 * The styles are written for the PageCore theme's own colour, font
		 * and spacing names, so they are only merged into that theme. Under
		 * any other theme nothing is merged and the screen is not offered;
		 * see has_screen().
		 */
		if ( Theme_Setup::is_active() ) {
			Style_Applier::boot();
		}

		// Fonts are fetched from the address this plugin names for them, so
		// that host is trusted whether or not Starter Sites is switched on.
		add_filter( 'pagecore_trusted_hosts', array( $this, 'trusted_hosts' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );

		add_action( 'admin_post_pagecore_style_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_pagecore_style_activate', array( $this, 'handle_activate' ) );
		add_action( 'admin_post_pagecore_style_delete', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_pagecore_style_reset', array( $this, 'handle_reset' ) );
		add_action( 'admin_post_pagecore_style_font_delete', array( $this, 'handle_font_delete' ) );
	}

	/**
	 * Remove the font files this module downloaded.
	 *
	 * Its options carry the plugin's prefix, so uninstall.php sweeps them. The
	 * fonts are files, in a folder this module created inside uploads, and
	 * mean nothing once nothing serves them.
	 *
	 * @return void
	 */
	public function uninstall() {
		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return;
		}

		$base = realpath( $uploads['basedir'] );
		$own  = realpath( trailingslashit( $uploads['basedir'] ) . 'pagecore-styles' );

		// Resolved first, so a symlink or a .. segment cannot point this at
		// anything but the folder the module created.
		if ( ! $base || ! $own
			|| untrailingslashit( wp_normalize_path( $own ) ) !== trailingslashit( wp_normalize_path( $base ) ) . 'pagecore-styles' ) {
			return;
		}

		$fs = pagecore()->filesystem()->fs();

		if ( ! is_wp_error( $fs ) ) {
			$fs->delete( $own, true );
		}
	}

	/**
	 * Add the font source to the hosts PageCore may fetch from.
	 *
	 * @param string[] $hosts Hosts gathered so far.
	 * @return string[]
	 */
	public function trusted_hosts( $hosts ) {
		$hosts   = (array) $hosts;
		$hosts[] = Style_Fonts::source_url();

		return $hosts;
	}

	/**
	 * The card styling, on this screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( $hook_suffix !== pagecore()->admin_menu()->get_hook( $this->get_id() ) ) {
			return;
		}

		wp_enqueue_style(
			'pagecore-site-styles',
			Style_Library::url() . 'style-admin.css',
			array(),
			Assets::file_version( Style_Library::dir() . 'style-admin.css' )
		);

		// Shows which button is working while the page waits, and keeps a
		// second click from sending the same action twice.
		wp_enqueue_script(
			'pagecore-site-styles',
			Style_Library::url() . 'style-admin.js',
			array(),
			Assets::file_version( Style_Library::dir() . 'style-admin.js' ),
			true
		);

		// The Fonts tab draws each font in its own face, so the faces are
		// declared before the specimens.
		if ( 'fonts' === $this->tab() ) {
			$css = Style_Fonts::preview_css();

			if ( '' !== $css ) {
				wp_add_inline_style( 'pagecore-site-styles', $css );
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Screen
	 * ------------------------------------------------------------------ */

	/**
	 * Which tab is showing.
	 *
	 * @return string
	 */
	private function tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'library';

		return in_array( $tab, array( 'library', 'my-styles', 'fonts' ), true ) ? $tab : 'library';
	}

	/**
	 * A URL for one of the tabs.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	private function tab_url( $tab ) {
		return add_query_arg( 'tab', $tab, $this->get_screen_url() );
	}

	/**
	 * @return void
	 */
	public function render_screen() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'Your account does not have permission to change this site\'s styles.', 'pagecore' ) );
		}

		$tab = $this->tab();

		echo '<div class="wrap pagecore-wrap pagecore-styles">';
		printf( '<h1>%s</h1>', esc_html__( 'Style Library', 'pagecore' ) );

		$this->render_notice();

		$tabs = array(
			'library'   => __( 'Library', 'pagecore' ),
			'my-styles' => __( 'My Styles', 'pagecore' ),
			'fonts'     => __( 'Fonts', 'pagecore' ),
		);

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( $this->tab_url( $key ) ),
				$key === $tab ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		if ( 'library' === $tab ) {
			$this->render_library();
		} elseif ( 'my-styles' === $tab ) {
			$this->render_my_styles();
		} else {
			$this->render_fonts();
		}

		echo '</div>';
	}

	/**
	 * The catalogue, as a grid of cards.
	 *
	 * @return void
	 */
	private function render_library() {
		$catalogue = Style_Library::catalogue();
		$tier      = $this->tier_filter();

		/*
		 * The filter only earns its place once a premium source is installed.
		 * Without PageCore Pro every style is free, so the choice would be
		 * three buttons that all show the same grid.
		 */
		if ( Style_Library::has_tier( 'pro' ) ) {
			$choices = array(
				''     => __( 'All styles', 'pagecore' ),
				'free' => __( 'Free', 'pagecore' ),
				'pro'  => __( 'Pro', 'pagecore' ),
			);

			echo '<div class="pagecore-style-filter">';

			foreach ( $choices as $key => $label ) {
				printf(
					'<a href="%s" class="button%s">%s</a>',
					esc_url( '' === $key ? $this->tab_url( 'library' ) : add_query_arg( 'tier', $key, $this->tab_url( 'library' ) ) ),
					$tier === $key ? ' is-current' : '',
					esc_html( $label )
				);
			}

			echo '</div>';
		}

		printf(
			'<p class="description pagecore-styles-intro">%s</p>',
			esc_html__( 'Hover a style to preview it on a live site or import it. Importing copies it into My Styles; it is not applied until you set it there.', 'pagecore' )
		);

		$this->render_upgrade();

		if ( ! $catalogue ) {
			printf( '<p>%s</p>', esc_html__( 'The style library could not be read.', 'pagecore' ) );
			return;
		}

		echo '<div class="pagecore-style-grid">';

		foreach ( $catalogue as $slug => $entry ) {
			if ( '' !== $tier && Style_Library::tier( $entry ) !== $tier ) {
				continue;
			}

			$imported = Style_Library::is_imported( $slug );
			$thumb    = Style_Library::thumb_url( $entry );

			printf(
				'<article class="pagecore-style-card" aria-label="%s">',
				esc_attr( trim( Style_Library::label( Style_Library::number( null, $entry ) ) . ' ' . ( isset( $entry['name'] ) ? $entry['name'] : $slug ) ) )
			);
			printf( '<div class="pagecore-style-shot%s">', Style_Library::card( $entry ) ? ' has-draw' : '' );

			$this->render_drawn_card( $entry );
			$this->render_pro_mark( $entry );

			if ( $thumb ) {
				printf(
					'<img src="%s" alt="%s" loading="lazy" onerror="this.remove()" />',
					esc_url( $thumb ),
					esc_attr( isset( $entry['name'] ) ? $entry['name'] : $slug )
				);
			}

			$number = Style_Library::label( Style_Library::number( null, $entry ) );

			if ( '' !== $number ) {
				printf( '<span class="pagecore-style-number">%s</span>', esc_html( $number ) );
			}

			echo '<div class="pagecore-style-actions">';

			if ( ! empty( $entry['preview'] ) ) {
				printf(
					'<a class="button" href="%s" target="_blank" rel="noopener">%s</a>',
					esc_url( $entry['preview'] ),
					esc_html__( 'Preview', 'pagecore' )
				);
			}

			if ( $imported ) {
				printf( '<span class="button button-disabled">%s</span>', esc_html__( 'Imported', 'pagecore' ) );
			} else {
				printf(
					'<form method="post" action="%1$s" data-pagecore-busy="%2$s">',
					esc_url( admin_url( 'admin-post.php' ) ),
					esc_attr__( 'Importing…', 'pagecore' )
				);
				wp_nonce_field( 'pagecore_style_import' );
				echo '<input type="hidden" name="action" value="pagecore_style_import" />';
				printf( '<input type="hidden" name="slug" value="%s" />', esc_attr( $slug ) );
				printf( '<button type="submit" class="button button-primary">%s</button>', esc_html__( 'Import Style', 'pagecore' ) );
				echo '</form>';
			}

			echo '</div></article>';
		}

		echo '</div>';
	}

	/**
	 * What has been imported, and which one is live.
	 *
	 * @return void
	 */
	private function render_my_styles() {
		$imported = Style_Library::imported();
		$active   = Style_Library::active_slug();

		if ( ! $imported ) {
			printf(
				'<p class="description pagecore-styles-intro">%s</p>',
				esc_html__( 'Nothing imported yet. Pick something from the Library tab.', 'pagecore' )
			);
			return;
		}

		$overrides = Style_Applier::user_overrides();
		$site_dark = $this->site_is_dark();

		printf(
			'<p class="description pagecore-styles-intro">%s</p>',
			esc_html__( 'Setting a style replaces the theme\'s colours, fonts, sizes and spacing. Your pages are not touched, so you can switch as often as you like.', 'pagecore' )
		);

		if ( $overrides['has'] ) {
			// A design the starter site brought along is not the customer's
			// own change, so it is not called one.
			$notice = $overrides['imported']
				/* translators: %s: list of what is saved, e.g. "colours, spacing". */
				? __( 'The starter site you imported saved its own design for %s in the editor. It sits above any style, so a style you set will not show fully until it is cleared - tick the box below when setting one.', 'pagecore' )
				/* translators: %s: list of what has been changed, e.g. "colours, spacing". */
				: __( 'You have changed %s yourself in the editor. Those changes sit above any style, so a style you set will not show fully until they are cleared - tick the box below when setting one.', 'pagecore' );

			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html( sprintf( $notice, implode( ', ', $overrides['what'] ) ) )
			);
		}

		echo '<div class="pagecore-style-grid">';

		foreach ( $imported as $slug => $style ) {
			$is_active = $slug === $active;
			$thumb     = Style_Library::imported_thumb_url( $style );
			$preview   = Style_Library::imported_preview_url( $style );

			printf(
				'<article class="pagecore-style-card%s" aria-label="%s">',
				$is_active ? ' is-active' : '',
				esc_attr( $style['name'] )
			);
			printf( '<div class="pagecore-style-shot%s">', Style_Library::card( $style ) ? ' has-draw' : '' );

			$this->render_drawn_card( $style );

			if ( $is_active ) {
				printf( '<span class="pagecore-style-badge">%s</span>', esc_html__( 'Active', 'pagecore' ) );
			}

			$this->render_pro_mark( $style );

			if ( $thumb ) {
				printf( '<img src="%s" alt="%s" loading="lazy" onerror="this.remove()" />', esc_url( $thumb ), esc_attr( $style['name'] ) );
			}

			/*
			 * The style in use has no remove control. Deleting it would pull the
			 * site's own design out from under it in one click, and the way back
			 * is Reset to theme default below, which says what it does.
			 */
			if ( ! $is_active ) {
				printf(
					'<form method="post" action="%1$s" class="pagecore-style-remove" data-pagecore-busy="%2$s">',
					esc_url( admin_url( 'admin-post.php' ) ),
					esc_attr__( 'Removing…', 'pagecore' )
				);
				wp_nonce_field( 'pagecore_style_delete' );
				echo '<input type="hidden" name="action" value="pagecore_style_delete" />';
				printf( '<input type="hidden" name="slug" value="%s" />', esc_attr( $slug ) );
				printf(
					'<button type="submit" title="%1$s" aria-label="%1$s" onclick="return confirm(%2$s)">&times;</button>',
					esc_attr__( 'Delete Style', 'pagecore' ),
					esc_attr(
						wp_json_encode(
							sprintf(
								/* translators: %s: style name. */
								__( 'Remove "%s" from My Styles?', 'pagecore' ),
								$style['name']
							)
						)
					)
				);
				echo '</form>';
			}

			// The imported record carries both the stored number and the slug, so
			// it answers this whether or not the style's source is still here.
			$number = Style_Library::label(
				Style_Library::number( isset( $style['tokens'] ) ? $style['tokens'] : null, $style )
			);

			if ( '' !== $number ) {
				printf( '<span class="pagecore-style-number">%s</span>', esc_html( $number ) );
			}

			echo '<div class="pagecore-style-actions">';

			if ( $is_active ) {
				if ( '' !== $preview ) {
					printf(
						'<a class="button" href="%s" target="_blank" rel="noopener">%s</a>',
						esc_url( $preview ),
						esc_html__( 'Preview', 'pagecore' )
					);
				}
			} else {
				printf(
					'<form method="post" action="%1$s" class="pagecore-style-apply" data-pagecore-busy="%2$s">',
					esc_url( admin_url( 'admin-post.php' ) ),
					esc_attr__( 'Applying…', 'pagecore' )
				);
				wp_nonce_field( 'pagecore_style_activate' );
				echo '<input type="hidden" name="action" value="pagecore_style_activate" />';
				printf( '<input type="hidden" name="slug" value="%s" />', esc_attr( $slug ) );

				if ( $overrides['has'] ) {
					printf(
						'<label class="pagecore-style-clear"><input type="checkbox" name="clear_overrides" value="1" checked /> %s</label>',
						$overrides['imported']
							? esc_html__( 'Reset the starter site\'s editor design', 'pagecore' )
							: esc_html__( 'Reset my own changes', 'pagecore' )
					);
				}

				echo '<div class="pagecore-style-buttons">';

				if ( '' !== $preview ) {
					printf(
						'<a class="button" href="%s" target="_blank" rel="noopener">%s</a>',
						esc_url( $preview ),
						esc_html__( 'Preview', 'pagecore' )
					);
				}

				$warning = $this->tone_warning( $style, $site_dark );

				if ( '' === $warning ) {
					printf( '<button type="submit" class="button button-primary">%s</button>', esc_html__( 'Set as site style', 'pagecore' ) );
				} else {
					printf(
						'<button type="submit" class="button button-primary" onclick="return confirm(%s)">%s</button>',
						esc_attr( wp_json_encode( $warning ) ),
						esc_html__( 'Set as site style', 'pagecore' )
					);
				}

				echo '</div></form>';
			}

			echo '</div></div></article>';
		}

		echo '</div>';

		if ( '' !== $active ) {
			echo '<hr />';
			printf( '<h2>%s</h2>', esc_html__( 'Back to the theme', 'pagecore' ) );
			printf(
				'<p class="description pagecore-styles-intro">%s</p>',
				esc_html__( 'Stops using any style and shows the colours, fonts and spacing the theme ships with. Your imported styles are kept, so you can set one again at any time.', 'pagecore' )
			);
			printf(
				'<form method="post" action="%1$s" data-pagecore-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Resetting…', 'pagecore' )
			);
			wp_nonce_field( 'pagecore_style_reset' );
			echo '<input type="hidden" name="action" value="pagecore_style_reset" />';

			if ( $overrides['has'] ) {
				printf(
					'<p><label><input type="checkbox" name="clear_overrides" value="1" checked /> %s</label></p>',
					$overrides['imported']
						? esc_html__( 'Also reset the starter site\'s editor design', 'pagecore' )
						: esc_html__( 'Also reset the changes I made in the editor', 'pagecore' )
				);
			}

			printf(
				'<p><button type="submit" class="button" onclick="return confirm(%s)">%s</button></p>',
				esc_attr( wp_json_encode( __( 'Go back to the theme\'s own styles?', 'pagecore' ) ) ),
				esc_html__( 'Reset to theme default', 'pagecore' )
			);
			echo '</form>';
		}
	}

	/**
	 * Fonts the imported styles brought in.
	 *
	 * @return void
	 */
	private function render_fonts() {
		$registry = Style_Fonts::registry();

		printf(
			'<p class="description pagecore-styles-intro">%s</p>',
			esc_html__( 'Fonts downloaded by the styles you have imported, each shown in its own face. Two styles using the same font share one copy.', 'pagecore' )
		);

		if ( ! $registry ) {
			printf( '<p>%s</p>', esc_html__( 'No fonts have been downloaded yet. Import a style and its fonts arrive with it.', 'pagecore' ) );
			return;
		}

		$imported = Style_Library::imported();
		$filter   = $this->font_filter( $imported );

		// A filter is only worth the space once there are enough styles for the
		// list to be hard to read. With one or two it is noise.
		if ( count( $imported ) > 2 ) {
			echo '<div class="pagecore-font-filter">';
			printf(
				'<a href="%s" class="button%s">%s</a>',
				esc_url( $this->tab_url( 'fonts' ) ),
				'' === $filter ? ' is-current' : '',
				esc_html__( 'All fonts', 'pagecore' )
			);

			foreach ( $imported as $slug => $style ) {
				printf(
					'<a href="%s" class="button%s">%s</a>',
					esc_url( add_query_arg( 'style', $slug, $this->tab_url( 'fonts' ) ) ),
					$filter === $slug ? ' is-current' : '',
					esc_html( $style['name'] )
				);
			}

			echo '</div>';
		}

		$wanted = '' === $filter ? null : $this->fonts_of( $filter );
		$shown  = 0;

		echo '<div class="pagecore-font-grid">';

		foreach ( $registry as $slug => $font ) {
			if ( null !== $wanted && ! in_array( $slug, $wanted, true ) ) {
				continue;
			}

			++$shown;
			$used   = Style_Fonts::used_by( $slug );
			$family = Style_Fonts::preview_family( $slug );
			$name   = isset( $font['name'] ) ? $font['name'] : $slug;

			printf( '<article class="pagecore-font-card" aria-label="%s">', esc_attr( $name ) );

			printf(
				'<div class="pagecore-font-specimen" style="font-family:\'%s\', system-ui, sans-serif">',
				esc_attr( $family )
			);
			printf( '<span class="pagecore-font-name">%s</span>', esc_html( $name ) );
			printf( '<span class="pagecore-font-alphabet">%s</span>', esc_html__( 'AaBbCc 0123', 'pagecore' ) );

			/*
			 * Delete appears on hover, over the specimen, as it does on the
			 * style cards. How many styles use the font is left to the
			 * confirmation, which names them - that is the moment it matters,
			 * and it keeps the specimen a specimen.
			 */
			echo '<div class="pagecore-font-actions">';
			printf(
				'<form method="post" action="%1$s" data-pagecore-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Deleting…', 'pagecore' )
			);
			wp_nonce_field( 'pagecore_style_font_delete' );
			echo '<input type="hidden" name="action" value="pagecore_style_font_delete" />';
			printf( '<input type="hidden" name="slug" value="%s" />', esc_attr( $slug ) );

			/*
			 * The warning names the styles rather than counting them. "Used by
			 * Cream Clinical and Warm Editorial" is something somebody can act
			 * on; "used by 2 styles" makes them go and look.
			 */
			$warning = $used
				? sprintf(
					/* translators: 1: font name, 2: list of style names. */
					__( 'Delete %1$s? It is still used by %2$s, which will fall back to another font.', 'pagecore' ),
					$name,
					implode( ', ', $used )
				)
				: sprintf(
					/* translators: %s: font name. */
					__( 'Delete %s? No imported style uses it.', 'pagecore' ),
					$name
				);

			printf(
				'<button type="submit" class="button button-small button-link-delete" onclick="return confirm(%s)">%s</button>',
				esc_attr( wp_json_encode( $warning ) ),
				esc_html__( 'Delete', 'pagecore' )
			);
			echo '</form></div></div></article>';
		}

		echo '</div>';

		if ( 0 === $shown ) {
			printf( '<p>%s</p>', esc_html__( 'That style brought no fonts of its own.', 'pagecore' ) );
		}
	}

	/**
	 * Say how many more styles there are, when PageCore Pro is not installed.
	 *
	 * A count and a link, not a row of locked cards. Nothing about a premium
	 * style is on this machine to show, which is the whole of how they are
	 * gated - there is no list to leak and nothing to check.
	 *
	 * @return void
	 */
	private function render_upgrade() {
		// Nothing about Pro until it is on sale; see Pro::showcase().
		if ( ! Pro::showcase() || Style_Library::has_tier( 'pro' ) ) {
			return;
		}

		$count = Style_Library::pro_count();

		if ( $count < 1 ) {
			return;
		}

		echo '<div class="pagecore-style-upgrade">';
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: %d: number of premium styles. */
					_n(
						'%d more style is available with PageCore Pro.',
						'%d more styles are available with PageCore Pro.',
						$count,
						'pagecore'
					),
					$count
				)
			)
		);
		printf(
			'<a class="button button-primary" href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( Style_Library::upgrade_url() ),
			esc_html__( 'Upgrade to Pro', 'pagecore' )
		);
		echo '</div>';
	}

	/**
	 * A card drawn from the palette, for when the picture does not arrive.
	 *
	 * Sits behind the thumbnail rather than instead of it, because whether a
	 * thumbnail loads is only known in the browser - the images are on another
	 * server and asking PHP to check each one would cost an HTTP request per
	 * card. The image removes itself if it fails, uncovering this.
	 *
	 * Laid out like the real thumbnails, band for band: the header, the hero
	 * with its number, title and two buttons, the two type samples, and the
	 * dark strip naming the fonts. A card without its picture then sits in a
	 * row of cards with theirs and reads as one of them. Every size is a
	 * fraction of the 700px the thumbnails are drawn at, so it scales with the
	 * card the way the picture does.
	 *
	 * @param array $entry Catalogue entry or imported record.
	 * @return void
	 */
	private function render_drawn_card( $entry ) {
		$card = Style_Library::card( $entry );

		if ( ! $card ) {
			return;
		}

		$vars = array(
			'--pcd-bg'      => isset( $card['bg'] ) ? $card['bg'] : '#ffffff',
			'--pcd-section' => ! empty( $card['section'] ) ? $card['section'] : ( isset( $card['bg'] ) ? $card['bg'] : '#ffffff' ),
			'--pcd-border'  => ! empty( $card['border'] ) ? $card['border'] : '#e0e0e0',
			'--pcd-head'    => ! empty( $card['headings'] ) ? $card['headings'] : '#111111',
			'--pcd-text'    => ! empty( $card['text'] ) ? $card['text'] : '#555555',
			'--pcd-accent'  => ! empty( $card['accent'] ) ? $card['accent'] : '#2271b1',
			'--pcd-on'      => ! empty( $card['accentText'] ) ? $card['accentText'] : '#ffffff',
			// Unitless, so the corners scale with the card like everything else.
			'--pcd-r'       => isset( $card['radius'] ) ? (string) min( 40, (float) $card['radius'] ) : '0',
			'--pcd-serif'   => ! empty( $card['heading'] ) ? $card['heading'] : 'Georgia, serif',
			'--pcd-sans'    => ! empty( $card['body'] ) ? $card['body'] : 'system-ui, sans-serif',
		);

		$style = '';

		foreach ( $vars as $name => $value ) {
			// A colour or a font stack, nothing else, so a crafted index cannot
			// close the attribute and write its own markup.
			$style .= $name . ':' . preg_replace( '/[^A-Za-z0-9#%,.()\s"\x27_-]/', '', (string) $value ) . ';';
		}

		$name   = isset( $entry['name'] ) ? (string) $entry['name'] : '';
		$number = Style_Library::label( Style_Library::number( null, $entry ) );
		$fonts  = isset( $entry['fonts'] ) ? array_values( array_filter( (array) $entry['fonts'], 'is_string' ) ) : array();
		$head   = isset( $fonts[0] ) ? $fonts[0] : $this->family_name( $vars['--pcd-serif'] );
		$body   = isset( $fonts[1] ) ? $fonts[1] : ( isset( $fonts[0] ) ? $fonts[0] : $this->family_name( $vars['--pcd-sans'] ) );

		printf( '<div class="pagecore-style-draw" aria-hidden="true" style="%s">', esc_attr( $style ) );

		echo '<div class="pcd-nav">';
		printf( '<span class="pcd-brand">%s</span>', esc_html( $name ) );
		printf(
			'<span class="pcd-links"><span>%s</span><span>%s</span><span>%s</span></span>',
			esc_html__( 'Work', 'pagecore' ),
			esc_html__( 'Studio', 'pagecore' ),
			esc_html__( 'Journal', 'pagecore' )
		);
		echo '</div>';

		echo '<div class="pcd-hero">';
		if ( '' !== $number ) {
			printf( '<span class="pcd-pill">%s</span>', esc_html( $number ) );
		}
		printf( '<span class="pcd-title">%s</span>', esc_html( $name ) );
		printf(
			'<span class="pcd-lede">%1$s <u>%2$s</u> %3$s</span>',
			esc_html__( 'Every heading, colour and corner on this page comes from one style.', 'pagecore' ),
			esc_html__( 'Switch it', 'pagecore' ),
			esc_html__( 'and the page follows.', 'pagecore' )
		);
		printf(
			'<span class="pcd-buttons"><span class="pcd-btn">%s</span><span class="pcd-btn is-outline">%s</span></span>',
			esc_html__( 'Get started', 'pagecore' ),
			esc_html__( 'Learn more', 'pagecore' )
		);
		echo '</div>';

		echo '<div class="pcd-type">';
		printf( '<span class="pcd-display"><span class="pcd-aa">Aa</span><span class="pcd-label">%s</span></span>', esc_html( $head ) );
		printf(
			'<span class="pcd-body"><span>%s</span><span class="pcd-label">%s</span></span>',
			esc_html__( 'Body text at the size and leading this style asks for, so the rhythm is the real one.', 'pagecore' ),
			esc_html( $body )
		);
		echo '</div>';

		echo '<div class="pcd-foot"><span class="pcd-fonts">';
		printf( '<span class="pcd-font-head">%s</span>', esc_html( $head ) );
		if ( $body !== $head ) {
			printf( '<span class="pcd-font-body">%s</span>', esc_html( $body ) );
		}
		echo '</span><span class="pcd-swatches"><i class="s1"></i><i class="s2"></i><i class="s3"></i></span></div>';

		echo '</div>';
	}

	/**
	 * The first family in a font stack, for a style that lists no fonts.
	 *
	 * @param string $stack CSS font-family value.
	 * @return string
	 */
	private function family_name( $stack ) {
		$first = trim( (string) strtok( (string) $stack, ',' ), " \t\"'" );

		return in_array( $first, array( 'serif', 'sans-serif', 'system-ui', 'Georgia' ), true ) ? '' : $first;
	}

	/**
	 * Which tier the Library is filtered to, if any.
	 *
	 * @return string '' | free | pro
	 */
	private function tier_filter() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$tier = isset( $_GET['tier'] ) ? sanitize_key( wp_unslash( $_GET['tier'] ) ) : '';

		return in_array( $tier, array( 'free', 'pro' ), true ) ? $tier : '';
	}

	/**
	 * Mark a card as premium.
	 *
	 * Deliberately below the hover overlay rather than above it, so it never
	 * competes with the delete control that shares the same corner.
	 *
	 * @param array $entry Catalogue entry or imported record.
	 * @return void
	 */
	private function render_pro_mark( $entry ) {
		if ( 'pro' !== Style_Library::tier( $entry ) ) {
			return;
		}

		printf(
			'<span class="pagecore-style-pro" title="%s">%s</span>',
			esc_attr__( 'Included with PageCore Pro', 'pagecore' ),
			esc_html_x( 'PRO', 'premium style marker', 'pagecore' )
		);
	}

	/**
	 * Which style the Fonts tab is filtered to, if any.
	 *
	 * @param array $imported Imported styles.
	 * @return string
	 */
	private function font_filter( array $imported ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$slug = isset( $_GET['style'] ) ? sanitize_key( wp_unslash( $_GET['style'] ) ) : '';

		return isset( $imported[ $slug ] ) ? $slug : '';
	}

	/**
	 * The font slugs one style asks for.
	 *
	 * @param string $slug Style slug.
	 * @return array
	 */
	private function fonts_of( $slug ) {
		$imported = Style_Library::imported();
		$families = isset( $imported[ $slug ]['tokens']['fontFamilies'] )
			? $imported[ $slug ]['tokens']['fontFamilies']
			: array();

		return is_array( $families ) ? array_keys( $families ) : array();
	}

	/**
	 * Whether the site is dark as it stands.
	 *
	 * Read from the background colour of the palette in use, which is the active
	 * style's, the theme's own, or the owner's edits to either.
	 *
	 * @return bool|null Null when it cannot be told.
	 */
	private function site_is_dark() {
		foreach ( (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) ) as $colour ) {
			if ( isset( $colour['slug'], $colour['color'] ) && 'pc-background' === $colour['slug'] ) {
				return Style_Library::is_dark( $colour['color'] );
			}
		}

		return null;
	}

	/**
	 * What to confirm before setting a style of the opposite tone.
	 *
	 * A switch between a light and a dark style changes every colour, while photo
	 * overlays, text on photos and backgrounds stay as they were designed for the
	 * current one. The owner hears that before the switch, not after.
	 *
	 * @param array     $style     Imported style.
	 * @param bool|null $site_dark Whether the site is dark now.
	 * @return string The message, or '' when the tone stays the same.
	 */
	private function tone_warning( array $style, $site_dark ) {
		$colour     = isset( $style['tokens']['colors']['palette']['pc-background'] )
			? Style_Library::token_value( $style['tokens']['colors']['palette']['pc-background'] )
			: null;
		$style_dark = Style_Library::is_dark( $colour );

		if ( null === $site_dark || null === $style_dark || $site_dark === $style_dark ) {
			return '';
		}

		$name = isset( $style['name'] ) ? (string) $style['name'] : '';

		if ( $style_dark ) {
			return sprintf(
				/* translators: %s: style name. */
				__( '"%s" is a dark style and your site is light. Every colour will change, but photo overlays, text on photos and backgrounds were designed for your current style and may need adjusting by hand. For a dark site, starting from a dark starter site gives the best result. Set it anyway?', 'pagecore' ),
				$name
			);
		}

		return sprintf(
			/* translators: %s: style name. */
			__( '"%s" is a light style and your site is dark. Every colour will change, but photo overlays, text on photos and backgrounds were designed for your current style and may need adjusting by hand. For a light site, starting from a light starter site gives the best result. Set it anyway?', 'pagecore' ),
			$name
		);
	}

	/**
	 * Show and clear whatever the last action left to say.
	 *
	 * @return void
	 */
	private function render_notice() {
		$key    = 'pagecore_site_styles_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( ! is_array( $notice ) || ! isset( $notice['message'] ) ) {
			return;
		}

		delete_transient( $key );

		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( in_array( $notice['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info' ),
			esc_html( $notice['message'] )
		);
	}

	/* ---------------------------------------------------------------------
	 * Handlers
	 * ------------------------------------------------------------------ */

	/**
	 * Check the request and return the style slug it names.
	 *
	 * @param string $action Nonce action.
	 * @return string
	 */
	private function guard( $action ) {
		check_admin_referer( $action );

		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'Your account does not have permission to change this site\'s styles.', 'pagecore' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		return isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
	}

	/**
	 * Did the request ask for the editor's own changes to be cleared?
	 *
	 * @return bool
	 */
	private function wants_clear() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by guard().
		return isset( $_POST['clear_overrides'] ) && '1' === sanitize_key( wp_unslash( $_POST['clear_overrides'] ) );
	}

	/**
	 * Copy a style into My Styles and fetch its fonts.
	 *
	 * @return void
	 */
	public function handle_import() {
		$slug     = $this->guard( 'pagecore_style_import' );
		$imported = Style_Library::import( $slug );

		if ( is_wp_error( $imported ) ) {
			$this->finish( 'error', $imported->get_error_message(), 'library' );
		}

		$fonts = Style_Fonts::install( $imported['tokens'] );

		$message = sprintf(
			/* translators: %s: style name. */
			__( '"%s" was imported.', 'pagecore' ),
			$imported['name']
		);

		if ( $fonts['fetched'] ) {
			$message .= ' ' . sprintf(
				/* translators: %s: number of font files. */
				_n( '%s font file was downloaded.', '%s font files were downloaded.', $fonts['fetched'], 'pagecore' ),
				number_format_i18n( $fonts['fetched'] )
			);
		}

		if ( $fonts['failed'] ) {
			$message .= ' ' . sprintf(
				/* translators: %s: number of font files. */
				_n(
					'%s font file could not be downloaded, so that font will fall back to another.',
					'%s font files could not be downloaded, so those fonts will fall back to others.',
					count( $fonts['failed'] ),
					'pagecore'
				),
				number_format_i18n( count( $fonts['failed'] ) )
			);
		}

		$this->finish( $fonts['failed'] ? 'warning' : 'success', $message, 'my-styles' );
	}

	/**
	 * Make a style the site's style.
	 *
	 * @return void
	 */
	public function handle_activate() {
		$slug = $this->guard( 'pagecore_style_activate' );

		if ( ! Style_Library::is_imported( $slug ) ) {
			$this->finish( 'error', __( 'That style is not in My Styles.', 'pagecore' ), 'my-styles' );
		}

		update_option( Style_Library::ACTIVE_OPTION, $slug, false );

		$cleared     = false;
		$from_import = false;

		if ( $this->wants_clear() ) {
			$from_import = Style_Applier::user_overrides()['imported'];
			Style_Applier::clear_user_overrides();
			$cleared = true;
		}

		Style_Applier::flush();

		$imported = Style_Library::imported();
		$message  = sprintf(
			/* translators: %s: style name. */
			__( '"%s" is now the site\'s style.', 'pagecore' ),
			isset( $imported[ $slug ]['name'] ) ? $imported[ $slug ]['name'] : $slug
		);

		if ( $cleared ) {
			$message .= ' ' . ( $from_import
				? __( 'The starter site\'s editor design was reset so it shows fully.', 'pagecore' )
				: __( 'Your own editor changes were reset so it shows fully.', 'pagecore' ) );
		}

		$this->finish( 'success', $message, 'my-styles' );
	}

	/**
	 * Remove an imported style.
	 *
	 * @return void
	 */
	public function handle_delete() {
		$slug     = $this->guard( 'pagecore_style_delete' );
		$imported = Style_Library::imported();
		$name     = isset( $imported[ $slug ]['name'] ) ? $imported[ $slug ]['name'] : $slug;
		$was      = Style_Library::active_slug() === $slug;

		Style_Library::forget( $slug );
		Style_Applier::flush();

		$message = sprintf(
			/* translators: %s: style name. */
			__( '"%s" was removed from My Styles.', 'pagecore' ),
			$name
		);

		if ( $was ) {
			$message .= ' ' . __( 'It was the site\'s style, so the site is back on the theme\'s own.', 'pagecore' );
		}

		$message .= ' ' . __( 'Its fonts are still on the Fonts tab.', 'pagecore' );

		$this->finish( 'success', $message, 'my-styles' );
	}

	/**
	 * Stop using any style.
	 *
	 * @return void
	 */
	public function handle_reset() {
		$this->guard( 'pagecore_style_reset' );

		delete_option( Style_Library::ACTIVE_OPTION );

		$message = __( 'The site is back on the theme\'s own styles.', 'pagecore' );

		if ( $this->wants_clear() ) {
			$from_import = Style_Applier::user_overrides()['imported'];
			Style_Applier::clear_user_overrides();
			$message .= ' ' . ( $from_import
				? __( 'The starter site\'s editor design was reset too.', 'pagecore' )
				: __( 'Your own editor changes were reset too.', 'pagecore' ) );
		}

		Style_Applier::flush();

		$this->finish( 'success', $message, 'my-styles' );
	}

	/**
	 * Delete a downloaded font.
	 *
	 * @return void
	 */
	public function handle_font_delete() {
		$slug     = $this->guard( 'pagecore_style_font_delete' );
		$registry = Style_Fonts::registry();
		$name     = isset( $registry[ $slug ]['name'] ) ? $registry[ $slug ]['name'] : $slug;
		$result   = Style_Fonts::remove( $slug );

		if ( null === $result ) {
			$this->finish( 'error', __( 'That font is not installed.', 'pagecore' ), 'fonts' );
		}

		Style_Applier::flush();

		if ( $result['left'] ) {
			$this->finish(
				'error',
				sprintf(
					/* translators: 1: font name, 2: number of files. */
					_n(
						'%1$s could not be fully deleted: %2$s file could not be removed from the server. It is still on the Fonts tab, so you can try again.',
						'%1$s could not be fully deleted: %2$s files could not be removed from the server. It is still on the Fonts tab, so you can try again.',
						$result['left'],
						'pagecore'
					),
					$name,
					number_format_i18n( $result['left'] )
				),
				'fonts'
			);
		}

		$this->finish(
			'success',
			sprintf(
				/* translators: 1: font name, 2: number of files. */
				_n( '%1$s was deleted, removing %2$s file.', '%1$s was deleted, removing %2$s files.', $result['removed'], 'pagecore' ),
				$name,
				number_format_i18n( $result['removed'] )
			),
			'fonts'
		);
	}

	/**
	 * Report and return to the screen.
	 *
	 * @param string $type    Notice type.
	 * @param string $message Message.
	 * @param string $tab     Tab to land on.
	 * @return void
	 */
	private function finish( $type, $message, $tab ) {
		set_transient(
			'pagecore_site_styles_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);

		wp_safe_redirect( $this->tab_url( $tab ) );
		exit;
	}
}
