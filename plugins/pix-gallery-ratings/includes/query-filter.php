<?php
/**
 * Server-side query filtering for age ratings, AI origin filters, and REST protection.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parse a comma-separated query parameter into a deduplicated array of sanitized keys.
 *
 * @return array<int, string>
 */
function pix_parse_query_slug_list( string $raw, int $max = 25 ): array {
	$parts = explode( ',', $raw );
	$out   = array();
	$seen  = array();

	foreach ( $parts as $part ) {
		$key = sanitize_key( trim( $part ) );
		if ( '' === $key || isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$out[]        = $key;
		if ( count( $out ) >= $max ) {
			break;
		}
	}

	return $out;
}

/**
 * Determine whether the current request targets rating term(s) the user is not allowed to see.
 */
function pix_get_restricted_requested_rating(): ?string {
	$prefs  = pix_get_effective_prefs();
	$levels = pix_get_rating_levels();

	if ( is_tax( 'age_rating' ) ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$requested = sanitize_key( $term->slug );
			if ( '' !== $requested && in_array( $requested, $prefs['disallowed_ratings'], true ) ) {
				return $requested;
			}
		}
		return null;
	}

	if ( isset( $_GET['rating'] ) ) {
		$req_list = pix_parse_query_slug_list( (string) wp_unslash( $_GET['rating'] ) );
		$valid    = array();
		$allowed  = array();
		$first_no = null;

		foreach ( $req_list as $slug ) {
			if ( ! isset( $levels[ $slug ] ) ) {
				continue;
			}
			$valid[] = $slug;
			if ( in_array( $slug, $prefs['disallowed_ratings'], true ) ) {
				if ( null === $first_no ) {
					$first_no = $slug;
				}
			} elseif ( in_array( $slug, $prefs['allowed_ratings'], true ) ) {
				$allowed[] = $slug;
			}
		}

		// Only block with a restricted notice when every requested valid rating is disallowed.
		if ( ! empty( $valid ) && empty( $allowed ) && null !== $first_no ) {
			return $first_no;
		}
	}

	return null;
}

/**
 * Build tax_query clauses for disallowed ratings and optional front-end filters.
 *
 * @param bool $include_get_filters Whether to apply ?rating and ?origin URL filters.
 * @return array<int, array<string, mixed>>
 */
function pix_build_rating_tax_clauses( bool $include_get_filters = true ): array {
	$prefs   = pix_get_effective_prefs();
	$levels  = pix_get_rating_levels();
	$origins = pix_get_ai_origins();
	$clauses = array();

	if ( ! empty( $prefs['disallowed_ratings'] ) ) {
		$clauses[] = array(
			'taxonomy' => 'age_rating',
			'field'    => 'slug',
			'terms'    => $prefs['disallowed_ratings'],
			'operator' => 'NOT IN',
		);
	}

	if ( function_exists( 'pix_build_muted_tax_clauses' ) ) {
		foreach ( pix_build_muted_tax_clauses() as $muted_clause ) {
			$clauses[] = $muted_clause;
		}
	}

	if ( $include_get_filters ) {
		// ?rating=<slug[,slug]> — only honor values allowed by the user's preferences.
		if ( isset( $_GET['rating'] ) ) {
			$req_ratings = pix_parse_query_slug_list( (string) wp_unslash( $_GET['rating'] ) );
			$valid_req   = array();
			$allowed_req = array();

			foreach ( $req_ratings as $slug ) {
				if ( ! isset( $levels[ $slug ] ) ) {
					continue;
				}
				$valid_req[] = $slug;
				if ( in_array( $slug, $prefs['allowed_ratings'], true ) ) {
					$allowed_req[] = $slug;
				}
			}

			if ( ! empty( $allowed_req ) ) {
				$clauses[] = array(
					'taxonomy' => 'age_rating',
					'field'    => 'slug',
					'terms'    => $allowed_req,
					'operator' => 'IN',
				);
			} elseif ( ! empty( $valid_req ) ) {
				// All requested valid ratings are disallowed: force zero results without leaking.
				$clauses[] = array(
					'taxonomy' => 'age_rating',
					'field'    => 'slug',
					'terms'    => array( '__pix_blocked__' ),
					'operator' => 'IN',
				);
			}
		}

		// ?origin=<slug[,slug]> overrides user's default AI filter for this view.
		$req_origins = isset( $_GET['origin'] ) ? pix_parse_query_slug_list( (string) wp_unslash( $_GET['origin'] ) ) : array();
		if ( in_array( 'all', $req_origins, true ) ) {
			// Explicitly show all origins on this view.
		} else {
			$valid_origins = array_values(
				array_filter(
					$req_origins,
					static function ( string $slug ) use ( $origins ): bool {
						return isset( $origins[ $slug ] );
					}
				)
			);
			if ( ! empty( $valid_origins ) ) {
				$clauses[] = array(
					'taxonomy' => 'ai_origin',
					'field'    => 'slug',
					'terms'    => $valid_origins,
					'operator' => 'IN',
				);
			} elseif ( empty( $req_origins ) ) {
				if ( 'hide_ai' === $prefs['ai_filter'] && ! is_tax( 'ai_origin' ) ) {
					$clauses[] = array(
						'taxonomy' => 'ai_origin',
						'field'    => 'slug',
						'terms'    => array( 'ai-generated' ),
						'operator' => 'NOT IN',
					);
				} elseif ( 'only_ai' === $prefs['ai_filter'] && ! is_tax( 'ai_origin' ) ) {
					$clauses[] = array(
						'taxonomy' => 'ai_origin',
						'field'    => 'slug',
						'terms'    => array( 'ai-generated' ),
						'operator' => 'IN',
					);
				}
			}
		}
	}

	return $clauses;
}

/**
 * Append clauses to an existing WP_Query tax_query without clobbering it.
 */
function pix_merge_tax_query( WP_Query $query, array $new_clauses ): void {
	if ( empty( $new_clauses ) ) {
		return;
	}

	$existing = $query->get( 'tax_query' );
	if ( ! is_array( $existing ) ) {
		$existing = array();
	}

	$merged = array( 'relation' => 'AND' );
	foreach ( $existing as $key => $clause ) {
		if ( 'relation' === $key ) {
			continue;
		}
		$merged[] = $clause;
	}
	foreach ( $new_clauses as $clause ) {
		$merged[] = $clause;
	}

	$query->set( 'tax_query', $merged );
}

/**
 * Enforce age rating ceiling and apply filter-bar params on main & opted-in queries.
 */
function pix_filter_front_end_queries( WP_Query $query ): void {
	if ( is_admin() ) {
		return;
	}

	$is_opted_in = (bool) $query->get( 'pix_apply_rating_filter' );
	if ( ! $query->is_main_query() && ! $is_opted_in ) {
		return;
	}

	// Never filter singular post/page queries directly (single.php & the_content show restricted notice instead of 404).
	if ( $query->is_main_query() && ( $query->is_singular() || $query->is_page() ) ) {
		return;
	}

	$post_type = $query->get( 'post_type' );
	$is_post   = empty( $post_type )
		|| 'post' === $post_type
		|| ( is_array( $post_type ) && in_array( 'post', $post_type, true ) );

	if ( ! $is_post ) {
		return;
	}

	$is_feed = $query->is_feed();
	$clauses = pix_build_rating_tax_clauses( ! $is_feed && ! $is_opted_in );
	pix_merge_tax_query( $query, $clauses );

	// Force empty archive if user visits /rating/ma/ (etc.) when disallowed.
	if ( $query->is_main_query() && $query->is_tax( 'age_rating' ) ) {
		$queried_rating = sanitize_key( (string) $query->get( 'age_rating' ) );
		$prefs          = pix_get_effective_prefs();
		if ( '' !== $queried_rating && in_array( $queried_rating, $prefs['disallowed_ratings'], true ) ) {
			pix_merge_tax_query(
				$query,
				array(
					array(
						'taxonomy' => 'age_rating',
						'field'    => 'slug',
						'terms'    => array( '__pix_blocked__' ),
						'operator' => 'IN',
					),
				)
			);
		}
	}

	// Optional sort parameter for main listing queries.
	if ( $query->is_main_query() && ! $is_feed && isset( $_GET['sort'] ) ) {
		$sort = sanitize_key( wp_unslash( $_GET['sort'] ) );
		if ( function_exists( 'pix_theme_apply_sort_args' ) && function_exists( 'pix_theme_valid_sorts' ) && in_array( $sort, pix_theme_valid_sorts(), true ) ) {
			// Pix Gallery theme provides the full sort set (random, most bookmarked, ...).
			foreach ( pix_theme_apply_sort_args( array(), $sort ) as $var => $value ) {
				$query->set( $var, $value );
			}
		} elseif ( 'oldest' === $sort ) {
			$query->set( 'orderby', 'date' );
			$query->set( 'order', 'ASC' );
		} elseif ( 'title' === $sort ) {
			$query->set( 'orderby', 'title' );
			$query->set( 'order', 'ASC' );
		} else {
			$query->set( 'orderby', 'date' );
			$query->set( 'order', 'DESC' );
		}
	}
}
add_action( 'pre_get_posts', 'pix_filter_front_end_queries', 20 );

/**
 * Prevent disallowed ratings from leaking via public REST API reads (/wp-json/wp/v2/posts).
 *
 * @param array<string, mixed> $args WP_Query args.
 * @param WP_REST_Request      $request REST request object.
 * @return array<string, mixed>
 */
function pix_filter_rest_post_query( array $args, WP_REST_Request $request ): array {
	// Allow editors/admins authenticating with edit context to manage all posts.
	$context = $request->get_param( 'context' );
	if ( 'edit' === $context && current_user_can( 'edit_others_posts' ) ) {
		return $args;
	}

	$prefs      = pix_get_effective_prefs();
	$has_rating = ! empty( $prefs['disallowed_ratings'] );
	$muted_cls  = function_exists( 'pix_build_muted_tax_clauses' ) ? pix_build_muted_tax_clauses() : array();
	if ( ! $has_rating && empty( $muted_cls ) ) {
		return $args;
	}

	$existing = isset( $args['tax_query'] ) && is_array( $args['tax_query'] ) ? $args['tax_query'] : array();
	$merged   = array( 'relation' => 'AND' );
	foreach ( $existing as $key => $clause ) {
		if ( 'relation' === $key ) {
			continue;
		}
		$merged[] = $clause;
	}
	if ( $has_rating ) {
		$merged[] = array(
			'taxonomy' => 'age_rating',
			'field'    => 'slug',
			'terms'    => $prefs['disallowed_ratings'],
			'operator' => 'NOT IN',
		);
	}
	foreach ( $muted_cls as $muted_clause ) {
		$merged[] = $muted_clause;
	}

	$args['tax_query'] = $merged;
	return $args;
}
add_filter( 'rest_post_query', 'pix_filter_rest_post_query', 20, 2 );

/**
 * Add adult rating meta tags when viewing an MA post directly.
 */
function pix_output_rating_meta_tags(): void {
	if ( ! is_singular( 'post' ) ) {
		return;
	}

	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return;
	}

	$rating = pix_get_post_rating( $post_id );
	if ( pix_is_explicit_rating( $rating['slug'] ) ) {
		echo "<meta name=\"rating\" content=\"adult\" />\n";
		echo "<meta name=\"robots\" content=\"noimageindex\" />\n";
	}
}
add_action( 'wp_head', 'pix_output_rating_meta_tags', 5 );

/**
 * Block single-post REST API reads for posts disallowed by the visitor's rating ceiling.
 *
 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response Result to send to the client.
 * @param array<string, mixed>                             $handler  Route handler used for the request.
 * @param WP_REST_Request                                  $request  Request used to generate the response.
 * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed
 */
function pix_guard_single_rest_post_request( $response, array $handler, WP_REST_Request $request ) {
	if ( 'GET' !== $request->get_method() ) {
		return $response;
	}

	if ( ! preg_match( '#^/wp/v2/posts/(?P<id>\d+)$#', $request->get_route(), $matches ) ) {
		return $response;
	}

	$context = $request->get_param( 'context' );
	if ( 'edit' === $context && current_user_can( 'edit_others_posts' ) ) {
		return $response;
	}

	$post_id = (int) $matches['id'];
	if ( $post_id > 0 && 'post' === get_post_type( $post_id ) && ! pix_can_view_post( $post_id ) ) {
		return new WP_Error(
			'pix_rating_restricted',
			__( 'This artwork is hidden by your content rating preferences.', 'pix-gallery-ratings' ),
			array( 'status' => 403 )
		);
	}

	return $response;
}
add_filter( 'rest_request_before_callbacks', 'pix_guard_single_rest_post_request', 10, 3 );

/**
 * Defense-in-depth redaction if a disallowed post ever reaches REST serialization.
 *
 * @param WP_REST_Response $response Response object.
 * @param WP_Post          $post     Post object.
 * @param WP_REST_Request  $request  Request object.
 */
function pix_redact_rest_post_response( WP_REST_Response $response, WP_Post $post, WP_REST_Request $request ): WP_REST_Response {
	$context = $request->get_param( 'context' );
	if ( 'edit' === $context && current_user_can( 'edit_others_posts' ) ) {
		return $response;
	}

	if ( 'post' === $post->post_type && ! pix_can_view_post( (int) $post->ID ) ) {
		$data = $response->get_data();
		if ( is_array( $data ) ) {
			if ( isset( $data['title'] ) && is_array( $data['title'] ) ) {
				$data['title']['rendered'] = __( 'Restricted Artwork', 'pix-gallery-ratings' );
			}
			if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
				$data['content']['rendered'] = '';
			}
			if ( isset( $data['excerpt'] ) && is_array( $data['excerpt'] ) ) {
				$data['excerpt']['rendered'] = '';
			}
			$data['featured_media'] = 0;
			$response->set_data( $data );
		}
	}

	return $response;
}
add_filter( 'rest_prepare_post', 'pix_redact_rest_post_response', 20, 3 );

/**
 * Prevent disallowed posts from exposing thumbnails or excerpts via oEmbed.
 */
function pix_guard_oembed_post_id( int $post_id ): int {
	if ( $post_id > 0 && 'post' === get_post_type( $post_id ) && ! pix_can_view_post( $post_id ) ) {
		return 0;
	}

	return $post_id;
}
add_filter( 'oembed_request_post_id', 'pix_guard_oembed_post_id', 20 );

/**
 * Exclude posts rated above the guest ceiling (including MA) from XML sitemaps.
 *
 * @param array<string, mixed> $args      WP_Query arguments for sitemap provider.
 * @param string               $post_type Post type slug.
 * @return array<string, mixed>
 */
function pix_filter_sitemap_posts_query_args( array $args, string $post_type ): array {
	if ( 'post' !== $post_type ) {
		return $args;
	}

	$levels     = pix_get_rating_levels();
	$guest_max  = pix_get_guest_max_rating();
	$max_level  = $levels[ $guest_max ]['level'] ?? 3;
	$disallowed = array();

	foreach ( $levels as $slug => $meta ) {
		if ( $meta['level'] > $max_level || pix_is_explicit_rating( $slug ) ) {
			$disallowed[] = $slug;
		}
	}

	if ( empty( $disallowed ) ) {
		return $args;
	}

	$existing = isset( $args['tax_query'] ) && is_array( $args['tax_query'] ) ? $args['tax_query'] : array();
	$merged   = array( 'relation' => 'AND' );
	foreach ( $existing as $key => $clause ) {
		if ( 'relation' === $key ) {
			continue;
		}
		$merged[] = $clause;
	}
	$merged[] = array(
		'taxonomy' => 'age_rating',
		'field'    => 'slug',
		'terms'    => array_values( array_unique( $disallowed ) ),
		'operator' => 'NOT IN',
	);

	$args['tax_query'] = $merged;
	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'pix_filter_sitemap_posts_query_args', 20, 2 );

/**
 * Determine whether a post's link preview image/description should be suppressed.
 */
function pix_is_post_preview_restricted( int $post_id ): bool {
	if ( $post_id <= 0 ) {
		return false;
	}

	return pix_is_explicit_rating( pix_get_post_rating( $post_id )['slug'] ) || ! pix_can_view_post( $post_id, 0 );
}

/**
 * Neutral description text used in link previews for restricted artworks.
 */
function pix_get_restricted_preview_notice(): string {
	return sprintf(
		/* translators: %s: Site name */
		__( 'Restricted artwork on %s. Sign in to view.', 'pix-gallery-ratings' ),
		wp_strip_all_tags( get_bloginfo( 'name' ) )
	);
}

/**
 * Strip OpenGraph / Twitter Card images on MA or guest-hidden posts so link unfurls do not leak previews.
 *
 * @param array<string, mixed> $tags Jetpack OpenGraph tags.
 * @return array<string, mixed>
 */
function pix_guard_open_graph_tags( array $tags ): array {
	if ( ! is_singular( 'post' ) ) {
		return $tags;
	}

	$post_id = get_queried_object_id();
	if ( pix_is_post_preview_restricted( $post_id ) ) {
		unset(
			$tags['og:image'],
			$tags['og:image:secure_url'],
			$tags['og:image:width'],
			$tags['og:image:height'],
			$tags['og:image:alt'],
			$tags['twitter:image'],
			$tags['twitter:image:alt']
		);
		$notice                      = pix_get_restricted_preview_notice();
		$tags['og:description']      = $notice;
		$tags['twitter:description'] = $notice;
	}

	return $tags;
}
add_filter( 'jetpack_open_graph_tags', 'pix_guard_open_graph_tags', 20 );

/**
 * Suppress Jetpack SEO JSON-LD (@graph Article schema) on restricted/explicit posts
 * so raw image URLs and descriptions never leak into guest HTML or page caches.
 */
function pix_guard_jetpack_schema_builder(): void {
	if ( ! is_singular( 'post' ) ) {
		return;
	}

	$post_id = get_queried_object_id();
	if ( ! pix_is_post_preview_restricted( $post_id ) ) {
		return;
	}

	if ( class_exists( 'Automattic\Jetpack\SEO\Schema_Builder' ) ) {
		remove_action( 'wp_head', array( 'Automattic\Jetpack\SEO\Schema_Builder', 'emit' ), 5 );
	}
}
add_action( 'wp_head', 'pix_guard_jetpack_schema_builder', 1 );

/**
 * Suppress OpenGraph / Twitter Card preview images in Yoast SEO and Rank Math for restricted posts.
 */
function pix_guard_seo_plugin_og_image( string $image ): string {
	if ( is_singular( 'post' ) && pix_is_post_preview_restricted( get_queried_object_id() ) ) {
		return '';
	}

	return $image;
}
add_filter( 'wpseo_opengraph_image', 'pix_guard_seo_plugin_og_image', 20 );
add_filter( 'wpseo_twitter_image', 'pix_guard_seo_plugin_og_image', 20 );
add_filter( 'rank_math/opengraph/facebook/image', 'pix_guard_seo_plugin_og_image', 20 );
add_filter( 'rank_math/opengraph/twitter/image', 'pix_guard_seo_plugin_og_image', 20 );

/**
 * Replace OpenGraph / Twitter Card descriptions in Yoast SEO and Rank Math for restricted posts.
 */
function pix_guard_seo_plugin_og_desc( string $description ): string {
	if ( is_singular( 'post' ) && pix_is_post_preview_restricted( get_queried_object_id() ) ) {
		return pix_get_restricted_preview_notice();
	}

	return $description;
}
add_filter( 'wpseo_opengraph_desc', 'pix_guard_seo_plugin_og_desc', 20 );
add_filter( 'wpseo_twitter_description', 'pix_guard_seo_plugin_og_desc', 20 );
add_filter( 'rank_math/opengraph/facebook/description', 'pix_guard_seo_plugin_og_desc', 20 );
add_filter( 'rank_math/opengraph/twitter/description', 'pix_guard_seo_plugin_og_desc', 20 );

/**
 * Skip disallowed age ratings in Previous / Next post navigation links.
 */
function pix_filter_adjacent_post_where( string $where ): string {
	if ( is_admin() || 'post' !== get_post_type() ) {
		return $where;
	}

	$prefs      = pix_get_effective_prefs();
	$muted_tags = array();
	$muted_cats = array();
	if ( function_exists( 'pix_get_user_muted_prefs' ) ) {
		$mp = pix_get_user_muted_prefs();
		if ( 'hide' === $mp['mute_mode'] ) {
			$muted_tags = array_values( array_unique( array_map( 'sanitize_title', $mp['muted_tags'] ) ) );
			$muted_cats = array_values( array_unique( array_map( 'sanitize_title', $mp['muted_categories'] ) ) );
		}
	}

	if ( empty( $prefs['disallowed_ratings'] ) && empty( $muted_tags ) && empty( $muted_cats ) ) {
		return $where;
	}

	global $wpdb;
	if ( ! empty( $prefs['disallowed_ratings'] ) ) {
		$disallowed   = array_values( array_unique( array_map( 'sanitize_key', $prefs['disallowed_ratings'] ) ) );
		$placeholders = implode( ', ', array_fill( 0, count( $disallowed ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$where .= $wpdb->prepare(
			" AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} AS pix_tr
				INNER JOIN {$wpdb->term_taxonomy} AS pix_tt ON pix_tr.term_taxonomy_id = pix_tt.term_taxonomy_id
				INNER JOIN {$wpdb->terms} AS pix_t ON pix_tt.term_id = pix_t.term_id
				WHERE pix_tr.object_id = p.ID
					AND pix_tt.taxonomy = 'age_rating'
					AND pix_t.slug IN ({$placeholders})
			)",
			$disallowed
		);
	}

	if ( ! empty( $muted_tags ) ) {
		$placeholders = implode( ', ', array_fill( 0, count( $muted_tags ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$where .= $wpdb->prepare(
			" AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} AS pix_mtr
				INNER JOIN {$wpdb->term_taxonomy} AS pix_mtt ON pix_mtr.term_taxonomy_id = pix_mtt.term_taxonomy_id
				INNER JOIN {$wpdb->terms} AS pix_mt ON pix_mtt.term_id = pix_mt.term_id
				WHERE pix_mtr.object_id = p.ID
					AND pix_mtt.taxonomy = 'post_tag'
					AND pix_mt.slug IN ({$placeholders})
			)",
			$muted_tags
		);
	}

	if ( ! empty( $muted_cats ) ) {
		$placeholders = implode( ', ', array_fill( 0, count( $muted_cats ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$where .= $wpdb->prepare(
			" AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} AS pix_ctr
				INNER JOIN {$wpdb->term_taxonomy} AS pix_ctt ON pix_ctr.term_taxonomy_id = pix_ctt.term_taxonomy_id
				INNER JOIN {$wpdb->terms} AS pix_ct ON pix_ctt.term_id = pix_ct.term_id
				WHERE pix_ctr.object_id = p.ID
					AND pix_ctt.taxonomy = 'category'
					AND pix_ct.slug IN ({$placeholders})
			)",
			$muted_cats
		);
	}

	return $where;
}
add_filter( 'get_previous_post_where', 'pix_filter_adjacent_post_where', 20 );
add_filter( 'get_next_post_where', 'pix_filter_adjacent_post_where', 20 );
