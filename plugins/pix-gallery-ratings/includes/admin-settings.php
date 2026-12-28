<?php
/**
 * Admin settings page: Settings -> Pix Ratings.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the shared top-level "Pix Gallery" menu and plugin submenus.
 *
 * Priority contract (shared with the Pix Gallery theme):
 * - 9:  Register top-level `pix-gallery` menu if not yet registered.
 * - 10: Register Overview submenu (`pix-gallery`) guarded by PIX_ADMIN_OVERVIEW_REGISTERED.
 * - 11: Register plugin "Ratings & Content" submenu (`pix-gallery-ratings`).
 * - 12: Theme registers "Theme Settings" submenu (`pix-gallery-theme`).
 * - 20: Append direct front-end shortcut links (Review Queue, Roles & Permissions).
 */
function pix_register_admin_menu_top_level(): void {
	if ( ! empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) ) {
		return;
	}

	$is_admin    = current_user_can( 'manage_options' );
	$can_roles   = function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles();
	$can_approve = function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();

	if ( $is_admin ) {
		$cap = 'manage_options';
	} elseif ( $can_roles ) {
		$cap = 'pix_manage_roles';
	} elseif ( $can_approve ) {
		$cap = 'pix_approve_artworks';
	} else {
		$cap = 'manage_options';
	}

	$menu_title = __( 'Pix Gallery', 'pix-gallery-ratings' );
	if ( $can_approve && function_exists( 'pix_get_pending_review_count' ) ) {
		$pending = pix_get_pending_review_count();
		if ( $pending > 0 ) {
			$menu_title .= ' <span class="awaiting-mod count-' . $pending . '"><span class="pending-count">' . number_format_i18n( $pending ) . '</span></span>';
		}
	}

	add_menu_page(
		__( 'Pix Gallery', 'pix-gallery-ratings' ),
		$menu_title,
		$cap,
		'pix-gallery',
		'pix_ratings_render_admin_overview_page',
		'dashicons-images-alt2',
		26
	);
}
add_action( 'admin_menu', 'pix_register_admin_menu_top_level', 9 );

/**
 * Register Overview submenu under Pix Gallery.
 */
function pix_register_admin_overview_submenu(): void {
	if ( defined( 'PIX_ADMIN_OVERVIEW_REGISTERED' ) ) {
		return;
	}
	define( 'PIX_ADMIN_OVERVIEW_REGISTERED', true );

	add_submenu_page(
		'pix-gallery',
		__( 'Pix Gallery Overview', 'pix-gallery-ratings' ),
		__( 'Overview', 'pix-gallery-ratings' ),
		'manage_options',
		'pix-gallery',
		'pix_ratings_render_admin_overview_page'
	);
}
add_action( 'admin_menu', 'pix_register_admin_overview_submenu', 10 );

/**
 * Register Ratings & Content submenu under Pix Gallery.
 */
function pix_register_settings_page(): void {
	add_submenu_page(
		'pix-gallery',
		__( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ),
		__( 'Ratings & Content', 'pix-gallery-ratings' ),
		'manage_options',
		'pix-gallery-ratings',
		'pix_render_settings_page'
	);
}
add_action( 'admin_menu', 'pix_register_settings_page', 11 );

/**
 * Append front-end Review Queue and Roles & Permissions shortcut links under Pix Gallery.
 * Appending directly to $submenu preserves absolute URLs in wp-admin/menu-header.php.
 */
function pix_register_admin_frontend_shortcuts(): void {
	global $submenu;
	if ( empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) ) {
		return;
	}
	if ( ! isset( $submenu['pix-gallery'] ) || ! is_array( $submenu['pix-gallery'] ) ) {
		$submenu['pix-gallery'] = array();
	}

	$is_admin = current_user_can( 'manage_options' );

	if ( function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() && function_exists( 'pix_get_upload_page_url' ) ) {
		$upload_url = pix_get_upload_page_url();
		if ( '' !== $upload_url ) {
			$submenu['pix-gallery'][] = array(
				__( 'Upload Artwork', 'pix-gallery-ratings' ),
				$is_admin ? 'manage_options' : 'pix_upload_artworks',
				esc_url( $upload_url ),
				__( 'Upload Artwork', 'pix-gallery-ratings' ),
			);
		}
	}

	if ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() && function_exists( 'pix_get_review_page_url' ) ) {
		$review_url = pix_get_review_page_url();
		if ( '' !== $review_url ) {
			$review_label = __( 'Review Queue', 'pix-gallery-ratings' );
			if ( function_exists( 'pix_get_pending_review_count' ) ) {
				$pending = pix_get_pending_review_count();
				if ( $pending > 0 ) {
					$review_label .= ' <span class="awaiting-mod count-' . $pending . '"><span class="pending-count">' . number_format_i18n( $pending ) . '</span></span>';
				}
			}
			$submenu['pix-gallery'][] = array(
				$review_label,
				$is_admin ? 'manage_options' : 'pix_approve_artworks',
				esc_url( $review_url ),
				__( 'Review Queue', 'pix-gallery-ratings' ),
			);
		}
	}

	if ( function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles() && function_exists( 'pix_get_roles_page_url' ) ) {
		$roles_url = pix_get_roles_page_url();
		if ( '' !== $roles_url ) {
			$submenu['pix-gallery'][] = array(
				__( 'Roles & Permissions', 'pix-gallery-ratings' ),
				$is_admin ? 'manage_options' : 'pix_manage_roles',
				esc_url( $roles_url ),
				__( 'Roles & Permissions', 'pix-gallery-ratings' ),
			);
		}
	}
}
add_action( 'admin_menu', 'pix_register_admin_frontend_shortcuts', 20 );

/**
 * Redirect legacy Settings -> Pix Ratings URL to the new Pix Gallery -> Ratings & Content page.
 */
function pix_redirect_legacy_settings_url(): void {
	global $pagenow;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && 'pix-gallery-ratings' === sanitize_key( (string) wp_unslash( $_GET['page'] ) ) && current_user_can( 'manage_options' ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=pix-gallery-ratings' ) );
		exit;
	}
}
add_action( 'admin_init', 'pix_redirect_legacy_settings_url' );

/**
 * Register plugin settings with sanitization callbacks.
 */
function pix_register_settings(): void {
	register_setting(
		'pix_ratings_settings_group',
		'pix_guest_max_rating',
		array(
			'type'              => 'string',
			'default'           => 'pg-13',
			'sanitize_callback' => static function ( $value ): string {
				$levels = pix_get_rating_levels();
				$slug   = sanitize_key( (string) $value );
				if ( ! isset( $levels[ $slug ] ) ) {
					return 'pg-13';
				}
				// Explicit tiers (MA, MA-Scat) are always restricted to logged-in accounts.
				return pix_is_explicit_rating( $slug ) ? 'r' : $slug;
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_default_user_max_rating',
		array(
			'type'              => 'string',
			'default'           => 'pg-13',
			'sanitize_callback' => static function ( $value ): string {
				$levels = pix_get_rating_levels();
				$slug   = sanitize_key( (string) $value );
				return isset( $levels[ $slug ] ) ? $slug : 'pg-13';
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_default_user_ma_mode',
		array(
			'type'              => 'string',
			'default'           => 'disabled',
			'sanitize_callback' => static function ( $value ): string {
				$modes = pix_get_ma_modes();
				$mode  = sanitize_key( (string) $value );
				return isset( $modes[ $mode ] ) ? $mode : 'disabled';
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_blur_radius',
		array(
			'type'              => 'integer',
			'default'           => 24,
			'sanitize_callback' => static function ( $value ): int {
				return max( 8, min( 60, absint( $value ) ) );
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_preferences_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_bookmarks_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_upload_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_explore_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_review_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_roles_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_default_ai_agent',
		array(
			'type'              => 'string',
			'default'           => 'auto',
			'sanitize_callback' => static function ( $value ): string {
				$clean = sanitize_key( (string) $value );
				return '' !== $clean ? $clean : 'auto';
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_ai_warn_min_rating',
		array(
			'type'              => 'string',
			'default'           => 'ma',
			'sanitize_callback' => static function ( $value ): string {
				$clean = sanitize_key( (string) $value );
				if ( 'never' === $clean ) {
					return 'never';
				}
				$levels = pix_get_rating_levels();
				return isset( $levels[ $clean ] ) ? $clean : 'ma';
			},
		)
	);
}
add_action( 'admin_init', 'pix_register_settings' );

/**
 * Render the Pix Gallery -> Overview hub page (shown when plugin is active).
 */
function pix_ratings_render_admin_overview_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$counts        = wp_count_posts( 'post' );
	$published     = ( is_object( $counts ) && isset( $counts->publish ) ) ? (int) $counts->publish : 0;
	$pending       = ( is_object( $counts ) && isset( $counts->pending ) ) ? (int) $counts->pending : 0;
	$theme_active  = defined( 'PIX_THEME_VERSION' );
	$levels        = pix_get_rating_levels();
	$guest_max     = pix_get_guest_max_rating();
	$default_max   = sanitize_key( (string) get_option( 'pix_default_user_max_rating', 'pg-13' ) );
	$guest_label   = isset( $levels[ $guest_max ]['label'] ) ? $levels[ $guest_max ]['label'] : strtoupper( $guest_max );
	$default_label = isset( $levels[ $default_max ]['label'] ) ? $levels[ $default_max ]['label'] : strtoupper( $default_max );
	$ai_agent      = function_exists( 'pix_get_effective_ai_agent' ) ? pix_get_effective_ai_agent( get_current_user_id() ) : array( 'label' => __( 'Unavailable', 'pix-gallery-ratings' ), 'available' => false );
	$review_url    = function_exists( 'pix_get_review_page_url' ) ? pix_get_review_page_url() : '';
	$upload_url    = function_exists( 'pix_get_upload_page_url' ) ? pix_get_upload_page_url() : '';
	$roles_url     = function_exists( 'pix_get_roles_page_url' ) ? pix_get_roles_page_url() : '';
	$prefs_url     = function_exists( 'pix_get_preferences_page_url' ) ? pix_get_preferences_page_url() : '';
	$bookmarks_url = function_exists( 'pix_get_bookmarks_page_url' ) ? pix_get_bookmarks_page_url() : '';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Pix Gallery', 'pix-gallery-ratings' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Unified hub for your Pix Gallery plugin and theme settings, review queue, and role management.', 'pix-gallery-ratings' ); ?></p>

		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:16px;margin-top:20px;max-width:1100px;">
			<div style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:18px 20px;">
				<h2 style="margin:0 0 6px;font-size:15px;">
					<?php esc_html_e( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ); ?>
					<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;background:#edfaef;color:#007017;border:1px solid #b8e6bf;">
						<?php
						/* translators: %s: Plugin version */
						printf( esc_html__( 'Active v%s', 'pix-gallery-ratings' ), esc_html( PIX_RATINGS_VERSION ) );
						?>
					</span>
				</h2>
				<p style="margin:0 0 14px;color:#50575e;">
					<?php esc_html_e( 'Age ratings (G through MA-Scat), AI origin tags, blur controls, bookmarks, review queue, and granular role permissions.', 'pix-gallery-ratings' ); ?>
				</p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-ratings' ) ); ?>">
					<?php esc_html_e( 'Ratings & Content Settings', 'pix-gallery-ratings' ); ?>
				</a>
			</div>

			<div style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:18px 20px;">
				<h2 style="margin:0 0 6px;font-size:15px;">
					<?php esc_html_e( 'Pix Gallery Theme', 'pix-gallery-ratings' ); ?>
					<?php if ( $theme_active ) : ?>
						<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;background:#edfaef;color:#007017;border:1px solid #b8e6bf;">
							<?php
							/* translators: %s: Theme version */
							printf( esc_html__( 'Active v%s', 'pix-gallery-ratings' ), esc_html( PIX_THEME_VERSION ) );
							?>
						</span>
					<?php else : ?>
						<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;background:#f0f0f1;color:#50575e;border:1px solid #c3c4c7;">
							<?php esc_html_e( 'Not active', 'pix-gallery-ratings' ); ?>
						</span>
					<?php endif; ?>
				</h2>
				<?php if ( $theme_active ) : ?>
					<p style="margin:0 0 14px;color:#50575e;">
						<?php esc_html_e( 'Configure default color mode, fullscreen slideshow behavior, and guest-safe SEO/ImageObject schema.', 'pix-gallery-ratings' ); ?>
					</p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-theme' ) ); ?>">
						<?php esc_html_e( 'Theme Settings', 'pix-gallery-ratings' ); ?>
					</a>
				<?php else : ?>
					<p style="margin:0 0 14px;color:#50575e;">
						<?php esc_html_e( 'The companion Pix Gallery theme is not currently active. Content ratings and shortcodes continue to work with any WordPress theme.', 'pix-gallery-ratings' ); ?>
					</p>
					<a class="button" href="<?php echo esc_url( admin_url( 'themes.php' ) ); ?>">
						<?php esc_html_e( 'Manage Themes', 'pix-gallery-ratings' ); ?>
					</a>
				<?php endif; ?>
			</div>

			<div style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:18px 20px;">
				<h2 style="margin:0 0 10px;font-size:15px;"><?php esc_html_e( 'Gallery Snapshot', 'pix-gallery-ratings' ); ?></h2>
				<ul style="margin:0;padding-left:18px;color:#3c434a;line-height:1.9;">
					<li><strong><?php echo esc_html( number_format_i18n( $published ) ); ?></strong> <?php esc_html_e( 'published artworks', 'pix-gallery-ratings' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $pending ) ); ?></strong> <?php esc_html_e( 'pending review', 'pix-gallery-ratings' ); ?></li>
					<li><?php esc_html_e( 'Guest max rating:', 'pix-gallery-ratings' ); ?> <strong><?php echo esc_html( $guest_label ); ?></strong></li>
					<li><?php esc_html_e( 'New-user default:', 'pix-gallery-ratings' ); ?> <strong><?php echo esc_html( $default_label ); ?></strong></li>
					<li>
						<?php esc_html_e( 'AI agent:', 'pix-gallery-ratings' ); ?>
						<strong><?php echo esc_html( $ai_agent['available'] ? $ai_agent['label'] : __( 'Not configured', 'pix-gallery-ratings' ) ); ?></strong>
					</li>
				</ul>
			</div>

			<div style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:18px 20px;">
				<h2 style="margin:0 0 10px;font-size:15px;"><?php esc_html_e( 'Quick Links', 'pix-gallery-ratings' ); ?></h2>
				<div style="display:flex;flex-wrap:wrap;gap:8px;">
					<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery-ratings' ); ?></a>
					<?php if ( '' !== $upload_url && function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( $upload_url ); ?>"><?php esc_html_e( 'Upload Artwork', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $review_url ) : ?>
						<a class="button" href="<?php echo esc_url( $review_url ); ?>"><?php esc_html_e( 'Review Queue', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $roles_url ) : ?>
						<a class="button" href="<?php echo esc_url( $roles_url ); ?>"><?php esc_html_e( 'Roles & Permissions', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $prefs_url ) : ?>
						<a class="button" href="<?php echo esc_url( $prefs_url ); ?>"><?php esc_html_e( 'Preferences Page', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $bookmarks_url ) : ?>
						<a class="button" href="<?php echo esc_url( $bookmarks_url ); ?>"><?php esc_html_e( 'Bookmarks Page', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( $theme_active ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>"><?php esc_html_e( 'Customize Theme', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php
			$cache_cfg        = function_exists( 'pix_get_cache_config' ) ? pix_get_cache_config() : array( 'enabled' => false, 'enabled_locked' => false, 'audience' => 'all' );
			$cache_enabled    = ! empty( $cache_cfg['enabled'] );
			$cache_persistent = function_exists( 'pix_is_persistent_object_cache' ) && pix_is_persistent_object_cache();
			$cache_snap       = function_exists( 'pix_get_cache_dashboard_snapshot' ) ? pix_get_cache_dashboard_snapshot() : null;
			$cache_gen        = is_array( $cache_snap ) ? (int) $cache_snap['generation'] : ( function_exists( 'pix_get_cache_generation' ) ? pix_get_cache_generation() : 1 );
			$cache_hit_pct    = is_array( $cache_snap ) ? (float) $cache_snap['stats']['hit_rate_pct'] : 0.0;
			$cache_lookups    = is_array( $cache_snap ) ? (int) $cache_snap['stats']['total_lookups'] : 0;
			$purge_url        = function_exists( 'pix_get_purge_cache_url' ) ? pix_get_purge_cache_url() : '';
			$toggle_url       = function_exists( 'pix_get_toggle_cache_url' ) ? pix_get_toggle_cache_url() : '';
			$cache_page_url   = admin_url( 'admin.php?page=pix-gallery-cache' );
			?>
			<div style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:18px 20px;">
				<h2 style="margin:0 0 6px;font-size:15px;">
					<?php esc_html_e( 'Cache & Performance', 'pix-gallery-ratings' ); ?>
					<?php if ( $cache_enabled && 'guests' === $cache_cfg['audience'] ) : ?>
						<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;background:#fcf9e8;color:#996800;border:1px solid #f0e3a2;">
							<?php esc_html_e( 'Guests Only', 'pix-gallery-ratings' ); ?>
						</span>
					<?php elseif ( $cache_enabled ) : ?>
						<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;background:#edfaef;color:#007017;border:1px solid #b8e6bf;">
							<?php esc_html_e( 'Active', 'pix-gallery-ratings' ); ?>
						</span>
					<?php else : ?>
						<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;background:#fcf0f1;color:#b32d2e;border:1px solid #f1b6b8;">
							<?php esc_html_e( 'Disabled', 'pix-gallery-ratings' ); ?>
						</span>
					<?php endif; ?>
				</h2>
				<ul style="margin:8px 0 14px;padding-left:18px;color:#3c434a;line-height:1.8;">
					<li>
						<?php esc_html_e( 'Backend:', 'pix-gallery-ratings' ); ?>
						<strong>
							<?php
							echo esc_html(
								$cache_persistent
									? __( 'Persistent Object Cache (Redis / Memcached)', 'pix-gallery-ratings' )
									: __( 'In-Request + Browser ETag', 'pix-gallery-ratings' )
							);
							?>
						</strong>
					</li>
					<li>
						<?php esc_html_e( 'Hit rate:', 'pix-gallery-ratings' ); ?>
						<strong>
							<?php
							printf(
								/* translators: 1: Percentage, 2: Total lookups */
								esc_html__( '%1$s%% (%2$s lookups)', 'pix-gallery-ratings' ),
								esc_html( number_format( $cache_hit_pct, 1 ) ),
								esc_html( number_format_i18n( $cache_lookups ) )
							);
							?>
						</strong>
					</li>
					<li>
						<?php esc_html_e( 'Cache generation:', 'pix-gallery-ratings' ); ?>
						<strong>#<?php echo esc_html( (string) $cache_gen ); ?></strong>
					</li>
				</ul>
				<div style="display:flex;flex-wrap:wrap;gap:8px;">
					<a class="button button-primary" href="<?php echo esc_url( $cache_page_url ); ?>">
						<?php esc_html_e( 'Cache Dashboard', 'pix-gallery-ratings' ); ?>
					</a>
					<?php if ( '' !== $purge_url ) : ?>
						<a class="button button-secondary" href="<?php echo esc_url( $purge_url ); ?>">
							<?php esc_html_e( 'Purge Cache', 'pix-gallery-ratings' ); ?>
						</a>
					<?php endif; ?>
					<?php if ( '' !== $toggle_url && empty( $cache_cfg['enabled_locked'] ) ) : ?>
						<a class="button" href="<?php echo esc_url( $toggle_url ); ?>">
							<?php echo $cache_enabled ? esc_html__( 'Disable', 'pix-gallery-ratings' ) : esc_html__( 'Enable', 'pix-gallery-ratings' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Render the Pix Gallery -> Ratings & Content settings page.
 */
function pix_render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$levels            = pix_get_rating_levels();
	$modes             = pix_get_ma_modes();
	$guest_max         = pix_get_guest_max_rating();
	$default_user_max  = sanitize_key( (string) get_option( 'pix_default_user_max_rating', 'pg-13' ) );
	$default_user_mode = sanitize_key( (string) get_option( 'pix_default_user_ma_mode', 'disabled' ) );
	$blur_radius       = (int) get_option( 'pix_blur_radius', 24 );
	$prefs_page_id     = absint( get_option( 'pix_preferences_page_id', 0 ) );
	$bookmarks_page_id = absint( get_option( 'pix_bookmarks_page_id', 0 ) );
	$review_page_id    = absint( get_option( 'pix_review_page_id', 0 ) );
	$upload_page_id    = absint( get_option( 'pix_upload_page_id', 0 ) );
	$explore_page_id   = absint( get_option( 'pix_explore_page_id', 0 ) );
	$explore_url       = function_exists( 'pix_get_explore_page_url' ) ? pix_get_explore_page_url() : '';
	$upload_url        = function_exists( 'pix_get_upload_page_url' ) ? pix_get_upload_page_url() : '';
	$roles_page_id     = absint( get_option( 'pix_roles_page_id', 0 ) );
	$roles_url         = function_exists( 'pix_get_roles_page_url' ) ? pix_get_roles_page_url() : '';
	$default_ai_agent  = pix_get_site_default_ai_agent();
	$ai_warn_min       = pix_get_ai_warn_min_rating();
	$ai_providers      = pix_get_registered_ai_providers();
	$prefs_url         = pix_get_preferences_page_url();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ); ?></h1>
		<p>
			<?php
			printf(
				/* translators: %s: Link to front-end preferences page */
				wp_kses_post( __( 'Logged-in users manage their own rating ceiling and MA blur mode on their <a href="%s">Preferences page</a> or in <strong>Users &rarr; Profile</strong>.', 'pix-gallery-ratings' ) ),
				esc_url( $prefs_url )
			);
			?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'pix_ratings_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="pix_guest_max_rating"><?php esc_html_e( 'Guest Maximum Rating', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_guest_max_rating" id="pix_guest_max_rating">
							<?php foreach ( $levels as $slug => $meta ) : ?>
								<?php if ( pix_is_explicit_rating( $slug ) ) { continue; } ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $guest_max, $slug ); ?>>
									<?php echo esc_html( $meta['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Logged-out visitors can see up to this level. MA (Explicit) always requires sign-in.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_default_user_max_rating"><?php esc_html_e( 'Default New-User Rating', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_default_user_max_rating" id="pix_default_user_max_rating">
							<?php foreach ( $levels as $slug => $meta ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $default_user_max, $slug ); ?>>
									<?php echo esc_html( $meta['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Initial rating ceiling for logged-in accounts that have not saved preferences yet.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_default_user_ma_mode"><?php esc_html_e( 'Default New-User MA Display', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_default_user_ma_mode" id="pix_default_user_ma_mode">
							<?php foreach ( $modes as $mode_key => $mode_meta ) : ?>
								<option value="<?php echo esc_attr( $mode_key ); ?>" <?php selected( $default_user_mode, $mode_key ); ?>>
									<?php echo esc_html( $mode_meta['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Initial MA display behavior before a user chooses their own preference.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_blur_radius"><?php esc_html_e( 'Blur Radius (px)', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<input
							type="number"
							name="pix_blur_radius"
							id="pix_blur_radius"
							value="<?php echo esc_attr( (string) $blur_radius ); ?>"
							min="8"
							max="60"
							step="1"
							class="small-text"
						/>
						<p class="description">
							<?php esc_html_e( 'Strength of CSS blur on MA images when blurred by default (8–60px, default 24px).', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_preferences_page_id"><?php esc_html_e( 'Preferences Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_preferences_page_id',
								'id'                => 'pix_preferences_page_id',
								'selected'          => $prefs_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_content_preferences] shortcode (falls back to slug "preferences").', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_bookmarks_page_id"><?php esc_html_e( 'Bookmarks Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_bookmarks_page_id',
								'id'                => 'pix_bookmarks_page_id',
								'selected'          => $bookmarks_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_bookmarks] shortcode (falls back to slug "bookmarks").', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_upload_page_id"><?php esc_html_e( 'Upload Artwork Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_upload_page_id',
								'id'                => 'pix_upload_page_id',
								'selected'          => $upload_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						if ( '' !== $upload_url ) :
							?>
							<a class="button button-secondary" style="margin-left:8px;" href="<?php echo esc_url( $upload_url ); ?>">
								<?php esc_html_e( 'Open Upload Page →', 'pix-gallery-ratings' ); ?>
							</a>
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_upload_artwork] shortcode (falls back to slug "upload"). Grant the "Upload Artworks (Web UI)" capability in the Role Manager to allow access.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_explore_page_id"><?php esc_html_e( 'Explore Directory Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_explore_page_id',
								'id'                => 'pix_explore_page_id',
								'selected'          => $explore_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						if ( '' !== $explore_url ) :
							?>
							<a class="button button-secondary" style="margin-left:8px;" href="<?php echo esc_url( $explore_url ); ?>">
								<?php esc_html_e( 'Open Explore →', 'pix-gallery-ratings' ); ?>
							</a>
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_explore] shortcode for browsing categories, series, AI models, and tags with viewer-safe counts.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_review_page_id"><?php esc_html_e( 'Review Queue Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_review_page_id',
								'id'                => 'pix_review_page_id',
								'selected'          => $review_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_review_queue] shortcode (falls back to slug "review"). Assign the "Artwork Reviewer" or "Gallery Moderator" role in the Role Manager to grant access.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_roles_page_id"><?php esc_html_e( 'Role Manager Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_roles_page_id',
								'id'                => 'pix_roles_page_id',
								'selected'          => $roles_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						if ( '' !== $roles_url ) :
							?>
							<a class="button button-secondary" style="margin-left:8px;" href="<?php echo esc_url( $roles_url ); ?>">
								<?php esc_html_e( 'Open Role Manager →', 'pix-gallery-ratings' ); ?>
							</a>
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_role_manager] shortcode (falls back to slug "roles"). Manage Pix roles, custom roles, custom permissions, and user assignments.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_default_ai_agent"><?php esc_html_e( 'Default AI Classification Agent', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_default_ai_agent" id="pix_default_ai_agent">
							<option value="auto" <?php selected( $default_ai_agent, 'auto' ); ?>>
								<?php esc_html_e( 'Auto (First Available Provider)', 'pix-gallery-ratings' ); ?>
							</option>
							<?php foreach ( $ai_providers as $prov ) : ?>
								<option value="<?php echo esc_attr( $prov['id'] ); ?>" <?php selected( $default_ai_agent, $prov['id'] ); ?>>
									<?php
									echo esc_html(
										$prov['label'] . ' — ' . (
											$prov['supported']
												? __( 'Ready', 'pix-gallery-ratings' )
												: __( 'Not configured', 'pix-gallery-ratings' )
										)
									);
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Any WordPress AI Client provider plugin (Google/Gemini, Anthropic/Claude, OpenAI/ChatGPT, OpenRouter, etc.) configured in Settings → Connectors appears here automatically. Reviewers can override their own default on the Preferences page or in Users → Profile.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_ai_warn_min_rating"><?php esc_html_e( 'AI Agent Confirmation Warning', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						$level_keys    = array_keys( $levels );
						$highest_slug  = end( $level_keys );
						?>
						<select name="pix_ai_warn_min_rating" id="pix_ai_warn_min_rating">
							<option value="never" <?php selected( $ai_warn_min, 'never' ); ?>>
								<?php esc_html_e( 'Never warn (send all ratings immediately)', 'pix-gallery-ratings' ); ?>
							</option>
							<?php foreach ( $levels as $slug => $meta ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $ai_warn_min, $slug ); ?>>
									<?php
									if ( $slug === $highest_slug ) {
										/* translators: %s: Rating name */
										printf( esc_html__( '%s only', 'pix-gallery-ratings' ), esc_html( $meta['name'] ) );
									} else {
										/* translators: %s: Rating name */
										printf( esc_html__( '%s and above', 'pix-gallery-ratings' ), esc_html( $meta['name'] ) );
									}
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Show a confirmation popup (and require server confirmation) before sending artworks rated at or above this level to an external AI provider in the Review Queue.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Cache & Performance', 'pix-gallery-ratings' ); ?></th>
					<td>
						<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-cache' ) ); ?>">
							<?php esc_html_e( 'Open Cache & Performance Dashboard →', 'pix-gallery-ratings' ); ?>
						</a>
						<p class="description">
							<?php esc_html_e( 'Enable/disable caching, configure TTL, audience, channels, ETag/304, client storage, hover prefetch, and view live hit-rate & Redis telemetry.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<?php do_action( 'pix_ratings_settings_rows' ); ?>
			</table>
			<?php submit_button(); ?>
		</form>

		<hr />
		<h2><?php esc_html_e( 'Shortcodes', 'pix-gallery-ratings' ); ?></h2>
		<ul>
			<li><code>[pix_content_preferences]</code> &mdash; <?php esc_html_e( 'Front-end user rating & MA display preferences panel.', 'pix-gallery-ratings' ); ?></li>
			<li><code>[pix_bookmarks]</code> &mdash; <?php esc_html_e( 'Signed-in user saved artworks grid.', 'pix-gallery-ratings' ); ?></li>
			<li><code>[pix_upload_artwork]</code> &mdash; <?php esc_html_e( 'Custom front-end artwork uploader with drag-and-drop, PNG AI metadata extraction, ratings, tags, and optional AI reclassification.', 'pix-gallery-ratings' ); ?></li>
			<li><code>[pix_review_queue]</code> &mdash; <?php esc_html_e( 'Pending artwork approval wizard & bulk grid (requires Artwork Reviewer, Gallery Moderator, Editor, or Administrator role).', 'pix-gallery-ratings' ); ?></li>
			<li><code>[pix_role_manager]</code> &mdash; <?php esc_html_e( 'Front-end role, permission, custom capability, and user role management UI (requires Role Manager or Administrator access).', 'pix-gallery-ratings' ); ?></li>
		</ul>
	</div>
	<?php
}
