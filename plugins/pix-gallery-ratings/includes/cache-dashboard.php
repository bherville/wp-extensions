<?php
/**
 * Dedicated WP Admin dashboard & granular configuration screen: Pix Gallery → Cache & Performance.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register all cache configuration options under pix_cache_settings_group.
 */
function pix_register_cache_settings(): void {
	$bool_sanitize = static function ( $value ): string {
		return empty( $value ) ? '0' : '1';
	};

	register_setting(
		'pix_cache_settings_group',
		'pix_enable_fragment_cache',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => $bool_sanitize,
		)
	);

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
		register_setting(
			'pix_cache_settings_group',
			'pix_cache_channel_' . $ch,
			array(
				'type'              => 'string',
				'default'           => '1',
				'sanitize_callback' => $bool_sanitize,
			)
		);
	}

	register_setting(
		'pix_cache_settings_group',
		'pix_cache_enable_etag',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => $bool_sanitize,
		)
	);

	register_setting(
		'pix_cache_settings_group',
		'pix_cache_client_storage',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => $bool_sanitize,
		)
	);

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

	register_setting(
		'pix_cache_settings_group',
		'pix_cache_hover_prefetch',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => $bool_sanitize,
		)
	);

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

	register_setting(
		'pix_cache_settings_group',
		'pix_cache_track_stats',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => $bool_sanitize,
		)
	);

	register_setting(
		'pix_cache_settings_group',
		'pix_cache_debug_headers',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => $bool_sanitize,
		)
	);
}
add_action( 'admin_init', 'pix_register_cache_settings' );

/**
 * Allow users with edit_theme_options (not just manage_options) to save cache settings.
 */
function pix_cache_settings_capability(): string {
	return current_user_can( 'manage_options' ) ? 'manage_options' : 'edit_theme_options';
}
add_filter( 'option_page_capability_pix_cache_settings_group', 'pix_cache_settings_capability' );

/**
 * Register the Cache & Performance submenu under the shared Pix Gallery menu.
 */
function pix_register_cache_dashboard_submenu(): void {
	if ( defined( 'PIX_ADMIN_CACHE_PAGE_REGISTERED' ) ) {
		return;
	}
	define( 'PIX_ADMIN_CACHE_PAGE_REGISTERED', true );

	$cap = current_user_can( 'manage_options' ) ? 'manage_options' : 'edit_theme_options';
	add_submenu_page(
		'pix-gallery',
		__( 'Pix Gallery — Cache & Performance', 'pix-gallery-ratings' ),
		__( 'Cache & Performance', 'pix-gallery-ratings' ),
		$cap,
		'pix-gallery-cache',
		'pix_render_cache_dashboard_page'
	);
}
add_action( 'admin_menu', 'pix_register_cache_dashboard_submenu', 13 );

/**
 * Enqueue styles and live dashboard script exclusively on the Cache & Performance screen.
 */
function pix_cache_admin_enqueue_assets( string $hook ): void {
	$page = function_exists( 'pix_get_current_admin_page_slug' ) ? pix_get_current_admin_page_slug() : '';
	if ( 'pix-gallery-cache' !== $page && 'pix-gallery_page_pix-gallery-cache' !== $hook ) {
		return;
	}

	wp_enqueue_style(
		'pix-cache-admin',
		PIX_RATINGS_URL . 'assets/pix-cache-admin.css',
		array(),
		PIX_RATINGS_VERSION
	);

	wp_enqueue_script(
		'pix-cache-admin',
		PIX_RATINGS_URL . 'assets/pix-cache-admin.js',
		array(),
		PIX_RATINGS_VERSION,
		true
	);

	wp_localize_script(
		'pix-cache-admin',
		'pixCacheAdminConfig',
		array(
			'restBase' => esc_url_raw( rest_url( 'pix/v1/cache' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'snapshot' => pix_get_cache_dashboard_snapshot(),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'pix_cache_admin_enqueue_assets' );

/**
 * Format uptime seconds into compact d/h/m label.
 */
function pix_cache_format_uptime( int $seconds ): string {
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
 * Format a timestamp into relative "X ago" label or em-dash.
 */
function pix_cache_format_relative_time( int $ts ): string {
	if ( $ts <= 0 ) {
		return '—';
	}
	/* translators: %s: Human time diff */
	return sprintf( __( '%s ago', 'pix-gallery-ratings' ), human_time_diff( $ts, time() ) );
}

/**
 * Render the Pix Gallery → Cache & Performance dashboard and configuration page.
 */
function pix_render_cache_dashboard_page(): void {
	if ( ! function_exists( 'pix_current_user_can_manage_cache' ) || ! pix_current_user_can_manage_cache() ) {
		return;
	}

	$snap         = pix_get_cache_dashboard_snapshot();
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
		? ( 'guests' === $cfg['audience'] ? __( 'Guests Only', 'pix-gallery-ratings' ) : __( 'Enabled', 'pix-gallery-ratings' ) )
		: __( 'Disabled', 'pix-gallery-ratings' );
	$backend_lbl  = ! empty( $oc['connected'] )
		? trim( 'Redis ' . ( '' !== $oc['version'] ? 'v' . $oc['version'] : '' ) )
		: (string) $oc['engine'];
	$ttl_presets  = array(
		300   => __( '5m', 'pix-gallery-ratings' ),
		900   => __( '15m', 'pix-gallery-ratings' ),
		3600  => __( '1h', 'pix-gallery-ratings' ),
		21600 => __( '6h', 'pix-gallery-ratings' ),
		86400 => __( '24h', 'pix-gallery-ratings' ),
	);
	?>
	<div class="wrap pix-admin-page pix-cache-admin" data-pix-cache-dashboard="1">
		<div class="pix-ca-toast" data-pix-ca-toast role="status" aria-live="polite" hidden></div>

		<?php settings_errors( 'pix_cache_settings_group' ); ?>

		<header class="pix-ca-hero">
			<div class="pix-ca-hero-left">
				<h1>
					<?php esc_html_e( 'Cache & Performance', 'pix-gallery-ratings' ); ?>
					<span class="pix-ca-status-pill <?php echo esc_attr( $status_class ); ?>" data-pix-ca-status-pill>
						<?php echo esc_html( $status_label ); ?>
					</span>
				</h1>
				<p class="pix-ca-subtitle">
					<span class="pix-ca-meta-chip" data-pix-ca-backend-chip><?php echo esc_html( $backend_lbl ); ?></span>
					<span class="pix-ca-meta-chip" data-pix-ca-gen-chip>
						<?php
						/* translators: %d: Generation number */
						printf( esc_html__( 'Generation #%d', 'pix-gallery-ratings' ), (int) $snap['generation'] );
						?>
					</span>
					<span class="pix-ca-meta-chip" data-pix-ca-since-chip>
						<?php
						/* translators: %s: Relative time */
						printf( esc_html__( 'Tracking since %s', 'pix-gallery-ratings' ), esc_html( pix_cache_format_relative_time( (int) $stats['since'] ) ) );
						?>
					</span>
				</p>
			</div>
			<div class="pix-ca-hero-actions">
				<button type="button" class="button" data-pix-cache-refresh>
					<?php esc_html_e( 'Refresh Stats', 'pix-gallery-ratings' ); ?>
				</button>
				<button type="button" class="button button-primary" data-pix-cache-purge>
					<?php esc_html_e( 'Purge Cache', 'pix-gallery-ratings' ); ?>
				</button>
				<button type="button" class="button" data-pix-cache-reset>
					<?php esc_html_e( 'Reset Stats', 'pix-gallery-ratings' ); ?>
				</button>
				<?php if ( empty( $cfg['enabled_locked'] ) ) : ?>
					<button type="button" class="button <?php echo $enabled ? 'pix-ca-btn-danger' : 'pix-ca-btn-enable'; ?>" data-pix-cache-toggle>
						<?php echo $enabled ? esc_html__( 'Disable Caching', 'pix-gallery-ratings' ) : esc_html__( 'Enable Caching', 'pix-gallery-ratings' ); ?>
					</button>
				<?php endif; ?>
			</div>
		</header>

		<section class="pix-ca-kpi-grid" aria-label="<?php esc_attr_e( 'Cache statistics overview', 'pix-gallery-ratings' ); ?>">
			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Cache Hit Rate', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-ca-donut-row">
					<div class="pix-ca-donut-wrap">
						<svg viewBox="0 0 88 88" width="88" height="88" aria-hidden="true">
							<circle class="pix-ca-ring-track" cx="44" cy="44" r="36" />
							<circle
								class="pix-ca-ring-fill"
								data-pix-ca-ring
								cx="44"
								cy="44"
								r="36"
								stroke-dasharray="<?php echo esc_attr( number_format( $circum, 2, '.', '' ) ); ?>"
								stroke-dashoffset="<?php echo esc_attr( number_format( $dash_offset, 2, '.', '' ) ); ?>"
							/>
						</svg>
						<span class="pix-ca-ring-text" data-pix-ca-hit-rate><?php echo esc_html( number_format( $hit_rate, 1 ) ); ?>%</span>
					</div>
					<div class="pix-ca-kpi-stack">
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Hits', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-hits><?php echo esc_html( number_format_i18n( (int) $stats['hits'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Misses', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-misses><?php echo esc_html( number_format_i18n( (int) $stats['misses'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'REST 304', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-rest304><?php echo esc_html( number_format_i18n( (int) $stats['rest_304'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Bypasses', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-bypasses><?php echo esc_html( number_format_i18n( (int) $stats['bypasses'] ) ); ?></strong></div>
					</div>
				</div>
			</div>

			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Latency & Compute Saved', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-ca-big-metric" data-pix-ca-saved>
					<?php
					$saved = (float) $stats['time_saved_ms'];
					echo esc_html( $saved >= 1000 ? number_format( $saved / 1000, 2 ) . ' s' : number_format( $saved, 1 ) . ' ms' );
					?>
				</div>
				<div class="pix-ca-muted-caption"><?php esc_html_e( 'Estimated server render time saved', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-ca-bar-group">
					<div class="pix-ca-bar-label">
						<span><?php esc_html_e( 'Avg Hit', 'pix-gallery-ratings' ); ?></span>
						<strong data-pix-ca-avg-hit><?php echo esc_html( number_format( (float) $stats['avg_hit_ms'], 2 ) ); ?> ms</strong>
					</div>
					<div class="pix-ca-bar-track"><div class="pix-ca-bar-fill is-hit" data-pix-ca-hit-bar style="width:<?php echo esc_attr( (string) $hit_bar_pct ); ?>%"></div></div>
					<div class="pix-ca-bar-label">
						<span><?php esc_html_e( 'Avg Miss', 'pix-gallery-ratings' ); ?></span>
						<strong data-pix-ca-avg-miss><?php echo esc_html( number_format( (float) $stats['avg_miss_ms'], 2 ) ); ?> ms</strong>
					</div>
					<div class="pix-ca-bar-track"><div class="pix-ca-bar-fill is-miss" data-pix-ca-miss-bar style="width:<?php echo esc_attr( (string) $miss_bar_pct ); ?>%"></div></div>
				</div>
			</div>

			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Invalidation & Generation', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-ca-big-metric" data-pix-ca-gen-big>#<?php echo esc_html( (string) (int) $snap['generation'] ); ?></div>
				<div class="pix-ca-muted-caption" data-pix-ca-last-purge>
					<?php
					echo esc_html(
						(int) $stats['last_purge_at'] > 0
							? sprintf(
								/* translators: 1: Relative time, 2: Reason */
								__( 'Last purge: %1$s (%2$s)', 'pix-gallery-ratings' ),
								pix_cache_format_relative_time( (int) $stats['last_purge_at'] ),
								(string) $stats['last_purge_reason']
							)
							: __( 'No invalidations recorded yet', 'pix-gallery-ratings' )
					);
					?>
				</div>
				<div class="pix-ca-kpi-stack pix-ca-mt-sm">
					<div class="pix-ca-kv"><span><?php esc_html_e( 'Auto Invalidations', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-purges-auto><?php echo esc_html( number_format_i18n( (int) $stats['purges_auto'] ) ); ?></strong></div>
					<div class="pix-ca-kv"><span><?php esc_html_e( 'Manual Purges', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-purges-manual><?php echo esc_html( number_format_i18n( (int) $stats['purges_manual'] ) ); ?></strong></div>
					<div class="pix-ca-kv"><span><?php esc_html_e( 'Cache Writes', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-writes><?php echo esc_html( number_format_i18n( (int) $stats['writes'] ) ); ?></strong></div>
				</div>
			</div>

			<div class="pix-ca-card pix-ca-kpi">
				<div class="pix-ca-kpi-head"><?php esc_html_e( 'Object Cache / Redis Telemetry', 'pix-gallery-ratings' ); ?></div>
				<?php if ( ! empty( $oc['connected'] ) ) : ?>
					<div class="pix-ca-kv-top">
						<span class="pix-ca-big-metric-sm" data-pix-ca-oc-mem><?php echo esc_html( (string) $oc['used_memory_human'] ); ?></span>
						<span class="pix-ca-muted-caption" data-pix-ca-oc-max>/ <?php echo esc_html( (string) $oc['maxmemory_human'] ); ?></span>
					</div>
					<?php $mem_pct = null !== $oc['memory_pct'] ? (float) $oc['memory_pct'] : 0.0; ?>
					<div class="pix-ca-bar-track pix-ca-mt-xs"><div class="pix-ca-bar-fill is-mem" data-pix-ca-oc-mem-bar style="width:<?php echo esc_attr( (string) $mem_pct ); ?>%"></div></div>
					<div class="pix-ca-kpi-stack pix-ca-mt-sm">
						<div class="pix-ca-kv"><span><?php esc_html_e( 'DB Keys', 'pix-gallery-ratings' ); ?> (db<?php echo esc_html( (string) $oc['db_index'] ); ?>)</span><strong data-pix-ca-oc-keys><?php echo esc_html( number_format_i18n( (int) ( $oc['db_keys'] ?? 0 ) ) ); ?> <small>(<?php echo esc_html( number_format_i18n( (int) ( $oc['db_expires'] ?? 0 ) ) ); ?> TTL)</small></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Global Hit Ratio', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-oc-ratio><?php echo esc_html( null !== $oc['server_hit_ratio'] ? number_format( (float) $oc['server_hit_ratio'], 1 ) . '%' : '—' ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Policy / Evicted', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-oc-policy><?php echo esc_html( ( (string) $oc['eviction_policy'] ?: '—' ) . ' / ' . number_format_i18n( (int) $oc['evicted_keys'] ) ); ?></strong></div>
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Uptime', 'pix-gallery-ratings' ); ?></span><strong data-pix-ca-oc-uptime><?php echo esc_html( pix_cache_format_uptime( (int) $oc['uptime_seconds'] ) ); ?></strong></div>
					</div>
				<?php else : ?>
					<p class="pix-ca-fallback-copy">
						<?php esc_html_e( 'No persistent Redis/Memcached object cache drop-in detected. Pix Gallery is running safely with in-request memory, a single bounded transient for filter terms, and browser ETag/304 revalidation.', 'pix-gallery-ratings' ); ?>
					</p>
					<div class="pix-ca-kpi-stack">
						<div class="pix-ca-kv"><span><?php esc_html_e( 'Request Hits / Misses', 'pix-gallery-ratings' ); ?></span><strong><?php echo esc_html( (int) $oc['req_hits'] . ' / ' . (int) $oc['req_misses'] ); ?></strong></div>
					</div>
				<?php endif; ?>
			</div>
		</section>

		<section class="pix-ca-two-col">
			<div class="pix-ca-card">
				<h2 class="pix-ca-card-title"><?php esc_html_e( 'Per-Channel Performance', 'pix-gallery-ratings' ); ?></h2>
				<div class="pix-ca-table-wrap">
					<table class="pix-ca-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Channel', 'pix-gallery-ratings' ); ?></th>
								<th><?php esc_html_e( 'Status', 'pix-gallery-ratings' ); ?></th>
								<th class="num"><?php esc_html_e( 'Hits', 'pix-gallery-ratings' ); ?></th>
								<th class="num"><?php esc_html_e( 'Misses', 'pix-gallery-ratings' ); ?></th>
								<th class="num"><?php esc_html_e( 'Writes', 'pix-gallery-ratings' ); ?></th>
								<th><?php esc_html_e( 'Hit Rate', 'pix-gallery-ratings' ); ?></th>
							</tr>
						</thead>
						<tbody data-pix-ca-channels-body>
							<?php foreach ( $stats['channels'] as $ch ) : ?>
								<?php
								$ch_rate = $ch['hit_rate'];
								$ch_pct  = ( null !== $ch_rate ) ? (float) $ch_rate : 0.0;
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( $ch['label'] ); ?></strong>
										<div class="pix-ca-row-desc"><?php echo esc_html( $ch['description'] ); ?></div>
									</td>
									<td>
										<span class="pix-ca-mini-pill <?php echo ! empty( $ch['enabled'] ) ? 'is-on' : 'is-off'; ?>">
											<?php echo ! empty( $ch['enabled'] ) ? esc_html__( 'On', 'pix-gallery-ratings' ) : esc_html__( 'Off', 'pix-gallery-ratings' ); ?>
										</span>
									</td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $ch['hits'] ) ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $ch['misses'] ) ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $ch['writes'] ) ); ?></td>
									<td class="pix-ca-rate-cell">
										<div class="pix-ca-bar-track is-inline"><div class="pix-ca-bar-fill is-hit" style="width:<?php echo esc_attr( (string) $ch_pct ); ?>%"></div></div>
										<span><?php echo esc_html( null !== $ch_rate ? number_format( (float) $ch_rate, 1 ) . '%' : '—' ); ?></span>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="pix-ca-card">
				<h2 class="pix-ca-card-title"><?php esc_html_e( 'Recent Cache Invalidations', 'pix-gallery-ratings' ); ?></h2>
				<ul class="pix-ca-log" data-pix-ca-purge-log>
					<?php if ( empty( $stats['recent_purges'] ) ) : ?>
						<li class="pix-ca-log-empty"><?php esc_html_e( 'No invalidations logged yet.', 'pix-gallery-ratings' ); ?></li>
					<?php else : ?>
						<?php foreach ( $stats['recent_purges'] as $entry ) : ?>
							<li class="pix-ca-log-item">
								<span class="pix-ca-mini-pill <?php echo ! empty( $entry['automatic'] ) ? 'is-auto' : 'is-manual'; ?>">
									<?php echo ! empty( $entry['automatic'] ) ? esc_html__( 'Auto', 'pix-gallery-ratings' ) : esc_html__( 'Manual', 'pix-gallery-ratings' ); ?>
								</span>
								<div class="pix-ca-log-body">
									<strong>#<?php echo esc_html( (string) (int) ( $entry['gen'] ?? 0 ) ); ?></strong>
									<span><?php echo esc_html( (string) ( $entry['reason'] ?? '' ) ); ?></span>
								</div>
								<time><?php echo esc_html( pix_cache_format_relative_time( (int) ( $entry['time'] ?? 0 ) ) ); ?></time>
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
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Master Switch, Audience & TTL', 'pix-gallery-ratings' ); ?></h2>

					<div class="pix-ca-field pix-ca-field-toggle">
						<div>
							<label for="pix_enable_fragment_cache"><strong><?php esc_html_e( 'Enable Pix Gallery Caching', 'pix-gallery-ratings' ); ?></strong></label>
							<p class="description">
								<?php
								esc_html_e( 'Master kill switch for server fragment cache, REST ETag/304, client sessionStorage cache, and hover prefetch.', 'pix-gallery-ratings' );
								if ( ! empty( $cfg['enabled_locked'] ) ) {
									echo ' ' . esc_html__( '(Locked by PIX_ENABLE_FRAGMENT_CACHE in wp-config.php.)', 'pix-gallery-ratings' );
								}
								?>
							</p>
						</div>
						<label class="pix-ca-switch">
							<input type="hidden" name="pix_enable_fragment_cache" value="0" />
							<input type="checkbox" id="pix_enable_fragment_cache" name="pix_enable_fragment_cache" value="1" data-pix-ca-master-checkbox <?php checked( $enabled ); ?> <?php disabled( ! empty( $cfg['enabled_locked'] ) ); ?> />
							<span class="pix-ca-slider"></span>
						</label>
					</div>

					<div class="pix-ca-field pix-ca-dependent">
						<label for="pix_cache_audience"><strong><?php esc_html_e( 'Cache Audience', 'pix-gallery-ratings' ); ?></strong></label>
						<select id="pix_cache_audience" name="pix_cache_audience">
							<option value="all" <?php selected( $cfg['audience'], 'all' ); ?>><?php esc_html_e( 'Guests & Logged-In Viewer Buckets (Recommended)', 'pix-gallery-ratings' ); ?></option>
							<option value="guests" <?php selected( $cfg['audience'], 'guests' ); ?>><?php esc_html_e( 'Logged-Out Guests Only', 'pix-gallery-ratings' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Choose whether signed-in users receive preference-scoped viewer-bucket cache hits or always render fresh.', 'pix-gallery-ratings' ); ?></p>
					</div>

					<div class="pix-ca-field pix-ca-dependent">
						<label for="pix_cache_ttl_seconds"><strong><?php esc_html_e( 'Entry TTL (seconds)', 'pix-gallery-ratings' ); ?></strong></label>
						<div class="pix-ca-ttl-row">
							<input type="number" id="pix_cache_ttl_seconds" name="pix_cache_ttl_seconds" min="60" max="86400" step="60" class="small-text" value="<?php echo esc_attr( (string) (int) $cfg['ttl'] ); ?>" <?php disabled( ! empty( $cfg['ttl_locked'] ) ); ?> />
							<div class="pix-ca-ttl-presets">
								<?php foreach ( $ttl_presets as $secs => $lbl ) : ?>
									<button type="button" class="button button-small" data-pix-ca-ttl-preset="<?php echo esc_attr( (string) $secs ); ?>" <?php disabled( ! empty( $cfg['ttl_locked'] ) ); ?>><?php echo esc_html( $lbl ); ?></button>
								<?php endforeach; ?>
							</div>
						</div>
						<p class="description">
							<?php
							esc_html_e( 'Range: 60–86400s (default 3600s). Content updates always invalidate instantly via generation bumps.', 'pix-gallery-ratings' );
							if ( ! empty( $cfg['ttl_locked'] ) ) {
								echo ' ' . esc_html__( '(Locked by PIX_CACHE_TTL in wp-config.php.)', 'pix-gallery-ratings' );
							}
							?>
						</p>
					</div>
				</div>

				<div class="pix-ca-card pix-ca-dependent">
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Server Cache Channels', 'pix-gallery-ratings' ); ?></h2>
					<?php
					$channel_fields = array(
						'gallery'   => array( __( 'Gallery Grids & Filter Bundles', 'pix-gallery-ratings' ), __( 'Caches initial gallery HTML and /pix-gallery/v1/gallery REST payloads.', 'pix-gallery-ratings' ) ),
						'slideshow' => array( __( 'Slideshow Batches & Slide Meta', 'pix-gallery-ratings' ), __( 'Caches /pix-gallery/v1/slideshow batches and extracted post images.', 'pix-gallery-ratings' ) ),
						'terms'     => array( __( 'Filter-Bar Taxonomies', 'pix-gallery-ratings' ), __( 'Caches categories, series, and popular tags.', 'pix-gallery-ratings' ) ),
						'queries'   => array( __( 'Related Artworks & Counts', 'pix-gallery-ratings' ), __( 'Caches related post IDs, post image counts, and pending review counts.', 'pix-gallery-ratings' ) ),
					);
					foreach ( $channel_fields as $ch_key => $ch_info ) :
						$opt_name = 'pix_cache_channel_' . $ch_key;
						?>
						<div class="pix-ca-field pix-ca-field-toggle">
							<div>
								<label for="<?php echo esc_attr( $opt_name ); ?>"><strong><?php echo esc_html( $ch_info[0] ); ?></strong></label>
								<p class="description"><?php echo esc_html( $ch_info[1] ); ?></p>
							</div>
							<label class="pix-ca-switch">
								<input type="hidden" name="<?php echo esc_attr( $opt_name ); ?>" value="0" />
								<input type="checkbox" id="<?php echo esc_attr( $opt_name ); ?>" name="<?php echo esc_attr( $opt_name ); ?>" value="1" <?php checked( ! empty( $cfg['channels'][ $ch_key ] ) ); ?> />
								<span class="pix-ca-slider"></span>
							</label>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="pix-ca-card pix-ca-dependent">
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Browser, ETag & Prefetch', 'pix-gallery-ratings' ); ?></h2>

					<div class="pix-ca-field pix-ca-field-toggle">
						<div>
							<label for="pix_cache_enable_etag"><strong><?php esc_html_e( 'Weak ETag / HTTP 304 Revalidation', 'pix-gallery-ratings' ); ?></strong></label>
							<p class="description"><?php esc_html_e( 'Returns lightweight 304 Not Modified on unchanged gallery/slideshow REST responses.', 'pix-gallery-ratings' ); ?></p>
						</div>
						<label class="pix-ca-switch">
							<input type="hidden" name="pix_cache_enable_etag" value="0" />
							<input type="checkbox" id="pix_cache_enable_etag" name="pix_cache_enable_etag" value="1" <?php checked( ! empty( $cfg['enable_etag'] ) ); ?> />
							<span class="pix-ca-slider"></span>
						</label>
					</div>

					<div class="pix-ca-field pix-ca-field-toggle">
						<div>
							<label for="pix_cache_client_storage"><strong><?php esc_html_e( 'Browser sessionStorage Filter Cache', 'pix-gallery-ratings' ); ?></strong></label>
							<p class="description"><?php esc_html_e( 'Persists filtered views across artwork page navigation within the same browser tab.', 'pix-gallery-ratings' ); ?></p>
						</div>
						<label class="pix-ca-switch">
							<input type="hidden" name="pix_cache_client_storage" value="0" />
							<input type="checkbox" id="pix_cache_client_storage" name="pix_cache_client_storage" value="1" <?php checked( ! empty( $cfg['client_storage'] ) ); ?> />
							<span class="pix-ca-slider"></span>
						</label>
					</div>

					<div class="pix-ca-field pix-ca-field-inline">
						<label for="pix_cache_client_limit"><strong><?php esc_html_e( 'Max Client Cached Views', 'pix-gallery-ratings' ); ?></strong></label>
						<input type="number" id="pix_cache_client_limit" name="pix_cache_client_limit" min="5" max="50" class="small-text" value="<?php echo esc_attr( (string) (int) $cfg['client_limit'] ); ?>" />
					</div>

					<div class="pix-ca-field pix-ca-field-toggle">
						<div>
							<label for="pix_cache_hover_prefetch"><strong><?php esc_html_e( 'Hover / Focus Intent Prefetch', 'pix-gallery-ratings' ); ?></strong></label>
							<p class="description"><?php esc_html_e( 'Prefetches filter chips and pagination links on hover (skipped automatically on Save-Data).', 'pix-gallery-ratings' ); ?></p>
						</div>
						<label class="pix-ca-switch">
							<input type="hidden" name="pix_cache_hover_prefetch" value="0" />
							<input type="checkbox" id="pix_cache_hover_prefetch" name="pix_cache_hover_prefetch" value="1" <?php checked( ! empty( $cfg['hover_prefetch'] ) ); ?> />
							<span class="pix-ca-slider"></span>
						</label>
					</div>

					<div class="pix-ca-field pix-ca-field-inline">
						<label for="pix_cache_prefetch_delay_ms"><strong><?php esc_html_e( 'Prefetch Hover Delay (ms)', 'pix-gallery-ratings' ); ?></strong></label>
						<input type="number" id="pix_cache_prefetch_delay_ms" name="pix_cache_prefetch_delay_ms" min="40" max="500" step="10" class="small-text" value="<?php echo esc_attr( (string) (int) $cfg['prefetch_delay_ms'] ); ?>" />
					</div>
				</div>

				<div class="pix-ca-card">
					<h2 class="pix-ca-card-title"><?php esc_html_e( 'Telemetry, Debug & wp-config.php', 'pix-gallery-ratings' ); ?></h2>

					<div class="pix-ca-field pix-ca-field-toggle">
						<div>
							<label for="pix_cache_track_stats"><strong><?php esc_html_e( 'Collect Cache Statistics', 'pix-gallery-ratings' ); ?></strong></label>
							<p class="description"><?php esc_html_e( 'Accumulates hit/miss counts and render timings in memory and flushes once on shutdown.', 'pix-gallery-ratings' ); ?></p>
						</div>
						<label class="pix-ca-switch">
							<input type="hidden" name="pix_cache_track_stats" value="0" />
							<input type="checkbox" id="pix_cache_track_stats" name="pix_cache_track_stats" value="1" <?php checked( ! empty( $cfg['track_stats'] ) ); ?> />
							<span class="pix-ca-slider"></span>
						</label>
					</div>

					<div class="pix-ca-field pix-ca-field-toggle">
						<div>
							<label for="pix_cache_debug_headers"><strong><?php esc_html_e( 'Emit X-Pix-Cache Debug Headers', 'pix-gallery-ratings' ); ?></strong></label>
							<p class="description"><?php esc_html_e( 'Adds X-Pix-Cache (HIT / MISS / HIT-304 / BYPASS / DISABLED) to gallery & slideshow REST responses.', 'pix-gallery-ratings' ); ?></p>
						</div>
						<label class="pix-ca-switch">
							<input type="hidden" name="pix_cache_debug_headers" value="0" />
							<input type="checkbox" id="pix_cache_debug_headers" name="pix_cache_debug_headers" value="1" <?php checked( ! empty( $cfg['debug_headers'] ) ); ?> />
							<span class="pix-ca-slider"></span>
						</label>
					</div>

					<div class="pix-ca-const-box">
						<strong><?php esc_html_e( 'Optional wp-config.php Overrides', 'pix-gallery-ratings' ); ?></strong>
						<pre>define('PIX_ENABLE_FRAGMENT_CACHE', true); // or false
define('PIX_CACHE_TTL', 3600);             // 60–86400s</pre>
					</div>
				</div>
			</div>

			<div class="pix-ca-submit-row">
				<?php submit_button( __( 'Save Cache Settings', 'pix-gallery-ratings' ), 'primary large', 'submit', false ); ?>
			</div>
		</form>
	</div>
	<?php
}
