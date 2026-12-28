<?php
/**
 * Dynamic gallery query builder, multi-select filter state, HTML partial renderers, and REST endpoint.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether the current request is a gallery listing view (home, archive, or search).
 */
function pix_theme_is_gallery_listing_view(): bool {
	if ( is_admin() || is_singular() || is_404() ) {
		return false;
	}

	return is_home() || is_front_page() || is_archive() || is_search();
}

/**
 * Normalize a single term filter value (accepts slug or numeric term ID string).
 */
function pix_theme_sanitize_term_filter( $raw ): string {
	$val = trim( (string) $raw );
	if ( '' === $val ) {
		return '';
	}
	if ( ctype_digit( $val ) ) {
		return $val;
	}

	return sanitize_title( $val );
}

/**
 * Sort modes available in the filter bar (value => label). "popular" needs the companion ratings plugin.
 *
 * @return array<string, string>
 */
function pix_theme_get_sort_options(): array {
	$options = array(
		'newest' => __( 'Newest', 'pix-gallery' ),
		'oldest' => __( 'Oldest', 'pix-gallery' ),
		'title'  => __( 'Title A–Z', 'pix-gallery' ),
		'random' => __( 'Random', 'pix-gallery' ),
	);

	if ( function_exists( 'pix_get_user_bookmarks' ) ) {
		$options['popular'] = __( 'Most bookmarked', 'pix-gallery' );
	}

	return $options;
}

/**
 * Valid sort slugs.
 *
 * @return array<int, string>
 */
function pix_theme_valid_sorts(): array {
	return array_keys( pix_theme_get_sort_options() );
}

/**
 * Seed for "random" ordering. Stable for a short window so pagination, slideshow batches and caches
 * agree on the same shuffle, then rotates automatically. Filter `pix_theme_random_seed_window` (seconds).
 */
function pix_theme_get_random_seed(): int {
	$window = max( 60, (int) apply_filters( 'pix_theme_random_seed_window', 600 ) );

	return (int) floor( time() / $window );
}

/**
 * Apply ordering for a sort slug to WP_Query args.
 *
 * @param array<string, mixed> $args Query args.
 * @return array<string, mixed>
 */
function pix_theme_apply_sort_args( array $args, string $sort ): array {
	if ( 'random' === $sort ) {
		$args['orderby'] = 'RAND(' . pix_theme_get_random_seed() . ')';
		unset( $args['order'] );
	} elseif ( 'popular' === $sort ) {
		// Posts without a counter (never bookmarked) sort last via the OR/NOT EXISTS pattern.
		$args['meta_query'] = array(
			'relation'      => 'OR',
			'pix_bm_exists' => array(
				'key'     => 'pix_bookmark_count',
				'type'    => 'NUMERIC',
				'compare' => 'EXISTS',
			),
			'pix_bm_missing' => array(
				'key'     => 'pix_bookmark_count',
				'compare' => 'NOT EXISTS',
			),
		);
		$args['orderby']    = array(
			'pix_bm_exists' => 'DESC',
			'date'          => 'DESC',
		);
		unset( $args['order'] );
	} else {
		$args['orderby'] = 'title' === $sort ? 'title' : 'date';
		$args['order']   = ( 'oldest' === $sort || 'title' === $sort ) ? 'ASC' : 'DESC';
	}

	return $args;
}

/**
 * Parse an array or comma-separated string into a deduplicated list of sanitized filter values.
 *
 * @param mixed $raw      Raw string or array.
 * @param bool  $key_only Use sanitize_key() (for origin/rating); otherwise pix_theme_sanitize_term_filter().
 * @param int   $max      Maximum values retained.
 * @return array<int, string>
 */
function pix_theme_parse_filter_list( $raw, bool $key_only = false, int $max = 25 ): array {
	if ( is_array( $raw ) ) {
		$items = $raw;
	} else {
		$str   = (string) $raw;
		$items = '' === trim( $str ) ? array() : explode( ',', $str );
	}

	$out  = array();
	$seen = array();

	foreach ( $items as $item ) {
		if ( ! is_scalar( $item ) ) {
			continue;
		}
		$trimmed = trim( (string) $item );
		if ( '' === $trimmed ) {
			continue;
		}
		$val = $key_only ? sanitize_key( $trimmed ) : pix_theme_sanitize_term_filter( $trimmed );
		if ( '' === $val || isset( $seen[ $val ] ) ) {
			continue;
		}
		$seen[ $val ] = true;
		$out[]        = $val;
		if ( count( $out ) >= $max ) {
			break;
		}
	}

	return $out;
}

/**
 * Capture the canonical current multi-select filter state from WP_Query and URL query parameters.
 *
 * @return array<string, mixed>
 */
function pix_theme_get_current_filter_state(): array {
	// Keep [] distinct from ['all'] so a user's default ai_filter preference still applies when unset.
	$origin = isset( $_GET['origin'] ) ? pix_theme_parse_filter_list( wp_unslash( $_GET['origin'] ), true ) : array();
	if ( empty( $origin ) && is_tax( 'ai_origin' ) ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$slug = sanitize_key( $obj->slug );
			if ( '' !== $slug ) {
				$origin = array( $slug );
			}
		}
	}

	$rating = isset( $_GET['rating'] ) ? pix_theme_parse_filter_list( wp_unslash( $_GET['rating'] ), true ) : array();
	if ( empty( $rating ) && is_tax( 'age_rating' ) ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$slug = sanitize_key( $obj->slug );
			if ( '' !== $slug ) {
				$rating = array( $slug );
			}
		}
	}

	$sort = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'newest';
	if ( ! in_array( $sort, pix_theme_valid_sorts(), true ) ) {
		$sort = 'newest';
	}

	$category = array();
	$cat_name = trim( (string) get_query_var( 'category_name' ) );
	if ( '' !== $cat_name ) {
		$raw_cats = array();
		foreach ( explode( ',', $cat_name ) as $entry ) {
			$segments = array_filter( explode( '/', trim( $entry ) ) );
			if ( ! empty( $segments ) ) {
				$raw_cats[] = (string) end( $segments );
			}
		}
		$category = pix_theme_parse_filter_list( $raw_cats, false );
	}
	if ( empty( $category ) ) {
		$cat_var = trim( (string) get_query_var( 'cat' ) );
		if ( '' !== $cat_var ) {
			$resolved = array();
			foreach ( explode( ',', $cat_var ) as $part ) {
				$cat_id = absint( trim( $part ) );
				if ( $cat_id > 0 ) {
					$cat_term = get_category( $cat_id );
					if ( $cat_term instanceof WP_Term ) {
						$resolved[] = $cat_term->slug;
					}
				}
			}
			$category = pix_theme_parse_filter_list( $resolved, false );
		}
	}
	if ( empty( $category ) && is_category() ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$category = array( $obj->slug );
		}
	}

	$tag     = array();
	$tag_var = trim( (string) get_query_var( 'tag' ) );
	if ( '' !== $tag_var ) {
		$tag = pix_theme_parse_filter_list( $tag_var, false );
	}
	if ( empty( $tag ) && is_tag() ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$tag = array( $obj->slug );
		}
	}

	$series = array();
	if ( taxonomy_exists( 'pix_series' ) ) {
		$series_var = trim( (string) get_query_var( 'pix_series' ) );
		if ( '' !== $series_var ) {
			$series = pix_theme_parse_filter_list( $series_var, false );
		}
		if ( empty( $series ) && is_tax( 'pix_series' ) ) {
			$obj = get_queried_object();
			if ( $obj instanceof WP_Term ) {
				$series = array( $obj->slug );
			}
		}
	}

	$search   = is_search() ? trim( (string) get_search_query( false ) ) : ( isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '' );
	$author   = is_author() ? (int) get_queried_object_id() : absint( get_query_var( 'author' ) );
	$year     = is_date() ? absint( get_query_var( 'year' ) ) : 0;
	$monthnum = is_date() ? absint( get_query_var( 'monthnum' ) ) : 0;
	$day      = is_date() ? absint( get_query_var( 'day' ) ) : 0;
	$paged    = (int) get_query_var( 'paged' );
	$page     = (int) get_query_var( 'page' );
	$cur_page = max( 1, $paged > 0 ? $paged : ( $page > 0 ? $page : 1 ) );

	return array(
		'origin'   => $origin,
		'rating'   => $rating,
		'sort'     => $sort,
		'category' => $category,
		'tag'      => $tag,
		'series'   => $series,
		's'        => $search,
		'author'   => $author,
		'year'     => $year,
		'monthnum' => $monthnum,
		'day'      => $day,
		'paged'    => $cur_page,
	);
}

/**
 * Resolve a taxonomy term object from either a slug or numeric ID string.
 */
function pix_theme_resolve_term( string $value, string $taxonomy ): ?WP_Term {
	if ( '' === $value || ! taxonomy_exists( $taxonomy ) ) {
		return null;
	}
	if ( ctype_digit( $value ) ) {
		$term = get_term( (int) $value, $taxonomy );
		return ( $term instanceof WP_Term ) ? $term : null;
	}

	$term = get_term_by( 'slug', $value, $taxonomy );
	return ( $term instanceof WP_Term ) ? $term : null;
}

/**
 * Resolve human-readable display labels for active filter selections (nested maps for multi-select groups).
 *
 * @param array<string, mixed> $filters Canonical filter state.
 * @return array<string, mixed>
 */
function pix_theme_get_filter_display_labels( array $filters ): array {
	$labels = array(
		'origin'   => array(),
		'rating'   => array(),
		'category' => array(),
		'series'   => array(),
		'tag'      => array(),
		'author'   => '',
	);

	$origins_meta = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();
	foreach ( pix_theme_parse_filter_list( $filters['origin'] ?? array(), true ) as $slug ) {
		if ( 'all' === $slug ) {
			continue;
		}
		$labels['origin'][ $slug ] = isset( $origins_meta[ $slug ] ) ? (string) $origins_meta[ $slug ]['name'] : $slug;
	}

	$levels_meta = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
	foreach ( pix_theme_parse_filter_list( $filters['rating'] ?? array(), true ) as $slug ) {
		$labels['rating'][ $slug ] = isset( $levels_meta[ $slug ] ) ? (string) $levels_meta[ $slug ]['label'] : strtoupper( $slug );
	}

	foreach ( pix_theme_parse_filter_list( $filters['category'] ?? array(), false ) as $val ) {
		$term = pix_theme_resolve_term( $val, 'category' );
		if ( $term instanceof WP_Term ) {
			$labels['category'][ $val ] = $term->name;
		}
	}

	foreach ( pix_theme_parse_filter_list( $filters['series'] ?? array(), false ) as $val ) {
		$term = pix_theme_resolve_term( $val, 'pix_series' );
		if ( $term instanceof WP_Term ) {
			$labels['series'][ $val ] = $term->name;
		}
	}

	foreach ( pix_theme_parse_filter_list( $filters['tag'] ?? array(), false ) as $val ) {
		$term = pix_theme_resolve_term( $val, 'post_tag' );
		if ( $term instanceof WP_Term ) {
			$labels['tag'][ $val ] = $term->name;
		}
	}

	$author_id = absint( $filters['author'] ?? 0 );
	if ( $author_id > 0 ) {
		$author_name = get_the_author_meta( 'display_name', $author_id );
		if ( '' !== $author_name ) {
			$labels['author'] = $author_name;
		}
	}

	return $labels;
}

/**
 * Build a concise filter summary string (used by slideshow header and document title).
 *
 * @param array<string, mixed> $filters Canonical filter state.
 */
function pix_theme_build_filter_summary( array $filters ): string {
	$labels = pix_theme_get_filter_display_labels( $filters );
	$parts  = array();

	if ( ! empty( $labels['category'] ) ) {
		$parts[] = implode( ', ', array_values( $labels['category'] ) );
	}
	if ( ! empty( $labels['series'] ) ) {
		$parts[] = implode( ', ', array_values( $labels['series'] ) );
	}
	if ( ! empty( $labels['tag'] ) ) {
		$prefixed = array_map(
			static function ( string $name ): string {
				return '#' . $name;
			},
			array_values( $labels['tag'] )
		);
		$parts[]  = implode( ', ', $prefixed );
	}

	$search = trim( (string) ( $filters['s'] ?? '' ) );
	if ( '' !== $search ) {
		/* translators: %s: Search query */
		$parts[] = sprintf( __( 'Search: "%s"', 'pix-gallery' ), $search );
	}
	if ( '' !== $labels['author'] ) {
		$parts[] = $labels['author'];
	}
	$year = absint( $filters['year'] ?? 0 );
	if ( $year > 0 ) {
		$monthnum   = absint( $filters['monthnum'] ?? 0 );
		$day        = absint( $filters['day'] ?? 0 );
		$date_label = (string) $year;
		if ( $monthnum > 0 ) {
			$date_label .= '-' . str_pad( (string) $monthnum, 2, '0', STR_PAD_LEFT );
			if ( $day > 0 ) {
				$date_label .= '-' . str_pad( (string) $day, 2, '0', STR_PAD_LEFT );
			}
		}
		$parts[] = $date_label;
	}
	if ( ! empty( $labels['rating'] ) ) {
		$parts[] = implode( ', ', array_values( $labels['rating'] ) );
	}

	$origin_list = pix_theme_parse_filter_list( $filters['origin'] ?? array(), true );
	if ( ! empty( $labels['origin'] ) ) {
		$parts[] = implode( ', ', array_values( $labels['origin'] ) );
	} elseif ( empty( $origin_list ) && function_exists( 'pix_get_effective_prefs' ) ) {
		$prefs = pix_get_effective_prefs();
		if ( 'hide_ai' === $prefs['ai_filter'] ) {
			$parts[] = __( 'Non-AI', 'pix-gallery' );
		} elseif ( 'only_ai' === $prefs['ai_filter'] ) {
			$parts[] = __( 'AI-Generated', 'pix-gallery' );
		}
	}

	$sort      = (string) ( $filters['sort'] ?? 'newest' );
	$sort_opts = pix_theme_get_sort_options();
	if ( 'newest' !== $sort && isset( $sort_opts[ $sort ] ) ) {
		$parts[] = $sort_opts[ $sort ];
	}

	if ( empty( $parts ) ) {
		return function_exists( 'pix_get_effective_prefs' )
			? __( 'All Allowed', 'pix-gallery' )
			: __( 'All Artworks', 'pix-gallery' );
	}

	return implode( ' · ', $parts );
}

/**
 * Convert a mixed list of slugs/IDs into a deduplicated array of term slugs for OR tax_query matching.
 *
 * @param array<int, string> $values   Parsed filter values.
 * @param string             $taxonomy Taxonomy name.
 * @return array<int, string>
 */
function pix_theme_normalize_terms_to_slugs( array $values, string $taxonomy ): array {
	$slugs = array();
	$seen  = array();

	foreach ( $values as $val ) {
		if ( ctype_digit( $val ) ) {
			$term = pix_theme_resolve_term( $val, $taxonomy );
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$slug = $term->slug;
		} else {
			$slug = $val;
		}
		if ( '' !== $slug && ! isset( $seen[ $slug ] ) ) {
			$seen[ $slug ] = true;
			$slugs[]       = $slug;
		}
	}

	return $slugs;
}

/**
 * Build WP_Query arguments for both dynamic gallery filtering and slideshow pagination.
 * OR within each filter group (IN), AND across groups. Never reads $_GET.
 *
 * @param array<string, mixed> $filters  Canonical filter state.
 * @param int                  $per_page Posts per page.
 * @param int                  $paged    1-indexed page number (ignored when $offset is non-null).
 * @param int|null             $offset   Explicit offset override (used by slideshow pagination).
 * @return array<string, mixed>
 */
function pix_theme_build_gallery_query_args( array $filters, int $per_page, int $paged = 1, ?int $offset = null ): array {
	$origins_req = pix_theme_parse_filter_list( $filters['origin'] ?? array(), true );
	$ratings_req = pix_theme_parse_filter_list( $filters['rating'] ?? array(), true );
	$sort        = sanitize_key( (string) ( $filters['sort'] ?? 'newest' ) );
	$categories  = pix_theme_parse_filter_list( $filters['category'] ?? array(), false );
	$tags        = pix_theme_parse_filter_list( $filters['tag'] ?? array(), false );
	$series_list = pix_theme_parse_filter_list( $filters['series'] ?? array(), false );
	$search      = trim( (string) ( $filters['s'] ?? '' ) );
	$author      = absint( $filters['author'] ?? 0 );
	$year        = absint( $filters['year'] ?? 0 );
	$monthnum    = absint( $filters['monthnum'] ?? 0 );
	$day         = absint( $filters['day'] ?? 0 );

	$tax_clauses = array();

	if ( function_exists( 'pix_get_effective_prefs' ) ) {
		$prefs   = pix_get_effective_prefs();
		$levels  = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
		$origins = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();

		if ( ! empty( $prefs['disallowed_ratings'] ) ) {
			$tax_clauses[] = array(
				'taxonomy' => 'age_rating',
				'field'    => 'slug',
				'terms'    => $prefs['disallowed_ratings'],
				'operator' => 'NOT IN',
			);
		}

		if ( function_exists( 'pix_build_muted_tax_clauses' ) ) {
			foreach ( pix_build_muted_tax_clauses() as $muted_clause ) {
				$tax_clauses[] = $muted_clause;
			}
		}

		if ( ! empty( $ratings_req ) ) {
			$valid_req   = array();
			$allowed_req = array();
			foreach ( $ratings_req as $r_slug ) {
				if ( ! isset( $levels[ $r_slug ] ) ) {
					continue;
				}
				$valid_req[] = $r_slug;
				if ( in_array( $r_slug, $prefs['allowed_ratings'], true ) ) {
					$allowed_req[] = $r_slug;
				}
			}

			if ( ! empty( $allowed_req ) ) {
				$tax_clauses[] = array(
					'taxonomy' => 'age_rating',
					'field'    => 'slug',
					'terms'    => $allowed_req,
					'operator' => 'IN',
				);
			} elseif ( ! empty( $valid_req ) ) {
				// All requested valid ratings are disallowed: return zero posts without leaking.
				$tax_clauses[] = array(
					'taxonomy' => 'age_rating',
					'field'    => 'slug',
					'terms'    => array( '__pix_blocked__' ),
					'operator' => 'IN',
				);
			}
		}

		if ( in_array( 'all', $origins_req, true ) ) {
			// Explicitly show all origins for this view.
		} else {
			$valid_origins = array_values(
				array_filter(
					$origins_req,
					static function ( string $o_slug ) use ( $origins ): bool {
						return isset( $origins[ $o_slug ] );
					}
				)
			);
			if ( ! empty( $valid_origins ) ) {
				$tax_clauses[] = array(
					'taxonomy' => 'ai_origin',
					'field'    => 'slug',
					'terms'    => $valid_origins,
					'operator' => 'IN',
				);
			} elseif ( empty( $origins_req ) ) {
				if ( 'hide_ai' === $prefs['ai_filter'] ) {
					$tax_clauses[] = array(
						'taxonomy' => 'ai_origin',
						'field'    => 'slug',
						'terms'    => array( 'ai-generated' ),
						'operator' => 'NOT IN',
					);
				} elseif ( 'only_ai' === $prefs['ai_filter'] ) {
					$tax_clauses[] = array(
						'taxonomy' => 'ai_origin',
						'field'    => 'slug',
						'terms'    => array( 'ai-generated' ),
						'operator' => 'IN',
					);
				}
			}
		}
	}

	$query_args = pix_theme_apply_sort_args(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
			'posts_per_page'      => max( 1, $per_page ),
		),
		$sort
	);

	if ( null !== $offset ) {
		$query_args['offset'] = max( 0, $offset );
	} else {
		$query_args['paged'] = max( 1, $paged );
	}

	if ( ! empty( $categories ) ) {
		$cat_slugs = pix_theme_normalize_terms_to_slugs( $categories, 'category' );
		if ( ! empty( $cat_slugs ) ) {
			$tax_clauses[] = array(
				'taxonomy' => 'category',
				'field'    => 'slug',
				'terms'    => $cat_slugs,
				'operator' => 'IN',
			);
		}
	}

	if ( ! empty( $tags ) ) {
		$tag_slugs = pix_theme_normalize_terms_to_slugs( $tags, 'post_tag' );
		if ( ! empty( $tag_slugs ) ) {
			$tax_clauses[] = array(
				'taxonomy' => 'post_tag',
				'field'    => 'slug',
				'terms'    => $tag_slugs,
				'operator' => 'IN',
			);
		}
	}

	if ( ! empty( $series_list ) && taxonomy_exists( 'pix_series' ) ) {
		$series_slugs = pix_theme_normalize_terms_to_slugs( $series_list, 'pix_series' );
		if ( ! empty( $series_slugs ) ) {
			$tax_clauses[] = array(
				'taxonomy' => 'pix_series',
				'field'    => 'slug',
				'terms'    => $series_slugs,
				'operator' => 'IN',
			);
		}
	}

	if ( ! empty( $tax_clauses ) ) {
		$query_args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_clauses );
	}
	if ( '' !== $search ) {
		$query_args['s'] = $search;
	}
	if ( $author > 0 ) {
		$query_args['author'] = $author;
	}
	if ( $year > 0 ) {
		$query_args['year'] = $year;
	}
	if ( $monthnum > 0 ) {
		$query_args['monthnum'] = $monthnum;
	}
	if ( $day > 0 ) {
		$query_args['day'] = $day;
	}

	return $query_args;
}

/**
 * Build a clean, reload-safe URL representing a given multi-select filter state and page number.
 *
 * @param array<string, mixed> $filters Canonical filter state.
 * @param int|null             $page    Optional page override.
 */
function pix_theme_build_gallery_url( array $filters, ?int $page = null ): string {
	$categories  = pix_theme_parse_filter_list( $filters['category'] ?? array(), false );
	$tags        = pix_theme_parse_filter_list( $filters['tag'] ?? array(), false );
	$series_list = pix_theme_parse_filter_list( $filters['series'] ?? array(), false );
	$origins     = pix_theme_parse_filter_list( $filters['origin'] ?? array(), true );
	$ratings     = pix_theme_parse_filter_list( $filters['rating'] ?? array(), true );
	$search      = trim( (string) ( $filters['s'] ?? '' ) );
	$author      = absint( $filters['author'] ?? 0 );
	$year        = absint( $filters['year'] ?? 0 );
	$monthnum    = absint( $filters['monthnum'] ?? 0 );
	$day         = absint( $filters['day'] ?? 0 );
	$sort        = sanitize_key( (string) ( $filters['sort'] ?? 'newest' ) );
	$paged       = ( null !== $page ) ? max( 1, $page ) : max( 1, absint( $filters['paged'] ?? 1 ) );

	$primary_count = count( $categories )
		+ count( $tags )
		+ count( $series_list )
		+ ( '' !== $search ? 1 : 0 )
		+ ( $author > 0 ? 1 : 0 )
		+ ( $year > 0 ? 1 : 0 );

	$base   = home_url( '/' );
	$params = array();

	if ( 1 === $primary_count && 1 === count( $categories ) ) {
		$term = pix_theme_resolve_term( $categories[0], 'category' );
		$link = ( $term instanceof WP_Term ) ? get_category_link( $term ) : null;
		if ( is_string( $link ) && '' !== $link ) {
			$base = $link;
		} else {
			$params['category_name'] = $categories[0];
		}
	} elseif ( 1 === $primary_count && 1 === count( $tags ) ) {
		$term = pix_theme_resolve_term( $tags[0], 'post_tag' );
		$link = ( $term instanceof WP_Term ) ? get_tag_link( $term ) : null;
		if ( is_string( $link ) && '' !== $link ) {
			$base = $link;
		} else {
			$params['tag'] = $tags[0];
		}
	} elseif ( 1 === $primary_count && 1 === count( $series_list ) && taxonomy_exists( 'pix_series' ) ) {
		$term = pix_theme_resolve_term( $series_list[0], 'pix_series' );
		$link = ( $term instanceof WP_Term ) ? get_term_link( $term ) : null;
		if ( is_string( $link ) && '' !== $link ) {
			$base = $link;
		} else {
			$params['pix_series'] = $series_list[0];
		}
	} else {
		if ( ! empty( $categories ) ) {
			$params['category_name'] = implode( ',', pix_theme_normalize_terms_to_slugs( $categories, 'category' ) );
		}
		if ( ! empty( $tags ) ) {
			$params['tag'] = implode( ',', pix_theme_normalize_terms_to_slugs( $tags, 'post_tag' ) );
		}
		if ( ! empty( $series_list ) && taxonomy_exists( 'pix_series' ) ) {
			$params['pix_series'] = implode( ',', pix_theme_normalize_terms_to_slugs( $series_list, 'pix_series' ) );
		}
		if ( '' !== $search ) {
			$params['s'] = $search;
		}
		if ( $author > 0 ) {
			$params['author'] = $author;
		}
		if ( $year > 0 ) {
			$params['year'] = $year;
			if ( $monthnum > 0 ) {
				$params['monthnum'] = $monthnum;
				if ( $day > 0 ) {
					$params['day'] = $day;
				}
			}
		}
	}

	$default_ai = function_exists( 'pix_get_effective_prefs' ) ? (string) pix_get_effective_prefs()['ai_filter'] : 'all';
	if ( ! empty( $origins ) && ! ( 1 === count( $origins ) && 'all' === $origins[0] && 'all' === $default_ai ) ) {
		$params['origin'] = implode( ',', $origins );
	}
	if ( ! empty( $ratings ) ) {
		$params['rating'] = implode( ',', $ratings );
	}
	if ( '' !== $sort && 'newest' !== $sort ) {
		$params['sort'] = $sort;
	}
	if ( $paged > 1 ) {
		$params['paged'] = $paged;
	}

	if ( empty( $params ) ) {
		return $base;
	}

	// Keep readable literal commas in multi-select query strings.
	$url = (string) add_query_arg( $params, $base );
	return str_ireplace( '%2C', ',', $url );
}

/**
 * Render numeric gallery pagination with real hrefs and data-pix-page attributes.
 *
 * @param array<string, mixed> $filters Canonical filter state.
 */
function pix_theme_render_gallery_pagination( int $current_page, int $total_pages, array $filters ): string {
	if ( $total_pages <= 1 ) {
		return '';
	}

	$current_page = max( 1, min( $total_pages, $current_page ) );
	$mid_size     = 2;
	$items        = array();

	if ( $current_page > 1 ) {
		$prev_page = $current_page - 1;
		$items[]   = sprintf(
			'<a class="prev page-numbers" href="%s" data-pix-page="%d">&lsaquo; %s</a>',
			esc_url( pix_theme_build_gallery_url( $filters, $prev_page ) ),
			$prev_page,
			esc_html__( 'Prev', 'pix-gallery' )
		);
	}

	$dots_before = false;
	for ( $i = 1; $i <= $total_pages; $i++ ) {
		$show = ( 1 === $i || $total_pages === $i || abs( $i - $current_page ) <= $mid_size );
		if ( ! $show ) {
			if ( ! $dots_before ) {
				$items[]     = '<span class="page-numbers dots">&hellip;</span>';
				$dots_before = true;
			}
			continue;
		}
		$dots_before = false;

		if ( $i === $current_page ) {
			$items[] = sprintf( '<span aria-current="page" class="page-numbers current">%d</span>', $i );
		} else {
			$items[] = sprintf(
				'<a class="page-numbers" href="%s" data-pix-page="%d">%d</a>',
				esc_url( pix_theme_build_gallery_url( $filters, $i ) ),
				$i,
				$i
			);
		}
	}

	if ( $current_page < $total_pages ) {
		$next_page = $current_page + 1;
		$items[]   = sprintf(
			'<a class="next page-numbers" href="%s" data-pix-page="%d">%s &rsaquo;</a>',
			esc_url( pix_theme_build_gallery_url( $filters, $next_page ) ),
			$next_page,
			esc_html__( 'Next', 'pix-gallery' )
		);
	}

	return '<nav class="pix-pagination" aria-label="' . esc_attr__( 'Gallery pagination', 'pix-gallery' ) . '"><div class="nav-links">' . implode( "\n", $items ) . '</div></nav>';
}

/**
 * Render the optional archive/search heading above the filter bar.
 *
 * @param array<string, mixed> $filters     Canonical filter state.
 * @param int                  $total_posts Matching post count.
 */
function pix_theme_render_archive_header_html( array $filters, int $total_posts ): string {
	$search      = trim( (string) ( $filters['s'] ?? '' ) );
	$categories  = pix_theme_parse_filter_list( $filters['category'] ?? array(), false );
	$series_list = pix_theme_parse_filter_list( $filters['series'] ?? array(), false );
	$tags        = pix_theme_parse_filter_list( $filters['tag'] ?? array(), false );
	$author      = absint( $filters['author'] ?? 0 );
	$year        = absint( $filters['year'] ?? 0 );

	$count_label = sprintf(
		/* translators: %d: Result count */
		_n( '%d artwork', '%d artworks', $total_posts, 'pix-gallery' ),
		$total_posts
	);

	if ( '' !== $search ) {
		return sprintf(
			'<div class="pix-archive-header"><h1 class="pix-archive-title">%s</h1><span class="pix-archive-count">%s</span></div>',
			/* translators: %s: Search query */
			esc_html( sprintf( __( 'Search: "%s"', 'pix-gallery' ), $search ) ),
			esc_html( $count_label )
		);
	}

	$primary_tax_count = count( $categories )
		+ count( $series_list )
		+ count( $tags )
		+ ( $author > 0 ? 1 : 0 )
		+ ( $year > 0 ? 1 : 0 );

	if ( 1 !== $primary_tax_count ) {
		return '';
	}

	$title = '';
	$desc  = '';

	if ( 1 === count( $categories ) ) {
		$term = pix_theme_resolve_term( $categories[0], 'category' );
		if ( $term instanceof WP_Term ) {
			/* translators: %s: Category name */
			$title = sprintf( __( 'Category: %s', 'pix-gallery' ), $term->name );
			$desc  = trim( wp_strip_all_tags( $term->description ) );
		}
	} elseif ( 1 === count( $series_list ) ) {
		$term = pix_theme_resolve_term( $series_list[0], 'pix_series' );
		if ( $term instanceof WP_Term ) {
			/* translators: %s: Series name */
			$title = sprintf( __( 'Series: %s', 'pix-gallery' ), $term->name );
			$desc  = trim( wp_strip_all_tags( $term->description ) );
		}
	} elseif ( 1 === count( $tags ) ) {
		$term = pix_theme_resolve_term( $tags[0], 'post_tag' );
		if ( $term instanceof WP_Term ) {
			$title = '#' . $term->name;
			$desc  = trim( wp_strip_all_tags( $term->description ) );
		}
	} elseif ( $author > 0 ) {
		$author_name = get_the_author_meta( 'display_name', $author );
		if ( '' !== $author_name ) {
			/* translators: %s: Author name */
			$title = sprintf( __( 'Author: %s', 'pix-gallery' ), $author_name );
		}
	} elseif ( $year > 0 ) {
		$monthnum = absint( $filters['monthnum'] ?? 0 );
		$day      = absint( $filters['day'] ?? 0 );
		$label    = (string) $year;
		if ( $monthnum > 0 ) {
			$label .= '-' . str_pad( (string) $monthnum, 2, '0', STR_PAD_LEFT );
			if ( $day > 0 ) {
				$label .= '-' . str_pad( (string) $day, 2, '0', STR_PAD_LEFT );
			}
		}
		$title = $label;
	}

	if ( '' === $title ) {
		return '';
	}

	$html = '<div class="pix-archive-header"><h1 class="pix-archive-title">' . esc_html( $title ) . '</h1>';
	if ( '' !== $desc ) {
		$html .= '<div class="pix-archive-desc">' . esc_html( $desc ) . '</div>';
	}
	$html .= '</div>';

	return $html;
}

/**
 * Render the gallery results HTML (restricted notice, artwork grid + pagination, or empty state).
 *
 * @param array<string, mixed> $filters       Canonical filter state.
 * @param string               $canonical_url Canonical gallery URL for guest sign-in redirects.
 */
function pix_theme_render_gallery_results_html( WP_Query $q, array $filters, ?string $restricted_rating, string $canonical_url = '' ): string {
	if ( null !== $restricted_rating && function_exists( 'pix_render_restricted_notice' ) ) {
		return pix_render_restricted_notice( $restricted_rating, 'archive', $canonical_url );
	}

	if ( ! $q->have_posts() ) {
		ob_start();
		?>
		<div class="pix-empty-state">
			<h2><?php esc_html_e( 'No artworks match this view', 'pix-gallery' ); ?></h2>
			<p><?php esc_html_e( 'Try clearing your filters or adjusting your content rating preferences.', 'pix-gallery' ); ?></p>
			<div class="pix-prefs-actions" style="justify-content:center;">
				<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" data-pix-clear-filters><?php esc_html_e( 'View All Artworks', 'pix-gallery' ); ?></a>
				<a class="pix-btn pix-btn-secondary" href="<?php echo esc_url( pix_theme_get_preferences_url() ); ?>"><?php esc_html_e( 'Preferences', 'pix-gallery' ); ?></a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	global $wp_query;
	$prev_wp_query = $wp_query;
	$wp_query      = $q; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

	$q->rewind_posts();
	ob_start();
	?>
	<section class="pix-grid" aria-label="<?php esc_attr_e( 'Artwork gallery', 'pix-gallery' ); ?>">
		<?php
		while ( $q->have_posts() ) :
			$q->the_post();
			get_template_part( 'template-parts/artwork-card' );
		endwhile;
		?>
	</section>
	<?php
	$current_page = max( 1, absint( $filters['paged'] ?? 1 ) );
	echo pix_theme_render_gallery_pagination( $current_page, (int) $q->max_num_pages, $filters ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	$html = (string) ob_get_clean();

	wp_reset_postdata();
	$wp_query = $prev_wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

	return $html;
}

/**
 * Register REST route: GET /wp-json/pix-gallery/v1/gallery.
 */
function pix_theme_register_gallery_rest_route(): void {
	$sanitize_key_list = static function ( $val ): string {
		return implode( ',', pix_theme_parse_filter_list( $val, true ) );
	};
	$sanitize_term_list = static function ( $val ): string {
		return implode( ',', pix_theme_parse_filter_list( $val, false ) );
	};

	register_rest_route(
		'pix-gallery/v1',
		'/gallery',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
			'callback'            => 'pix_theme_rest_get_gallery',
			'args'                => array(
				'origin'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => $sanitize_key_list,
				),
				'rating'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => $sanitize_key_list,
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
					'sanitize_callback' => $sanitize_term_list,
				),
				'tag'      => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => $sanitize_term_list,
				),
				'series'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => $sanitize_term_list,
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
				'paged'    => array(
					'type'              => 'integer',
					'default'           => 1,
					'sanitize_callback' => static function ( $val ): int {
						return max( 1, absint( $val ) ?: 1 );
					},
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'pix_theme_register_gallery_rest_route' );

/**
 * Compute (and cache per generation + viewer bucket) a full gallery listing bundle.
 *
 * @param array<string, mixed> $filters        Canonical filter state.
 * @param WP_Query|null        $existing_query Optional already-executed main WP_Query to avoid re-querying on cache miss.
 * @return array<string, mixed>
 */
function pix_theme_get_gallery_view_bundle( array $filters, ?WP_Query $existing_query = null ): array {
	$canonical = array(
		'origin'   => pix_theme_parse_filter_list( $filters['origin'] ?? array(), true ),
		'rating'   => pix_theme_parse_filter_list( $filters['rating'] ?? array(), true ),
		'sort'     => in_array( sanitize_key( (string) ( $filters['sort'] ?? 'newest' ) ), pix_theme_valid_sorts(), true ) ? sanitize_key( (string) ( $filters['sort'] ?? 'newest' ) ) : 'newest',
		'category' => pix_theme_parse_filter_list( $filters['category'] ?? array(), false ),
		'tag'      => pix_theme_parse_filter_list( $filters['tag'] ?? array(), false ),
		'series'   => pix_theme_parse_filter_list( $filters['series'] ?? array(), false ),
		's'        => trim( (string) ( $filters['s'] ?? '' ) ),
		'author'   => absint( $filters['author'] ?? 0 ),
		'year'     => absint( $filters['year'] ?? 0 ),
		'monthnum' => absint( $filters['monthnum'] ?? 0 ),
		'day'      => absint( $filters['day'] ?? 0 ),
		'paged'    => max( 1, absint( $filters['paged'] ?? 1 ) ),
	);
	// Random order rotates with the seed window; keep it in the cache key (and echoed filters) so entries never go stale.
	if ( 'random' === $canonical['sort'] ) {
		$canonical['seed'] = pix_theme_get_random_seed();
	}

	$t0         = microtime( true );
	$bucket     = function_exists( 'pix_theme_get_viewer_cache_bucket' ) ? pix_theme_get_viewer_cache_bucket() : 'default';
	$filter_key = sha1( (string) wp_json_encode( $canonical ) );
	$cache_key  = 'gallery_bundle:' . $bucket . ':' . $filter_key;

	if ( function_exists( 'pix_theme_cache_get' ) ) {
		$hit    = false;
		$cached = pix_theme_cache_get( $cache_key, $hit, 'gallery' );
		if ( $hit && is_array( $cached ) ) {
			if ( function_exists( 'pix_theme_record_cache_timing' ) ) {
				pix_theme_record_cache_timing( true, ( microtime( true ) - $t0 ) * 1000 );
			}
			$cached['_cacheHit'] = true;
			return $cached;
		}
	}

	$restricted_rating = null;
	if ( ! empty( $canonical['rating'] ) && function_exists( 'pix_get_effective_prefs' ) ) {
		$prefs   = pix_get_effective_prefs();
		$levels  = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
		$valid   = array();
		$allowed = array();
		$first_n = null;

		foreach ( $canonical['rating'] as $slug ) {
			if ( ! isset( $levels[ $slug ] ) ) {
				continue;
			}
			$valid[] = $slug;
			if ( in_array( $slug, $prefs['disallowed_ratings'], true ) ) {
				if ( null === $first_n ) {
					$first_n = $slug;
				}
			} elseif ( in_array( $slug, $prefs['allowed_ratings'], true ) ) {
				$allowed[] = $slug;
			}
		}

		if ( ! empty( $valid ) && empty( $allowed ) && null !== $first_n ) {
			$restricted_rating = $first_n;
		}
	}

	if ( $existing_query instanceof WP_Query ) {
		$q = $existing_query;
	} else {
		$per_page = max( 1, (int) get_option( 'posts_per_page', 10 ) );
		$args     = pix_theme_build_gallery_query_args( $canonical, $per_page, (int) $canonical['paged'] );
		$q        = new WP_Query( $args );
	}

	$url         = pix_theme_build_gallery_url( $canonical, (int) $canonical['paged'] );
	$grid_html   = pix_theme_render_gallery_results_html( $q, $canonical, $restricted_rating, $url );
	$header_html = pix_theme_render_archive_header_html( $canonical, (int) $q->found_posts );
	$labels      = pix_theme_get_filter_display_labels( $canonical );

	$site_name = wp_strip_all_tags( get_bloginfo( 'name' ) );
	$summary   = pix_theme_build_filter_summary( $canonical );
	$doc_title = ( '' !== $summary && 'All Allowed' !== $summary && 'All Artworks' !== $summary )
		? ( $summary . ' – ' . $site_name )
		: $site_name;

	$slides = array();
	if ( null === $restricted_rating && function_exists( 'pix_theme_collect_post_slideshow_items' ) && is_array( $q->posts ) ) {
		foreach ( $q->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			foreach ( pix_theme_collect_post_slideshow_items( $post ) as $item ) {
				$slides[] = $item;
			}
		}
	}

	$slideshow_ctx = function_exists( 'pix_theme_build_slideshow_context_from_query' )
		? pix_theme_build_slideshow_context_from_query( $canonical, $q )
		: array();

	$bundle = array(
		'gridHtml'          => $grid_html,
		'archiveHeaderHtml' => $header_html,
		'totalPosts'        => (int) $q->found_posts,
		'totalPages'        => (int) $q->max_num_pages,
		'paged'             => (int) $canonical['paged'],
		'isRestricted'      => null !== $restricted_rating,
		'filters'           => $canonical,
		'labels'            => $labels,
		'url'               => $url,
		'documentTitle'     => $doc_title,
		'slideshow'         => array(
			'context'       => $slideshow_ctx,
			'initialSlides' => $slides,
		),
	);

	if ( function_exists( 'pix_theme_cache_set' ) ) {
		pix_theme_cache_set( $cache_key, $bundle, null, 'gallery' );
	}
	if ( function_exists( 'pix_theme_record_cache_timing' ) ) {
		pix_theme_record_cache_timing( false, ( microtime( true ) - $t0 ) * 1000 );
	}

	$bundle['_cacheHit'] = false;

	return $bundle;
}

/**
 * Memoized bundle accessor for the current main gallery page (shared by wp_enqueue_scripts and index.php).
 *
 * @return array<string, mixed>
 */
function pix_theme_get_current_page_gallery_bundle(): array {
	static $bundle = null;
	if ( is_array( $bundle ) ) {
		return $bundle;
	}

	global $wp_query;
	$filters = pix_theme_get_current_filter_state();
	$bundle  = pix_theme_get_gallery_view_bundle( $filters, ( $wp_query instanceof WP_Query ) ? $wp_query : null );

	return $bundle;
}

/**
 * Handle GET /wp-json/pix-gallery/v1/gallery for zero-reload multi-select filtering and pagination.
 */
function pix_theme_rest_get_gallery( WP_REST_Request $request ): WP_REST_Response {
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
		'paged'    => max( 1, (int) $request->get_param( 'paged' ) ),
	);

	$bundle                    = pix_theme_get_gallery_view_bundle( $filters );
	$cache_hit                 = ! empty( $bundle['_cacheHit'] );
	$gen                       = function_exists( 'pix_theme_get_cache_generation' ) ? pix_theme_get_cache_generation() : 1;
	$bundle['cacheGeneration'] = $gen;
	unset( $bundle['_cacheHit'] );

	if ( function_exists( 'pix_theme_send_private_etag_rest_response' ) ) {
		$bucket    = function_exists( 'pix_theme_get_viewer_cache_bucket' ) ? pix_theme_get_viewer_cache_bucket() : 'default';
		$etag_seed = $gen . ':' . $bucket . ':' . (string) wp_json_encode( $bundle['filters'] );
		return pix_theme_send_private_etag_rest_response( $request, $bundle, $etag_seed, $cache_hit );
	}

	$response = new WP_REST_Response( $bundle, 200 );
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
	$response->header( 'Vary', 'Cookie' );

	return $response;
}

/**
 * Determine whether the current user is allowed to move published artworks to Trash.
 */
function pix_theme_current_user_can_trash_artwork( ?int $post_id = null ): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}

	if ( function_exists( 'pix_current_user_can_trash_published' ) ) {
		if ( ! pix_current_user_can_trash_published() ) {
			return false;
		}
		if ( null !== $post_id && $post_id > 0 ) {
			return current_user_can( 'delete_post', $post_id );
		}
		return true;
	}

	if ( ! ( current_user_can( 'manage_options' ) || current_user_can( 'delete_others_posts' ) ) ) {
		return false;
	}

	if ( null !== $post_id && $post_id > 0 ) {
		return current_user_can( 'delete_post', $post_id );
	}

	return true;
}

/**
 * Register REST route: POST /wp-json/pix-gallery/v1/artwork/trash.
 */
function pix_theme_register_trash_rest_route(): void {
	register_rest_route(
		'pix-gallery/v1',
		'/artwork/trash',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => static function (): bool {
				return pix_theme_current_user_can_trash_artwork();
			},
			'args'                => array(
				'post_id' => array(
					'required'          => true,
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
					'validate_callback' => static function ( $val ): bool {
						return absint( $val ) > 0;
					},
				),
			),
			'callback'            => 'pix_theme_rest_trash_artwork',
		)
	);
}
add_action( 'rest_api_init', 'pix_theme_register_trash_rest_route' );

/**
 * Move a single artwork post to WordPress Trash (reversible).
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_theme_rest_trash_artwork( WP_REST_Request $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	$post    = get_post( $post_id );

	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return new WP_Error(
			'pix_artwork_not_found',
			__( 'Artwork not found.', 'pix-gallery' ),
			array( 'status' => 404 )
		);
	}

	if ( ! pix_theme_current_user_can_trash_artwork( $post_id ) ) {
		return new WP_Error(
			'pix_forbidden',
			__( 'You do not have permission to move this artwork to Trash.', 'pix-gallery' ),
			array( 'status' => 403 )
		);
	}

	if ( 'trash' !== $post->post_status ) {
		$trashed = wp_trash_post( $post_id );
		if ( ! $trashed ) {
			return new WP_Error(
				'pix_trash_failed',
				__( 'Failed to move artwork to Trash.', 'pix-gallery' ),
				array( 'status' => 500 )
			);
		}
	}

	$response = new WP_REST_Response(
		array(
			'trashed'  => true,
			'postId'   => $post_id,
			'title'    => wp_strip_all_tags( $post->post_title ),
			'trashUrl' => esc_url_raw( admin_url( 'edit.php?post_status=trash&post_type=post' ) ),
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );

	return $response;
}
