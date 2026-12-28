<?php
/**
 * Custom Web UI Artwork Upload Page (/upload/, shortcode [pix_upload_artwork]).
 *
 * Allows authorized users to manually upload single artworks or multi-image sets with
 * age ratings, AI origin tags, categories, tags, series, PNG generation metadata, and
 * optional AI Agent reclassification.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_UPLOAD_MAX_FILES', 10 );

/**
 * Return the front-end Upload Artwork page URL, or empty string if none is configured/published.
 */
function pix_get_upload_page_url(): string {
	$page_id = absint( get_option( 'pix_upload_page_id', 0 ) );
	if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
		return (string) get_permalink( $page_id );
	}

	$page = get_page_by_path( 'upload' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	return '';
}

/**
 * Check whether the current front-end request is rendering the Upload Artwork page.
 */
function pix_is_upload_page(): bool {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return false;
	}

	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return false;
	}

	$configured_id = absint( get_option( 'pix_upload_page_id', 0 ) );
	if ( $configured_id > 0 && $post_id === $configured_id ) {
		return true;
	}

	$post = get_post( $post_id );
	return $post instanceof WP_Post && has_shortcode( $post->post_content, 'pix_upload_artwork' );
}

/**
 * Prevent caching on the Upload Artwork page.
 */
function pix_upload_send_nocache_headers(): void {
	if ( pix_is_upload_page() ) {
		nocache_headers();
	}
}
add_action( 'template_redirect', 'pix_upload_send_nocache_headers', 5 );

/**
 * Collect taxonomy, capability, upload limit, and AI provider options for the Upload UI.
 *
 * @return array<string, mixed>
 */
function pix_get_upload_form_options(): array {
	$ratings = array();
	if ( function_exists( 'pix_get_rating_levels' ) ) {
		foreach ( pix_get_rating_levels() as $slug => $meta ) {
			$ratings[] = array(
				'slug'        => (string) $slug,
				'label'       => (string) ( $meta['label'] ?? strtoupper( $slug ) ),
				'name'        => (string) ( $meta['name'] ?? $slug ),
				'color'       => (string) ( $meta['color'] ?? '#64748b' ),
				'is_explicit' => function_exists( 'pix_is_explicit_rating' ) ? pix_is_explicit_rating( (string) $slug ) : false,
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

	$popular_tags = array();
	$tag_terms    = get_terms(
		array(
			'taxonomy'   => 'post_tag',
			'hide_empty' => false,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 24,
		)
	);
	if ( is_array( $tag_terms ) ) {
		foreach ( $tag_terms as $term ) {
			if ( $term instanceof WP_Term && '' !== trim( $term->name ) ) {
				$popular_tags[] = (string) $term->name;
			}
		}
	}

	$can_use_ai   = function_exists( 'pix_current_user_can_use_ai' ) && pix_current_user_can_use_ai();
	$ai_provider  = function_exists( 'pix_get_effective_ai_agent' )
		? pix_get_effective_ai_agent( get_current_user_id() )
		: array( 'id' => 'auto', 'label' => __( 'AI Agent', 'pix-gallery-ratings' ), 'available' => false );
	$ai_providers = array();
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

	return array(
		'ratings'      => $ratings,
		'origins'      => $origins,
		'categories'   => $categories,
		'series'       => $series,
		'popularTags'  => $popular_tags,
		'canPublish'   => current_user_can( 'publish_posts' ),
		'maxFileSize'  => (int) wp_max_upload_size(),
		'maxFiles'     => PIX_UPLOAD_MAX_FILES,
		'canUseAi'     => $can_use_ai,
		'aiAvailable'  => $can_use_ai && ! empty( $ai_provider['available'] ) && function_exists( 'pix_reclassify_post_with_ai' ),
		'aiProvider'   => $ai_provider,
		'aiProviders'  => $ai_providers,
		'aiWarnSlugs'  => function_exists( 'pix_get_ai_warn_rating_slugs' ) ? pix_get_ai_warn_rating_slugs() : array( 'ma', 'ma-scat' ),
	);
}

/**
 * Normalize PHP $_FILES entry into a flat list of single-file arrays.
 *
 * @param array<string, mixed> $raw Raw $_FILES['files'] entry.
 * @return array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}>
 */
function pix_upload_normalize_files_entry( array $raw ): array {
	if ( ! isset( $raw['name'] ) ) {
		return array();
	}

	if ( ! is_array( $raw['name'] ) ) {
		return array(
			array(
				'name'     => (string) $raw['name'],
				'type'     => (string) ( $raw['type'] ?? '' ),
				'tmp_name' => (string) ( $raw['tmp_name'] ?? '' ),
				'error'    => (int) ( $raw['error'] ?? UPLOAD_ERR_NO_FILE ),
				'size'     => (int) ( $raw['size'] ?? 0 ),
			),
		);
	}

	$out   = array();
	$count = count( $raw['name'] );
	for ( $i = 0; $i < $count; $i++ ) {
		$out[] = array(
			'name'     => (string) ( $raw['name'][ $i ] ?? '' ),
			'type'     => (string) ( $raw['type'][ $i ] ?? '' ),
			'tmp_name' => (string) ( $raw['tmp_name'][ $i ] ?? '' ),
			'error'    => (int) ( $raw['error'][ $i ] ?? UPLOAD_ERR_NO_FILE ),
			'size'     => (int) ( $raw['size'][ $i ] ?? 0 ),
		);
	}

	return $out;
}

/**
 * Split a CSV string into deduplicated sanitized taxonomy names.
 *
 * @return array<int, string>
 */
function pix_upload_parse_csv_names( string $raw, bool $strip_hash = false ): array {
	$out = array();
	foreach ( explode( ',', $raw ) as $part ) {
		$clean = trim( sanitize_text_field( $part ) );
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
 * Register REST endpoint: POST /wp-json/pix/v1/upload.
 */
function pix_register_upload_rest_route(): void {
	register_rest_route(
		'pix/v1',
		'/upload',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => static function (): bool {
				return pix_current_user_can_upload();
			},
			'callback'            => 'pix_rest_handle_web_upload',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_upload_rest_route' );

/**
 * Handle manual multipart artwork upload via REST API.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_handle_web_upload( WP_REST_Request $request ) {
	if ( ! function_exists( 'media_handle_sideload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$file_params = $request->get_file_params();
	$files       = isset( $file_params['files'] ) && is_array( $file_params['files'] )
		? pix_upload_normalize_files_entry( $file_params['files'] )
		: array();

	if ( empty( $files ) ) {
		return new WP_Error(
			'pix_upload_no_files',
			__( 'Please select at least one image to upload.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( count( $files ) > PIX_UPLOAD_MAX_FILES ) {
		return new WP_Error(
			'pix_upload_too_many',
			sprintf(
				/* translators: %d: Max allowed images */
				__( 'You can upload up to %d images per artwork post.', 'pix-gallery-ratings' ),
				PIX_UPLOAD_MAX_FILES
			),
			array( 'status' => 400 )
		);
	}

	$allowed_mimes = array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' );
	$max_bytes     = (int) wp_max_upload_size();

	// Validate every file before sideloading any of them.
	foreach ( $files as $idx => $file ) {
		$label = '' !== $file['name'] ? $file['name'] : sprintf( '#%d', $idx + 1 );

		if ( UPLOAD_ERR_OK !== $file['error'] || '' === $file['tmp_name'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error(
				'pix_upload_file_error',
				/* translators: %s: Filename */
				sprintf( __( 'Upload failed for %s. Please try again.', 'pix-gallery-ratings' ), $label ),
				array( 'status' => 400 )
			);
		}

		if ( $file['size'] <= 0 || ( $max_bytes > 0 && $file['size'] > $max_bytes ) ) {
			return new WP_Error(
				'pix_upload_size',
				sprintf(
					/* translators: 1: Filename, 2: Max size */
					__( '%1$s exceeds the maximum upload size (%2$s).', 'pix-gallery-ratings' ),
					$label,
					size_format( $max_bytes )
				),
				array( 'status' => 400 )
			);
		}

		$checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		$mime    = (string) ( $checked['type'] ?? '' );
		if ( ! in_array( $mime, $allowed_mimes, true ) ) {
			return new WP_Error(
				'pix_upload_type',
				/* translators: %s: Filename */
				sprintf( __( '%s must be a PNG, JPEG, WebP, or GIF image.', 'pix-gallery-ratings' ), $label ),
				array( 'status' => 400 )
			);
		}

		$img_info = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $img_info ) || empty( $img_info[0] ) || empty( $img_info[1] ) ) {
			return new WP_Error(
				'pix_upload_invalid_image',
				/* translators: %s: Filename */
				sprintf( __( '%s does not appear to be a valid image file.', 'pix-gallery-ratings' ), $label ),
				array( 'status' => 400 )
			);
		}
	}

	// Server-side duplicate detection (exact SHA-256 + 8x8 perceptual dHash) unless overridden.
	$ignore_duplicates = rest_sanitize_boolean( $request->get_param( 'ignore_duplicates' ) );
	if ( ! $ignore_duplicates && function_exists( 'pix_compute_image_hashes' ) && function_exists( 'pix_find_duplicate_artworks' ) ) {
		$dup_matches = array();
		foreach ( $files as $file ) {
			$hashes  = pix_compute_image_hashes( $file['tmp_name'] );
			$matches = pix_find_duplicate_artworks( $hashes['sha256'], $hashes['dhash'] );
			if ( ! empty( $matches ) ) {
				foreach ( $matches as $m ) {
					$m['source_file'] = $file['name'];
					$dup_matches[]    = $m;
				}
			}
		}
		if ( ! empty( $dup_matches ) ) {
			return new WP_Error(
				'pix_duplicate_detected',
				__( 'A matching or very similar artwork already exists in the gallery. Check "Upload anyway" to override.', 'pix-gallery-ratings' ),
				array(
					'status'  => 409,
					'matches' => array_slice( $dup_matches, 0, 5 ),
				)
			);
		}
	}

	// Sanitize post metadata.
	$title = sanitize_text_field( (string) $request->get_param( 'title' ) );
	if ( '' === $title ) {
		$base  = (string) pathinfo( $files[0]['name'], PATHINFO_FILENAME );
		$clean = trim( (string) preg_replace( '/[-_]+/', ' ', $base ) );
		$title = '' !== $clean ? ucwords( $clean ) : __( 'Untitled Artwork', 'pix-gallery-ratings' );
	}

	$caption = wp_kses_post( trim( (string) $request->get_param( 'caption' ) ) );

	$levels     = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
	$age_rating = sanitize_key( (string) $request->get_param( 'age_rating' ) );
	if ( ! isset( $levels[ $age_rating ] ) ) {
		$age_rating = 'g';
	}

	$origins   = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();
	$ai_origin = sanitize_key( (string) $request->get_param( 'ai_origin' ) );
	if ( '' !== $ai_origin && ! isset( $origins[ $ai_origin ] ) ) {
		$ai_origin = '';
	}

	$raw_cats = $request->get_param( 'categories' );
	$cat_ids  = array();
	if ( is_string( $raw_cats ) && '' !== trim( $raw_cats ) ) {
		$decoded = json_decode( $raw_cats, true );
		$list    = is_array( $decoded ) ? $decoded : explode( ',', $raw_cats );
		$cat_ids = array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) );
	} elseif ( is_array( $raw_cats ) ) {
		$cat_ids = array_values( array_unique( array_filter( array_map( 'absint', $raw_cats ) ) ) );
	}
	if ( empty( $cat_ids ) ) {
		$default_cat = absint( get_option( 'default_category', 1 ) );
		if ( $default_cat > 0 ) {
			$cat_ids = array( $default_cat );
		}
	}

	$tag_names    = pix_upload_parse_csv_names( (string) $request->get_param( 'tags' ), true );
	$series_names = pix_upload_parse_csv_names( (string) $request->get_param( 'series' ), false );

	$gen_generator       = sanitize_text_field( (string) $request->get_param( 'gen_generator' ) );
	$gen_model           = sanitize_text_field( (string) $request->get_param( 'gen_model' ) );
	$gen_params          = sanitize_text_field( (string) $request->get_param( 'gen_params' ) );
	$gen_prompt          = sanitize_textarea_field( (string) $request->get_param( 'gen_prompt' ) );
	$gen_negative_prompt = sanitize_textarea_field( (string) $request->get_param( 'gen_negative_prompt' ) );
	$raw_show_prompt     = $request->get_param( 'gen_show_prompt' );
	$gen_show_prompt     = ( null === $raw_show_prompt || '' === $raw_show_prompt ) ? true : rest_sanitize_boolean( $raw_show_prompt );

	$requested_status = sanitize_key( (string) $request->get_param( 'status' ) );
	if ( ! in_array( $requested_status, array( 'pending', 'publish', 'draft' ), true ) ) {
		$requested_status = 'pending';
	}
	$target_status = ( 'publish' === $requested_status && ! current_user_can( 'publish_posts' ) )
		? 'pending'
		: $requested_status;

	// Sideload all validated image files first (rolling back on error).
	$attachment_ids = array();
	$total_files    = count( $files );
	foreach ( $files as $idx => $file ) {
		$img_title = 1 === $total_files ? $title : sprintf( '%s (%d)', $title, $idx + 1 );
		$att_id    = media_handle_sideload(
			$file,
			0,
			$img_title,
			array(
				'post_title' => $img_title,
			)
		);

		if ( is_wp_error( $att_id ) ) {
			foreach ( $attachment_ids as $created_att_id ) {
				wp_delete_attachment( $created_att_id, true );
			}
			return new WP_Error(
				'pix_upload_sideload_failed',
				sprintf(
					/* translators: 1: Filename, 2: Error message */
					__( 'Failed to process %1$s: %2$s', 'pix-gallery-ratings' ),
					$file['name'],
					$att_id->get_error_message()
				),
				array( 'status' => 500 )
			);
		}

		$att_id = (int) $att_id;
		update_post_meta( $att_id, '_wp_attachment_image_alt', $title );
		$attachment_ids[] = $att_id;
	}

	// Build post content with caption + any extra gallery images.
	$blocks = array();
	if ( '' !== $caption ) {
		$blocks[] = "<!-- wp:paragraph -->\n<p>" . $caption . "</p>\n<!-- /wp:paragraph -->";
	}
	foreach ( array_slice( $attachment_ids, 1 ) as $extra_id ) {
		$extra_url = (string) wp_get_attachment_image_url( $extra_id, 'large' );
		if ( '' === $extra_url ) {
			$extra_url = (string) wp_get_attachment_url( $extra_id );
		}
		if ( '' === $extra_url ) {
			continue;
		}
		$blocks[] = sprintf(
			"<!-- wp:image {\"id\":%d,\"sizeSlug\":\"large\",\"linkDestination\":\"none\"} -->\n<figure class=\"wp-block-image size-large\"><img src=\"%s\" alt=\"%s\" class=\"wp-image-%d\"/></figure>\n<!-- /wp:image -->",
			$extra_id,
			esc_url( $extra_url ),
			esc_attr( $title ),
			$extra_id
		);
	}
	$post_content = implode( "\n\n", $blocks );

	// Insert initially as draft so attachments & ratings are always attached before publishing.
	$post_id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
			'post_title'   => $title,
			'post_content' => $post_content,
			'post_author'  => get_current_user_id(),
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		foreach ( $attachment_ids as $created_att_id ) {
			wp_delete_attachment( $created_att_id, true );
		}
		return $post_id;
	}

	$post_id = (int) $post_id;

	// Link every uploaded attachment to post_parent and set featured image.
	global $wpdb;
	foreach ( $attachment_ids as $att_id ) {
		$wpdb->update(
			$wpdb->posts,
			array( 'post_parent' => $post_id ),
			array( 'ID' => $att_id ),
			array( '%d' ),
			array( '%d' )
		);
		clean_post_cache( $att_id );
	}
	set_post_thumbnail( $post_id, $attachment_ids[0] );

	// Ensure exact SHA-256 and perceptual dHash are synced onto the post.
	if ( function_exists( 'pix_index_attachment_hashes' ) ) {
		foreach ( $attachment_ids as $att_id ) {
			if ( '' === (string) get_post_meta( $att_id, '_pix_file_sha256', true ) ) {
				pix_index_attachment_hashes( $att_id );
			}
		}
		if ( function_exists( 'pix_sync_primary_hashes_to_post' ) ) {
			pix_sync_primary_hashes_to_post( $post_id, $attachment_ids[0] );
		}
	}

	// Assign taxonomies.
	if ( taxonomy_exists( 'age_rating' ) ) {
		wp_set_object_terms( $post_id, array( $age_rating ), 'age_rating', false );
	}
	if ( taxonomy_exists( 'ai_origin' ) ) {
		wp_set_object_terms( $post_id, '' !== $ai_origin ? array( $ai_origin ) : array(), 'ai_origin', false );
	}
	if ( ! empty( $cat_ids ) ) {
		wp_set_post_categories( $post_id, $cat_ids, false );
	}
	if ( ! empty( $tag_names ) ) {
		wp_set_post_tags( $post_id, $tag_names, false );
	}
	if ( ! empty( $series_names ) && taxonomy_exists( 'pix_series' ) ) {
		wp_set_object_terms( $post_id, $series_names, 'pix_series', false );
	}

	// Store generation details if any field was supplied or prompt visibility was explicitly turned off.
	$has_gen_meta = '' !== $gen_generator
		|| '' !== $gen_model
		|| '' !== $gen_params
		|| '' !== $gen_prompt
		|| '' !== $gen_negative_prompt
		|| false === $gen_show_prompt;

	if ( $has_gen_meta ) {
		update_post_meta( $post_id, 'pix_gen_generator', $gen_generator );
		update_post_meta( $post_id, 'pix_gen_model', $gen_model );
		update_post_meta( $post_id, 'pix_gen_params', $gen_params );
		update_post_meta( $post_id, 'pix_gen_prompt', $gen_prompt );
		update_post_meta( $post_id, 'pix_gen_negative_prompt', $gen_negative_prompt );
		update_post_meta( $post_id, 'pix_gen_show_prompt', $gen_show_prompt );
	}

	// Transition to final status once media, ratings, and metadata are committed.
	if ( 'draft' !== $target_status ) {
		$status_res = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $target_status,
			),
			true
		);
		if ( is_wp_error( $status_res ) ) {
			$target_status = 'draft';
		}
	}

	// Optional AI Agent reclassification.
	$ai_result  = null;
	$ai_warning = '';
	$run_ai     = rest_sanitize_boolean( $request->get_param( 'run_ai' ) );
	if ( $run_ai && function_exists( 'pix_current_user_can_use_ai' ) && pix_current_user_can_use_ai() && function_exists( 'pix_reclassify_post_with_ai' ) ) {
		$ai_provider      = sanitize_key( (string) $request->get_param( 'ai_provider' ) );
		$confirm_explicit = rest_sanitize_boolean( $request->get_param( 'confirm_explicit' ) );
		$needs_confirm    = function_exists( 'pix_rating_requires_ai_confirmation' ) && pix_rating_requires_ai_confirmation( $age_rating );

		if ( $needs_confirm && ! $confirm_explicit ) {
			$ai_warning = __( 'Artwork uploaded, but AI reclassification was skipped because explicit-rating confirmation was not provided.', 'pix-gallery-ratings' );
		} else {
			$res = pix_reclassify_post_with_ai( $post_id, $ai_provider, true );
			if ( is_wp_error( $res ) ) {
				$ai_warning = sprintf(
					/* translators: %s: AI error message */
					__( 'Artwork uploaded, but AI reclassification failed: %s', 'pix-gallery-ratings' ),
					$res->get_error_message()
				);
			} else {
				$ai_result = array(
					'providerLabel' => (string) ( $res['provider_label'] ?? '' ),
				);
				if ( function_exists( 'pix_get_post_rating' ) ) {
					$age_rating = (string) ( pix_get_post_rating( $post_id )['slug'] ?? $age_rating );
				}
			}
		}
	}

	if ( function_exists( 'pix_bump_cache_generation' ) ) {
		pix_bump_cache_generation( false, 'web-upload' );
	}

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event(
			'artwork_uploaded',
			'post',
			$post_id,
			$title,
			array(
				'image_count' => count( $attachment_ids ),
				'status'      => $target_status,
				'rating'      => $age_rating,
			)
		);
	}

	$thumb_url = (string) wp_get_attachment_image_url( $attachment_ids[0], 'pix-card' );
	if ( '' === $thumb_url ) {
		$thumb_url = (string) wp_get_attachment_url( $attachment_ids[0] );
	}

	$response = new WP_REST_Response(
		array(
			'postId'       => $post_id,
			'title'        => wp_strip_all_tags( get_the_title( $post_id ) ),
			'status'       => $target_status,
			'viewUrl'      => 'publish' === $target_status ? (string) get_permalink( $post_id ) : (string) get_preview_post_link( $post_id ),
			'editUrl'      => (string) get_edit_post_link( $post_id, 'raw' ),
			'reviewUrl'    => function_exists( 'pix_get_review_page_url' ) ? pix_get_review_page_url() : '',
			'thumbnailUrl' => $thumb_url,
			'imageCount'   => count( $attachment_ids ),
			'rating'       => $age_rating,
			'aiResult'     => $ai_result,
			'aiWarning'    => $ai_warning,
		),
		201
	);
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );

	return $response;
}

/**
 * Shortcode [pix_upload_artwork] rendering the custom Web UI artwork uploader.
 */
function pix_render_upload_shortcode(): string {
	if ( ! is_user_logged_in() ) {
		$login_url = wp_login_url( get_permalink() ?: home_url( '/upload/' ) );
		return '<div class="pix-upload-page-wrap"><div class="pix-up-notice">'
			. '<h2>' . esc_html__( 'Sign in to upload artwork', 'pix-gallery-ratings' ) . '</h2>'
			. '<p>' . esc_html__( 'You must be signed in with an authorized account to upload artworks.', 'pix-gallery-ratings' ) . '</p>'
			. '<a class="pix-btn pix-btn-primary" href="' . esc_url( $login_url ) . '">' . esc_html__( 'Sign In', 'pix-gallery-ratings' ) . '</a>'
			. '</div></div>';
	}

	if ( ! pix_current_user_can_upload() ) {
		return '<div class="pix-upload-page-wrap"><div class="pix-up-notice">'
			. '<h2>' . esc_html__( 'Upload permission required', 'pix-gallery-ratings' ) . '</h2>'
			. '<p>' . esc_html__( 'Your account does not currently have permission to upload artworks. Ask an administrator to grant the "Upload Artworks (Web UI)" capability.', 'pix-gallery-ratings' ) . '</p>'
			. '<a class="pix-btn pix-btn-secondary" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to Gallery', 'pix-gallery-ratings' ) . '</a>'
			. '</div></div>';
	}

	ob_start();
	?>
	<div class="pix-upload-page-wrap">
		<div class="pix-upload-app" id="pix-upload-app" data-pix-upload-app>
			<div class="pix-up-loading"><?php esc_html_e( 'Loading uploader…', 'pix-gallery-ratings' ); ?></div>
		</div>
		<noscript>
			<div class="pix-up-notice">
				<p><?php esc_html_e( 'JavaScript is required to use the interactive artwork uploader.', 'pix-gallery-ratings' ); ?></p>
			</div>
		</noscript>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'pix_upload_artwork', 'pix_render_upload_shortcode' );

/**
 * Register native wp-admin submenu: Pix Gallery -> Upload Artwork (priority 16).
 */
function pix_register_upload_admin_menu(): void {
	if ( empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) || ! pix_current_user_can_upload() ) {
		return;
	}
	$cap = current_user_can( 'manage_options' ) ? 'manage_options' : 'pix_upload_artworks';
	add_submenu_page(
		'pix-gallery',
		__( 'Upload Artwork', 'pix-gallery-ratings' ),
		__( 'Upload Artwork', 'pix-gallery-ratings' ),
		$cap,
		'pix-gallery-upload',
		'pix_render_upload_admin_page'
	);
}
add_action( 'admin_menu', 'pix_register_upload_admin_menu', 16 );

/**
 * Render the native wp-admin Upload Artwork page using the unified admin chrome.
 */
function pix_render_upload_admin_page(): void {
	if ( ! pix_current_user_can_upload() ) {
		wp_die( esc_html__( 'You do not have permission to upload artworks.', 'pix-gallery-ratings' ), 403 );
	}
	$front_url   = pix_get_upload_page_url();
	$can_approve = function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1><?php esc_html_e( 'Upload Artwork', 'pix-gallery-ratings' ); ?></h1>
				<p class="description"><?php esc_html_e( 'Upload single artworks or multi-image sets with automatic PNG metadata extraction, duplicate detection, ratings, and tags.', 'pix-gallery-ratings' ); ?></p>
			</div>
			<div class="pix-admin-header-actions">
				<?php if ( $can_approve ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-review' ) ); ?>"><?php esc_html_e( 'Review Queue', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== $front_url ) : ?>
					<a class="button" href="<?php echo esc_url( $front_url ); ?>"><?php esc_html_e( 'Open Front-End Page ↗', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<div class="pix-upload-app" id="pix-upload-app" data-pix-upload-app>
			<div class="pix-up-loading"><?php esc_html_e( 'Loading uploader…', 'pix-gallery-ratings' ); ?></div>
		</div>
	</div>
	<?php
}
