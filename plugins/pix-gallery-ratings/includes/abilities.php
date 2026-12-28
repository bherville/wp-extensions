<?php
/**
 * WordPress Abilities API & MCP integration for Pix Gallery.
 *
 * Registers the `pix-gallery` ability category and 11 `pix/*` abilities with
 * `meta.show_in_rest = true` and `meta.mcp = { public: true, type: 'tool' }`,
 * so WordPress 7.2+, Jetpack MCP, and any MCP Adapter expose them automatically
 * with zero extra server or separate authentication stack.
 *
 * Safely no-ops on WordPress installs without the Abilities API.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared ability metadata helper matching the WordPress Abilities / MCP convention.
 *
 * @return array<string, mixed>
 */
function pix_ability_meta( bool $readonly, bool $destructive, bool $idempotent ): array {
	return array(
		'show_in_rest' => true,
		'mcp'          => array(
			'public' => true,
			'type'   => 'tool',
		),
		'annotations'  => array(
			'readonly'    => $readonly,
			'destructive' => $destructive,
			'idempotent'  => $idempotent,
		),
	);
}

/**
 * Serialize a single artwork post for Abilities / MCP responses.
 *
 * @return array<string, mixed>
 */
function pix_ability_serialize_artwork( WP_Post $post, bool $include_details = false ): array {
	$post_id = (int) $post->ID;
	$rating  = function_exists( 'pix_get_post_rating' )
		? pix_get_post_rating( $post_id )
		: array( 'slug' => 'g', 'label' => 'G' );
	$origin  = function_exists( 'pix_get_post_ai_origin' )
		? pix_get_post_ai_origin( $post_id )
		: null;

	$cats = wp_get_post_categories( $post_id, array( 'fields' => 'names' ) );
	$tags = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );
	$ser  = taxonomy_exists( 'pix_series' )
		? wp_get_object_terms( $post_id, 'pix_series', array( 'fields' => 'names' ) )
		: array();

	$thumb_id  = (int) get_post_thumbnail_id( $post_id );
	$thumb_url = $thumb_id > 0 ? (string) wp_get_attachment_image_url( $thumb_id, 'pix-card' ) : '';
	if ( '' === $thumb_url && $thumb_id > 0 ) {
		$thumb_url = (string) wp_get_attachment_url( $thumb_id );
	}
	$full_url  = $thumb_id > 0 ? (string) wp_get_attachment_url( $thumb_id ) : '';
	$img_count = function_exists( 'pix_count_post_images' ) ? pix_count_post_images( $post_id ) : ( $thumb_id > 0 ? 1 : 0 );

	$data = array(
		'id'             => $post_id,
		'title'          => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
		'url'            => 'publish' === $post->post_status ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post ),
		'status'         => (string) $post->post_status,
		'date'           => (string) get_post_time( 'c', true, $post ),
		'rating'         => array(
			'slug'  => (string) ( $rating['slug'] ?? 'g' ),
			'label' => (string) ( $rating['label'] ?? 'G' ),
		),
		'ai_origin'      => is_array( $origin )
			? array(
				'slug'  => (string) ( $origin['slug'] ?? '' ),
				'label' => (string) ( $origin['label'] ?? '' ),
			)
			: null,
		'categories'     => is_array( $cats ) ? array_values( $cats ) : array(),
		'tags'           => is_array( $tags ) ? array_values( $tags ) : array(),
		'series'         => is_array( $ser ) ? array_values( $ser ) : array(),
		'thumbnail_url'  => $thumb_url,
		'full_url'       => $full_url,
		'image_count'    => $img_count,
		'bookmark_count' => max( 0, (int) get_post_meta( $post_id, 'pix_bookmark_count', true ) ),
	);

	if ( $include_details ) {
		$dims = null;
		if ( $thumb_id > 0 ) {
			$meta = wp_get_attachment_metadata( $thumb_id );
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$dims = array(
					'width'  => (int) $meta['width'],
					'height' => (int) $meta['height'],
				);
			}
		}

		$data['excerpt']         = html_entity_decode( wp_strip_all_tags( get_the_excerpt( $post ) ), ENT_QUOTES, 'UTF-8' );
		$data['edit_url']        = current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id, 'raw' ) : '';
		$data['dimensions']      = $dims;
		$data['generation_meta'] = function_exists( 'pix_get_generation_meta' )
			? pix_get_generation_meta( $post_id, current_user_can( 'edit_others_posts' ) )
			: null;
	}

	return $data;
}

/**
 * Register the `pix-gallery` ability category.
 */
function pix_register_ability_category(): void {
	if ( ! function_exists( 'wp_register_ability_category' ) ) {
		return;
	}

	wp_register_ability_category(
		'pix-gallery',
		array(
			'label'       => __( 'Pix Gallery', 'pix-gallery-ratings' ),
			'description' => __( 'Artwork gallery search, review queue moderation, AI reclassification, cache telemetry, and role management.', 'pix-gallery-ratings' ),
		)
	);
}
add_action( 'wp_abilities_api_categories_init', 'pix_register_ability_category' );

/**
 * Register all Pix Gallery abilities on `wp_abilities_api_init`.
 */
function pix_register_abilities(): void {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	$perm_overview = static function (): bool {
		if ( function_exists( 'pix_dashboard_can_view_overview' ) ) {
			return pix_dashboard_can_view_overview();
		}
		return current_user_can( 'edit_posts' ) || current_user_can( 'manage_options' );
	};

	$perm_logged_in = static function (): bool {
		return is_user_logged_in();
	};

	$perm_approve = static function (): bool {
		return function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();
	};

	$perm_edit_or_approve = static function (): bool {
		return ( function_exists( 'pix_current_user_can_edit_published' ) && pix_current_user_can_edit_published() )
			|| ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() );
	};

	$perm_trash_or_approve = static function (): bool {
		return ( function_exists( 'pix_current_user_can_trash_published' ) && pix_current_user_can_trash_published() )
			|| ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() );
	};

	$perm_ai = static function (): bool {
		$can_ai = function_exists( 'pix_current_user_can_use_ai' ) && pix_current_user_can_use_ai();
		$can_ed = ( function_exists( 'pix_current_user_can_edit_published' ) && pix_current_user_can_edit_published() )
			|| ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() );
		return $can_ai && $can_ed;
	};

	$perm_cache = static function (): bool {
		return function_exists( 'pix_current_user_can_manage_cache' ) && pix_current_user_can_manage_cache();
	};

	$perm_roles = static function (): bool {
		return function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles();
	};

	// 1. pix/get-gallery-stats
	wp_register_ability(
		'pix/get-gallery-stats',
		array(
			'label'               => __( 'Get gallery statistics', 'pix-gallery-ratings' ),
			'description'         => __( 'Return published/pending/draft artwork counts, total bookmarks, age-rating and AI-origin breakdowns, WebP thumbnail status, and key Pix Gallery page URLs.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_overview,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( true, false, true ),
			'execute_callback'    => static function (): array {
				$metrics = function_exists( 'pix_dashboard_get_overview_metrics' )
					? pix_dashboard_get_overview_metrics()
					: array();
				$webp_on = function_exists( 'pix_webp_subsizes_active' ) && pix_webp_subsizes_active();
				$webp_p  = ( $webp_on && function_exists( 'pix_dashboard_get_webp_pending_count' ) )
					? pix_dashboard_get_webp_pending_count()
					: 0;

				return array_merge(
					$metrics,
					array(
						'webp' => array(
							'active'        => $webp_on,
							'pending_count' => $webp_p,
						),
						'urls' => array(
							'gallery' => home_url( '/' ),
							'upload'  => function_exists( 'pix_get_upload_page_url' ) ? pix_get_upload_page_url() : '',
							'review'  => function_exists( 'pix_get_review_page_url' ) ? pix_get_review_page_url() : '',
							'roles'   => function_exists( 'pix_get_roles_page_url' ) ? pix_get_roles_page_url() : '',
						),
					)
				);
			},
		)
	);

	// 2. pix/list-artworks
	wp_register_ability(
		'pix/list-artworks',
		array(
			'label'               => __( 'List or search artworks', 'pix-gallery-ratings' ),
			'description'         => __( 'Query gallery artworks filtered by age rating, AI origin, category, tag, series, search text (including visible prompts and models), status, and sort order.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_logged_in,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'rating'             => array( 'type' => 'string', 'description' => __( 'Age rating slug (e.g. g, pg, pg-13, r, ma, ma-scat).', 'pix-gallery-ratings' ) ),
					'origin'             => array( 'type' => 'string', 'description' => __( 'AI origin slug (ai-generated, ai-assisted, human).', 'pix-gallery-ratings' ) ),
					'category'           => array( 'type' => 'string', 'description' => __( 'Category slug.', 'pix-gallery-ratings' ) ),
					'tag'                => array( 'type' => 'string', 'description' => __( 'Tag slug.', 'pix-gallery-ratings' ) ),
					'series'             => array( 'type' => 'string', 'description' => __( 'Series slug.', 'pix-gallery-ratings' ) ),
					'search'             => array( 'type' => 'string', 'description' => __( 'Search text matching titles, tags, series, categories, and public prompts/models.', 'pix-gallery-ratings' ) ),
					'status'             => array( 'type' => 'string', 'enum' => array( 'publish', 'pending', 'draft' ), 'default' => 'publish' ),
					'sort'               => array( 'type' => 'string', 'enum' => array( 'newest', 'oldest', 'title', 'popular' ), 'default' => 'newest' ),
					'page'               => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 1 ),
					'per_page'           => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 ),
					'include_restricted' => array( 'type' => 'boolean', 'default' => false, 'description' => __( 'Editors only: bypass personal rating ceiling.', 'pix-gallery-ratings' ) ),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( true, false, true ),
			'execute_callback'    => static function ( $input = null ): array {
				$in       = is_array( $input ) ? $input : array();
				$is_ed    = current_user_can( 'edit_others_posts' );
				$status   = sanitize_key( (string) ( $in['status'] ?? 'publish' ) );
				if ( ! in_array( $status, array( 'publish', 'pending', 'draft' ), true ) || ( 'publish' !== $status && ! $is_ed ) ) {
					$status = 'publish';
				}

				$page     = max( 1, min( 100, (int) ( $in['page'] ?? 1 ) ) );
				$per_page = max( 1, min( 50, (int) ( $in['per_page'] ?? 20 ) ) );
				$sort     = sanitize_key( (string) ( $in['sort'] ?? 'newest' ) );

				$tax_query = array();
				$bypass    = $is_ed && ! empty( $in['include_restricted'] );
				if ( ! $bypass && function_exists( 'pix_get_effective_prefs' ) ) {
					$prefs = pix_get_effective_prefs();
					if ( ! empty( $prefs['disallowed_ratings'] ) ) {
						$tax_query[] = array(
							'taxonomy' => 'age_rating',
							'field'    => 'slug',
							'terms'    => $prefs['disallowed_ratings'],
							'operator' => 'NOT IN',
						);
					}
				}

				$tax_map = array(
					'rating'   => 'age_rating',
					'origin'   => 'ai_origin',
					'category' => 'category',
					'tag'      => 'post_tag',
					'series'   => 'pix_series',
				);
				foreach ( $tax_map as $arg_key => $tax_name ) {
					$slug = sanitize_title( (string) ( $in[ $arg_key ] ?? '' ) );
					if ( '' !== $slug && taxonomy_exists( $tax_name ) ) {
						$tax_query[] = array(
							'taxonomy' => $tax_name,
							'field'    => 'slug',
							'terms'    => array( $slug ),
							'operator' => 'IN',
						);
					}
				}

				$args = array(
					'post_type'           => 'post',
					'post_status'         => $status,
					'ignore_sticky_posts' => true,
					'paged'               => $page,
					'posts_per_page'      => $per_page,
				);

				if ( 'oldest' === $sort ) {
					$args['orderby'] = 'date';
					$args['order']   = 'ASC';
				} elseif ( 'title' === $sort ) {
					$args['orderby'] = 'title';
					$args['order']   = 'ASC';
				} elseif ( 'popular' === $sort ) {
					$args['meta_query'] = array(
						'relation'       => 'OR',
						'pix_bm_exists'  => array(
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
				} else {
					$args['orderby'] = 'date';
					$args['order']   = 'DESC';
				}

				if ( ! empty( $tax_query ) ) {
					$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_query );
				}

				$search = trim( sanitize_text_field( (string) ( $in['search'] ?? '' ) ) );
				if ( '' !== $search ) {
					$args['s'] = $search;
				}

				$query = new WP_Query( $args );
				$items = array();
				foreach ( $query->posts as $post ) {
					if ( $post instanceof WP_Post ) {
						$items[] = pix_ability_serialize_artwork( $post, false );
					}
				}

				return array(
					'total'       => (int) $query->found_posts,
					'total_pages' => (int) $query->max_num_pages,
					'page'        => $page,
					'items'       => $items,
				);
			},
		)
	);

	// 3. pix/get-artwork
	wp_register_ability(
		'pix/get-artwork',
		array(
			'label'               => __( 'Get artwork details', 'pix-gallery-ratings' ),
			'description'         => __( 'Retrieve full metadata for a single artwork post including dimensions, tags, series, and generation details (respecting rating ceilings and prompt visibility).', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_logged_in,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( true, false, true ),
			'execute_callback'    => static function ( $input = null ) {
				$in      = is_array( $input ) ? $input : array();
				$post_id = absint( $in['post_id'] ?? 0 );
				$post    = get_post( $post_id );
				if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
					return new WP_Error( 'pix_artwork_not_found', __( 'Artwork not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
				}

				if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post_id ) ) {
					return new WP_Error( 'pix_forbidden', __( 'You do not have permission to view this artwork.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
				}

				if ( ! current_user_can( 'edit_others_posts' ) && function_exists( 'pix_can_view_post' ) && ! pix_can_view_post( $post_id ) ) {
					return new WP_Error( 'pix_rating_restricted', __( 'This artwork is hidden by your content rating preferences.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
				}

				return pix_ability_serialize_artwork( $post, true );
			},
		)
	);

	// 4. pix/list-review-queue
	wp_register_ability(
		'pix/list-review-queue',
		array(
			'label'               => __( 'List review queue', 'pix-gallery-ratings' ),
			'description'         => __( 'List pending artwork submissions awaiting approval in the Review Queue.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_approve,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'rating'   => array( 'type' => 'string', 'default' => 'all' ),
					'origin'   => array( 'type' => 'string', 'default' => 'all' ),
					'order'    => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ), 'default' => 'asc' ),
					'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
					'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 25 ),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( true, false, true ),
			'execute_callback'    => static function ( $input = null ): array {
				if ( ! function_exists( 'pix_query_review_queue' ) ) {
					return array( 'items' => array(), 'total' => 0 );
				}
				$in = is_array( $input ) ? $input : array();
				return pix_query_review_queue(
					array(
						'rating'   => sanitize_key( (string) ( $in['rating'] ?? 'all' ) ),
						'origin'   => sanitize_key( (string) ( $in['origin'] ?? 'all' ) ),
						'order'    => 'desc' === strtolower( (string) ( $in['order'] ?? 'asc' ) ) ? 'desc' : 'asc',
						'page'     => max( 1, (int) ( $in['page'] ?? 1 ) ),
						'per_page' => max( 1, min( 50, (int) ( $in['per_page'] ?? 25 ) ) ),
					)
				);
			},
		)
	);

	// 5. pix/approve-artwork
	wp_register_ability(
		'pix/approve-artwork',
		array(
			'label'               => __( 'Approve pending artworks', 'pix-gallery-ratings' ),
			'description'         => __( 'Approve and publish one or more pending artworks (optionally applying metadata edits such as title, age rating, AI origin, categories, tags, or series first).', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_approve,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_ids'    => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'minItems' => 1, 'maxItems' => 50 ),
					'title'       => array( 'type' => 'string' ),
					'age_rating'  => array( 'type' => 'string' ),
					'ai_origin'   => array( 'type' => 'string' ),
					'categories'  => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
					'tags'        => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'series'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'show_prompt' => array( 'type' => 'boolean' ),
				),
				'required'             => array( 'post_ids' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( false, false, false ),
			'execute_callback'    => static function ( $input = null ): array {
				$in       = is_array( $input ) ? $input : array();
				$raw_ids  = is_array( $in['post_ids'] ?? null ) ? $in['post_ids'] : array();
				$post_ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) ), 0, 50 );

				$edits = array();
				foreach ( array( 'title', 'age_rating', 'ai_origin', 'categories', 'tags', 'series', 'show_prompt' ) as $k ) {
					if ( array_key_exists( $k, $in ) ) {
						$edits[ $k ] = $in[ $k ];
					}
				}

				$approved   = array();
				$failed     = array();
				$approver   = get_current_user_id();
				$approved_t = gmdate( 'c' );
				$now        = current_time( 'mysql' );
				$now_gmt    = current_time( 'mysql', true );

				foreach ( $post_ids as $post_id ) {
					$post = get_post( $post_id );
					if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
						$failed[] = array( 'id' => $post_id, 'reason' => __( 'Artwork not found.', 'pix-gallery-ratings' ) );
						continue;
					}
					if ( 'pending' !== $post->post_status ) {
						$failed[] = array( 'id' => $post_id, 'reason' => __( 'Artwork is not pending review.', 'pix-gallery-ratings' ) );
						continue;
					}
					if ( ! current_user_can( 'publish_posts' ) || ! current_user_can( 'edit_post', $post_id ) ) {
						$failed[] = array( 'id' => $post_id, 'reason' => __( 'Permission denied.', 'pix-gallery-ratings' ) );
						continue;
					}

					if ( ! empty( $edits ) && function_exists( 'pix_apply_review_edits' ) ) {
						$res = pix_apply_review_edits( $post_id, $edits );
						if ( is_wp_error( $res ) ) {
							$failed[] = array( 'id' => $post_id, 'reason' => $res->get_error_message() );
							continue;
						}
					}

					$pub = wp_update_post(
						array(
							'ID'            => $post_id,
							'post_status'   => 'publish',
							'post_date'     => $now,
							'post_date_gmt' => $now_gmt,
							'edit_date'     => true,
						),
						true
					);

					if ( is_wp_error( $pub ) ) {
						$failed[] = array( 'id' => $post_id, 'reason' => $pub->get_error_message() );
						continue;
					}

					update_post_meta( $post_id, '_pix_approved_by', $approver );
					update_post_meta( $post_id, '_pix_approved_at', $approved_t );

					$approved[] = array(
						'id'    => $post_id,
						'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' ),
						'url'   => (string) get_permalink( $post_id ),
					);
				}

				if ( ! empty( $approved ) && function_exists( 'pix_bump_cache_generation' ) ) {
					pix_bump_cache_generation( false, 'ability-approve' );
				}

				return array(
					'approved'        => $approved,
					'failed'          => $failed,
					'remaining_count' => function_exists( 'pix_get_pending_review_count' ) ? pix_get_pending_review_count() : 0,
				);
			},
		)
	);

	// 6. pix/update-artwork
	wp_register_ability(
		'pix/update-artwork',
		array(
			'label'               => __( 'Update artwork metadata', 'pix-gallery-ratings' ),
			'description'         => __( 'Update title, age rating, AI origin, categories, tags, series, prompt visibility, or post status on an artwork (respecting published/unapprove capabilities).', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_edit_or_approve,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'title'       => array( 'type' => 'string' ),
					'age_rating'  => array( 'type' => 'string' ),
					'ai_origin'   => array( 'type' => 'string' ),
					'categories'  => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
					'tags'        => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'series'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'show_prompt' => array( 'type' => 'boolean' ),
					'status'      => array( 'type' => 'string', 'enum' => array( 'publish', 'pending', 'draft' ) ),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( false, false, true ),
			'execute_callback'    => static function ( $input = null ) {
				$in      = is_array( $input ) ? $input : array();
				$post_id = absint( $in['post_id'] ?? 0 );
				$post    = get_post( $post_id );

				if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
					return new WP_Error( 'pix_artwork_not_found', __( 'Artwork not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
				}
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					return new WP_Error( 'pix_forbidden', __( 'Permission denied.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
				}

				if ( 'publish' === $post->post_status && ( ! function_exists( 'pix_current_user_can_edit_published' ) || ! pix_current_user_can_edit_published() ) ) {
					return new WP_Error( 'pix_forbidden_edit_published', __( 'You do not have permission to edit published artworks.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
				}

				$edits = array();
				foreach ( array( 'title', 'age_rating', 'ai_origin', 'categories', 'tags', 'series', 'show_prompt' ) as $k ) {
					if ( array_key_exists( $k, $in ) ) {
						$edits[ $k ] = $in[ $k ];
					}
				}

				if ( ! empty( $edits ) && function_exists( 'pix_apply_review_edits' ) ) {
					$res = pix_apply_review_edits( $post_id, $edits, true );
					if ( is_wp_error( $res ) ) {
						return $res;
					}
				}

				if ( ! empty( $in['status'] ) ) {
					$new_status = sanitize_key( (string) $in['status'] );
					if ( $new_status !== $post->post_status && in_array( $new_status, array( 'publish', 'pending', 'draft' ), true ) ) {
						if ( 'publish' === $post->post_status && 'pending' === $new_status && ( ! function_exists( 'pix_current_user_can_unapprove' ) || ! pix_current_user_can_unapprove() ) ) {
							return new WP_Error( 'pix_forbidden_unapprove', __( 'You do not have permission to unapprove published artworks.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
						}
						if ( 'publish' === $new_status && ! current_user_can( 'publish_posts' ) ) {
							return new WP_Error( 'pix_forbidden_publish', __( 'You do not have permission to publish artworks.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
						}
						$u = wp_update_post( array( 'ID' => $post_id, 'post_status' => $new_status ), true );
						if ( is_wp_error( $u ) ) {
							return $u;
						}
					}
				}

				if ( function_exists( 'pix_bump_cache_generation' ) ) {
					pix_bump_cache_generation( false, 'ability-update' );
				}

				$fresh = get_post( $post_id );
				return $fresh instanceof WP_Post ? pix_ability_serialize_artwork( $fresh, true ) : array( 'id' => $post_id );
			},
		)
	);

	// 7. pix/trash-artwork
	wp_register_ability(
		'pix/trash-artwork',
		array(
			'label'               => __( 'Move artwork to Trash', 'pix-gallery-ratings' ),
			'description'         => __( 'Move an artwork post to WordPress Trash (reversible). Respects published trash vs pending review permissions.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_trash_or_approve,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( false, true, true ),
			'execute_callback'    => static function ( $input = null ) {
				$in      = is_array( $input ) ? $input : array();
				$post_id = absint( $in['post_id'] ?? 0 );
				$post    = get_post( $post_id );
				if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
					return new WP_Error( 'pix_artwork_not_found', __( 'Artwork not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
				}

				$allowed = ( 'publish' === $post->post_status )
					? ( function_exists( 'pix_current_user_can_trash_published' ) && pix_current_user_can_trash_published() )
					: ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() );

				if ( ! $allowed || ! current_user_can( 'delete_post', $post_id ) ) {
					return new WP_Error( 'pix_forbidden', __( 'You do not have permission to trash this artwork.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
				}

				if ( 'trash' !== $post->post_status ) {
					$trashed = wp_trash_post( $post_id );
					if ( ! $trashed ) {
						return new WP_Error( 'pix_trash_failed', __( 'Failed to move artwork to Trash.', 'pix-gallery-ratings' ), array( 'status' => 500 ) );
					}
				}

				if ( function_exists( 'pix_bump_cache_generation' ) ) {
					pix_bump_cache_generation( false, 'ability-trash' );
				}

				return array(
					'trashed' => true,
					'post_id' => $post_id,
					'title'   => html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' ),
				);
			},
		)
	);

	// 8. pix/reclassify-artwork
	wp_register_ability(
		'pix/reclassify-artwork',
		array(
			'label'               => __( 'Reclassify artwork with AI Agent', 'pix-gallery-ratings' ),
			'description'         => __( 'Send an artwork to a configured WordPress AI Client provider to reclassify its title, rating, origin, categories, and tags. Artworks at or above the warning threshold require confirm_explicit=true.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_ai,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'          => array( 'type' => 'integer', 'minimum' => 1 ),
					'provider'         => array( 'type' => 'string', 'default' => '' ),
					'confirm_explicit' => array( 'type' => 'boolean', 'default' => false ),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( false, false, false ),
			'execute_callback'    => static function ( $input = null ) {
				if ( ! function_exists( 'pix_reclassify_post_with_ai' ) ) {
					return new WP_Error( 'pix_ai_unavailable', __( 'AI reclassification is not available.', 'pix-gallery-ratings' ), array( 'status' => 503 ) );
				}

				$in               = is_array( $input ) ? $input : array();
				$post_id          = absint( $in['post_id'] ?? 0 );
				$provider         = sanitize_key( (string) ( $in['provider'] ?? '' ) );
				$confirm_explicit = ! empty( $in['confirm_explicit'] );
				$post             = get_post( $post_id );

				if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
					return new WP_Error( 'pix_artwork_not_found', __( 'Artwork not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
				}
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					return new WP_Error( 'pix_forbidden', __( 'Permission denied.', 'pix-gallery-ratings' ), array( 'status' => 403 ) );
				}

				if ( function_exists( 'pix_rating_requires_ai_confirmation' ) && function_exists( 'pix_get_post_rating' ) ) {
					$rating_info = pix_get_post_rating( $post_id );
					if ( pix_rating_requires_ai_confirmation( (string) $rating_info['slug'] ) && ! $confirm_explicit ) {
						return new WP_Error(
							'explicit_confirmation_required',
							sprintf(
								/* translators: %s: Rating label */
								__( '%s-rated artwork requires confirm_explicit=true before sending to an external AI provider.', 'pix-gallery-ratings' ),
								(string) $rating_info['label']
							),
							array( 'status' => 409 )
						);
					}
				}

				$res = pix_reclassify_post_with_ai( $post_id, $provider, true );
				if ( is_wp_error( $res ) ) {
					return $res;
				}

				$fresh = get_post( $post_id );
				return array(
					'updated'        => true,
					'provider_label' => (string) ( $res['provider_label'] ?? '' ),
					'artwork'        => $fresh instanceof WP_Post ? pix_ability_serialize_artwork( $fresh, true ) : array( 'id' => $post_id ),
				);
			},
		)
	);

	// 9. pix/get-cache-stats
	wp_register_ability(
		'pix/get-cache-stats',
		array(
			'label'               => __( 'Get cache statistics', 'pix-gallery-ratings' ),
			'description'         => __( 'Return live Pix Gallery cache configuration, generation number, hit-rate metrics, latency savings, per-channel stats, and Redis/object-cache telemetry.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_cache,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( true, false, true ),
			'execute_callback'    => static function (): array {
				return function_exists( 'pix_get_cache_dashboard_snapshot' )
					? pix_get_cache_dashboard_snapshot()
					: array();
			},
		)
	);

	// 10. pix/purge-cache
	wp_register_ability(
		'pix/purge-cache',
		array(
			'label'               => __( 'Purge Pix Gallery cache', 'pix-gallery-ratings' ),
			'description'         => __( 'Atomically bump the Pix Gallery cache generation to invalidate all cached gallery grids, slideshow batches, and query entries.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_cache,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'reason' => array( 'type' => 'string', 'default' => '' ),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( false, false, true ),
			'execute_callback'    => static function ( $input = null ): array {
				$in     = is_array( $input ) ? $input : array();
				$reason = sanitize_text_field( (string) ( $in['reason'] ?? '' ) );
				if ( '' === $reason ) {
					$reason = __( 'Purged via Abilities API / MCP', 'pix-gallery-ratings' );
				}
				$gen = function_exists( 'pix_bump_cache_generation' )
					? pix_bump_cache_generation( true, $reason )
					: 1;

				return array(
					'purged'     => true,
					'generation' => $gen,
					'reason'     => $reason,
				);
			},
		)
	);

	// 11. pix/list-roles
	wp_register_ability(
		'pix/list-roles',
		array(
			'label'               => __( 'List Pix roles & capabilities', 'pix-gallery-ratings' ),
			'description'         => __( 'Return a read-only summary of all WordPress/Pix roles, capability groups, and custom capabilities.', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => $perm_roles,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( true, false, true ),
			'execute_callback'    => static function (): array {
				if ( ! function_exists( 'pix_build_roles_manager_state' ) ) {
					return array();
				}
				$state = pix_build_roles_manager_state( array( 'per_page' => 1 ) );
				return array(
					'roles'               => $state['roles'] ?? array(),
					'capability_groups'   => $state['capability_groups'] ?? array(),
					'custom_capabilities' => $state['custom_capabilities'] ?? array(),
				);
			},
		)
	);

	// 12. pix/get-audit-log
	wp_register_ability(
		'pix/get-audit-log',
		array(
			'label'               => __( 'Get Pix Gallery audit log', 'pix-gallery-ratings' ),
			'description'         => __( 'Query recent moderation and administrative events (approvals, edits, unapprovals, trash actions, AI reclassifications, role changes, tag merges, and manual cache purges).', 'pix-gallery-ratings' ),
			'category'            => 'pix-gallery',
			'permission_callback' => static function (): bool {
				return function_exists( 'pix_current_user_can_view_audit_log' )
					? pix_current_user_can_view_audit_log()
					: current_user_can( 'manage_options' );
			},
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'action'      => array( 'type' => 'string', 'default' => '' ),
					'object_type' => array( 'type' => 'string', 'default' => '' ),
					'object_id'   => array( 'type' => 'integer', 'default' => 0 ),
					'actor_id'    => array( 'type' => 'integer', 'default' => 0 ),
					'search'      => array( 'type' => 'string', 'default' => '' ),
					'date_from'   => array( 'type' => 'string', 'default' => '' ),
					'date_to'     => array( 'type' => 'string', 'default' => '' ),
					'per_page'    => array( 'type' => 'integer', 'default' => 30 ),
					'page'        => array( 'type' => 'integer', 'default' => 1 ),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type' => 'object',
			),
			'meta'                => pix_ability_meta( true, false, true ),
			'execute_callback'    => static function ( $input = null ): array {
				if ( ! function_exists( 'pix_query_audit_log' ) ) {
					return array(
						'items'   => array(),
						'total'   => 0,
						'summary' => array( 'last_24h' => 0, 'last_7d' => 0, 'total' => 0 ),
					);
				}
				return pix_query_audit_log( is_array( $input ) ? $input : array() );
			},
		)
	);
}
add_action( 'wp_abilities_api_init', 'pix_register_abilities' );
