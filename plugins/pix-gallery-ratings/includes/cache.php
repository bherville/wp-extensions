<?php
/**
 * Portable preference-aware fragment & REST cache layer with granular configuration,
 * zero-SQL-overhead statistics, live Redis/object-cache telemetry, and atomic invalidation.
 *
 * Uses wp_cache_* (Redis / Memcached when a persistent object cache drop-in is active;
 * safe in-request memory otherwise — never bloats wp_options with unbounded transients).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reset the memoized cache configuration for the current request.
 */
function pix_reset_cache_config_memo(): void {
	unset( $GLOBALS['pix_cache_cfg_memo'] );
}

/**
 * Return the list of logical cache channels tracked for statistics.
 *
 * @return array<string, array{label: string, group: string, description: string}>
 */
function pix_get_cache_channel_definitions(): array {
	return array(
		'gallery'      => array(
			'label'       => __( 'Gallery Grids & Filter Bundles', 'pix-gallery-ratings' ),
			'group'       => 'gallery',
			'description' => __( 'Full HTML grid, archive header, labels, pagination, and initial slideshow payload.', 'pix-gallery-ratings' ),
		),
		'slideshow'    => array(
			'label'       => __( 'Slideshow REST Batches', 'pix-gallery-ratings' ),
			'group'       => 'slideshow',
			'description' => __( 'Paginated /pix-gallery/v1/slideshow JSON responses per viewer bucket.', 'pix-gallery-ratings' ),
		),
		'slide_meta'   => array(
			'label'       => __( 'Per-Post Slide Metadata', 'pix-gallery-ratings' ),
			'group'       => 'slideshow',
			'description' => __( 'Extracted post images, dimensions, ratings, origins, and tags.', 'pix-gallery-ratings' ),
		),
		'filter_terms' => array(
			'label'       => __( 'Filter-Bar Taxonomies', 'pix-gallery-ratings' ),
			'group'       => 'terms',
			'description' => __( 'Categories, series, and top-24 popular tags rendered in the filter bar.', 'pix-gallery-ratings' ),
		),
		'related'      => array(
			'label'       => __( 'Related Artworks', 'pix-gallery-ratings' ),
			'group'       => 'queries',
			'description' => __( 'Matched related post IDs on single artwork views.', 'pix-gallery-ratings' ),
		),
		'post_meta'    => array(
			'label'       => __( 'Post & Queue Counts', 'pix-gallery-ratings' ),
			'group'       => 'queries',
			'description' => __( 'Distinct image counts per post and pending review queue badge count.', 'pix-gallery-ratings' ),
		),
	);
}

/**
 * Map a logical stats channel name to its configuration toggle key.
 */
function pix_map_cache_channel_group( string $channel ): string {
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
 * Return the full, memoized cache configuration with wp-config.php constant overrides.
 *
 * @return array<string, mixed>
 */
function pix_get_cache_config(): array {
	if ( isset( $GLOBALS['pix_cache_cfg_memo'] ) && is_array( $GLOBALS['pix_cache_cfg_memo'] ) ) {
		return $GLOBALS['pix_cache_cfg_memo'];
	}

	$enabled_locked = defined( 'PIX_ENABLE_FRAGMENT_CACHE' );
	$enabled        = $enabled_locked
		? (bool) PIX_ENABLE_FRAGMENT_CACHE
		: ( '0' !== (string) get_option( 'pix_enable_fragment_cache', '1' ) );

	$audience = ( 'guests' === sanitize_key( (string) get_option( 'pix_cache_audience', 'all' ) ) ) ? 'guests' : 'all';

	$ttl_locked = defined( 'PIX_CACHE_TTL' );
	$raw_ttl    = $ttl_locked ? (int) PIX_CACHE_TTL : (int) get_option( 'pix_cache_ttl_seconds', 3600 );
	$ttl        = max( 60, min( 86400, $raw_ttl ) );
	$ttl        = max( 60, (int) apply_filters( 'pix_cache_ttl', $ttl ) );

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
 * Determine whether the Pix fragment & REST cache layer is master-enabled.
 */
function pix_is_cache_enabled(): bool {
	$cfg = pix_get_cache_config();
	return ! empty( $cfg['enabled'] );
}

/**
 * Determine whether caching is active for the current visitor (respects Audience setting).
 */
function pix_is_cache_enabled_for_current_viewer(): bool {
	$cfg = pix_get_cache_config();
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
function pix_is_cache_channel_enabled( string $channel ): bool {
	if ( ! pix_is_cache_enabled_for_current_viewer() ) {
		return false;
	}

	$cfg   = pix_get_cache_config();
	$group = pix_map_cache_channel_group( $channel );

	return ! empty( $cfg['channels'][ $group ] );
}

/**
 * Check whether WordPress is backed by a persistent external object cache (e.g., Redis, Memcached).
 */
function pix_is_persistent_object_cache(): bool {
	return (bool) wp_using_ext_object_cache();
}

/**
 * Return the configured cache TTL in seconds for fragment & REST entries.
 */
function pix_get_cache_ttl(): int {
	$cfg = pix_get_cache_config();
	return (int) $cfg['ttl'];
}

/**
 * Return a clean default statistics envelope.
 *
 * @return array<string, mixed>
 */
function pix_get_empty_cache_stats(): array {
	$now      = time();
	$channels = array();
	foreach ( array_keys( pix_get_cache_channel_definitions() ) as $ch ) {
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
 * Load the persisted stats envelope (independent of cache generation so stats survive purges).
 *
 * @return array<string, mixed>
 */
function pix_load_cache_stats_raw(): array {
	$base   = pix_get_empty_cache_stats();
	$stored = wp_cache_get( 'stats_v1', 'pix_gallery_stats', false, $hit );

	if ( ! $hit || ! is_array( $stored ) ) {
		$opt = get_option( 'pix_cache_stats_snapshot', array() );
		if ( is_array( $opt ) && ! empty( $opt ) ) {
			$stored = $opt;
		} else {
			$stored = $base;
		}
		wp_cache_set( 'stats_v1', $stored, 'pix_gallery_stats', 0 );
	}

	$merged = array_merge( $base, $stored );
	if ( ! isset( $merged['channels'] ) || ! is_array( $merged['channels'] ) ) {
		$merged['channels'] = $base['channels'];
	} else {
		foreach ( $base['channels'] as $ch => $defaults ) {
			$cur = isset( $merged['channels'][ $ch ] ) && is_array( $merged['channels'][ $ch ] )
				? $merged['channels'][ $ch ]
				: array();
			$merged['channels'][ $ch ] = array_merge( $defaults, $cur );
		}
	}
	if ( ! isset( $merged['recent_purges'] ) || ! is_array( $merged['recent_purges'] ) ) {
		$merged['recent_purges'] = array();
	}

	return $merged;
}

/**
 * Record an in-memory delta for a cache metric (flushed once on PHP shutdown — zero per-call I/O).
 */
function pix_cache_record_stat( string $metric, int $delta = 1, string $channel = '' ): void {
	if ( $delta <= 0 ) {
		return;
	}
	$cfg = pix_get_cache_config();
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
		$defs = pix_get_cache_channel_definitions();
		if ( isset( $defs[ $channel ] ) ) {
			if ( ! isset( $GLOBALS['pix_cache_req_deltas']['channels'][ $channel ] ) ) {
				$GLOBALS['pix_cache_req_deltas']['channels'][ $channel ] = array();
			}
			$GLOBALS['pix_cache_req_deltas']['channels'][ $channel ][ $metric ] = ( $GLOBALS['pix_cache_req_deltas']['channels'][ $channel ][ $metric ] ?? 0 ) + $delta;
		}
	}
}

/**
 * Record elapsed milliseconds for a gallery/slideshow cache hit or miss (in-memory only).
 */
function pix_cache_record_timing( bool $is_hit, float $elapsed_ms ): void {
	$cfg = pix_get_cache_config();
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
 * Merge and flush accumulated per-request cache statistics on shutdown.
 */
function pix_cache_flush_request_stats(): void {
	if ( empty( $GLOBALS['pix_cache_req_deltas'] ) || ! is_array( $GLOBALS['pix_cache_req_deltas'] ) ) {
		return;
	}

	$deltas = $GLOBALS['pix_cache_req_deltas'];
	unset( $GLOBALS['pix_cache_req_deltas'] );

	$has_metrics = ! empty( $deltas['metrics'] )
		|| ! empty( $deltas['hit_timed_count'] )
		|| ! empty( $deltas['miss_timed_count'] );

	if ( ! $has_metrics ) {
		return;
	}

	$stats = pix_load_cache_stats_raw();
	$now   = time();

	foreach ( $deltas['metrics'] as $metric => $inc ) {
		$stats[ $metric ] = (int) ( $stats[ $metric ] ?? 0 ) + (int) $inc;
	}

	foreach ( $deltas['channels'] as $ch => $ch_metrics ) {
		if ( ! isset( $stats['channels'][ $ch ] ) || ! is_array( $stats['channels'][ $ch ] ) ) {
			$stats['channels'][ $ch ] = array(
				'hits'   => 0,
				'misses' => 0,
				'writes' => 0,
			);
		}
		foreach ( $ch_metrics as $m => $inc ) {
			$stats['channels'][ $ch ][ $m ] = (int) ( $stats['channels'][ $ch ][ $m ] ?? 0 ) + (int) $inc;
		}
	}

	$stats['hit_ms_total']     = (float) ( $stats['hit_ms_total'] ?? 0.0 ) + (float) ( $deltas['hit_ms_total'] ?? 0.0 );
	$stats['hit_timed_count']  = (int) ( $stats['hit_timed_count'] ?? 0 ) + (int) ( $deltas['hit_timed_count'] ?? 0 );
	$stats['miss_ms_total']    = (float) ( $stats['miss_ms_total'] ?? 0.0 ) + (float) ( $deltas['miss_ms_total'] ?? 0.0 );
	$stats['miss_timed_count'] = (int) ( $stats['miss_timed_count'] ?? 0 ) + (int) ( $deltas['miss_timed_count'] ?? 0 );
	$stats['updated_at']       = $now;

	$sync_interval = pix_is_persistent_object_cache() ? 300 : 60;
	$last_sync     = (int) ( $stats['last_db_sync'] ?? 0 );
	$force_sync    = ! empty( $GLOBALS['pix_cache_gen_bumped_once'] ) || ( $now - $last_sync ) >= $sync_interval;

	if ( $force_sync ) {
		$stats['last_db_sync'] = $now;
	}

	wp_cache_set( 'stats_v1', $stats, 'pix_gallery_stats', 0 );

	if ( $force_sync ) {
		update_option( 'pix_cache_stats_snapshot', $stats, false );
	}
}
add_action( 'shutdown', 'pix_cache_flush_request_stats', 20 );

/**
 * Reset all collected cache statistics and recent invalidation log.
 *
 * @return array<string, mixed>
 */
function pix_reset_cache_stats(): array {
	unset( $GLOBALS['pix_cache_req_deltas'] );
	$empty = pix_get_empty_cache_stats();
	wp_cache_set( 'stats_v1', $empty, 'pix_gallery_stats', 0 );
	update_option( 'pix_cache_stats_snapshot', $empty, false );

	return $empty;
}

/**
 * Read the current atomic cache generation counter.
 */
function pix_get_cache_generation(): int {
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
 * Atomically increment the cache generation counter to invalidate all derived entries.
 *
 * Automated WordPress hooks (e.g., bulk edits firing 20 post updates) only bump once per
 * request unless $force is true (manual admin purge).
 */
function pix_bump_cache_generation( bool $force = false, string $reason = '' ): int {
	if ( ! $force && ! empty( $GLOBALS['pix_cache_gen_bumped_once'] ) ) {
		return pix_get_cache_generation();
	}

	$GLOBALS['pix_cache_gen_bumped_once'] = true;

	$next = max( 1, (int) get_option( 'pix_cache_generation', 1 ) ) + 1;
	update_option( 'pix_cache_generation', $next, true );
	wp_cache_set( 'generation', $next, 'pix_gallery', 0 );
	delete_transient( 'pix_filter_bar_terms' );
	$GLOBALS['pix_cache_gen_memo'] = $next;

	pix_reset_cache_config_memo();
	if ( function_exists( 'pix_reset_prefs_memo' ) ) {
		pix_reset_prefs_memo();
	}

	// Record purge metadata directly (survives generation bump).
	$stats        = pix_load_cache_stats_raw();
	$now          = time();
	$clean_reason = '' !== trim( $reason ) ? sanitize_text_field( $reason ) : ( $force ? __( 'Manual purge', 'pix-gallery-ratings' ) : __( 'Automatic invalidation', 'pix-gallery-ratings' ) );

	if ( $force ) {
		$stats['purges_manual'] = (int) ( $stats['purges_manual'] ?? 0 ) + 1;
		if ( function_exists( 'pix_log_audit_event' ) ) {
			pix_log_audit_event( 'cache_purged', 'cache', $next, 'Cache generation #' . $next, array( 'reason' => $clean_reason ) );
		}
	} else {
		$stats['purges_auto'] = (int) ( $stats['purges_auto'] ?? 0 ) + 1;
	}
	$stats['last_purge_at']     = $now;
	$stats['last_purge_reason'] = $clean_reason;
	$stats['updated_at']        = $now;
	$stats['last_db_sync']      = $now;

	$entry = array(
		'time'      => $now,
		'gen'       => $next,
		'automatic' => ! $force,
		'reason'    => $clean_reason,
	);
	$recent                 = isset( $stats['recent_purges'] ) && is_array( $stats['recent_purges'] ) ? $stats['recent_purges'] : array();
	array_unshift( $recent, $entry );
	$stats['recent_purges'] = array_slice( $recent, 0, 10 );

	wp_cache_set( 'stats_v1', $stats, 'pix_gallery_stats', 0 );
	update_option( 'pix_cache_stats_snapshot', $stats, false );

	do_action( 'pix_cache_purged', $next );

	return $next;
}

/**
 * Fetch a generation-scoped entry from the pix_gallery object cache group.
 *
 * @param string    $key     Logical cache key (without generation prefix).
 * @param bool|null $found   Optional output flag indicating cache hit.
 * @param string    $channel Logical channel for configuration gating and stats.
 * @return mixed
 */
function pix_cache_get( string $key, ?bool &$found = null, string $channel = 'post_meta' ) {
	$found = false;
	if ( ! pix_is_cache_channel_enabled( $channel ) ) {
		pix_cache_record_stat( 'bypasses' );
		return false;
	}

	$scoped_key = 'g' . pix_get_cache_generation() . ':' . $key;
	$hit        = false;
	$val        = wp_cache_get( $scoped_key, 'pix_gallery', false, $hit );
	$found      = (bool) $hit;

	pix_cache_record_stat( $found ? 'hits' : 'misses', 1, $channel );

	return $val;
}

/**
 * Store a generation-scoped entry in the pix_gallery object cache group.
 *
 * @param string   $key     Logical cache key (without generation prefix).
 * @param mixed    $value   Serializable value to store.
 * @param int|null $ttl     Optional TTL in seconds (defaults to pix_get_cache_ttl()).
 * @param string   $channel Logical channel for configuration gating and stats.
 */
function pix_cache_set( string $key, $value, ?int $ttl = null, string $channel = 'post_meta' ): bool {
	if ( ! pix_is_cache_channel_enabled( $channel ) ) {
		return false;
	}

	$scoped_key = 'g' . pix_get_cache_generation() . ':' . $key;
	$expiry     = ( null === $ttl ) ? pix_get_cache_ttl() : max( 0, $ttl );
	$ok         = (bool) wp_cache_set( $scoped_key, $value, 'pix_gallery', $expiry );

	if ( $ok ) {
		pix_cache_record_stat( 'writes', 1, $channel );
	}

	return $ok;
}

/**
 * Compute a server-verified viewer bucket hash based strictly on effective prefs and capabilities.
 *
 * Never accepts client-supplied parameters.
 */
function pix_get_viewer_cache_bucket( ?int $user_id = null, ?bool $can_bulk = null ): string {
	$prefs   = pix_get_effective_prefs( $user_id );
	$allowed = is_array( $prefs['allowed_ratings'] ) ? $prefs['allowed_ratings'] : array();
	sort( $allowed );

	if ( null === $can_bulk ) {
		$can_bulk = function_exists( 'pix_theme_current_user_can_bulk_manage' ) && pix_theme_current_user_can_bulk_manage();
	}

	$muted_tags = isset( $prefs['muted_tags'] ) && is_array( $prefs['muted_tags'] ) ? $prefs['muted_tags'] : array();
	$muted_cats = isset( $prefs['muted_categories'] ) && is_array( $prefs['muted_categories'] ) ? $prefs['muted_categories'] : array();
	sort( $muted_tags );
	sort( $muted_cats );
	$mute_mode  = isset( $prefs['mute_mode'] ) ? (string) $prefs['mute_mode'] : 'hide';

	$payload = array(
		'v'          => 3,
		'auth'       => ! empty( $prefs['is_logged_in'] ) ? 1 : 0,
		'allowed'    => $allowed,
		'ma'         => (string) $prefs['ma_mode'],
		'ai'         => (string) $prefs['ai_filter'],
		'bulk'       => $can_bulk ? 1 : 0,
		'ppp'        => max( 1, (int) get_option( 'posts_per_page', 10 ) ),
		'muted_tags' => $muted_tags,
		'muted_cats' => $muted_cats,
		'mute_mode'  => $mute_mode,
	);

	return substr( sha1( (string) wp_json_encode( $payload ) ), 0, 16 );
}

/**
 * Format bytes into a concise human-readable string (e.g., 2.65 MB).
 */
function pix_format_bytes( int $bytes ): string {
	if ( $bytes <= 0 ) {
		return '0 B';
	}
	$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
	$pow   = min( count( $units ) - 1, (int) floor( log( $bytes, 1024 ) ) );
	return number_format( $bytes / ( 1024 ** $pow ), $pow > 0 ? 2 : 0 ) . ' ' . $units[ $pow ];
}

/**
 * Inspect live object cache / Redis telemetry safely without exposing sibling DB keys.
 *
 * @return array<string, mixed>
 */
function pix_get_object_cache_telemetry(): array {
	global $wp_object_cache;

	$persistent = pix_is_persistent_object_cache();
	$telemetry  = array(
		'persistent'        => $persistent,
		'engine'            => $persistent ? __( 'External Object Cache', 'pix-gallery-ratings' ) : __( 'In-Request Memory', 'pix-gallery-ratings' ),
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
					$telemetry['used_memory_human'] = (string) ( $memory['used_memory_human'] ?? pix_format_bytes( $telemetry['used_memory_bytes'] ) );
					$telemetry['maxmemory_bytes']   = (int) ( $memory['maxmemory'] ?? 0 );
					$telemetry['maxmemory_human']   = $telemetry['maxmemory_bytes'] > 0
						? (string) ( $memory['maxmemory_human'] ?? pix_format_bytes( $telemetry['maxmemory_bytes'] ) )
						: __( 'Unlimited', 'pix-gallery-ratings' );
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
		// Gracefully degrade when Redis INFO is disabled or unavailable.
	}

	return $telemetry;
}

/**
 * Build a complete, serializable snapshot for the Cache & Performance dashboard and REST API.
 *
 * @return array<string, mixed>
 */
function pix_get_cache_dashboard_snapshot(): array {
	$cfg     = pix_get_cache_config();
	$raw     = pix_load_cache_stats_raw();
	$defs    = pix_get_cache_channel_definitions();
	$hits    = (int) ( $raw['hits'] ?? 0 );
	$misses  = (int) ( $raw['misses'] ?? 0 );
	$lookups = $hits + $misses;

	$avg_hit_ms  = ( (int) ( $raw['hit_timed_count'] ?? 0 ) > 0 )
		? round( (float) $raw['hit_ms_total'] / (int) $raw['hit_timed_count'], 2 )
		: 0.0;
	$avg_miss_ms = ( (int) ( $raw['miss_timed_count'] ?? 0 ) > 0 )
		? round( (float) $raw['miss_ms_total'] / (int) $raw['miss_timed_count'], 2 )
		: 0.0;

	$time_saved_ms = 0.0;
	if ( (int) ( $raw['hit_timed_count'] ?? 0 ) > 0 && $avg_miss_ms > $avg_hit_ms ) {
		$time_saved_ms = round( ( $avg_miss_ms - $avg_hit_ms ) * (int) $raw['hit_timed_count'], 1 );
	}

	$channels_out = array();
	foreach ( $defs as $slug => $meta ) {
		$ch_raw     = $raw['channels'][ $slug ] ?? array();
		$ch_hits    = (int) ( $ch_raw['hits'] ?? 0 );
		$ch_misses  = (int) ( $ch_raw['misses'] ?? 0 );
		$ch_writes  = (int) ( $ch_raw['writes'] ?? 0 );
		$ch_lookups = $ch_hits + $ch_misses;
		$ch_rate    = $ch_lookups > 0 ? round( ( $ch_hits / $ch_lookups ) * 100, 1 ) : null;
		$ch_enabled = ! empty( $cfg['enabled'] ) && ! empty( $cfg['channels'][ $meta['group'] ] );

		$channels_out[ $slug ] = array(
			'slug'        => $slug,
			'label'       => $meta['label'],
			'description' => $meta['description'],
			'group'       => $meta['group'],
			'enabled'     => $ch_enabled,
			'hits'        => $ch_hits,
			'misses'      => $ch_misses,
			'writes'      => $ch_writes,
			'lookups'     => $ch_lookups,
			'hit_rate'    => $ch_rate,
		);
	}

	return array(
		'config'       => $cfg,
		'generation'   => pix_get_cache_generation(),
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
			'time_saved_ms'     => $time_saved_ms,
			'purges_auto'       => (int) ( $raw['purges_auto'] ?? 0 ),
			'purges_manual'     => (int) ( $raw['purges_manual'] ?? 0 ),
			'last_purge_at'     => (int) ( $raw['last_purge_at'] ?? 0 ),
			'last_purge_reason' => (string) ( $raw['last_purge_reason'] ?? '' ),
			'recent_purges'     => array_values( $raw['recent_purges'] ?? array() ),
			'channels'          => $channels_out,
		),
		'object_cache' => pix_get_object_cache_telemetry(),
	);
}

/**
 * Invalidate Pix cache when posts or attachments change.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 */
function pix_cache_on_clean_post( int $post_id, $post = null ): void {
	if ( ! $post instanceof WP_Post ) {
		$post = get_post( $post_id );
	}
	if ( $post instanceof WP_Post && in_array( $post->post_type, array( 'post', 'attachment' ), true ) ) {
		/* translators: %d: Post ID */
		pix_bump_cache_generation( false, sprintf( __( 'Post #%d updated', 'pix-gallery-ratings' ), $post_id ) );
	}
}
add_action( 'clean_post_cache', 'pix_cache_on_clean_post', 10, 2 );

/**
 * Invalidate Pix cache on post status transitions.
 *
 * @param string  $new_status New status.
 * @param string  $old_status Previous status.
 * @param WP_Post $post       Post object.
 */
function pix_cache_on_status_transition( string $new_status, string $old_status, $post ): void {
	if ( $new_status !== $old_status && $post instanceof WP_Post && 'post' === $post->post_type ) {
		/* translators: 1: Post ID, 2: Old status, 3: New status */
		pix_bump_cache_generation( false, sprintf( __( 'Post #%1$d status: %2$s → %3$s', 'pix-gallery-ratings' ), (int) $post->ID, $old_status, $new_status ) );
	}
}
add_action( 'transition_post_status', 'pix_cache_on_status_transition', 10, 3 );

/**
 * Invalidate Pix cache when posts are trashed, untrashed, or deleted.
 */
function pix_cache_on_post_lifecycle( int $post_id = 0 ): void {
	$reason = $post_id > 0
		/* translators: %d: Post ID */
		? sprintf( __( 'Artwork #%d trashed / deleted', 'pix-gallery-ratings' ), $post_id )
		: __( 'Artwork trashed / deleted', 'pix-gallery-ratings' );
	pix_bump_cache_generation( false, $reason );
}
add_action( 'deleted_post', 'pix_cache_on_post_lifecycle', 10, 1 );
add_action( 'trashed_post', 'pix_cache_on_post_lifecycle', 10, 1 );
add_action( 'untrashed_post', 'pix_cache_on_post_lifecycle', 10, 1 );

/**
 * Invalidate Pix cache when gallery-related taxonomy terms change.
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy slug.
 */
function pix_cache_on_term_change( int $term_id, int $tt_id, string $taxonomy ): void {
	if ( in_array( $taxonomy, array( 'age_rating', 'ai_origin', 'pix_series', 'category', 'post_tag' ), true ) ) {
		/* translators: %s: Taxonomy slug */
		pix_bump_cache_generation( false, sprintf( __( 'Term updated (%s)', 'pix-gallery-ratings' ), $taxonomy ) );
	}
}
add_action( 'created_term', 'pix_cache_on_term_change', 10, 3 );
add_action( 'edited_term', 'pix_cache_on_term_change', 10, 3 );
add_action( 'delete_term', 'pix_cache_on_term_change', 10, 3 );

/**
 * Invalidate Pix cache when taxonomy term assignments change on a post (e.g., Bulk Edit, Review Queue).
 *
 * wp_set_object_terms() / wp_set_post_categories() / wp_set_post_tags() fire set_object_terms
 * without necessarily firing clean_post_cache.
 *
 * @param int               $object_id  Post ID.
 * @param array<int, mixed> $terms      New terms.
 * @param array<int, mixed> $tt_ids     New term taxonomy IDs.
 * @param string            $taxonomy   Taxonomy slug.
 * @param bool              $append     Whether terms were appended.
 * @param array<int, mixed> $old_tt_ids Previous term taxonomy IDs.
 */
function pix_cache_on_set_object_terms( int $object_id, array $terms, array $tt_ids, string $taxonomy, bool $append, array $old_tt_ids ): void {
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
	pix_bump_cache_generation( false, sprintf( __( 'Terms updated on post #%1$d (%2$s)', 'pix-gallery-ratings' ), $object_id, $taxonomy ) );
}
add_action( 'set_object_terms', 'pix_cache_on_set_object_terms', 10, 6 );

/**
 * Invalidate Pix cache when taxonomy term relationships are deleted from a post.
 *
 * @param int               $object_id Post ID.
 * @param array<int, mixed> $tt_ids    Deleted term taxonomy IDs.
 * @param string            $taxonomy  Taxonomy slug.
 */
function pix_cache_on_deleted_term_relationships( int $object_id, array $tt_ids, string $taxonomy ): void {
	if ( empty( $tt_ids ) || ! in_array( $taxonomy, array( 'age_rating', 'ai_origin', 'pix_series', 'category', 'post_tag' ), true ) ) {
		return;
	}

	/* translators: 1: Post ID, 2: Taxonomy slug */
	pix_bump_cache_generation( false, sprintf( __( 'Terms removed from post #%1$d (%2$s)', 'pix-gallery-ratings' ), $object_id, $taxonomy ) );
}
add_action( 'deleted_term_relationships', 'pix_cache_on_deleted_term_relationships', 10, 3 );

/**
 * Invalidate Pix cache when featured image or generation metadata changes on a post.
 *
 * @param int|mixed $meta_id   Meta row ID.
 * @param int       $object_id Post ID.
 * @param string    $meta_key  Meta key.
 */
function pix_cache_on_post_meta_change( $meta_id, int $object_id, string $meta_key ): void {
	if ( '_thumbnail_id' === $meta_key || str_starts_with( $meta_key, 'pix_gen_' ) ) {
		/* translators: 1: Post ID, 2: Meta key */
		pix_bump_cache_generation( false, sprintf( __( 'Artwork #%1$d metadata updated (%2$s)', 'pix-gallery-ratings' ), $object_id, $meta_key ) );
	}
}
add_action( 'added_post_meta', 'pix_cache_on_post_meta_change', 10, 3 );
add_action( 'updated_post_meta', 'pix_cache_on_post_meta_change', 10, 3 );
add_action( 'deleted_post_meta', 'pix_cache_on_post_meta_change', 10, 3 );

/**
 * Invalidate Pix cache when relevant site options change.
 *
 * @param string $option Option name.
 */
function pix_cache_on_option_change( string $option ): void {
	$ignored = array(
		'pix_cache_generation',
		'pix_cache_stats_snapshot',
		'pix_cache_track_stats',
		'pix_ratings_version',
		'pix_ratings_flush_rewrite',
		'pix_roles_seeded_version',
		'pix_bookmark_counts_built',
		'pix_shared_collections_index',
		'pix_audit_db_version',
		'pix_seeded_default_terms',
	);

	if ( 'posts_per_page' === $option || ( str_starts_with( $option, 'pix_' ) && ! in_array( $option, $ignored, true ) ) ) {
		pix_reset_cache_config_memo();
		/* translators: %s: Option name */
		pix_bump_cache_generation( false, sprintf( __( 'Setting updated (%s)', 'pix-gallery-ratings' ), $option ) );
	} elseif ( 'pix_cache_track_stats' === $option ) {
		pix_reset_cache_config_memo();
	}
}
add_action( 'updated_option', 'pix_cache_on_option_change', 10, 1 );

/**
 * Check whether current user can manage Pix cache actions.
 */
function pix_current_user_can_manage_cache(): bool {
	return is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'edit_theme_options' ) );
}

/**
 * Return the nonce-protected admin URL that purges the Pix cache.
 */
function pix_get_purge_cache_url(): string {
	return wp_nonce_url( admin_url( 'admin-post.php?action=pix_purge_cache' ), 'pix_purge_cache' );
}

/**
 * Return the nonce-protected admin URL that toggles the master cache switch.
 */
function pix_get_toggle_cache_url(): string {
	return wp_nonce_url( admin_url( 'admin-post.php?action=pix_toggle_cache' ), 'pix_toggle_cache' );
}

/**
 * Return the nonce-protected admin URL that resets collected cache statistics.
 */
function pix_get_reset_cache_stats_url(): string {
	return wp_nonce_url( admin_url( 'admin-post.php?action=pix_reset_cache_stats' ), 'pix_reset_cache_stats' );
}

/**
 * Handle manual admin cache purge requests via admin-post.php?action=pix_purge_cache.
 */
function pix_handle_admin_purge_cache(): void {
	if ( ! pix_current_user_can_manage_cache() ) {
		wp_die( esc_html__( 'You do not have permission to purge the Pix Gallery cache.', 'pix-gallery-ratings' ), 403 );
	}

	check_admin_referer( 'pix_purge_cache' );

	$gen      = pix_bump_cache_generation( true, __( 'Manual purge', 'pix-gallery-ratings' ) );
	$fallback = admin_url( 'admin.php?page=pix-gallery-cache' );
	$redirect = wp_get_referer() ?: $fallback;
	$redirect = remove_query_arg( array( 'pix_cache_purged', 'pix_cache_gen', 'pix_cache_toggled', 'pix_cache_stats_reset' ), $redirect );
	$redirect = add_query_arg(
		array(
			'pix_cache_purged' => '1',
			'pix_cache_gen'    => $gen,
		),
		$redirect
	);

	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_pix_purge_cache', 'pix_handle_admin_purge_cache' );

/**
 * Handle manual admin cache enable/disable toggle requests via admin-post.php?action=pix_toggle_cache.
 */
function pix_handle_admin_toggle_cache(): void {
	if ( ! pix_current_user_can_manage_cache() ) {
		wp_die( esc_html__( 'You do not have permission to toggle the Pix Gallery cache.', 'pix-gallery-ratings' ), 403 );
	}

	check_admin_referer( 'pix_toggle_cache' );

	if ( ! defined( 'PIX_ENABLE_FRAGMENT_CACHE' ) ) {
		$current = '0' !== (string) get_option( 'pix_enable_fragment_cache', '1' );
		$next    = ! $current;
		update_option( 'pix_enable_fragment_cache', $next ? '1' : '0' );
		pix_reset_cache_config_memo();
		pix_bump_cache_generation( true, $next ? __( 'Caching enabled', 'pix-gallery-ratings' ) : __( 'Caching disabled', 'pix-gallery-ratings' ) );
	}

	$fallback = admin_url( 'admin.php?page=pix-gallery-cache' );
	$redirect = wp_get_referer() ?: $fallback;
	$redirect = remove_query_arg( array( 'pix_cache_purged', 'pix_cache_gen', 'pix_cache_toggled', 'pix_cache_stats_reset' ), $redirect );
	$redirect = add_query_arg( 'pix_cache_toggled', '1', $redirect );

	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_pix_toggle_cache', 'pix_handle_admin_toggle_cache' );

/**
 * Handle manual cache stats reset via admin-post.php?action=pix_reset_cache_stats.
 */
function pix_handle_admin_reset_cache_stats(): void {
	if ( ! pix_current_user_can_manage_cache() ) {
		wp_die( esc_html__( 'You do not have permission to reset Pix Gallery cache statistics.', 'pix-gallery-ratings' ), 403 );
	}

	check_admin_referer( 'pix_reset_cache_stats' );

	pix_reset_cache_stats();

	$fallback = admin_url( 'admin.php?page=pix-gallery-cache' );
	$redirect = wp_get_referer() ?: $fallback;
	$redirect = remove_query_arg( array( 'pix_cache_purged', 'pix_cache_gen', 'pix_cache_toggled', 'pix_cache_stats_reset' ), $redirect );
	$redirect = add_query_arg( 'pix_cache_stats_reset', '1', $redirect );

	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_pix_reset_cache_stats', 'pix_handle_admin_reset_cache_stats' );

/**
 * Show confirmation notices in wp-admin after cache purge, toggle, or stats reset.
 */
function pix_cache_render_admin_notice(): void {
	if ( ! is_admin() || ! pix_current_user_can_manage_cache() ) {
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['pix_cache_purged'] ) ) {
		$gen = isset( $_GET['pix_cache_gen'] ) ? absint( wp_unslash( $_GET['pix_cache_gen'] ) ) : pix_get_cache_generation();
		echo '<div class="notice notice-success is-dismissible"><p>'
			. sprintf(
				/* translators: %d: Cache generation number */
				esc_html__( 'Pix Gallery cache purged. Active cache generation is now #%d.', 'pix-gallery-ratings' ),
				$gen
			)
			. '</p></div>';
	} elseif ( isset( $_GET['pix_cache_toggled'] ) ) {
		$msg = pix_is_cache_enabled()
			? __( 'Pix Gallery caching is now enabled.', 'pix-gallery-ratings' )
			: __( 'Pix Gallery caching is now disabled. Requests will bypass fragment, ETag, and client caches.', 'pix-gallery-ratings' );
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	} elseif ( isset( $_GET['pix_cache_stats_reset'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>'
			. esc_html__( 'Pix Gallery cache statistics have been reset.', 'pix-gallery-ratings' )
			. '</p></div>';
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}
add_action( 'admin_notices', 'pix_cache_render_admin_notice' );

/**
 * Register cache admin REST API routes under pix/v1/cache/*.
 */
function pix_register_cache_rest_routes(): void {
	$perm = 'pix_current_user_can_manage_cache';

	register_rest_route(
		'pix/v1',
		'/cache/stats',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => $perm,
			'callback'            => static function (): WP_REST_Response {
				$res = new WP_REST_Response( pix_get_cache_dashboard_snapshot(), 200 );
				$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
				return $res;
			},
		)
	);

	register_rest_route(
		'pix/v1',
		'/cache/purge',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm,
			'callback'            => static function (): WP_REST_Response {
				pix_bump_cache_generation( true, __( 'Manual purge', 'pix-gallery-ratings' ) );
				$res = new WP_REST_Response( pix_get_cache_dashboard_snapshot(), 200 );
				$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
				return $res;
			},
		)
	);

	register_rest_route(
		'pix/v1',
		'/cache/reset-stats',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm,
			'callback'            => static function (): WP_REST_Response {
				pix_reset_cache_stats();
				$res = new WP_REST_Response( pix_get_cache_dashboard_snapshot(), 200 );
				$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
				return $res;
			},
		)
	);

	register_rest_route(
		'pix/v1',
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
					return new WP_Error(
						'pix_cache_locked',
						__( 'Caching is locked by PIX_ENABLE_FRAGMENT_CACHE in wp-config.php.', 'pix-gallery-ratings' ),
						array( 'status' => 400 )
					);
				}

				$param = $request->get_param( 'enabled' );
				$next  = ( null === $param ) ? ! pix_is_cache_enabled() : (bool) $param;

				update_option( 'pix_enable_fragment_cache', $next ? '1' : '0' );
				pix_reset_cache_config_memo();
				pix_bump_cache_generation( true, $next ? __( 'Caching enabled', 'pix-gallery-ratings' ) : __( 'Caching disabled', 'pix-gallery-ratings' ) );

				$res = new WP_REST_Response( pix_get_cache_dashboard_snapshot(), 200 );
				$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
				return $res;
			},
		)
	);
}
add_action( 'rest_api_init', 'pix_register_cache_rest_routes' );

/**
 * Add a status-aware "Pix Cache" dropdown menu to the WordPress Admin Bar for administrators.
 *
 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
 */
function pix_cache_add_admin_bar_purge( WP_Admin_Bar $wp_admin_bar ): void {
	if ( ! is_user_logged_in() || ! pix_current_user_can_manage_cache() || ! is_admin_bar_showing() ) {
		return;
	}

	$cfg      = pix_get_cache_config();
	$enabled  = ! empty( $cfg['enabled'] );
	$dot_clr  = $enabled ? ( 'guests' === $cfg['audience'] ? '#d97706' : '#16a34a' ) : '#dc2626';
	$label    = $enabled ? __( 'Pix Cache', 'pix-gallery-ratings' ) : __( 'Pix Cache (Off)', 'pix-gallery-ratings' );
	$dot_html = '<span style="display:inline-block;width:8px;height:8px;border-radius:999px;background:' . esc_attr( $dot_clr ) . ';margin-right:6px;vertical-align:middle;"></span>';

	$wp_admin_bar->add_node(
		array(
			'id'    => 'pix-cache',
			'title' => $dot_html . esc_html( $label ),
			'href'  => admin_url( 'admin.php?page=pix-gallery-cache' ),
			'meta'  => array(
				'title' => __( 'Open Pix Gallery Cache & Performance dashboard', 'pix-gallery-ratings' ),
			),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'id'     => 'pix-cache-dashboard',
			'parent' => 'pix-cache',
			'title'  => __( 'Cache & Performance', 'pix-gallery-ratings' ),
			'href'   => admin_url( 'admin.php?page=pix-gallery-cache' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'id'     => 'pix-cache-purge',
			'parent' => 'pix-cache',
			'title'  => __( 'Purge Pix Cache', 'pix-gallery-ratings' ),
			'href'   => pix_get_purge_cache_url(),
		)
	);

	if ( empty( $cfg['enabled_locked'] ) ) {
		$wp_admin_bar->add_node(
			array(
				'id'     => 'pix-cache-toggle',
				'parent' => 'pix-cache',
				'title'  => $enabled ? __( 'Disable Pix Cache', 'pix-gallery-ratings' ) : __( 'Enable Pix Cache', 'pix-gallery-ratings' ),
				'href'   => pix_get_toggle_cache_url(),
			)
		);
	}
}
add_action( 'admin_bar_menu', 'pix_cache_add_admin_bar_purge', 95 );
