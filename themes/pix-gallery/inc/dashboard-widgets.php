<?php
/**
 * Standalone WordPress main Dashboard (wp-admin/index.php) widgets for Pix Gallery theme.
 *
 * Runs ONLY when the companion pix-gallery-ratings plugin has not registered its richer widgets.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether the plugin already owns the dashboard widgets.
 */
function pix_theme_plugin_owns_dashboard_widgets(): bool {
	return defined( 'PIX_DASHBOARD_WIDGETS_REGISTERED' ) || function_exists( 'pix_register_dashboard_widgets' );
}

/**
 * Determine whether the current user can view the standalone overview widget.
 */
function pix_theme_dashboard_can_view_overview(): bool {
	return current_user_can( 'edit_posts' )
		|| current_user_can( 'edit_theme_options' )
		|| current_user_can( 'manage_options' );
}

/**
 * Register standalone Pix Gallery dashboard widgets when plugin is inactive.
 */
function pix_theme_register_dashboard_widgets(): void {
	if ( pix_theme_plugin_owns_dashboard_widgets() ) {
		return;
	}

	if ( pix_theme_dashboard_can_view_overview() ) {
		wp_add_dashboard_widget(
			'pix_dashboard_overview',
			__( 'Pix Gallery Overview', 'pix-gallery' ),
			'pix_theme_render_dashboard_overview_widget'
		);
	}

	if ( function_exists( 'pix_theme_current_user_can_manage_cache' ) && pix_theme_current_user_can_manage_cache() ) {
		wp_add_dashboard_widget(
			'pix_dashboard_cache',
			__( 'Pix Cache & Performance', 'pix-gallery' ),
			'pix_theme_render_dashboard_cache_widget'
		);
	}
}
add_action( 'wp_dashboard_setup', 'pix_theme_register_dashboard_widgets', 20 );

/**
 * Enqueue standalone widget assets strictly on wp-admin/index.php when the plugin is inactive.
 */
function pix_theme_dashboard_enqueue_assets( string $hook ): void {
	if ( 'index.php' !== $hook || pix_theme_plugin_owns_dashboard_widgets() ) {
		return;
	}

	$can_overview = pix_theme_dashboard_can_view_overview();
	$can_cache    = function_exists( 'pix_theme_current_user_can_manage_cache' ) && pix_theme_current_user_can_manage_cache();

	if ( ! $can_overview && ! $can_cache ) {
		return;
	}

	wp_enqueue_style(
		'pix-theme-dashboard-widgets',
		get_template_directory_uri() . '/assets/css/dashboard-widgets.css',
		array(),
		PIX_THEME_VERSION
	);

	if ( $can_cache ) {
		wp_enqueue_script(
			'pix-theme-dashboard-widgets',
			get_template_directory_uri() . '/assets/js/dashboard-widgets.js',
			array(),
			PIX_THEME_VERSION,
			true
		);

		wp_localize_script(
			'pix-theme-dashboard-widgets',
			'pixDashboardConfig',
			array(
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'purgeUrl' => esc_url_raw( rest_url( 'pix-gallery/v1/cache/purge' ) ),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'pix_theme_dashboard_enqueue_assets' );

/**
 * Render the standalone Pix Gallery Overview widget (KPIs, recent artworks, quick links).
 */
function pix_theme_render_dashboard_overview_widget(): void {
	$counts         = wp_count_posts( 'post' );
	$published      = ( is_object( $counts ) && isset( $counts->publish ) ) ? (int) $counts->publish : 0;
	$pending        = ( is_object( $counts ) && isset( $counts->pending ) ) ? (int) $counts->pending : 0;
	$draft          = ( is_object( $counts ) && isset( $counts->draft ) ) ? (int) $counts->draft : 0;
	$can_edit_posts = current_user_can( 'edit_posts' );

	$recent = get_posts(
		array(
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'posts_per_page'         => 4,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		)
	);
	?>
	<div class="pix-dw">
		<div class="pix-dw-kpis pix-dw-kpis-3">
			<?php if ( $can_edit_posts ) : ?>
				<a class="pix-dw-kpi" href="<?php echo esc_url( admin_url( 'edit.php?post_status=publish&post_type=post' ) ); ?>">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $published ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Published', 'pix-gallery' ); ?></span>
				</a>
				<a class="pix-dw-kpi<?php echo $pending > 0 ? ' is-attention' : ''; ?>" href="<?php echo esc_url( admin_url( 'edit.php?post_status=pending&post_type=post' ) ); ?>">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $pending ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Pending Review', 'pix-gallery' ); ?></span>
				</a>
				<a class="pix-dw-kpi" href="<?php echo esc_url( admin_url( 'edit.php?post_status=draft&post_type=post' ) ); ?>">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $draft ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Drafts', 'pix-gallery' ); ?></span>
				</a>
			<?php else : ?>
				<div class="pix-dw-kpi is-static">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $published ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Published', 'pix-gallery' ); ?></span>
				</div>
				<div class="pix-dw-kpi is-static<?php echo $pending > 0 ? ' is-attention' : ''; ?>">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $pending ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Pending Review', 'pix-gallery' ); ?></span>
				</div>
				<div class="pix-dw-kpi is-static">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $draft ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Drafts', 'pix-gallery' ); ?></span>
				</div>
			<?php endif; ?>
		</div>

		<?php if ( ! empty( $recent ) ) : ?>
			<div class="pix-dw-section">
				<div class="pix-dw-section-title"><?php esc_html_e( 'Recent Artworks', 'pix-gallery' ); ?></div>
				<ul class="pix-dw-list">
					<?php foreach ( $recent as $post ) : ?>
						<?php
						if ( ! $post instanceof WP_Post ) {
							continue;
						}
						$post_id   = (int) $post->ID;
						$thumb_id  = get_post_thumbnail_id( $post_id );
						$thumb_url = $thumb_id > 0 ? (string) wp_get_attachment_image_url( $thumb_id, 'pix-card' ) : '';
						if ( '' === $thumb_url && $thumb_id > 0 ) {
							$thumb_url = (string) wp_get_attachment_image_url( $thumb_id, 'thumbnail' );
						}
						$edit_link = (string) get_edit_post_link( $post_id );
						$view_link = (string) get_permalink( $post_id );
						$post_ts   = (int) get_post_time( 'U', true, $post );
						$ago       = $post_ts > 0 ? human_time_diff( $post_ts, time() ) : '';
						?>
						<li class="pix-dw-item">
							<a class="pix-dw-thumb" href="<?php echo esc_url( '' !== $edit_link ? $edit_link : $view_link ); ?>">
								<?php if ( '' !== $thumb_url ) : ?>
									<img src="<?php echo esc_url( $thumb_url ); ?>" alt="" width="44" height="44" loading="lazy" />
								<?php else : ?>
									<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
								<?php endif; ?>
							</a>
							<div class="pix-dw-item-main">
								<a class="pix-dw-item-title" href="<?php echo esc_url( '' !== $edit_link ? $edit_link : $view_link ); ?>">
									<?php echo esc_html( '' !== trim( $post->post_title ) ? $post->post_title : __( '(no title)', 'pix-gallery' ) ); ?>
								</a>
								<?php if ( '' !== $ago ) : ?>
									<div class="pix-dw-item-meta">
										<?php
										/* translators: %s: Relative time */
										echo esc_html( sprintf( __( 'Published %s ago', 'pix-gallery' ), $ago ) );
										?>
									</div>
								<?php endif; ?>
							</div>
							<a class="button button-small" href="<?php echo esc_url( $view_link ); ?>"><?php esc_html_e( 'View', 'pix-gallery' ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<div class="pix-dw-footer">
			<div class="pix-dw-links">
				<a class="button button-small" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery' ); ?></a>
				<?php if ( current_user_can( 'edit_theme_options' ) ) : ?>
					<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-theme' ) ); ?>"><?php esc_html_e( 'Theme Settings', 'pix-gallery' ); ?></a>
					<a class="button button-small" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>"><?php esc_html_e( 'Customize', 'pix-gallery' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Render the standalone Pix Cache & Performance dashboard widget.
 */
function pix_theme_render_dashboard_cache_widget(): void {
	if ( ! function_exists( 'pix_theme_get_cache_dashboard_snapshot' ) ) {
		return;
	}

	$snap        = pix_theme_get_cache_dashboard_snapshot();
	$cfg         = is_array( $snap['config'] ?? null ) ? $snap['config'] : array();
	$stats       = is_array( $snap['stats'] ?? null ) ? $snap['stats'] : array();
	$oc          = is_array( $snap['object_cache'] ?? null ) ? $snap['object_cache'] : array();
	$gen         = (int) ( $snap['generation'] ?? 1 );
	$enabled     = ! empty( $cfg['enabled'] );
	$audience    = (string) ( $cfg['audience'] ?? 'all' );
	$hit_pct     = (float) ( $stats['hit_rate_pct'] ?? 0.0 );
	$hits        = (int) ( $stats['hits'] ?? 0 );
	$lookups     = (int) ( $stats['total_lookups'] ?? 0 );
	$rest_304    = (int) ( $stats['rest_304'] ?? 0 );
	$avg_hit     = (float) ( $stats['avg_hit_ms'] ?? 0.0 );
	$avg_miss    = (float) ( $stats['avg_miss_ms'] ?? 0.0 );
	$last_purge  = (int) ( $stats['last_purge_at'] ?? 0 );
	$last_reason = (string) ( $stats['last_purge_reason'] ?? '' );
	$purge_url   = function_exists( 'pix_theme_get_purge_cache_url' ) ? pix_theme_get_purge_cache_url() : '';
	$toggle_url  = function_exists( 'pix_theme_get_toggle_cache_url' ) ? pix_theme_get_toggle_cache_url() : '';

	if ( $enabled && 'guests' === $audience ) {
		$pill_class = 'is-warn';
		$pill_text  = __( 'Guests Only', 'pix-gallery' );
	} elseif ( $enabled ) {
		$pill_class = 'is-ok';
		$pill_text  = __( 'Active', 'pix-gallery' );
	} else {
		$pill_class = 'is-off';
		$pill_text  = __( 'Disabled', 'pix-gallery' );
	}

	if ( ! empty( $oc['connected'] ) ) {
		$mem_used    = (string) ( $oc['used_memory_human'] ?? '' );
		$mem_max     = (string) ( $oc['maxmemory_human'] ?? '' );
		$engine      = ! empty( $oc['engine'] ) ? (string) $oc['engine'] : 'Redis';
		$backend_str = $engine . ( '' !== $mem_used ? ' · ' . $mem_used . ( '' !== $mem_max ? ' / ' . $mem_max : '' ) : '' );
	} elseif ( ! empty( $oc['persistent'] ) ) {
		$backend_str = ! empty( $oc['engine'] ) ? (string) $oc['engine'] : __( 'Persistent Object Cache', 'pix-gallery' );
	} else {
		$backend_str = __( 'In-Request + Browser ETag', 'pix-gallery' );
	}

	$last_purge_str = $last_purge > 0
		/* translators: %s: Relative time */
		? sprintf( __( '%s ago', 'pix-gallery' ), human_time_diff( $last_purge, time() ) )
		: __( 'Never', 'pix-gallery' );
	?>
	<div class="pix-dw" data-pix-dw-cache>
		<div class="pix-dw-cache-head">
			<span class="pix-dw-pill <?php echo esc_attr( $pill_class ); ?>"><?php echo esc_html( $pill_text ); ?></span>
			<span class="pix-dw-gen"><?php esc_html_e( 'Generation', 'pix-gallery' ); ?> <strong data-pix-dw-gen>#<?php echo esc_html( (string) $gen ); ?></strong></span>
		</div>

		<div class="pix-dw-hitblock">
			<div class="pix-dw-hitrow">
				<span class="pix-dw-hitpct"><?php echo esc_html( number_format( $hit_pct, 1 ) ); ?>%</span>
				<span class="pix-dw-hitmeta">
					<?php
					printf(
						/* translators: 1: Hits, 2: Total lookups, 3: 304 count */
						esc_html__( '%1$s / %2$s lookups · %3$s 304s', 'pix-gallery' ),
						esc_html( number_format_i18n( $hits ) ),
						esc_html( number_format_i18n( $lookups ) ),
						esc_html( number_format_i18n( $rest_304 ) )
					);
					?>
				</span>
			</div>
			<div class="pix-dw-bar" aria-hidden="true">
				<span class="pix-dw-bar-fill" style="width:<?php echo esc_attr( number_format( max( 0.0, min( 100.0, $hit_pct ) ), 1, '.', '' ) ); ?>%;"></span>
			</div>
		</div>

		<dl class="pix-dw-dl">
			<div>
				<dt><?php esc_html_e( 'Avg Hit / Miss', 'pix-gallery' ); ?></dt>
				<dd>
					<?php
					printf(
						/* translators: 1: Avg hit ms, 2: Avg miss ms */
						esc_html__( '%1$s ms / %2$s ms', 'pix-gallery' ),
						esc_html( number_format( $avg_hit, 1 ) ),
						esc_html( number_format( $avg_miss, 1 ) )
					);
					?>
				</dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Backend', 'pix-gallery' ); ?></dt>
				<dd><?php echo esc_html( $backend_str ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Last Purge', 'pix-gallery' ); ?></dt>
				<dd data-pix-dw-last-purge>
					<?php echo esc_html( $last_purge_str ); ?>
					<?php if ( '' !== $last_reason ) : ?>
						<span class="pix-dw-sub">· <?php echo esc_html( $last_reason ); ?></span>
					<?php endif; ?>
				</dd>
			</div>
		</dl>

		<div class="pix-dw-status" data-pix-dw-cache-status role="status" aria-live="polite" hidden></div>

		<div class="pix-dw-footer">
			<div class="pix-dw-links">
				<a class="button button-primary button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-cache' ) ); ?>">
					<?php esc_html_e( 'Cache Dashboard', 'pix-gallery' ); ?>
				</a>
				<?php if ( '' !== $purge_url ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $purge_url ); ?>" data-pix-dw-purge>
						<?php esc_html_e( 'Purge Cache', 'pix-gallery' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $toggle_url && empty( $cfg['enabled_locked'] ) ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $toggle_url ); ?>">
						<?php echo $enabled ? esc_html__( 'Disable', 'pix-gallery' ) : esc_html__( 'Enable', 'pix-gallery' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}
