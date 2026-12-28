<?php
/**
 * Named Bookmark Collections: per-user collections with optional shareable links
 * that strictly honor every viewer's content rating and mute rules.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_COLLECTIONS_MAX', 30 );
define( 'PIX_COLLECTION_POSTS_MAX', 500 );

/**
 * Retrieve the shared collections lookup index (token => ['user_id' => int, 'collection_id' => string]).
 *
 * @return array<string, array{user_id: int, collection_id: string}>
 */
function pix_get_shared_collections_index(): array {
	$raw = get_option( 'pix_shared_collections_index', array() );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Persist the shared collections lookup index (autoload disabled).
 *
 * @param array<string, array{user_id: int, collection_id: string}> $index Index map.
 */
function pix_save_shared_collections_index( array $index ): void {
	if ( false === get_option( 'pix_shared_collections_index', false ) ) {
		add_option( 'pix_shared_collections_index', $index, '', false );
	} else {
		update_option( 'pix_shared_collections_index', $index, false );
	}
}

/**
 * Generate a share URL for a collection token.
 */
function pix_get_collection_share_url( string $token ): string {
	$token = preg_replace( '/[^a-zA-Z0-9]/', '', $token );
	if ( '' === $token ) {
		return '';
	}
	$base = function_exists( 'pix_get_bookmarks_page_url' ) ? pix_get_bookmarks_page_url() : '';
	if ( '' === $base ) {
		$base = home_url( '/bookmarks/' );
	}
	return add_query_arg( 'collection', $token, $base );
}

/**
 * Normalize a single stored collection entry.
 *
 * @param array<string, mixed> $col Raw collection.
 * @return array<string, mixed>|null
 */
function pix_normalize_collection_entry( array $col ): ?array {
	$id   = sanitize_key( (string) ( $col['id'] ?? '' ) );
	$name = trim( sanitize_text_field( (string) ( $col['name'] ?? '' ) ) );
	if ( '' === $id || '' === $name ) {
		return null;
	}

	$post_ids = array();
	$seen     = array();
	if ( isset( $col['post_ids'] ) && is_array( $col['post_ids'] ) ) {
		foreach ( $col['post_ids'] as $raw_id ) {
			$pid = absint( $raw_id );
			if ( $pid > 0 && ! isset( $seen[ $pid ] ) ) {
				$seen[ $pid ] = true;
				$post_ids[]   = $pid;
				if ( count( $post_ids ) >= PIX_COLLECTION_POSTS_MAX ) {
					break;
				}
			}
		}
	}

	$is_public   = ! empty( $col['is_public'] );
	$share_token = $is_public ? preg_replace( '/[^a-zA-Z0-9]/', '', (string) ( $col['share_token'] ?? '' ) ) : '';
	if ( $is_public && '' === $share_token ) {
		$is_public = false;
	}

	return array(
		'id'          => $id,
		'name'        => mb_substr( $name, 0, 80 ),
		'description' => mb_substr( trim( sanitize_textarea_field( (string) ( $col['description'] ?? '' ) ) ), 0, 240 ),
		'post_ids'    => $post_ids,
		'is_public'   => $is_public,
		'share_token' => $share_token,
		'created_at'  => max( 0, (int) ( $col['created_at'] ?? time() ) ),
		'updated_at'  => max( 0, (int) ( $col['updated_at'] ?? time() ) ),
	);
}

/**
 * Retrieve all named collections for a user (ordered as stored).
 *
 * @return array<int, array<string, mixed>>
 */
function pix_get_user_collections( ?int $user_id = null ): array {
	if ( null === $user_id ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id <= 0 ) {
		return array();
	}

	$raw = get_user_meta( $user_id, 'pix_bookmark_collections', true );
	if ( ! is_array( $raw ) ) {
		return array();
	}

	$out  = array();
	$seen = array();
	foreach ( $raw as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$norm = pix_normalize_collection_entry( $entry );
		if ( null !== $norm && ! isset( $seen[ $norm['id'] ] ) ) {
			$seen[ $norm['id'] ] = true;
			$out[]               = $norm;
			if ( count( $out ) >= PIX_COLLECTIONS_MAX ) {
				break;
			}
		}
	}

	return $out;
}

/**
 * Save a user's collections list.
 *
 * @param array<int, array<string, mixed>> $collections Collections array.
 */
function pix_save_user_collections( int $user_id, array $collections ): void {
	update_user_meta( $user_id, 'pix_bookmark_collections', array_values( $collections ) );
}

/**
 * Retrieve a single collection by ID for a user.
 *
 * @return array<string, mixed>|null
 */
function pix_get_user_collection( string $collection_id, ?int $user_id = null ): ?array {
	$collection_id = sanitize_key( $collection_id );
	foreach ( pix_get_user_collections( $user_id ) as $col ) {
		if ( $col['id'] === $collection_id ) {
			return $col;
		}
	}
	return null;
}

/**
 * Return the list of collection IDs belonging to the user that contain a given post.
 *
 * @return array<int, string>
 */
function pix_get_post_collection_ids( int $post_id, ?int $user_id = null ): array {
	if ( $post_id <= 0 ) {
		return array();
	}
	$ids = array();
	foreach ( pix_get_user_collections( $user_id ) as $col ) {
		if ( in_array( $post_id, $col['post_ids'], true ) ) {
			$ids[] = (string) $col['id'];
		}
	}
	return $ids;
}

/**
 * Format a collection for REST / JS consumption.
 *
 * @param array<string, mixed> $col Normalized collection entry.
 * @return array<string, mixed>
 */
function pix_serialize_collection( array $col ): array {
	return array(
		'id'          => (string) $col['id'],
		'name'        => (string) $col['name'],
		'description' => (string) $col['description'],
		'post_ids'    => array_values( array_map( 'intval', (array) $col['post_ids'] ) ),
		'count'       => count( (array) $col['post_ids'] ),
		'is_public'   => ! empty( $col['is_public'] ),
		'share_token' => (string) ( $col['share_token'] ?? '' ),
		'share_url'   => ! empty( $col['is_public'] ) ? pix_get_collection_share_url( (string) ( $col['share_token'] ?? '' ) ) : '',
		'created_at'  => (int) ( $col['created_at'] ?? 0 ),
		'updated_at'  => (int) ( $col['updated_at'] ?? 0 ),
	);
}

/**
 * Create a new named bookmark collection for a user.
 *
 * @return array<string, mixed>|WP_Error
 */
function pix_create_user_collection( int $user_id, string $name, string $description = '', bool $is_public = false ) {
	if ( $user_id <= 0 ) {
		return new WP_Error( 'pix_auth_required', __( 'You must be signed in.', 'pix-gallery-ratings' ), array( 'status' => 401 ) );
	}

	$name = trim( sanitize_text_field( $name ) );
	if ( '' === $name ) {
		return new WP_Error( 'pix_collection_name_required', __( 'Please enter a collection name.', 'pix-gallery-ratings' ), array( 'status' => 400 ) );
	}

	$collections = pix_get_user_collections( $user_id );
	if ( count( $collections ) >= PIX_COLLECTIONS_MAX ) {
		return new WP_Error(
			'pix_collections_limit',
			sprintf(
				/* translators: %d: Max collections */
				__( 'You can create up to %d collections.', 'pix-gallery-ratings' ),
				PIX_COLLECTIONS_MAX
			),
			array( 'status' => 400 )
		);
	}

	try {
		$id = 'col_' . bin2hex( random_bytes( 4 ) );
	} catch ( Throwable $e ) {
		$id = 'col_' . substr( md5( uniqid( '', true ) ), 0, 8 );
	}

	$share_token = '';
	if ( $is_public ) {
		try {
			$share_token = bin2hex( random_bytes( 12 ) );
		} catch ( Throwable $e ) {
			$share_token = substr( sha1( uniqid( '', true ) ), 0, 24 );
		}
	}

	$now = time();
	$col = array(
		'id'          => $id,
		'name'        => mb_substr( $name, 0, 80 ),
		'description' => mb_substr( trim( sanitize_textarea_field( $description ) ), 0, 240 ),
		'post_ids'    => array(),
		'is_public'   => $is_public && '' !== $share_token,
		'share_token' => $share_token,
		'created_at'  => $now,
		'updated_at'  => $now,
	);

	$collections[] = $col;
	pix_save_user_collections( $user_id, $collections );

	if ( $col['is_public'] ) {
		$index                 = pix_get_shared_collections_index();
		$index[ $share_token ] = array(
			'user_id'       => $user_id,
			'collection_id' => $id,
		);
		pix_save_shared_collections_index( $index );
	}

	return $col;
}

/**
 * Update an existing user collection (rename, description, public share toggle).
 *
 * @param array<string, mixed> $updates Keys: name, description, is_public.
 * @return array<string, mixed>|WP_Error
 */
function pix_update_user_collection( int $user_id, string $collection_id, array $updates ) {
	$collection_id = sanitize_key( $collection_id );
	$collections   = pix_get_user_collections( $user_id );
	$found_idx     = null;

	foreach ( $collections as $idx => $col ) {
		if ( $col['id'] === $collection_id ) {
			$found_idx = $idx;
			break;
		}
	}

	if ( null === $found_idx ) {
		return new WP_Error( 'pix_collection_not_found', __( 'Collection not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
	}

	$col = $collections[ $found_idx ];

	if ( array_key_exists( 'name', $updates ) ) {
		$name = trim( sanitize_text_field( (string) $updates['name'] ) );
		if ( '' === $name ) {
			return new WP_Error( 'pix_collection_name_required', __( 'Collection name cannot be empty.', 'pix-gallery-ratings' ), array( 'status' => 400 ) );
		}
		$col['name'] = mb_substr( $name, 0, 80 );
	}

	if ( array_key_exists( 'description', $updates ) ) {
		$col['description'] = mb_substr( trim( sanitize_textarea_field( (string) $updates['description'] ) ), 0, 240 );
	}

	if ( array_key_exists( 'is_public', $updates ) ) {
		$want_public = (bool) $updates['is_public'];
		$old_token   = (string) ( $col['share_token'] ?? '' );
		$index       = pix_get_shared_collections_index();

		if ( $want_public ) {
			if ( '' === $old_token ) {
				try {
					$new_token = bin2hex( random_bytes( 12 ) );
				} catch ( Throwable $e ) {
					$new_token = substr( sha1( uniqid( '', true ) ), 0, 24 );
				}
			} else {
				$new_token = $old_token;
			}
			$col['is_public']    = true;
			$col['share_token']  = $new_token;
			$index[ $new_token ] = array(
				'user_id'       => $user_id,
				'collection_id' => $collection_id,
			);
			pix_save_shared_collections_index( $index );
		} else {
			if ( '' !== $old_token && isset( $index[ $old_token ] ) ) {
				unset( $index[ $old_token ] );
				pix_save_shared_collections_index( $index );
			}
			$col['is_public']   = false;
			$col['share_token'] = '';
		}
	}

	$col['updated_at']         = time();
	$collections[ $found_idx ] = $col;
	pix_save_user_collections( $user_id, $collections );

	return $col;
}

/**
 * Delete a user collection (removes share index entry; leaves flat bookmarks intact).
 */
function pix_delete_user_collection( int $user_id, string $collection_id ): bool {
	$collection_id = sanitize_key( $collection_id );
	$collections   = pix_get_user_collections( $user_id );
	$next          = array();
	$deleted       = false;
	$old_token     = '';

	foreach ( $collections as $col ) {
		if ( $col['id'] === $collection_id ) {
			$deleted   = true;
			$old_token = (string) ( $col['share_token'] ?? '' );
			continue;
		}
		$next[] = $col;
	}

	if ( ! $deleted ) {
		return false;
	}

	pix_save_user_collections( $user_id, $next );

	if ( '' !== $old_token ) {
		$index = pix_get_shared_collections_index();
		if ( isset( $index[ $old_token ] ) ) {
			unset( $index[ $old_token ] );
			pix_save_shared_collections_index( $index );
		}
	}

	return true;
}

/**
 * Set the exact list of collections containing a post for a user.
 * Adding to any collection also ensures the post is in flat pix_bookmarked_posts.
 *
 * @param array<int, string> $collection_ids Target collection IDs.
 * @return array<string, mixed>|WP_Error
 */
function pix_set_post_collections( int $user_id, int $post_id, array $collection_ids ) {
	$post = get_post( $post_id );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
		return new WP_Error( 'pix_invalid_post', __( 'Artwork not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
	}

	$target = array();
	foreach ( $collection_ids as $cid ) {
		$clean = sanitize_key( (string) $cid );
		if ( '' !== $clean ) {
			$target[ $clean ] = true;
		}
	}

	if ( ! empty( $target ) && ! pix_can_view_post( $post_id, $user_id ) ) {
		return new WP_Error(
			'pix_rating_restricted',
			__( 'You cannot collect artwork hidden by your content preferences.', 'pix-gallery-ratings' ),
			array( 'status' => 403 )
		);
	}

	$collections = pix_get_user_collections( $user_id );
	$assigned    = array();
	$changed     = false;

	foreach ( $collections as $idx => $col ) {
		$id     = $col['id'];
		$posts  = $col['post_ids'];
		$exists = in_array( $post_id, $posts, true );
		$want   = isset( $target[ $id ] );

		if ( $want && ! $exists ) {
			array_unshift( $posts, $post_id );
			$collections[ $idx ]['post_ids']   = array_slice( array_values( array_unique( $posts ) ), 0, PIX_COLLECTION_POSTS_MAX );
			$collections[ $idx ]['updated_at'] = time();
			$changed                           = true;
		} elseif ( ! $want && $exists ) {
			$collections[ $idx ]['post_ids']   = array_values( array_diff( $posts, array( $post_id ) ) );
			$collections[ $idx ]['updated_at'] = time();
			$changed                           = true;
		}

		if ( $want ) {
			$assigned[] = $id;
		}
	}

	if ( $changed ) {
		pix_save_user_collections( $user_id, $collections );
	}

	// Ensure post is also saved in flat bookmarks when added to any collection.
	$bookmarked = pix_is_post_bookmarked( $post_id, $user_id );
	if ( ! empty( $assigned ) && ! $bookmarked ) {
		$bookmarks = pix_get_user_bookmarks( $user_id );
		array_unshift( $bookmarks, $post_id );
		$bookmarks = array_slice( array_values( array_unique( $bookmarks ) ), 0, PIX_BOOKMARKS_MAX );
		update_user_meta( $user_id, 'pix_bookmarked_posts', $bookmarks );
		if ( function_exists( 'pix_adjust_bookmark_count' ) ) {
			pix_adjust_bookmark_count( $post_id, 1 );
		}
		$bookmarked = true;
	}

	return array(
		'post_id'        => $post_id,
		'collection_ids' => $assigned,
		'bookmarked'     => $bookmarked,
		'collections'    => array_map( 'pix_serialize_collection', $collections ),
	);
}

/**
 * Remove a post from all of a user's collections (called when unbookmarking).
 */
function pix_remove_post_from_all_collections( int $user_id, int $post_id ): void {
	if ( $user_id <= 0 || $post_id <= 0 ) {
		return;
	}
	$collections = pix_get_user_collections( $user_id );
	$changed     = false;

	foreach ( $collections as $idx => $col ) {
		if ( in_array( $post_id, $col['post_ids'], true ) ) {
			$collections[ $idx ]['post_ids']   = array_values( array_diff( $col['post_ids'], array( $post_id ) ) );
			$collections[ $idx ]['updated_at'] = time();
			$changed                           = true;
		}
	}

	if ( $changed ) {
		pix_save_user_collections( $user_id, $collections );
	}
}

/**
 * Resolve a public shared collection by share token.
 *
 * @return array<string, mixed>|null
 */
function pix_resolve_shared_collection( string $token ): ?array {
	$token = preg_replace( '/[^a-zA-Z0-9]/', '', $token );
	if ( '' === $token ) {
		return null;
	}

	$index = pix_get_shared_collections_index();
	if ( empty( $index[ $token ] ) || ! is_array( $index[ $token ] ) ) {
		return null;
	}

	$owner_id = absint( $index[ $token ]['user_id'] ?? 0 );
	$col_id   = sanitize_key( (string) ( $index[ $token ]['collection_id'] ?? '' ) );
	if ( $owner_id <= 0 || '' === $col_id ) {
		return null;
	}

	$col = pix_get_user_collection( $col_id, $owner_id );
	if ( null === $col || empty( $col['is_public'] ) || ( $col['share_token'] ?? '' ) !== $token ) {
		return null;
	}

	$owner               = get_userdata( $owner_id );
	$col['owner_id']     = $owner_id;
	$col['owner_name']   = ( $owner instanceof WP_User ) ? $owner->display_name : __( 'Collector', 'pix-gallery-ratings' );
	$col['share_url']    = pix_get_collection_share_url( $token );
	return $col;
}

/**
 * Send noindex header when rendering a shared collection link.
 */
function pix_collections_send_shared_headers(): void {
	if ( is_admin() || ! isset( $_GET['collection'] ) ) {
		return;
	}
	if ( function_exists( 'pix_get_bookmarks_page_url' ) && is_page() ) {
		$bm_id = absint( get_option( 'pix_bookmarks_page_id', 0 ) );
		if ( ( $bm_id > 0 && get_queried_object_id() === $bm_id ) || has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'pix_bookmarks' ) ) {
			if ( ! headers_sent() ) {
				header( 'X-Robots-Tag: noindex, nofollow', true );
			}
		}
	}
}
add_action( 'template_redirect', 'pix_collections_send_shared_headers', 5 );

/**
 * Register REST routes for named bookmark collections.
 */
function pix_register_collections_rest_routes(): void {
	$auth_cb = static function (): bool {
		return is_user_logged_in();
	};

	register_rest_route(
		'pix/v1',
		'/collections',
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => $auth_cb,
				'callback'            => static function (): WP_REST_Response {
					$cols = pix_get_user_collections( get_current_user_id() );
					return rest_ensure_response(
						array(
							'collections' => array_map( 'pix_serialize_collection', $cols ),
						)
					);
				},
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => $auth_cb,
				'callback'            => static function ( WP_REST_Request $request ) {
					$name        = (string) $request->get_param( 'name' );
					$description = (string) $request->get_param( 'description' );
					$is_public   = rest_sanitize_boolean( $request->get_param( 'is_public' ) );
					$created     = pix_create_user_collection( get_current_user_id(), $name, $description, $is_public );
					if ( is_wp_error( $created ) ) {
						return $created;
					}
					return new WP_REST_Response(
						array(
							'collection'  => pix_serialize_collection( $created ),
							'collections' => array_map( 'pix_serialize_collection', pix_get_user_collections( get_current_user_id() ) ),
						),
						201
					);
				},
			),
		)
	);

	register_rest_route(
		'pix/v1',
		'/collections/assign',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $auth_cb,
			'callback'            => static function ( WP_REST_Request $request ) {
				$user_id = get_current_user_id();
				$post_id = absint( $request->get_param( 'post_id' ) );
				if ( $post_id <= 0 ) {
					return new WP_Error( 'pix_invalid_post', __( 'Invalid artwork ID.', 'pix-gallery-ratings' ), array( 'status' => 400 ) );
				}

				$single_col = sanitize_key( (string) $request->get_param( 'collection_id' ) );
				$action     = sanitize_key( (string) $request->get_param( 'action' ) );

				if ( '' !== $single_col && in_array( $action, array( 'add', 'remove' ), true ) ) {
					$current = pix_get_post_collection_ids( $post_id, $user_id );
					if ( 'add' === $action && ! in_array( $single_col, $current, true ) ) {
						$current[] = $single_col;
					} elseif ( 'remove' === $action ) {
						$current = array_values( array_diff( $current, array( $single_col ) ) );
					}
					$ids = $current;
				} else {
					$raw_ids = $request->get_param( 'collection_ids' );
					$ids     = is_array( $raw_ids ) ? array_map( 'strval', $raw_ids ) : array();
				}

				$res = pix_set_post_collections( $user_id, $post_id, $ids );
				return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
			},
		)
	);

	register_rest_route(
		'pix/v1',
		'/collections/(?P<id>[a-zA-Z0-9_-]+)',
		array(
			array(
				'methods'             => 'PATCH,PUT,POST',
				'permission_callback' => $auth_cb,
				'callback'            => static function ( WP_REST_Request $request ) {
					$id      = sanitize_key( (string) $request->get_param( 'id' ) );
					$updates = array();
					if ( null !== $request->get_param( 'name' ) ) {
						$updates['name'] = (string) $request->get_param( 'name' );
					}
					if ( null !== $request->get_param( 'description' ) ) {
						$updates['description'] = (string) $request->get_param( 'description' );
					}
					if ( null !== $request->get_param( 'is_public' ) ) {
						$updates['is_public'] = rest_sanitize_boolean( $request->get_param( 'is_public' ) );
					}
					$updated = pix_update_user_collection( get_current_user_id(), $id, $updates );
					if ( is_wp_error( $updated ) ) {
						return $updated;
					}
					return rest_ensure_response(
						array(
							'collection'  => pix_serialize_collection( $updated ),
							'collections' => array_map( 'pix_serialize_collection', pix_get_user_collections( get_current_user_id() ) ),
						)
					);
				},
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'permission_callback' => $auth_cb,
				'callback'            => static function ( WP_REST_Request $request ) {
					$id = sanitize_key( (string) $request->get_param( 'id' ) );
					if ( ! pix_delete_user_collection( get_current_user_id(), $id ) ) {
						return new WP_Error( 'pix_collection_not_found', __( 'Collection not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
					}
					return rest_ensure_response(
						array(
							'deleted'     => $id,
							'collections' => array_map( 'pix_serialize_collection', pix_get_user_collections( get_current_user_id() ) ),
						)
					);
				},
			),
		)
	);
}
add_action( 'rest_api_init', 'pix_register_collections_rest_routes' );
