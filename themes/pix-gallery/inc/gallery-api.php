<?php
/**
 * Dynamic gallery query builder, HTML partial renderers, and REST endpoint.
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
 * Normalize a term filter value (accepts slug or numeric term ID string).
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
 * Capture the canonical current filter state from WP_Query and URL query parameters.
 *
 * @return array<string, mixed>
 */
function pix_theme_get_current_filter_state(): array {
	// Keep '' distinct from 'all' so a user's default ai_filter preference still applies when unset.
	$origin = isset( $_GET['origin'] ) ? sanitize_key( wp_unslash( $_GET['origin'] ) ) : '';
	if ( '' === $origin && is_tax( 'ai_origin' ) ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$origin = sanitize_key( $obj->slug );
		}
	}

	$rating = isset( $_GET['rating'] ) ? sanitize_key( wp_unslash( $_GET['rating'] ) ) : '';
	if ( '' === $rating && is_tax( 'age_rating' ) ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$rating = sanitize_key( $obj->slug );
		}
	}

	$sort = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'newest';
	if ( ! in_array( $sort, array( 'newest', 'oldest', 'title' ), true ) ) {
		$sort = 'newest';
	}

	$category = '';
	$cat_name = trim( (string) get_query_var( 'category_name' ) );
	if ( '' !== $cat_name ) {
		$segments = array_filter( explode( '/', $cat_name ) );
		$category = sanitize_title( (string) end( $segments ) );
	}
	if ( '' === $category ) {
		$cat_id = absint( get_query_var( 'cat' ) );
		if ( $cat_id > 0 ) {
			$cat_term = get_category( $cat_id );
			if ( $cat_term instanceof WP_Term ) {
				$category = $cat_term->slug;
			}
		}
	}
	if ( '' === $category && is_category() ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$category = $obj->slug;
		}
	}

	$tag     = '';
	$tag_var = trim( (string) get_query_var( 'tag' ) );
	if ( '' !== $tag_var ) {
		$tag = sanitize_title( $tag_var );
	}
	if ( '' === $tag && is_tag() ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			$tag = $obj->slug;
		}
	}

	$series = '';
	if ( taxonomy_exists( 'pix_series' ) ) {
		$series_var = trim( (string) get_query_var( 'pix_series' ) );
		if ( '' !== $series_var ) {
			$series = sanitize_title( $series_var );
		}
		if ( '' === $series && is_tax( 'pix_series' ) ) {
			$obj = get_queried_object();
			if ( $obj instanceof WP_Term ) {
				$series = $obj->slug;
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
 * Resolve human-readable display labels for active filter keys.
 *
 * @param array<string, mixed> $filters Canonical filter state.
 * @return array<string, string>
 */
function pix_theme_get_filter_display_labels( array $filters ): array {
	$labels = array();

	$origin = (string) ( $filters['origin'] ?? '' );
	if ( '' !== $origin && 'all' !== $origin ) {
		$origins          = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();
		$labels['origin'] = isset( $origins[ $origin ] ) ? (string) $origins[ $origin ]['name'] : $origin;
	}

	$rating = (string) ( $filters['rating'] ?? '' );
	if ( '' !== $rating ) {
		$levels           = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
		$labels['rating'] = isset( $levels[ $rating ] ) ? (string) $levels[ $rating ]['label'] : strtoupper( $rating );
	}

	$cat_term = pix_theme_resolve_term( (string) ( $filters['category'] ?? '' ), 'category' );
	if ( $cat_term instanceof WP_Term ) {
		$labels['category'] = $cat_term->name;
	}

	$series_term = pix_theme_resolve_term( (string) ( $filters['series'] ?? '' ), 'pix_series' );
	if ( $series_term instanceof WP_Term ) {
		$labels['series'] = $series_term->name;
	}

	$tag_term = pix_theme_resolve_term( (string) ( $filters['tag'] ?? '' ), 'post_tag' );
	if ( $tag_term instanceof WP_Term ) {
		$labels['tag'] = $tag_term->name;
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
 * Build a concise filter summary string (used by slideshow header).
 *
 * @param array<string, mixed> $filters Canonical filter state.
 */
function pix_theme_build_filter_summary( array $filters ): string {
	$labels = pix_theme_get_filter_display_labels( $filters );
	$parts  = array();

	if ( ! empty( $labels['category'] ) ) {
		$parts[] = $labels['category'];
	}
	if ( ! empty( $labels['series'] ) ) {
		$parts[] = $labels['series'];
	}
	if ( ! empty( $labels['tag'] ) ) {
		$parts[] = '#' . $labels['tag'];
	}
	$search = trim( (string) ( $filters['s'] ?? '' ) );
	if ( '' !== $search ) {
		/* translators: %s: Search query */
		$parts[] = sprintf( __( 'Search: "%s"', 'pix-gallery' ), $search );
	}
	if ( ! empty( $labels['author'] ) ) {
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
		$parts[] = $labels['rating'];
	}

	$origin = (string) ( $filters['origin'] ?? '' );
	if ( ! empty( $labels['origin'] ) ) {
		$parts[] = $labels['origin'];
	} elseif ( '' === $origin && function_exists( 'pix_get_effective_prefs' ) ) {
		$prefs = pix_get_effective_prefs();
		if ( 'hide_ai' === $prefs['ai_filter'] ) {
			$parts[] = __( 'Non-AI', 'pix-gallery' );
		} elseif ( 'only_ai' === $prefs['ai_filter'] ) {
			$parts[] = __( 'AI-Generated', 'pix-gallery' );
		}
	}

	$sort = (string) ( $filters['sort'] ?? 'newest' );
	if ( 'oldest' === $sort ) {
		$parts[] = __( 'Oldest', 'pix-gallery' );
	} elseif ( 'title' === $sort ) {
		$parts[] = __( 'Title A–Z', 'pix-gallery' );
	}

	if ( empty( $parts ) ) {
		return function_exists( 'pix_get_effective_prefs' )
			? __( 'All Allowed', 'pix-gallery' )
			: __( 'All Artworks', 'pix-gallery' );
	}

	return implode( ' · ', $parts );
}

/**
 * Build WP_Query arguments for both dynamic gallery filtering and slideshow pagination.
 * Never reads $_GET; strictly uses $filters + server-side effective rating preferences.
 *
 * @param array<string, mixed> $filters  Canonical filter state.
 * @param int                  $per_page Posts per page.
 * @param int                  $paged    1-indexed page number (ignored when $offset is non-null).
 * @param int|null             $offset   Explicit offset override (used by slideshow pagination).
 * @return array<string, mixed>
 */
function pix_theme_build_gallery_query_args( array $filters, int $per_page, int $paged = 1, ?int $offset = null ): array {
	$origin   = sanitize_key( (string) ( $filters['origin'] ?? '' ) );
	$rating   = sanitize_key( (string) ( $filters['rating'] ?? '' ) );
	$sort     = sanitize_key( (string) ( $filters['sort'] ?? 'newest' ) );
	$category = pix_theme_sanitize_term_filter( $filters['category'] ?? '' );
	$tag      = pix_theme_sanitize_term_filter( $filters['tag'] ?? '' );
	$series   = pix_theme_sanitize_term_filter( $filters['series'] ?? '' );
	$search   = trim( (string) ( $filters['s'] ?? '' ) );
	$author   = absint( $filters['author'] ?? 0 );
	$year     = absint( $filters['year'] ?? 0 );
	$monthnum = absint( $filters['monthnum'] ?? 0 );
	$day      = absint( $filters['day'] ?? 0 );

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

		if ( '' !== $rating ) {
			if ( isset( $levels[ $rating ] ) && in_array( $rating, $prefs['allowed_ratings'], true ) ) {
				$tax_clauses[] = array(
					'taxonomy' => 'age_rating',
					'field'    => 'slug',
					'terms'    => array( $rating ),
					'operator' => 'IN',
				);
			} else {
				// Disallowed or unknown rating requested: return zero posts without leaking.
				$tax_clauses[] = array(
					'taxonomy' => 'age_rating',
					'field'    => 'slug',
					'terms'    => array( '__pix_blocked__' ),
					'operator' => 'IN',
				);
			}
		}

		if ( 'all' === $origin ) {
			// Explicitly show all origins for this view.
		} elseif ( '' !== $origin && isset( $origins[ $origin ] ) ) {
			$tax_clauses[] = array(
				'taxonomy' => 'ai_origin',
				'field'    => 'slug',
				'terms'    => array( $origin ),
				'operator' => 'IN',
			);
		} elseif ( '' === $origin ) {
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

	$query_args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'ignore_sticky_posts' => true,
		'posts_per_page'      => max( 1, $per_page ),
		'orderby'             => 'title' === $sort ? 'title' : 'date',
		'order'               => ( 'oldest' === $sort || 'title' === $sort ) ? 'ASC' : 'DESC',
	);

	if ( null !== $offset ) {
		$query_args['offset'] = max( 0, $offset );
	} else {
		$query_args['paged'] = max( 1, $paged );
	}

	if ( '' !== $category ) {
		if ( ctype_digit( $category ) ) {
			$query_args['cat'] = (int) $category;
		} else {
			$tax_clauses[] = array(
				'taxonomy' => 'category',
				'field'    => 'slug',
				'terms'    => array( $category ),
				'operator' => 'IN',
			);
		}
	}

	if ( '' !== $tag ) {
		if ( ctype_digit( $tag ) ) {
			$query_args['tag_id'] = (int) $tag;
		} else {
			$tax_clauses[] = array(
				'taxonomy' => 'post_tag',
				'field'    => 'slug',
				'terms'    => array( $tag ),
				'operator' => 'IN',
			);
		}
	}

	if ( '' !== $series && taxonomy_exists( 'pix_series' ) ) {
		$tax_clauses[] = array(
			'taxonomy' => 'pix_series',
			'field'    => ctype_digit( $series ) ? 'term_id' : 'slug',
			'terms'    => array( ctype_digit( $series ) ? (int) $series : $series ),
			'operator' => 'IN',
		);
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
 * Build a clean, reload-safe URL representing a given filter state and page number.
 *
 * @param array<string, mixed> $filters Canonical filter state.
 * @param int|null             $page    Optional page override.
 */
function pix_theme_build_gallery_url( array $filters, ?int $page = null ): string {
	$category = (string) ( $filters['category'] ?? '' );
	$tag      = (string) ( $filters['tag'] ?? '' );
	$series   = (string) ( $filters['series'] ?? '' );
	$search   = trim( (string) ( $filters['s'] ?? '' ) );
	$author   = absint( $filters['author'] ?? 0 );
	$year     = absint( $filters['year'] ?? 0 );
	$monthnum = absint( $filters['monthnum'] ?? 0 );
	$day      = absint( $filters['day'] ?? 0 );
	$origin   = sanitize_key( (string) ( $filters['origin'] ?? '' ) );
	$rating   = sanitize_key( (string) ( $filters['rating'] ?? '' ) );
	$sort     = sanitize_key( (string) ( $filters['sort'] ?? 'newest' ) );
	$paged    = ( null !== $page ) ? max( 1, $page ) : max( 1, absint( $filters['paged'] ?? 1 ) );

	$primary_count = ( '' !== $category ? 1 : 0 )
		+ ( '' !== $tag ? 1 : 0 )
		+ ( '' !== $series ? 1 : 0 )
		+ ( '' !== $search ? 1 : 0 )
		+ ( $author > 0 ? 1 : 0 )
		+ ( $year > 0 ? 1 : 0 );

	$base   = home_url( '/' );
	$params = array();

	if ( 1 === $primary_count && '' !== $category ) {
		$term = pix_theme_resolve_term( $category, 'category' );
		$link = ( $term instanceof WP_Term ) ? get_category_link( $term ) : null;
		if ( is_string( $link ) && '' !== $link ) {
			$base = $link;
		} else {
			$params['category_name'] = $category;
		}
	} elseif ( 1 === $primary_count && '' !== $tag ) {
		$term = pix_theme_resolve_term( $tag, 'post_tag' );
		$link = ( $term instanceof WP_Term ) ? get_tag_link( $term ) : null;
		if ( is_string( $link ) && '' !== $link ) {
			$base = $link;
		} else {
			$params['tag'] = $tag;
		}
	} elseif ( 1 === $primary_count && '' !== $series && taxonomy_exists( 'pix_series' ) ) {
		$term = pix_theme_resolve_term( $series, 'pix_series' );
		$link = ( $term instanceof WP_Term ) ? get_term_link( $term ) : null;
		if ( is_string( $link ) && '' !== $link ) {
			$base = $link;
		} else {
			$params['pix_series'] = $series;
		}
	} else {
		if ( '' !== $category ) {
			$cat_term                = pix_theme_resolve_term( $category, 'category' );
			$params['category_name'] = ( $cat_term instanceof WP_Term ) ? $cat_term->slug : $category;
		}
		if ( '' !== $tag ) {
			$tag_term      = pix_theme_resolve_term( $tag, 'post_tag' );
			$params['tag'] = ( $tag_term instanceof WP_Term ) ? $tag_term->slug : $tag;
		}
		if ( '' !== $series && taxonomy_exists( 'pix_series' ) ) {
			$series_term          = pix_theme_resolve_term( $series, 'pix_series' );
			$params['pix_series'] = ( $series_term instanceof WP_Term ) ? $series_term->slug : $series;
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
	if ( '' !== $origin && ( 'all' !== $origin || 'all' !== $default_ai ) ) {
		$params['origin'] = $origin;
	}
	if ( '' !== $rating ) {
		$params['rating'] = $rating;
	}
	if ( '' !== $sort && 'newest' !== $sort ) {
		$params['sort'] = $sort;
	}
	if ( $paged > 1 ) {
		$params['paged'] = $paged;
	}

	return empty( $params ) ? $base : (string) add_query_arg( $params, $base );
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
	$search   = trim( (string) ( $filters['s'] ?? '' ) );
	$category = (string) ( $filters['category'] ?? '' );
	$series   = (string) ( $filters['series'] ?? '' );
	$tag      = (string) ( $filters['tag'] ?? '' );
	$author   = absint( $filters['author'] ?? 0 );
	$year     = absint( $filters['year'] ?? 0 );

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

	$primary_tax_count = ( '' !== $category ? 1 : 0 )
		+ ( '' !== $series ? 1 : 0 )
		+ ( '' !== $tag ? 1 : 0 )
		+ ( $author > 0 ? 1 : 0 )
		+ ( $year > 0 ? 1 : 0 );

	if ( 1 !== $primary_tax_count ) {
		return '';
	}

	$title = '';
	$desc  = '';

	if ( '' !== $category ) {
		$term = pix_theme_resolve_term( $category, 'category' );
		if ( $term instanceof WP_Term ) {
			/* translators: %s: Category name */
			$title = sprintf( __( 'Category: %s', 'pix-gallery' ), $term->name );
			$desc  = trim( wp_strip_all_tags( $term->description ) );
		}
	} elseif ( '' !== $series ) {
		$term = pix_theme_resolve_term( $series, 'pix_series' );
		if ( $term instanceof WP_Term ) {
			/* translators: %s: Series name */
			$title = sprintf( __( 'Series: %s', 'pix-gallery' ), $term->name );
			$desc  = trim( wp_strip_all_tags( $term->description ) );
		}
	} elseif ( '' !== $tag ) {
		$term = pix_theme_resolve_term( $tag, 'post_tag' );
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
 * @param array<string, mixed> $filters Canonical filter state.
 */
function pix_theme_render_gallery_results_html( WP_Query $q, array $filters, ?string $restricted_rating ): string {
	if ( null !== $restricted_rating && function_exists( 'pix_render_restricted_notice' ) ) {
		return pix_render_restricted_notice( $restricted_rating, 'archive' );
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
					'sanitize_callback' => 'sanitize_key',
				),
				'rating'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_key',
				),
				'sort'     => array(
					'type'              => 'string',
					'default'           => 'newest',
					'sanitize_callback' => static function ( $val ): string {
						$key = sanitize_key( (string) $val );
						return in_array( $key, array( 'newest', 'oldest', 'title' ), true ) ? $key : 'newest';
					},
				),
				'category' => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'pix_theme_sanitize_term_filter',
				),
				'tag'      => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'pix_theme_sanitize_term_filter',
				),
				'series'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'pix_theme_sanitize_term_filter',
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
 * Handle GET /wp-json/pix-gallery/v1/gallery for zero-reload filtering and pagination.
 */
function pix_theme_rest_get_gallery( WP_REST_Request $request ): WP_REST_Response {
	$filters = array(
		'origin'   => (string) $request->get_param( 'origin' ),
		'rating'   => (string) $request->get_param( 'rating' ),
		'sort'     => (string) $request->get_param( 'sort' ),
		'category' => (string) $request->get_param( 'category' ),
		'tag'      => (string) $request->get_param( 'tag' ),
		'series'   => (string) $request->get_param( 'series' ),
		's'        => trim( (string) $request->get_param( 's' ) ),
		'author'   => (int) $request->get_param( 'author' ),
		'year'     => (int) $request->get_param( 'year' ),
		'monthnum' => (int) $request->get_param( 'monthnum' ),
		'day'      => (int) $request->get_param( 'day' ),
		'paged'    => max( 1, (int) $request->get_param( 'paged' ) ),
	);

	$restricted_rating = null;
	if ( '' !== $filters['rating'] && function_exists( 'pix_get_effective_prefs' ) ) {
		$prefs = pix_get_effective_prefs();
		if ( in_array( $filters['rating'], $prefs['disallowed_ratings'], true ) ) {
			$restricted_rating = $filters['rating'];
		}
	}

	$per_page = max( 1, (int) get_option( 'posts_per_page', 10 ) );
	$args     = pix_theme_build_gallery_query_args( $filters, $per_page, (int) $filters['paged'] );
	$q        = new WP_Query( $args );

	$grid_html   = pix_theme_render_gallery_results_html( $q, $filters, $restricted_rating );
	$header_html = pix_theme_render_archive_header_html( $filters, (int) $q->found_posts );
	$labels      = pix_theme_get_filter_display_labels( $filters );
	$url         = pix_theme_build_gallery_url( $filters, (int) $filters['paged'] );

	$site_name = wp_strip_all_tags( get_bloginfo( 'name' ) );
	$summary   = pix_theme_build_filter_summary( $filters );
	$doc_title = ( '' !== $summary && 'All Allowed' !== $summary && 'All Artworks' !== $summary )
		? ( $summary . ' – ' . $site_name )
		: $site_name;

	$slides = array();
	if ( null === $restricted_rating && function_exists( 'pix_theme_collect_post_slideshow_items' ) ) {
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
		? pix_theme_build_slideshow_context_from_query( $filters, $q )
		: array();

	$response = new WP_REST_Response(
		array(
			'gridHtml'          => $grid_html,
			'archiveHeaderHtml' => $header_html,
			'totalPosts'        => (int) $q->found_posts,
			'totalPages'        => (int) $q->max_num_pages,
			'paged'             => (int) $filters['paged'],
			'isRestricted'      => null !== $restricted_rating,
			'filters'           => $filters,
			'labels'            => $labels,
			'url'               => $url,
			'documentTitle'     => $doc_title,
			'slideshow'         => array(
				'context'       => $slideshow_ctx,
				'initialSlides' => $slides,
			),
		),
		200
	);

	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
	$response->header( 'Vary', 'Cookie' );

	return $response;
}
