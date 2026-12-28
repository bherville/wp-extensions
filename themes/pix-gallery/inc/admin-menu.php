<?php
/**
 * Pix Gallery wp-admin menu (shared with pix-gallery-ratings plugin) and Theme Settings page.
 *
 * Works seamlessly whether only the theme, only the plugin, or both are installed.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the site-wide default theme color mode ('system', 'light', or 'dark').
 */
function pix_theme_get_default_mode(): string {
	$mode = sanitize_key( (string) get_option( 'pix_theme_default_mode', 'system' ) );
	return in_array( $mode, array( 'system', 'light', 'dark' ), true ) ? $mode : 'system';
}

/**
 * Return the gallery pagination style: 'numbered', 'loadmore' (button) or 'infinite' (auto-load on scroll).
 */
function pix_theme_get_pagination_mode(): string {
	$mode = sanitize_key( (string) get_option( 'pix_theme_pagination_mode', 'numbered' ) );
	return in_array( $mode, array( 'numbered', 'loadmore', 'infinite' ), true ) ? $mode : 'numbered';
}

/**
 * Return whether the fullscreen Slideshow View is enabled site-wide.
 */
function pix_theme_is_slideshow_enabled(): bool {
	return '1' === (string) get_option( 'pix_theme_enable_slideshow', '1' ) || true === get_option( 'pix_theme_enable_slideshow', true );
}

/**
 * Return the default slideshow autoplay interval in seconds.
 */
function pix_theme_get_slideshow_default_interval(): int {
	$allowed = array( 3, 5, 8, 12, 20 );
	$val     = absint( get_option( 'pix_theme_slideshow_interval', 5 ) );
	return in_array( $val, $allowed, true ) ? $val : 5;
}

/**
 * Return whether guest-safe meta descriptions and ImageObject JSON-LD are enabled.
 */
function pix_theme_is_seo_schema_enabled(): bool {
	return '1' === (string) get_option( 'pix_theme_enable_seo_schema', '1' ) || true === get_option( 'pix_theme_enable_seo_schema', true );
}

/**
 * Allow users with edit_theme_options (not just manage_options) to save Theme Settings.
 */
function pix_theme_settings_capability(): string {
	return 'edit_theme_options';
}
add_filter( 'option_page_capability_pix_theme_settings_group', 'pix_theme_settings_capability' );

/**
 * Register Pix Gallery theme options with sanitization callbacks.
 */
function pix_theme_register_settings(): void {
	register_setting(
		'pix_theme_settings_group',
		'pix_theme_default_mode',
		array(
			'type'              => 'string',
			'default'           => 'system',
			'sanitize_callback' => static function ( $value ): string {
				$clean = sanitize_key( (string) $value );
				return in_array( $clean, array( 'system', 'light', 'dark' ), true ) ? $clean : 'system';
			},
		)
	);

	register_setting(
		'pix_theme_settings_group',
		'pix_theme_pagination_mode',
		array(
			'type'              => 'string',
			'default'           => 'numbered',
			'sanitize_callback' => static function ( $value ): string {
				$clean = sanitize_key( (string) $value );
				return in_array( $clean, array( 'numbered', 'loadmore', 'infinite' ), true ) ? $clean : 'numbered';
			},
		)
	);

	register_setting(
		'pix_theme_settings_group',
		'pix_theme_enable_slideshow',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => static function ( $value ): string {
				return empty( $value ) ? '0' : '1';
			},
		)
	);

	register_setting(
		'pix_theme_settings_group',
		'pix_theme_slideshow_interval',
		array(
			'type'              => 'integer',
			'default'           => 5,
			'sanitize_callback' => static function ( $value ): int {
				$allowed = array( 3, 5, 8, 12, 20 );
				$val     = absint( $value );
				return in_array( $val, $allowed, true ) ? $val : 5;
			},
		)
	);

	register_setting(
		'pix_theme_settings_group',
		'pix_theme_enable_seo_schema',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => static function ( $value ): string {
				return empty( $value ) ? '0' : '1';
			},
		)
	);
}
add_action( 'admin_init', 'pix_theme_register_settings' );

/**
 * Ensure the shared top-level "Pix Gallery" menu exists if the plugin is not active.
 *
 * Priority contract (shared with pix-gallery-ratings plugin):
 * - 9:  Register top-level `pix-gallery` menu if not yet registered.
 * - 10: Register Overview submenu (`pix-gallery`) guarded by PIX_ADMIN_OVERVIEW_REGISTERED.
 * - 11: Plugin registers "Ratings & Content" submenu (`pix-gallery-ratings`).
 * - 12: Theme registers "Theme Settings" submenu (`pix-gallery-theme`).
 */
function pix_theme_register_admin_menu_top_level(): void {
	if ( ! empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) ) {
		return;
	}

	add_menu_page(
		__( 'Pix Gallery', 'pix-gallery' ),
		__( 'Pix Gallery', 'pix-gallery' ),
		'edit_theme_options',
		'pix-gallery',
		'pix_theme_render_admin_overview_page',
		'dashicons-images-alt2',
		26
	);
}
add_action( 'admin_menu', 'pix_theme_register_admin_menu_top_level', 9 );

/**
 * Register fallback Overview submenu when the plugin has not already registered it.
 */
function pix_theme_register_admin_overview_submenu(): void {
	if ( defined( 'PIX_ADMIN_OVERVIEW_REGISTERED' ) ) {
		return;
	}
	define( 'PIX_ADMIN_OVERVIEW_REGISTERED', true );

	add_submenu_page(
		'pix-gallery',
		__( 'Pix Gallery Overview', 'pix-gallery' ),
		__( 'Overview', 'pix-gallery' ),
		'edit_theme_options',
		'pix-gallery',
		'pix_theme_render_admin_overview_page'
	);
}
add_action( 'admin_menu', 'pix_theme_register_admin_overview_submenu', 10 );

/**
 * Register Theme Settings submenu under Pix Gallery.
 */
function pix_theme_register_settings_submenu(): void {
	add_submenu_page(
		'pix-gallery',
		__( 'Pix Gallery Theme Settings', 'pix-gallery' ),
		__( 'Theme Settings', 'pix-gallery' ),
		'edit_theme_options',
		'pix-gallery-theme',
		'pix_theme_render_settings_page'
	);
}
add_action( 'admin_menu', 'pix_theme_register_settings_submenu', 12 );

/**
 * Safely read the active wp-admin ?page= slug (standalone theme helper).
 */
function pix_theme_get_current_admin_page_slug(): string {
	if ( ! is_admin() ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
}

/**
 * Enqueue the shared native wp-admin stylesheet when running theme-only (or if plugin hasn't enqueued it yet).
 */
function pix_theme_enqueue_admin_ui(): void {
	$page      = pix_theme_get_current_admin_page_slug();
	$pix_pages = array(
		'pix-gallery',
		'pix-gallery-theme',
		'pix-gallery-cache',
	);
	if ( ! in_array( $page, $pix_pages, true ) ) {
		return;
	}
	if ( wp_style_is( 'pix-admin-ui', 'enqueued' ) || wp_style_is( 'pix-admin-ui', 'registered' ) ) {
		return;
	}
	wp_enqueue_style(
		'pix-admin-ui',
		get_template_directory_uri() . '/assets/css/pix-admin-ui.css',
		array(),
		PIX_THEME_VERSION
	);
}
add_action( 'admin_enqueue_scripts', 'pix_theme_enqueue_admin_ui', 25 );

/**
 * Render the fallback Overview hub page when the theme is active without the plugin.
 */
function pix_theme_render_admin_overview_page(): void {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$counts        = wp_count_posts( 'post' );
	$published     = ( is_object( $counts ) && isset( $counts->publish ) ) ? (int) $counts->publish : 0;
	$pending       = ( is_object( $counts ) && isset( $counts->pending ) ) ? (int) $counts->pending : 0;
	$plugin_active = defined( 'PIX_RATINGS_VERSION' );
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1>
					<?php esc_html_e( 'Pix Gallery', 'pix-gallery' ); ?>
					<span class="pix-admin-pill is-success">v<?php echo esc_html( PIX_THEME_VERSION ); ?></span>
				</h1>
				<p class="description"><?php esc_html_e( 'Manage your Pix Gallery theme appearance and defaults.', 'pix-gallery' ); ?></p>
			</div>
			<div class="pix-admin-header-actions">
				<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery' ); ?></a>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-theme' ) ); ?>"><?php esc_html_e( 'Theme Settings', 'pix-gallery' ); ?></a>
			</div>
		</div>

		<div class="pix-admin-kpi-grid">
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Published Artworks', 'pix-gallery' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format_i18n( $published ) ); ?></div>
			</div>
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Pending Review', 'pix-gallery' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format_i18n( $pending ) ); ?></div>
			</div>
		</div>

		<div class="pix-admin-grid">
			<div class="pix-admin-card">
				<h2>
					<?php esc_html_e( 'Pix Gallery Theme', 'pix-gallery' ); ?>
					<span class="pix-admin-pill is-success"><?php printf( esc_html__( 'Active v%s', 'pix-gallery' ), esc_html( PIX_THEME_VERSION ) ); ?></span>
				</h2>
				<p><?php esc_html_e( 'Default color mode, gallery pagination, fullscreen slideshow controls, and guest-safe SEO/ImageObject schema.', 'pix-gallery' ); ?></p>
				<div class="pix-admin-actions">
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-theme' ) ); ?>">
						<?php esc_html_e( 'Theme Settings', 'pix-gallery' ); ?>
					</a>
				</div>
			</div>

			<div class="pix-admin-card">
				<h2>
					<?php esc_html_e( 'Content Ratings Plugin', 'pix-gallery' ); ?>
					<?php if ( $plugin_active ) : ?>
						<span class="pix-admin-pill is-success"><?php printf( esc_html__( 'Active v%s', 'pix-gallery' ), esc_html( PIX_RATINGS_VERSION ) ); ?></span>
					<?php else : ?>
						<span class="pix-admin-pill is-neutral"><?php esc_html_e( 'Optional — not active', 'pix-gallery' ); ?></span>
					<?php endif; ?>
				</h2>
				<p>
					<?php
					if ( $plugin_active ) {
						esc_html_e( 'Age ratings, AI origin tags, blur controls, review queue, and role manager are active.', 'pix-gallery' );
					} else {
						esc_html_e( 'Install the companion Pix Gallery & Content Ratings plugin to add age ratings, AI origin tags, click-to-unblur overlays, bookmarks, review queue, and role management.', 'pix-gallery' );
					}
					?>
				</p>
				<div class="pix-admin-actions">
					<?php if ( $plugin_active && current_user_can( 'manage_options' ) ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-ratings' ) ); ?>">
							<?php esc_html_e( 'Ratings & Content Settings', 'pix-gallery' ); ?>
						</a>
					<?php elseif ( ! $plugin_active && current_user_can( 'activate_plugins' ) ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>">
							<?php esc_html_e( 'Manage Plugins', 'pix-gallery' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Quick Links', 'pix-gallery' ); ?></h2>
				<div class="pix-admin-actions">
					<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>"><?php esc_html_e( 'Customize Site Identity', 'pix-gallery' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>"><?php esc_html_e( 'Navigation Menus', 'pix-gallery' ); ?></a>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Reading Settings', 'pix-gallery' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php
			$cache_cfg        = function_exists( 'pix_theme_get_cache_config' ) ? pix_theme_get_cache_config() : array( 'enabled' => false, 'enabled_locked' => false, 'audience' => 'all' );
			$cache_enabled    = ! empty( $cache_cfg['enabled'] );
			$cache_persistent = function_exists( 'pix_theme_is_persistent_object_cache' ) && pix_theme_is_persistent_object_cache();
			$cache_snap       = function_exists( 'pix_theme_get_cache_dashboard_snapshot' ) ? pix_theme_get_cache_dashboard_snapshot() : null;
			$cache_gen        = is_array( $cache_snap ) ? (int) $cache_snap['generation'] : ( function_exists( 'pix_theme_get_cache_generation' ) ? pix_theme_get_cache_generation() : 1 );
			$cache_hit_pct    = is_array( $cache_snap ) ? (float) $cache_snap['stats']['hit_rate_pct'] : 0.0;
			$cache_lookups    = is_array( $cache_snap ) ? (int) $cache_snap['stats']['total_lookups'] : 0;
			$purge_url        = function_exists( 'pix_theme_get_purge_cache_url' ) ? pix_theme_get_purge_cache_url() : '';
			$toggle_url       = function_exists( 'pix_theme_get_toggle_cache_url' ) ? pix_theme_get_toggle_cache_url() : '';
			$cache_page_url   = admin_url( 'admin.php?page=pix-gallery-cache' );
			?>
			<div class="pix-admin-card">
				<h2>
					<?php esc_html_e( 'Cache & Performance', 'pix-gallery' ); ?>
					<?php if ( $cache_enabled && 'guests' === $cache_cfg['audience'] ) : ?>
						<span class="pix-admin-pill is-warn"><?php esc_html_e( 'Guests Only', 'pix-gallery' ); ?></span>
					<?php elseif ( $cache_enabled ) : ?>
						<span class="pix-admin-pill is-success"><?php esc_html_e( 'Active', 'pix-gallery' ); ?></span>
					<?php else : ?>
						<span class="pix-admin-pill is-danger"><?php esc_html_e( 'Disabled', 'pix-gallery' ); ?></span>
					<?php endif; ?>
				</h2>
				<ul class="pix-admin-list">
					<li><?php esc_html_e( 'Backend:', 'pix-gallery' ); ?> <strong><?php echo esc_html( $cache_persistent ? __( 'Persistent Object Cache', 'pix-gallery' ) : __( 'In-Request + ETag', 'pix-gallery' ) ); ?></strong></li>
					<li><?php esc_html_e( 'Hit rate:', 'pix-gallery' ); ?> <strong><?php printf( esc_html__( '%1$s%% (%2$s lookups)', 'pix-gallery' ), esc_html( number_format( $cache_hit_pct, 1 ) ), esc_html( number_format_i18n( $cache_lookups ) ) ); ?></strong></li>
					<li><?php esc_html_e( 'Generation:', 'pix-gallery' ); ?> <strong>#<?php echo esc_html( (string) $cache_gen ); ?></strong></li>
				</ul>
				<div class="pix-admin-actions">
					<a class="button button-primary" href="<?php echo esc_url( $cache_page_url ); ?>"><?php esc_html_e( 'Cache Dashboard', 'pix-gallery' ); ?></a>
					<?php if ( '' !== $purge_url ) : ?>
						<a class="button" href="<?php echo esc_url( $purge_url ); ?>"><?php esc_html_e( 'Purge Cache', 'pix-gallery' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $toggle_url && empty( $cache_cfg['enabled_locked'] ) ) : ?>
						<a class="button" href="<?php echo esc_url( $toggle_url ); ?>"><?php echo $cache_enabled ? esc_html__( 'Disable', 'pix-gallery' ) : esc_html__( 'Enable', 'pix-gallery' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Render the Pix Gallery -> Theme Settings page.
 */
function pix_theme_render_settings_page(): void {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$default_mode       = pix_theme_get_default_mode();
	$slideshow_enabled  = pix_theme_is_slideshow_enabled();
	$slideshow_interval = pix_theme_get_slideshow_default_interval();
	$seo_enabled        = pix_theme_is_seo_schema_enabled();
	$intervals          = array( 3, 5, 8, 12, 20 );
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1>
					<?php esc_html_e( 'Pix Gallery Theme Settings', 'pix-gallery' ); ?>
					<span class="pix-admin-pill is-neutral">v<?php echo esc_html( PIX_THEME_VERSION ); ?></span>
				</h1>
				<p class="description">
					<?php
					/* translators: %s: Theme version */
					printf( esc_html__( 'Configure appearance, pagination, slideshow, and schema defaults for Pix Gallery v%s.', 'pix-gallery' ), esc_html( PIX_THEME_VERSION ) );
					?>
				</p>
			</div>
			<div class="pix-admin-header-actions">
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery' ) ); ?>"><?php esc_html_e( 'Overview', 'pix-gallery' ); ?></a>
				<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery' ); ?></a>
			</div>
		</div>

		<?php settings_errors( 'pix_theme_settings_group' ); ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'pix_theme_settings_group' ); ?>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Appearance & Pagination', 'pix-gallery' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="pix_theme_default_mode"><?php esc_html_e( 'Default Color Mode', 'pix-gallery' ); ?></label>
						</th>
						<td>
							<select name="pix_theme_default_mode" id="pix_theme_default_mode">
								<option value="system" <?php selected( $default_mode, 'system' ); ?>><?php esc_html_e( 'System (Auto)', 'pix-gallery' ); ?></option>
								<option value="light" <?php selected( $default_mode, 'light' ); ?>><?php esc_html_e( 'Light', 'pix-gallery' ); ?></option>
								<option value="dark" <?php selected( $default_mode, 'dark' ); ?>><?php esc_html_e( 'Dark', 'pix-gallery' ); ?></option>
							</select>
							<p class="description">
								<?php esc_html_e( 'Initial theme appearance for visitors before they pick a mode in the header switcher.', 'pix-gallery' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="pix_theme_pagination_mode"><?php esc_html_e( 'Gallery Pagination', 'pix-gallery' ); ?></label>
						</th>
						<td>
							<?php $pix_pagination_mode = pix_theme_get_pagination_mode(); ?>
							<select name="pix_theme_pagination_mode" id="pix_theme_pagination_mode">
								<option value="numbered" <?php selected( $pix_pagination_mode, 'numbered' ); ?>><?php esc_html_e( 'Numbered pages', 'pix-gallery' ); ?></option>
								<option value="loadmore" <?php selected( $pix_pagination_mode, 'loadmore' ); ?>><?php esc_html_e( '"Load more" button', 'pix-gallery' ); ?></option>
								<option value="infinite" <?php selected( $pix_pagination_mode, 'infinite' ); ?>><?php esc_html_e( 'Infinite scroll', 'pix-gallery' ); ?></option>
							</select>
							<p class="description">
								<?php esc_html_e( 'How additional artworks load on the gallery grid. Numbered links remain available to visitors without JavaScript.', 'pix-gallery' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="pix-admin-card">
				<h2><?php esc_html_e( 'Slideshow & Discovery', 'pix-gallery' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Fullscreen Slideshow', 'pix-gallery' ); ?></th>
						<td>
							<label for="pix_theme_enable_slideshow">
								<input
									type="checkbox"
									name="pix_theme_enable_slideshow"
									id="pix_theme_enable_slideshow"
									value="1"
									<?php checked( $slideshow_enabled ); ?>
								/>
								<?php esc_html_e( 'Enable the fullscreen Slideshow button on gallery listing views', 'pix-gallery' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="pix_theme_slideshow_interval"><?php esc_html_e( 'Default Slideshow Interval', 'pix-gallery' ); ?></label>
						</th>
						<td>
							<select name="pix_theme_slideshow_interval" id="pix_theme_slideshow_interval">
								<?php foreach ( $intervals as $sec ) : ?>
									<option value="<?php echo esc_attr( (string) $sec ); ?>" <?php selected( $slideshow_interval, $sec ); ?>>
										<?php
										/* translators: %d: Number of seconds */
										printf( esc_html__( '%d seconds', 'pix-gallery' ), $sec );
										?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php esc_html_e( 'Initial autoplay duration per slide before a visitor selects their own interval.', 'pix-gallery' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'SEO Meta & Schema', 'pix-gallery' ); ?></th>
						<td>
							<label for="pix_theme_enable_seo_schema">
								<input
									type="checkbox"
									name="pix_theme_enable_seo_schema"
									id="pix_theme_enable_seo_schema"
									value="1"
									<?php checked( $seo_enabled ); ?>
								/>
								<?php esc_html_e( 'Output meta descriptions and ImageObject JSON-LD on guest-safe views', 'pix-gallery' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Automatically omitted on R/MA and restricted artworks, and skips meta descriptions when Yoast, Rank Math, or AIOSEO is active.', 'pix-gallery' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="pix-admin-submit-bar">
				<?php submit_button(); ?>
			</div>
		</form>

		<div class="pix-admin-card">
			<h2><?php esc_html_e( 'Appearance Shortcuts', 'pix-gallery' ); ?></h2>
			<div class="pix-admin-actions">
				<a class="button" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>"><?php esc_html_e( 'Customize (Logo & Site Icon)', 'pix-gallery' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>"><?php esc_html_e( 'Navigation Menus', 'pix-gallery' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Reading Settings (Artworks per page)', 'pix-gallery' ); ?></a>
			</div>
		</div>
	</div>
	<?php
}
