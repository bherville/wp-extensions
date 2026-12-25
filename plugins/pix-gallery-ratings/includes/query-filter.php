<?php
/**
 * Server-side query filtering for age ratings, AI origin filters, and REST protection.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether the current request targets a rating term the user is not allowed to see.
 */
function pix_get_restricted_requested_rating(): ?string {
	$prefs = pix_get_effective_prefs();

	$requested = '';
	if ( is_tax( 'age_rating' ) ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$requested = sanitize_key( $term->slug );
		}
	} elseif ( isset( $_GET['rating'] ) ) {
		$requested = sanitize_key( wp_unslash( $_GET['rating'] ) );
	}

	if ( '' !== $requested && in_array( $requested, $prefs['disallowed_ratings'], true ) ) {
		return $requested;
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

	if ( $include_get_filters ) {
		// ?rating=<slug> — only honor if allowed by the user's preferences.
		if ( isset( $_GET['rating'] ) ) {
			$req_rating = sanitize_key( wp_unslash( $_GET['rating'] ) );
			if ( isset( $levels[ $req_rating ] ) ) {
				if ( in_array( $req_rating, $prefs['allowed_ratings'], true ) ) {
					$clauses[] = array(
						'taxonomy' => 'age_rating',
						'field'    => 'slug',
						'terms'    => array( $req_rating ),
						'operator' => 'IN',
					);
				} else {
					// Disallowed rating explicitly requested: force zero results without leaking.
					$clauses[] = array(
						'taxonomy' => 'age_rating',
						'field'    => 'slug',
						'terms'    => array( '__pix_blocked__' ),
						'operator' => 'IN',
					);
				}
			}
		}

		// ?origin=<slug> overrides user's default AI filter for this view.
		$req_origin = isset( $_GET['origin'] ) ? sanitize_key( wp_unslash( $_GET['origin'] ) ) : '';
		if ( 'all' === $req_origin ) {
			// Explicitly show all origins on this view.
		} elseif ( '' !== $req_origin && isset( $origins[ $req_origin ] ) ) {
			$clauses[] = array(
				'taxonomy' => 'ai_origin',
				'field'    => 'slug',
				'terms'    => array( $req_origin ),
				'operator' => 'IN',
			);
		} elseif ( 'hide_ai' === $prefs['ai_filter'] && ! is_tax( 'ai_origin' ) ) {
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
		if ( 'oldest' === $sort ) {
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

	$prefs = pix_get_effective_prefs();
	if ( empty( $prefs['disallowed_ratings'] ) ) {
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
		'terms'    => $prefs['disallowed_ratings'],
		'operator' => 'NOT IN',
	);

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
	if ( 'ma' === $rating['slug'] ) {
		echo "<meta name=\"rating\" content=\"adult\" />\n";
		echo "<meta name=\"robots\" content=\"noimageindex\" />\n";
	}
}
add_action( 'wp_head', 'pix_output_rating_meta_tags', 5 );
