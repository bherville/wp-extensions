<?php
/**
 * Gemini artwork reclassification via WordPress AI Client (wp_ai_client_prompt).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_GEMINI_MAX_IMAGE_BYTES', 10 * 1024 * 1024 );

/**
 * Determine whether the Google Gemini provider is registered and ready in WP AI Client.
 */
function pix_is_gemini_available(): bool {
	if ( ! function_exists( 'wp_ai_client_prompt' ) || ! class_exists( '\WordPress\AiClient\AiClient' ) ) {
		return false;
	}

	try {
		$registry = \WordPress\AiClient\AiClient::defaultRegistry();
		if ( ! $registry->hasProvider( 'google' ) ) {
			return false;
		}

		return (bool) wp_ai_client_prompt( 'ping' )
			->using_provider( 'google' )
			->is_supported_for_text_generation();
	} catch ( \Throwable $e ) {
		return false;
	}
}

/**
 * Validate and normalize an image MIME type for inline Gemini data URIs.
 */
function pix_normalize_gemini_image_mime( string $mime ): string {
	$mime    = strtolower( trim( explode( ';', $mime )[0] ) );
	$allowed = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );

	if ( 'image/jpg' === $mime ) {
		return 'image/jpeg';
	}

	return in_array( $mime, $allowed, true ) ? $mime : '';
}

/**
 * Load a post's featured image as an inline base64 data URI.
 *
 * GoogleProvider converts http(s) URLs into fileData.fileUri, which fails for
 * non-Google URLs, so inline data URIs ensure GoogleProvider uses inlineData.
 *
 * @return array{data_uri: string, mime_type: string}|WP_Error
 */
function pix_load_post_image_data_uri( int $post_id ) {
	$thumb_id = get_post_thumbnail_id( $post_id );
	if ( $thumb_id <= 0 ) {
		return new WP_Error(
			'pix_no_image',
			__( 'This artwork does not have a featured image attached.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$preferred_sizes = array( 'pix-stage', 'large', 'medium_large', 'full' );
	$bytes           = '';
	$mime            = '';

	// Attempt to read the local file first when it exists on disk.
	$base_file = get_attached_file( $thumb_id );
	if ( is_string( $base_file ) && '' !== $base_file ) {
		$meta     = wp_get_attachment_metadata( $thumb_id );
		$base_dir = dirname( $base_file );

		foreach ( $preferred_sizes as $size ) {
			$candidate = '';
			if ( 'full' === $size ) {
				$candidate = $base_file;
			} elseif ( is_array( $meta ) && isset( $meta['sizes'][ $size ]['file'] ) ) {
				$candidate = $base_dir . '/' . $meta['sizes'][ $size ]['file'];
			}

			if ( '' !== $candidate && is_file( $candidate ) && is_readable( $candidate ) ) {
				$file_size = filesize( $candidate );
				if ( false !== $file_size && $file_size > 0 && $file_size <= PIX_GEMINI_MAX_IMAGE_BYTES ) {
					$contents = file_get_contents( $candidate ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					if ( is_string( $contents ) && '' !== $contents ) {
						$bytes = $contents;
						if ( 'full' !== $size && isset( $meta['sizes'][ $size ]['mime-type'] ) ) {
							$mime = pix_normalize_gemini_image_mime( (string) $meta['sizes'][ $size ]['mime-type'] );
						}
						break;
					}
				}
			}
		}
	}

	// Fallback to HTTP fetch (supports offloaded media on MinIO / S3 / CDN).
	if ( '' === $bytes ) {
		$image_url = '';
		foreach ( $preferred_sizes as $size ) {
			$url = get_the_post_thumbnail_url( $post_id, $size );
			if ( is_string( $url ) && '' !== $url ) {
				$image_url = $url;
				break;
			}
		}

		if ( '' === $image_url ) {
			return new WP_Error(
				'pix_no_image_url',
				__( 'Could not locate an image URL for this artwork.', 'pix-gallery-ratings' ),
				array( 'status' => 400 )
			);
		}

		$response = wp_remote_get(
			$image_url,
			array(
				'timeout' => 25,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'pix_image_fetch_failed',
				sprintf(
					/* translators: %s: Fetch error message */
					__( 'Failed to download artwork image: %s', 'pix-gallery-ratings' ),
					$response->get_error_message()
				),
				array( 'status' => 502 )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error(
				'pix_image_fetch_http',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Failed to download artwork image (HTTP %d).', 'pix-gallery-ratings' ),
					$status_code
				),
				array( 'status' => 502 )
			);
		}

		$bytes = (string) wp_remote_retrieve_body( $response );
		$mime  = pix_normalize_gemini_image_mime( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
	}

	if ( '' === $bytes ) {
		return new WP_Error(
			'pix_empty_image',
			__( 'The artwork image is empty.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( strlen( $bytes ) > PIX_GEMINI_MAX_IMAGE_BYTES ) {
		return new WP_Error(
			'pix_image_too_large',
			__( 'The artwork image exceeds the 10 MB limit for Gemini reclassification.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( '' === $mime && function_exists( 'getimagesizefromstring' ) ) {
		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $info ) && isset( $info['mime'] ) ) {
			$mime = pix_normalize_gemini_image_mime( (string) $info['mime'] );
		}
	}

	if ( '' === $mime ) {
		$mime = pix_normalize_gemini_image_mime( (string) get_post_mime_type( $thumb_id ) );
	}

	if ( '' === $mime ) {
		return new WP_Error(
			'pix_unsupported_mime',
			__( 'Unsupported image format. Gemini accepts JPEG, PNG, WebP, or GIF.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	return array(
		'data_uri'  => 'data:' . $mime . ';base64,' . base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		'mime_type' => $mime,
	);
}

/**
 * Filter and normalize tags returned by Gemini.
 *
 * @param array<int, mixed> $raw_tags Raw tag strings from Gemini JSON.
 * @return array<int, string>
 */
function pix_sanitize_gemini_tags( array $raw_tags ): array {
	$boilerplate = array(
		'masterpiece'        => true,
		'best-quality'       => true,
		'good-quality'       => true,
		'newest'             => true,
		'highres'            => true,
		'absurdres'          => true,
		'very-awa'           => true,
		'very-aesthetic'     => true,
		'ultra-detailed'     => true,
		'extremely-detailed' => true,
		'score-9'            => true,
		'score-8-up'         => true,
		'score-7-up'         => true,
		'source-anime'       => true,
		'rating-safe'        => true,
		'rating-sensitive'   => true,
		'rating-questionable' => true,
		'rating-explicit'    => true,
	);

	$clean = array();
	$seen  = array();

	foreach ( $raw_tags as $tag ) {
		if ( ! is_string( $tag ) ) {
			continue;
		}
		$slug = strtolower( ltrim( trim( $tag ), '#' ) );
		$slug = preg_replace( '/[\s_]+/', '-', $slug );
		$slug = preg_replace( '/[^a-z0-9\-]+/', '', (string) $slug );
		$slug = trim( preg_replace( '/-+/', '-', (string) $slug ), '-' );

		if ( '' === $slug || isset( $boilerplate[ $slug ] ) || isset( $seen[ $slug ] ) ) {
			continue;
		}

		$seen[ $slug ] = true;
		$clean[]       = $slug;
		if ( count( $clean ) >= 15 ) {
			break;
		}
	}

	return $clean;
}

/**
 * Reclassify a pending artwork post using Google Gemini via wp_ai_client_prompt().
 *
 * @return array<string, mixed>|WP_Error
 */
function pix_reclassify_post_with_gemini( int $post_id ) {
	if ( ! pix_is_gemini_available() ) {
		return new WP_Error(
			'pix_gemini_unavailable',
			__( 'Google Gemini provider is not active or configured.', 'pix-gallery-ratings' ),
			array( 'status' => 503 )
		);
	}

	$post = get_post( $post_id );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return new WP_Error(
			'pix_invalid_post',
			__( 'Artwork not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	if ( 'pending' !== $post->post_status ) {
		return new WP_Error(
			'pix_not_pending',
			__( 'Only pending review artworks can be reclassified here.', 'pix-gallery-ratings' ),
			array( 'status' => 409 )
		);
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error(
			'pix_forbidden',
			__( 'You do not have permission to edit this artwork.', 'pix-gallery-ratings' ),
			array( 'status' => 403 )
		);
	}

	$image_data = pix_load_post_image_data_uri( $post_id );
	if ( is_wp_error( $image_data ) ) {
		return $image_data;
	}

	// Gather existing categories (excluding uncategorized) for exact slug mapping.
	$category_map    = array();
	$category_labels = array();
	$cat_terms       = get_terms(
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
			$category_map[ $term->slug ] = (int) $term->term_id;
			$category_labels[]           = $term->slug . ' (' . $term->name . ')';
		}
	}

	// Gather top 60 existing tags so Gemini reuses established vocabulary.
	$existing_tags = array();
	$top_tags      = get_terms(
		array(
			'taxonomy'   => 'post_tag',
			'hide_empty' => false,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 60,
		)
	);
	if ( is_array( $top_tags ) ) {
		foreach ( $top_tags as $tag ) {
			if ( $tag instanceof WP_Term ) {
				$existing_tags[] = $tag->name;
			}
		}
	}

	// Gather current post context.
	$current_title  = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
	$raw_excerpt    = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
	$caption        = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $raw_excerpt ) ) ) );
	$current_rating = pix_get_post_rating( $post_id )['slug'];
	$current_origin = pix_get_post_ai_origin( $post_id );
	$current_cats   = array();
	foreach ( get_the_category( $post_id ) as $c ) {
		if ( $c instanceof WP_Term && 'uncategorized' !== $c->slug ) {
			$current_cats[] = $c->slug;
		}
	}
	$current_tags_raw = get_the_tags( $post_id );
	$current_tags     = is_array( $current_tags_raw ) ? wp_list_pluck( $current_tags_raw, 'name' ) : array();
	$current_series   = array();
	if ( taxonomy_exists( 'pix_series' ) ) {
		$series_terms = get_the_terms( $post_id, 'pix_series' );
		if ( is_array( $series_terms ) ) {
			$current_series = wp_list_pluck( $series_terms, 'name' );
		}
	}

	$gen_meta = pix_get_generation_meta( $post_id, true );

	$rating_keys = array_keys( pix_get_rating_levels() );
	$origin_keys = array_keys( pix_get_ai_origins() );

	$system_instruction = implode(
		"\n",
		array(
			'You are an artwork cataloging assistant for a Pixiv-style gallery.',
			'Inspect the attached artwork image and return ONLY a JSON object matching the schema.',
			'',
			'Strict age_rating rubric:',
			'- "g": General audiences, completely safe for all ages.',
			'- "pg": Mild fantasy themes, stylized action, or light mood.',
			'- "pg-13": Suggestive poses/outfits, swimwear, mild blood, or teen themes.',
			'- "r": Mature themes, partial/artistic nudity, exposed underwear, non-explicit sensuality, or strong violence.',
			'- "ma": Sexually explicit adult content.',
			'',
			'ai_origin values: "ai-generated", "ai-assisted", "human". If embedded AI generation metadata is present, assign "ai-generated" unless clearly human/assisted.',
			'',
			'Visual-first rule: Always trust the VISIBLE IMAGE PIXELS over existing title, tags, or prompt text whenever they conflict.',
			'Ignore quality/aesthetic prompt boilerplate (such as masterpiece, best-quality, newest, highres, absurdres, very-awa, score-9, source-anime).',
			'Select 1 to 2 exact category slugs strictly from the available categories list.',
			'Return 6 to 12 concise lowercase kebab-case tags without "#", reusing existing site tags when they accurately describe the image.',
		)
	);

	$context_lines = array(
		'Reclassify this artwork based primarily on what is visibly depicted in the image.',
		'Current Title: ' . ( '' !== $current_title ? $current_title : '(untitled)' ),
		'Current Rating: ' . $current_rating,
		'Current AI Origin: ' . ( $current_origin ? $current_origin['slug'] : 'none' ),
		'Current Categories: ' . ( ! empty( $current_cats ) ? implode( ', ', $current_cats ) : 'none' ),
		'Current Tags: ' . ( ! empty( $current_tags ) ? implode( ', ', $current_tags ) : 'none' ),
	);

	if ( ! empty( $current_series ) ) {
		$context_lines[] = 'Current Series: ' . implode( ', ', $current_series );
	}
	if ( '' !== $caption ) {
		$context_lines[] = 'Caption: ' . substr( $caption, 0, 500 );
	}
	if ( null !== $gen_meta ) {
		$context_lines[] = 'Embedded AI Metadata Present: yes';
		if ( '' !== $gen_meta['generator'] ) {
			$context_lines[] = 'Generator: ' . $gen_meta['generator'];
		}
		if ( '' !== $gen_meta['model'] ) {
			$context_lines[] = 'Model: ' . $gen_meta['model'];
		}
		if ( '' !== $gen_meta['params'] ) {
			$context_lines[] = 'Parameters: ' . substr( $gen_meta['params'], 0, 400 );
		}
		if ( '' !== $gen_meta['prompt'] ) {
			$context_lines[] = 'Positive Prompt (reference only, trust pixels if conflicting): ' . substr( $gen_meta['prompt'], 0, 1500 );
		}
	}
	if ( ! empty( $category_labels ) ) {
		$context_lines[] = 'Available Categories (use exact slug): ' . implode( ', ', $category_labels );
	}
	if ( ! empty( $existing_tags ) ) {
		$context_lines[] = 'Existing Site Tags (prefer reusing when accurate): ' . implode( ', ', $existing_tags );
	}

	$schema = array(
		'type'                 => 'object',
		'properties'           => array(
			'title'      => array(
				'type'        => 'string',
				'description' => '2 to 6 word evocative artwork title.',
			),
			'age_rating' => array(
				'type' => 'string',
				'enum' => $rating_keys,
			),
			'ai_origin'  => array(
				'type' => 'string',
				'enum' => $origin_keys,
			),
			'categories' => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			'tags'       => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
		),
		'required'             => array( 'title', 'age_rating', 'ai_origin', 'categories', 'tags' ),
		'additionalProperties' => false,
	);

	try {
		$raw_text = wp_ai_client_prompt( implode( "\n", $context_lines ) )
			->using_system_instruction( $system_instruction )
			->with_file( $image_data['data_uri'], $image_data['mime_type'] )
			->using_provider( 'google' )
			->using_temperature( 0.2 )
			->as_json_response( $schema )
			->generate_text();
	} catch ( \Throwable $e ) {
		return new WP_Error(
			'pix_gemini_exception',
			sprintf(
				/* translators: %s: Exception message */
				__( 'Gemini request failed: %s', 'pix-gallery-ratings' ),
				$e->getMessage()
			),
			array( 'status' => 502 )
		);
	}

	if ( is_wp_error( $raw_text ) ) {
		return new WP_Error(
			'pix_gemini_error',
			sprintf(
				/* translators: %s: AI error message */
				__( 'Gemini could not classify this artwork: %s', 'pix-gallery-ratings' ),
				$raw_text->get_error_message()
			),
			array( 'status' => 502 )
		);
	}

	$json_str = trim( (string) $raw_text );
	if ( preg_match( '/^```(?:json)?\s*(.*?)\s*```$/is', $json_str, $m ) ) {
		$json_str = trim( $m[1] );
	}

	$decoded = json_decode( $json_str, true );
	if ( ! is_array( $decoded ) ) {
		return new WP_Error(
			'pix_gemini_invalid_json',
			__( 'Gemini returned an invalid JSON classification response.', 'pix-gallery-ratings' ),
			array( 'status' => 502 )
		);
	}

	$edits = array();

	if ( isset( $decoded['title'] ) && is_string( $decoded['title'] ) ) {
		$title = sanitize_text_field( trim( $decoded['title'] ) );
		if ( '' !== $title ) {
			$edits['title'] = $title;
		}
	}

	if ( isset( $decoded['age_rating'] ) && is_string( $decoded['age_rating'] ) ) {
		$rating_slug = sanitize_key( $decoded['age_rating'] );
		if ( in_array( $rating_slug, $rating_keys, true ) ) {
			$edits['age_rating'] = $rating_slug;
		}
	}

	if ( isset( $decoded['ai_origin'] ) && is_string( $decoded['ai_origin'] ) ) {
		$origin_slug = sanitize_key( $decoded['ai_origin'] );
		if ( in_array( $origin_slug, $origin_keys, true ) ) {
			$edits['ai_origin'] = $origin_slug;
		}
	}

	if ( isset( $decoded['categories'] ) && is_array( $decoded['categories'] ) ) {
		$matched_cat_ids = array();
		foreach ( $decoded['categories'] as $raw_cat ) {
			if ( ! is_string( $raw_cat ) ) {
				continue;
			}
			$slug = sanitize_key( strtolower( trim( $raw_cat ) ) );
			if ( isset( $category_map[ $slug ] ) && ! in_array( $category_map[ $slug ], $matched_cat_ids, true ) ) {
				$matched_cat_ids[] = $category_map[ $slug ];
			}
			if ( count( $matched_cat_ids ) >= 2 ) {
				break;
			}
		}
		if ( ! empty( $matched_cat_ids ) ) {
			$edits['categories'] = $matched_cat_ids;
		}
	}

	if ( isset( $decoded['tags'] ) && is_array( $decoded['tags'] ) ) {
		$sanitized_tags = pix_sanitize_gemini_tags( $decoded['tags'] );
		if ( ! empty( $sanitized_tags ) ) {
			$edits['tags'] = $sanitized_tags;
		}
	}

	if ( empty( $edits ) ) {
		return new WP_Error(
			'pix_gemini_empty_result',
			__( 'Gemini did not return any usable classification fields.', 'pix-gallery-ratings' ),
			array( 'status' => 502 )
		);
	}

	$apply = pix_apply_review_edits( $post_id, $edits );
	if ( is_wp_error( $apply ) ) {
		return $apply;
	}

	$updated_post = get_post( $post_id );
	return $updated_post instanceof WP_Post ? pix_serialize_review_item( $updated_post ) : new WP_Error( 'pix_invalid_post', __( 'Artwork not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
}

/**
 * Register REST endpoint: POST /wp-json/pix/v1/review/reclassify.
 */
function pix_register_gemini_reclassify_route(): void {
	register_rest_route(
		'pix/v1',
		'/review/reclassify',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => 'pix_current_user_can_approve',
			'args'                => array(
				'post_ids'         => array(
					'required'          => true,
					'type'              => 'array',
					'validate_callback' => static function ( $val ): bool {
						return is_array( $val ) && count( $val ) >= 1 && count( $val ) <= 10;
					},
				),
				'confirm_explicit' => array(
					'required'          => false,
					'type'              => 'boolean',
					'default'           => false,
					'sanitize_callback' => 'rest_sanitize_boolean',
				),
			),
			'callback'            => 'pix_rest_review_reclassify',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_gemini_reclassify_route' );

/**
 * REST handler: POST /pix/v1/review/reclassify.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_review_reclassify( WP_REST_Request $request ) {
	if ( ! pix_is_gemini_available() ) {
		return new WP_Error(
			'pix_gemini_unavailable',
			__( 'Google Gemini provider is not active or configured.', 'pix-gallery-ratings' ),
			array( 'status' => 503 )
		);
	}

	$raw_ids          = (array) $request->get_param( 'post_ids' );
	$post_ids         = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) ), 0, 10 );
	$confirm_explicit = rest_sanitize_boolean( $request->get_param( 'confirm_explicit' ) );

	$updated = array();
	$failed  = array();

	foreach ( $post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			$failed[] = array(
				'id'     => $post_id,
				'title'  => '',
				'code'   => 'pix_invalid_post',
				'reason' => __( 'Artwork not found.', 'pix-gallery-ratings' ),
			);
			continue;
		}

		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
		if ( 'pending' !== $post->post_status ) {
			$failed[] = array(
				'id'     => $post_id,
				'title'  => $title,
				'code'   => 'pix_not_pending',
				'reason' => __( 'Only pending review artworks can be reclassified here.', 'pix-gallery-ratings' ),
			);
			continue;
		}

		$rating_slug = pix_get_post_rating( $post_id )['slug'];
		if ( 'ma' === $rating_slug && ! $confirm_explicit ) {
			$failed[] = array(
				'id'     => $post_id,
				'title'  => $title,
				'code'   => 'explicit_confirmation_required',
				'reason' => __( 'Explicit (MA) artwork requires confirmation before sending to Gemini.', 'pix-gallery-ratings' ),
			);
			continue;
		}

		$res = pix_reclassify_post_with_gemini( $post_id );
		if ( is_wp_error( $res ) ) {
			$failed[] = array(
				'id'     => $post_id,
				'title'  => $title,
				'code'   => $res->get_error_code(),
				'reason' => $res->get_error_message(),
			);
			continue;
		}

		$updated[] = $res;
	}

	return rest_ensure_response(
		array(
			'updated'         => $updated,
			'failed'          => $failed,
			'remaining_count' => pix_get_pending_review_count(),
		)
	);
}
