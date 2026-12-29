<?php
/**
 * Admin settings page: Settings -> Pix Ratings.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolve the lowest capability granting access to the top-level Pix Gallery wp-admin hub.
 */
function pix_get_admin_menu_capability(): string {
	if ( current_user_can( 'manage_options' ) ) {
		return 'manage_options';
	}
	if ( function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles() ) {
		return 'pix_manage_roles';
	}
	if ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() ) {
		return 'pix_approve_artworks';
	}
	if ( function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() ) {
		return 'pix_upload_artworks';
	}
	if ( function_exists( 'pix_current_user_can_view_audit_log' ) && pix_current_user_can_view_audit_log() ) {
		return 'pix_view_audit_log';
	}
	if ( current_user_can( 'manage_categories' ) ) {
		return 'manage_categories';
	}
	if ( current_user_can( 'edit_theme_options' ) ) {
		return 'edit_theme_options';
	}

	return 'manage_options';
}

/**
 * Register the shared top-level "Pix Gallery" menu and plugin submenus.
 *
 * Priority contract (shared with the Pix Gallery theme):
 * - 9:  Register top-level `pix-gallery` menu if not yet registered.
 * - 10: Register Overview submenu (`pix-gallery`) guarded by PIX_ADMIN_OVERVIEW_REGISTERED.
 * - 11: Plugin registers "Ratings & Content" submenu (`pix-gallery-ratings`).
 * - 12: Theme registers "Theme Settings" submenu (`pix-gallery-theme`).
 * - 13: Cache & Performance (`pix-gallery-cache`).
 * - 14: Tag Cleanup (`pix-gallery-taxonomy-tools`).
 * - 15: Audit Log (`pix-gallery-audit-log`).
 * - 16: Upload Artwork (`pix-gallery-upload`).
 * - 17: Review Queue (`pix-gallery-review`).
 * - 18: Roles & Permissions (`pix-gallery-roles`).
 */
function pix_register_admin_menu_top_level(): void {
	if ( ! empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) ) {
		return;
	}

	$cap         = pix_get_admin_menu_capability();
	$can_approve = function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();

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
		pix_get_admin_menu_capability(),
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
		'pix_google_ai_model',
		array(
			'type'              => 'string',
			'default'           => 'auto',
			'sanitize_callback' => static function ( $value ): string {
				$raw   = strtolower( trim( (string) $value ) );
				$clean = preg_replace( '/[^a-z0-9._\-]/', '', $raw ) ?? '';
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
	if ( ! current_user_can( pix_get_admin_menu_capability() ) ) {
		return;
	}

	$is_admin      = current_user_can( 'manage_options' );
	$can_theme     = current_user_can( 'edit_theme_options' );
	$can_cache     = function_exists( 'pix_current_user_can_manage_cache' ) && pix_current_user_can_manage_cache();
	$can_upload    = function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload();
	$can_approve   = function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();
	$can_roles     = function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles();
	$can_audit     = function_exists( 'pix_current_user_can_view_audit_log' ) && pix_current_user_can_view_audit_log();
	$can_tax       = current_user_can( 'manage_categories' );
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
	$prefs_url     = function_exists( 'pix_get_preferences_page_url' ) ? pix_get_preferences_page_url() : '';
	$explore_url   = function_exists( 'pix_get_explore_page_url' ) ? pix_get_explore_page_url() : '';
	$bookmarks_url = function_exists( 'pix_get_bookmarks_page_url' ) ? pix_get_bookmarks_page_url() : '';

	$cache_cfg        = function_exists( 'pix_get_cache_config' ) ? pix_get_cache_config() : array( 'enabled' => false, 'enabled_locked' => false, 'audience' => 'all' );
	$cache_enabled    = ! empty( $cache_cfg['enabled'] );
	$cache_persistent = function_exists( 'pix_is_persistent_object_cache' ) && pix_is_persistent_object_cache();
	$cache_snap       = function_exists( 'pix_get_cache_dashboard_snapshot' ) ? pix_get_cache_dashboard_snapshot() : null;
	$cache_gen        = is_array( $cache_snap ) ? (int) $cache_snap['generation'] : ( function_exists( 'pix_get_cache_generation' ) ? pix_get_cache_generation() : 1 );
	$cache_hit_pct    = is_array( $cache_snap ) ? (float) $cache_snap['stats']['hit_rate_pct'] : 0.0;
	$cache_lookups    = is_array( $cache_snap ) ? (int) $cache_snap['stats']['total_lookups'] : 0;
	$purge_url        = function_exists( 'pix_get_purge_cache_url' ) ? pix_get_purge_cache_url() : '';
	$toggle_url       = function_exists( 'pix_get_toggle_cache_url' ) ? pix_get_toggle_cache_url() : '';
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1>
					<?php esc_html_e( 'Pix Gallery', 'pix-gallery-ratings' ); ?>
					<span class="pix-admin-pill is-success">v<?php echo esc_html( PIX_RATINGS_VERSION ); ?></span>
				</h1>
				<p class="description"><?php esc_html_e( 'Unified hub for gallery settings, moderation tools, roles, caching, and artwork uploads.', 'pix-gallery-ratings' ); ?></p>
			</div>
			<div class="pix-admin-header-actions">
				<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery-ratings' ); ?></a>
				<?php if ( $can_upload ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-upload' ) ); ?>"><?php esc_html_e( 'Upload Artwork', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<div class="pix-admin-kpi-grid">
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Published Artworks', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format_i18n( $published ) ); ?></div>
			</div>
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Pending Review', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format_i18n( $pending ) ); ?></div>
			</div>
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Guest Ceiling / Default', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( $guest_label . ' / ' . $default_label ); ?></div>
			</div>
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Cache Hit Rate', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format( $cache_hit_pct, 1 ) . '%' ); ?></div>
				<div class="pix-admin-kpi-meta">
					<?php
					printf(
						/* translators: %s: Total lookups */
						esc_html__( '%s lookups', 'pix-gallery-ratings' ),
						esc_html( number_format_i18n( $cache_lookups ) )
					);
					?>
				</div>
			</div>
		</div>

		<div class="pix-admin-grid">
			<?php if ( $is_admin ) : ?>
				<div class="pix-admin-card">
					<h2>
						<?php esc_html_e( 'Ratings & Content', 'pix-gallery-ratings' ); ?>
						<span class="pix-admin-pill is-success"><?php printf( esc_html__( 'Active v%s', 'pix-gallery-ratings' ), esc_html( PIX_RATINGS_VERSION ) ); ?></span>
					</h2>
					<p><?php esc_html_e( 'Age ratings (G through MA-Scat), AI origin tags, blur controls, muted filters, AI agents, and page assignments.', 'pix-gallery-ratings' ); ?></p>
					<ul class="pix-admin-list">
						<li><?php esc_html_e( 'Guest max rating:', 'pix-gallery-ratings' ); ?> <strong><?php echo esc_html( $guest_label ); ?></strong></li>
						<li><?php esc_html_e( 'AI agent:', 'pix-gallery-ratings' ); ?> <strong><?php echo esc_html( $ai_agent['available'] ? $ai_agent['label'] : __( 'Not configured', 'pix-gallery-ratings' ) ); ?></strong></li>
					</ul>
					<div class="pix-admin-actions">
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-ratings' ) ); ?>">
							<?php esc_html_e( 'Ratings & Content Settings', 'pix-gallery-ratings' ); ?>
						</a>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $is_admin || $can_theme ) : ?>
				<div class="pix-admin-card">
					<h2>
						<?php esc_html_e( 'Pix Gallery Theme', 'pix-gallery-ratings' ); ?>
						<?php if ( $theme_active ) : ?>
							<span class="pix-admin-pill is-success"><?php printf( esc_html__( 'Active v%s', 'pix-gallery-ratings' ), esc_html( PIX_THEME_VERSION ) ); ?></span>
						<?php else : ?>
							<span class="pix-admin-pill is-neutral"><?php esc_html_e( 'Not active', 'pix-gallery-ratings' ); ?></span>
						<?php endif; ?>
					</h2>
					<?php if ( $theme_active ) : ?>
						<p><?php esc_html_e( 'Configure default color mode, gallery pagination, fullscreen slideshow behavior, and guest-safe SEO/ImageObject schema.', 'pix-gallery-ratings' ); ?></p>
						<div class="pix-admin-actions">
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-theme' ) ); ?>">
								<?php esc_html_e( 'Theme Settings', 'pix-gallery-ratings' ); ?>
							</a>
							<a class="button" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>"><?php esc_html_e( 'Customize', 'pix-gallery-ratings' ); ?></a>
						</div>
					<?php else : ?>
						<p><?php esc_html_e( 'The companion Pix Gallery theme is not active. Content ratings and shortcodes continue to work with any WordPress theme.', 'pix-gallery-ratings' ); ?></p>
						<div class="pix-admin-actions">
							<?php if ( current_user_can( 'switch_themes' ) ) : ?>
								<a class="button" href="<?php echo esc_url( admin_url( 'themes.php' ) ); ?>"><?php esc_html_e( 'Manage Themes', 'pix-gallery-ratings' ); ?></a>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $can_cache ) : ?>
				<div class="pix-admin-card">
					<h2>
						<?php esc_html_e( 'Cache & Performance', 'pix-gallery-ratings' ); ?>
						<?php if ( $cache_enabled && 'guests' === $cache_cfg['audience'] ) : ?>
							<span class="pix-admin-pill is-warn"><?php esc_html_e( 'Guests Only', 'pix-gallery-ratings' ); ?></span>
						<?php elseif ( $cache_enabled ) : ?>
							<span class="pix-admin-pill is-success"><?php esc_html_e( 'Active', 'pix-gallery-ratings' ); ?></span>
						<?php else : ?>
							<span class="pix-admin-pill is-danger"><?php esc_html_e( 'Disabled', 'pix-gallery-ratings' ); ?></span>
						<?php endif; ?>
					</h2>
					<ul class="pix-admin-list">
						<li><?php esc_html_e( 'Backend:', 'pix-gallery-ratings' ); ?> <strong><?php echo esc_html( $cache_persistent ? __( 'Persistent Object Cache', 'pix-gallery-ratings' ) : __( 'In-Request + ETag', 'pix-gallery-ratings' ) ); ?></strong></li>
						<li><?php esc_html_e( 'Generation:', 'pix-gallery-ratings' ); ?> <strong>#<?php echo esc_html( (string) $cache_gen ); ?></strong></li>
					</ul>
					<div class="pix-admin-actions">
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-cache' ) ); ?>"><?php esc_html_e( 'Cache Dashboard', 'pix-gallery-ratings' ); ?></a>
						<?php if ( '' !== $purge_url ) : ?>
							<a class="button" href="<?php echo esc_url( $purge_url ); ?>"><?php esc_html_e( 'Purge Cache', 'pix-gallery-ratings' ); ?></a>
						<?php endif; ?>
						<?php if ( '' !== $toggle_url && empty( $cache_cfg['enabled_locked'] ) ) : ?>
							<a class="button" href="<?php echo esc_url( $toggle_url ); ?>"><?php echo $cache_enabled ? esc_html__( 'Disable', 'pix-gallery-ratings' ) : esc_html__( 'Enable', 'pix-gallery-ratings' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Tools & Workflows', 'pix-gallery-ratings' ); ?></h2>
				<p><?php esc_html_e( 'Open Pix Gallery workflows directly inside WordPress Admin.', 'pix-gallery-ratings' ); ?></p>
				<div class="pix-admin-actions">
					<?php if ( $can_upload ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-upload' ) ); ?>"><?php esc_html_e( 'Upload Artwork', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( $can_approve ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-review' ) ); ?>"><?php esc_html_e( 'Review Queue', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( $can_roles ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-roles' ) ); ?>"><?php esc_html_e( 'Roles & Permissions', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( $can_tax ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-taxonomy-tools' ) ); ?>"><?php esc_html_e( 'Tag Cleanup', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( $can_audit ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-audit-log' ) ); ?>"><?php esc_html_e( 'Audit Log', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Front-End Pages', 'pix-gallery-ratings' ); ?></h2>
				<p><?php esc_html_e( 'Direct links to public and member-facing gallery views.', 'pix-gallery-ratings' ); ?></p>
				<div class="pix-admin-actions">
					<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Gallery', 'pix-gallery-ratings' ); ?></a>
					<?php if ( '' !== $explore_url ) : ?>
						<a class="button" href="<?php echo esc_url( $explore_url ); ?>"><?php esc_html_e( 'Explore', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $prefs_url ) : ?>
						<a class="button" href="<?php echo esc_url( $prefs_url ); ?>"><?php esc_html_e( 'Preferences', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $bookmarks_url ) : ?>
						<a class="button" href="<?php echo esc_url( $bookmarks_url ); ?>"><?php esc_html_e( 'Bookmarks', 'pix-gallery-ratings' ); ?></a>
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
	$default_ai_agent  = pix_get_site_default_ai_agent();
	$google_ai_model   = function_exists( 'pix_get_site_google_ai_model' ) ? pix_get_site_google_ai_model() : 'auto';
	$google_models     = function_exists( 'pix_get_available_google_models' ) ? pix_get_available_google_models() : array();
	$ai_warn_min       = pix_get_ai_warn_min_rating();
	$ai_providers      = pix_get_registered_ai_providers();
	$prefs_url         = pix_get_preferences_page_url();
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1>
					<?php esc_html_e( 'Ratings & Content Settings', 'pix-gallery-ratings' ); ?>
					<span class="pix-admin-pill is-neutral">v<?php echo esc_html( PIX_RATINGS_VERSION ); ?></span>
				</h1>
				<p class="description">
					<?php
					printf(
						/* translators: %s: Link to front-end preferences page */
						wp_kses_post( __( 'Logged-in users manage their own rating ceiling, muted tags, and MA blur mode on their <a href="%s">Preferences page</a> or in <strong>Users &rarr; Profile</strong>.', 'pix-gallery-ratings' ) ),
						esc_url( $prefs_url )
					);
					?>
				</p>
			</div>
			<div class="pix-admin-header-actions">
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery' ) ); ?>"><?php esc_html_e( 'Overview', 'pix-gallery-ratings' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-cache' ) ); ?>"><?php esc_html_e( 'Cache Dashboard', 'pix-gallery-ratings' ); ?></a>
			</div>
		</div>

		<?php settings_errors( 'pix_ratings_settings_group' ); ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'pix_ratings_settings_group' ); ?>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Content Rating Ceilings & Blur', 'pix-gallery-ratings' ); ?></h2>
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
								<?php esc_html_e( 'Strength of CSS blur on MA and muted images when blurred by default (8–60px, default 24px).', 'pix-gallery-ratings' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'AI Agent Classification', 'pix-gallery-ratings' ); ?></h2>
				<table class="form-table" role="presentation">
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
								<?php esc_html_e( 'Any WordPress AI Client provider plugin configured in Settings → Connectors appears here automatically.', 'pix-gallery-ratings' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="pix_ai_warn_min_rating"><?php esc_html_e( 'AI Agent Confirmation Warning', 'pix-gallery-ratings' ); ?></label>
						</th>
						<td>
							<?php
							$level_keys   = array_keys( $levels );
							$highest_slug = end( $level_keys );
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
								<?php esc_html_e( 'Show a confirmation popup (and require server confirmation) before sending artworks rated at or above this level to an external AI provider.', 'pix-gallery-ratings' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="pix_google_ai_model"><?php esc_html_e( 'Google Gemini Model', 'pix-gallery-ratings' ); ?></label>
						</th>
						<td>
							<select name="pix_google_ai_model" id="pix_google_ai_model">
								<option value="auto" <?php selected( $google_ai_model, 'auto' ); ?>>
									<?php esc_html_e( 'Auto (Recommended: Gemini 3 Flash Preview → 3.5 Flash Lite → fallback)', 'pix-gallery-ratings' ); ?>
								</option>
								<?php
								if ( 'auto' !== $google_ai_model && ! in_array( $google_ai_model, $google_models, true ) ) {
									array_unshift( $google_models, $google_ai_model );
								}
								foreach ( $google_models as $m_id ) :
									?>
									<option value="<?php echo esc_attr( $m_id ); ?>" <?php selected( $google_ai_model, $m_id ); ?>>
										<?php echo esc_html( $m_id ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php esc_html_e( 'Preferred Gemini model when Google (Gemini) is used. Automatically falls back to other Flash models on deprecation, quota, or timeout errors.', 'pix-gallery-ratings' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Front-End Pages', 'pix-gallery-ratings' ); ?></h2>
				<table class="form-table" role="presentation">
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
							?>
							<a class="button button-secondary" style="margin-left:8px;" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-upload' ) ); ?>">
								<?php esc_html_e( 'Open in WP Admin →', 'pix-gallery-ratings' ); ?>
							</a>
							<p class="description">
								<?php esc_html_e( 'Optional front-end page containing [pix_upload_artwork] (falls back to slug "upload"). Always available in Pix Gallery → Upload Artwork.', 'pix-gallery-ratings' ); ?>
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
							<a class="button button-secondary" style="margin-left:8px;" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-review' ) ); ?>">
								<?php esc_html_e( 'Open in WP Admin →', 'pix-gallery-ratings' ); ?>
							</a>
							<p class="description">
								<?php esc_html_e( 'Optional front-end page containing [pix_review_queue] (falls back to slug "review"). Always available in Pix Gallery → Review Queue.', 'pix-gallery-ratings' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Optimization, Cache & Duplicates', 'pix-gallery-ratings' ); ?></h2>
				<table class="form-table" role="presentation">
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
			</div>

			<div class="pix-admin-submit-bar">
				<?php submit_button(); ?>
			</div>
		</form>

		<div class="pix-admin-card">
			<h2><?php esc_html_e( 'Shortcodes', 'pix-gallery-ratings' ); ?></h2>
			<ul class="pix-admin-list" style="margin-bottom:0;">
				<li><code>[pix_content_preferences]</code> &mdash; <?php esc_html_e( 'Front-end user rating, muted tag/category & MA display preferences panel.', 'pix-gallery-ratings' ); ?></li>
				<li><code>[pix_bookmarks]</code> &mdash; <?php esc_html_e( 'Signed-in user saved artworks grid with named collections and shareable links.', 'pix-gallery-ratings' ); ?></li>
				<li><code>[pix_explore]</code> &mdash; <?php esc_html_e( 'Viewer-safe Explore directory for categories, series, AI models, and tags.', 'pix-gallery-ratings' ); ?></li>
				<li><code>[pix_upload_artwork]</code> &mdash; <?php esc_html_e( 'Front-end artwork uploader with drag-and-drop, PNG metadata extraction, duplicate check, and optional AI reclassification.', 'pix-gallery-ratings' ); ?></li>
				<li><code>[pix_review_queue]</code> &mdash; <?php esc_html_e( 'Pending artwork approval wizard & bulk grid (requires Artwork Reviewer, Gallery Moderator, Editor, or Administrator role).', 'pix-gallery-ratings' ); ?></li>
			</ul>
		</div>
	</div>
	<?php
}
