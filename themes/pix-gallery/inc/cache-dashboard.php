<?php
/**
 * Standalone theme fallback for Pix Gallery → Cache & Performance dashboard
 * (only registers when the pix-gallery-ratings plugin is not active).
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Allow users with edit_theme_options to save cache settings when running theme-only.
 */
function pix_theme_cache_settings_capability(): string {
	return 'edit_theme_options';
}

/**
 * Register fallback cache settings & submenu when plugin has not registered them.
 */
function pix_theme_register_fallback_cache_settings(): void {
	if ( function_exists( 'pix_register_cache_settings' ) ) {
		return;
	}

	add_filter( 'option_page_capability_pix_cache_settings_group', 'pix_theme_cache_settings_capability' );

	$bool_sanitize = static function ( $value ): string {
		return empty( $value ) ? '0' : '1';
	};

	register_setting( 'pix_cache_settings_group', 'pix_enable_fragment_cache', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => $bool_sanitize ) );
	register_setting(
		'pix_cache_settings_group',
		'pix_cache_audience',
		array(
			'type'              => 'string',
			'default'           => 'all',
			'sanitize_callback' => static function ( $value ): string {
				return ( 'guests' === sanitize_key( (string) $value ) ) ? 'guests' : 'all';
			},
		)
	);
	register_setting(
		'pix_cache_settings_group',
		'pix_cache_ttl_seconds',
		array(
			'type'              => 'integer',
			'default'           => 3600,
			'sanitize_callback' => static function ( $value ): int {
				return max( 60, min( 86400, absint( $value ) ?: 3600 ) );
			},
		)
	);
	foreach ( array( 'gallery', 'slideshow', 'terms', 'queries' ) as $ch ) {
		register_setting( 'pix_cache_settings_group', 'pix_cache_channel_' . $ch, array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => $bool_sanitize ) );
	}
	register_setting( 'pix_cache_settings_group', 'pix_cache_enable_etag', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => $bool_sanitize ) );
	register_setting( 'pix_cache_settings_group', 'pix_cache_client_storage', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => $bool_sanitize ) );
	register_setting(
		'pix_cache_settings_group',
		'pix_cache_client_limit',
		array(
			'type'              => 'integer',
			'default'           => 20,
			'sanitize_callback' => static function ( $value ): int {
				return max( 5, min( 50, absint( $value ) ?: 20 ) );
			},
		)
	);
	register_setting( 'pix_cache_settings_group', 'pix_cache_hover_prefetch', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => $bool_sanitize ) );
	register_setting(
		'pix_cache_settings_group',
		'pix_cache_prefetch_delay_ms',
		array(
			'type'              => 'integer',
			'default'           => 90,
			'sanitize_callback' => static function ( $value ): int {
				return max( 40, min( 500, absint( $value ) ?: 90 ) );
			},
		)
	);
	register_setting( 'pix_cache_settings_group', 'pix_cache_track_stats', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => $bool_sanitize ) );
	register_setting( 'pix_cache_settings_group', 'pix_cache_debug_headers', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => $bool_sanitize ) );
}
add_action( 'admin_init', 'pix_theme_register_fallback_cache_settings', 15 );

/**
 * Register fallback Cache & Performance submenu at priority 13 when plugin is absent.
 */
function pix_theme_register_fallback_cache_submenu(): void {
	if ( defined( 'PIX_ADMIN_CACHE_PAGE_REGISTERED' ) ) {
		return;
	}
	define( 'PIX_ADMIN_CACHE_PAGE_REGISTERED', true );

	add_submenu_page(
		'pix-gallery',
		__( 'Pix Gallery — Cache & Performance', 'pix-gallery' ),
		__( 'Cache & Performance', 'pix-gallery' ),
		'edit_theme_options',
		'pix-gallery-cache',
		'pix_theme_render_cache_dashboard_page'
	);
}
add_action( 'admin_menu', 'pix_theme_register_fallback_cache_submenu', 13 );

/**
 * Enqueue fallback dashboard assets only when running theme-only.
 */
function pix_theme_cache_admin_enqueue_assets( string $hook ): void {
	if ( function_exists( 'pix_render_cache_dashboard_page' ) ) {
		return;
	}
	$page = function_exists( 'pix_theme_get_current_admin_page_slug' ) ? pix_theme_get_current_admin_page_slug() : '';
	if ( 'pix-gallery-cache' !== $page && 'pix-gallery_page_pix-gallery-cache' !== $hook ) {
		return;
	}

	wp_enqueue_style(
		'pix-theme-cache-admin',
		get_template_directory_uri() . '/assets/css/cache-admin.css',
		array(),
		PIX_THEME_VERSION
	);

	wp_enqueue_script(
		'pix-theme-cache-admin',
		get_template_directory_uri() . '/assets/js/cache-admin.js',
		array(),
		PIX_THEME_VERSION,
		true
	);

	wp_localize_script(
		'pix-theme-cache-admin',
		'pixCacheAdminConfig',
		array(
			'restBase' => esc_url_raw( rest_url( 'pix-gallery/v1/cache' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'snapshot' => pix_theme_get_cache_dashboard_snapshot(),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'pix_theme_cache_admin_enqueue_assets' );

/**
 * Format uptime seconds into compact d/h/m label.
 */
function pix_theme_cache_format_uptime( int $seconds ): string {
	if ( $seconds <= 0 ) {
		return '—';
	}
	$days  = intdiv( $seconds, 86400 );
	$hours = intdiv( $seconds % 86400, 3600 );
	$mins  = intdiv( $seconds % 3600, 60 );
	if ( $days > 0 ) {
		return sprintf( '%dd %dh', $days, $hours );
	}
	if ( $hours > 0 ) {
		return sprintf( '%dh %dm', $hours, $mins );
	}
	return sprintf( '%dm', max( 1, $mins ) );
}

/**
 * Format timestamp into relative label.
 */
function pix_theme_cache_format_relative_time( int $ts ): string {
	if ( $ts <= 0 ) {
		return '—';
	}
	/* translators: %s: Human time diff */
	return sprintf( __( '%s ago', 'pix-gallery' ), human_time_diff( $ts, time() ) );
}

/**
 * Render the standalone theme Cache & Performance dashboard.
 */
function pix_theme_render_cache_dashboard_page(): void {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$snap         = pix_theme_get_cache_dashboard_snapshot();
	$cfg          = $snap['config'];
	$stats        = $snap['stats'];
	$oc           = $snap['object_cache'];
	$enabled      = ! empty( $cfg['enabled'] );
	$hit_rate     = (float) $stats['hit_rate_pct'];
	$circum       = 2 * M_PI * 36;
	$dash_offset  = round( $circum * ( 1 - max( 0, min( 100, $hit_rate ) ) / 100 ), 2 );
	$max_latency  = max( 1.0, (float) $stats['avg_hit_ms'], (float) $stats['avg_miss_ms'] );
	$hit_bar_pct  = round( min( 100.0, ( (float) $stats['avg_hit_ms'] / $max_latency ) * 100 ), 1 );
	$miss_bar_pct = round( min( 100.0, ( (float) $stats['avg_miss_ms'] / $max_latency ) * 100 ), 1 );
	$status_class = $enabled ? ( 'guests' === $cfg['audience'] ? 'is-guests' : 'is-enabled' ) : 'is-disabled';
	$status_label = $enabled
		? ( 'guests' === $cfg['audience'] ? __( 'Guests Only', 'pix-gallery' ) : __( 'Enabled', 'pix-gallery' ) )
		: __( 'Disabled', 'pix-gallery' );
	$backend_lbl  = ! empty( $oc['connected'] )
		? trim( 'Redis ' . ( '' !== $oc['version'] ? 'v' . $oc['version'] : '' ) )
		: (string) $oc['engine'];
	$ttl_presets  = array( 300 => '5m', 900 => '15m', 3600 => '1h', 21600 => '6h', 86400 => '24h' );
	?>
	<div class="wrap pix-admin-page pix-cache-admin" data-pix-cache-dashboard="1">
		<div class="pix-ca-toast" data-pix-ca-toast role="status" aria-live="polite" hidden></div>
		<?php settings_errors( 'pix_cache_settings_group' ); ?>

		<header class="pix-ca-hero">
			<div class="pix-ca-hero-left">
				<h1>
					<?php esc_html_e( 'Cache & Performance', 'pix-gallery' ); ?>
					<span class="pix-ca-status-pill <?php echo esc_attr( $status_class ); ?>" data-pix-ca-status-pill><?php echo esc_html( $status_label ); ?></span>
				</h1>
				<p class="pix-ca-subtitle">
					<span class="pix-ca-meta-chip" data-pix-ca-backend-chip><?php echo esc_html( $backend_lbl ); ?></span>
					<span class="pix-ca-meta-chip" data-pix-ca-gen-chip><?php printf( esc_html__( 'Generation #%d', 'pix-gallery' ), (int) $snap['generation'] ); ?></span>
					<span class="pix-ca-meta-chip" data-pix-ca-since-chip><?php printf( esc_html__( 'Tracking since %s', 'pix-gallery' ), esc_html( pix_theme_cache_format_relative_time( (int) $stats['since'] ) ) ); ?></span>
				</p>
			</div>
			<div class="pix-ca-hero-actions">
				<button type="button" class="button" data-pix-cache-refresh><?php esc_html_e( 'Refresh Stats', 'pix-gallery' ); ?></button>
				<button type="button" class="button button-primary" data-pix-cache-purge><?php esc_html_e( 'Purge Cache', 'pix-gallery' ); ?></button>
				<button type="button" class="button" data-pix-cache-reset><?php esc_html_e( 'Reset Stats', 'pix-gallery' ); ?></button>
				<?php if ( empty( $cfg['enabled_locked'] ) ) : ?>
					<button type="button" class="button <?php echo $enabled ? 'pix-ca-btn-danger' : 'pix-ca-btn-enable'; ?>" data-pix-cache-toggle>
						<?php echo $enabled ? esc_html__( 'Disable Caching', 'pix-gallery' ) : esc_html__( 'Enable Caching', 'pix-gallery' ); ?>
					</button>
				<?php endif; ?>
			</div>
		</header>

		<section class="pix-ca-kpi-grid">
			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Cache Hit Rate', 'pix-gallery' ); ?></div>
				<div class="pix-ca-donut-row">
					<div class="pix-ca-donut-wrap">
						<svg viewBox="0 0 88 88" width="88" height="88" aria-hidden="true">
							<circle class="pix-ca-ring-track" cx="44" cy="44" r="36" />
							<circle class="pix-ca-ring-fill" data-pix-ca-ring cx="44" cy="44" r="36" stroke-dasharray="<?php echo esc_attr( number_format( $circum, 2, '.', '' ) ); ?>" stroke-dashoffset="<?php echo esc_attr( number_format( $dash_offset, 2, '.', '' ) ); ?>" />
						</svg>
						<span class="pix-ca-ring-text" data-pix-ca-hit-rate><?php echo esc_html( number_format( $hit_rate, 1 ) ); ?>%</span>
					</div>
					<div class="pix-ca-kpi-stack">
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Hits', 'pix-gallery' ); ?></span><strong data-pix-ca-hits><?php echo esc_html( number_format_i18n( (int) $stats['hits'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Misses', 'pix-gallery' ); ?></span><strong data-pix-ca-misses><?php echo esc_html( number_format_i18n( (int) $stats['misses'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'REST 304', 'pix-gallery' ); ?></span><strong data-pix-ca-rest304><?php echo esc_html( number_format_i18n( (int) $stats['rest_304'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Bypasses', 'pix-gallery' ); ?></span><strong data-pix-ca-bypasses><?php echo esc_html( number_format_i18n( (int) $stats['bypasses'] ) ); ?></strong></div>
					</div>
				</div>
			</div>

			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Latency & Compute Saved', 'pix-gallery' ); ?></div>
				<div class="pix-ca-big-metric" data-pix-ca-saved><?php $sv = (float) $stats['time_saved_ms']; echo esc_html( $sv >= 1000 ? number_format( $sv / 1000, 2 ) . ' s' : number_format( $sv, 1 ) . ' ms' ); ?></div>
				<div class="pix-ca-muted-caption"><?php esc_html_e( 'Estimated server render time saved', 'pix-gallery' ); ?></div>
				<div class="pix-ca-bar-group">
					<div class="pix-ca-bar-label"><span><?php esc_html_e( 'Avg Hit', 'pix-gallery' ); ?></span><strong data-pix-ca-avg-hit><?php echo esc_html( number_format( (float) $stats['avg_hit_ms'], 2 ) ); ?> ms</strong></div>
					<div class="pix-ca-bar-track"><div class="pix-ca-bar-fill is-hit" data-pix-ca-hit-bar style="width:<?php echo esc_attr( (string) $hit_bar_pct ); ?>%"></div></div>
					<div class="pix-ca-bar-label"><span><?php esc_html_e( 'Avg Miss', 'pix-gallery' ); ?></span><strong data-pix-ca-avg-miss><?php echo esc_html( number_format( (float) $stats['avg_miss_ms'], 2 ) ); ?> ms</strong></div>
					<div class="pix-ca-bar-track"><div class="pix-ca-bar-fill is-miss" data-pix-ca-miss-bar style="width:<?php echo esc_attr( (string) $miss_bar_pct ); ?>%"></div></div>
				</div>
			</div>

			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Invalidation & Generation', 'pix-gallery' ); ?></div>
				<div class="pix-ca-big-metric" data-pix-ca-gen-big>#<?php echo esc_html( (string) (int) $snap['generation'] ); ?></div>
				<div class="pix-ca-muted-caption" data-pix-ca-last-purge>
					<?php
					echo esc_html(
						(int) $stats['last_purge_at'] > 0
							? sprintf( __( 'Last purge: %1$s (%2$s)', 'pix-gallery' ), pix_theme_cache_format_relative_time( (int) $stats['last_purge_at'] ), (string) $stats['last_purge_reason'] )
							: __( 'No invalidations recorded yet', 'pix-gallery' )
					);
					?>
				</div>
				<div class="pix-ca-kpi-stack pix-ca-mt-sm">
					<div class="pix-ca-kv"><span><?php esc_html_e( 'Auto Invalidations', 'pix-gallery' ); ?></span><strong data-pix-ca-purges-auto><?php echo esc_html( number_format_i18n( (int) $stats['purges_auto'] ) ); ?></strong></div>
					<div class="pix-ca-kv"><span><?php esc_html_e( 'Manual Purges', 'pix-gallery' ); ?></span><strong data-pix-ca-purges-manual><?php echo esc_html( number_format_i18n( (int) $stats['purges_manual'] ) ); ?></strong></div>
					<div class="pix-ca-kv"><span><?php esc_html_e( 'Cache Writes', 'pix-gallery' ); ?></span><strong data-pix-ca-writes><?php echo esc_html( number_format_i18n( (int) $stats['writes'] ) ); ?></strong></div>
				</div>
			</div>

			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Object Cache / Redis Telemetry', 'pix-gallery' ); ?></div>
				<?php if ( ! empty( $oc['connected'] ) ) : ?>
					<div class="pix-ca-kv-top">
						<span class="pix-ca-big-metric-sm" data-pix-ca-oc-mem><?php echo esc_html( (string) $oc['used_memory_human'] ); ?></span>
						<span class="pix-ca-muted-caption" data-pix-ca-oc-max>/ <?php echo esc_html( (string) $oc['maxmemory_human'] ); ?></span>
					</div>
					<div class="pix-ca-bar-track pix-ca-mt-xs"><div class="pix-ca-bar-fill is-mem" data-pix-ca-oc-mem-bar style="width:<?php echo esc_attr( (string) ( null !== $oc['memory_pct'] ? (float) $oc['memory_pct'] : 0.0 ) ); ?>%"></div></div>
					<div class="pix-ca-kpi-stack pix-ca-mt-sm">
						<div class="pix-ca-kv"><span><?php esc_html_e( 'DB Keys', 'pix-gallery' ); ?> (db<?php echo esc_html( (string) $oc['db_index'] ); ?>)</span><strong data-pix-ca-oc-keys><?php echo esc_html( number_format_i18n( (int) ( $oc['db_keys'] ?? 0 ) ) ); ?> <small>(<?php echo esc_html( number_format_i18n( (int) ( $oc['db_expires'] ?? 0 ) ) ); ?> TTL)</small></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Global Hit Ratio', 'pix-gallery' ); ?></span><strong data-pix-ca-oc-ratio><?php echo esc_html( null !== $oc['server_hit_ratio'] ? number_format( (float) $oc['server_hit_ratio'], 1 ) . '%' : '—' ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Policy / Evicted', 'pix-gallery' ); ?></span><strong data-pix-ca-oc-policy><?php echo esc_html( ( (string) $oc['eviction_policy'] ?: '—' ) . ' / ' . number_format_i18n( (int) $oc['evicted_keys'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Uptime', 'pix-gallery' ); ?></span><strong data-pix-ca-oc-uptime><?php echo esc_html( pix_theme_cache_format_uptime( (int) $oc['uptime_seconds'] ) ); ?></strong></div>
					</div>
				<?php else : ?>
					<p class="pix-ca-fallback-copy"><?php esc_html_e( 'No persistent Redis/Memcached drop-in detected. Running safely with in-request memory, a single bounded transient for filter terms, and browser ETag/304 revalidation.', 'pix-gallery' ); ?></p>
					<div class="pix-ca-kpi-stack"><div class="pix-ca-kv"><span><?php esc_html_e( 'Request Hits / Misses', 'pix-gallery' ); ?></span><strong><?php echo esc_html( (int) $oc['req_hits'] . ' / ' . (int) $oc['req_misses'] ); ?></strong></div></div>
				<?php endif; ?>
			</div>
		</section>

		<section class="pix-ca-two-col">
			<div class="pix-ca-card">
				<h2 class="pix-ca-card-title"><?php esc_html_e( 'Per-Channel Performance', 'pix-gallery' ); ?></h2>
				<div class="pix-ca-table-wrap">
					<table class="pix-ca-table">
						<thead><tr><th><?php esc_html_e( 'Channel', 'pix-gallery' ); ?></th><th><?php esc_html_e( 'Status', 'pix-gallery' ); ?></th><th class="num"><?php esc_html_e( 'Hits', 'pix-gallery' ); ?></th><th class="num"><?php esc_html_e( 'Misses', 'pix-gallery' ); ?></th><th class="num"><?php esc_html_e( 'Writes', 'pix-gallery' ); ?></th><th><?php esc_html_e( 'Hit Rate', 'pix-gallery' ); ?></th></tr></thead>
						<tbody data-pix-ca-channels-body>
							<?php foreach ( $stats['channels'] as $ch ) : ?>
								<?php $ch_rate = $ch['hit_rate']; ?>
								<tr>
									<td><strong><?php echo esc_html( $ch['label'] ); ?></strong><div class="pix-ca-row-desc"><?php echo esc_html( $ch['description'] ); ?></div></td>
									<td><span class="pix-ca-mini-pill <?php echo ! empty( $ch['enabled'] ) ? 'is-on' : 'is-off'; ?>"><?php echo ! empty( $ch['enabled'] ) ? esc_html__( 'On', 'pix-gallery' ) : esc_html__( 'Off', 'pix-gallery' ); ?></span></td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $ch['hits'] ) ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $ch['misses'] ) ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $ch['writes'] ) ); ?></td>
									<td class="pix-ca-rate-cell"><div class="pix-ca-bar-track is-inline"><div class="pix-ca-bar-fill is-hit" style="width:<?php echo esc_attr( (string) ( null !== $ch_rate ? (float) $ch_rate : 0.0 ) ); ?>%"></div></div><span><?php echo esc_html( null !== $ch_rate ? number_format( (float) $ch_rate, 1 ) . '%' : '—' ); ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="pix-ca-card">
				<h2 class="pix-ca-card-title"><?php esc_html_e( 'Recent Cache Invalidations', 'pix-gallery' ); ?></h2>
				<ul class="pix-ca-log" data-pix-ca-purge-log>
					<?php if ( empty( $stats['recent_purges'] ) ) : ?>
						<li class="pix-ca-log-empty"><?php esc_html_e( 'No invalidations logged yet.', 'pix-gallery' ); ?></li>
					<?php else : ?>
						<?php foreach ( $stats['recent_purges'] as $entry ) : ?>
							<li class="pix-ca-log-item">
								<span class="pix-ca-mini-pill <?php echo ! empty( $entry['automatic'] ) ? 'is-auto' : 'is-manual'; ?>"><?php echo ! empty( $entry['automatic'] ) ? esc_html__( 'Auto', 'pix-gallery' ) : esc_html__( 'Manual', 'pix-gallery' ); ?></span>
								<div class="pix-ca-log-body"><strong>#<?php echo esc_html( (string) (int) ( $entry['gen'] ?? 0 ) ); ?></strong><span><?php echo esc_html( (string) ( $entry['reason'] ?? '' ) ); ?></span></div>
								<time><?php echo esc_html( pix_theme_cache_format_relative_time( (int) ( $entry['time'] ?? 0 ) ) ); ?></time>
							</li>
						<?php endforeach; ?>
					<?php endif; ?>
				</ul>
			</div>
		</section>

		<form method="post" action="options.php" class="pix-ca-settings-form <?php echo $enabled ? '' : 'is-master-disabled'; ?>" data-pix-ca-settings-form>
			<?php settings_fields( 'pix_cache_settings_group' ); ?>
			<div class="pix-ca-config-grid">
				<div class="pix-ca-card">
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Master Switch, Audience & TTL', 'pix-gallery' ); ?></h2>
					<div class="pix-ca-field pix-ca-field-toggle">
						<div><label for="pix_enable_fragment_cache"><strong><?php esc_html_e( 'Enable Pix Gallery Caching', 'pix-gallery' ); ?></strong></label><p class="description"><?php esc_html_e( 'Master kill switch for server cache, ETag/304, client storage, and hover prefetch.', 'pix-gallery' ); ?></p></div>
						<label class="pix-ca-switch"><input type="hidden" name="pix_enable_fragment_cache" value="0" /><input type="checkbox" id="pix_enable_fragment_cache" name="pix_enable_fragment_cache" value="1" data-pix-ca-master-checkbox <?php checked( $enabled ); ?> <?php disabled( ! empty( $cfg['enabled_locked'] ) ); ?> /><span class="pix-ca-slider"></span></label>
					</div>
					<div class="pix-ca-field pix-ca-dependent">
						<label for="pix_cache_audience"><strong><?php esc_html_e( 'Cache Audience', 'pix-gallery' ); ?></strong></label>
						<select id="pix_cache_audience" name="pix_cache_audience">
							<option value="all" <?php selected( $cfg['audience'], 'all' ); ?>><?php esc_html_e( 'Guests & Logged-In Viewer Buckets (Recommended)', 'pix-gallery' ); ?></option>
							<option value="guests" <?php selected( $cfg['audience'], 'guests' ); ?>><?php esc_html_e( 'Logged-Out Guests Only', 'pix-gallery' ); ?></option>
						</select>
					</div>
					<div class="pix-ca-field pix-ca-dependent">
						<label for="pix_cache_ttl_seconds"><strong><?php esc_html_e( 'Entry TTL (seconds)', 'pix-gallery' ); ?></strong></label>
						<div class="pix-ca-ttl-row">
							<input type="number" id="pix_cache_ttl_seconds" name="pix_cache_ttl_seconds" min="60" max="86400" step="60" class="small-text" value="<?php echo esc_attr( (string) (int) $cfg['ttl'] ); ?>" <?php disabled( ! empty( $cfg['ttl_locked'] ) ); ?> />
							<div class="pix-ca-ttl-presets">
								<?php foreach ( $ttl_presets as $secs => $lbl ) : ?>
									<button type="button" class="button button-small" data-pix-ca-ttl-preset="<?php echo esc_attr( (string) $secs ); ?>" <?php disabled( ! empty( $cfg['ttl_locked'] ) ); ?>><?php echo esc_html( $lbl ); ?></button>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
				</div>

				<div class="pix-ca-card pix-ca-dependent">
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Server Cache Channels', 'pix-gallery' ); ?></h2>
					<?php
					foreach ( array(
						'gallery'   => __( 'Gallery Grids & Filter Bundles', 'pix-gallery' ),
						'slideshow' => __( 'Slideshow Batches & Slide Meta', 'pix-gallery' ),
						'terms'     => __( 'Filter-Bar Taxonomies', 'pix-gallery' ),
						'queries'   => __( 'Related Artworks & Counts', 'pix-gallery' ),
					) as $ch_key => $ch_lbl ) :
						$opt = 'pix_cache_channel_' . $ch_key;
						?>
						<div class="pix-ca-field pix-ca-field-toggle">
							<div><label for="<?php echo esc_attr( $opt ); ?>"><strong><?php echo esc_html( $ch_lbl ); ?></strong></label></div>
							<label class="pix-ca-switch"><input type="hidden" name="<?php echo esc_attr( $opt ); ?>" value="0" /><input type="checkbox" id="<?php echo esc_attr( $opt ); ?>" name="<?php echo esc_attr( $opt ); ?>" value="1" <?php checked( ! empty( $cfg['channels'][ $ch_key ] ) ); ?> /><span class="pix-ca-slider"></span></label>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="pix-ca-card pix-ca-dependent">
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Browser, ETag & Prefetch', 'pix-gallery' ); ?></h2>
					<div class="pix-ca-field pix-ca-field-toggle"><div><label for="pix_cache_enable_etag"><strong><?php esc_html_e( 'Weak ETag / HTTP 304', 'pix-gallery' ); ?></strong></label></div><label class="pix-ca-switch"><input type="hidden" name="pix_cache_enable_etag" value="0" /><input type="checkbox" id="pix_cache_enable_etag" name="pix_cache_enable_etag" value="1" <?php checked( ! empty( $cfg['enable_etag'] ) ); ?> /><span class="pix-ca-slider"></span></label></div>
					<div class="pix-ca-field pix-ca-field-toggle"><div><label for="pix_cache_client_storage"><strong><?php esc_html_e( 'sessionStorage Filter Cache', 'pix-gallery' ); ?></strong></label></div><label class="pix-ca-switch"><input type="hidden" name="pix_cache_client_storage" value="0" /><input type="checkbox" id="pix_cache_client_storage" name="pix_cache_client_storage" value="1" <?php checked( ! empty( $cfg['client_storage'] ) ); ?> /><span class="pix-ca-slider"></span></label></div>
					<div class="pix-ca-field pix-ca-field-inline"><label for="pix_cache_client_limit"><strong><?php esc_html_e( 'Max Client Cached Views', 'pix-gallery' ); ?></strong></label><input type="number" id="pix_cache_client_limit" name="pix_cache_client_limit" min="5" max="50" class="small-text" value="<?php echo esc_attr( (string) (int) $cfg['client_limit'] ); ?>" /></div>
					<div class="pix-ca-field pix-ca-field-toggle"><div><label for="pix_cache_hover_prefetch"><strong><?php esc_html_e( 'Hover / Focus Intent Prefetch', 'pix-gallery' ); ?></strong></label></div><label class="pix-ca-switch"><input type="hidden" name="pix_cache_hover_prefetch" value="0" /><input type="checkbox" id="pix_cache_hover_prefetch" name="pix_cache_hover_prefetch" value="1" <?php checked( ! empty( $cfg['hover_prefetch'] ) ); ?> /><span class="pix-ca-slider"></span></label></div>
					<div class="pix-ca-field pix-ca-field-inline"><label for="pix_cache_prefetch_delay_ms"><strong><?php esc_html_e( 'Prefetch Hover Delay (ms)', 'pix-gallery' ); ?></strong></label><input type="number" id="pix_cache_prefetch_delay_ms" name="pix_cache_prefetch_delay_ms" min="40" max="500" step="10" class="small-text" value="<?php echo esc_attr( (string) (int) $cfg['prefetch_delay_ms'] ); ?>" /></div>
				</div>

				<div class="pix-ca-card">
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Telemetry, Debug & wp-config.php', 'pix-gallery' ); ?></h2>
					<div class="pix-ca-field pix-ca-field-toggle"><div><label for="pix_cache_track_stats"><strong><?php esc_html_e( 'Collect Cache Statistics', 'pix-gallery' ); ?></strong></label></div><label class="pix-ca-switch"><input type="hidden" name="pix_cache_track_stats" value="0" /><input type="checkbox" id="pix_cache_track_stats" name="pix_cache_track_stats" value="1" <?php checked( ! empty( $cfg['track_stats'] ) ); ?> /><span class="pix-ca-slider"></span></label></div>
					<div class="pix-ca-field pix-ca-field-toggle"><div><label for="pix_cache_debug_headers"><strong><?php esc_html_e( 'Emit X-Pix-Cache Headers', 'pix-gallery' ); ?></strong></label></div><label class="pix-ca-switch"><input type="hidden" name="pix_cache_debug_headers" value="0" /><input type="checkbox" id="pix_cache_debug_headers" name="pix_cache_debug_headers" value="1" <?php checked( ! empty( $cfg['debug_headers'] ) ); ?> /><span class="pix-ca-slider"></span></label></div>
					<div class="pix-ca-const-box"><strong><?php esc_html_e( 'Optional wp-config.php Overrides', 'pix-gallery' ); ?></strong><pre>define('PIX_ENABLE_FRAGMENT_CACHE', true);
define('PIX_CACHE_TTL', 3600);</pre></div>
				</div>
			</div>
			<div class="pix-ca-submit-row"><?php submit_button( __( 'Save Cache Settings', 'pix-gallery' ), 'primary large', 'submit', false ); ?></div>
		</form>
	</div>
	<?php
}
