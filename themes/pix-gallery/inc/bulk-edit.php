<?php
/**
 * Admin/approver-only Bulk Edit Mode for the main filtered gallery view:
 * capability helper, REST endpoints (update, trash, AI reclassify), sticky toolbar, and modal markup.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether the current user can edit metadata fields on published artworks in Bulk Edit.
 */
function pix_theme_current_user_can_bulk_edit_fields(): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( function_exists( 'pix_current_user_can_edit_published' ) ) {
		return pix_current_user_can_edit_published();
	}
	return current_user_can( 'manage_options' ) || current_user_can( 'edit_others_posts' );
}

/**
 * Determine whether the current user can move published artworks back to Pending in Bulk Edit.
 */
function pix_theme_current_user_can_bulk_unapprove(): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( function_exists( 'pix_current_user_can_unapprove' ) ) {
		return pix_current_user_can_unapprove();
	}
	return current_user_can( 'manage_options' ) || current_user_can( 'edit_others_posts' );
}

/**
 * Determine whether the current user can move published artworks to Trash in Bulk Edit.
 */
function pix_theme_current_user_can_bulk_trash(): bool {
	return function_exists( 'pix_theme_current_user_can_trash_artwork' )
		? pix_theme_current_user_can_trash_artwork()
		: ( is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'delete_others_posts' ) ) );
}

/**
 * Determine whether the current user can run AI Agent reclassification in Bulk Edit.
 */
function pix_theme_current_user_can_bulk_ai(): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$can_ai = function_exists( 'pix_current_user_can_use_ai' )
		? pix_current_user_can_use_ai()
		: current_user_can( 'manage_options' );
	return $can_ai && pix_theme_current_user_can_bulk_edit_fields();
}

/**
 * Determine whether the current user can see and use Bulk Edit mode on the main gallery.
 */
function pix_theme_current_user_can_bulk_manage(): bool {
	return pix_theme_current_user_can_bulk_edit_fields()
		|| pix_theme_current_user_can_bulk_unapprove()
		|| pix_theme_current_user_can_bulk_trash()
		|| pix_theme_current_user_can_bulk_ai();
}

/**
 * Collect taxonomy and AI provider options for the Bulk Edit UI.
 *
 * @return array<string, mixed>
 */
function pix_theme_get_bulk_edit_options(): array {
	$ratings = array();
	if ( function_exists( 'pix_get_rating_levels' ) ) {
		foreach ( pix_get_rating_levels() as $slug => $meta ) {
			$ratings[] = array(
				'slug'        => (string) $slug,
				'label'       => (string) ( $meta['label'] ?? strtoupper( $slug ) ),
				'name'        => (string) ( $meta['name'] ?? $slug ),
				'is_explicit' => function_exists( 'pix_is_explicit_rating' )
					? pix_is_explicit_rating( (string) $slug )
					: ! empty( $meta['is_explicit'] ),
			);
		}
	}

	$origins = array();
	if ( function_exists( 'pix_get_ai_origins' ) ) {
		foreach ( pix_get_ai_origins() as $slug => $meta ) {
			$origins[] = array(
				'slug'  => (string) $slug,
				'label' => (string) ( $meta['label'] ?? $slug ),
				'name'  => (string) ( $meta['name'] ?? $slug ),
			);
		}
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
				'slug' => (string) $term->slug,
				'name' => (string) $term->name,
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
					'slug' => (string) $term->slug,
					'name' => (string) $term->name,
				);
			}
		}
	}

	$ai_available = false;
	$ai_provider  = array(
		'id'        => 'auto',
		'label'     => __( 'AI Agent', 'pix-gallery' ),
		'available' => false,
	);
	$ai_providers = array();
	$ai_warn      = array( 'ma', 'ma-scat' );

	if ( function_exists( 'pix_get_effective_ai_agent' ) ) {
		$ai_provider  = pix_get_effective_ai_agent( get_current_user_id() );
		$ai_available = ! empty( $ai_provider['available'] ) && function_exists( 'pix_reclassify_post_with_ai' );
	}
	if ( function_exists( 'pix_get_registered_ai_providers' ) ) {
		foreach ( pix_get_registered_ai_providers() as $prov ) {
			if ( ! empty( $prov['supported'] ) ) {
				$ai_providers[] = array(
					'id'    => (string) $prov['id'],
					'label' => (string) $prov['label'],
				);
			}
		}
	}
	if ( function_exists( 'pix_get_ai_warn_rating_slugs' ) ) {
		$ai_warn = pix_get_ai_warn_rating_slugs();
	}

	$can_edit      = pix_theme_current_user_can_bulk_edit_fields();
	$can_unapprove = pix_theme_current_user_can_bulk_unapprove();
	$can_trash     = pix_theme_current_user_can_bulk_trash();
	$can_ai        = pix_theme_current_user_can_bulk_ai();

	return array(
		'ratings'      => $ratings,
		'origins'      => $origins,
		'categories'   => $categories,
		'series'       => $series,
		'canEdit'      => $can_edit,
		'canUnapprove' => $can_unapprove,
		'canTrash'     => $can_trash,
		'canAi'        => $can_ai,
		'aiAvailable'  => $ai_available && $can_ai,
		'aiProvider'   => $ai_provider,
		'aiProviders'  => $ai_providers,
		'aiWarnSlugs'  => $ai_warn,
	);
}

/**
 * Helper to count pending posts safely even if the plugin is inactive.
 */
function pix_theme_bulk_get_pending_count(): int {
	$counts = wp_count_posts( 'post' );
	return ( is_object( $counts ) && isset( $counts->pending ) ) ? (int) $counts->pending : 0;
}

/**
 * Sanitize an array of up to 50 unique positive integer post IDs.
 *
 * @param mixed $raw Raw post_ids input.
 * @return array<int, int>
 */
function pix_theme_bulk_sanitize_post_ids( $raw ): array {
	if ( ! is_array( $raw ) ) {
		return array();
	}
	return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) ), 0, 50 );
}

/**
 * Register Bulk Edit REST endpoints under pix-gallery/v1/bulk/*.
 */
function pix_theme_register_bulk_edit_routes(): void {
	register_rest_route(
		'pix-gallery/v1',
		'/bulk/update',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => static function (): bool {
				return pix_theme_current_user_can_bulk_edit_fields() || pix_theme_current_user_can_bulk_unapprove();
			},
			'callback'            => 'pix_theme_rest_bulk_update',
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
				'status'          => array(
					'type'              => 'string',
					'default'           => 'keep',
					'sanitize_callback' => static function ( $val ): string {
						$key = sanitize_key( (string) $val );
						return in_array( $key, array( 'keep', 'pending' ), true ) ? $key : 'keep';
					},
				),
			),
		)
	);

	register_rest_route(
		'pix-gallery/v1',
		'/bulk/trash',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => 'pix_theme_current_user_can_bulk_trash',
			'callback'            => 'pix_theme_rest_bulk_trash',
			'args'                => array(
				'post_ids' => array(
					'required'          => true,
					'type'              => 'array',
					'validate_callback' => static function ( $val ): bool {
						return is_array( $val ) && count( $val ) >= 1 && count( $val ) <= 50;
					},
				),
			),
		)
	);

	register_rest_route(
		'pix-gallery/v1',
		'/bulk/reclassify',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => 'pix_theme_current_user_can_bulk_ai',
			'callback'            => 'pix_theme_rest_bulk_reclassify',
			'args'                => array(
				'post_id'          => array(
					'required'          => true,
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
					'validate_callback' => static function ( $val ): bool {
						return absint( $val ) > 0;
					},
				),
				'confirm_explicit' => array(
					'type'              => 'boolean',
					'default'           => false,
					'sanitize_callback' => 'rest_sanitize_boolean',
				),
				'provider'         => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_key',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'pix_theme_register_bulk_edit_routes' );

/**
 * Handle POST /pix-gallery/v1/bulk/update.
 */
function pix_theme_rest_bulk_update( WP_REST_Request $request ): WP_REST_Response {
	$post_ids        = pix_theme_bulk_sanitize_post_ids( $request->get_param( 'post_ids' ) );
	$rating          = (string) $request->get_param( 'rating' );
	$origin          = (string) $request->get_param( 'origin' );
	$categories_mode = (string) $request->get_param( 'categories_mode' );
	$raw_cat_ids     = (array) $request->get_param( 'categories' );
	$cat_ids_input   = array_values( array_unique( array_filter( array_map( 'absint', $raw_cat_ids ) ) ) );
	$tags_add_raw    = (string) $request->get_param( 'tags_add' );
	$tags_rem_raw    = (string) $request->get_param( 'tags_remove' );
	$series_mode     = (string) $request->get_param( 'series_mode' );
	$series_raw      = (string) $request->get_param( 'series' );
	$status          = (string) $request->get_param( 'status' );

	$has_meta_changes = ( '' !== $rating )
		|| ( '' !== $origin )
		|| ( 'keep' !== $categories_mode )
		|| ( '' !== trim( $tags_add_raw ) )
		|| ( '' !== trim( $tags_rem_raw ) )
		|| ( 'keep' !== $series_mode );

	if ( $has_meta_changes && ! pix_theme_current_user_can_bulk_edit_fields() ) {
		return new WP_REST_Response(
			array(
				'code'    => 'pix_forbidden_edit_published',
				'message' => __( 'You do not have permission to edit published artwork metadata.', 'pix-gallery' ),
			),
			403
		);
	}

	if ( 'pending' === $status && ! pix_theme_current_user_can_bulk_unapprove() ) {
		return new WP_REST_Response(
			array(
				'code'    => 'pix_forbidden_unapprove',
				'message' => __( 'You do not have permission to move published artworks back to Pending.', 'pix-gallery' ),
			),
			403
		);
	}

	$levels      = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
	$origins     = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();
	$default_cat = absint( get_option( 'default_category', 1 ) );

	$tags_to_add = array();
	if ( '' !== trim( $tags_add_raw ) ) {
		foreach ( explode( ',', $tags_add_raw ) as $part ) {
			$clean = ltrim( trim( sanitize_text_field( $part ) ), '#' );
			if ( '' !== $clean ) {
				$tags_to_add[] = $clean;
			}
		}
		$tags_to_add = array_values( array_unique( $tags_to_add ) );
	}

	$tags_to_remove = array();
	if ( '' !== trim( $tags_rem_raw ) ) {
		foreach ( explode( ',', $tags_rem_raw ) as $part ) {
			$clean = strtolower( ltrim( trim( sanitize_text_field( $part ) ), '#' ) );
			if ( '' !== $clean ) {
				$tags_to_remove[ $clean ]               = true;
				$tags_to_remove[ sanitize_title( $clean ) ] = true;
			}
		}
	}

	$series_names = array();
	if ( 'set' === $series_mode && '' !== trim( $series_raw ) ) {
		foreach ( explode( ',', $series_raw ) as $part ) {
			$clean = trim( sanitize_text_field( $part ) );
			if ( '' !== $clean ) {
				$series_names[] = $clean;
			}
		}
		$series_names = array_values( array_unique( $series_names ) );
	}

	$updated          = array();
	$moved_to_pending = array();
	$failed           = array();

	foreach ( $post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Artwork not found.', 'pix-gallery' ),
			);
			continue;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'You do not have permission to edit this artwork.', 'pix-gallery' ),
			);
			continue;
		}

		if ( '' !== $rating && taxonomy_exists( 'age_rating' ) && isset( $levels[ $rating ] ) ) {
			wp_set_object_terms( $post_id, array( $rating ), 'age_rating', false );
		}

		if ( taxonomy_exists( 'ai_origin' ) ) {
			if ( '__clear__' === $origin ) {
				wp_set_object_terms( $post_id, array(), 'ai_origin', false );
			} elseif ( '' !== $origin && isset( $origins[ $origin ] ) ) {
				wp_set_object_terms( $post_id, array( $origin ), 'ai_origin', false );
			}
		}

		if ( 'add' === $categories_mode && ! empty( $cat_ids_input ) ) {
			$existing = array_map( 'intval', wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) ) );
			$merged   = array_values( array_unique( array_merge( $existing, $cat_ids_input ) ) );
			if ( count( $merged ) > 1 && $default_cat > 0 ) {
				$uncat_term = get_term_by( 'slug', 'uncategorized', 'category' );
				$uncat_id   = ( $uncat_term instanceof WP_Term ) ? (int) $uncat_term->term_id : $default_cat;
				$merged     = array_values(
					array_filter(
						$merged,
						static function ( int $cid ) use ( $uncat_id ): bool {
							return $cid !== $uncat_id;
						}
					)
				);
			}
			if ( ! empty( $merged ) ) {
				wp_set_post_categories( $post_id, $merged, false );
			}
		} elseif ( 'replace' === $categories_mode ) {
			$target_cats = ! empty( $cat_ids_input ) ? $cat_ids_input : ( $default_cat > 0 ? array( $default_cat ) : array() );
			wp_set_post_categories( $post_id, $target_cats, false );
		}

		if ( ! empty( $tags_to_add ) ) {
			wp_set_post_tags( $post_id, $tags_to_add, true );
		}

		if ( ! empty( $tags_to_remove ) ) {
			$current_tags = wp_get_post_tags( $post_id );
			if ( is_array( $current_tags ) && ! empty( $current_tags ) ) {
				$remaining = array();
				foreach ( $current_tags as $tag_term ) {
					if ( ! $tag_term instanceof WP_Term ) {
						continue;
					}
					$name_lc = strtolower( $tag_term->name );
					$slug_lc = strtolower( $tag_term->slug );
					if ( isset( $tags_to_remove[ $name_lc ] ) || isset( $tags_to_remove[ $slug_lc ] ) ) {
						continue;
					}
					$remaining[] = $tag_term->name;
				}
				wp_set_post_tags( $post_id, $remaining, false );
			}
		}

		if ( taxonomy_exists( 'pix_series' ) ) {
			if ( 'clear' === $series_mode ) {
				wp_set_object_terms( $post_id, array(), 'pix_series', false );
			} elseif ( 'set' === $series_mode && ! empty( $series_names ) ) {
				wp_set_object_terms( $post_id, $series_names, 'pix_series', false );
			}
		}

		if ( 'pending' === $status && 'pending' !== $post->post_status ) {
			$res = wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'pending',
				),
				true
			);
			if ( is_wp_error( $res ) ) {
				$failed[] = array(
					'id'     => $post_id,
					'reason' => $res->get_error_message(),
				);
				continue;
			}
			$moved_to_pending[] = $post_id;
		}

		$updated[] = $post_id;
	}

	if ( ! empty( $updated ) && function_exists( 'pix_theme_bump_cache_generation' ) ) {
		pix_theme_bump_cache_generation(
			false,
			sprintf(
				/* translators: %d: Number of artworks updated */
				__( 'Bulk updated %d artwork(s)', 'pix-gallery' ),
				count( $updated )
			)
		);
	}

	if ( ! empty( $updated ) && function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event(
			'artwork_bulk_edited',
			'post',
			count( $updated ) === 1 ? (int) $updated[0] : 0,
			sprintf( '%d artwork(s)', count( $updated ) ),
			array( 'post_ids' => array_slice( $updated, 0, 50 ) )
		);
	}
	if ( ! empty( $moved_to_pending ) && function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event(
			'artwork_unapproved',
			'post',
			count( $moved_to_pending ) === 1 ? (int) $moved_to_pending[0] : 0,
			sprintf( '%d artwork(s)', count( $moved_to_pending ) ),
			array( 'post_ids' => array_slice( $moved_to_pending, 0, 50 ) )
		);
	}

	$response = new WP_REST_Response(
		array(
			'updated'         => $updated,
			'movedToPending'  => $moved_to_pending,
			'failed'          => $failed,
			'pendingCount'    => pix_theme_bulk_get_pending_count(),
			'cacheGeneration' => function_exists( 'pix_theme_get_cache_generation' ) ? pix_theme_get_cache_generation() : 1,
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );

	return $response;
}

/**
 * Handle POST /pix-gallery/v1/bulk/trash.
 */
function pix_theme_rest_bulk_trash( WP_REST_Request $request ): WP_REST_Response {
	$post_ids = pix_theme_bulk_sanitize_post_ids( $request->get_param( 'post_ids' ) );
	$trashed  = array();
	$failed   = array();

	foreach ( $post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Artwork not found.', 'pix-gallery' ),
			);
			continue;
		}

		$can_trash = function_exists( 'pix_theme_current_user_can_trash_artwork' )
			? pix_theme_current_user_can_trash_artwork( $post_id )
			: current_user_can( 'delete_post', $post_id );

		if ( ! $can_trash ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'You do not have permission to trash this artwork.', 'pix-gallery' ),
			);
			continue;
		}

		if ( 'trash' === $post->post_status ) {
			$trashed[] = $post_id;
			continue;
		}

		$ok = wp_trash_post( $post_id );
		if ( ! $ok ) {
			$failed[] = array(
				'id'     => $post_id,
				'reason' => __( 'Failed to move artwork to Trash.', 'pix-gallery' ),
			);
			continue;
		}

		if ( function_exists( 'pix_log_audit_event' ) ) {
			pix_log_audit_event( 'artwork_trashed', 'post', $post_id, wp_strip_all_tags( get_the_title( $post ) ), array( 'source' => 'bulk_edit' ) );
		}
		$trashed[] = $post_id;
	}

	$response = new WP_REST_Response(
		array(
			'trashed'      => $trashed,
			'failed'       => $failed,
			'pendingCount' => pix_theme_bulk_get_pending_count(),
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );

	return $response;
}

/**
 * Handle POST /pix-gallery/v1/bulk/reclassify (single item per request for live progress & timeout safety).
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_theme_rest_bulk_reclassify( WP_REST_Request $request ) {
	if ( ! function_exists( 'pix_reclassify_post_with_ai' ) || ! function_exists( 'pix_get_effective_ai_agent' ) ) {
		return new WP_Error(
			'pix_ai_unavailable',
			__( 'AI reclassification is not available.', 'pix-gallery' ),
			array( 'status' => 503 )
		);
	}

	$provider_param   = sanitize_key( (string) $request->get_param( 'provider' ) );
	$confirm_explicit = rest_sanitize_boolean( $request->get_param( 'confirm_explicit' ) );
	$post_id          = absint( $request->get_param( 'post_id' ) );
	$effective        = pix_get_effective_ai_agent( get_current_user_id(), $provider_param );

	if ( empty( $effective['available'] ) ) {
		return new WP_Error(
			'pix_ai_unavailable',
			__( 'No AI provider is active or configured. Configure a provider in Settings → Connectors.', 'pix-gallery' ),
			array( 'status' => 503 )
		);
	}

	$post = get_post( $post_id );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return new WP_Error(
			'pix_artwork_not_found',
			__( 'Artwork not found.', 'pix-gallery' ),
			array( 'status' => 404 )
		);
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error(
			'pix_forbidden',
			__( 'You do not have permission to edit this artwork.', 'pix-gallery' ),
			array( 'status' => 403 )
		);
	}

	if ( function_exists( 'pix_rating_requires_ai_confirmation' ) && function_exists( 'pix_get_post_rating' ) ) {
		$rating_info = pix_get_post_rating( $post_id );
		if ( pix_rating_requires_ai_confirmation( $rating_info['slug'] ) && ! $confirm_explicit ) {
			return new WP_Error(
				'explicit_confirmation_required',
				sprintf(
					/* translators: 1: Rating label, 2: Provider label */
					__( '%1$s-rated artwork requires confirmation before sending to %2$s.', 'pix-gallery' ),
					$rating_info['label'],
					$effective['label']
				),
				array( 'status' => 409 )
			);
		}
	}

	$res = pix_reclassify_post_with_ai( $post_id, $provider_param, true );
	if ( is_wp_error( $res ) ) {
		return $res;
	}

	$new_rating = function_exists( 'pix_get_post_rating' ) ? pix_get_post_rating( $post_id )['slug'] : '';

	$response = new WP_REST_Response(
		array(
			'updated'       => true,
			'postId'        => $post_id,
			'providerLabel' => (string) ( $res['provider_label'] ?? $effective['label'] ),
			'rating'        => $new_rating,
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );

	return $response;
}

/**
 * Render the sticky Bulk Edit toolbar, metadata drawer, confirmation modal, and toast for admins/approvers.
 */
function pix_theme_render_bulk_edit_ui(): void {
	if ( ! function_exists( 'pix_theme_is_gallery_listing_view' ) || ! pix_theme_is_gallery_listing_view() ) {
		return;
	}
	if ( ! pix_theme_current_user_can_bulk_manage() ) {
		return;
	}

	$opts = pix_theme_get_bulk_edit_options();
	?>
	<div class="pix-bulk-toolbar" data-pix-bulk-toolbar hidden>
		<div class="pix-bulk-bar-row">
			<div class="pix-bulk-left">
				<label class="pix-bulk-select-all">
					<input type="checkbox" data-pix-bulk-select-all />
					<span><?php esc_html_e( 'Select All', 'pix-gallery' ); ?></span>
				</label>
				<span class="pix-bulk-count" data-pix-bulk-count><?php esc_html_e( '0 selected', 'pix-gallery' ); ?></span>
				<button type="button" class="pix-bulk-link-btn" data-pix-bulk-clear-sel hidden>
					<?php esc_html_e( 'Clear', 'pix-gallery' ); ?>
				</button>
			</div>

			<div class="pix-bulk-actions">
				<?php if ( ! empty( $opts['canEdit'] ) ) : ?>
					<button type="button" class="pix-bulk-btn" data-pix-bulk-drawer-toggle aria-expanded="false">
						<?php esc_html_e( 'Edit Fields', 'pix-gallery' ); ?>
					</button>
				<?php endif; ?>

				<?php if ( ! empty( $opts['canAi'] ) && ! empty( $opts['aiAvailable'] ) ) : ?>
					<?php if ( count( $opts['aiProviders'] ) > 1 ) : ?>
						<label class="screen-reader-text" for="pix-bulk-ai-provider"><?php esc_html_e( 'AI provider', 'pix-gallery' ); ?></label>
						<select id="pix-bulk-ai-provider" class="pix-sort-select" data-pix-bulk-ai-provider>
							<?php foreach ( $opts['aiProviders'] as $prov ) : ?>
								<option value="<?php echo esc_attr( $prov['id'] ); ?>" <?php selected( $opts['aiProvider']['id'], $prov['id'] ); ?>>
									<?php echo esc_html( $prov['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>
					<button type="button" class="pix-bulk-btn pix-bulk-btn-ai" data-pix-bulk-ai disabled>
						<span aria-hidden="true">&#10024;</span>
						<span><?php esc_html_e( 'Send to AI Agent', 'pix-gallery' ); ?></span>
					</button>
				<?php endif; ?>

				<?php if ( ! empty( $opts['canUnapprove'] ) ) : ?>
					<button type="button" class="pix-bulk-btn" data-pix-bulk-pending disabled>
						<?php esc_html_e( 'Move to Pending', 'pix-gallery' ); ?>
					</button>
				<?php endif; ?>

				<?php if ( ! empty( $opts['canTrash'] ) ) : ?>
					<button type="button" class="pix-bulk-btn pix-bulk-btn-danger" data-pix-bulk-trash disabled>
						<?php esc_html_e( 'Trash', 'pix-gallery' ); ?>
					</button>
				<?php endif; ?>

				<button type="button" class="pix-bulk-btn pix-bulk-btn-ghost" data-pix-bulk-exit>
					<?php esc_html_e( 'Done', 'pix-gallery' ); ?>
				</button>
			</div>
		</div>

		<div class="pix-bulk-progress" data-pix-bulk-progress hidden role="status" aria-live="polite"></div>

		<?php if ( ! empty( $opts['canEdit'] ) ) : ?>
		<div class="pix-bulk-drawer" data-pix-bulk-drawer hidden>
			<div class="pix-bulk-drawer-grid">
				<?php if ( ! empty( $opts['ratings'] ) ) : ?>
					<div class="pix-bulk-field">
						<label for="pix-bulk-rating"><?php esc_html_e( 'Age Rating', 'pix-gallery' ); ?></label>
						<select id="pix-bulk-rating" class="pix-bulk-input" data-pix-bulk-rating>
							<option value=""><?php esc_html_e( '— No change —', 'pix-gallery' ); ?></option>
							<?php foreach ( $opts['ratings'] as $r ) : ?>
								<option value="<?php echo esc_attr( $r['slug'] ); ?>"><?php echo esc_html( $r['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $opts['origins'] ) ) : ?>
					<div class="pix-bulk-field">
						<label for="pix-bulk-origin"><?php esc_html_e( 'AI Origin', 'pix-gallery' ); ?></label>
						<select id="pix-bulk-origin" class="pix-bulk-input" data-pix-bulk-origin>
							<option value=""><?php esc_html_e( '— No change —', 'pix-gallery' ); ?></option>
							<option value="__clear__"><?php esc_html_e( 'Clear AI Origin', 'pix-gallery' ); ?></option>
							<?php foreach ( $opts['origins'] as $o ) : ?>
								<option value="<?php echo esc_attr( $o['slug'] ); ?>"><?php echo esc_html( $o['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>

				<?php if ( taxonomy_exists( 'pix_series' ) ) : ?>
					<div class="pix-bulk-field">
						<label for="pix-bulk-series-mode"><?php esc_html_e( 'Series', 'pix-gallery' ); ?></label>
						<div class="pix-bulk-inline-row">
							<select id="pix-bulk-series-mode" class="pix-bulk-input" data-pix-bulk-series-mode>
								<option value="keep"><?php esc_html_e( 'Keep', 'pix-gallery' ); ?></option>
								<option value="set"><?php esc_html_e( 'Set to…', 'pix-gallery' ); ?></option>
								<option value="clear"><?php esc_html_e( 'Clear', 'pix-gallery' ); ?></option>
							</select>
							<input
								type="text"
								class="pix-bulk-input"
								data-pix-bulk-series-input
								data-pix-autocomplete="pix_series"
								autocomplete="off"
								list="pix-bulk-series-datalist"
								placeholder="<?php esc_attr_e( 'Series name', 'pix-gallery' ); ?>"
								hidden
							/>
							<?php if ( ! empty( $opts['series'] ) ) : ?>
								<datalist id="pix-bulk-series-datalist">
									<?php foreach ( $opts['series'] as $s_term ) : ?>
										<option value="<?php echo esc_attr( $s_term['name'] ); ?>"></option>
									<?php endforeach; ?>
								</datalist>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>

				<div class="pix-bulk-field">
					<label for="pix-bulk-tags-add"><?php esc_html_e( 'Add Tags', 'pix-gallery' ); ?></label>
					<input
						id="pix-bulk-tags-add"
						type="text"
						class="pix-bulk-input"
						data-pix-bulk-tags-add
						data-pix-autocomplete="post_tag"
						autocomplete="off"
						placeholder="<?php esc_attr_e( 'comma-separated, e.g. portrait, sunlit', 'pix-gallery' ); ?>"
					/>
				</div>

				<div class="pix-bulk-field">
					<label for="pix-bulk-tags-remove"><?php esc_html_e( 'Remove Tags', 'pix-gallery' ); ?></label>
					<input
						id="pix-bulk-tags-remove"
						type="text"
						class="pix-bulk-input"
						data-pix-bulk-tags-remove
						data-pix-autocomplete="post_tag"
						autocomplete="off"
						placeholder="<?php esc_attr_e( 'comma-separated tags to remove', 'pix-gallery' ); ?>"
					/>
				</div>

				<?php if ( ! empty( $opts['categories'] ) ) : ?>
					<div class="pix-bulk-field pix-bulk-field-wide">
						<div class="pix-bulk-cat-head">
							<label for="pix-bulk-cat-mode"><?php esc_html_e( 'Categories', 'pix-gallery' ); ?></label>
							<select id="pix-bulk-cat-mode" class="pix-sort-select" data-pix-bulk-cat-mode>
								<option value="keep"><?php esc_html_e( 'Keep existing', 'pix-gallery' ); ?></option>
								<option value="add"><?php esc_html_e( 'Add selected', 'pix-gallery' ); ?></option>
								<option value="replace"><?php esc_html_e( 'Replace with selected', 'pix-gallery' ); ?></option>
							</select>
						</div>
						<div class="pix-bulk-cat-chips" data-pix-bulk-cat-chips>
							<?php foreach ( $opts['categories'] as $cat ) : ?>
								<button
									type="button"
									class="pix-chip"
									data-pix-bulk-cat-chip="<?php echo esc_attr( (string) $cat['id'] ); ?>"
									aria-pressed="false"
								>
									<?php echo esc_html( $cat['name'] ); ?>
								</button>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<div class="pix-bulk-drawer-footer">
				<button type="button" class="pix-bulk-btn pix-bulk-btn-ghost" data-pix-bulk-reset-fields>
					<?php esc_html_e( 'Reset Fields', 'pix-gallery' ); ?>
				</button>
				<button type="button" class="pix-bulk-btn pix-bulk-btn-primary" data-pix-bulk-apply disabled>
					<?php esc_html_e( 'Apply to Selected', 'pix-gallery' ); ?>
				</button>
			</div>
		</div>
		<?php endif; ?>
	</div>

	<div class="pix-ss-confirm" data-pix-bulk-modal role="alertdialog" aria-modal="true" aria-labelledby="pix-bulk-modal-title" hidden>
		<div class="pix-ss-confirm-card">
			<h3 id="pix-bulk-modal-title" data-pix-bulk-modal-title></h3>
			<p class="pix-ss-confirm-desc" data-pix-bulk-modal-desc></p>
			<div class="pix-ss-confirm-actions">
				<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-bulk-modal-cancel>
					<?php esc_html_e( 'Cancel', 'pix-gallery' ); ?>
				</button>
				<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-bulk-modal-alt hidden></button>
				<button type="button" class="pix-ss-btn pix-ss-btn-text pix-ss-btn-danger-solid" data-pix-bulk-modal-ok></button>
			</div>
		</div>
	</div>

	<div class="pix-bulk-toast" data-pix-bulk-toast role="status" aria-live="polite" hidden></div>
	<?php
}
