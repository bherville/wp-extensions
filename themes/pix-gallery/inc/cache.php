<?php
/**
 * Theme-side portable cache helpers (delegates to pix-gallery-ratings when active;
 * provides standalone config, zero-SQL stats, Redis telemetry, and invalidation when theme runs alone).
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reset the standalone memoized cache configuration.
 */
function pix_theme_reset_cache_config_memo(): void {
	if ( function_exists( 'pix_reset_cache_config_memo' ) ) {
		pix_reset_cache_config_memo();
	}
	unset( $GLOBALS['pix_cache_cfg_memo'] );
}

/**
 * Return logical cache channel definitions (delegates to plugin when active).
 *
 * @return array<string, array{label: string, group: string, description: string}>
 */
function pix_theme_get_cache_channel_definitions(): array {
	if ( function_exists( 'pix_get_cache_channel_definitions' ) ) {
		return pix_get_cache_channel_definitions();
	}

	return array(
		'gallery'      => array(
			'label'       => __( 'Gallery Grids & Filter Bundles', 'pix-gallery' ),
			'group'       => 'gallery',
			'description' => __( 'Full HTML grid, archive header, labels, pagination, and initial slideshow payload.', 'pix-gallery' ),
		),
		'slideshow'    => array(
			'label'       => __( 'Slideshow REST Batches', 'pix-gallery' ),
			'group'       => 'slideshow',
			'description' => __( 'Paginated /pix-gallery/v1/slideshow JSON responses per viewer bucket.', 'pix-gallery' ),
		),
		'slide_meta'   => array(
			'label'       => __( 'Per-Post Slide Metadata', 'pix-gallery' ),
			'group'       => 'slideshow',
			'description' => __( 'Extracted post images, dimensions, ratings, origins, and tags.', 'pix-gallery' ),
		),
		'filter_terms' => array(
			'label'       => __( 'Filter-Bar Taxonomies', 'pix-gallery' ),
			'group'       => 'terms',
			'description' => __( 'Categories, series, and top-24 popular tags rendered in the filter bar.', 'pix-gallery' ),
		),
		'related'      => array(
			'label'       => __( 'Related Artworks', 'pix-gallery' ),
			'group'       => 'queries',
			'description' => __( 'Matched related post IDs on single artwork views.', 'pix-gallery' ),
		),
		'post_meta'    => array(
			'label'       => __( 'Post & Queue Counts', 'pix-gallery' ),
			'group'       => 'queries',
			'description' => __( 'Distinct image counts per post and pending review queue badge count.', 'pix-gallery' ),
		),
	);
}

/**
 * Map a logical stats channel name to its configuration toggle key.
 */
function pix_theme_map_cache_channel_group( string $channel ): string {
	if ( function_exists( 'pix_map_cache_channel_group' ) ) {
		return pix_map_cache_channel_group( $channel );
	}

	switch ( $channel ) {
		case 'gallery':
			return 'gallery';
		case 'slideshow':
		case 'slide_meta':
			return 'slideshow';
		case 'filter_terms':
		case 'terms':
			return 'terms';
		case 'related':
		case 'post_meta':
		case 'queries':
		default:
			return 'queries';
	}
}

/**
 * Return the full cache configuration (delegates to plugin when active).
 *
 * @return array<string, mixed>
 */
function pix_theme_get_cache_config(): array {
	if ( function_exists( 'pix_get_cache_config' ) ) {
		return pix_get_cache_config();
	}

	if ( isset( $GLOBALS['pix_cache_cfg_memo'] ) && is_array( $GLOBALS['pix_cache_cfg_memo'] ) ) {
		return $GLOBALS['pix_cache_cfg_memo'];
	}

	$enabled_locked = defined( 'PIX_ENABLE_FRAGMENT_CACHE' );
	$enabled        = $enabled_locked
		? (bool) PIX_ENABLE_FRAGMENT_CACHE
		: ( '0' !== (string) get_option( 'pix_enable_fragment_cache', '1' ) );

	$audience   = ( 'guests' === sanitize_key( (string) get_option( 'pix_cache_audience', 'all' ) ) ) ? 'guests' : 'all';
	$ttl_locked = defined( 'PIX_CACHE_TTL' );
	$raw_ttl    = $ttl_locked ? (int) PIX_CACHE_TTL : (int) get_option( 'pix_cache_ttl_seconds', 3600 );
	$ttl        = max( 60, (int) apply_filters( 'pix_cache_ttl', max( 60, min( 86400, $raw_ttl ) ) ) );

	$cfg = array(
		'enabled'           => $enabled,
		'enabled_locked'    => $enabled_locked,
		'audience'          => $audience,
		'ttl'               => $ttl,
		'ttl_locked'        => $ttl_locked,
		'channels'          => array(
			'gallery'   => '0' !== (string) get_option( 'pix_cache_channel_gallery', '1' ),
			'slideshow' => '0' !== (string) get_option( 'pix_cache_channel_slideshow', '1' ),
			'terms'     => '0' !== (string) get_option( 'pix_cache_channel_terms', '1' ),
			'queries'   => '0' !== (string) get_option( 'pix_cache_channel_queries', '1' ),
		),
		'enable_etag'       => '0' !== (string) get_option( 'pix_cache_enable_etag', '1' ),
		'client_storage'    => '0' !== (string) get_option( 'pix_cache_client_storage', '1' ),
		'client_limit'      => max( 5, min( 50, (int) get_option( 'pix_cache_client_limit', 20 ) ) ),
		'hover_prefetch'    => '0' !== (string) get_option( 'pix_cache_hover_prefetch', '1' ),
		'prefetch_delay_ms' => max( 40, min( 500, (int) get_option( 'pix_cache_prefetch_delay_ms', 90 ) ) ),
		'track_stats'       => '0' !== (string) get_option( 'pix_cache_track_stats', '1' ),
		'debug_headers'     => '0' !== (string) get_option( 'pix_cache_debug_headers', '1' ),
	);

	$GLOBALS['pix_cache_cfg_memo'] = $cfg;

	return $cfg;
}

/**
 * Determine whether fragment & REST caching is master-enabled.
 */
function pix_theme_is_cache_enabled(): bool {
	$cfg = pix_theme_get_cache_config();
	return ! empty( $cfg['enabled'] );
}

/**
 * Determine whether caching is active for the current visitor (respects Audience setting).
 */
function pix_theme_is_cache_enabled_for_current_viewer(): bool {
	if ( function_exists( 'pix_is_cache_enabled_for_current_viewer' ) ) {
		return pix_is_cache_enabled_for_current_viewer();
	}

	$cfg = pix_theme_get_cache_config();
	if ( empty( $cfg['enabled'] ) ) {
		return false;
	}
	if ( 'guests' === $cfg['audience'] && is_user_logged_in() ) {
		return false;
	}

	return true;
}

/**
 * Determine whether a specific logical cache channel is enabled for the current visitor.
 */
function pix_theme_is_cache_channel_enabled( string $channel ): bool {
	if ( function_exists( 'pix_is_cache_channel_enabled' ) ) {
		return pix_is_cache_channel_enabled( $channel );
	}
	if ( ! pix_theme_is_cache_enabled_for_current_viewer() ) {
		return false;
	}

	$cfg   = pix_theme_get_cache_config();
	$group = pix_theme_map_cache_channel_group( $channel );

	return ! empty( $cfg['channels'][ $group ] );
}

/**
 * Check whether WordPress has a persistent external object cache (Redis / Memcached).
 */
function pix_theme_is_persistent_object_cache(): bool {
	if ( function_exists( 'pix_is_persistent_object_cache' ) ) {
		return pix_is_persistent_object_cache();
	}

	return (bool) wp_using_ext_object_cache();
}

/**
 * Return the configured cache TTL in seconds.
 */
function pix_theme_get_cache_ttl(): int {
	$cfg = pix_theme_get_cache_config();
	return (int) $cfg['ttl'];
}

/**
 * Record an in-memory cache statistic delta (delegates to plugin when active).
 */
function pix_theme_record_cache_stat( string $metric, int $delta = 1, string $channel = '' ): void {
	if ( function_exists( 'pix_cache_record_stat' ) ) {
		pix_cache_record_stat( $metric, $delta, $channel );
		return;
	}
	if ( $delta <= 0 ) {
		return;
	}
	$cfg = pix_theme_get_cache_config();
	if ( empty( $cfg['track_stats'] ) ) {
		return;
	}

	$allowed = array( 'hits', 'misses', 'writes', 'bypasses', 'rest_304', 'rest_200_hit', 'rest_200_miss' );
	if ( ! in_array( $metric, $allowed, true ) ) {
		return;
	}

	if ( ! isset( $GLOBALS['pix_cache_req_deltas'] ) || ! is_array( $GLOBALS['pix_cache_req_deltas'] ) ) {
		$GLOBALS['pix_cache_req_deltas'] = array(
			'metrics'          => array(),
			'channels'         => array(),
			'hit_ms_total'     => 0.0,
			'hit_timed_count'  => 0,
			'miss_ms_total'    => 0.0,
			'miss_timed_count' => 0,
		);
	}

	$GLOBALS['pix_cache_req_deltas']['metrics'][ $metric ] = ( $GLOBALS['pix_cache_req_deltas']['metrics'][ $metric ] ?? 0 ) + $delta;

	if ( '' !== $channel && in_array( $metric, array( 'hits', 'misses', 'writes' ), true ) ) {
		$defs = pix_theme_get_cache_channel_definitions();
		if ( isset( $defs[ $channel ] ) ) {
			if ( ! isset( $GLOBALS['pix_cache_req_deltas']['channels'][ $channel ] ) ) {
				$GLOBALS['pix_cache_req_deltas']['channels'][ $channel ] = array();
			}
			$GLOBALS['pix_cache_req_deltas']['channels'][ $channel ][ $metric ] = ( $GLOBALS['pix_cache_req_deltas']['channels'][ $channel ][ $metric ] ?? 0 ) + $delta;
		}
	}
}

/**
 * Record elapsed milliseconds for a gallery/slideshow cache hit or miss.
 */
function pix_theme_record_cache_timing( bool $is_hit, float $elapsed_ms ): void {
	if ( function_exists( 'pix_cache_record_timing' ) ) {
		pix_cache_record_timing( $is_hit, $elapsed_ms );
		return;
	}
	$cfg = pix_theme_get_cache_config();
	if ( empty( $cfg['track_stats'] ) || $elapsed_ms < 0 ) {
		return;
	}

	$clamped = min( 30000.0, $elapsed_ms );
	if ( ! isset( $GLOBALS['pix_cache_req_deltas'] ) || ! is_array( $GLOBALS['pix_cache_req_deltas'] ) ) {
		$GLOBALS['pix_cache_req_deltas'] = array(
			'metrics'          => array(),
			'channels'         => array(),
			'hit_ms_total'     => 0.0,
			'hit_timed_count'  => 0,
			'miss_ms_total'    => 0.0,
			'miss_timed_count' => 0,
		);
	}

	if ( $is_hit ) {
		$GLOBALS['pix_cache_req_deltas']['hit_ms_total']    += $clamped;
		$GLOBALS['pix_cache_req_deltas']['hit_timed_count'] += 1;
	} else {
		$GLOBALS['pix_cache_req_deltas']['miss_ms_total']    += $clamped;
		$GLOBALS['pix_cache_req_deltas']['miss_timed_count'] += 1;
	}
}

/**
 * Read the current atomic cache generation counter.
 */
function pix_theme_get_cache_generation(): int {
	if ( function_exists( 'pix_get_cache_generation' ) ) {
		return pix_get_cache_generation();
	}

	if ( isset( $GLOBALS['pix_cache_gen_memo'] ) && is_int( $GLOBALS['pix_cache_gen_memo'] ) && $GLOBALS['pix_cache_gen_memo'] >= 1 ) {
		return $GLOBALS['pix_cache_gen_memo'];
	}

	$cached = wp_cache_get( 'generation', 'pix_gallery', false, $hit );
	if ( $hit && is_numeric( $cached ) && (int) $cached >= 1 ) {
		$gen                           = (int) $cached;
		$GLOBALS['pix_cache_gen_memo'] = $gen;
		return $gen;
	}

	$gen = max( 1, (int) get_option( 'pix_cache_generation', 1 ) );
	wp_cache_set( 'generation', $gen, 'pix_gallery', 0 );
	$GLOBALS['pix_cache_gen_memo'] = $gen;

	return $gen;
}

/**
 * Default standalone empty stats envelope.
 *
 * @return array<string, mixed>
 */
function pix_theme_get_empty_cache_stats(): array {
	if ( function_exists( 'pix_get_empty_cache_stats' ) ) {
		return pix_get_empty_cache_stats();
	}

	$now      = time();
	$channels = array();
	foreach ( array_keys( pix_theme_get_cache_channel_definitions() ) as $ch ) {
		$channels[ $ch ] = array(
			'hits'   => 0,
			'misses' => 0,
			'writes' => 0,
		);
	}

	return array(
		'since'             => $now,
		'updated_at'        => $now,
		'last_db_sync'      => $now,
		'hits'              => 0,
		'misses'            => 0,
		'writes'            => 0,
		'bypasses'          => 0,
		'rest_304'          => 0,
		'rest_200_hit'      => 0,
		'rest_200_miss'     => 0,
		'hit_ms_total'      => 0.0,
		'hit_timed_count'   => 0,
		'miss_ms_total'     => 0.0,
		'miss_timed_count'  => 0,
		'purges_auto'       => 0,
		'purges_manual'     => 0,
		'last_purge_at'     => 0,
		'last_purge_reason' => '',
		'recent_purges'     => array(),
		'channels'          => $channels,
	);
}

/**
 * Load persisted stats envelope (standalone fallback).
 *
 * @return array<string, mixed>
 */
function pix_theme_load_cache_stats_raw(): array {
	if ( function_exists( 'pix_load_cache_stats_raw' ) ) {
		return pix_load_cache_stats_raw();
	}

	$base   = pix_theme_get_empty_cache_stats();
	$stored = wp_cache_get( 'stats_v1', 'pix_gallery_stats', false, $hit );

	if ( ! $hit || ! is_array( $stored ) ) {
		$opt    = get_option( 'pix_cache_stats_snapshot', array() );
		$stored = ( is_array( $opt ) && ! empty( $opt ) ) ? $opt : $base;
		wp_cache_set( 'stats_v1', $stored, 'pix_gallery_stats', 0 );
	}

	$merged = array_merge( $base, $stored );
	if ( ! isset( $merged['channels'] ) || ! is_array( $merged['channels'] ) ) {
		$merged['channels'] = $base['channels'];
	} else {
		foreach ( $base['channels'] as $ch => $defaults ) {
			$cur                       = isset( $merged['channels'][ $ch ] ) && is_array( $merged['channels'][ $ch ] ) ? $merged['channels'][ $ch ] : array();
			$merged['channels'][ $ch ] = array_merge( $defaults, $cur );
		}
	}
	if ( ! isset( $merged['recent_purges'] ) || ! is_array( $merged['recent_purges'] ) ) {
		$merged['recent_purges'] = array();
	}

	return $merged;
}

/**
 * Reset collected cache statistics.
 *
 * @return array<string, mixed>
 */
function pix_theme_reset_cache_stats(): array {
	if ( function_exists( 'pix_reset_cache_stats' ) ) {
		return pix_reset_cache_stats();
	}

	unset( $GLOBALS['pix_cache_req_deltas'] );
	$empty = pix_theme_get_empty_cache_stats();
	wp_cache_set( 'stats_v1', $empty, 'pix_gallery_stats', 0 );
	update_option( 'pix_cache_stats_snapshot', $empty, false );

	return $empty;
}

/**
 * Increment the atomic cache generation counter.
 */
function pix_theme_bump_cache_generation( bool $force = false, string $reason = '' ): int {
	if ( function_exists( 'pix_bump_cache_generation' ) ) {
		return pix_bump_cache_generation( $force, $reason );
	}

	if ( ! $force && ! empty( $GLOBALS['pix_cache_gen_bumped_once'] ) ) {
		return pix_theme_get_cache_generation();
	}

	$GLOBALS['pix_cache_gen_bumped_once'] = true;

	$next = max( 1, (int) get_option( 'pix_cache_generation', 1 ) ) + 1;
	update_option( 'pix_cache_generation', $next, true );
	wp_cache_set( 'generation', $next, 'pix_gallery', 0 );
	delete_transient( 'pix_filter_bar_terms' );
	$GLOBALS['pix_cache_gen_memo'] = $next;
	pix_theme_reset_cache_config_memo();

	$stats        = pix_theme_load_cache_stats_raw();
	$now          = time();
	$clean_reason = '' !== trim( $reason ) ? sanitize_text_field( $reason ) : ( $force ? __( 'Manual purge', 'pix-gallery' ) : __( 'Automatic invalidation', 'pix-gallery' ) );

	if ( $force ) {
		$stats['purges_manual'] = (int) ( $stats['purges_manual'] ?? 0 ) + 1;
	} else {
		$stats['purges_auto'] = (int) ( $stats['purges_auto'] ?? 0 ) + 1;
	}
	$stats['last_purge_at']     = $now;
	$stats['last_purge_reason'] = $clean_reason;
	$stats['updated_at']        = $now;
	$stats['last_db_sync']      = $now;

	$recent = isset( $stats['recent_purges'] ) && is_array( $stats['recent_purges'] ) ? $stats['recent_purges'] : array();
	array_unshift(
		$recent,
		array(
			'time'      => $now,
			'gen'       => $next,
			'automatic' => ! $force,
			'reason'    => $clean_reason,
		)
	);
	$stats['recent_purges'] = array_slice( $recent, 0, 10 );

	wp_cache_set( 'stats_v1', $stats, 'pix_gallery_stats', 0 );
	update_option( 'pix_cache_stats_snapshot', $stats, false );

	do_action( 'pix_cache_purged', $next );

	return $next;
}

/**
 * Fetch a generation-scoped entry from the pix_gallery object cache group.
 *
 * @param string    $key     Logical cache key.
 * @param bool|null $found   Optional cache-hit output flag.
 * @param string    $channel Logical channel for configuration gating and stats.
 * @return mixed
 */
function pix_theme_cache_get( string $key, ?bool &$found = null, string $channel = 'gallery' ) {
	if ( function_exists( 'pix_cache_get' ) ) {
		return pix_cache_get( $key, $found, $channel );
	}

	$found = false;
	if ( ! pix_theme_is_cache_channel_enabled( $channel ) ) {
		pix_theme_record_cache_stat( 'bypasses' );
		return false;
	}

	$scoped_key = 'g' . pix_theme_get_cache_generation() . ':' . $key;
	$hit        = false;
	$val        = wp_cache_get( $scoped_key, 'pix_gallery', false, $hit );
	$found      = (bool) $hit;

	pix_theme_record_cache_stat( $found ? 'hits' : 'misses', 1, $channel );

	return $val;
}

/**
 * Store a generation-scoped entry in the pix_gallery object cache group.
 *
 * @param string   $key     Logical cache key.
 * @param mixed    $value   Serializable value.
 * @param int|null $ttl     TTL in seconds.
 * @param string   $channel Logical channel for configuration gating and stats.
 */
function pix_theme_cache_set( string $key, $value, ?int $ttl = null, string $channel = 'gallery' ): bool {
	if ( function_exists( 'pix_cache_set' ) ) {
		return pix_cache_set( $key, $value, $ttl, $channel );
	}

	if ( ! pix_theme_is_cache_channel_enabled( $channel ) ) {
		return false;
	}

	$scoped_key = 'g' . pix_theme_get_cache_generation() . ':' . $key;
	$expiry     = ( null === $ttl ) ? pix_theme_get_cache_ttl() : max( 0, $ttl );
	$ok         = (bool) wp_cache_set( $scoped_key, $value, 'pix_gallery', $expiry );

	if ( $ok ) {
		pix_theme_record_cache_stat( 'writes', 1, $channel );
	}

	return $ok;
}

/**
 * Check whether current user can manage Pix cache actions.
 */
function pix_theme_current_user_can_manage_cache(): bool {
	if ( function_exists( 'pix_current_user_can_manage_cache' ) ) {
		return pix_current_user_can_manage_cache();
	}

	return is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'edit_theme_options' ) );
}

/**
 * Return the nonce-protected admin URL that purges the Pix cache.
 */
function pix_theme_get_purge_cache_url(): string {
	if ( function_exists( 'pix_get_purge_cache_url' ) ) {
		return pix_get_purge_cache_url();
	}

	return wp_nonce_url( admin_url( 'admin-post.php?action=pix_purge_cache' ), 'pix_purge_cache' );
}

/**
 * Return the nonce-protected admin URL that toggles the master cache switch.
 */
function pix_theme_get_toggle_cache_url(): string {
	if ( function_exists( 'pix_get_toggle_cache_url' ) ) {
		return pix_get_toggle_cache_url();
	}

	return wp_nonce_url( admin_url( 'admin-post.php?action=pix_toggle_cache' ), 'pix_toggle_cache' );
}

/**
 * Format bytes into a concise human-readable string (standalone fallback).
 */
function pix_theme_format_bytes( int $bytes ): string {
	if ( function_exists( 'pix_format_bytes' ) ) {
		return pix_format_bytes( $bytes );
	}
	if ( $bytes <= 0 ) {
		return '0 B';
	}
	$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
	$pow   = min( count( $units ) - 1, (int) floor( log( $bytes, 1024 ) ) );
	return number_format( $bytes / ( 1024 ** $pow ), $pow > 0 ? 2 : 0 ) . ' ' . $units[ $pow ];
}

/**
 * Inspect live object cache / Redis telemetry safely (delegates to plugin when active).
 *
 * @return array<string, mixed>
 */
function pix_theme_get_object_cache_telemetry(): array {
	if ( function_exists( 'pix_get_object_cache_telemetry' ) ) {
		return pix_get_object_cache_telemetry();
	}

	global $wp_object_cache;
	$persistent = pix_theme_is_persistent_object_cache();
	$telemetry  = array(
		'persistent'        => $persistent,
		'engine'            => $persistent ? __( 'External Object Cache', 'pix-gallery' ) : __( 'In-Request Memory', 'pix-gallery' ),
		'client'            => '',
		'version'           => '',
		'uptime_seconds'    => 0,
		'used_memory_bytes' => 0,
		'used_memory_human' => '',
		'maxmemory_bytes'   => 0,
		'maxmemory_human'   => '',
		'memory_pct'        => null,
		'eviction_policy'   => '',
		'server_hits'       => 0,
		'server_misses'     => 0,
		'server_hit_ratio'  => null,
		'evicted_keys'      => 0,
		'db_index'          => defined( 'WP_REDIS_DATABASE' ) ? (int) WP_REDIS_DATABASE : 0,
		'db_keys'           => null,
		'db_expires'        => null,
		'req_hits'          => 0,
		'req_misses'        => 0,
		'req_ratio'         => null,
		'connected'         => false,
	);

	if ( ! is_object( $wp_object_cache ) ) {
		return $telemetry;
	}

	try {
		if ( method_exists( $wp_object_cache, 'info' ) ) {
			$oc_info = $wp_object_cache->info();
			if ( is_object( $oc_info ) ) {
				$telemetry['req_hits']   = isset( $oc_info->hits ) ? (int) $oc_info->hits : 0;
				$telemetry['req_misses'] = isset( $oc_info->misses ) ? (int) $oc_info->misses : 0;
				$telemetry['req_ratio']  = isset( $oc_info->ratio ) ? (float) $oc_info->ratio : null;
				if ( isset( $oc_info->meta ) && is_array( $oc_info->meta ) && ! empty( $oc_info->meta['Client'] ) ) {
					$telemetry['client'] = (string) $oc_info->meta['Client'];
				}
			}
		}

		$redis_ready = method_exists( $wp_object_cache, 'redis_status' ) && $wp_object_cache->redis_status();
		if ( $redis_ready && method_exists( $wp_object_cache, 'redis_instance' ) ) {
			$client = $wp_object_cache->redis_instance();
			if ( is_object( $client ) && is_callable( array( $client, 'info' ) ) ) {
				$raw = $client->info();
				if ( is_array( $raw ) ) {
					$telemetry['engine']    = 'Redis';
					$telemetry['connected'] = true;

					$server = isset( $raw['Server'] ) && is_array( $raw['Server'] ) ? $raw['Server'] : $raw;
					$memory = isset( $raw['Memory'] ) && is_array( $raw['Memory'] ) ? $raw['Memory'] : $raw;
					$stats  = isset( $raw['Stats'] ) && is_array( $raw['Stats'] ) ? $raw['Stats'] : $raw;
					$ks     = isset( $raw['Keyspace'] ) && is_array( $raw['Keyspace'] ) ? $raw['Keyspace'] : $raw;

					$telemetry['version']           = (string) ( $server['redis_version'] ?? '' );
					$telemetry['uptime_seconds']    = (int) ( $server['uptime_in_seconds'] ?? 0 );
					$telemetry['used_memory_bytes'] = (int) ( $memory['used_memory'] ?? 0 );
					$telemetry['used_memory_human'] = (string) ( $memory['used_memory_human'] ?? pix_theme_format_bytes( $telemetry['used_memory_bytes'] ) );
					$telemetry['maxmemory_bytes']   = (int) ( $memory['maxmemory'] ?? 0 );
					$telemetry['maxmemory_human']   = $telemetry['maxmemory_bytes'] > 0
						? (string) ( $memory['maxmemory_human'] ?? pix_theme_format_bytes( $telemetry['maxmemory_bytes'] ) )
						: __( 'Unlimited', 'pix-gallery' );
					$telemetry['eviction_policy']   = (string) ( $memory['maxmemory_policy'] ?? '' );

					if ( $telemetry['maxmemory_bytes'] > 0 ) {
						$telemetry['memory_pct'] = round( min( 100.0, ( $telemetry['used_memory_bytes'] / $telemetry['maxmemory_bytes'] ) * 100 ), 1 );
					}

					$telemetry['server_hits']   = (int) ( $stats['keyspace_hits'] ?? 0 );
					$telemetry['server_misses'] = (int) ( $stats['keyspace_misses'] ?? 0 );
					$telemetry['evicted_keys']  = (int) ( $stats['evicted_keys'] ?? 0 );
					$total_ops                  = $telemetry['server_hits'] + $telemetry['server_misses'];
					if ( $total_ops > 0 ) {
						$telemetry['server_hit_ratio'] = round( ( $telemetry['server_hits'] / $total_ops ) * 100, 1 );
					}

					$db_key = 'db' . $telemetry['db_index'];
					if ( isset( $ks[ $db_key ] ) ) {
						if ( is_array( $ks[ $db_key ] ) ) {
							$telemetry['db_keys']    = (int) ( $ks[ $db_key ]['keys'] ?? 0 );
							$telemetry['db_expires'] = (int) ( $ks[ $db_key ]['expires'] ?? 0 );
						} elseif ( is_string( $ks[ $db_key ] ) ) {
							if ( preg_match( '/keys=(\d+)/', $ks[ $db_key ], $m_keys ) ) {
								$telemetry['db_keys'] = (int) $m_keys[1];
							}
							if ( preg_match( '/expires=(\d+)/', $ks[ $db_key ], $m_exp ) ) {
								$telemetry['db_expires'] = (int) $m_exp[1];
							}
						}
					} else {
						$telemetry['db_keys']    = 0;
						$telemetry['db_expires'] = 0;
					}
				}
			}
		}
	} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		// Gracefully degrade if Redis INFO fails.
	}

	return $telemetry;
}

/**
 * Build a complete serializable snapshot for the Cache & Performance dashboard.
 *
 * @return array<string, mixed>
 */
function pix_theme_get_cache_dashboard_snapshot(): array {
	if ( function_exists( 'pix_get_cache_dashboard_snapshot' ) ) {
		return pix_get_cache_dashboard_snapshot();
	}

	$cfg     = pix_theme_get_cache_config();
	$raw     = pix_theme_load_cache_stats_raw();
	$defs    = pix_theme_get_cache_channel_definitions();
	$hits    = (int) ( $raw['hits'] ?? 0 );
	$misses  = (int) ( $raw['misses'] ?? 0 );
	$lookups = $hits + $misses;

	$avg_hit_ms  = ( (int) ( $raw['hit_timed_count'] ?? 0 ) > 0 ) ? round( (float) $raw['hit_ms_total'] / (int) $raw['hit_timed_count'], 2 ) : 0.0;
	$avg_miss_ms = ( (int) ( $raw['miss_timed_count'] ?? 0 ) > 0 ) ? round( (float) $raw['miss_ms_total'] / (int) $raw['miss_timed_count'], 2 ) : 0.0;
	$saved_ms    = ( (int) ( $raw['hit_timed_count'] ?? 0 ) > 0 && $avg_miss_ms > $avg_hit_ms )
		? round( ( $avg_miss_ms - $avg_hit_ms ) * (int) $raw['hit_timed_count'], 1 )
		: 0.0;

	$channels_out = array();
	foreach ( $defs as $slug => $meta ) {
		$ch_raw                = $raw['channels'][ $slug ] ?? array();
		$ch_hits               = (int) ( $ch_raw['hits'] ?? 0 );
		$ch_misses             = (int) ( $ch_raw['misses'] ?? 0 );
		$ch_lookups            = $ch_hits + $ch_misses;
		$channels_out[ $slug ] = array(
			'slug'        => $slug,
			'label'       => $meta['label'],
			'description' => $meta['description'],
			'group'       => $meta['group'],
			'enabled'     => ! empty( $cfg['enabled'] ) && ! empty( $cfg['channels'][ $meta['group'] ] ),
			'hits'        => $ch_hits,
			'misses'      => $ch_misses,
			'writes'      => (int) ( $ch_raw['writes'] ?? 0 ),
			'lookups'     => $ch_lookups,
			'hit_rate'    => $ch_lookups > 0 ? round( ( $ch_hits / $ch_lookups ) * 100, 1 ) : null,
		);
	}

	return array(
		'config'       => $cfg,
		'generation'   => pix_theme_get_cache_generation(),
		'stats'        => array(
			'since'             => (int) ( $raw['since'] ?? time() ),
			'updated_at'        => (int) ( $raw['updated_at'] ?? time() ),
			'hits'              => $hits,
			'misses'            => $misses,
			'total_lookups'     => $lookups,
			'hit_rate_pct'      => $lookups > 0 ? round( ( $hits / $lookups ) * 100, 1 ) : 0.0,
			'writes'            => (int) ( $raw['writes'] ?? 0 ),
			'bypasses'          => (int) ( $raw['bypasses'] ?? 0 ),
			'rest_304'          => (int) ( $raw['rest_304'] ?? 0 ),
			'rest_200_hit'      => (int) ( $raw['rest_200_hit'] ?? 0 ),
			'rest_200_miss'     => (int) ( $raw['rest_200_miss'] ?? 0 ),
			'avg_hit_ms'        => $avg_hit_ms,
			'avg_miss_ms'       => $avg_miss_ms,
			'hit_timed_count'   => (int) ( $raw['hit_timed_count'] ?? 0 ),
			'miss_timed_count'  => (int) ( $raw['miss_timed_count'] ?? 0 ),
			'time_saved_ms'     => $saved_ms,
			'purges_auto'       => (int) ( $raw['purges_auto'] ?? 0 ),
			'purges_manual'     => (int) ( $raw['purges_manual'] ?? 0 ),
			'last_purge_at'     => (int) ( $raw['last_purge_at'] ?? 0 ),
			'last_purge_reason' => (string) ( $raw['last_purge_reason'] ?? '' ),
			'recent_purges'     => array_values( $raw['recent_purges'] ?? array() ),
			'channels'          => $channels_out,
		),
		'object_cache' => pix_theme_get_object_cache_telemetry(),
	);
}

/**
 * Check whether the active plugin supports client-hydrated card bookmark buttons.
 */
function pix_theme_can_defer_card_bookmarks(): bool {
	return defined( 'PIX_RATINGS_VERSION' ) && version_compare( PIX_RATINGS_VERSION, '1.11.0', '>=' );
}

/**
 * Compute a server-verified viewer bucket hash for cache partitioning.
 */
function pix_theme_get_viewer_cache_bucket(): string {
	$can_bulk = function_exists( 'pix_theme_current_user_can_bulk_manage' ) && pix_theme_current_user_can_bulk_manage();

	if ( is_user_logged_in() && defined( 'PIX_RATINGS_VERSION' ) && ! pix_theme_can_defer_card_bookmarks() ) {
		$prefs   = function_exists( 'pix_theme_get_prefs' ) ? pix_theme_get_prefs() : array();
		$allowed = isset( $prefs['allowed_ratings'] ) && is_array( $prefs['allowed_ratings'] ) ? $prefs['allowed_ratings'] : array();
		sort( $allowed );
		return substr(
			sha1(
				(string) wp_json_encode(
					array(
						'v'       => 2,
						'uid'     => get_current_user_id(),
						'allowed' => $allowed,
						'ma'      => (string) ( $prefs['ma_mode'] ?? 'disabled' ),
						'ai'      => (string) ( $prefs['ai_filter'] ?? 'all' ),
						'bulk'    => $can_bulk ? 1 : 0,
						'ppp'     => max( 1, (int) get_option( 'posts_per_page', 10 ) ),
					)
				)
			),
			0,
			16
		);
	}

	if ( function_exists( 'pix_get_viewer_cache_bucket' ) ) {
		return pix_get_viewer_cache_bucket( null, $can_bulk );
	}

	$prefs   = function_exists( 'pix_theme_get_prefs' ) ? pix_theme_get_prefs() : array();
	$allowed = isset( $prefs['allowed_ratings'] ) && is_array( $prefs['allowed_ratings'] ) ? $prefs['allowed_ratings'] : array();
	sort( $allowed );

	return substr(
		sha1(
			(string) wp_json_encode(
				array(
					'v'       => 2,
					'auth'    => is_user_logged_in() ? 1 : 0,
					'allowed' => $allowed,
					'ma'      => (string) ( $prefs['ma_mode'] ?? 'disabled' ),
					'ai'      => (string) ( $prefs['ai_filter'] ?? 'all' ),
					'bulk'    => $can_bulk ? 1 : 0,
					'ppp'     => max( 1, (int) get_option( 'posts_per_page', 10 ) ),
				)
			)
		),
		0,
		16
	);
}

/**
 * Retrieve cached filter-bar terms as plain serializable arrays.
 *
 * @return array{
 *     categories: array<int, array{term_id: int, slug: string, name: string}>,
 *     series: array<int, array{term_id: int, slug: string, name: string}>,
 *     tags: array<int, array{term_id: int, slug: string, name: string}>
 * }
 */
function pix_theme_get_cached_filter_bar_terms(): array {
	$gen     = pix_theme_get_cache_generation();
	$enabled = pix_theme_is_cache_channel_enabled( 'filter_terms' );

	if ( $enabled ) {
		$hit    = false;
		$cached = pix_theme_cache_get( 'filter_bar_terms', $hit, 'filter_terms' );
		if ( $hit && is_array( $cached ) ) {
			return $cached;
		}

		if ( ! pix_theme_is_persistent_object_cache() ) {
			$tr = get_transient( 'pix_filter_bar_terms' );
			if ( is_array( $tr ) && isset( $tr['gen'], $tr['data'] ) && (int) $tr['gen'] === $gen && is_array( $tr['data'] ) ) {
				pix_theme_cache_set( 'filter_bar_terms', $tr['data'], null, 'filter_terms' );
				return $tr['data'];
			}
		}
	}

	$categories = array();
	$raw_cats   = get_categories(
		array(
			'orderby'    => 'name',
			'order'      => 'ASC',
			'hide_empty' => false,
		)
	);
	if ( is_array( $raw_cats ) ) {
		foreach ( $raw_cats as $cat ) {
			if ( ! $cat instanceof WP_Term || 'uncategorized' === $cat->slug ) {
				continue;
			}
			$categories[] = array(
				'term_id' => (int) $cat->term_id,
				'slug'    => (string) $cat->slug,
				'name'    => (string) $cat->name,
			);
		}
	}

	$series = array();
	if ( taxonomy_exists( 'pix_series' ) ) {
		$raw_series = get_terms(
			array(
				'taxonomy'   => 'pix_series',
				'orderby'    => 'name',
				'order'      => 'ASC',
				'hide_empty' => true,
			)
		);
		if ( is_array( $raw_series ) ) {
			foreach ( $raw_series as $term ) {
				if ( ! $term instanceof WP_Term ) {
					continue;
				}
				$series[] = array(
					'term_id' => (int) $term->term_id,
					'slug'    => (string) $term->slug,
					'name'    => (string) $term->name,
				);
			}
		}
	}

	$tags     = array();
	$raw_tags = get_tags(
		array(
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 24,
			'hide_empty' => true,
		)
	);
	if ( is_array( $raw_tags ) ) {
		foreach ( $raw_tags as $tag ) {
			if ( ! $tag instanceof WP_Term ) {
				continue;
			}
			$tags[] = array(
				'term_id' => (int) $tag->term_id,
				'slug'    => (string) $tag->slug,
				'name'    => (string) $tag->name,
			);
		}
	}

	$data = array(
		'categories' => $categories,
		'series'     => $series,
		'tags'       => $tags,
	);

	if ( $enabled ) {
		pix_theme_cache_set( 'filter_bar_terms', $data, null, 'filter_terms' );
		if ( ! pix_theme_is_persistent_object_cache() ) {
			set_transient(
				'pix_filter_bar_terms',
				array(
					'gen'  => $gen,
					'data' => $data,
				),
				pix_theme_get_cache_ttl()
			);
		}
	}

	return $data;
}

/**
 * Send a private REST response respecting ETag/304, Audience, Master Switch, and Debug Header settings.
 *
 * @param WP_REST_Request      $request   Current REST request.
 * @param array<string, mixed> $payload   Response JSON payload.
 * @param string               $etag_seed Deterministic string encoding generation + viewer bucket + request params.
 * @param bool                 $cache_hit Whether the payload came from server object cache.
 */
function pix_theme_send_private_etag_rest_response( WP_REST_Request $request, array $payload, string $etag_seed, bool $cache_hit ): WP_REST_Response {
	$cfg             = pix_theme_get_cache_config();
	$viewer_cache_on = pix_theme_is_cache_enabled_for_current_viewer();
	$emit_debug      = ! empty( $cfg['debug_headers'] );

	if ( ! $viewer_cache_on || empty( $cfg['enable_etag'] ) ) {
		pix_theme_record_cache_stat( $cache_hit ? 'rest_200_hit' : 'rest_200_miss' );
		$res = new WP_REST_Response( $payload, 200 );
		$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		$res->header( 'Vary', 'Cookie' );
		if ( $emit_debug ) {
			$state = empty( $cfg['enabled'] ) ? 'DISABLED' : ( ! $viewer_cache_on ? 'BYPASS' : ( $cache_hit ? 'HIT' : 'MISS' ) );
			$res->header( 'X-Pix-Cache', $state );
		}
		return $res;
	}

	add_filter( 'rest_send_nocache_headers', '__return_false', 20 );

	$etag = 'W/"pix-' . substr( sha1( $etag_seed ), 0, 20 ) . '"';
	$inm  = trim( (string) $request->get_header( 'if_none_match' ) );

	if ( '' !== $inm && str_contains( $inm, $etag ) ) {
		pix_theme_record_cache_stat( 'rest_304' );
		$res = new WP_REST_Response( null, 304 );
		$res->header( 'Cache-Control', 'private, no-cache, must-revalidate' );
		$res->header( 'ETag', $etag );
		$res->header( 'Vary', 'Cookie' );
		if ( $emit_debug ) {
			$res->header( 'X-Pix-Cache', 'HIT-304' );
		}
		return $res;
	}

	pix_theme_record_cache_stat( $cache_hit ? 'rest_200_hit' : 'rest_200_miss' );
	$res = new WP_REST_Response( $payload, 200 );
	$res->header( 'Cache-Control', 'private, no-cache, must-revalidate' );
	$res->header( 'ETag', $etag );
	$res->header( 'Vary', 'Cookie' );
	if ( $emit_debug ) {
		$res->header( 'X-Pix-Cache', $cache_hit ? 'HIT' : 'MISS' );
	}

	return $res;
}

/**
 * Register standalone invalidation, stats flush, REST routes, admin-post actions, and admin bar menu
 * ONLY when pix-gallery-ratings is inactive.
 */
function pix_theme_register_standalone_cache_hooks(): void {
	if ( function_exists( 'pix_get_cache_dashboard_snapshot' ) ) {
		return;
	}

	add_action(
		'shutdown',
		static function (): void {
			if ( empty( $GLOBALS['pix_cache_req_deltas'] ) || ! is_array( $GLOBALS['pix_cache_req_deltas'] ) ) {
				return;
			}
			$deltas = $GLOBALS['pix_cache_req_deltas'];
			unset( $GLOBALS['pix_cache_req_deltas'] );

			if ( empty( $deltas['metrics'] ) && empty( $deltas['hit_timed_count'] ) && empty( $deltas['miss_timed_count'] ) ) {
				return;
			}

			$stats = pix_theme_load_cache_stats_raw();
			$now   = time();

			foreach ( $deltas['metrics'] as $metric => $inc ) {
				$stats[ $metric ] = (int) ( $stats[ $metric ] ?? 0 ) + (int) $inc;
			}
			foreach ( $deltas['channels'] as $ch => $ch_metrics ) {
				foreach ( $ch_metrics as $m => $inc ) {
					$stats['channels'][ $ch ][ $m ] = (int) ( $stats['channels'][ $ch ][ $m ] ?? 0 ) + (int) $inc;
				}
			}
			$stats['hit_ms_total']     = (float) ( $stats['hit_ms_total'] ?? 0.0 ) + (float) ( $deltas['hit_ms_total'] ?? 0.0 );
			$stats['hit_timed_count']  = (int) ( $stats['hit_timed_count'] ?? 0 ) + (int) ( $deltas['hit_timed_count'] ?? 0 );
			$stats['miss_ms_total']    = (float) ( $stats['miss_ms_total'] ?? 0.0 ) + (float) ( $deltas['miss_ms_total'] ?? 0.0 );
			$stats['miss_timed_count'] = (int) ( $stats['miss_timed_count'] ?? 0 ) + (int) ( $deltas['miss_timed_count'] ?? 0 );
			$stats['updated_at']       = $now;

			$interval   = pix_theme_is_persistent_object_cache() ? 300 : 60;
			$force_sync = ! empty( $GLOBALS['pix_cache_gen_bumped_once'] ) || ( $now - (int) ( $stats['last_db_sync'] ?? 0 ) ) >= $interval;
			if ( $force_sync ) {
				$stats['last_db_sync'] = $now;
			}
			wp_cache_set( 'stats_v1', $stats, 'pix_gallery_stats', 0 );
			if ( $force_sync ) {
				update_option( 'pix_cache_stats_snapshot', $stats, false );
			}
		},
		20
	);

	add_action(
		'clean_post_cache',
		static function ( int $post_id, $post = null ): void {
			if ( ! $post instanceof WP_Post ) {
				$post = get_post( $post_id );
			}
			if ( $post instanceof WP_Post && in_array( $post->post_type, array( 'post', 'attachment' ), true ) ) {
				/* translators: %d: Post ID */
				pix_theme_bump_cache_generation( false, sprintf( __( 'Post #%d updated', 'pix-gallery' ), $post_id ) );
			}
		},
		10,
		2
	);

	add_action(
		'transition_post_status',
		static function ( string $new_status, string $old_status, $post ): void {
			if ( $new_status !== $old_status && $post instanceof WP_Post && 'post' === $post->post_type ) {
				/* translators: 1: Post ID, 2: Old status, 3: New status */
				pix_theme_bump_cache_generation( false, sprintf( __( 'Post #%1$d status: %2$s → %3$s', 'pix-gallery' ), (int) $post->ID, $old_status, $new_status ) );
			}
		},
		10,
		3
	);

	$lifecycle = static function ( int $post_id = 0 ): void {
		/* translators: %d: Post ID */
		pix_theme_bump_cache_generation( false, $post_id > 0 ? sprintf( __( 'Artwork #%d trashed / deleted', 'pix-gallery' ), $post_id ) : __( 'Artwork trashed / deleted', 'pix-gallery' ) );
	};
	add_action( 'deleted_post', $lifecycle, 10, 1 );
	add_action( 'trashed_post', $lifecycle, 10, 1 );
	add_action( 'untrashed_post', $lifecycle, 10, 1 );

	$term_change = static function ( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( in_array( $taxonomy, array( 'age_rating', 'ai_origin', 'pix_series', 'category', 'post_tag' ), true ) ) {
			/* translators: %s: Taxonomy slug */
			pix_theme_bump_cache_generation( false, sprintf( __( 'Term updated (%s)', 'pix-gallery' ), $taxonomy ) );
		}
	};
	add_action( 'created_term', $term_change, 10, 3 );
	add_action( 'edited_term', $term_change, 10, 3 );
	add_action( 'delete_term', $term_change, 10, 3 );

	add_action(
		'set_object_terms',
		static function ( int $object_id, array $terms, array $tt_ids, string $taxonomy, bool $append, array $old_tt_ids ): void {
			if ( ! in_array( $taxonomy, array( 'age_rating', 'ai_origin', 'pix_series', 'category', 'post_tag' ), true ) ) {
				return;
			}
			$new_ids = array_map( 'intval', $tt_ids );
			$old_ids = array_map( 'intval', $old_tt_ids );
			sort( $new_ids );
			sort( $old_ids );
			if ( $new_ids === $old_ids ) {
				return;
			}
			/* translators: 1: Post ID, 2: Taxonomy slug */
			pix_theme_bump_cache_generation( false, sprintf( __( 'Terms updated on post #%1$d (%2$s)', 'pix-gallery' ), $object_id, $taxonomy ) );
		},
		10,
		6
	);

	add_action(
		'deleted_term_relationships',
		static function ( int $object_id, array $tt_ids, string $taxonomy ): void {
			if ( empty( $tt_ids ) || ! in_array( $taxonomy, array( 'age_rating', 'ai_origin', 'pix_series', 'category', 'post_tag' ), true ) ) {
				return;
			}
			/* translators: 1: Post ID, 2: Taxonomy slug */
			pix_theme_bump_cache_generation( false, sprintf( __( 'Terms removed from post #%1$d (%2$s)', 'pix-gallery' ), $object_id, $taxonomy ) );
		},
		10,
		3
	);

	$meta_change = static function ( $meta_id, int $object_id, string $meta_key ): void {
		if ( '_thumbnail_id' === $meta_key || str_starts_with( $meta_key, 'pix_gen_' ) ) {
			/* translators: 1: Post ID, 2: Meta key */
			pix_theme_bump_cache_generation( false, sprintf( __( 'Artwork #%1$d metadata updated (%2$s)', 'pix-gallery' ), $object_id, $meta_key ) );
		}
	};
	add_action( 'added_post_meta', $meta_change, 10, 3 );
	add_action( 'updated_post_meta', $meta_change, 10, 3 );
	add_action( 'deleted_post_meta', $meta_change, 10, 3 );

	add_action(
		'updated_option',
		static function ( string $option ): void {
			$ignored = array( 'pix_cache_generation', 'pix_cache_stats_snapshot', 'pix_cache_track_stats', 'pix_bookmark_counts_built', 'pix_shared_collections_index', 'pix_audit_db_version', 'pix_seeded_default_terms' );
			if ( 'posts_per_page' === $option || ( str_starts_with( $option, 'pix_' ) && ! in_array( $option, $ignored, true ) ) ) {
				pix_theme_reset_cache_config_memo();
				/* translators: %s: Option name */
				pix_theme_bump_cache_generation( false, sprintf( __( 'Setting updated (%s)', 'pix-gallery' ), $option ) );
			} elseif ( 'pix_cache_track_stats' === $option ) {
				pix_theme_reset_cache_config_memo();
			}
		},
		10,
		1
	);

	add_action(
		'admin_post_pix_purge_cache',
		static function (): void {
			if ( ! pix_theme_current_user_can_manage_cache() ) {
				wp_die( esc_html__( 'You do not have permission to purge the Pix Gallery cache.', 'pix-gallery' ), 403 );
			}
			check_admin_referer( 'pix_purge_cache' );
			$gen      = pix_theme_bump_cache_generation( true, __( 'Manual purge', 'pix-gallery' ) );
			$redirect = remove_query_arg( array( 'pix_cache_purged', 'pix_cache_gen', 'pix_cache_toggled', 'pix_cache_stats_reset' ), wp_get_referer() ?: admin_url( 'admin.php?page=pix-gallery-cache' ) );
			wp_safe_redirect( add_query_arg( array( 'pix_cache_purged' => '1', 'pix_cache_gen' => $gen ), $redirect ) );
			exit;
		}
	);

	add_action(
		'admin_post_pix_toggle_cache',
		static function (): void {
			if ( ! pix_theme_current_user_can_manage_cache() ) {
				wp_die( esc_html__( 'You do not have permission to toggle the Pix Gallery cache.', 'pix-gallery' ), 403 );
			}
			check_admin_referer( 'pix_toggle_cache' );
			if ( ! defined( 'PIX_ENABLE_FRAGMENT_CACHE' ) ) {
				$next = ! ( '0' !== (string) get_option( 'pix_enable_fragment_cache', '1' ) );
				update_option( 'pix_enable_fragment_cache', $next ? '1' : '0' );
				pix_theme_reset_cache_config_memo();
				pix_theme_bump_cache_generation( true, $next ? __( 'Caching enabled', 'pix-gallery' ) : __( 'Caching disabled', 'pix-gallery' ) );
			}
			$redirect = remove_query_arg( array( 'pix_cache_purged', 'pix_cache_gen', 'pix_cache_toggled', 'pix_cache_stats_reset' ), wp_get_referer() ?: admin_url( 'admin.php?page=pix-gallery-cache' ) );
			wp_safe_redirect( add_query_arg( 'pix_cache_toggled', '1', $redirect ) );
			exit;
		}
	);

	add_action(
		'admin_post_pix_reset_cache_stats',
		static function (): void {
			if ( ! pix_theme_current_user_can_manage_cache() ) {
				wp_die( esc_html__( 'You do not have permission to reset Pix Gallery cache statistics.', 'pix-gallery' ), 403 );
			}
			check_admin_referer( 'pix_reset_cache_stats' );
			pix_theme_reset_cache_stats();
			$redirect = remove_query_arg( array( 'pix_cache_purged', 'pix_cache_gen', 'pix_cache_toggled', 'pix_cache_stats_reset' ), wp_get_referer() ?: admin_url( 'admin.php?page=pix-gallery-cache' ) );
			wp_safe_redirect( add_query_arg( 'pix_cache_stats_reset', '1', $redirect ) );
			exit;
		}
	);

	add_action(
		'admin_notices',
		static function (): void {
			if ( ! is_admin() || ! pix_theme_current_user_can_manage_cache() ) {
				return;
			}
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['pix_cache_purged'] ) ) {
				$gen = isset( $_GET['pix_cache_gen'] ) ? absint( wp_unslash( $_GET['pix_cache_gen'] ) ) : pix_theme_get_cache_generation();
				/* translators: %d: Cache generation number */
				echo '<div class="notice notice-success is-dismissible"><p>' . sprintf( esc_html__( 'Pix Gallery cache purged. Active cache generation is now #%d.', 'pix-gallery' ), $gen ) . '</p></div>';
			} elseif ( isset( $_GET['pix_cache_toggled'] ) ) {
				$msg = pix_theme_is_cache_enabled() ? __( 'Pix Gallery caching is now enabled.', 'pix-gallery' ) : __( 'Pix Gallery caching is now disabled.', 'pix-gallery' );
				echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
			} elseif ( isset( $_GET['pix_cache_stats_reset'] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Pix Gallery cache statistics have been reset.', 'pix-gallery' ) . '</p></div>';
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}
	);

	add_action(
		'rest_api_init',
		static function (): void {
			$perm = 'pix_theme_current_user_can_manage_cache';
			register_rest_route(
				'pix-gallery/v1',
				'/cache/stats',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => $perm,
					'callback'            => static function (): WP_REST_Response {
						$res = new WP_REST_Response( pix_theme_get_cache_dashboard_snapshot(), 200 );
						$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
						return $res;
					},
				)
			);
			register_rest_route(
				'pix-gallery/v1',
				'/cache/purge',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => $perm,
					'callback'            => static function (): WP_REST_Response {
						pix_theme_bump_cache_generation( true, __( 'Manual purge', 'pix-gallery' ) );
						$res = new WP_REST_Response( pix_theme_get_cache_dashboard_snapshot(), 200 );
						$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
						return $res;
					},
				)
			);
			register_rest_route(
				'pix-gallery/v1',
				'/cache/reset-stats',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => $perm,
					'callback'            => static function (): WP_REST_Response {
						pix_theme_reset_cache_stats();
						$res = new WP_REST_Response( pix_theme_get_cache_dashboard_snapshot(), 200 );
						$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
						return $res;
					},
				)
			);
			register_rest_route(
				'pix-gallery/v1',
				'/cache/toggle',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => $perm,
					'args'                => array(
						'enabled' => array(
							'type'     => 'boolean',
							'required' => false,
						),
					),
					'callback'            => static function ( WP_REST_Request $request ) {
						if ( defined( 'PIX_ENABLE_FRAGMENT_CACHE' ) ) {
							return new WP_Error( 'pix_cache_locked', __( 'Caching is locked by PIX_ENABLE_FRAGMENT_CACHE in wp-config.php.', 'pix-gallery' ), array( 'status' => 400 ) );
						}
						$param = $request->get_param( 'enabled' );
						$next  = ( null === $param ) ? ! pix_theme_is_cache_enabled() : (bool) $param;
						update_option( 'pix_enable_fragment_cache', $next ? '1' : '0' );
						pix_theme_reset_cache_config_memo();
						pix_theme_bump_cache_generation( true, $next ? __( 'Caching enabled', 'pix-gallery' ) : __( 'Caching disabled', 'pix-gallery' ) );
						$res = new WP_REST_Response( pix_theme_get_cache_dashboard_snapshot(), 200 );
						$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
						return $res;
					},
				)
			);
		}
	);

	add_action(
		'admin_bar_menu',
		static function ( WP_Admin_Bar $wp_admin_bar ): void {
			if ( ! is_user_logged_in() || ! pix_theme_current_user_can_manage_cache() || ! is_admin_bar_showing() ) {
				return;
			}
			$cfg     = pix_theme_get_cache_config();
			$enabled = ! empty( $cfg['enabled'] );
			$dot_clr = $enabled ? ( 'guests' === $cfg['audience'] ? '#d97706' : '#16a34a' ) : '#dc2626';
			$label   = $enabled ? __( 'Pix Cache', 'pix-gallery' ) : __( 'Pix Cache (Off)', 'pix-gallery' );
			$dot     = '<span style="display:inline-block;width:8px;height:8px;border-radius:999px;background:' . esc_attr( $dot_clr ) . ';margin-right:6px;vertical-align:middle;"></span>';

			$wp_admin_bar->add_node(
				array(
					'id'    => 'pix-cache',
					'title' => $dot . esc_html( $label ),
					'href'  => admin_url( 'admin.php?page=pix-gallery-cache' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'pix-cache-dashboard',
					'parent' => 'pix-cache',
					'title'  => __( 'Cache & Performance', 'pix-gallery' ),
					'href'   => admin_url( 'admin.php?page=pix-gallery-cache' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'pix-cache-purge',
					'parent' => 'pix-cache',
					'title'  => __( 'Purge Pix Cache', 'pix-gallery' ),
					'href'   => pix_theme_get_purge_cache_url(),
				)
			);
			if ( empty( $cfg['enabled_locked'] ) ) {
				$wp_admin_bar->add_node(
					array(
						'id'     => 'pix-cache-toggle',
						'parent' => 'pix-cache',
						'title'  => $enabled ? __( 'Disable Pix Cache', 'pix-gallery' ) : __( 'Enable Pix Cache', 'pix-gallery' ),
						'href'   => pix_theme_get_toggle_cache_url(),
					)
				);
			}
		},
		95
	);
}
add_action( 'init', 'pix_theme_register_standalone_cache_hooks', 1 );
