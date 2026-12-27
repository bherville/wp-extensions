<?php
/**
 * Fullscreen Slideshow View: context serialization, REST pagination endpoint, and modal markup.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether the current view supports launching the fullscreen slideshow.
 */
function pix_theme_should_enable_slideshow(): bool {
	if ( function_exists( 'pix_theme_is_slideshow_enabled' ) && ! pix_theme_is_slideshow_enabled() ) {
		return false;
	}

	if ( function_exists( 'pix_theme_is_gallery_listing_view' ) ) {
		return pix_theme_is_gallery_listing_view();
	}

	if ( is_admin() || is_singular() || is_404() ) {
		return false;
	}

	return is_home() || is_front_page() || is_archive() || is_search();
}

/**
 * Build a slideshow context payload from canonical filters and a WP_Query instance.
 *
 * @param array<string, mixed> $filters Canonical filter state.
 * @return array<string, mixed>
 */
function pix_theme_build_slideshow_context_from_query( array $filters, WP_Query $q ): array {
	$total_posts    = (int) $q->found_posts;
	$q_per_page     = (int) $q->get( 'posts_per_page' );
	$posts_per_page = max( 1, $q_per_page > 0 ? $q_per_page : (int) get_option( 'posts_per_page', 10 ) );
	$current_page   = max( 1, absint( $filters['paged'] ?? 1 ) );
	$initial_offset = ( $current_page - 1 ) * $posts_per_page;
	$returned_posts = is_array( $q->posts ) ? count( $q->posts ) : 0;
	$next_offset    = $initial_offset + $returned_posts;

	$filter_summary = function_exists( 'pix_theme_build_filter_summary' )
		? pix_theme_build_filter_summary( $filters )
		: __( 'All Artworks', 'pix-gallery' );

	$to_csv = static function ( $val, bool $key_only ): string {
		if ( function_exists( 'pix_theme_parse_filter_list' ) ) {
			return implode( ',', pix_theme_parse_filter_list( $val, $key_only ) );
		}
		return is_array( $val ) ? implode( ',', $val ) : (string) $val;
	};

	return array(
		'origin'        => $to_csv( $filters['origin'] ?? array(), true ),
		'rating'        => $to_csv( $filters['rating'] ?? array(), true ),
		'sort'          => (string) ( $filters['sort'] ?? 'newest' ),
		'category'      => $to_csv( $filters['category'] ?? array(), false ),
		'tag'           => $to_csv( $filters['tag'] ?? array(), false ),
		'series'        => $to_csv( $filters['series'] ?? array(), false ),
		's'             => trim( (string) ( $filters['s'] ?? '' ) ),
		'author'        => absint( $filters['author'] ?? 0 ),
		'year'          => absint( $filters['year'] ?? 0 ),
		'monthnum'      => absint( $filters['monthnum'] ?? 0 ),
		'day'           => absint( $filters['day'] ?? 0 ),
		'filterSummary' => $filter_summary,
		'totalPosts'    => $total_posts,
		'postsPerPage'  => $posts_per_page,
		'currentPage'   => $current_page,
		'initialOffset' => $initial_offset,
		'returnedPosts' => $returned_posts,
		'nextOffset'    => $next_offset,
		'hasMore'       => $total_posts > $returned_posts,
	);
}

/**
 * Capture the active filter, archive, search, sort, and pagination context for the slideshow.
 *
 * @return array<string, mixed>
 */
function pix_theme_get_slideshow_context(): array {
	global $wp_query;

	$filters = function_exists( 'pix_theme_get_current_filter_state' )
		? pix_theme_get_current_filter_state()
		: array(
			'origin'   => '',
			'rating'   => '',
			'sort'     => 'newest',
			'category' => '',
			'tag'      => '',
			'series'   => '',
			's'        => '',
			'author'   => 0,
			'year'     => 0,
			'monthnum' => 0,
			'day'      => 0,
			'paged'    => 1,
		);

	if ( $wp_query instanceof WP_Query ) {
		return pix_theme_build_slideshow_context_from_query( $filters, $wp_query );
	}

	return pix_theme_build_slideshow_context_from_query( $filters, new WP_Query( array( 'post__in' => array( 0 ) ) ) );
}

/**
 * Normalize an image URL for deduplication (strip scheme/query and WP intermediate size suffixes).
 */
function pix_theme_normalize_slide_url( string $url ): string {
	$url   = trim( $url );
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
		return strtolower( $url );
	}
	$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
	$path = preg_replace( '/-\d+x\d+(?=\.[a-zA-Z0-9]+$)/', '', $parts['path'] );
	return $host . strtolower( (string) $path );
}

/**
 * Collect all slideshow image entries for a single artwork post.
 *
 * Caches post-invariant slide metadata per (post_id, post_modified_gmt, thumbnail_id)
 * and overlays viewer-specific blur/bookmark fields cleanly at read time.
 *
 * @return array<int, array<string, mixed>>
 */
function pix_theme_collect_post_slideshow_items( WP_Post $post ): array {
	$post_id = (int) $post->ID;

	if ( function_exists( 'pix_can_view_post' ) && ! pix_can_view_post( $post_id ) ) {
		return array();
	}

	$thumb_id  = (int) get_post_thumbnail_id( $post_id );
	$cache_key = 'slide_post:' . $post_id . ':' . (string) $post->post_modified_gmt . ':' . $thumb_id;
	$base      = null;

	if ( function_exists( 'pix_theme_cache_get' ) ) {
		$hit    = false;
		$cached = pix_theme_cache_get( $cache_key, $hit, 'slide_meta' );
		if ( $hit && is_array( $cached ) ) {
			$base = $cached;
		}
	}

	if ( null === $base ) {
		$images    = array();
		$seen_urls = array();
		$dims      = function_exists( 'pix_theme_get_artwork_dimensions' ) ? pix_theme_get_artwork_dimensions( $post_id ) : null;

		if ( $thumb_id > 0 ) {
			$full_url  = (string) get_the_post_thumbnail_url( $post_id, 'full' );
			$stage_url = (string) get_the_post_thumbnail_url( $post_id, 'pix-stage' );
			$src       = '' !== $stage_url ? $stage_url : $full_url;
			$full      = '' !== $full_url ? $full_url : $stage_url;

			if ( '' !== $src ) {
				$images[] = array(
					'src'     => $src,
					'fullUrl' => $full,
					'dims'    => $dims,
				);
				$seen_urls[ pix_theme_normalize_slide_url( $src ) ]  = true;
				$seen_urls[ pix_theme_normalize_slide_url( $full ) ] = true;
			}
		}

		if ( '' !== trim( $post->post_content ) && preg_match_all( '/<img\b[^>]*>/i', $post->post_content, $matches ) ) {
			foreach ( $matches[0] as $img_tag ) {
				if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $img_tag, $src_match ) ) {
					continue;
				}
				$url = esc_url_raw( html_entity_decode( $src_match[2], ENT_QUOTES, 'UTF-8' ) );
				if ( '' === $url ) {
					continue;
				}
				$norm = pix_theme_normalize_slide_url( $url );
				if ( isset( $seen_urls[ $norm ] ) ) {
					continue;
				}
				$seen_urls[ $norm ] = true;
				$images[]           = array(
					'src'     => $url,
					'fullUrl' => $url,
					'dims'    => empty( $images ) ? $dims : null,
				);
				if ( count( $images ) >= 20 ) {
					break;
				}
			}
		}

		$rating_raw = function_exists( 'pix_get_post_rating' ) ? pix_get_post_rating( $post_id ) : null;
		$rating     = is_array( $rating_raw ) ? array(
			'slug'  => (string) ( $rating_raw['slug'] ?? 'g' ),
			'label' => (string) ( $rating_raw['label'] ?? 'G' ),
			'name'  => (string) ( $rating_raw['name'] ?? 'G — General' ),
		) : null;

		$origin_raw = function_exists( 'pix_get_post_ai_origin' ) ? pix_get_post_ai_origin( $post_id ) : null;
		$origin     = is_array( $origin_raw ) ? array(
			'slug'  => (string) ( $origin_raw['slug'] ?? '' ),
			'label' => (string) ( $origin_raw['label'] ?? '' ),
			'name'  => (string) ( $origin_raw['name'] ?? '' ),
		) : null;

		$is_explicit = false;
		$blur_label  = '';
		if ( null !== $rating ) {
			$is_explicit = function_exists( 'pix_is_explicit_rating' )
				? pix_is_explicit_rating( $rating['slug'] )
				: in_array( $rating['slug'], array( 'ma', 'ma-scat' ), true );

			if ( 'ma-scat' === $rating['slug'] ) {
				$blur_label = __( 'MA-Scat · Explicit', 'pix-gallery' );
			} elseif ( 'ma' === $rating['slug'] ) {
				$blur_label = __( 'MA · Explicit', 'pix-gallery' );
			} else {
				$blur_label = $rating['name'];
			}
		}

		$tags_out  = array();
		$post_tags = get_the_tags( $post_id );
		if ( ! empty( $post_tags ) && ! is_wp_error( $post_tags ) ) {
			foreach ( array_slice( $post_tags, 0, 8 ) as $tag ) {
				$tag_link = get_tag_link( $tag );
				if ( is_wp_error( $tag_link ) ) {
					continue;
				}
				$tags_out[] = array(
					'name' => $tag->name,
					'url'  => (string) $tag_link,
				);
			}
		}

		$base = array(
			'images'     => $images,
			'rating'     => $rating,
			'origin'     => $origin,
			'isExplicit' => $is_explicit,
			'blurLabel'  => $blur_label,
			'tags'       => $tags_out,
			'title'      => wp_strip_all_tags( get_the_title( $post ) ),
			'permalink'  => (string) get_permalink( $post ),
			'author'     => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
			'date'       => (string) get_the_date( '', $post ),
		);

		if ( function_exists( 'pix_theme_cache_set' ) ) {
			pix_theme_cache_set( $cache_key, $base, null, 'slide_meta' );
		}
	}

	if ( empty( $base['images'] ) ) {
		return array();
	}

	$should_blur = function_exists( 'pix_should_blur_post' ) && pix_should_blur_post( $post_id );
	$defer_bm    = function_exists( 'pix_theme_can_defer_card_bookmarks' ) && pix_theme_can_defer_card_bookmarks();
	$bookmarked  = ( ! $defer_bm && function_exists( 'pix_is_post_bookmarked' ) && is_user_logged_in() )
		? pix_is_post_bookmarked( $post_id )
		: false;

	$image_count = count( $base['images'] );
	$slides      = array();

	foreach ( $base['images'] as $idx => $img ) {
		$slides[] = array(
			'postId'     => $post_id,
			'title'      => $base['title'],
			'permalink'  => $base['permalink'],
			'author'     => $base['author'],
			'date'       => $base['date'],
			'src'        => $img['src'],
			'fullUrl'    => $img['fullUrl'],
			'rating'     => $base['rating'],
			'origin'     => $base['origin'],
			'shouldBlur' => $should_blur,
			'isExplicit' => $base['isExplicit'],
			'blurLabel'  => $base['blurLabel'],
			'bookmarked' => $bookmarked,
			'dims'       => $img['dims'],
			'tags'       => $base['tags'],
			'imageIndex' => $idx + 1,
			'imageCount' => $image_count,
		);
	}

	return $slides;
}

/**
 * Serialize initial slideshow slides from the current main WP_Query without extra DB queries.
 *
 * @return array<int, array<string, mixed>>
 */
function pix_theme_get_initial_slideshow_slides(): array {
	global $wp_query;

	if ( ! $wp_query instanceof WP_Query || empty( $wp_query->posts ) ) {
		return array();
	}

	$slides = array();
	foreach ( $wp_query->posts as $post ) {
		if ( ! $post instanceof WP_Post ) {
			continue;
		}
		foreach ( pix_theme_collect_post_slideshow_items( $post ) as $item ) {
			$slides[] = $item;
		}
	}

	return $slides;
}

/**
 * Register theme REST endpoint for paginated slideshow loading matching active gallery filters.
 */
function pix_theme_register_slideshow_rest_route(): void {
	register_rest_route(
		'pix-gallery/v1',
		'/slideshow',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
			'callback'            => 'pix_theme_rest_get_slideshow_items',
			'args'                => array(
				'origin'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => static function ( $val ): string {
						return implode( ',', pix_theme_parse_filter_list( $val, true ) );
					},
				),
				'rating'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => static function ( $val ): string {
						return implode( ',', pix_theme_parse_filter_list( $val, true ) );
					},
				),
				'sort'     => array(
					'type'              => 'string',
					'default'           => 'newest',
					'sanitize_callback' => static function ( $val ): string {
						$key = sanitize_key( (string) $val );
						return in_array( $key, pix_theme_valid_sorts(), true ) ? $key : 'newest';
					},
				),
				'category' => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => static function ( $val ): string {
						return implode( ',', pix_theme_parse_filter_list( $val, false ) );
					},
				),
				'tag'      => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => static function ( $val ): string {
						return implode( ',', pix_theme_parse_filter_list( $val, false ) );
					},
				),
				'series'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => static function ( $val ): string {
						return implode( ',', pix_theme_parse_filter_list( $val, false ) );
					},
				),
				's'        => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'author'   => array(
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				),
				'year'     => array(
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				),
				'monthnum' => array(
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				),
				'day'      => array(
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				),
				'offset'   => array(
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => static function ( $val ): int {
						return max( 0, min( 2000, absint( $val ) ) );
					},
				),
				'per_page' => array(
					'type'              => 'integer',
					'default'           => 40,
					'sanitize_callback' => static function ( $val ): int {
						return max( 1, min( 50, absint( $val ) ?: 40 ) );
					},
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'pix_theme_register_slideshow_rest_route' );

/**
 * Handle GET /wp-json/pix-gallery/v1/slideshow with strict rating & filter enforcement.
 */
function pix_theme_rest_get_slideshow_items( WP_REST_Request $request ): WP_REST_Response {
	$offset   = (int) $request->get_param( 'offset' );
	$per_page = (int) $request->get_param( 'per_page' );

	$filters = array(
		'origin'   => pix_theme_parse_filter_list( $request->get_param( 'origin' ), true ),
		'rating'   => pix_theme_parse_filter_list( $request->get_param( 'rating' ), true ),
		'sort'     => (string) $request->get_param( 'sort' ),
		'category' => pix_theme_parse_filter_list( $request->get_param( 'category' ), false ),
		'tag'      => pix_theme_parse_filter_list( $request->get_param( 'tag' ), false ),
		'series'   => pix_theme_parse_filter_list( $request->get_param( 'series' ), false ),
		's'        => trim( (string) $request->get_param( 's' ) ),
		'author'   => (int) $request->get_param( 'author' ),
		'year'     => (int) $request->get_param( 'year' ),
		'monthnum' => (int) $request->get_param( 'monthnum' ),
		'day'      => (int) $request->get_param( 'day' ),
	);

	$t0        = microtime( true );
	$bucket    = function_exists( 'pix_theme_get_viewer_cache_bucket' ) ? pix_theme_get_viewer_cache_bucket() : 'default';
	$seed      = 'random' === $filters['sort'] ? pix_theme_get_random_seed() : 0;
	$batch_sig = (string) wp_json_encode( array( $filters, $offset, $per_page, $seed ) );
	$cache_key = 'slideshow_batch:' . $bucket . ':' . sha1( $batch_sig );
	$cache_hit = false;
	$payload   = null;

	if ( function_exists( 'pix_theme_cache_get' ) ) {
		$hit    = false;
		$cached = pix_theme_cache_get( $cache_key, $hit, 'slideshow' );
		if ( $hit && is_array( $cached ) ) {
			$payload   = $cached;
			$cache_hit = true;
		}
	}

	if ( null === $payload ) {
		$query_args = pix_theme_build_gallery_query_args( $filters, $per_page, 1, $offset );
		$q          = new WP_Query( $query_args );
		$slides     = array();
		$post_ids   = array();

		foreach ( $q->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$post_ids[] = (int) $post->ID;
			foreach ( pix_theme_collect_post_slideshow_items( $post ) as $item ) {
				$slides[] = $item;
			}
		}

		$total_posts    = (int) $q->found_posts;
		$returned_posts = count( $post_ids );
		$next_offset    = $offset + $returned_posts;

		$payload = array(
			'slides'        => $slides,
			'postIds'       => $post_ids,
			'totalPosts'    => $total_posts,
			'returnedPosts' => $returned_posts,
			'offset'        => $offset,
			'nextOffset'    => $next_offset,
			'hasMore'       => $returned_posts > 0 && $next_offset < $total_posts,
		);

		if ( function_exists( 'pix_theme_cache_set' ) ) {
			pix_theme_cache_set( $cache_key, $payload, null, 'slideshow' );
		}
	}

	if ( function_exists( 'pix_theme_record_cache_timing' ) ) {
		pix_theme_record_cache_timing( $cache_hit, ( microtime( true ) - $t0 ) * 1000 );
	}

	if ( function_exists( 'pix_theme_send_private_etag_rest_response' ) ) {
		$gen       = function_exists( 'pix_theme_get_cache_generation' ) ? pix_theme_get_cache_generation() : 1;
		$etag_seed = $gen . ':' . $bucket . ':ss:' . $batch_sig;
		return pix_theme_send_private_etag_rest_response( $request, $payload, $etag_seed, $cache_hit );
	}

	$response = new WP_REST_Response( $payload, 200 );
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
	$response->header( 'Vary', 'Cookie' );

	return $response;
}

/**
 * Determine whether the current user is allowed to view explicit (MA / MA-Scat) artworks.
 */
function pix_theme_user_can_view_explicit(): bool {
	$prefs = pix_theme_get_prefs();
	if ( 'disabled' === $prefs['ma_mode'] ) {
		return false;
	}

	foreach ( $prefs['allowed_ratings'] as $slug ) {
		$is_explicit = function_exists( 'pix_is_explicit_rating' )
			? pix_is_explicit_rating( $slug )
			: in_array( $slug, array( 'ma', 'ma-scat' ), true );
		if ( $is_explicit ) {
			return true;
		}
	}

	return false;
}

/**
 * Render the fullscreen slideshow dialog markup in the footer when enabled.
 */
function pix_theme_render_slideshow_modal(): void {
	if ( ! pix_theme_should_enable_slideshow() ) {
		return;
	}

	$show_bookmark = is_user_logged_in() && function_exists( 'pix_render_bookmark_button' );
	$can_trash     = function_exists( 'pix_theme_current_user_can_trash_artwork' ) && pix_theme_current_user_can_trash_artwork();
	?>
	<div class="pix-slideshow" id="pix-slideshow" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Artwork slideshow', 'pix-gallery' ); ?>" hidden>
		<div class="pix-ss-topbar" data-pix-ss-hud>
			<div class="pix-ss-meta-left">
				<a class="pix-ss-title" data-pix-ss-title href="#" target="_blank" rel="noopener noreferrer"></a>
				<div class="pix-ss-badges" data-pix-ss-badges></div>
				<span class="pix-ss-filter-chip" data-pix-ss-filter></span>
				<span class="pix-ss-counter" data-pix-ss-counter></span>
			</div>
			<div class="pix-ss-top-actions">
				<?php if ( $show_bookmark ) : ?>
					<button type="button" class="pix-ss-btn" data-pix-ss-bookmark aria-pressed="false" aria-label="<?php esc_attr_e( 'Bookmark artwork (B)', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Bookmark artwork (B)', 'pix-gallery' ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
						</svg>
					</button>
				<?php endif; ?>
				<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-ss-fit aria-pressed="false" title="<?php esc_attr_e( 'Toggle Fit / Fill (Z)', 'pix-gallery' ); ?>">
					<?php esc_html_e( 'Fit', 'pix-gallery' ); ?>
				</button>
				<a class="pix-ss-btn pix-ss-btn-text" data-pix-ss-fullres href="#" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'Open full resolution image', 'pix-gallery' ); ?>">
					<?php esc_html_e( 'Full Res', 'pix-gallery' ); ?>
				</a>
				<button type="button" class="pix-ss-btn" data-pix-ss-info-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Artwork info (I)', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Artwork info (I)', 'pix-gallery' ); ?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="10"></circle>
						<line x1="12" y1="16" x2="12" y2="12"></line>
						<line x1="12" y1="8" x2="12.01" y2="8"></line>
					</svg>
				</button>
				<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-ss-hud-toggle aria-pressed="false" title="<?php esc_attr_e( 'Hide HUD (H)', 'pix-gallery' ); ?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
						<path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
						<path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"></path>
						<line x1="1" y1="1" x2="23" y2="23"></line>
					</svg>
					<span class="pix-ss-hide-label"><?php esc_html_e( 'Hide HUD', 'pix-gallery' ); ?></span>
				</button>
				<button type="button" class="pix-ss-btn" data-pix-ss-fullscreen aria-pressed="false" aria-label="<?php esc_attr_e( 'Toggle fullscreen (F)', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Toggle fullscreen (F)', 'pix-gallery' ); ?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="15 3 21 3 21 9"></polyline>
						<polyline points="9 21 3 21 3 15"></polyline>
						<line x1="21" y1="3" x2="14" y2="10"></line>
						<line x1="3" y1="21" x2="10" y2="14"></line>
					</svg>
				</button>
				<?php if ( $can_trash ) : ?>
					<button type="button" class="pix-ss-btn pix-ss-btn-danger" data-pix-ss-trash aria-label="<?php esc_attr_e( 'Move artwork to Trash', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Move artwork to Trash (Delete)', 'pix-gallery' ); ?>">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<polyline points="3 6 5 6 21 6"></polyline>
							<path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
							<path d="M10 11v6"></path>
							<path d="M14 11v6"></path>
							<path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
						</svg>
					</button>
				<?php endif; ?>
				<button type="button" class="pix-ss-btn pix-ss-close" data-pix-ss-close aria-label="<?php esc_attr_e( 'Close slideshow (Esc)', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Close slideshow (Esc)', 'pix-gallery' ); ?>">&times;</button>
			</div>
		</div>

		<div class="pix-ss-stage" data-pix-ss-stage>
			<div class="pix-ss-frame" data-pix-ss-frame>
				<img class="pix-ss-img" data-pix-ss-img src="" alt="" />
				<div class="pix-ss-blur-veil" data-pix-ss-blur-veil hidden>
					<span class="pix-blur-pill" data-pix-ss-blur-label></span>
					<button type="button" class="pix-ss-unblur-btn" data-pix-ss-unblur-btn>
						<?php esc_html_e( 'Click or press U to reveal', 'pix-gallery' ); ?>
					</button>
				</div>
			</div>
			<div class="pix-ss-empty" data-pix-ss-empty hidden>
				<p><?php esc_html_e( 'All artworks in this view are MA+ and currently hidden.', 'pix-gallery' ); ?></p>
				<div class="pix-ss-empty-actions">
					<button type="button" class="pix-ss-unblur-btn" data-pix-ss-empty-ma-mode="blur">
						<?php esc_html_e( 'Blur MA+', 'pix-gallery' ); ?>
					</button>
					<button type="button" class="pix-ss-unblur-btn" data-pix-ss-empty-ma-mode="show">
						<?php esc_html_e( 'Show MA+', 'pix-gallery' ); ?>
					</button>
				</div>
			</div>
			<div class="pix-ss-loader" data-pix-ss-loader hidden aria-label="<?php esc_attr_e( 'Loading image', 'pix-gallery' ); ?>"></div>
			<button type="button" class="pix-ss-nav pix-ss-prev" data-pix-ss-prev aria-label="<?php esc_attr_e( 'Previous artwork', 'pix-gallery' ); ?>">&lsaquo;</button>
			<button type="button" class="pix-ss-nav pix-ss-next" data-pix-ss-next aria-label="<?php esc_attr_e( 'Next artwork', 'pix-gallery' ); ?>">&rsaquo;</button>
		</div>

		<aside class="pix-ss-info-panel" data-pix-ss-info-panel aria-label="<?php esc_attr_e( 'Artwork details', 'pix-gallery' ); ?>" hidden></aside>

		<div class="pix-ss-dock" data-pix-ss-hud>
			<div class="pix-ss-progress-track" aria-hidden="true">
				<div class="pix-ss-progress-bar" data-pix-ss-progress></div>
			</div>
			<div class="pix-ss-controls">
				<div class="pix-ss-ctrl-group">
					<button type="button" class="pix-ss-btn" data-pix-ss-prev aria-label="<?php esc_attr_e( 'Previous artwork', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Previous (←)', 'pix-gallery' ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
							<path d="M6 6h2v12H6zm3.5 6 8.5 6V6z"></path>
						</svg>
					</button>
					<button type="button" class="pix-ss-btn pix-ss-play-btn" data-pix-ss-play aria-label="<?php esc_attr_e( 'Pause slideshow (Space)', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Play / Pause (Space)', 'pix-gallery' ); ?>">
						<svg class="pix-ss-icon-pause" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
							<rect x="6" y="4" width="4" height="16" rx="1"></rect>
							<rect x="14" y="4" width="4" height="16" rx="1"></rect>
						</svg>
						<svg class="pix-ss-icon-play" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="display:none;">
							<path d="M8 5v14l11-7z"></path>
						</svg>
					</button>
					<button type="button" class="pix-ss-btn" data-pix-ss-next aria-label="<?php esc_attr_e( 'Next artwork', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Next (→)', 'pix-gallery' ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
							<path d="M16 6h2v12h-2zM6 18l8.5-6L6 6z"></path>
						</svg>
					</button>
				</div>

				<div class="pix-ss-ctrl-group">
					<label class="screen-reader-text" for="pix-ss-interval"><?php esc_html_e( 'Slide interval', 'pix-gallery' ); ?></label>
					<select id="pix-ss-interval" class="pix-ss-select" data-pix-ss-interval title="<?php esc_attr_e( 'Slide duration', 'pix-gallery' ); ?>">
						<option value="3">3s</option>
						<option value="5" selected>5s</option>
						<option value="8">8s</option>
						<option value="12">12s</option>
						<option value="20">20s</option>
					</select>
					<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-ss-shuffle aria-pressed="false" title="<?php esc_attr_e( 'Toggle shuffle (S)', 'pix-gallery' ); ?>">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<polyline points="16 3 21 3 21 8"></polyline>
							<line x1="4" y1="20" x2="21" y2="3"></line>
							<polyline points="21 16 21 21 16 21"></polyline>
							<line x1="15" y1="15" x2="21" y2="21"></line>
							<line x1="4" y1="4" x2="9" y2="9"></line>
						</svg>
						<span><?php esc_html_e( 'Shuffle', 'pix-gallery' ); ?></span>
					</button>
					<button type="button" class="pix-ss-btn pix-ss-btn-text is-active" data-pix-ss-loop aria-pressed="true" title="<?php esc_attr_e( 'Toggle loop (L)', 'pix-gallery' ); ?>">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<polyline points="17 1 21 5 17 9"></polyline>
							<path d="M3 11V9a4 4 0 0 1 4-4h14"></path>
							<polyline points="7 23 3 19 7 15"></polyline>
							<path d="M21 13v2a4 4 0 0 1-4 4H3"></path>
						</svg>
						<span><?php esc_html_e( 'Loop', 'pix-gallery' ); ?></span>
					</button>
					<div class="pix-ss-segmented" data-pix-ss-ma-segmented role="group" aria-label="<?php esc_attr_e( 'MA+ image display mode', 'pix-gallery' ); ?>" hidden>
						<span class="pix-ss-seg-label" aria-hidden="true"><?php esc_html_e( 'MA+', 'pix-gallery' ); ?></span>
						<button type="button" class="pix-ss-seg-opt" data-pix-ss-ma-mode="hide" aria-pressed="false" title="<?php esc_attr_e( 'Hide MA+ images in this slideshow (M)', 'pix-gallery' ); ?>">
							<?php esc_html_e( 'Hide', 'pix-gallery' ); ?>
						</button>
						<button type="button" class="pix-ss-seg-opt" data-pix-ss-ma-mode="blur" aria-pressed="false" title="<?php esc_attr_e( 'Blur MA+ images until revealed (M)', 'pix-gallery' ); ?>">
							<?php esc_html_e( 'Blur', 'pix-gallery' ); ?>
						</button>
						<button type="button" class="pix-ss-seg-opt" data-pix-ss-ma-mode="show" aria-pressed="false" title="<?php esc_attr_e( 'Show MA+ images unblurred (M)', 'pix-gallery' ); ?>">
							<?php esc_html_e( 'Show', 'pix-gallery' ); ?>
						</button>
					</div>
					<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-ss-reblur-btn hidden title="<?php esc_attr_e( 'Re-blur current slide (U)', 'pix-gallery' ); ?>">
						<?php esc_html_e( 'Re-blur', 'pix-gallery' ); ?>
					</button>
				</div>

				<div class="pix-ss-ctrl-group pix-ss-hints-group">
					<span class="pix-ss-hints"><?php esc_html_e( 'Space play · ←/→ nav · H hide HUD · F fullscreen · M MA+ · U reveal', 'pix-gallery' ); ?></span>
				</div>
			</div>
		</div>

		<?php if ( $can_trash ) : ?>
			<div class="pix-ss-confirm" data-pix-ss-confirm role="alertdialog" aria-modal="true" aria-labelledby="pix-ss-confirm-title" hidden>
				<div class="pix-ss-confirm-card">
					<h3 id="pix-ss-confirm-title"><?php esc_html_e( 'Move artwork to Trash?', 'pix-gallery' ); ?></h3>
					<p class="pix-ss-confirm-desc" data-pix-ss-confirm-desc></p>
					<div class="pix-ss-confirm-actions">
						<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-ss-confirm-cancel><?php esc_html_e( 'Cancel', 'pix-gallery' ); ?></button>
						<button type="button" class="pix-ss-btn pix-ss-btn-text pix-ss-btn-danger-solid" data-pix-ss-confirm-ok><?php esc_html_e( 'Move to Trash', 'pix-gallery' ); ?></button>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<div class="pix-ss-toast" data-pix-ss-toast role="status" aria-live="polite" hidden></div>
	</div>
	<?php
}
