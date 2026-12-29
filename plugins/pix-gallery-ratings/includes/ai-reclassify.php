<?php
/**
 * Provider-agnostic AI artwork reclassification via WordPress AI Client (wp_ai_client_prompt).
 *
 * Automatically discovers any installed and configured WordPress AI Client provider
 * (Google/Gemini, Anthropic/Claude, OpenAI/ChatGPT, OpenRouter, Ollama, etc.).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_AI_MAX_IMAGE_BYTES', 10 * 1024 * 1024 );

/**
 * Return the site-configured Google Gemini model preference ('auto' or a specific model ID).
 */
function pix_get_site_google_ai_model(): string {
	$raw   = strtolower( trim( (string) get_option( 'pix_google_ai_model', 'auto' ) ) );
	$clean = preg_replace( '/[^a-z0-9._\-]/', '', $raw ) ?? '';
	return '' !== $clean ? $clean : 'auto';
}

/**
 * Ordered list of preferred Google Gemini models for multimodal classification.
 *
 * Avoids deprecated models (e.g. gemini-4-argon) and zero-quota tiers when Flash models are available.
 *
 * @return array<int, string>
 */
function pix_get_google_preferred_models(): array {
	$defaults = array(
		'gemini-3-flash-preview',
		'gemini-3.5-flash-lite',
		'gemini-3.8-flash',
		'gemini-3.5-flash',
		'gemini-4-carbon',
	);
	$site_model = pix_get_site_google_ai_model();
	if ( 'auto' !== $site_model ) {
		array_unshift( $defaults, $site_model );
	}
	$filtered = apply_filters( 'pix_google_ai_model_preferences', $defaults );
	if ( ! is_array( $filtered ) || empty( $filtered ) ) {
		return $defaults;
	}
	return array_values( array_unique( array_filter( array_map( 'strval', $filtered ) ) ) );
}

/**
 * Discover available Gemini text/multimodal models for the wp-admin settings dropdown.
 *
 * @return array<int, string>
 */
function pix_get_available_google_models(): array {
	$curated = array(
		'gemini-3-flash-preview',
		'gemini-3.5-flash-lite',
		'gemini-3.8-flash',
		'gemini-3.5-flash',
		'gemini-4-carbon',
		'gemini-4-neon',
		'gemini-4-helium',
		'gemini-4-hydrogen',
	);

	if ( ! class_exists( '\WordPress\AiClient\AiClient' ) ) {
		return $curated;
	}

	try {
		$registry = \WordPress\AiClient\AiClient::defaultRegistry();
		if ( ! $registry->hasProvider( 'google' ) ) {
			return $curated;
		}
		$class_name = $registry->getProviderClassName( 'google' );
		if ( ! is_string( $class_name ) || ! method_exists( $class_name, 'modelMetadataDirectory' ) ) {
			return $curated;
		}
		$dir    = $class_name::modelMetadataDirectory();
		$models = array();
		foreach ( $dir->listModelMetadata() as $meta ) {
			if ( ! is_object( $meta ) || ! method_exists( $meta, 'getId' ) ) {
				continue;
			}
			$id = strtolower( trim( (string) $meta->getId() ) );
			if ( '' === $id || ! str_starts_with( $id, 'gemini-' ) ) {
				continue;
			}
			// Exclude deprecated argon, TTS, transcribe, embedding, live, robotics, and image-only models.
			if ( 'gemini-4-argon' === $id || preg_match( '/(?:tts|transcribe|embedding|live|robotics|computer-use|-image|nano-banana|omni)/', $id ) ) {
				continue;
			}
			$models[] = $id;
		}
		if ( ! empty( $models ) ) {
			$merged = array_values( array_unique( array_merge( $curated, $models ) ) );
			return $merged;
		}
	} catch ( \Throwable $e ) {
		return $curated;
	}

	return $curated;
}

/**
 * Whether an AI provider error indicates a deprecated/unavailable/quota-zero model worth retrying on a fallback model.
 */
function pix_is_retryable_ai_model_error( string $message ): bool {
	$low = strtolower( $message );
	foreach (
		array(
			'is no longer available',
			'not found (404)',
			'limit: 0',
			'experiencing high demand',
			'service unavailable (503)',
			'not supported for generatecontent',
			'please update your code to use models/',
			'operation timed out',
			'curl error 28',
		) as $needle
	) {
		if ( false !== strpos( $low, $needle ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Extract a replacement model ID suggested in a Google 404 deprecation message, if any.
 */
function pix_extract_suggested_model_from_error( string $message ): string {
	if ( preg_match( '/update your code to use models\/([a-z0-9._\-]+)/i', $message, $m ) ) {
		return strtolower( trim( $m[1] ) );
	}
	return '';
}

/**
 * Map known WordPress AI Client provider IDs to human-friendly labels.
 */
function pix_get_ai_provider_friendly_label( string $provider_id, string $fallback_name = '' ): string {
	$map = array(
		'google'     => 'Google (Gemini)',
		'anthropic'  => 'Anthropic (Claude)',
		'openai'     => 'OpenAI (ChatGPT)',
		'openrouter' => 'OpenRouter',
		'ollama'     => 'Ollama',
		'azure'      => 'Azure OpenAI',
		'mistral'    => 'Mistral',
		'xai'        => 'xAI (Grok)',
	);

	$key = sanitize_key( $provider_id );
	if ( isset( $map[ $key ] ) ) {
		return $map[ $key ];
	}

	return '' !== trim( $fallback_name ) ? trim( $fallback_name ) : ucfirst( $key );
}

/**
 * Discover all registered WordPress AI Client providers and whether each is ready to use.
 *
 * @return array<int, array{id: string, name: string, label: string, configured: bool, supported: bool}>
 */
function pix_get_registered_ai_providers(): array {
	// Provider discovery pings every configured provider; memoize per request.
	static $memo = null;
	if ( null !== $memo ) {
		return $memo;
	}

	$memo = array();

	if ( ! function_exists( 'wp_ai_client_prompt' ) || ! class_exists( '\WordPress\AiClient\AiClient' ) ) {
		return $memo;
	}

	$providers = array();
	try {
		$registry = \WordPress\AiClient\AiClient::defaultRegistry();
		foreach ( $registry->getRegisteredProviderIds() as $provider_id ) {
			$id = sanitize_key( (string) $provider_id );
			if ( '' === $id ) {
				continue;
			}

			$name = $id;
			try {
				$class_name = $registry->getProviderClassName( $id );
				if ( is_string( $class_name ) && method_exists( $class_name, 'metadata' ) ) {
					$meta = $class_name::metadata();
					if ( is_object( $meta ) && method_exists( $meta, 'getName' ) ) {
						$name = (string) $meta->getName();
					}
				}
			} catch ( \Throwable $e ) {
				$name = ucfirst( $id );
			}

			$configured = false;
			$supported  = false;
			try {
				$configured = (bool) $registry->isProviderConfigured( $id );
				if ( $configured ) {
					$supported = (bool) wp_ai_client_prompt( 'ping' )
						->using_provider( $id )
						->is_supported_for_text_generation();
				}
			} catch ( \Throwable $e ) {
				$supported = false;
			}

			$providers[] = array(
				'id'         => $id,
				'name'       => $name,
				'label'      => pix_get_ai_provider_friendly_label( $id, $name ),
				'configured' => $configured,
				'supported'  => $supported,
			);
		}
	} catch ( \Throwable $e ) {
		return $memo;
	}

	$memo = $providers;

	return $memo;
}

/**
 * Return the site-wide default AI agent provider ID (default: 'auto').
 */
function pix_get_site_default_ai_agent(): string {
	$val = sanitize_key( (string) get_option( 'pix_default_ai_agent', 'auto' ) );
	return '' !== $val ? $val : 'auto';
}

/**
 * Return a user's preferred AI agent provider ID ('' = inherit site default).
 */
function pix_get_user_preferred_ai_agent( ?int $user_id = null ): string {
	if ( null === $user_id ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id <= 0 ) {
		return '';
	}

	return sanitize_key( (string) get_user_meta( $user_id, 'pix_preferred_ai_agent', true ) );
}

/**
 * Determine whether the current user can select an AI classification agent.
 */
function pix_user_can_choose_ai_agent( int $user_id ): bool {
	if ( $user_id <= 0 ) {
		return false;
	}

	if ( function_exists( 'pix_current_user_can_use_ai' ) ) {
		return pix_current_user_can_use_ai( $user_id );
	}

	return user_can( $user_id, 'pix_use_ai_reclassify' ) || user_can( $user_id, 'manage_options' );
}

/**
 * Determine whether a specific provider (or any provider when 'auto') is available.
 */
function pix_is_ai_agent_available( ?string $provider_id = null ): bool {
	if ( ! function_exists( 'wp_ai_client_prompt' ) || ! class_exists( '\WordPress\AiClient\AiClient' ) ) {
		return false;
	}

	$id = sanitize_key( (string) $provider_id );

	try {
		if ( '' === $id || 'auto' === $id ) {
			return (bool) wp_ai_client_prompt( 'ping' )->is_supported_for_text_generation();
		}

		$registry = \WordPress\AiClient\AiClient::defaultRegistry();
		if ( ! $registry->hasProvider( $id ) ) {
			return false;
		}

		return (bool) wp_ai_client_prompt( 'ping' )
			->using_provider( $id )
			->is_supported_for_text_generation();
	} catch ( \Throwable $e ) {
		return false;
	}
}

/**
 * Resolve the effective AI agent for a user (override -> user pref -> site default -> auto).
 *
 * @return array{id: string, label: string, available: bool}
 */
function pix_get_effective_ai_agent( ?int $user_id = null, ?string $override = null ): array {
	if ( null === $user_id ) {
		$user_id = get_current_user_id();
	}

	$providers  = pix_get_registered_ai_providers();
	$by_id      = array();
	$supported  = array();
	foreach ( $providers as $p ) {
		$by_id[ $p['id'] ] = $p;
		if ( $p['supported'] ) {
			$supported[] = $p;
		}
	}

	$override_id = sanitize_key( (string) $override );
	$user_pref   = pix_get_user_preferred_ai_agent( $user_id );
	$site_pref   = pix_get_site_default_ai_agent();

	$chosen = '' !== $override_id
		? $override_id
		: ( '' !== $user_pref ? $user_pref : $site_pref );

	if ( 'auto' !== $chosen && isset( $by_id[ $chosen ] ) && $by_id[ $chosen ]['supported'] ) {
		return array(
			'id'        => $chosen,
			'label'     => $by_id[ $chosen ]['label'],
			'available' => true,
		);
	}

	if ( 1 === count( $supported ) ) {
		return array(
			'id'        => $supported[0]['id'],
			'label'     => $supported[0]['label'],
			'available' => true,
		);
	}

	if ( count( $supported ) > 1 ) {
		return array(
			'id'        => 'auto',
			'label'     => __( 'AI Agent (Auto)', 'pix-gallery-ratings' ),
			'available' => true,
		);
	}

	return array(
		'id'        => 'auto',
		'label'     => __( 'AI Agent', 'pix-gallery-ratings' ),
		'available' => false,
	);
}

/**
 * Return the minimum rating slug that triggers the AI reclassification confirmation modal
 * (or 'never' to disable confirmation warnings).
 */
function pix_get_ai_warn_min_rating(): string {
	$raw = sanitize_key( (string) get_option( 'pix_ai_warn_min_rating', 'ma' ) );
	if ( 'never' === $raw ) {
		return 'never';
	}

	$levels = pix_get_rating_levels();
	return isset( $levels[ $raw ] ) ? $raw : 'ma';
}

/**
 * Return all rating slugs at or above the configured AI confirmation warning threshold.
 *
 * @return array<int, string>
 */
function pix_get_ai_warn_rating_slugs(): array {
	$min = pix_get_ai_warn_min_rating();
	if ( 'never' === $min ) {
		return array();
	}

	$levels    = pix_get_rating_levels();
	$min_level = (int) ( $levels[ $min ]['level'] ?? 5 );
	$slugs     = array();

	foreach ( $levels as $slug => $meta ) {
		if ( (int) $meta['level'] >= $min_level ) {
			$slugs[] = $slug;
		}
	}

	return $slugs;
}

/**
 * Determine whether sending an artwork with the given rating slug to an AI agent requires confirmation.
 */
function pix_rating_requires_ai_confirmation( string $rating_slug ): bool {
	return in_array( sanitize_key( $rating_slug ), pix_get_ai_warn_rating_slugs(), true );
}

/**
 * Backward-compatible helper for callers checking specifically for Google Gemini.
 */
function pix_is_gemini_available(): bool {
	return pix_is_ai_agent_available( 'google' );
}

/**
 * Validate and normalize an image MIME type for inline AI data URIs.
 */
function pix_normalize_ai_image_mime( string $mime ): string {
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
 * Inline data URIs work uniformly across Google/Gemini, Anthropic/Claude,
 * OpenAI/ChatGPT, OpenRouter, and local providers without requiring public URLs.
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
				if ( false !== $file_size && $file_size > 0 && $file_size <= PIX_AI_MAX_IMAGE_BYTES ) {
					$contents = file_get_contents( $candidate ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					if ( is_string( $contents ) && '' !== $contents ) {
						$bytes = $contents;
						if ( 'full' !== $size && isset( $meta['sizes'][ $size ]['mime-type'] ) ) {
							$mime = pix_normalize_ai_image_mime( (string) $meta['sizes'][ $size ]['mime-type'] );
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
		$mime  = pix_normalize_ai_image_mime( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
	}

	if ( '' === $bytes ) {
		return new WP_Error(
			'pix_empty_image',
			__( 'The artwork image is empty.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( strlen( $bytes ) > PIX_AI_MAX_IMAGE_BYTES ) {
		return new WP_Error(
			'pix_image_too_large',
			__( 'The artwork image exceeds the 10 MB limit for AI reclassification.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( '' === $mime && function_exists( 'getimagesizefromstring' ) ) {
		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $info ) && isset( $info['mime'] ) ) {
			$mime = pix_normalize_ai_image_mime( (string) $info['mime'] );
		}
	}

	if ( '' === $mime ) {
		$mime = pix_normalize_ai_image_mime( (string) get_post_mime_type( $thumb_id ) );
	}

	if ( '' === $mime ) {
		return new WP_Error(
			'pix_unsupported_mime',
			__( 'Unsupported image format. AI providers accept JPEG, PNG, WebP, or GIF.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	return array(
		'data_uri'  => 'data:' . $mime . ';base64,' . base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		'mime_type' => $mime,
	);
}

/**
 * Filter and normalize tags returned by an AI provider.
 *
 * @param array<int, mixed> $raw_tags Raw tag strings from AI JSON.
 * @return array<int, string>
 */
function pix_sanitize_ai_tags( array $raw_tags ): array {
	$boilerplate = array(
		'masterpiece'         => true,
		'best-quality'        => true,
		'good-quality'        => true,
		'newest'              => true,
		'highres'             => true,
		'absurdres'           => true,
		'very-awa'            => true,
		'very-aesthetic'      => true,
		'ultra-detailed'      => true,
		'extremely-detailed'  => true,
		'score-9'             => true,
		'score-8-up'          => true,
		'score-7-up'          => true,
		'source-anime'        => true,
		'rating-safe'         => true,
		'rating-sensitive'    => true,
		'rating-questionable' => true,
		'rating-explicit'     => true,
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
 * Reclassify a pending (or optionally published) artwork post using the resolved WordPress AI Client provider.
 *
 * @param int         $post_id           Post ID.
 * @param string|null $provider_override Optional provider ID override.
 * @param bool        $allow_non_pending Allow reclassifying already-published artworks (e.g., from Bulk Edit).
 * @return array{item: array<string, mixed>, provider_id: string, provider_label: string}|WP_Error
 */
function pix_reclassify_post_with_ai( int $post_id, ?string $provider_override = null, bool $allow_non_pending = false ) {
	$effective = pix_get_effective_ai_agent( get_current_user_id(), $provider_override );
	if ( ! $effective['available'] ) {
		return new WP_Error(
			'pix_ai_unavailable',
			__( 'No AI provider is active or configured. Install and configure an AI provider in Settings → Connectors.', 'pix-gallery-ratings' ),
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

	if ( ! $allow_non_pending && 'pending' !== $post->post_status ) {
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

	// Gather top 60 existing tags so the AI agent reuses established vocabulary.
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

	$rating_defs = pix_get_rating_levels();
	$origin_defs = pix_get_ai_origins();
	$rating_keys = array_keys( $rating_defs );
	$origin_keys = array_keys( $origin_defs );

	$rubric_lines = array( 'Strict age_rating rubric:' );
	foreach ( $rating_defs as $r_slug => $r_meta ) {
		$r_desc         = '' !== trim( (string) ( $r_meta['description'] ?? '' ) ) ? trim( (string) $r_meta['description'] ) : (string) ( $r_meta['name'] ?? $r_slug );
		$rubric_lines[] = '- "' . $r_slug . '": ' . $r_desc;
	}
	$origin_list_str = '"' . implode( '", "', $origin_keys ) . '"';

	$system_instruction = implode(
		"\n",
		array_merge(
			array(
				'You are an artwork cataloging assistant for a Pixiv-style gallery.',
				'Inspect the attached artwork image and return ONLY a JSON object matching the schema.',
				'',
			),
			$rubric_lines,
			array(
				'',
				'ai_origin values: ' . $origin_list_str . '. If embedded AI generation metadata is present, assign "ai-generated" unless clearly human/assisted.',
				'',
				'Visual-first rule: Always trust the VISIBLE IMAGE PIXELS over existing title, tags, or prompt text whenever they conflict.',
				'Ignore quality/aesthetic prompt boilerplate (such as masterpiece, best-quality, newest, highres, absurdres, very-awa, score-9, source-anime).',
				'Select 1 to 2 exact category slugs strictly from the available categories list.',
				'Return 6 to 12 concise lowercase kebab-case tags without "#", reusing existing site tags when they accurately describe the image.',
			)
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

	$context_str     = implode( "\n", $context_lines );
	$candidates      = array( '' );
	if ( 'google' === $effective['id'] ) {
		$candidates = pix_get_google_preferred_models();
	}

	$tried        = array();
	$raw_text     = null;
	$last_err_obj = null;

	while ( ! empty( $candidates ) ) {
		$model_pref = (string) array_shift( $candidates );
		if ( isset( $tried[ $model_pref ] ) ) {
			continue;
		}
		$tried[ $model_pref ] = true;

		try {
			$builder = wp_ai_client_prompt( $context_str )
				->using_system_instruction( $system_instruction )
				->with_file( $image_data['data_uri'], $image_data['mime_type'] )
				->using_temperature( 0.2 )
				->as_json_response( $schema );

			if ( '' !== $effective['id'] && 'auto' !== $effective['id'] ) {
				$builder = $builder->using_provider( $effective['id'] );
			}
			if ( '' !== $model_pref ) {
				// WP_AI_Client_Prompt_Builder delegates using_model_preference() via __call(), so never guard with method_exists().
				$builder = $builder->using_model_preference( $model_pref );
				if ( ! $builder->is_supported_for_text_generation() ) {
					continue;
				}
			}

			$raw_text     = $builder->generate_text();
			$last_err_obj = null;
		} catch ( \Throwable $e ) {
			$err_msg      = $e->getMessage();
			$last_err_obj = new WP_Error(
				'pix_ai_exception',
				sprintf(
					/* translators: 1: Provider label, 2: Exception message */
					__( '%1$s request failed: %2$s', 'pix-gallery-ratings' ),
					$effective['label'],
					$err_msg
				),
				array( 'status' => 502 )
			);
			if ( pix_is_retryable_ai_model_error( $err_msg ) ) {
				$suggested = pix_extract_suggested_model_from_error( $err_msg );
				if ( '' !== $suggested && ! isset( $tried[ $suggested ] ) ) {
					array_unshift( $candidates, $suggested );
				}
				continue;
			}
			return $last_err_obj;
		}

		if ( is_wp_error( $raw_text ) ) {
			$err_msg      = $raw_text->get_error_message();
			$last_err_obj = new WP_Error(
				'pix_ai_error',
				sprintf(
					/* translators: 1: Provider label, 2: AI error message */
					__( '%1$s could not classify this artwork: %2$s', 'pix-gallery-ratings' ),
					$effective['label'],
					$err_msg
				),
				array( 'status' => 502 )
			);
			if ( pix_is_retryable_ai_model_error( $err_msg ) ) {
				$suggested = pix_extract_suggested_model_from_error( $err_msg );
				if ( '' !== $suggested && ! isset( $tried[ $suggested ] ) ) {
					array_unshift( $candidates, $suggested );
				}
				if ( '' === $model_pref && empty( $candidates ) && false !== stripos( $err_msg, 'gemini' ) ) {
					$candidates = pix_get_google_preferred_models();
				}
				continue;
			}
			return $last_err_obj;
		}

		break;
	}

	if ( null !== $last_err_obj ) {
		return $last_err_obj;
	}
	if ( ! is_string( $raw_text ) || '' === trim( $raw_text ) ) {
		return new WP_Error(
			'pix_ai_no_model',
			sprintf(
				/* translators: %s: Provider label */
				__( '%s had no available model for this request.', 'pix-gallery-ratings' ),
				$effective['label']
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
			'pix_ai_invalid_json',
			sprintf(
				/* translators: %s: Provider label */
				__( '%s returned an invalid JSON classification response.', 'pix-gallery-ratings' ),
				$effective['label']
			),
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
		$sanitized_tags = pix_sanitize_ai_tags( $decoded['tags'] );
		if ( ! empty( $sanitized_tags ) ) {
			$edits['tags'] = $sanitized_tags;
		}
	}

	if ( empty( $edits ) ) {
		return new WP_Error(
			'pix_ai_empty_result',
			sprintf(
				/* translators: %s: Provider label */
				__( '%s did not return any usable classification fields.', 'pix-gallery-ratings' ),
				$effective['label']
			),
			array( 'status' => 502 )
		);
	}

	$apply = pix_apply_review_edits( $post_id, $edits, $allow_non_pending );
	if ( is_wp_error( $apply ) ) {
		return $apply;
	}

	$updated_post = get_post( $post_id );
	if ( ! $updated_post instanceof WP_Post ) {
		return new WP_Error( 'pix_invalid_post', __( 'Artwork not found.', 'pix-gallery-ratings' ), array( 'status' => 404 ) );
	}

	if ( function_exists( 'pix_log_audit_event' ) ) {
		$new_rating = function_exists( 'pix_get_post_rating' ) ? (string) ( pix_get_post_rating( $post_id )['slug'] ?? '' ) : '';
		pix_log_audit_event(
			'artwork_reclassified',
			'post',
			$post_id,
			wp_strip_all_tags( get_the_title( $updated_post ) ),
			array(
				'provider' => $effective['id'],
				'rating'   => $new_rating,
			)
		);
	}

	return array(
		'item'           => pix_serialize_review_item( $updated_post ),
		'provider_id'    => $effective['id'],
		'provider_label' => $effective['label'],
	);
}

/**
 * Backward-compatible wrapper delegating to Google provider.
 *
 * @return array<string, mixed>|WP_Error
 */
function pix_reclassify_post_with_gemini( int $post_id ) {
	$res = pix_reclassify_post_with_ai( $post_id, 'google' );
	if ( is_wp_error( $res ) ) {
		return $res;
	}

	return $res['item'];
}

/**
 * Register REST endpoint: POST /wp-json/pix/v1/review/reclassify.
 */
function pix_register_ai_reclassify_route(): void {
	register_rest_route(
		'pix/v1',
		'/review/reclassify',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => static function (): bool {
				return pix_current_user_can_approve()
					&& ( function_exists( 'pix_current_user_can_use_ai' ) ? pix_current_user_can_use_ai() : current_user_can( 'manage_options' ) );
			},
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
				'provider'         => array(
					'required'          => false,
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_key',
				),
			),
			'callback'            => 'pix_rest_review_reclassify',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_ai_reclassify_route' );

/**
 * REST handler: POST /pix/v1/review/reclassify.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_review_reclassify( WP_REST_Request $request ) {
	$provider_param = sanitize_key( (string) $request->get_param( 'provider' ) );
	$effective      = pix_get_effective_ai_agent( get_current_user_id(), $provider_param );

	if ( ! $effective['available'] ) {
		return new WP_Error(
			'pix_ai_unavailable',
			__( 'No AI provider is active or configured. Install and configure an AI provider in Settings → Connectors.', 'pix-gallery-ratings' ),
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

		$rating_info = pix_get_post_rating( $post_id );
		$rating_slug = $rating_info['slug'];
		if ( pix_rating_requires_ai_confirmation( $rating_slug ) && ! $confirm_explicit ) {
			$failed[] = array(
				'id'     => $post_id,
				'title'  => $title,
				'code'   => 'explicit_confirmation_required',
				'reason' => sprintf(
					/* translators: 1: Rating label, 2: Provider label */
					__( '%1$s-rated artwork requires confirmation before sending to %2$s.', 'pix-gallery-ratings' ),
					$rating_info['label'],
					$effective['label']
				),
			);
			continue;
		}

		$res = pix_reclassify_post_with_ai( $post_id, $provider_param );
		if ( is_wp_error( $res ) ) {
			$failed[] = array(
				'id'     => $post_id,
				'title'  => $title,
				'code'   => $res->get_error_code(),
				'reason' => $res->get_error_message(),
			);
			continue;
		}

		$updated[] = $res['item'];
	}

	return rest_ensure_response(
		array(
			'updated'         => $updated,
			'failed'          => $failed,
			'provider_id'     => $effective['id'],
			'provider_label'  => $effective['label'],
			'remaining_count' => pix_get_pending_review_count(),
		)
	);
}
