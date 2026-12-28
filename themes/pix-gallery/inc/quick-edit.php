<?php
/**
 * Single-artwork Quick Edit drawer: lets moderators fix title, rating, origin, categories, tags,
 * series and prompt visibility (or re-run AI classification) without opening wp-admin.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the current user may quick-edit the given artwork.
 */
function pix_theme_current_user_can_quick_edit( int $post_id ): bool {
	return $post_id > 0
		&& function_exists( 'pix_theme_current_user_can_bulk_edit_fields' )
		&& pix_theme_current_user_can_bulk_edit_fields()
		&& current_user_can( 'edit_post', $post_id );
}

/**
 * Collect the current editable values for a post (used to prefill the drawer).
 *
 * @return array<string, mixed>
 */
function pix_theme_get_quick_edit_post_data( int $post_id ): array {
	$cat_ids = wp_get_post_categories( $post_id );
	$tags    = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );
	$series  = taxonomy_exists( 'pix_series' ) ? wp_get_object_terms( $post_id, 'pix_series', array( 'fields' => 'names' ) ) : array();
	$origin  = function_exists( 'pix_get_post_ai_origin' ) ? pix_get_post_ai_origin( $post_id ) : null;
	$rating  = function_exists( 'pix_get_post_rating' ) ? pix_get_post_rating( $post_id ) : array( 'slug' => '' );

	return array(
		'postId'     => $post_id,
		'title'      => wp_strip_all_tags( get_the_title( $post_id ) ),
		'rating'     => (string) ( $rating['slug'] ?? '' ),
		'origin'     => is_array( $origin ) ? (string) $origin['slug'] : '',
		'categories' => array_map( 'intval', is_array( $cat_ids ) ? $cat_ids : array() ),
		'tags'       => is_array( $tags ) ? implode( ', ', $tags ) : '',
		'series'     => is_array( $series ) ? implode( ', ', $series ) : '',
		'showPrompt' => function_exists( 'pix_is_prompt_visible' ) ? pix_is_prompt_visible( $post_id ) : true,
		'hasPrompt'  => function_exists( 'pix_get_generation_meta' ) && null !== pix_get_generation_meta( $post_id, true ),
	);
}

/**
 * Register POST /wp-json/pix-gallery/v1/artwork/update.
 */
function pix_theme_register_quick_edit_route(): void {
	register_rest_route(
		'pix-gallery/v1',
		'/artwork/update',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => static function (): bool {
				return function_exists( 'pix_theme_current_user_can_bulk_edit_fields' ) && pix_theme_current_user_can_bulk_edit_fields();
			},
			'callback'            => 'pix_theme_rest_artwork_update',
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
		)
	);
}
add_action( 'rest_api_init', 'pix_theme_register_quick_edit_route' );

/**
 * Split a comma-separated name list into unique, sanitized names.
 *
 * @param mixed $raw Raw string or array.
 * @return array<int, string>
 */
function pix_theme_quick_edit_names( $raw, bool $strip_hash = false ): array {
	$parts = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
	$out   = array();
	foreach ( $parts as $part ) {
		$clean = trim( sanitize_text_field( (string) $part ) );
		if ( $strip_hash ) {
			$clean = ltrim( $clean, '#' );
		}
		if ( '' !== $clean ) {
			$out[] = $clean;
		}
	}

	return array_values( array_unique( $out ) );
}

/**
 * Apply a partial metadata edit to one artwork. Only keys present in the body are touched.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_theme_rest_artwork_update( WP_REST_Request $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	$post    = get_post( $post_id );

	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return new WP_Error( 'pix_artwork_not_found', __( 'Artwork not found.', 'pix-gallery' ), array( 'status' => 404 ) );
	}

	if ( ! pix_theme_current_user_can_quick_edit( $post_id ) ) {
		return new WP_Error( 'pix_forbidden', __( 'You do not have permission to edit this artwork.', 'pix-gallery' ), array( 'status' => 403 ) );
	}

	$body = $request->get_json_params();
	if ( ! is_array( $body ) ) {
		$body = $request->get_body_params();
	}

	if ( array_key_exists( 'title', $body ) ) {
		$title = sanitize_text_field( (string) $body['title'] );
		if ( '' !== $title && $title !== $post->post_title ) {
			$updated = wp_update_post( array( 'ID' => $post_id, 'post_title' => $title ), true );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
	}

	if ( array_key_exists( 'rating', $body ) && taxonomy_exists( 'age_rating' ) && function_exists( 'pix_get_rating_levels' ) ) {
		$slug = sanitize_key( (string) $body['rating'] );
		if ( isset( pix_get_rating_levels()[ $slug ] ) ) {
			wp_set_object_terms( $post_id, array( $slug ), 'age_rating', false );
		}
	}

	if ( array_key_exists( 'origin', $body ) && taxonomy_exists( 'ai_origin' ) && function_exists( 'pix_get_ai_origins' ) ) {
		$slug = sanitize_key( (string) $body['origin'] );
		if ( '' === $slug ) {
			wp_set_object_terms( $post_id, array(), 'ai_origin', false );
		} elseif ( isset( pix_get_ai_origins()[ $slug ] ) ) {
			wp_set_object_terms( $post_id, array( $slug ), 'ai_origin', false );
		}
	}

	if ( array_key_exists( 'categories', $body ) && is_array( $body['categories'] ) ) {
		$cat_ids = array_values( array_unique( array_filter( array_map( 'absint', $body['categories'] ) ) ) );
		if ( empty( $cat_ids ) ) {
			$default = absint( get_option( 'default_category', 1 ) );
			$cat_ids = $default > 0 ? array( $default ) : array();
		}
		wp_set_post_categories( $post_id, $cat_ids, false );
	}

	if ( array_key_exists( 'tags', $body ) ) {
		wp_set_post_tags( $post_id, pix_theme_quick_edit_names( $body['tags'], true ), false );
	}

	if ( array_key_exists( 'series', $body ) && taxonomy_exists( 'pix_series' ) ) {
		wp_set_object_terms( $post_id, pix_theme_quick_edit_names( $body['series'] ), 'pix_series', false );
	}

	if ( array_key_exists( 'show_prompt', $body ) ) {
		update_post_meta( $post_id, 'pix_gen_show_prompt', rest_sanitize_boolean( $body['show_prompt'] ) );
	}

	if ( function_exists( 'pix_theme_bump_cache_generation' ) ) {
		pix_theme_bump_cache_generation( true, 'quick-edit' );
	}

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event(
			'artwork_edited',
			'post',
			$post_id,
			wp_strip_all_tags( get_the_title( $post_id ) ),
			array( 'source' => 'quick_edit' )
		);
	}

	$response = new WP_REST_Response( array( 'updated' => true, 'postId' => $post_id ), 200 );
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );

	return $response;
}

/**
 * Enqueue the quick-edit drawer on single artwork pages for authorized users.
 */
function pix_theme_enqueue_quick_edit(): void {
	if ( ! is_singular( 'post' ) ) {
		return;
	}

	$post_id = (int) get_queried_object_id();
	if ( ! pix_theme_current_user_can_quick_edit( $post_id ) ) {
		return;
	}

	wp_enqueue_script(
		'pix-gallery-quick-edit',
		get_template_directory_uri() . '/assets/js/quick-edit.js',
		array(),
		PIX_THEME_VERSION,
		true
	);

	wp_localize_script(
		'pix-gallery-quick-edit',
		'pixQuickEditConfig',
		array(
			'updateUrl'     => esc_url_raw( rest_url( 'pix-gallery/v1/artwork/update' ) ),
			'reclassifyUrl' => esc_url_raw( rest_url( 'pix-gallery/v1/bulk/reclassify' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'options'       => function_exists( 'pix_theme_get_bulk_edit_options' ) ? pix_theme_get_bulk_edit_options() : array(),
			'post'          => pix_theme_get_quick_edit_post_data( $post_id ),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'pix_theme_enqueue_quick_edit' );
