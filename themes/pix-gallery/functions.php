<?php
/**
 * Pix Gallery theme functions and definitions.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_THEME_VERSION', '1.18.0' );

require_once get_template_directory() . '/inc/github-updater.php';
require_once get_template_directory() . '/inc/cache.php';
require_once get_template_directory() . '/inc/cache-dashboard.php';
require_once get_template_directory() . '/inc/dashboard-widgets.php';
require_once get_template_directory() . '/inc/gallery-api.php';
require_once get_template_directory() . '/inc/admin-menu.php';
require_once get_template_directory() . '/inc/slideshow.php';
require_once get_template_directory() . '/inc/bulk-edit.php';
require_once get_template_directory() . '/inc/quick-edit.php';

/**
 * Configure theme supports and custom artwork image sizes.
 */
function pix_theme_setup(): void {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 72,
			'width'       => 240,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' )
	);

	add_image_size( 'pix-card', 520, 520, true );
	add_image_size( 'pix-stage', 1600, 1600, false );

	register_nav_menus(
		array(
			'primary' => __( 'Primary Navigation', 'pix-gallery' ),
		)
	);
}
add_action( 'after_setup_theme', 'pix_theme_setup' );

/**
 * Enqueue theme stylesheet and vanilla JS (dark mode toggle + lightbox).
 */
function pix_theme_enqueue_assets(): void {
	wp_enqueue_style(
		'pix-gallery-style',
		get_stylesheet_uri(),
		array(),
		PIX_THEME_VERSION
	);

	wp_enqueue_script(
		'pix-gallery-theme',
		get_template_directory_uri() . '/assets/js/theme.js',
		array(),
		PIX_THEME_VERSION,
		true
	);

	wp_localize_script(
		'pix-gallery-theme',
		'pixThemeConfig',
		array(
			'canTrash'         => function_exists( 'pix_theme_current_user_can_trash_artwork' ) && pix_theme_current_user_can_trash_artwork(),
			'trashUrl'         => esc_url_raw( rest_url( 'pix-gallery/v1/artwork/trash' ) ),
			'nonce'            => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'homeUrl'          => esc_url_raw( home_url( '/' ) ),
			'defaultThemeMode' => function_exists( 'pix_theme_get_default_mode' ) ? pix_theme_get_default_mode() : 'system',
		)
	);

	$listing_bundle = null;
	if ( function_exists( 'pix_theme_is_gallery_listing_view' ) && pix_theme_is_gallery_listing_view() ) {
		$listing_bundle = pix_theme_get_current_page_gallery_bundle();
		$prefs          = pix_theme_get_prefs();

		wp_enqueue_script(
			'pix-gallery-filters',
			get_template_directory_uri() . '/assets/js/gallery-filters.js',
			array(),
			PIX_THEME_VERSION,
			true
		);

		$cache_cfg       = function_exists( 'pix_theme_get_cache_config' ) ? pix_theme_get_cache_config() : array();
		$viewer_cache_on = function_exists( 'pix_theme_is_cache_enabled_for_current_viewer' ) && pix_theme_is_cache_enabled_for_current_viewer();

		wp_localize_script(
			'pix-gallery-filters',
			'pixGalleryConfig',
			array(
				'restUrl'              => esc_url_raw( rest_url( 'pix-gallery/v1/gallery' ) ),
				'nonce'                => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'homeUrl'              => esc_url_raw( home_url( '/' ) ),
				'siteName'             => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'defaultAiFilter'      => $prefs['ai_filter'],
				'initialState'         => $listing_bundle['filters'],
				'labels'               => $listing_bundle['labels'],
				'totalPosts'           => (int) $listing_bundle['totalPosts'],
				'totalPages'           => (int) $listing_bundle['totalPages'],
				'isRestricted'         => (bool) $listing_bundle['isRestricted'],
				'cacheEnabled'         => $viewer_cache_on,
				'cacheGeneration'      => function_exists( 'pix_theme_get_cache_generation' ) ? pix_theme_get_cache_generation() : 1,
				'viewerBucket'         => function_exists( 'pix_theme_get_viewer_cache_bucket' ) ? pix_theme_get_viewer_cache_bucket() : 'default',
				'clientStorageEnabled' => $viewer_cache_on && ! empty( $cache_cfg['client_storage'] ),
				'clientCacheLimit'     => isset( $cache_cfg['client_limit'] ) ? (int) $cache_cfg['client_limit'] : 20,
				'hoverPrefetchEnabled' => $viewer_cache_on && ! empty( $cache_cfg['hover_prefetch'] ),
				'prefetchDelayMs'      => isset( $cache_cfg['prefetch_delay_ms'] ) ? (int) $cache_cfg['prefetch_delay_ms'] : 90,
				'paginationMode'       => function_exists( 'pix_theme_get_pagination_mode' ) ? pix_theme_get_pagination_mode() : 'numbered',
				'sortLabels'           => function_exists( 'pix_theme_get_sort_options' ) ? pix_theme_get_sort_options() : array(),
			)
		);
	}

	if ( function_exists( 'pix_theme_should_enable_slideshow' ) && pix_theme_should_enable_slideshow() ) {
		$prefs   = pix_theme_get_prefs();
		$ss_data = ( is_array( $listing_bundle ) && isset( $listing_bundle['slideshow'] ) && is_array( $listing_bundle['slideshow'] ) )
			? $listing_bundle['slideshow']
			: array(
				'context'       => pix_theme_get_slideshow_context(),
				'initialSlides' => pix_theme_get_initial_slideshow_slides(),
			);

		wp_enqueue_script(
			'pix-gallery-slideshow',
			get_template_directory_uri() . '/assets/js/slideshow.js',
			array(),
			PIX_THEME_VERSION,
			true
		);

		wp_localize_script(
			'pix-gallery-slideshow',
			'pixSlideshowConfig',
			array(
				'restUrl'         => esc_url_raw( rest_url( 'pix-gallery/v1/slideshow' ) ),
				'nonce'           => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'isLoggedIn'      => is_user_logged_in(),
				'bookmarkUrl'     => esc_url_raw( rest_url( 'pix/v1/bookmarks/toggle' ) ),
				'canTrash'        => function_exists( 'pix_theme_current_user_can_trash_artwork' ) && pix_theme_current_user_can_trash_artwork(),
				'trashUrl'        => esc_url_raw( rest_url( 'pix-gallery/v1/artwork/trash' ) ),
				'maMode'          => $prefs['ma_mode'],
				'canViewExplicit' => pix_theme_user_can_view_explicit(),
				'defaultInterval' => function_exists( 'pix_theme_get_slideshow_default_interval' ) ? pix_theme_get_slideshow_default_interval() : 5,
				'context'         => $ss_data['context'],
				'initialSlides'   => $ss_data['initialSlides'],
			)
		);
	}

	if ( function_exists( 'pix_theme_is_gallery_listing_view' ) && pix_theme_is_gallery_listing_view() && function_exists( 'pix_theme_current_user_can_bulk_manage' ) && pix_theme_current_user_can_bulk_manage() ) {
		wp_enqueue_script(
			'pix-gallery-bulk-edit',
			get_template_directory_uri() . '/assets/js/bulk-edit.js',
			array(),
			PIX_THEME_VERSION,
			true
		);

		wp_localize_script(
			'pix-gallery-bulk-edit',
			'pixBulkEditConfig',
			array(
				'restBase' => esc_url_raw( rest_url( 'pix-gallery/v1/bulk' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'options'  => pix_theme_get_bulk_edit_options(),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'pix_theme_enqueue_assets' );

/**
 * Apply saved system/light/dark preference before first paint to prevent theme flash.
 */
function pix_theme_early_mode_script(): void {
	$default_mode = function_exists( 'pix_theme_get_default_mode' ) ? pix_theme_get_default_mode() : 'system';
	echo '<script>(function(){try{var d=' . wp_json_encode( $default_mode ) . ";var p=localStorage.getItem('pix-theme');if(p!=='light'&&p!=='dark'&&p!=='system'){p=d;}var r=p==='system'?(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'):p;var h=document.documentElement;h.setAttribute('data-theme-pref',p);h.setAttribute('data-theme',r);var l=localStorage.getItem('pix-layout');if(l!=='grid'&&l!=='masonry'){l='grid';}h.setAttribute('data-gallery-layout',l);var dn=localStorage.getItem('pix-density');if(dn!=='compact'&&dn!=='cozy'&&dn!=='large'){dn='cozy';}h.setAttribute('data-gallery-density',dn);}catch(e){}})();</script>\n";
}
add_action( 'wp_head', 'pix_theme_early_mode_script', 1 );

/**
 * Helper to fetch the front-end Preferences page URL safely even if the plugin is inactive.
 */
function pix_theme_get_preferences_url(): string {
	if ( function_exists( 'pix_get_preferences_page_url' ) ) {
		return pix_get_preferences_page_url();
	}

	$page = get_page_by_path( 'preferences' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	if ( is_user_logged_in() ) {
		return get_edit_profile_url( get_current_user_id() );
	}

	return wp_login_url( home_url( '/' ) );
}

/**
 * Helper to fetch the front-end Bookmarks page URL safely even if the plugin is inactive.
 */
function pix_theme_get_bookmarks_url(): string {
	if ( function_exists( 'pix_get_bookmarks_page_url' ) ) {
		return pix_get_bookmarks_page_url();
	}

	$page = get_page_by_path( 'bookmarks' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	return '';
}

/**
 * Helper to fetch the front-end Upload Artwork page URL safely even if the plugin is inactive.
 */
function pix_theme_get_upload_url(): string {
	if ( function_exists( 'pix_get_upload_page_url' ) ) {
		return pix_get_upload_page_url();
	}

	return '';
}

/**
 * Helper to fetch the front-end Explore directory page URL safely even if the plugin is inactive.
 */
function pix_theme_get_explore_url(): string {
	if ( function_exists( 'pix_get_explore_page_url' ) ) {
		return pix_get_explore_page_url();
	}

	$page = get_page_by_path( 'explore' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	return '';
}

/**
 * Helper to fetch the front-end Review Queue page URL safely even if the plugin is inactive.
 */
function pix_theme_get_review_url(): string {
	if ( function_exists( 'pix_get_review_page_url' ) ) {
		return pix_get_review_page_url();
	}

	return '';
}

/**
 * Helper to fetch the front-end Role Manager page URL safely even if the plugin is inactive.
 */
function pix_theme_get_roles_url(): string {
	if ( function_exists( 'pix_get_roles_page_url' ) ) {
		return pix_get_roles_page_url();
	}

	return '';
}

/**
 * Helper to fetch the pending review count safely even if the plugin is inactive.
 */
function pix_theme_get_pending_review_count(): int {
	if ( function_exists( 'pix_get_pending_review_count' ) ) {
		return pix_get_pending_review_count();
	}

	return 0;
}

/**
 * Retrieve featured image pixel dimensions and simplified aspect ratio for display.
 *
 * @return array{width: int, height: int, ratio: string}|null
 */
function pix_theme_get_artwork_dimensions( int $post_id ): ?array {
	$thumb_id = get_post_thumbnail_id( $post_id );
	if ( $thumb_id <= 0 ) {
		return null;
	}

	$meta = wp_get_attachment_metadata( $thumb_id );
	if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		return null;
	}

	$w = (int) $meta['width'];
	$h = (int) $meta['height'];
	if ( $w <= 0 || $h <= 0 ) {
		return null;
	}

	$a = $w;
	$b = $h;
	while ( 0 !== $b ) {
		$t = $a % $b;
		$a = $b;
		$b = $t;
	}
	$gcd = max( 1, $a );
	$rw  = intdiv( $w, $gcd );
	$rh  = intdiv( $h, $gcd );

	if ( $rw <= 24 && $rh <= 24 ) {
		$ratio = $rw . ':' . $rh;
	} else {
		$ratio = number_format( $w / $h, 2 ) . ':1';
	}

	return array(
		'width'  => $w,
		'height' => $h,
		'ratio'  => $ratio,
	);
}

/**
 * Output clean meta description and ImageObject JSON-LD on guest-safe views (omitted on R/MA).
 */
function pix_theme_output_seo_and_schema(): void {
	if ( is_admin() || is_feed() ) {
		return;
	}
	if ( function_exists( 'pix_theme_is_seo_schema_enabled' ) && ! pix_theme_is_seo_schema_enabled() ) {
		return;
	}

	$site_name      = wp_strip_all_tags( get_bloginfo( 'name' ) );
	$has_seo_plugin = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' );
	$desc           = '';

	if ( is_front_page() || is_home() ) {
		$desc = wp_strip_all_tags( get_bloginfo( 'description' ) );
	} elseif ( is_category() || is_tag() || is_tax( 'pix_series' ) ) {
		$term_desc = wp_strip_all_tags( term_description() );
		$desc      = wp_html_excerpt( trim( $term_desc ), 160, '…' );
	} elseif ( is_singular( 'post' ) ) {
		$post_id = get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}

		$is_guest_safe = ! function_exists( 'pix_can_view_post' ) || pix_can_view_post( $post_id, 0 );
		$rating_slug   = function_exists( 'pix_get_post_rating' ) ? pix_get_post_rating( $post_id )['slug'] : 'g';
		$is_explicit   = function_exists( 'pix_is_explicit_rating' ) ? pix_is_explicit_rating( $rating_slug ) : in_array( $rating_slug, array( 'ma', 'ma-scat' ), true );
		if ( ! $is_guest_safe || $is_explicit ) {
			return;
		}

		$seo_override = trim( (string) get_post_meta( $post_id, 'advanced_seo_description', true ) );
		$raw_excerpt  = has_excerpt( $post_id ) ? get_the_excerpt( $post_id ) : get_post_field( 'post_content', $post_id );
		$clean_text   = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( (string) $raw_excerpt ) ) ) );
		if ( '' === $clean_text ) {
			$clean_text = sprintf(
				/* translators: 1: Artwork title, 2: Site name */
				__( '%1$s — artwork on %2$s', 'pix-gallery' ),
				wp_strip_all_tags( get_the_title( $post_id ) ),
				$site_name
			);
		}
		$desc = wp_html_excerpt( $clean_text, 160, '…' );

		if ( ! $has_seo_plugin && '' === $seo_override && '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . "\" />\n";
		}

		if ( has_post_thumbnail( $post_id ) ) {
			$full_url  = (string) get_the_post_thumbnail_url( $post_id, 'full' );
			$thumb_url = (string) get_the_post_thumbnail_url( $post_id, 'pix-card' );
			$dims      = pix_theme_get_artwork_dimensions( $post_id );
			$tags      = get_the_tags( $post_id );
			$author_id = (int) get_post_field( 'post_author', $post_id );

			$schema = array(
				'@context'      => 'https://schema.org',
				'@type'         => 'ImageObject',
				'name'          => wp_strip_all_tags( get_the_title( $post_id ) ),
				'description'   => '' !== $seo_override ? $seo_override : $desc,
				'url'           => get_permalink( $post_id ),
				'contentUrl'    => $full_url,
				'thumbnailUrl'  => $thumb_url ?: $full_url,
				'datePublished' => get_the_date( 'c', $post_id ),
				'dateModified'  => get_the_modified_date( 'c', $post_id ),
				'author'        => array(
					'@type' => 'Person',
					'name'  => get_the_author_meta( 'display_name', $author_id ),
				),
			);

			if ( null !== $dims ) {
				$schema['width']  = $dims['width'];
				$schema['height'] = $dims['height'];
			}

			if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
				$schema['keywords'] = implode( ', ', wp_list_pluck( $tags, 'name' ) );
			}

			echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
		}
		return;
	}

	if ( ! $has_seo_plugin && '' !== $desc ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . "\" />\n";
	}
}
add_action( 'wp_head', 'pix_theme_output_seo_and_schema', 5 );

/**
 * Query related artworks sharing tags or categories with fallback to recent allowed posts.
 */
function pix_theme_get_related_artworks_query( int $post_id, int $limit = 5 ): WP_Query {
	$prefs   = pix_theme_get_prefs();
	$allowed = is_array( $prefs['allowed_ratings'] ) ? $prefs['allowed_ratings'] : array();
	sort( $allowed );

	$cache_key   = 'related:' . $post_id . ':' . $limit . ':' . implode( ',', $allowed );
	$matched_ids = null;

	if ( function_exists( 'pix_theme_cache_get' ) ) {
		$hit    = false;
		$cached = pix_theme_cache_get( $cache_key, $hit, 'related' );
		if ( $hit && is_array( $cached ) ) {
			$matched_ids = array_map( 'intval', $cached );
		}
	}

	if ( null === $matched_ids ) {
		$matched_ids = array();
		$tag_ids     = wp_get_post_tags( $post_id, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $tag_ids ) ) {
			$tag_ids = array();
		}

		$cat_ids = array();
		foreach ( get_the_category( $post_id ) as $cat ) {
			if ( 'uncategorized' !== $cat->slug ) {
				$cat_ids[] = (int) $cat->term_id;
			}
		}

		$or_tax = array();
		if ( ! empty( $tag_ids ) ) {
			$or_tax[] = array(
				'taxonomy' => 'post_tag',
				'field'    => 'term_id',
				'terms'    => array_map( 'intval', $tag_ids ),
				'operator' => 'IN',
			);
		}
		if ( ! empty( $cat_ids ) ) {
			$or_tax[] = array(
				'taxonomy' => 'category',
				'field'    => 'term_id',
				'terms'    => $cat_ids,
				'operator' => 'IN',
			);
		}

		if ( ! empty( $or_tax ) ) {
			$or_tax['relation'] = 'OR';
			$related_q          = new WP_Query(
				array(
					'post_type'               => 'post',
					'post_status'             => 'publish',
					'fields'                  => 'ids',
					'posts_per_page'          => $limit,
					'post__not_in'            => array( $post_id ),
					'ignore_sticky_posts'     => true,
					'no_found_rows'           => true,
					'pix_apply_rating_filter' => true,
					'tax_query'               => $or_tax,
				)
			);
			$matched_ids = array_map( 'intval', $related_q->posts );
		}

		$remaining = $limit - count( $matched_ids );
		if ( $remaining > 0 ) {
			$fallback_q = new WP_Query(
				array(
					'post_type'               => 'post',
					'post_status'             => 'publish',
					'fields'                  => 'ids',
					'posts_per_page'          => $remaining,
					'post__not_in'            => array_merge( array( $post_id ), $matched_ids ),
					'ignore_sticky_posts'     => true,
					'no_found_rows'           => true,
					'pix_apply_rating_filter' => true,
				)
			);
			$matched_ids = array_merge( $matched_ids, array_map( 'intval', $fallback_q->posts ) );
		}

		$matched_ids = array_slice( array_values( array_unique( $matched_ids ) ), 0, $limit );

		if ( function_exists( 'pix_theme_cache_set' ) ) {
			pix_theme_cache_set( $cache_key, $matched_ids, null, 'related' );
		}
	}

	if ( empty( $matched_ids ) ) {
		return new WP_Query( array( 'post__in' => array( 0 ) ) );
	}

	return new WP_Query(
		array(
			'post_type'               => 'post',
			'post_status'             => 'publish',
			'post__in'                => $matched_ids,
			'orderby'                 => 'post__in',
			'posts_per_page'          => count( $matched_ids ),
			'ignore_sticky_posts'     => true,
			'no_found_rows'           => true,
			'pix_apply_rating_filter' => true,
		)
	);
}

/**
 * Safe wrapper for plugin effective preferences.
 *
 * @return array{is_logged_in: bool, max_rating: string, max_level: int, ma_mode: string, ai_filter: string, allowed_ratings: array<int, string>, disallowed_ratings: array<int, string>}
 */
function pix_theme_get_prefs(): array {
	if ( function_exists( 'pix_get_effective_prefs' ) ) {
		return pix_get_effective_prefs();
	}

	return array(
		'is_logged_in'       => is_user_logged_in(),
		'max_rating'         => 'pg-13',
		'max_level'          => 3,
		'ma_mode'            => 'disabled',
		'ai_filter'          => 'all',
		'allowed_ratings'    => array( 'g', 'pg', 'pg-13' ),
		'disallowed_ratings' => array( 'r', 'ma', 'ma-scat' ),
	);
}

/**
 * Build a concise rating status label for the sticky header pill.
 *
 * @return array{label: string, short: string, dot_class: string}
 */
function pix_theme_get_status_pill(): array {
	$prefs       = pix_theme_get_prefs();
	$is_explicit = function_exists( 'pix_is_explicit_rating' )
		? pix_is_explicit_rating( $prefs['max_rating'] )
		: in_array( $prefs['max_rating'], array( 'ma', 'ma-scat' ), true );

	if ( $is_explicit && 'show' === $prefs['ma_mode'] ) {
		return array(
			'label'     => __( 'MA: Unblurred', 'pix-gallery' ),
			'short'     => 'MA',
			'dot_class' => 'is-ma',
		);
	}
	if ( $is_explicit && 'blur' === $prefs['ma_mode'] ) {
		return array(
			'label'     => __( 'MA: Blur', 'pix-gallery' ),
			'short'     => 'MA',
			'dot_class' => 'is-ma',
		);
	}
	if ( 'r' === $prefs['max_rating'] ) {
		return array(
			'label'     => __( 'Max: R', 'pix-gallery' ),
			'short'     => 'R',
			'dot_class' => 'is-r',
		);
	}

	$upper = strtoupper( $prefs['max_rating'] );
	return array(
		/* translators: %s: Max rating label */
		'label'     => sprintf( __( 'Max: %s', 'pix-gallery' ), $upper ),
		'short'     => $upper,
		'dot_class' => 'is-' . $prefs['max_rating'],
	);
}

/**
 * Custom comment renderer for crisp card-styled comments.
 *
 * @param WP_Comment           $comment Comment object.
 * @param array<string, mixed> $args Display args.
 * @param int                  $depth Nesting depth.
 */
function pix_theme_comment_callback( WP_Comment $comment, array $args, int $depth ): void {
	?>
	<li <?php comment_class(); ?> id="comment-<?php comment_ID(); ?>">
		<div class="pix-comment-body">
			<div class="pix-comment-meta">
				<?php echo get_avatar( $comment, 28 ); ?>
				<strong><?php echo esc_html( get_comment_author( $comment ) ); ?></strong>
				<time datetime="<?php echo esc_attr( get_comment_date( 'c', $comment ) ); ?>">
					<?php echo esc_html( get_comment_date( '', $comment ) ); ?>
				</time>
			</div>
			<div class="pix-comment-text">
				<?php if ( '0' === (string) $comment->comment_approved ) : ?>
					<p><em><?php esc_html_e( 'Your comment is awaiting moderation.', 'pix-gallery' ); ?></em></p>
				<?php endif; ?>
				<?php comment_text(); ?>
			</div>
			<div class="pix-comment-reply">
				<?php
				comment_reply_link(
					array_merge(
						$args,
						array(
							'depth'     => $depth,
							'max_depth' => $args['max_depth'],
						)
					)
				);
				?>
			</div>
		</div>
	<?php
}
