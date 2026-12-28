<?php
/**
 * Square artwork grid card with corner badges, multi-image counter, and optional MA blur overlay.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

$post_id     = get_the_ID();
$permalink   = get_permalink( $post_id );
$title       = get_the_title( $post_id );
$thumb_id    = get_post_thumbnail_id( $post_id );
$img_url     = function_exists( 'pix_get_artwork_image_url' ) ? pix_get_artwork_image_url( $post_id, 'pix-card' ) : (string) get_the_post_thumbnail_url( $post_id, 'pix-card' );
$img_count   = function_exists( 'pix_count_post_images' ) ? pix_count_post_images( $post_id ) : ( $img_url ? 1 : 0 );
$should_blur = function_exists( 'pix_should_blur_post' ) && pix_should_blur_post( $post_id );
$badges_html = function_exists( 'pix_render_badges' ) ? pix_render_badges( $post_id, true ) : '';
$tags        = get_the_tags( $post_id );
$rating_slug = function_exists( 'pix_get_post_rating' ) ? (string) ( pix_get_post_rating( $post_id )['slug'] ?? 'g' ) : 'g';
$can_bulk    = function_exists( 'pix_theme_current_user_can_bulk_manage' ) && pix_theme_current_user_can_bulk_manage();

// Above-the-fold hints: the first row of cards loads eagerly and the very first card is high priority (LCP).
$pix_card_pos            = isset( $GLOBALS['pix_card_seq'] ) ? (int) $GLOBALS['pix_card_seq'] : 0;
$GLOBALS['pix_card_seq'] = $pix_card_pos + 1;
$pix_first_page          = max( 1, (int) get_query_var( 'paged' ) ) === 1;
$pix_loading             = ( $pix_first_page && $pix_card_pos < (int) apply_filters( 'pix_theme_eager_card_count', 4 ) ) ? 'eager' : 'lazy';
$pix_card_aspect  = '1';
$pix_masonry_src  = '';
$pix_masonry_sset = '';
$pix_grid_src     = '';
$pix_grid_sset    = '';

if ( $thumb_id > 0 ) {
	$att_meta = wp_get_attachment_metadata( $thumb_id );
	if ( is_array( $att_meta ) && ! empty( $att_meta['width'] ) && ! empty( $att_meta['height'] ) && (int) $att_meta['height'] > 0 ) {
		$ratio           = (float) $att_meta['width'] / (float) $att_meta['height'];
		$ratio           = max( 0.5, min( 2.2, $ratio ) );
		$pix_card_aspect = number_format( $ratio, 4, '.', '' );
	}
	$pix_grid_src    = (string) wp_get_attachment_image_url( $thumb_id, 'pix-card' );
	$pix_grid_sset   = (string) wp_get_attachment_image_srcset( $thumb_id, 'pix-card' );
	$pix_masonry_src = (string) wp_get_attachment_image_url( $thumb_id, 'medium_large' );
	if ( '' === $pix_masonry_src ) {
		$pix_masonry_src = (string) wp_get_attachment_image_url( $thumb_id, 'large' );
	}
	if ( '' === $pix_masonry_src ) {
		$pix_masonry_src = (string) wp_get_attachment_image_url( $thumb_id, 'full' );
	}
	$pix_masonry_sset = (string) wp_get_attachment_image_srcset( $thumb_id, 'medium_large' );
}
?>
<article
	id="post-<?php echo esc_attr( (string) $post_id ); ?>"
	<?php post_class( 'pix-card' ); ?>
	data-pix-post-id="<?php echo esc_attr( (string) $post_id ); ?>"
	data-pix-rating="<?php echo esc_attr( $rating_slug ); ?>"
	data-pix-title="<?php echo esc_attr( wp_strip_all_tags( $title ) ); ?>"
>
	<div class="pix-card-media" style="--pix-card-aspect: <?php echo esc_attr( $pix_card_aspect ); ?>;">
		<?php if ( '' !== $badges_html ) : ?>
			<div class="pix-card-badges"><?php echo $badges_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>

		<?php if ( $can_bulk ) : ?>
			<button
				type="button"
				class="pix-card-select-btn"
				data-pix-card-select
				aria-pressed="false"
				aria-label="<?php esc_attr_e( 'Select artwork for bulk edit', 'pix-gallery' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<polyline points="20 6 9 17 4 12"></polyline>
				</svg>
			</button>
		<?php endif; ?>

		<?php if ( $img_count > 1 ) : ?>
			<span class="pix-card-count" title="<?php echo esc_attr( sprintf( _n( '%d image', '%d images', $img_count, 'pix-gallery' ), $img_count ) ); ?>">
				<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
					<rect x="7" y="7" width="14" height="14" rx="2"></rect>
					<path d="M5 17H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h11a2 2 0 0 1 2 2v1"></path>
				</svg>
				<?php echo esc_html( (string) $img_count ); ?>
			</span>
		<?php endif; ?>

		<a class="pix-card-link" href="<?php echo esc_url( $permalink ); ?>" aria-label="<?php echo esc_attr( $title ); ?>">
			<?php
			$img_tag = '';
			if ( $thumb_id > 0 ) {
				$img_attrs = array(
					'class'    => 'pix-card-img',
					'alt'      => $title,
					'loading'  => $pix_loading,
					'decoding' => 'async',
					'sizes'    => '(max-width: 600px) 50vw, (max-width: 1100px) 33vw, 260px',
				);
				if ( '' !== $pix_grid_src ) {
					$img_attrs['data-pix-grid-src'] = $pix_grid_src;
				}
				if ( '' !== $pix_grid_sset ) {
					$img_attrs['data-pix-grid-srcset'] = $pix_grid_sset;
				}
				if ( '' !== $pix_masonry_src ) {
					$img_attrs['data-pix-masonry-src'] = $pix_masonry_src;
				}
				if ( '' !== $pix_masonry_sset ) {
					$img_attrs['data-pix-masonry-srcset'] = $pix_masonry_sset;
				}
				$img_tag = wp_get_attachment_image(
					$thumb_id,
					'pix-card',
					false,
					$img_attrs
				);
				if ( $pix_first_page && 0 === $pix_card_pos && '' !== $img_tag ) {
					$img_tag = preg_replace( '/<img\s/', '<img fetchpriority="high" ', $img_tag, 1 );
				}
			} elseif ( '' !== $img_url ) {
				$img_tag = sprintf(
					'<img class="pix-card-img" src="%s" alt="%s" loading="%s"%s decoding="async" />',
					esc_url( $img_url ),
					esc_attr( $title ),
					esc_attr( $pix_loading ),
					( $pix_first_page && 0 === $pix_card_pos ) ? ' fetchpriority="high"' : ''
				);
			}

			if ( '' !== $img_tag ) {
				if ( $should_blur && function_exists( 'pix_wrap_blur_html' ) ) {
					echo pix_wrap_blur_html( $img_tag, $post_id, 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					echo $img_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			} else {
				?>
				<div class="pix-card-placeholder">
					<svg class="pix-card-placeholder-icon" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
						<rect x="3" y="3" width="18" height="18" rx="3"></rect>
						<circle cx="8.5" cy="8.5" r="1.5"></circle>
						<polyline points="21 15 16 10 5 21"></polyline>
					</svg>
					<span class="pix-card-placeholder-text"><?php echo esc_html( $title ); ?></span>
				</div>
				<?php
			}
			?>
		</a>

		<?php
		if ( function_exists( 'pix_render_bookmark_button' ) ) {
			$defer_bm = function_exists( 'pix_theme_can_defer_card_bookmarks' ) && pix_theme_can_defer_card_bookmarks();
			echo pix_render_bookmark_button( $post_id, 'card', $defer_bm ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
	</div>

	<div class="pix-card-body">
		<h2 class="pix-card-title">
			<a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a>
		</h2>
		<div class="pix-card-meta">
			<span><?php echo esc_html( get_the_author() ); ?></span>
			<span aria-hidden="true">&middot;</span>
			<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'M j' ) ); ?></time>
		</div>
		<?php if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) : ?>
			<div class="pix-card-tags">
				<?php foreach ( array_slice( $tags, 0, 3 ) as $tag ) : ?>
					<a
						class="pix-card-tag"
						href="<?php echo esc_url( get_tag_link( $tag ) ); ?>"
						data-pix-card-tag="<?php echo esc_attr( $tag->slug ); ?>"
						data-pix-card-tag-label="<?php echo esc_attr( $tag->name ); ?>"
					>#<?php echo esc_html( $tag->name ); ?></a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</article>
