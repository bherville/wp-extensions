<?php
/**
 * Lightweight per-user artwork bookmarks (user meta, REST toggle, and [pix_bookmarks] shortcode).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_BOOKMARKS_MAX', 500 );

/**
 * Retrieve a user's bookmarked post IDs (most-recent-first, deduplicated).
 *
 * @return array<int, int>
 */
function pix_get_user_bookmarks( ?int $user_id = null ): array {
	if ( null === $user_id ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id <= 0 ) {
		return array();
	}

	$raw = get_user_meta( $user_id, 'pix_bookmarked_posts', true );
	if ( ! is_array( $raw ) ) {
		return array();
	}

	$ids  = array();
	$seen = array();
	foreach ( $raw as $item ) {
		$id = absint( $item );
		if ( $id > 0 && ! isset( $seen[ $id ] ) ) {
			$seen[ $id ] = true;
			$ids[]       = $id;
		}
	}

	return array_slice( $ids, 0, PIX_BOOKMARKS_MAX );
}

/**
 * Check whether the given post is bookmarked by the user.
 */
function pix_is_post_bookmarked( int $post_id, ?int $user_id = null ): bool {
	if ( $post_id <= 0 ) {
		return false;
	}
	return in_array( $post_id, pix_get_user_bookmarks( $user_id ), true );
}

/**
 * Return the front-end Bookmarks page URL, or empty string if none is configured/published.
 */
function pix_get_bookmarks_page_url(): string {
	$page_id = absint( get_option( 'pix_bookmarks_page_id', 0 ) );
	if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
		return (string) get_permalink( $page_id );
	}

	$page = get_page_by_path( 'bookmarks' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	return '';
}

/**
 * Render a bookmark toggle button (card corner icon or single-artwork sidebar pill).
 *
 * When $defer_user_state is true, renders neutral logged-in markup without reading user meta
 * so shared cached gallery grids can be hydrated client-side via window.pixBookmarks.
 */
function pix_render_bookmark_button( int $post_id, string $context = 'stage', bool $defer_user_state = false ): string {
	$context = ( 'card' === $context ) ? 'card' : 'stage';

	if ( ! is_user_logged_in() ) {
		if ( 'card' === $context ) {
			return '';
		}
		$login_url = wp_login_url( get_permalink( $post_id ) ?: home_url( '/' ) );
		return sprintf(
			'<a class="pix-bookmark-btn pix-bookmark-context-stage" href="%s">'
			. '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
			. '<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>'
			. '</svg>'
			. '<span class="pix-bookmark-label">%s</span>'
			. '</a>',
			esc_url( $login_url ),
			esc_html__( 'Sign in to Bookmark', 'pix-gallery-ratings' )
		);
	}

	$bookmarked = $defer_user_state ? false : pix_is_post_bookmarked( $post_id );
	$state_cls  = $bookmarked ? ' is-bookmarked' : '';
	$pressed    = $bookmarked ? 'true' : 'false';
	$label_text = $bookmarked ? __( 'Saved', 'pix-gallery-ratings' ) : __( 'Bookmark', 'pix-gallery-ratings' );
	$aria_label = $bookmarked ? __( 'Remove bookmark', 'pix-gallery-ratings' ) : __( 'Bookmark artwork', 'pix-gallery-ratings' );

	$svg = '<svg width="15" height="15" viewBox="0 0 24 24" fill="' . ( $bookmarked ? 'currentColor' : 'none' ) . '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
		. '<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>'
		. '</svg>';

	if ( 'card' === $context ) {
		return sprintf(
			'<button type="button" class="pix-bookmark-btn pix-bookmark-context-card%s" data-pix-bookmark-post="%d" aria-pressed="%s" aria-label="%s" title="%s">%s</button>',
			esc_attr( $state_cls ),
			$post_id,
			esc_attr( $pressed ),
			esc_attr( $aria_label ),
			esc_attr( $aria_label ),
			$svg
		);
	}

	return sprintf(
		'<button type="button" class="pix-bookmark-btn pix-bookmark-context-stage%s" data-pix-bookmark-post="%d" aria-pressed="%s" aria-label="%s">%s<span class="pix-bookmark-label">%s</span></button>',
		esc_attr( $state_cls ),
		$post_id,
		esc_attr( $pressed ),
		esc_attr( $aria_label ),
		$svg,
		esc_html( $label_text )
	);
}

/**
 * Register REST endpoint: POST /wp-json/pix/v1/bookmarks/toggle.
 */
function pix_register_bookmarks_rest_route(): void {
	register_rest_route(
		'pix/v1',
		'/bookmarks/toggle',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => static function (): bool {
				return is_user_logged_in();
			},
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
			'callback'            => 'pix_rest_toggle_bookmark',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_bookmarks_rest_route' );

/**
 * Toggle a bookmark for the authenticated user.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_toggle_bookmark( WP_REST_Request $request ) {
	$user_id = get_current_user_id();
	$post_id = absint( $request->get_param( 'post_id' ) );
	$post    = get_post( $post_id );

	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
		return new WP_Error(
			'pix_invalid_post',
			__( 'Artwork not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	$bookmarks      = pix_get_user_bookmarks( $user_id );
	$existing_index = array_search( $post_id, $bookmarks, true );

	if ( false !== $existing_index ) {
		unset( $bookmarks[ $existing_index ] );
		$bookmarks      = array_values( $bookmarks );
		$now_bookmarked = false;
	} else {
		if ( ! pix_can_view_post( $post_id, $user_id ) ) {
			return new WP_Error(
				'pix_rating_restricted',
				__( 'You cannot bookmark artwork hidden by your content rating preferences.', 'pix-gallery-ratings' ),
				array( 'status' => 403 )
			);
		}
		array_unshift( $bookmarks, $post_id );
		$bookmarks      = array_slice( array_values( array_unique( $bookmarks ) ), 0, PIX_BOOKMARKS_MAX );
		$now_bookmarked = true;
	}

	update_user_meta( $user_id, 'pix_bookmarked_posts', $bookmarks );
	pix_adjust_bookmark_count( $post_id, $now_bookmarked ? 1 : -1 );

	return rest_ensure_response(
		array(
			'post_id'    => $post_id,
			'bookmarked' => $now_bookmarked,
			'count'      => count( $bookmarks ),
		)
	);
}

/**
 * Maintain a per-post bookmark counter used by the "Most bookmarked" sort.
 */
function pix_adjust_bookmark_count( int $post_id, int $delta ): void {
	$current = max( 0, (int) get_post_meta( $post_id, 'pix_bookmark_count', true ) );
	$next    = max( 0, $current + $delta );
	update_post_meta( $post_id, 'pix_bookmark_count', $next );
}

/**
 * One-time backfill of pix_bookmark_count from every user's saved bookmarks.
 */
function pix_maybe_rebuild_bookmark_counts(): void {
	if ( '1' === (string) get_option( 'pix_bookmark_counts_built', '' ) ) {
		return;
	}

	$counts  = array();
	$user_ids = get_users(
		array(
			'meta_key'     => 'pix_bookmarked_posts',
			'meta_compare' => 'EXISTS',
			'fields'       => 'ID',
			'number'       => 5000,
		)
	);

	foreach ( $user_ids as $uid ) {
		foreach ( pix_get_user_bookmarks( (int) $uid ) as $bookmarked_id ) {
			$bookmarked_id            = (int) $bookmarked_id;
			$counts[ $bookmarked_id ] = ( $counts[ $bookmarked_id ] ?? 0 ) + 1;
		}
	}

	foreach ( $counts as $bookmarked_id => $count ) {
		if ( 'post' === get_post_type( $bookmarked_id ) ) {
			update_post_meta( $bookmarked_id, 'pix_bookmark_count', $count );
		}
	}

	update_option( 'pix_bookmark_counts_built', '1', false );
}
add_action( 'admin_init', 'pix_maybe_rebuild_bookmark_counts' );
add_action( 'rest_api_init', 'pix_maybe_rebuild_bookmark_counts' );

/**
 * Shortcode [pix_bookmarks] rendering the signed-in user's saved artworks.
 */
function pix_render_bookmarks_shortcode(): string {
	if ( ! is_user_logged_in() ) {
		$current_url = is_singular() ? get_permalink() : ( pix_get_bookmarks_page_url() ?: home_url( '/' ) );
		$login_url   = wp_login_url( $current_url );

		ob_start();
		?>
		<div class="pix-prefs-card pix-prefs-guest">
			<div class="pix-prefs-header">
				<span class="pix-prefs-eyebrow"><?php esc_html_e( 'Bookmarks', 'pix-gallery-ratings' ); ?></span>
				<h2><?php esc_html_e( 'Sign in to view your saved artworks', 'pix-gallery-ratings' ); ?></h2>
				<p><?php esc_html_e( 'Save your favorite pieces from the gallery and revisit them here anytime.', 'pix-gallery-ratings' ); ?></p>
			</div>
			<div class="pix-prefs-actions">
				<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( $login_url ); ?>">
					<?php esc_html_e( 'Sign In', 'pix-gallery-ratings' ); ?>
				</a>
				<a class="pix-btn pix-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php esc_html_e( 'Back to Gallery', 'pix-gallery-ratings' ); ?>
				</a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	$ids = pix_get_user_bookmarks( get_current_user_id() );
	if ( empty( $ids ) ) {
		ob_start();
		?>
		<div class="pix-bookmarks-empty">
			<h2><?php esc_html_e( 'No bookmarks yet', 'pix-gallery-ratings' ); ?></h2>
			<p><?php esc_html_e( 'Click the bookmark icon on any artwork card or gallery page to save it here.', 'pix-gallery-ratings' ); ?></p>
			<div class="pix-prefs-actions" style="justify-content:center;">
				<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php esc_html_e( 'Browse Gallery', 'pix-gallery-ratings' ); ?>
				</a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	$query = new WP_Query(
		array(
			'post_type'               => 'post',
			'post_status'             => 'publish',
			'post__in'                => $ids,
			'orderby'                 => 'post__in',
			'posts_per_page'          => 48,
			'ignore_sticky_posts'     => true,
			'pix_apply_rating_filter' => true,
		)
	);

	ob_start();
	?>
	<div class="pix-bookmarks-wrap" data-pix-bookmarks-page="1">
		<?php if ( $query->have_posts() ) : ?>
			<?php $has_theme_card = '' !== locate_template( 'template-parts/artwork-card.php' ); ?>
			<section class="pix-grid <?php echo $has_theme_card ? '' : 'pix-bookmarks-grid'; ?>" aria-label="<?php esc_attr_e( 'Bookmarked artworks', 'pix-gallery-ratings' ); ?>">
				<?php
				while ( $query->have_posts() ) :
					$query->the_post();
					if ( $has_theme_card ) {
						get_template_part( 'template-parts/artwork-card' );
					} else {
						$pid = get_the_ID();
						$url = pix_get_artwork_image_url( $pid, 'medium' );
						?>
						<article id="post-<?php echo esc_attr( (string) $pid ); ?>" class="pix-bookmark-fallback-card">
							<a href="<?php the_permalink(); ?>">
								<?php if ( '' !== $url ) : ?>
									<img src="<?php echo esc_url( $url ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy" />
								<?php endif; ?>
								<span><?php the_title(); ?></span>
							</a>
							<?php echo pix_render_bookmark_button( $pid, 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</article>
						<?php
					}
				endwhile;
				wp_reset_postdata();
				?>
			</section>
			<div class="pix-bookmarks-empty" data-pix-bookmarks-empty hidden>
				<h2><?php esc_html_e( 'No bookmarks yet', 'pix-gallery-ratings' ); ?></h2>
				<p><?php esc_html_e( 'Click the bookmark icon on any artwork card or gallery page to save it here.', 'pix-gallery-ratings' ); ?></p>
				<div class="pix-prefs-actions" style="justify-content:center;">
					<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
						<?php esc_html_e( 'Browse Gallery', 'pix-gallery-ratings' ); ?>
					</a>
				</div>
			</div>
		<?php else : ?>
			<div class="pix-bookmarks-empty">
				<h2><?php esc_html_e( 'Your saved artworks are hidden by your current rating ceiling', 'pix-gallery-ratings' ); ?></h2>
				<p><?php esc_html_e( 'Adjust your allowed age ratings in Content Preferences to view them again.', 'pix-gallery-ratings' ); ?></p>
				<div class="pix-prefs-actions" style="justify-content:center;">
					<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( pix_get_preferences_page_url() ); ?>">
						<?php esc_html_e( 'Content Preferences', 'pix-gallery-ratings' ); ?>
					</a>
					<a class="pix-btn pix-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
						<?php esc_html_e( 'Browse Gallery', 'pix-gallery-ratings' ); ?>
					</a>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'pix_bookmarks', 'pix_render_bookmarks_shortcode' );
