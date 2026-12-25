<?php
/**
 * Pix Gallery theme functions and definitions.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_THEME_VERSION', '1.1.2' );

require_once get_template_directory() . '/inc/github-updater.php';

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
}
add_action( 'wp_enqueue_scripts', 'pix_theme_enqueue_assets' );

/**
 * Apply saved system/light/dark preference before first paint to prevent theme flash.
 */
function pix_theme_early_mode_script(): void {
	echo "<script>(function(){try{var p=localStorage.getItem('pix-theme');if(p!=='light'&&p!=='dark'&&p!=='system'){p='system';}var r=p==='system'?(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'):p;document.documentElement.setAttribute('data-theme-pref',p);document.documentElement.setAttribute('data-theme',r);}catch(e){}})();</script>\n";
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
 * Query related artworks sharing tags or categories with fallback to recent allowed posts.
 */
function pix_theme_get_related_artworks_query( int $post_id, int $limit = 5 ): WP_Query {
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
		'disallowed_ratings' => array( 'r', 'ma' ),
	);
}

/**
 * Build a concise rating status label for the sticky header pill.
 *
 * @return array{label: string, short: string, dot_class: string}
 */
function pix_theme_get_status_pill(): array {
	$prefs = pix_theme_get_prefs();

	if ( 'ma' === $prefs['max_rating'] && 'show' === $prefs['ma_mode'] ) {
		return array(
			'label'     => __( 'MA: Unblurred', 'pix-gallery' ),
			'short'     => 'MA',
			'dot_class' => 'is-ma',
		);
	}
	if ( 'ma' === $prefs['max_rating'] && 'blur' === $prefs['ma_mode'] ) {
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
