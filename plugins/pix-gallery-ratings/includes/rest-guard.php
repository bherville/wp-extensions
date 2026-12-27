<?php
/**
 * REST / feed hardening: media attachments, search, comments, taxonomy counts and user enumeration.
 *
 * WordPress core exposes several endpoints that bypass normal post queries and would otherwise leak
 * restricted (age-rating disallowed) or unapproved artwork to logged-out visitors:
 *
 *  - /wp/v2/media            full-resolution source_url links for any attachment, including pending posts
 *  - /wp/v2/search           titles + permalinks of every published post
 *  - /wp/v2/comments, feeds  comments on restricted artwork
 *  - /wp/v2/age_ratings      rating terms (and exact counts) the viewer is not allowed to see
 *  - /wp/v2/users            author slugs and display names
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the current request comes from a moderator who must keep full REST visibility.
 */
function pix_rest_guard_is_privileged(): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}

	if ( current_user_can( 'edit_others_posts' ) || current_user_can( 'manage_options' ) ) {
		return true;
	}

	return function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();
}

/**
 * Rating slugs the current visitor may not see.
 *
 * @return array<int, string>
 */
function pix_rest_guard_disallowed_ratings(): array {
	if ( ! function_exists( 'pix_get_effective_prefs' ) ) {
		return array();
	}

	$prefs = pix_get_effective_prefs();

	return array_values( array_map( 'sanitize_key', (array) $prefs['disallowed_ratings'] ) );
}

/**
 * Cache wrapper that falls back to a per-request memo when the Pix cache layer is unavailable/disabled.
 *
 * @param callable $producer Producer returning an array of ints.
 * @return array<int, int>
 */
function pix_rest_guard_remember( string $key, callable $producer ): array {
	static $memo = array();

	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}

	if ( function_exists( 'pix_cache_get' ) ) {
		$hit    = false;
		$cached = pix_cache_get( 'rest_guard:' . $key, $hit, 'queries' );
		if ( $hit && is_array( $cached ) ) {
			$memo[ $key ] = $cached;
			return $cached;
		}
	}

	$value        = array_values( array_unique( array_map( 'intval', (array) $producer() ) ) );
	$memo[ $key ] = $value;

	if ( function_exists( 'pix_cache_set' ) ) {
		pix_cache_set( 'rest_guard:' . $key, $value, null, 'queries' );
	}

	return $value;
}

/**
 * IDs of posts (any status except trash) whose rating the viewer may not see.
 *
 * @return array<int, int>
 */
function pix_get_restricted_post_ids(): array {
	$disallowed = pix_rest_guard_disallowed_ratings();
	if ( empty( $disallowed ) ) {
		return array();
	}

	sort( $disallowed );

	return pix_rest_guard_remember(
		'restricted:' . md5( implode( ',', $disallowed ) ),
		static function () use ( $disallowed ): array {
			$query = new WP_Query(
				array(
					'post_type'              => 'post',
					'post_status'            => 'any',
					'fields'                 => 'ids',
					'posts_per_page'         => 5000,
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'tax_query'              => array(
						array(
							'taxonomy' => 'age_rating',
							'field'    => 'slug',
							'terms'    => $disallowed,
							'operator' => 'IN',
						),
					),
				)
			);

			return array_map( 'intval', (array) $query->posts );
		}
	);
}

/**
 * Parse attachment IDs referenced by serialized block markup / classic content.
 *
 * @return array<int, int>
 */
function pix_extract_attachment_ids_from_content( string $content ): array {
	$ids = array();

	if ( preg_match_all( '/wp-image-(\d+)/', $content, $m ) ) {
		$ids = array_merge( $ids, $m[1] );
	}
	if ( preg_match_all( '/<!--\s*wp:(?:image|cover|media-text|video|audio|file)\s+\{[^}]*?"(?:id|mediaId)":(\d+)/', $content, $m ) ) {
		$ids = array_merge( $ids, $m[1] );
	}
	if ( preg_match_all( '/<!--\s*wp:gallery\s+\{[^}]*?"ids":\[([\d,\s]+)\]/', $content, $m ) ) {
		foreach ( $m[1] as $list ) {
			$ids = array_merge( $ids, preg_split( '/\s*,\s*/', trim( $list ) ) ?: array() );
		}
	}

	return array_values( array_filter( array_map( 'intval', $ids ) ) );
}

/**
 * All attachment IDs that belong to posts/pages the current viewer is allowed to see.
 *
 * Covers attachments linked as post_parent, as the featured image, or embedded in content.
 *
 * @return array<int, int>
 */
function pix_get_visible_attachment_ids(): array {
	$disallowed = pix_rest_guard_disallowed_ratings();
	sort( $disallowed );

	return pix_rest_guard_remember(
		'attachments:' . md5( implode( ',', $disallowed ) ),
		static function () use ( $disallowed ): array {
			global $wpdb;

			$tax_query = array();
			if ( ! empty( $disallowed ) ) {
				$tax_query[] = array(
					'taxonomy' => 'age_rating',
					'field'    => 'slug',
					'terms'    => $disallowed,
					'operator' => 'NOT IN',
				);
			}

			$query = new WP_Query(
				array(
					'post_type'              => array( 'post', 'page' ),
					'post_status'            => 'publish',
					'fields'                 => 'ids',
					'posts_per_page'         => 5000,
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'tax_query'              => $tax_query,
				)
			);

			$owner_ids = array_map( 'absint', (array) $query->posts );
			if ( empty( $owner_ids ) ) {
				return array();
			}

			$in  = implode( ',', $owner_ids );
			$ids = array();

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in contains only absint() values.
			$thumbs = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND post_id IN ({$in})" );
			$kids   = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_parent IN ({$in})" );
			$bodies = $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE ID IN ({$in}) AND post_content <> ''" );
			// phpcs:enable

			$ids = array_merge( $thumbs, $kids );
			foreach ( $bodies as $body ) {
				$ids = array_merge( $ids, pix_extract_attachment_ids_from_content( (string) $body ) );
			}

			// Site-wide branding assets (custom logo / site icon) are always public.
			foreach ( array( 'site_icon', 'site_logo' ) as $opt ) {
				$ids[] = (int) get_option( $opt, 0 );
			}
			$logo = (int) get_theme_mod( 'custom_logo', 0 );
			if ( $logo > 0 ) {
				$ids[] = $logo;
			}

			return array_values( array_filter( array_map( 'intval', $ids ) ) );
		}
	);
}

/**
 * Whether the current viewer may read this attachment through REST.
 */
function pix_can_view_attachment( int $attachment_id ): bool {
	if ( pix_rest_guard_is_privileged() ) {
		return true;
	}

	if ( is_user_logged_in() && current_user_can( 'edit_post', $attachment_id ) ) {
		return true;
	}

	return in_array( $attachment_id, pix_get_visible_attachment_ids(), true );
}

/**
 * Restrict /wp/v2/media collections to attachments that belong to viewable, published posts.
 *
 * @param array<string, mixed> $args    WP_Query args.
 * @param WP_REST_Request      $request Request.
 * @return array<string, mixed>
 */
function pix_guard_rest_attachment_query( array $args, WP_REST_Request $request ): array {
	if ( pix_rest_guard_is_privileged() ) {
		return $args;
	}

	$allowed = pix_get_visible_attachment_ids();

	if ( is_user_logged_in() ) {
		$own = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'author'           => get_current_user_id(),
				'fields'           => 'ids',
				'numberposts'      => 500,
				'suppress_filters' => true,
			)
		);
		$allowed = array_values( array_unique( array_merge( $allowed, array_map( 'intval', $own ) ) ) );
	}

	if ( ! empty( $args['post__in'] ) ) {
		$allowed = array_values( array_intersect( $allowed, array_map( 'intval', (array) $args['post__in'] ) ) );
	}

	$args['post__in'] = ! empty( $allowed ) ? $allowed : array( 0 );

	return $args;
}
add_filter( 'rest_attachment_query', 'pix_guard_rest_attachment_query', 20, 2 );

/**
 * Block direct reads of single attachments/comments/terms that the viewer must not see.
 *
 * @param mixed           $response Current response.
 * @param array           $handler  Route handler.
 * @param WP_REST_Request $request  Request.
 * @return mixed
 */
function pix_guard_rest_single_resources( $response, array $handler, WP_REST_Request $request ) {
	if ( 'GET' !== $request->get_method() || is_wp_error( $response ) ) {
		return $response;
	}

	$route = $request->get_route();

	if ( preg_match( '#^/wp/v2/media/(?P<id>\d+)$#', $route, $m ) ) {
		$id = (int) $m['id'];
		if ( 'attachment' === get_post_type( $id ) && ! pix_can_view_attachment( $id ) ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
		}
		return $response;
	}

	if ( preg_match( '#^/wp/v2/comments/(?P<id>\d+)$#', $route, $m ) && ! pix_rest_guard_is_privileged() ) {
		$comment = get_comment( (int) $m['id'] );
		if ( $comment instanceof WP_Comment ) {
			$post = get_post( (int) $comment->comment_post_ID );
			if ( $post instanceof WP_Post && 'post' === $post->post_type
				&& ( 'publish' !== $post->post_status || ! pix_can_view_post( (int) $post->ID ) ) ) {
				return new WP_Error( 'rest_comment_invalid_id', __( 'Invalid comment ID.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
			}
		}
		return $response;
	}

	if ( preg_match( '#^/wp/v2/age_ratings/(?P<id>\d+)$#', $route, $m ) && ! current_user_can( 'edit_posts' ) ) {
		$term = get_term( (int) $m['id'], 'age_rating' );
		if ( $term instanceof WP_Term && in_array( $term->slug, pix_rest_guard_disallowed_ratings(), true ) ) {
			return new WP_Error( 'rest_term_invalid', __( 'Term does not exist.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
		}
	}

	return $response;
}
add_filter( 'rest_request_before_callbacks', 'pix_guard_rest_single_resources', 10, 3 );

/**
 * /wp/v2/search must obey the viewer's rating ceiling just like /wp/v2/posts.
 *
 * @param array<string, mixed> $args    WP_Query args.
 * @param WP_REST_Request      $request Request.
 * @return array<string, mixed>
 */
function pix_guard_rest_search_query( array $args, WP_REST_Request $request ): array {
	if ( pix_rest_guard_is_privileged() || ! function_exists( 'pix_filter_rest_post_query' ) ) {
		return $args;
	}

	// Never honour the edit context for search; it would otherwise be skipped by the helper for editors only.
	return pix_filter_rest_post_query( $args, $request );
}
add_filter( 'rest_post_search_query', 'pix_guard_rest_search_query', 20, 2 );

/**
 * Hide comments on restricted or unpublished artwork from /wp/v2/comments.
 *
 * @param array<string, mixed> $prepared_args WP_Comment_Query args.
 * @param WP_REST_Request      $request       Request.
 * @return array<string, mixed>
 */
function pix_guard_rest_comment_query( array $prepared_args, WP_REST_Request $request ): array {
	if ( pix_rest_guard_is_privileged() ) {
		return $prepared_args;
	}

	$restricted = pix_get_restricted_post_ids();
	if ( ! empty( $restricted ) ) {
		$existing                      = isset( $prepared_args['post__not_in'] ) ? (array) $prepared_args['post__not_in'] : array();
		$prepared_args['post__not_in'] = array_values( array_unique( array_merge( array_map( 'intval', $existing ), $restricted ) ) );
	}

	$prepared_args['post_status'] = 'publish';

	return $prepared_args;
}
add_filter( 'rest_comment_query', 'pix_guard_rest_comment_query', 20, 2 );

/**
 * Exclude comments on restricted artwork from the site-wide comments feed.
 */
function pix_guard_comment_feed_where( string $cwhere ): string {
	if ( pix_rest_guard_is_privileged() ) {
		return $cwhere;
	}

	global $wpdb;

	$restricted = pix_get_restricted_post_ids();
	if ( empty( $restricted ) ) {
		return $cwhere;
	}

	return $cwhere . " AND {$wpdb->comments}.comment_post_ID NOT IN (" . implode( ',', array_map( 'absint', $restricted ) ) . ')';
}
add_filter( 'comment_feed_where', 'pix_guard_comment_feed_where', 20 );

/**
 * Keep the "Recent Comments" widget from surfacing comments on restricted artwork.
 *
 * @param array<string, mixed> $args Comment query args.
 * @return array<string, mixed>
 */
function pix_guard_widget_comments_args( array $args ): array {
	if ( pix_rest_guard_is_privileged() ) {
		return $args;
	}

	$restricted = pix_get_restricted_post_ids();
	if ( ! empty( $restricted ) ) {
		$existing              = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
		$args['post__not_in']  = array_values( array_unique( array_merge( array_map( 'intval', $existing ), $restricted ) ) );
	}

	return $args;
}
add_filter( 'widget_comments_args', 'pix_guard_widget_comments_args', 20 );

/**
 * Hide rating terms (and therefore their counts) the viewer may not access from /wp/v2/age_ratings.
 *
 * @param array<string, mixed> $args    WP_Term_Query args.
 * @param WP_REST_Request      $request Request.
 * @return array<string, mixed>
 */
function pix_guard_rest_age_rating_query( array $args, WP_REST_Request $request ): array {
	if ( current_user_can( 'edit_posts' ) ) {
		return $args;
	}

	$disallowed = pix_rest_guard_disallowed_ratings();
	if ( empty( $disallowed ) ) {
		return $args;
	}

	$term_ids = get_terms(
		array(
			'taxonomy'   => 'age_rating',
			'slug'       => $disallowed,
			'fields'     => 'ids',
			'hide_empty' => false,
		)
	);

	if ( ! is_wp_error( $term_ids ) && ! empty( $term_ids ) ) {
		$existing        = isset( $args['exclude'] ) ? (array) $args['exclude'] : array();
		$args['exclude'] = array_values( array_unique( array_merge( array_map( 'intval', $existing ), array_map( 'intval', $term_ids ) ) ) );
	}

	return $args;
}
add_filter( 'rest_age_rating_query', 'pix_guard_rest_age_rating_query', 20, 2 );

/**
 * Whether logged-out visitors should be prevented from enumerating authors (REST + sitemap).
 *
 * Filter `pix_restrict_guest_user_enumeration` (default true) or define PIX_ALLOW_GUEST_USER_ENUMERATION to opt out.
 */
function pix_should_restrict_user_enumeration(): bool {
	if ( defined( 'PIX_ALLOW_GUEST_USER_ENUMERATION' ) && PIX_ALLOW_GUEST_USER_ENUMERATION ) {
		return false;
	}

	return (bool) apply_filters( 'pix_restrict_guest_user_enumeration', true );
}

/**
 * Remove /wp/v2/users routes for logged-out visitors.
 *
 * @param array<string, mixed> $endpoints Registered REST endpoints.
 * @return array<string, mixed>
 */
function pix_guard_rest_user_endpoints( array $endpoints ): array {
	if ( is_user_logged_in() || ! pix_should_restrict_user_enumeration() ) {
		return $endpoints;
	}

	foreach ( array_keys( $endpoints ) as $route ) {
		if ( 0 === strpos( (string) $route, '/wp/v2/users' ) ) {
			unset( $endpoints[ $route ] );
		}
	}

	return $endpoints;
}
add_filter( 'rest_endpoints', 'pix_guard_rest_user_endpoints', 20 );

/**
 * Drop the users XML sitemap provider (lists every author URL).
 *
 * @param WP_Sitemaps_Provider|false $provider Provider instance.
 * @param string                     $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function pix_guard_sitemap_users_provider( $provider, string $name ) {
	if ( 'users' === $name && pix_should_restrict_user_enumeration() ) {
		return false;
	}

	return $provider;
}
add_filter( 'wp_sitemaps_add_provider', 'pix_guard_sitemap_users_provider', 20, 2 );

/**
 * Keep uploaded media attached to the artwork post that uses it as the featured image.
 *
 * REST uploaders create the attachment before the post, leaving post_parent = 0 ("Unattached").
 *
 * @param int    $meta_id    Meta ID.
 * @param int    $post_id    Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Meta value.
 */
function pix_attach_featured_image_to_parent( $meta_id, $post_id, $meta_key, $meta_value ): void {
	if ( '_thumbnail_id' !== $meta_key ) {
		return;
	}

	$attachment_id = absint( $meta_value );
	$post_id       = absint( $post_id );
	if ( $attachment_id <= 0 || $post_id <= 0 || 'post' !== get_post_type( $post_id ) ) {
		return;
	}

	$attachment = get_post( $attachment_id );
	if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type || (int) $attachment->post_parent > 0 ) {
		return;
	}

	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_parent' => $post_id ), array( 'ID' => $attachment_id ), array( '%d' ), array( '%d' ) );
	clean_post_cache( $attachment_id );
}
add_action( 'added_post_meta', 'pix_attach_featured_image_to_parent', 10, 4 );
add_action( 'updated_post_meta', 'pix_attach_featured_image_to_parent', 10, 4 );
