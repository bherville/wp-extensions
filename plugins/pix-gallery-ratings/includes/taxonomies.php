<?php
/**
 * Custom taxonomies: age_rating and ai_origin.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ordered age rating definitions from safest (1) to most explicit (5).
 *
 * @return array<string, array{slug: string, label: string, name: string, description: string, level: int, color: string}>
 */
function pix_get_rating_levels(): array {
	return array(
		'g'     => array(
			'slug'        => 'g',
			'label'       => 'G',
			'name'        => 'G — General',
			'description' => 'General audiences. Safe for all ages.',
			'level'       => 1,
			'color'       => '#16a34a',
			'is_explicit' => false,
		),
		'pg'    => array(
			'slug'        => 'pg',
			'label'       => 'PG',
			'name'        => 'PG — Parental Guidance',
			'description' => 'Mild themes or stylized fantasy elements.',
			'level'       => 2,
			'color'       => '#0284c7',
			'is_explicit' => false,
		),
		'pg-13' => array(
			'slug'        => 'pg-13',
			'label'       => 'PG-13',
			'name'        => 'PG-13 — Teens 13+',
			'description' => 'Suggestive themes, mild violence, or partial stylization.',
			'level'       => 3,
			'color'       => '#d97706',
			'is_explicit' => false,
		),
		'r'     => array(
			'slug'        => 'r',
			'label'       => 'R',
			'name'        => 'R — Mature',
			'description' => 'Mature themes, strong artistic violence, or non-explicit sensuality.',
			'level'       => 4,
			'color'       => '#ea580c',
			'is_explicit' => false,
		),
		'ma'    => array(
			'slug'        => 'ma',
			'label'       => 'MA',
			'name'        => 'MA — Explicit',
			'description' => 'Explicit adult artwork. Respects user MA display mode (hidden, blurred, or unblurred).',
			'level'       => 5,
			'color'       => '#e11d48',
			'is_explicit' => true,
		),
		'ma-scat' => array(
			'slug'        => 'ma-scat',
			'label'       => 'MA-Scat',
			'name'        => 'MA — Explicit (Scat)',
			'description' => 'Explicit adult artwork involving scat themes. Respects user MA display mode (hidden, blurred, or unblurred).',
			'level'       => 6,
			'color'       => '#881337',
			'is_explicit' => true,
		),
	);
}

/**
 * Determine whether a rating slug is an explicit (login-required, MA-mode governed) tier.
 */
function pix_is_explicit_rating( string $slug ): bool {
	$levels = pix_get_rating_levels();
	$key    = sanitize_key( $slug );
	if ( ! isset( $levels[ $key ] ) ) {
		return false;
	}

	return ! empty( $levels[ $key ]['is_explicit'] ) || ( (int) $levels[ $key ]['level'] >= 5 );
}

/**
 * AI origin definitions for indicating whether an image is AI-generated.
 *
 * @return array<string, array{slug: string, label: string, name: string, description: string, color: string}>
 */
function pix_get_ai_origins(): array {
	return array(
		'ai-generated' => array(
			'slug'        => 'ai-generated',
			'label'       => 'AI',
			'name'        => 'AI-Generated',
			'description' => 'Fully AI-generated artwork.',
			'color'       => '#7c3aed',
		),
		'ai-assisted'  => array(
			'slug'        => 'ai-assisted',
			'label'       => 'AI+',
			'name'        => 'AI-Assisted',
			'description' => 'Created with AI assistance.',
			'color'       => '#2563eb',
		),
		'human'        => array(
			'slug'        => 'human',
			'label'       => 'Original',
			'name'        => 'Human / Original',
			'description' => 'Human-created artwork without AI.',
			'color'       => '#0f766e',
		),
	);
}

/**
 * Register age_rating and ai_origin taxonomies on standard posts.
 */
function pix_register_taxonomies(): void {
	$rating_labels = array(
		'name'              => _x( 'Age Ratings', 'taxonomy general name', 'pix-gallery-ratings' ),
		'singular_name'     => _x( 'Age Rating', 'taxonomy singular name', 'pix-gallery-ratings' ),
		'search_items'      => __( 'Search Age Ratings', 'pix-gallery-ratings' ),
		'all_items'         => __( 'All Age Ratings', 'pix-gallery-ratings' ),
		'edit_item'         => __( 'Edit Age Rating', 'pix-gallery-ratings' ),
		'update_item'       => __( 'Update Age Rating', 'pix-gallery-ratings' ),
		'add_new_item'      => __( 'Add New Age Rating', 'pix-gallery-ratings' ),
		'new_item_name'     => __( 'New Age Rating Name', 'pix-gallery-ratings' ),
		'menu_name'         => __( 'Age Ratings', 'pix-gallery-ratings' ),
		'not_found'         => __( 'No age ratings found.', 'pix-gallery-ratings' ),
	);

	register_taxonomy(
		'age_rating',
		array( 'post' ),
		array(
			'hierarchical'      => true,
			'labels'            => $rating_labels,
			'public'            => true,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_nav_menus' => true,
			'show_in_rest'      => true,
			'rest_base'         => 'age_ratings',
			'show_admin_column' => false,
			'show_tagcloud'     => false,
			'query_var'         => true,
			'rewrite'           => array(
				'slug'       => 'rating',
				'with_front' => false,
			),
			'default_term'      => array(
				'name'        => 'G',
				'slug'        => 'g',
				'description' => 'General audiences. Safe for all ages.',
			),
		)
	);

	$origin_labels = array(
		'name'              => _x( 'AI Origins', 'taxonomy general name', 'pix-gallery-ratings' ),
		'singular_name'     => _x( 'AI Origin', 'taxonomy singular name', 'pix-gallery-ratings' ),
		'search_items'      => __( 'Search AI Origins', 'pix-gallery-ratings' ),
		'all_items'         => __( 'All AI Origins', 'pix-gallery-ratings' ),
		'edit_item'         => __( 'Edit AI Origin', 'pix-gallery-ratings' ),
		'update_item'       => __( 'Update AI Origin', 'pix-gallery-ratings' ),
		'add_new_item'      => __( 'Add New AI Origin', 'pix-gallery-ratings' ),
		'new_item_name'     => __( 'New AI Origin Name', 'pix-gallery-ratings' ),
		'menu_name'         => __( 'AI Origins', 'pix-gallery-ratings' ),
		'not_found'         => __( 'No AI origins found.', 'pix-gallery-ratings' ),
	);

	register_taxonomy(
		'ai_origin',
		array( 'post' ),
		array(
			'hierarchical'      => true,
			'labels'            => $origin_labels,
			'public'            => true,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_nav_menus' => true,
			'show_in_rest'      => true,
			'rest_base'         => 'ai_origins',
			'show_admin_column' => false,
			'show_tagcloud'     => false,
			'query_var'         => true,
			'rewrite'           => array(
				'slug'       => 'origin',
				'with_front' => false,
			),
			'default_term'      => array(
				'name'        => 'AI-Generated',
				'slug'        => 'ai-generated',
				'description' => 'Fully AI-generated artwork.',
			),
		)
	);

	$series_labels = array(
		'name'              => _x( 'Series', 'taxonomy general name', 'pix-gallery-ratings' ),
		'singular_name'     => _x( 'Series', 'taxonomy singular name', 'pix-gallery-ratings' ),
		'search_items'      => __( 'Search Series', 'pix-gallery-ratings' ),
		'all_items'         => __( 'All Series', 'pix-gallery-ratings' ),
		'parent_item'       => __( 'Parent Series', 'pix-gallery-ratings' ),
		'parent_item_colon' => __( 'Parent Series:', 'pix-gallery-ratings' ),
		'edit_item'         => __( 'Edit Series', 'pix-gallery-ratings' ),
		'update_item'       => __( 'Update Series', 'pix-gallery-ratings' ),
		'add_new_item'      => __( 'Add New Series', 'pix-gallery-ratings' ),
		'new_item_name'     => __( 'New Series Name', 'pix-gallery-ratings' ),
		'menu_name'         => __( 'Series', 'pix-gallery-ratings' ),
		'not_found'         => __( 'No series found.', 'pix-gallery-ratings' ),
	);

	register_taxonomy(
		'pix_series',
		array( 'post' ),
		array(
			'hierarchical'      => true,
			'labels'            => $series_labels,
			'public'            => true,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_nav_menus' => true,
			'show_in_rest'      => true,
			'rest_base'         => 'series',
			'show_admin_column' => true,
			'query_var'         => true,
			'rewrite'           => array(
				'slug'       => 'series',
				'with_front' => false,
			),
		)
	);
}
add_action( 'init', 'pix_register_taxonomies', 5 );

/**
 * Idempotently seed all default age_rating and ai_origin terms.
 */
function pix_seed_default_terms(): void {
	if ( taxonomy_exists( 'age_rating' ) ) {
		foreach ( pix_get_rating_levels() as $slug => $meta ) {
			if ( ! term_exists( $slug, 'age_rating' ) ) {
				wp_insert_term(
					$meta['label'],
					'age_rating',
					array(
						'slug'        => $slug,
						'description' => $meta['description'],
					)
				);
			}
		}
	}

	if ( taxonomy_exists( 'ai_origin' ) ) {
		foreach ( pix_get_ai_origins() as $slug => $meta ) {
			if ( ! term_exists( $slug, 'ai_origin' ) ) {
				wp_insert_term(
					$meta['name'],
					'ai_origin',
					array(
						'slug'        => $slug,
						'description' => $meta['description'],
					)
				);
			}
		}
	}
}

/**
 * Add styled Rating and AI Origin columns to the wp-admin Posts list table.
 *
 * @param array<string, string> $columns Existing columns.
 * @return array<string, string>
 */
function pix_add_admin_post_columns( array $columns ): array {
	$new_columns = array();
	foreach ( $columns as $key => $label ) {
		$new_columns[ $key ] = $label;
		if ( 'title' === $key ) {
			$new_columns['pix_age_rating'] = __( 'Rating', 'pix-gallery-ratings' );
			$new_columns['pix_ai_origin']  = __( 'AI Origin', 'pix-gallery-ratings' );
		}
	}
	return $new_columns;
}
add_filter( 'manage_post_posts_columns', 'pix_add_admin_post_columns' );

/**
 * Render custom badge columns in the wp-admin Posts list table.
 */
function pix_render_admin_post_column( string $column, int $post_id ): void {
	if ( 'pix_age_rating' === $column ) {
		$rating = pix_get_post_rating( $post_id );
		printf(
			'<span class="pix-badge pix-badge-rating pix-rating-%s">%s</span>',
			esc_attr( $rating['slug'] ),
			esc_html( $rating['label'] )
		);
	} elseif ( 'pix_ai_origin' === $column ) {
		$origin = pix_get_post_ai_origin( $post_id );
		if ( $origin ) {
			printf(
				'<span class="pix-badge pix-badge-origin pix-origin-%s">%s</span>',
				esc_attr( $origin['slug'] ),
				esc_html( $origin['name'] )
			);
		} else {
			echo '<span aria-hidden="true">&mdash;</span>';
		}
	}
}
add_action( 'manage_post_posts_custom_column', 'pix_render_admin_post_column', 10, 2 );

/**
 * Retrieve series context (position, total, prev/next viewable IDs) for a post.
 *
 * @return array{
 *     term: WP_Term,
 *     name: string,
 *     slug: string,
 *     url: string,
 *     position: int,
 *     total: int,
 *     prev_id: int,
 *     next_id: int
 * }|null
 */
function pix_get_post_series_context( int $post_id ): ?array {
	if ( ! taxonomy_exists( 'pix_series' ) ) {
		return null;
	}

	$terms = get_the_terms( $post_id, 'pix_series' );
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return null;
	}

	$term = reset( $terms );
	if ( ! $term instanceof WP_Term ) {
		return null;
	}

	$series_query = new WP_Query(
		array(
			'post_type'               => 'post',
			'post_status'             => 'publish',
			'orderby'                 => 'date',
			'order'                   => 'ASC',
			'posts_per_page'          => 200,
			'fields'                  => 'ids',
			'no_found_rows'           => true,
			'ignore_sticky_posts'     => true,
			'pix_apply_rating_filter' => true,
			'tax_query'               => array(
				array(
					'taxonomy' => 'pix_series',
					'field'    => 'term_id',
					'terms'    => array( (int) $term->term_id ),
				),
			),
		)
	);

	$ids = array_map( 'intval', $series_query->posts );
	$idx = array_search( $post_id, $ids, true );
	if ( false === $idx ) {
		return null;
	}

	$term_link = get_term_link( $term );

	return array(
		'term'     => $term,
		'name'     => $term->name,
		'slug'     => $term->slug,
		'url'      => is_wp_error( $term_link ) ? home_url( '/' ) : (string) $term_link,
		'position' => $idx + 1,
		'total'    => count( $ids ),
		'prev_id'  => ( $idx > 0 ) ? $ids[ $idx - 1 ] : 0,
		'next_id'  => ( $idx + 1 < count( $ids ) ) ? $ids[ $idx + 1 ] : 0,
	);
}
