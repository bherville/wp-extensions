<?php
/**
 * Theme-side portable cache helpers (delegates to pix-gallery-ratings when active;
 * provides standalone equivalents with zero wp_options bloat when theme runs alone).
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether fragment & REST caching is enabled.
 */
function pix_theme_is_cache_enabled(): bool {
	if ( function_exists( 'pix_is_cache_enabled' ) ) {
		return pix_is_cache_enabled();
	}
	if ( defined( 'PIX_ENABLE_FRAGMENT_CACHE' ) ) {
		return (bool) PIX_ENABLE_FRAGMENT_CACHE;
	}

	return '0' !== (string) get_option( 'pix_enable_fragment_cache', '1' );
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
 * Return the default cache TTL in seconds.
 */
function pix_theme_get_cache_ttl(): int {
	if ( function_exists( 'pix_get_cache_ttl' ) ) {
		return pix_get_cache_ttl();
	}

	return max( 60, (int) apply_filters( 'pix_cache_ttl', 3600 ) );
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
 * Increment the atomic cache generation counter.
 */
function pix_theme_bump_cache_generation( bool $force = false ): int {
	if ( function_exists( 'pix_bump_cache_generation' ) ) {
		return pix_bump_cache_generation( $force );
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

	do_action( 'pix_cache_purged', $next );

	return $next;
}

/**
 * Fetch a generation-scoped entry from the pix_gallery object cache group.
 *
 * @param string    $key   Logical cache key.
 * @param bool|null $found Optional cache-hit output flag.
 * @return mixed
 */
function pix_theme_cache_get( string $key, ?bool &$found = null ) {
	if ( function_exists( 'pix_cache_get' ) ) {
		return pix_cache_get( $key, $found );
	}

	$found = false;
	if ( ! pix_theme_is_cache_enabled() ) {
		return false;
	}

	$scoped_key = 'g' . pix_theme_get_cache_generation() . ':' . $key;
	$hit        = false;
	$val        = wp_cache_get( $scoped_key, 'pix_gallery', false, $hit );
	$found      = (bool) $hit;

	return $val;
}

/**
 * Store a generation-scoped entry in the pix_gallery object cache group.
 *
 * @param string $key   Logical cache key.
 * @param mixed  $value Serializable value.
 * @param int    $ttl   TTL in seconds.
 */
function pix_theme_cache_set( string $key, $value, int $ttl = 3600 ): bool {
	if ( function_exists( 'pix_cache_set' ) ) {
		return pix_cache_set( $key, $value, $ttl );
	}

	if ( ! pix_theme_is_cache_enabled() ) {
		return false;
	}

	$scoped_key = 'g' . pix_theme_get_cache_generation() . ':' . $key;
	return (bool) wp_cache_set( $scoped_key, $value, 'pix_gallery', max( 0, $ttl ) );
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
 * Check whether the active plugin supports client-hydrated card bookmark buttons.
 * Prevents regressions when running theme 1.12.0 alongside plugin < 1.11.0.
 */
function pix_theme_can_defer_card_bookmarks(): bool {
	return defined( 'PIX_RATINGS_VERSION' ) && version_compare( PIX_RATINGS_VERSION, '1.11.0', '>=' );
}

/**
 * Compute a server-verified viewer bucket hash for cache partitioning.
 */
function pix_theme_get_viewer_cache_bucket(): string {
	$can_bulk = function_exists( 'pix_theme_current_user_can_bulk_manage' ) && pix_theme_current_user_can_bulk_manage();

	// If an older plugin version bakes bookmark state into card HTML, isolate per user ID.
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
 * Uses object cache first; falls back to a single bounded transient ('pix_filter_bar_terms')
 * on MySQL-only hosts so wp_options never accumulates multiple keys.
 *
 * @return array{
 *     categories: array<int, array{term_id: int, slug: string, name: string}>,
 *     series: array<int, array{term_id: int, slug: string, name: string}>,
 *     tags: array<int, array{term_id: int, slug: string, name: string}>
 * }
 */
function pix_theme_get_cached_filter_bar_terms(): array {
	$gen = pix_theme_get_cache_generation();

	if ( pix_theme_is_cache_enabled() ) {
		$hit    = false;
		$cached = pix_theme_cache_get( 'filter_bar_terms', $hit );
		if ( $hit && is_array( $cached ) ) {
			return $cached;
		}

		if ( ! pix_theme_is_persistent_object_cache() ) {
			$tr = get_transient( 'pix_filter_bar_terms' );
			if ( is_array( $tr ) && isset( $tr['gen'], $tr['data'] ) && (int) $tr['gen'] === $gen && is_array( $tr['data'] ) ) {
				pix_theme_cache_set( 'filter_bar_terms', $tr['data'] );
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

	if ( pix_theme_is_cache_enabled() ) {
		pix_theme_cache_set( 'filter_bar_terms', $data );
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
 * Send a private, ETag-revalidated REST response supporting 304 Not Modified even for logged-in users.
 *
 * Overrides WordPress core's default rest_send_nocache_headers filter so Cache-Control is not
 * clobbered back to no-store inside WP_REST_Server::serve_request().
 *
 * @param WP_REST_Request      $request   Current REST request.
 * @param array<string, mixed> $payload   Response JSON payload.
 * @param string               $etag_seed Deterministic string encoding generation + viewer bucket + request params.
 * @param bool                 $cache_hit Whether the payload came from server object cache.
 */
function pix_theme_send_private_etag_rest_response( WP_REST_Request $request, array $payload, string $etag_seed, bool $cache_hit ): WP_REST_Response {
	add_filter( 'rest_send_nocache_headers', '__return_false', 20 );

	$etag = 'W/"pix-' . substr( sha1( $etag_seed ), 0, 20 ) . '"';
	$inm  = trim( (string) $request->get_header( 'if_none_match' ) );

	if ( '' !== $inm && str_contains( $inm, $etag ) ) {
		$res = new WP_REST_Response( null, 304 );
		$res->header( 'Cache-Control', 'private, no-cache, must-revalidate' );
		$res->header( 'ETag', $etag );
		$res->header( 'Vary', 'Cookie' );
		$res->header( 'X-Pix-Cache', 'HIT-304' );
		return $res;
	}

	$res = new WP_REST_Response( $payload, 200 );
	$res->header( 'Cache-Control', 'private, no-cache, must-revalidate' );
	$res->header( 'ETag', $etag );
	$res->header( 'Vary', 'Cookie' );
	$res->header( 'X-Pix-Cache', $cache_hit ? 'HIT' : 'MISS' );

	return $res;
}

/**
 * Register standalone invalidation & purge hooks when running the theme without the plugin.
 */
function pix_theme_register_standalone_cache_hooks(): void {
	if ( function_exists( 'pix_get_cache_generation' ) ) {
		return;
	}

	add_action(
		'clean_post_cache',
		static function ( int $post_id, $post = null ): void {
			if ( ! $post instanceof WP_Post ) {
				$post = get_post( $post_id );
			}
			if ( $post instanceof WP_Post && in_array( $post->post_type, array( 'post', 'attachment' ), true ) ) {
				pix_theme_bump_cache_generation();
			}
		},
		10,
		2
	);

	add_action(
		'transition_post_status',
		static function ( string $new_status, string $old_status, $post ): void {
			if ( $new_status !== $old_status && $post instanceof WP_Post && 'post' === $post->post_type ) {
				pix_theme_bump_cache_generation();
			}
		},
		10,
		3
	);

	$lifecycle = static function (): void {
		pix_theme_bump_cache_generation();
	};
	add_action( 'deleted_post', $lifecycle, 10, 1 );
	add_action( 'trashed_post', $lifecycle, 10, 1 );
	add_action( 'untrashed_post', $lifecycle, 10, 1 );

	$term_change = static function ( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( in_array( $taxonomy, array( 'age_rating', 'ai_origin', 'pix_series', 'category', 'post_tag' ), true ) ) {
			pix_theme_bump_cache_generation();
		}
	};
	add_action( 'created_term', $term_change, 10, 3 );
	add_action( 'edited_term', $term_change, 10, 3 );
	add_action( 'delete_term', $term_change, 10, 3 );

	add_action(
		'updated_option',
		static function ( string $option ): void {
			$ignored = array( 'pix_cache_generation' );
			if ( 'posts_per_page' === $option || ( str_starts_with( $option, 'pix_' ) && ! in_array( $option, $ignored, true ) ) ) {
				pix_theme_bump_cache_generation();
			}
		},
		10,
		1
	);

	add_action(
		'admin_post_pix_purge_cache',
		static function (): void {
			if ( ! ( current_user_can( 'manage_options' ) || current_user_can( 'edit_theme_options' ) ) ) {
				wp_die( esc_html__( 'You do not have permission to purge the Pix Gallery cache.', 'pix-gallery' ), 403 );
			}

			check_admin_referer( 'pix_purge_cache' );

			$gen      = pix_theme_bump_cache_generation( true );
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
	);

	add_action(
		'admin_notices',
		static function (): void {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( ! is_admin() || ! isset( $_GET['pix_cache_purged'] ) ) {
				return;
			}
			if ( ! ( current_user_can( 'manage_options' ) || current_user_can( 'edit_theme_options' ) ) ) {
				return;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$gen = isset( $_GET['pix_cache_gen'] ) ? absint( wp_unslash( $_GET['pix_cache_gen'] ) ) : pix_theme_get_cache_generation();
			?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					printf(
						/* translators: %d: Cache generation number */
						esc_html__( 'Pix Gallery cache purged. Active cache generation is now #%d.', 'pix-gallery' ),
						$gen
					);
					?>
				</p>
			</div>
			<?php
		}
	);
}
add_action( 'init', 'pix_theme_register_standalone_cache_hooks', 1 );
