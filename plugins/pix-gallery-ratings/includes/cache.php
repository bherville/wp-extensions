<?php
/**
 * Portable preference-aware fragment & REST cache layer with atomic generation invalidation.
 *
 * Uses wp_cache_* (Redis / Memcached when a persistent object cache drop-in is active;
 * safe in-request memory otherwise — never bloats wp_options with unbounded transients).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether the Pix fragment & REST cache layer is enabled.
 */
function pix_is_cache_enabled(): bool {
	if ( defined( 'PIX_ENABLE_FRAGMENT_CACHE' ) ) {
		return (bool) PIX_ENABLE_FRAGMENT_CACHE;
	}

	return '0' !== (string) get_option( 'pix_enable_fragment_cache', '1' );
}

/**
 * Check whether WordPress is backed by a persistent external object cache (e.g., Redis, Memcached).
 */
function pix_is_persistent_object_cache(): bool {
	return (bool) wp_using_ext_object_cache();
}

/**
 * Return the default cache TTL in seconds for fragment & REST entries.
 */
function pix_get_cache_ttl(): int {
	return max( 60, (int) apply_filters( 'pix_cache_ttl', 3600 ) );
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
function pix_bump_cache_generation( bool $force = false ): int {
	if ( ! $force && ! empty( $GLOBALS['pix_cache_gen_bumped_once'] ) ) {
		return pix_get_cache_generation();
	}

	$GLOBALS['pix_cache_gen_bumped_once'] = true;

	$next = max( 1, (int) get_option( 'pix_cache_generation', 1 ) ) + 1;
	update_option( 'pix_cache_generation', $next, true );
	wp_cache_set( 'generation', $next, 'pix_gallery', 0 );
	delete_transient( 'pix_filter_bar_terms' );
	$GLOBALS['pix_cache_gen_memo'] = $next;

	if ( function_exists( 'pix_reset_prefs_memo' ) ) {
		pix_reset_prefs_memo();
	}

	do_action( 'pix_cache_purged', $next );

	return $next;
}

/**
 * Fetch a generation-scoped entry from the pix_gallery object cache group.
 *
 * @param string    $key   Logical cache key (without generation prefix).
 * @param bool|null $found Optional output flag indicating cache hit.
 * @return mixed
 */
function pix_cache_get( string $key, ?bool &$found = null ) {
	$found = false;
	if ( ! pix_is_cache_enabled() ) {
		return false;
	}

	$scoped_key = 'g' . pix_get_cache_generation() . ':' . $key;
	$hit        = false;
	$val        = wp_cache_get( $scoped_key, 'pix_gallery', false, $hit );
	$found      = (bool) $hit;

	return $val;
}

/**
 * Store a generation-scoped entry in the pix_gallery object cache group.
 *
 * @param string   $key   Logical cache key (without generation prefix).
 * @param mixed    $value Serializable value to store.
 * @param int|null $ttl   Optional TTL in seconds (defaults to pix_get_cache_ttl()).
 */
function pix_cache_set( string $key, $value, ?int $ttl = null ): bool {
	if ( ! pix_is_cache_enabled() ) {
		return false;
	}

	$scoped_key = 'g' . pix_get_cache_generation() . ':' . $key;
	$expiry     = ( null === $ttl ) ? pix_get_cache_ttl() : max( 0, $ttl );

	return (bool) wp_cache_set( $scoped_key, $value, 'pix_gallery', $expiry );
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

	$payload = array(
		'v'       => 2,
		'auth'    => ! empty( $prefs['is_logged_in'] ) ? 1 : 0,
		'allowed' => $allowed,
		'ma'      => (string) $prefs['ma_mode'],
		'ai'      => (string) $prefs['ai_filter'],
		'bulk'    => $can_bulk ? 1 : 0,
		'ppp'     => max( 1, (int) get_option( 'posts_per_page', 10 ) ),
	);

	return substr( sha1( (string) wp_json_encode( $payload ) ), 0, 16 );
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
		pix_bump_cache_generation();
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
		pix_bump_cache_generation();
	}
}
add_action( 'transition_post_status', 'pix_cache_on_status_transition', 10, 3 );

/**
 * Invalidate Pix cache when posts are trashed, untrashed, or deleted.
 */
function pix_cache_on_post_lifecycle(): void {
	pix_bump_cache_generation();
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
		pix_bump_cache_generation();
	}
}
add_action( 'created_term', 'pix_cache_on_term_change', 10, 3 );
add_action( 'edited_term', 'pix_cache_on_term_change', 10, 3 );
add_action( 'delete_term', 'pix_cache_on_term_change', 10, 3 );

/**
 * Invalidate Pix cache when relevant site options change.
 *
 * @param string $option Option name.
 */
function pix_cache_on_option_change( string $option ): void {
	$ignored = array(
		'pix_cache_generation',
		'pix_ratings_version',
		'pix_ratings_flush_rewrite',
		'pix_roles_seeded_version',
	);

	if ( 'posts_per_page' === $option || ( str_starts_with( $option, 'pix_' ) && ! in_array( $option, $ignored, true ) ) ) {
		pix_bump_cache_generation();
	}
}
add_action( 'updated_option', 'pix_cache_on_option_change', 10, 1 );

/**
 * Return the nonce-protected admin URL that purges the Pix cache.
 */
function pix_get_purge_cache_url(): string {
	return wp_nonce_url( admin_url( 'admin-post.php?action=pix_purge_cache' ), 'pix_purge_cache' );
}

/**
 * Handle manual admin cache purge requests via admin-post.php?action=pix_purge_cache.
 */
function pix_handle_admin_purge_cache(): void {
	if ( ! ( current_user_can( 'manage_options' ) || current_user_can( 'edit_theme_options' ) ) ) {
		wp_die( esc_html__( 'You do not have permission to purge the Pix Gallery cache.', 'pix-gallery-ratings' ), 403 );
	}

	check_admin_referer( 'pix_purge_cache' );

	$gen      = pix_bump_cache_generation( true );
	$fallback = admin_url( 'admin.php?page=pix-gallery' );
	$redirect = wp_get_referer() ?: $fallback;
	$redirect = remove_query_arg( array( 'pix_cache_purged', 'pix_cache_gen' ), $redirect );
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
 * Show confirmation notice in wp-admin after purging the Pix cache.
 */
function pix_cache_render_admin_notice(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! is_admin() || ! isset( $_GET['pix_cache_purged'] ) ) {
		return;
	}
	if ( ! ( current_user_can( 'manage_options' ) || current_user_can( 'edit_theme_options' ) ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$gen = isset( $_GET['pix_cache_gen'] ) ? absint( wp_unslash( $_GET['pix_cache_gen'] ) ) : pix_get_cache_generation();
	?>
	<div class="notice notice-success is-dismissible">
		<p>
			<?php
			printf(
				/* translators: %d: Cache generation number */
				esc_html__( 'Pix Gallery cache purged. Active cache generation is now #%d.', 'pix-gallery-ratings' ),
				$gen
			);
			?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'pix_cache_render_admin_notice' );

/**
 * Add a quick "Purge Pix Cache" button to the WordPress Admin Bar for administrators.
 *
 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
 */
function pix_cache_add_admin_bar_purge( WP_Admin_Bar $wp_admin_bar ): void {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) || ! is_admin_bar_showing() ) {
		return;
	}

	$wp_admin_bar->add_node(
		array(
			'id'    => 'pix-purge-cache',
			'title' => __( 'Purge Pix Cache', 'pix-gallery-ratings' ),
			'href'  => pix_get_purge_cache_url(),
			'meta'  => array(
				'title' => __( 'Clear all cached Pix Gallery fragments and REST responses', 'pix-gallery-ratings' ),
			),
		)
	);
}
add_action( 'admin_bar_menu', 'pix_cache_add_admin_bar_purge', 95 );
