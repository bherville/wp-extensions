<?php
/**
 * Rendering helpers: badges, image extraction, blur wrapper, and content protection fallback.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render corner or metadata badges for age_rating and ai_origin.
 */
function pix_render_badges( int $post_id, bool $compact = true ): string {
	$rating = pix_get_post_rating( $post_id );
	$origin = pix_get_post_ai_origin( $post_id );

	$html = '<span class="pix-badge pix-badge-rating pix-rating-' . esc_attr( $rating['slug'] ) . '" title="' . esc_attr( $rating['name'] ) . '">'
		. esc_html( $rating['label'] )
		. '</span>';

	if ( $origin ) {
		$text  = $compact ? $origin['label'] : $origin['name'];
		$html .= '<span class="pix-badge pix-badge-origin pix-origin-' . esc_attr( $origin['slug'] ) . '" title="' . esc_attr( $origin['name'] ) . '">'
			. esc_html( $text )
			. '</span>';
	}

	return $html;
}

/**
 * Extract the primary artwork image URL (Featured Image first, then first content <img>).
 */
function pix_get_artwork_image_url( int $post_id, string $size = 'large' ): string {
	if ( has_post_thumbnail( $post_id ) ) {
		$url = get_the_post_thumbnail_url( $post_id, $size );
		if ( $url ) {
			return (string) $url;
		}
	}

	$post = get_post( $post_id );
	if ( ! $post instanceof WP_Post || '' === $post->post_content ) {
		return '';
	}

	if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $matches ) ) {
		return esc_url_raw( $matches[1] );
	}

	return '';
}

/**
 * Count distinct artwork images in a post (featured image + content images).
 */
function pix_count_post_images( int $post_id ): int {
	$post      = get_post( $post_id );
	$thumb_id  = (int) get_post_thumbnail_id( $post_id );
	$modified  = ( $post instanceof WP_Post ) ? (string) $post->post_modified_gmt : '0';
	$cache_key = 'img_count:' . $post_id . ':' . $modified . ':' . $thumb_id;

	if ( function_exists( 'pix_cache_get' ) ) {
		$hit    = false;
		$cached = pix_cache_get( $cache_key, $hit, 'post_meta' );
		if ( $hit && is_int( $cached ) ) {
			return $cached;
		}
	}

	$urls = array();

	if ( $thumb_id > 0 ) {
		$thumb_url = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $thumb_url ) {
			$urls[ $thumb_url ] = true;
		}
	}

	if ( $post instanceof WP_Post && '' !== $post->post_content ) {
		if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $matches ) ) {
			foreach ( $matches[1] as $src ) {
				$urls[ $src ] = true;
			}
		}
	}

	$count = count( $urls );
	if ( function_exists( 'pix_cache_set' ) ) {
		pix_cache_set( $cache_key, $count, null, 'post_meta' );
	}

	return $count;
}

/**
 * Wrap any image HTML inside a click-to-unblur container with overlay and re-blur button.
 */
function pix_wrap_blur_html( string $inner_html, int $post_id, string $context = 'card' ): string {
	$rating      = pix_get_post_rating( $post_id );
	$is_explicit = pix_is_explicit_rating( $rating['slug'] );
	$prefs       = pix_get_effective_prefs();
	$muted_match = ( ! $is_explicit || 'blur' !== $prefs['ma_mode'] ) && function_exists( 'pix_post_matches_muted_terms' )
		? pix_post_matches_muted_terms( $post_id )
		: array();

	if ( 'ma-scat' === $rating['slug'] && $is_explicit && 'blur' === $prefs['ma_mode'] ) {
		$label = __( 'MA-Scat · Explicit', 'pix-gallery-ratings' );
		$cta   = ( 'card' === $context )
			? __( 'Click to unblur', 'pix-gallery-ratings' )
			: __( 'Click to reveal explicit artwork', 'pix-gallery-ratings' );
	} elseif ( 'ma' === $rating['slug'] && $is_explicit && 'blur' === $prefs['ma_mode'] ) {
		$label = __( 'MA · Explicit', 'pix-gallery-ratings' );
		$cta   = ( 'card' === $context )
			? __( 'Click to unblur', 'pix-gallery-ratings' )
			: __( 'Click to reveal explicit artwork', 'pix-gallery-ratings' );
	} elseif ( ! empty( $muted_match ) ) {
		$label = sprintf(
			/* translators: %s: Matched muted tag/category */
			__( 'Muted · %s', 'pix-gallery-ratings' ),
			$muted_match[0]
		);
		$cta   = ( 'card' === $context )
			? __( 'Click to reveal', 'pix-gallery-ratings' )
			: __( 'Click to reveal muted artwork', 'pix-gallery-ratings' );
	} else {
		$label = $rating['name'];
		$cta   = ( 'card' === $context )
			? __( 'Click to unblur', 'pix-gallery-ratings' )
			: __( 'Click to reveal artwork', 'pix-gallery-ratings' );
	}

	return sprintf(
		'<div class="pix-blur-wrap pix-blur-context-%1$s is-blurred" data-pix-post="%2$d">'
		. '<div class="pix-blur-inner">%3$s</div>'
		. '<button type="button" class="pix-blur-overlay" aria-pressed="false" aria-label="%4$s">'
		. '<span class="pix-blur-pill">%5$s</span>'
		. '<span class="pix-blur-cta">%6$s</span>'
		. '</button>'
		. '<button type="button" class="pix-reblur-btn" aria-label="%7$s">%8$s</button>'
		. '</div>',
		esc_attr( $context ),
		$post_id,
		$inner_html,
		esc_attr( $label . ' — ' . $cta ),
		esc_html( $label ),
		esc_html( $cta ),
		esc_attr__( 'Re-blur artwork', 'pix-gallery-ratings' ),
		esc_html__( 'Re-blur', 'pix-gallery-ratings' )
	);
}

/**
 * Return the front-end Preferences page URL (falls back to wp-admin profile).
 */
function pix_get_preferences_page_url(): string {
	$page_id = absint( get_option( 'pix_preferences_page_id', 0 ) );
	if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
		return (string) get_permalink( $page_id );
	}

	$page = get_page_by_path( 'preferences' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	if ( is_user_logged_in() ) {
		return get_edit_profile_url( get_current_user_id() ) . '#pix-content-preferences';
	}

	return wp_login_url( home_url( '/' ) );
}

/**
 * Render a clean restricted-content notice card for disallowed posts or rating archives.
 */
function pix_render_restricted_notice( string $rating_slug = 'ma', string $context = 'post', string $return_url = '' ): string {
	$levels = pix_get_rating_levels();
	$rating = $levels[ $rating_slug ] ?? $levels['ma'];
	$prefs  = pix_get_effective_prefs();

	$title = ( 'archive' === $context )
		? sprintf(
			/* translators: %s: Rating label */
			__( '%s Artwork Is Hidden by Your Settings', 'pix-gallery-ratings' ),
			$rating['label']
		)
		: sprintf(
			/* translators: %s: Rating label */
			__( 'This %s-Rated Artwork Is Hidden', 'pix-gallery-ratings' ),
			$rating['label']
		);

	if ( ! $prefs['is_logged_in'] ) {
		$message = sprintf(
			/* translators: %s: Rating label */
			__( 'Guests can currently view artwork rated up to %s. Sign in to manage your content rating preferences.', 'pix-gallery-ratings' ),
			$levels[ $prefs['max_rating'] ]['label']
		);
		$redirect_to = '' !== $return_url
			? $return_url
			: ( is_singular() ? get_permalink() : home_url( add_query_arg( array() ) ) );
		$cta_url     = wp_login_url( $redirect_to );
		$cta_label   = __( 'Sign In', 'pix-gallery-ratings' );
	} else {
		$message = __( 'Update your content preferences to enable this age rating or choose blurred-by-default viewing for MA artwork.', 'pix-gallery-ratings' );
		$cta_url   = pix_get_preferences_page_url();
		$cta_label = __( 'Manage Content Preferences', 'pix-gallery-ratings' );
	}

	return sprintf(
		'<div class="pix-restricted-card">'
		. '<span class="pix-badge pix-badge-rating pix-rating-%1$s">%2$s</span>'
		. '<h2>%3$s</h2>'
		. '<p>%4$s</p>'
		. '<div class="pix-prefs-actions">'
		. '<a class="pix-btn pix-btn-primary" href="%5$s">%6$s</a>'
		. '<a class="pix-btn pix-btn-secondary" href="%7$s">%8$s</a>'
		. '</div>'
		. '</div>',
		esc_attr( $rating['slug'] ),
		esc_html( $rating['label'] ),
		esc_html( $title ),
		esc_html( $message ),
		esc_url( $cta_url ),
		esc_html( $cta_label ),
		esc_url( home_url( '/' ) ),
		esc_html__( 'Back to Gallery', 'pix-gallery-ratings' )
	);
}

/**
 * Fallback the_content protection for single posts:
 * - Blocks disallowed posts even if another theme is active.
 * - Wraps inline/gallery images inside MA posts when user preference is "blur".
 */
function pix_filter_single_post_content( string $content ): string {
	if ( is_admin() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return $content;
	}

	if ( ! pix_can_view_post( $post_id ) ) {
		$rating = pix_get_post_rating( $post_id );
		$prefs  = pix_get_effective_prefs();
		if ( ! in_array( $rating['slug'], $prefs['disallowed_ratings'], true ) && function_exists( 'pix_post_matches_muted_terms' ) ) {
			$matched = pix_post_matches_muted_terms( $post_id );
			if ( ! empty( $matched ) ) {
				return sprintf(
					'<div class="pix-restricted-card">'
					. '<span class="pix-badge pix-badge-origin">%1$s</span>'
					. '<h2>%2$s</h2>'
					. '<p>%3$s</p>'
					. '<div class="pix-prefs-actions">'
					. '<a class="pix-btn pix-btn-primary" href="%4$s">%5$s</a>'
					. '<a class="pix-btn pix-btn-secondary" href="%6$s">%7$s</a>'
					. '</div>'
					. '</div>',
					esc_html__( 'Muted', 'pix-gallery-ratings' ),
					esc_html__( 'Hidden by Your Muted Tags or Categories', 'pix-gallery-ratings' ),
					esc_html(
						sprintf(
							/* translators: %s: Matched tag or category names */
							__( 'This artwork matches your muted filters: %s.', 'pix-gallery-ratings' ),
							implode( ', ', $matched )
						)
					),
					esc_url( pix_get_preferences_page_url() ),
					esc_html__( 'Manage Content Preferences', 'pix-gallery-ratings' ),
					esc_url( home_url( '/' ) ),
					esc_html__( 'Back to Gallery', 'pix-gallery-ratings' )
				);
			}
		}
		return pix_render_restricted_notice( $rating['slug'], 'post' );
	}

	if ( ! pix_should_blur_post( $post_id ) ) {
		return $content;
	}

	// Avoid double-wrapping content already wrapped.
	if ( str_contains( $content, 'pix-blur-wrap' ) ) {
		return $content;
	}

	// Wrap image figures first, then any standalone <img> outside figures.
	$wrapped_content = preg_replace_callback(
		'/(<figure\b[^>]*class="[^"]*wp-block-image[^"]*"[^>]*>.*?<\/figure>)|(<img\b[^>]*>)/is',
		static function ( array $matches ) use ( $post_id ): string {
			$matched = $matches[0];
			if ( ! str_contains( strtolower( $matched ), '<img' ) ) {
				return $matched;
			}
			return pix_wrap_blur_html( $matched, $post_id, 'stage' );
		},
		$content
	);

	return is_string( $wrapped_content ) ? $wrapped_content : $content;
}
add_filter( 'the_content', 'pix_filter_single_post_content', 20 );
