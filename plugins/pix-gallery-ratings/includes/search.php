<?php
/**
 * Extended front-end search: matches tags, series, categories, and (when public) prompts and model names.
 *
 * The header search box promises "artworks, prompts, or tags". Core only searches title/excerpt/content.
 * Prompt and model text is matched ONLY on posts whose author has not hidden generation details
 * (pix_gen_show_prompt), so a hidden prompt can never be probed through search.
 *
 * Disable with: add_filter( 'pix_extended_search_enabled', '__return_false' );
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rewrite WP's search clause to include taxonomy names and public generation metadata.
 *
 * @param string   $search Core search SQL (" AND (...) ").
 * @param WP_Query $query  Query.
 * @return string
 */
function pix_extend_search_clause( $search, $query ) {
	if ( ! is_string( $search ) || '' === $search || ! $query instanceof WP_Query || is_admin() ) {
		return $search;
	}

	if ( ! apply_filters( 'pix_extended_search_enabled', true, $query ) ) {
		return $search;
	}

	$post_type = $query->get( 'post_type' );
	$is_post   = empty( $post_type ) || 'post' === $post_type || ( is_array( $post_type ) && in_array( 'post', $post_type, true ) );
	if ( ! $is_post ) {
		return $search;
	}

	$terms = $query->get( 'search_terms' );
	if ( ! is_array( $terms ) || empty( $terms ) ) {
		return $search;
	}

	global $wpdb;

	$exclusion_prefix = apply_filters( 'wp_query_search_exclusion_prefix', '-' );
	$taxonomies       = array_values( array_filter( array( 'post_tag', 'category', 'pix_series' ), 'taxonomy_exists' ) );
	$tax_in           = "'" . implode( "','", array_map( 'esc_sql', $taxonomies ) ) . "'";
	$parts            = array();

	foreach ( $terms as $term ) {
		$term    = (string) $term;
		$exclude = '' !== $exclusion_prefix && 0 === strpos( $term, $exclusion_prefix );
		if ( $exclude ) {
			$term = substr( $term, strlen( $exclusion_prefix ) );
		}
		if ( '' === $term ) {
			continue;
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $tax_in is built from esc_sql()'d taxonomy names.
		$match = $wpdb->prepare(
			"(({$wpdb->posts}.post_title LIKE %s) OR ({$wpdb->posts}.post_excerpt LIKE %s) OR ({$wpdb->posts}.post_content LIKE %s)"
			. " OR EXISTS (SELECT 1 FROM {$wpdb->term_relationships} pix_tr"
			. " INNER JOIN {$wpdb->term_taxonomy} pix_tt ON pix_tt.term_taxonomy_id = pix_tr.term_taxonomy_id"
			. " INNER JOIN {$wpdb->terms} pix_t ON pix_t.term_id = pix_tt.term_id"
			. " WHERE pix_tr.object_id = {$wpdb->posts}.ID AND pix_tt.taxonomy IN ({$tax_in}) AND pix_t.name LIKE %s)"
			. " OR (EXISTS (SELECT 1 FROM {$wpdb->postmeta} pix_pm WHERE pix_pm.post_id = {$wpdb->posts}.ID"
			. " AND pix_pm.meta_key IN ('pix_gen_prompt','pix_gen_model') AND pix_pm.meta_value LIKE %s)"
			. " AND (NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pix_sv WHERE pix_sv.post_id = {$wpdb->posts}.ID AND pix_sv.meta_key = 'pix_gen_show_prompt')"
			. " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} pix_sv2 WHERE pix_sv2.post_id = {$wpdb->posts}.ID AND pix_sv2.meta_key = 'pix_gen_show_prompt' AND pix_sv2.meta_value IN ('1','true','on')))))",
			$like,
			$like,
			$like,
			$like,
			$like
		);
		// phpcs:enable

		$parts[] = $exclude ? "NOT {$match}" : $match;
	}

	if ( empty( $parts ) ) {
		return $search;
	}

	$clause = ' AND (' . implode( ' AND ', $parts ) . ') ';
	if ( ! is_user_logged_in() ) {
		$clause .= " AND ({$wpdb->posts}.post_password = '') ";
	}

	return $clause;
}
add_filter( 'posts_search', 'pix_extend_search_clause', 20, 2 );
