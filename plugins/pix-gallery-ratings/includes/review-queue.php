<?php
/**
 * Artwork Review Queue & Approval Wizard: custom role, REST API, and [pix_review_queue] shortcode.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Backward-compatible wrapper delegating to pix_sync_roles_and_caps().
 */
function pix_sync_reviewer_role_and_caps(): void {
	if ( function_exists( 'pix_sync_roles_and_caps' ) ) {
		pix_sync_roles_and_caps();
	}
}

/**
 * Determine whether the current user is allowed to access the review queue and approve artworks.
 */
function pix_current_user_can_approve(): bool {
	return is_user_logged_in()
		&& ( current_user_can( 'pix_approve_artworks' ) || current_user_can( 'manage_options' ) )
		&& current_user_can( 'publish_posts' );
}

/**
 * Return the front-end Review Queue page URL, or empty string if none is configured/published.
 */
function pix_get_review_page_url(): string {
	$page_id = absint( get_option( 'pix_review_page_id', 0 ) );
	if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
		return (string) get_permalink( $page_id );
	}

	$page = get_page_by_path( 'review' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	return '';
}

/**
 * Check whether the current front-end request is rendering the Review Queue page.
 */
function pix_is_review_queue_page(): bool {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return false;
	}

	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return false;
	}

	$configured_id = absint( get_option( 'pix_review_page_id', 0 ) );
	if ( $configured_id > 0 && $post_id === $configured_id ) {
		return true;
	}

	$post = get_post( $post_id );
	return $post instanceof WP_Post && has_shortcode( $post->post_content, 'pix_review_queue' );
}

/**
 * Count posts currently awaiting review (post_status = pending).
 */
function pix_get_pending_review_count(): int {
	if ( function_exists( 'pix_cache_get' ) ) {
		$found  = false;
		$cached = pix_cache_get( 'pending_review_count', $found, 'post_meta' );
		if ( $found && is_int( $cached ) ) {
			return $cached;
		}
	}

	$counts  = wp_count_posts( 'post' );
	$pending = ( is_object( $counts ) && isset( $counts->pending ) ) ? (int) $counts->pending : 0;

	if ( function_exists( 'pix_cache_set' ) ) {
		pix_cache_set( 'pending_review_count', $pending, 300, 'post_meta' );
	}

	return $pending;
}

/**
 * Prevent caching on the Review Queue page.
 */
function pix_review_send_nocache_headers(): void {
	if ( pix_is_review_queue_page() ) {
		nocache_headers();
	}
}
add_action( 'template_redirect', 'pix_review_send_nocache_headers', 5 );

/**
 * Prevent search engines from indexing the Review Queue page.
 */
function pix_review_output_noindex(): void {
	if ( pix_is_review_queue_page() ) {
		echo "<meta name=\"robots\" content=\"noindex, nofollow\" />\n";
	}
}
add_action( 'wp_head', 'pix_review_output_noindex', 1 );

/**
 * Return available taxonomy choices for inline editing in the Review Queue.
 *
 * @return array{
 *     ratings: array<int, array{slug: string, label: string, name: string, color: string}>,
 *     origins: array<int, array{slug: string, label: string, name: string, color: string}>,
 *     categories: array<int, array{id: int, slug: string, name: string}>,
 *     series: array<int, array{id: int, slug: string, name: string}>
 * }
 */
function pix_get_review_taxonomy_options(): array {
	$ratings = array();
	foreach ( pix_get_rating_levels() as $slug => $meta ) {
		$ratings[] = array(
			'slug'        => $slug,
			'label'       => $meta['label'],
			'name'        => $meta['name'],
			'color'       => $meta['color'],
			'is_explicit' => pix_is_explicit_rating( $slug ),
		);
	}

	$origins = array();
	foreach ( pix_get_ai_origins() as $slug => $meta ) {
		$origins[] = array(
			'slug'  => $slug,
			'label' => $meta['label'],
			'name'  => $meta['name'],
			'color' => $meta['color'],
		);
	}

	$categories = array();
	$cat_terms  = get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
	if ( is_array( $cat_terms ) ) {
		foreach ( $cat_terms as $term ) {
			if ( ! $term instanceof WP_Term || 'uncategorized' === $term->slug ) {
				continue;
			}
			$categories[] = array(
				'id'   => (int) $term->term_id,
				'slug' => $term->slug,
				'name' => $term->name,
			);
		}
	}

	$series = array();
	if ( taxonomy_exists( 'pix_series' ) ) {
		$series_terms = get_terms(
			array(
				'taxonomy'   => 'pix_series',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_array( $series_terms ) ) {
			foreach ( $series_terms as $term ) {
				if ( ! $term instanceof WP_Term ) {
					continue;
				}
				$series[] = array(
					'id'   => (int) $term->term_id,
					'slug' => $term->slug,
					'name' => $term->name,
				);
			}
		}
	}

	return array(
		'ratings'    => $ratings,
		'origins'    => $origins,
		'categories' => $categories,
		'series'     => $series,
	);
}

/**
 * Retrieve featured image pixel dimensions and simplified aspect ratio for review display.
 *
 * @return array{width: int, height: int, ratio: string}|null
 */
function pix_extract_review_dimensions( int $post_id ): ?array {
	$thumb_id = get_post_thumbnail_id( $post_id );
	if ( $thumb_id <= 0 ) {
		return null;
	}

	$meta = wp_get_attachment_metadata( $thumb_id );
	if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		return null;
	}

	$w = (int) $meta['width'];
	$h = (int) $meta['height'];
	if ( $w <= 0 || $h <= 0 ) {
		return null;
	}

	$a = $w;
	$b = $h;
	while ( 0 !== $b ) {
		$t = $a % $b;
		$a = $b;
		$b = $t;
	}
	$gcd = max( 1, $a );
	$rw  = intdiv( $w, $gcd );
	$rh  = intdiv( $h, $gcd );

	$ratio = ( $rw <= 24 && $rh <= 24 ) ? ( $rw . ':' . $rh ) : ( number_format( $w / $h, 2 ) . ':1' );

	return array(
		'width'  => $w,
		'height' => $h,
		'ratio'  => $ratio,
	);
}

/**
 * Extract additional images inside post_content (for multi-image sets), excluding the featured image.
 *
 * @return array<int, array{url: string, alt: string}>
 */
function pix_extract_review_extra_images( WP_Post $post, string $featured_url ): array {
	if ( '' === trim( $post->post_content ) ) {
		return array();
	}

	$images = array();
	$seen   = array();
	if ( '' !== $featured_url ) {
		$seen[ $featured_url ] = true;
	}

	if ( preg_match_all( '/<img\b[^>]*>/i', $post->post_content, $matches ) ) {
		foreach ( $matches[0] as $img_tag ) {
			if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $img_tag, $src_match ) ) {
				continue;
			}
			$url = esc_url_raw( html_entity_decode( $src_match[2], ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}
			$alt = '';
			if ( preg_match( '/\balt\s*=\s*(["\'])(.*?)\1/i', $img_tag, $alt_match ) ) {
				$alt = trim( html_entity_decode( $alt_match[2], ENT_QUOTES, 'UTF-8' ) );
			}
			$seen[ $url ] = true;
			$images[]     = array(
				'url' => $url,
				'alt' => $alt,
			);
			if ( count( $images ) >= 20 ) {
				break;
			}
		}
	}

	return $images;
}

/**
 * Serialize a pending artwork post for the Review Queue UI.
 *
 * @return array<string, mixed>
 */
function pix_serialize_review_item( WP_Post $post ): array {
	$post_id      = (int) $post->ID;
	$full_url     = (string) get_the_post_thumbnail_url( $post_id, 'full' );
	$stage_url    = (string) ( get_the_post_thumbnail_url( $post_id, 'pix-stage' ) ?: $full_url );
	$thumb_url    = (string) (
		get_the_post_thumbnail_url( $post_id, 'pix-card' )
		?: get_the_post_thumbnail_url( $post_id, 'medium_large' )
		?: get_the_post_thumbnail_url( $post_id, 'medium' )
		?: $full_url
	);
	$extra_images = pix_extract_review_extra_images( $post, $full_url );

	$raw_excerpt = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
	$caption     = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $raw_excerpt ) ) ) );
	if ( strlen( $caption ) > 400 ) {
		$caption = rtrim( substr( $caption, 0, 397 ) ) . '…';
	}

	$categories = array();
	foreach ( get_the_category( $post_id ) as $cat ) {
		if ( ! $cat instanceof WP_Term || 'uncategorized' === $cat->slug ) {
			continue;
		}
		$categories[] = array(
			'id'   => (int) $cat->term_id,
			'slug' => $cat->slug,
			'name' => $cat->name,
		);
	}

	$tags      = array();
	$tag_terms = get_the_tags( $post_id );
	if ( is_array( $tag_terms ) ) {
		foreach ( $tag_terms as $tag ) {
			if ( $tag instanceof WP_Term ) {
				$tags[] = $tag->name;
			}
		}
	}

	$series       = array();
	$series_terms = taxonomy_exists( 'pix_series' ) ? get_the_terms( $post_id, 'pix_series' ) : array();
	if ( is_array( $series_terms ) ) {
		foreach ( $series_terms as $term ) {
			if ( $term instanceof WP_Term ) {
				$series[] = $term->name;
			}
		}
	}

	$author_id   = (int) $post->post_author;
	$author_name = (string) get_the_author_meta( 'display_name', $author_id );
	$raw_title   = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );

	return array(
		'id'             => $post_id,
		'title'          => $raw_title,
		'caption'        => $caption,
		'status'         => $post->post_status,
		'date_iso'       => (string) get_post_time( 'c', true, $post ),
		'date_formatted' => (string) get_the_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $post ),
		'author_name'    => $author_name,
		'author_avatar'  => (string) get_avatar_url( $author_id, array( 'size' => 64 ) ),
		'edit_url'       => (string) get_edit_post_link( $post_id, 'raw' ),
		'preview_url'    => (string) get_preview_post_link( $post ),
		'thumb_url'      => $thumb_url,
		'stage_url'      => $stage_url,
		'full_url'       => $full_url,
		'dimensions'     => pix_extract_review_dimensions( $post_id ),
		'extra_images'   => $extra_images,
		'rating'         => pix_get_post_rating( $post_id ),
		'origin'         => pix_get_post_ai_origin( $post_id ),
		'categories'     => $categories,
		'tags'           => $tags,
		'series'         => $series,
		'gen_meta'       => pix_get_generation_meta( $post_id, true ),
	);
}

/**
 * Query pending review items with optional rating, origin, and sort filters.
 *
 * Intentionally skips pix_apply_rating_filter so reviewers can see all pending R and MA items.
 *
 * @param array<string, mixed> $params Filter arguments.
 * @return array<string, mixed>
 */
function pix_query_review_queue( array $params = array() ): array {
	$rating   = isset( $params['rating'] ) ? sanitize_key( (string) $params['rating'] ) : 'all';
	$origin   = isset( $params['origin'] ) ? sanitize_key( (string) $params['origin'] ) : 'all';
	$order    = ( isset( $params['order'] ) && 'desc' === strtolower( (string) $params['order'] ) ) ? 'DESC' : 'ASC';
	$per_page = isset( $params['per_page'] ) ? max( 1, min( 100, absint( $params['per_page'] ) ) ) : 50;
	$page     = isset( $params['page'] ) ? max( 1, absint( $params['page'] ) ) : 1;

	$tax_query = array();
	$levels    = pix_get_rating_levels();
	$origins   = pix_get_ai_origins();

	if ( 'all' !== $rating && isset( $levels[ $rating ] ) ) {
		$tax_query[] = array(
			'taxonomy' => 'age_rating',
			'field'    => 'slug',
			'terms'    => array( $rating ),
		);
	}
	if ( 'all' !== $origin && isset( $origins[ $origin ] ) ) {
		$tax_query[] = array(
			'taxonomy' => 'ai_origin',
			'field'    => 'slug',
			'terms'    => array( $origin ),
		);
	}

	$query_args = array(
		'post_type'           => 'post',
		'post_status'         => 'pending',
		'orderby'             => 'date',
		'order'               => $order,
		'posts_per_page'      => $per_page,
		'paged'               => $page,
		'ignore_sticky_posts' => true,
	);
	if ( ! empty( $tax_query ) ) {
		$tax_query['relation']   = 'AND';
		$query_args['tax_query'] = $tax_query;
	}

	$query = new WP_Query( $query_args );
	$items = array();
	foreach ( $query->posts as $post ) {
		if ( $post instanceof WP_Post ) {
			$items[] = pix_serialize_review_item( $post );
		}
	}

	return array(
		'items'         => $items,
		'total'         => (int) $query->found_posts,
		'total_pages'   => max( 1, (int) $query->max_num_pages ),
		'page'          => $page,
		'pending_total' => pix_get_pending_review_count(),
		'taxonomies'    => pix_get_review_taxonomy_options(),
	);
}

/**
 * Apply quick inline edits to a pending (or optionally published) artwork post without modifying post_content.
 *
 * @param int                  $post_id           Post ID.
 * @param array<string, mixed> $edits             Edit payload.
 * @param bool                 $allow_non_pending Whether to allow editing non-pending posts (e.g., Bulk Edit AI reclassify).
 * @return true|WP_Error
 */
function pix_apply_review_edits( int $post_id, array $edits, bool $allow_non_pending = false ) {
	$post = get_post( $post_id );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return new WP_Error(
			'pix_invalid_post',
			__( 'Artwork not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	if ( ! $allow_non_pending && 'pending' !== $post->post_status ) {
		return new WP_Error(
			'pix_not_pending',
			__( 'Only pending review artworks can be edited here.', 'pix-gallery-ratings' ),
			array( 'status' => 409 )
		);
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error(
			'pix_forbidden',
			__( 'You do not have permission to edit this artwork.', 'pix-gallery-ratings' ),
			array( 'status' => 403 )
		);
	}

	if ( array_key_exists( 'title', $edits ) ) {
		$new_title = sanitize_text_field( (string) $edits['title'] );
		if ( '' !== $new_title ) {
			$updated = wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => $new_title,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
	}

	if ( array_key_exists( 'age_rating', $edits ) ) {
		$rating_slug = sanitize_key( (string) $edits['age_rating'] );
		$levels      = pix_get_rating_levels();
		if ( isset( $levels[ $rating_slug ] ) ) {
			wp_set_object_terms( $post_id, array( $rating_slug ), 'age_rating', false );
		}
	}

	if ( array_key_exists( 'ai_origin', $edits ) ) {
		$origin_slug = sanitize_key( (string) $edits['ai_origin'] );
		$origins     = pix_get_ai_origins();
		if ( '' === $origin_slug ) {
			wp_set_object_terms( $post_id, array(), 'ai_origin', false );
		} elseif ( isset( $origins[ $origin_slug ] ) ) {
			wp_set_object_terms( $post_id, array( $origin_slug ), 'ai_origin', false );
		}
	}

	if ( array_key_exists( 'categories', $edits ) && is_array( $edits['categories'] ) ) {
		$cat_ids = array_values( array_unique( array_filter( array_map( 'absint', $edits['categories'] ) ) ) );
		if ( empty( $cat_ids ) ) {
			$default_cat = absint( get_option( 'default_category', 1 ) );
			$cat_ids     = ( $default_cat > 0 ) ? array( $default_cat ) : array();
		}
		wp_set_post_categories( $post_id, $cat_ids, false );
	}

	if ( array_key_exists( 'tags', $edits ) ) {
		$raw_tags  = is_array( $edits['tags'] ) ? $edits['tags'] : explode( ',', (string) $edits['tags'] );
		$tag_names = array();
		foreach ( $raw_tags as $raw_tag ) {
			$clean = ltrim( trim( sanitize_text_field( (string) $raw_tag ) ), '#' );
			if ( '' !== $clean ) {
				$tag_names[] = $clean;
			}
		}
		wp_set_post_tags( $post_id, array_values( array_unique( $tag_names ) ), false );
	}

	if ( array_key_exists( 'series', $edits ) && taxonomy_exists( 'pix_series' ) ) {
		$raw_series   = is_array( $edits['series'] ) ? $edits['series'] : explode( ',', (string) $edits['series'] );
		$series_names = array();
		foreach ( $raw_series as $raw_s ) {
			$clean = trim( sanitize_text_field( (string) $raw_s ) );
			if ( '' !== $clean ) {
				$series_names[] = $clean;
			}
		}
		wp_set_object_terms( $post_id, array_values( array_unique( $series_names ) ), 'pix_series', false );
	}

	if ( array_key_exists( 'show_prompt', $edits ) ) {
		update_post_meta( $post_id, 'pix_gen_show_prompt', rest_sanitize_boolean( $edits['show_prompt'] ) );
	}

	return true;
}

/**
 * Register Review Queue REST endpoints under pix/v1/review/*.
 */
function pix_register_review_rest_routes(): void {
	register_rest_route(
		'pix/v1',
		'/review/queue',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => 'pix_current_user_can_approve',
			'args'                => array(
				'rating'   => array(
					'type'              => 'string',
					'default'           => 'all',
					'sanitize_callback' => 'sanitize_key',
				),
				'origin'   => array(
					'type'              => 'string',
					'default'           => 'all',
					'sanitize_callback' => 'sanitize_key',
				),
				'order'    => array(
					'type'              => 'string',
					'default'           => 'asc',
					'sanitize_callback' => 'sanitize_key',
				),
				'per_page' => array(
					'type'              => 'integer',
					'default'           => 50,
					'sanitize_callback' => 'absint',
				),
				'page'     => array(
					'type'              => 'integer',
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
			),
			'callback'            => static function ( WP_REST_Request $request ) {
				return rest_ensure_response(
					pix_query_review_queue(
						array(
							'rating'   => $request->get_param( 'rating' ),
							'origin'   => $request->get_param( 'origin' ),
							'order'    => $request->get_param( 'order' ),
							'per_page' => $request->get_param( 'per_page' ),
							'page'     => $request->get_param( 'page' ),
						)
					)
				);
			},
		)
	);

	register_rest_route(
		'pix/v1',
		'/review/update',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => 'pix_current_user_can_approve',
			'args'                => array(
				'post_id' => array(
					'required'          => true,
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
					'validate_callback' => static function ( $val ): bool {
						return absint( $val ) > 0;
					},
				),
				'edits'   => array(
					'required' => true,
					'type'     => 'object',
				),
			),
			'callback'            => 'pix_rest_review_update',
		)
	);

	register_rest_route(
		'pix/v1',
		'/review/bulk-update',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => 'pix_current_user_can_approve',
			'args'                => array(
				'post_ids'        => array(
					'required'          => true,
					'type'              => 'array',
					'validate_callback' => static function ( $val ): bool {
						return is_array( $val ) && count( $val ) >= 1 && count( $val ) <= 50;
					},
				),
				'rating'          => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_key',
				),
				'origin'          => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => static function ( $val ): string {
						$raw = trim( (string) $val );
						return '__clear__' === $raw ? '__clear__' : sanitize_key( $raw );
					},
				),
				'categories_mode' => array(
					'type'              => 'string',
					'default'           => 'keep',
					'sanitize_callback' => static function ( $val ): string {
						$key = sanitize_key( (string) $val );
						return in_array( $key, array( 'keep', 'add', 'replace' ), true ) ? $key : 'keep';
					},
				),
				'categories'      => array(
					'type'    => 'array',
					'default' => array(),
				),
				'tags_add'        => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'tags_remove'     => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'series_mode'     => array(
					'type'              => 'string',
					'default'           => 'keep',
					'sanitize_callback' => static function ( $val ): string {
						$key = sanitize_key( (string) $val );
						return in_array( $key, array( 'keep', 'set', 'clear' ), true ) ? $key : 'keep';
					},
				),
				'series'          => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'show_prompt'     => array(
					'type'              => 'string',
					'default'           => 'keep',
					'sanitize_callback' => static function ( $val ): string {
						$key = sanitize_key( (string) $val );
						return in_array( $key, array( 'keep', 'show', 'hide' ), true ) ? $key : 'keep';
					},
				),
			),
			'callback'            => 'pix_rest_review_bulk_update',
		)
	);

	register_rest_route(
		'pix/v1',
		'/review/approve',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => 'pix_current_user_can_approve',
			'args'                => array(
				'post_ids' => array(
					'required'          => true,
					'type'              => 'array',
					'validate_callback' => static function ( $val ): bool {
						return is_array( $val ) && count( $val ) >= 1 && count( $val ) <= 50;
					},
				),
				'edits'    => array(
					'required' => false,
					'type'     => 'object',
				),
			),
			'callback'            => 'pix_rest_review_approve',
		)
	);

	register_rest_route(
		'pix/v1',
		'/review/trash',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => 'pix_current_user_can_approve',
			'args'                => array(
				'post_ids' => array(
					'required'          => true,
					'type'              => 'array',
					'validate_callback' => static function ( $val ): bool {
						return is_array( $val ) && count( $val ) >= 1 && count( $val ) <= 50;
					},
				),
			),
			'callback'            => 'pix_rest_review_trash',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_review_rest_routes' );

/**
 * REST handler: POST /pix/v1/review/update.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_review_update( WP_REST_Request $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	$edits   = $request->get_param( 'edits' );
	if ( ! is_array( $edits ) ) {
		$edits = array();
	}

	$result = pix_apply_review_edits( $post_id, $edits );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$post = get_post( $post_id );
	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event(
			'artwork_edited',
			'post',
			$post_id,
			$post instanceof WP_Post ? wp_strip_all_tags( get_the_title( $post ) ) : '',
			array( 'source' => 'review_queue' )
		);
	}
	return rest_ensure_response(
		array(
			'item'            => $post instanceof WP_Post ? pix_serialize_review_item( $post ) : null,
			'taxonomies'      => pix_get_review_taxonomy_options(),
			'remaining_count' => pix_get_pending_review_count(),
		)
	);
}

/**
 * REST handler: POST /pix/v1/review/bulk-update.
 *
 * Applies batch metadata edits (rating, AI origin, categories, tags, series, prompt visibility)
 * to selected pending artworks without modifying post_content or publishing them.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_review_bulk_update( WP_REST_Request $request ) {
	$raw_ids  = (array) $request->get_param( 'post_ids' );
	$post_ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) ), 0, 50 );
	if ( empty( $post_ids ) ) {
		return new WP_Error(
			'pix_no_posts',
			__( 'Select at least one pending artwork to update.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$rating          = sanitize_key( (string) $request->get_param( 'rating' ) );
	$origin_raw      = trim( (string) $request->get_param( 'origin' ) );
	$origin          = '__clear__' === $origin_raw ? '__clear__' : sanitize_key( $origin_raw );
	$categories_mode = sanitize_key( (string) $request->get_param( 'categories_mode' ) );
	if ( ! in_array( $categories_mode, array( 'keep', 'add', 'replace' ), true ) ) {
		$categories_mode = 'keep';
	}
	$raw_cats        = $request->get_param( 'categories' );
	$cat_ids_input   = is_array( $raw_cats ) ? array_values( array_unique( array_filter( array_map( 'absint', $raw_cats ) ) ) ) : array();
	$tags_add_raw    = (string) $request->get_param( 'tags_add' );
	$tags_remove_raw = (string) $request->get_param( 'tags_remove' );
	$series_mode     = sanitize_key( (string) $request->get_param( 'series_mode' ) );
	if ( ! in_array( $series_mode, array( 'keep', 'set', 'clear' ), true ) ) {
		$series_mode = 'keep';
	}
	$series_raw  = (string) $request->get_param( 'series' );
	$show_prompt = sanitize_key( (string) $request->get_param( 'show_prompt' ) );
	if ( ! in_array( $show_prompt, array( 'keep', 'show', 'hide' ), true ) ) {
		$show_prompt = 'keep';
	}

	$parse_list = static function ( string $input ): array {
		$out  = array();
		$seen = array();
		foreach ( explode( ',', $input ) as $raw ) {
			$clean = ltrim( trim( sanitize_text_field( $raw ) ), '#' );
			$key   = strtolower( $clean );
			if ( '' !== $clean && ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				$out[]        = $clean;
			}
		}
		return $out;
	};

	$tags_add    = $parse_list( $tags_add_raw );
	$tags_remove = $parse_list( $tags_remove_raw );
	$series_list = $parse_list( $series_raw );

	$levels = pix_get_rating_levels();
	if ( '' !== $rating && ! isset( $levels[ $rating ] ) ) {
		return new WP_Error(
			'pix_invalid_rating',
			__( 'Selected age rating is invalid.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$origins = pix_get_ai_origins();
	if ( '' !== $origin && '__clear__' !== $origin && ! isset( $origins[ $origin ] ) ) {
		return new WP_Error(
			'pix_invalid_origin',
			__( 'Selected AI origin is invalid.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$has_cat_change = ( 'replace' === $categories_mode ) || ( 'add' === $categories_mode && ! empty( $cat_ids_input ) );
	$has_ser_change = ( 'clear' === $series_mode ) || ( 'set' === $series_mode && ! empty( $series_list ) );
	$has_any_change = '' !== $rating
		|| '' !== $origin
		|| $has_cat_change
		|| ! empty( $tags_add )
		|| ! empty( $tags_remove )
		|| $has_ser_change
		|| 'keep' !== $show_prompt;

	if ( ! $has_any_change ) {
		return new WP_Error(
			'pix_no_changes',
			__( 'Choose at least one field to update.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$remove_lookup = array();
	foreach ( $tags_remove as $rt ) {
		$remove_lookup[ strtolower( $rt ) ] = true;
	}

	$updated = array();
	$failed  = array();

	foreach ( $post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Artwork not found.', 'pix-gallery-ratings' ),
			);
			continue;
		}
		if ( 'pending' !== $post->post_status ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Only pending review artworks can be bulk-edited here.', 'pix-gallery-ratings' ),
			);
			continue;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'You do not have permission to edit this artwork.', 'pix-gallery-ratings' ),
			);
			continue;
		}

		$changed_fields = array();

		if ( '' !== $rating ) {
			wp_set_object_terms( $post_id, array( $rating ), 'age_rating', false );
			$changed_fields[] = 'age_rating';
		}

		if ( '__clear__' === $origin ) {
			wp_set_object_terms( $post_id, array(), 'ai_origin', false );
			$changed_fields[] = 'ai_origin';
		} elseif ( '' !== $origin ) {
			wp_set_object_terms( $post_id, array( $origin ), 'ai_origin', false );
			$changed_fields[] = 'ai_origin';
		}

		if ( 'add' === $categories_mode && ! empty( $cat_ids_input ) ) {
			$existing_cats = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );
			$merged_cats   = array_values( array_unique( array_merge( array_map( 'absint', is_array( $existing_cats ) ? $existing_cats : array() ), $cat_ids_input ) ) );
			wp_set_post_categories( $post_id, $merged_cats, false );
			$changed_fields[] = 'categories';
		} elseif ( 'replace' === $categories_mode ) {
			$next_cats = $cat_ids_input;
			if ( empty( $next_cats ) ) {
				$default_cat = absint( get_option( 'default_category', 1 ) );
				$next_cats   = $default_cat > 0 ? array( $default_cat ) : array();
			}
			wp_set_post_categories( $post_id, $next_cats, false );
			$changed_fields[] = 'categories';
		}

		if ( ! empty( $tags_add ) || ! empty( $tags_remove ) ) {
			$existing_tags = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );
			$next_tags     = array();
			$seen_tags     = array();
			if ( is_array( $existing_tags ) ) {
				foreach ( $existing_tags as $et ) {
					$key = strtolower( trim( (string) $et ) );
					if ( '' === $key || isset( $remove_lookup[ $key ] ) || isset( $seen_tags[ $key ] ) ) {
						continue;
					}
					$seen_tags[ $key ] = true;
					$next_tags[]       = (string) $et;
				}
			}
			foreach ( $tags_add as $at ) {
				$key = strtolower( $at );
				if ( ! isset( $seen_tags[ $key ] ) ) {
					$seen_tags[ $key ] = true;
					$next_tags[]       = $at;
				}
			}
			wp_set_post_tags( $post_id, $next_tags, false );
			$changed_fields[] = 'tags';
		}

		if ( taxonomy_exists( 'pix_series' ) ) {
			if ( 'clear' === $series_mode ) {
				wp_set_object_terms( $post_id, array(), 'pix_series', false );
				$changed_fields[] = 'series';
			} elseif ( 'set' === $series_mode && ! empty( $series_list ) ) {
				wp_set_object_terms( $post_id, $series_list, 'pix_series', false );
				$changed_fields[] = 'series';
			}
		}

		if ( 'show' === $show_prompt ) {
			update_post_meta( $post_id, 'pix_gen_show_prompt', true );
			$changed_fields[] = 'show_prompt';
		} elseif ( 'hide' === $show_prompt ) {
			update_post_meta( $post_id, 'pix_gen_show_prompt', false );
			$changed_fields[] = 'show_prompt';
		}

		if ( function_exists( 'pix_log_audit_event' ) ) {
			pix_log_audit_event(
				'artwork_edited',
				'post',
				$post_id,
				wp_strip_all_tags( get_the_title( $post ) ),
				array(
					'source' => 'review_bulk_edit',
					'fields' => $changed_fields,
				)
			);
		}

		$refreshed = get_post( $post_id );
		if ( $refreshed instanceof WP_Post ) {
			$updated[] = pix_serialize_review_item( $refreshed );
		}
	}

	return rest_ensure_response(
		array(
			'updated'         => $updated,
			'failed'          => $failed,
			'taxonomies'      => pix_get_review_taxonomy_options(),
			'remaining_count' => pix_get_pending_review_count(),
		)
	);
}

/**
 * REST handler: POST /pix/v1/review/approve.
 *
 * @return WP_REST_Response
 */
function pix_rest_review_approve( WP_REST_Request $request ) {
	$raw_ids  = (array) $request->get_param( 'post_ids' );
	$post_ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) ), 0, 50 );
	$edits    = $request->get_param( 'edits' );
	if ( ! is_array( $edits ) ) {
		$edits = array();
	}

	$approved   = array();
	$failed     = array();
	$approver   = get_current_user_id();
	$approved_t = gmdate( 'c' );
	$now        = current_time( 'mysql' );
	$now_gmt    = current_time( 'mysql', true );
	$is_single  = 1 === count( $post_ids );

	foreach ( $post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Artwork not found.', 'pix-gallery-ratings' ),
			);
			continue;
		}
		if ( 'pending' !== $post->post_status ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Artwork is not pending review.', 'pix-gallery-ratings' ),
			);
			continue;
		}
		if ( ! current_user_can( 'publish_posts' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'You do not have permission to publish this artwork.', 'pix-gallery-ratings' ),
			);
			continue;
		}

		$item_edits = null;
		if ( isset( $edits[ (string) $post_id ] ) && is_array( $edits[ (string) $post_id ] ) ) {
			$item_edits = $edits[ (string) $post_id ];
		} elseif ( isset( $edits[ $post_id ] ) && is_array( $edits[ $post_id ] ) ) {
			$item_edits = $edits[ $post_id ];
		} elseif ( $is_single && ! empty( $edits ) ) {
			$item_edits = $edits;
		}

		if ( is_array( $item_edits ) && ! empty( $item_edits ) ) {
			$edit_res = pix_apply_review_edits( $post_id, $item_edits );
			if ( is_wp_error( $edit_res ) ) {
				$failed[] = array(
					'id'     => $post_id,
					'reason' => $edit_res->get_error_message(),
				);
				continue;
			}
		}

		$pub = wp_update_post(
			array(
				'ID'            => $post_id,
				'post_status'   => 'publish',
				'post_date'     => $now,
				'post_date_gmt' => $now_gmt,
				'edit_date'     => true,
			),
			true
		);

		if ( is_wp_error( $pub ) ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => $pub->get_error_message(),
			);
			continue;
		}

		update_post_meta( $post_id, '_pix_approved_by', $approver );
		update_post_meta( $post_id, '_pix_approved_at', $approved_t );

		$published_post = get_post( $post_id );
		$pub_title      = $published_post instanceof WP_Post ? html_entity_decode( wp_strip_all_tags( get_the_title( $published_post ) ), ENT_QUOTES, 'UTF-8' ) : '';
		if ( function_exists( 'pix_log_audit_event' ) ) {
			pix_log_audit_event( 'artwork_approved', 'post', $post_id, $pub_title );
		}
		$approved[]     = array(
			'id'    => $post_id,
			'title' => $pub_title,
			'url'   => (string) get_permalink( $post_id ),
		);
	}

	return rest_ensure_response(
		array(
			'approved'        => $approved,
			'failed'          => $failed,
			'remaining_count' => pix_get_pending_review_count(),
		)
	);
}

/**
 * REST handler: POST /pix/v1/review/trash.
 *
 * @return WP_REST_Response
 */
function pix_rest_review_trash( WP_REST_Request $request ) {
	$raw_ids  = (array) $request->get_param( 'post_ids' );
	$post_ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) ), 0, 50 );

	$trashed = array();
	$failed  = array();

	foreach ( $post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Artwork not found.', 'pix-gallery-ratings' ),
			);
			continue;
		}
		if ( 'pending' !== $post->post_status ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Only pending review artworks can be trashed here.', 'pix-gallery-ratings' ),
			);
			continue;
		}
		if ( ! current_user_can( 'delete_post', $post_id ) ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'You do not have permission to trash this artwork.', 'pix-gallery-ratings' ),
			);
			continue;
		}

		$deleted = wp_trash_post( $post_id );
		if ( false === $deleted || null === $deleted ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Could not move artwork to Trash.', 'pix-gallery-ratings' ),
			);
			continue;
		}

		if ( function_exists( 'pix_log_audit_event' ) ) {
			pix_log_audit_event( 'artwork_trashed', 'post', $post_id, wp_strip_all_tags( get_the_title( $post ) ), array( 'source' => 'review_queue' ) );
		}
		$trashed[] = $post_id;
	}

	return rest_ensure_response(
		array(
			'trashed'         => $trashed,
			'failed'          => $failed,
			'remaining_count' => pix_get_pending_review_count(),
		)
	);
}

/**
 * Shortcode [pix_review_queue] rendering the front-end Artwork Review & Approval Wizard.
 */
function pix_render_review_queue_shortcode(): string {
	if ( ! is_user_logged_in() ) {
		$current_url = is_singular() ? get_permalink() : ( pix_get_review_page_url() ?: home_url( '/' ) );
		$login_url   = wp_login_url( $current_url );

		ob_start();
		?>
		<div class="pix-prefs-card pix-prefs-guest">
			<div class="pix-prefs-header">
				<span class="pix-prefs-eyebrow"><?php esc_html_e( 'Review Queue', 'pix-gallery-ratings' ); ?></span>
				<h2><?php esc_html_e( 'Sign in to review pending artworks', 'pix-gallery-ratings' ); ?></h2>
				<p><?php esc_html_e( 'Review queued images, tags, age ratings, and AI generation details before publishing them to the gallery.', 'pix-gallery-ratings' ); ?></p>
			</div>
			<div class="pix-prefs-actions">
				<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( $login_url ); ?>">
					<?php esc_html_e( 'Sign In', 'pix-gallery-ratings' ); ?>
				</a>
				<a class="pix-btn pix-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php esc_html_e( 'Back to Gallery', 'pix-gallery-ratings' ); ?>
				</a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	if ( ! pix_current_user_can_approve() ) {
		ob_start();
		?>
		<div class="pix-restricted-card">
			<span class="pix-prefs-eyebrow"><?php esc_html_e( 'Access Restricted', 'pix-gallery-ratings' ); ?></span>
			<h2><?php esc_html_e( 'Artwork Reviewer access required', 'pix-gallery-ratings' ); ?></h2>
			<p><?php esc_html_e( 'Your account does not have permission to review or approve pending artworks. Ask an administrator to assign the Artwork Reviewer role.', 'pix-gallery-ratings' ); ?></p>
			<div class="pix-prefs-actions">
				<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php esc_html_e( 'Back to Gallery', 'pix-gallery-ratings' ); ?>
				</a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	ob_start();
	?>
	<div class="pix-review-app" data-pix-review-app="1">
		<div class="pix-review-loading">
			<?php esc_html_e( 'Loading review queue…', 'pix-gallery-ratings' ); ?>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'pix_review_queue', 'pix_render_review_queue_shortcode' );

/**
 * Register native wp-admin submenu: Pix Gallery -> Review Queue (priority 17).
 */
function pix_register_review_admin_menu(): void {
	if ( empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) || ! pix_current_user_can_approve() ) {
		return;
	}
	$cap   = current_user_can( 'manage_options' ) ? 'manage_options' : 'pix_approve_artworks';
	$label = __( 'Review Queue', 'pix-gallery-ratings' );
	if ( function_exists( 'pix_get_pending_review_count' ) ) {
		$pending = pix_get_pending_review_count();
		if ( $pending > 0 ) {
			$label .= ' <span class="awaiting-mod count-' . $pending . '"><span class="pending-count">' . number_format_i18n( $pending ) . '</span></span>';
		}
	}
	add_submenu_page(
		'pix-gallery',
		__( 'Review Queue', 'pix-gallery-ratings' ),
		$label,
		$cap,
		'pix-gallery-review',
		'pix_render_review_admin_page'
	);
}
add_action( 'admin_menu', 'pix_register_review_admin_menu', 17 );

/**
 * Render the native wp-admin Review Queue page using the unified admin chrome.
 */
function pix_render_review_admin_page(): void {
	if ( ! pix_current_user_can_approve() ) {
		wp_die( esc_html__( 'You do not have permission to review or approve pending artworks.', 'pix-gallery-ratings' ), 403 );
	}
	$front_url  = pix_get_review_page_url();
	$can_upload = function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload();
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1><?php esc_html_e( 'Review Queue', 'pix-gallery-ratings' ); ?></h1>
				<p class="description"><?php esc_html_e( 'Inspect pending submissions, edit metadata, run AI reclassification, and approve or trash artworks.', 'pix-gallery-ratings' ); ?></p>
			</div>
			<div class="pix-admin-header-actions">
				<?php if ( $can_upload ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-upload' ) ); ?>"><?php esc_html_e( 'Upload Artwork', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== $front_url ) : ?>
					<a class="button" href="<?php echo esc_url( $front_url ); ?>"><?php esc_html_e( 'Open Front-End Page ↗', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<div class="pix-review-app" data-pix-review-app="1">
			<div class="pix-review-loading"><?php esc_html_e( 'Loading review queue…', 'pix-gallery-ratings' ); ?></div>
		</div>
	</div>
	<?php
}
