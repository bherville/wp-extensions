<?php
/**
 * Per-user muted tags and categories (hide completely or blur behind warning).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_MUTED_TAGS_MAX', 100 );
define( 'PIX_MUTED_CATS_MAX', 50 );

/**
 * Valid mute display modes.
 *
 * @return array<string, array{label: string, description: string}>
 */
function pix_get_mute_modes(): array {
	return array(
		'hide' => array(
			'label'       => __( 'Hide Completely', 'pix-gallery-ratings' ),
			'description' => __( 'Exclude matching artworks from galleries, search, archives, slideshow, feeds, and direct links.', 'pix-gallery-ratings' ),
		),
		'blur' => array(
			'label'       => __( 'Blur Behind Warning', 'pix-gallery-ratings' ),
			'description' => __( 'Show matching artworks blurred behind a muted-content overlay. Click to reveal.', 'pix-gallery-ratings' ),
		),
	);
}

/**
 * Retrieve a user's muted tags, muted categories, and mute behavior mode.
 *
 * Guests always return empty lists and default 'hide' mode.
 *
 * @return array{muted_tags: array<int, string>, muted_categories: array<int, string>, mute_mode: string}
 */
function pix_get_user_muted_prefs( ?int $user_id = null ): array {
	if ( null === $user_id ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id <= 0 ) {
		return array(
			'muted_tags'       => array(),
			'muted_categories' => array(),
			'mute_mode'        => 'hide',
		);
	}

	$raw_tags = get_user_meta( $user_id, 'pix_muted_tags', true );
	$raw_cats = get_user_meta( $user_id, 'pix_muted_categories', true );
	$raw_mode = sanitize_key( (string) get_user_meta( $user_id, 'pix_mute_mode', true ) );

	$muted_tags = array();
	if ( is_array( $raw_tags ) ) {
		foreach ( $raw_tags as $slug ) {
			$clean = sanitize_title( (string) $slug );
			if ( '' !== $clean && ! in_array( $clean, $muted_tags, true ) ) {
				$muted_tags[] = $clean;
				if ( count( $muted_tags ) >= PIX_MUTED_TAGS_MAX ) {
					break;
				}
			}
		}
	}

	$muted_cats = array();
	if ( is_array( $raw_cats ) ) {
		foreach ( $raw_cats as $slug ) {
			$clean = sanitize_title( (string) $slug );
			if ( '' !== $clean && ! in_array( $clean, $muted_cats, true ) ) {
				$muted_cats[] = $clean;
				if ( count( $muted_cats ) >= PIX_MUTED_CATS_MAX ) {
					break;
				}
			}
		}
	}

	$modes     = pix_get_mute_modes();
	$mute_mode = isset( $modes[ $raw_mode ] ) ? $raw_mode : 'hide';

	return array(
		'muted_tags'       => $muted_tags,
		'muted_categories' => $muted_cats,
		'mute_mode'        => $mute_mode,
	);
}

/**
 * Normalize an array or CSV string of taxonomy names/slugs to canonical slugs.
 *
 * @param mixed $raw Raw array or CSV string.
 * @return array<int, string>
 */
function pix_normalize_muted_term_list( $raw, string $taxonomy, int $max ): array {
	if ( is_array( $raw ) ) {
		$items = $raw;
	} else {
		$str   = (string) $raw;
		$items = '' === trim( $str ) ? array() : explode( ',', $str );
	}

	$slugs = array();
	$seen  = array();

	foreach ( $items as $item ) {
		if ( ! is_scalar( $item ) ) {
			continue;
		}
		$clean = ltrim( trim( sanitize_text_field( (string) $item ) ), '#' );
		if ( '' === $clean ) {
			continue;
		}

		$resolved = '';
		if ( taxonomy_exists( $taxonomy ) ) {
			$by_slug = get_term_by( 'slug', $clean, $taxonomy );
			if ( $by_slug instanceof WP_Term ) {
				$resolved = $by_slug->slug;
			} else {
				$by_name = get_term_by( 'name', $clean, $taxonomy );
				if ( $by_name instanceof WP_Term ) {
					$resolved = $by_name->slug;
				}
			}
		}

		if ( '' === $resolved ) {
			$resolved = sanitize_title( $clean );
		}

		if ( '' !== $resolved && ! isset( $seen[ $resolved ] ) ) {
			$seen[ $resolved ] = true;
			$slugs[]           = $resolved;
			if ( count( $slugs ) >= $max ) {
				break;
			}
		}
	}

	return $slugs;
}

/**
 * Save sanitized muted tags, muted categories, and mute behavior mode for a user.
 *
 * @param mixed $raw_tags       Array or CSV string of tag names/slugs.
 * @param mixed $raw_categories Array or CSV string of category names/slugs.
 */
function pix_save_user_muted_prefs( int $user_id, $raw_tags, $raw_categories, string $mute_mode ): void {
	if ( $user_id <= 0 ) {
		return;
	}

	$tags  = pix_normalize_muted_term_list( $raw_tags, 'post_tag', PIX_MUTED_TAGS_MAX );
	$cats  = pix_normalize_muted_term_list( $raw_categories, 'category', PIX_MUTED_CATS_MAX );
	$modes = pix_get_mute_modes();
	$mode  = isset( $modes[ $mute_mode ] ) ? $mute_mode : 'hide';

	update_user_meta( $user_id, 'pix_muted_tags', $tags );
	update_user_meta( $user_id, 'pix_muted_categories', $cats );
	update_user_meta( $user_id, 'pix_mute_mode', $mode );

	if ( function_exists( 'pix_reset_prefs_memo' ) ) {
		pix_reset_prefs_memo();
	}
}

/**
 * Return labels for muted tags/categories matched by a post (empty if none match).
 *
 * @return array<int, string>
 */
function pix_post_matches_muted_terms( int $post_id, ?int $user_id = null ): array {
	if ( $post_id <= 0 ) {
		return array();
	}

	$prefs = pix_get_user_muted_prefs( $user_id );
	if ( empty( $prefs['muted_tags'] ) && empty( $prefs['muted_categories'] ) ) {
		return array();
	}

	$matched = array();

	if ( ! empty( $prefs['muted_tags'] ) ) {
		$post_tags = get_the_terms( $post_id, 'post_tag' );
		if ( is_array( $post_tags ) ) {
			foreach ( $post_tags as $term ) {
				if ( $term instanceof WP_Term && in_array( $term->slug, $prefs['muted_tags'], true ) ) {
					$matched[] = '#' . $term->name;
				}
			}
		}
	}

	if ( ! empty( $prefs['muted_categories'] ) ) {
		$post_cats = get_the_terms( $post_id, 'category' );
		if ( is_array( $post_cats ) ) {
			foreach ( $post_cats as $term ) {
				if ( $term instanceof WP_Term && in_array( $term->slug, $prefs['muted_categories'], true ) ) {
					$matched[] = $term->name;
				}
			}
		}
	}

	return array_values( array_unique( $matched ) );
}

/**
 * Check whether a post should be completely hidden due to the user's muted tags/categories.
 */
function pix_is_post_muted_hidden( int $post_id, ?int $user_id = null ): bool {
	$prefs = pix_get_user_muted_prefs( $user_id );
	if ( 'hide' !== $prefs['mute_mode'] ) {
		return false;
	}
	if ( empty( $prefs['muted_tags'] ) && empty( $prefs['muted_categories'] ) ) {
		return false;
	}

	return ! empty( pix_post_matches_muted_terms( $post_id, $user_id ) );
}

/**
 * Check whether a post should be blurred behind a warning overlay due to muted tags/categories.
 */
function pix_is_post_muted_blurred( int $post_id, ?int $user_id = null ): bool {
	$prefs = pix_get_user_muted_prefs( $user_id );
	if ( 'blur' !== $prefs['mute_mode'] ) {
		return false;
	}
	if ( empty( $prefs['muted_tags'] ) && empty( $prefs['muted_categories'] ) ) {
		return false;
	}

	return ! empty( pix_post_matches_muted_terms( $post_id, $user_id ) );
}

/**
 * Build tax_query NOT IN clauses for hidden muted tags and categories.
 *
 * @return array<int, array<string, mixed>>
 */
function pix_build_muted_tax_clauses( ?int $user_id = null ): array {
	$prefs = pix_get_user_muted_prefs( $user_id );
	if ( 'hide' !== $prefs['mute_mode'] ) {
		return array();
	}

	$clauses = array();
	if ( ! empty( $prefs['muted_tags'] ) ) {
		$clauses[] = array(
			'taxonomy' => 'post_tag',
			'field'    => 'slug',
			'terms'    => $prefs['muted_tags'],
			'operator' => 'NOT IN',
		);
	}
	if ( ! empty( $prefs['muted_categories'] ) ) {
		$clauses[] = array(
			'taxonomy' => 'category',
			'field'    => 'slug',
			'terms'    => $prefs['muted_categories'],
			'operator' => 'NOT IN',
		);
	}

	return $clauses;
}
