<?php
/**
 * Single artwork view with full-resolution stage, lightbox trigger, metadata panel, and related artworks.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	$post_id     = get_the_ID();
	$can_view    = ! function_exists( 'pix_can_view_post' ) || pix_can_view_post( $post_id );
	$rating      = function_exists( 'pix_get_post_rating' ) ? pix_get_post_rating( $post_id ) : array( 'slug' => 'g', 'label' => 'G', 'name' => 'G — General' );
	$origin      = function_exists( 'pix_get_post_ai_origin' ) ? pix_get_post_ai_origin( $post_id ) : null;
	$should_blur = function_exists( 'pix_should_blur_post' ) && pix_should_blur_post( $post_id );
	$tags        = get_the_tags( $post_id );
	$has_thumb   = has_post_thumbnail( $post_id );

	if ( ! $can_view && function_exists( 'pix_render_restricted_notice' ) ) {
		echo pix_render_restricted_notice( $rating['slug'], 'post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		continue;
	}
	?>
	<div class="pix-single-layout">
		<div class="pix-stage-column">
			<article id="post-<?php echo esc_attr( (string) $post_id ); ?>" <?php post_class( 'pix-stage-card' ); ?>>
				<?php if ( $has_thumb ) : ?>
					<div class="pix-stage-canvas">
						<?php
						$full_url  = (string) get_the_post_thumbnail_url( $post_id, 'full' );
						$stage_url = (string) get_the_post_thumbnail_url( $post_id, 'pix-stage' );
						$img_html  = sprintf(
							'<img class="pix-stage-img" src="%s" data-lightbox-src="%s" alt="%s" decoding="async" />',
							esc_url( $stage_url ?: $full_url ),
							esc_url( $full_url ?: $stage_url ),
							esc_attr( get_the_title( $post_id ) )
						);

						if ( $should_blur && function_exists( 'pix_wrap_blur_html' ) ) {
							echo pix_wrap_blur_html( $img_html, $post_id, 'stage' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						} else {
							echo $img_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						?>
					</div>
				<?php endif; ?>

				<div class="pix-stage-content">
					<h1 class="pix-stage-title"><?php the_title(); ?></h1>
					<div class="pix-entry-content">
						<?php the_content(); ?>
					</div>
				</div>
			</article>

			<?php
			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
			?>
		</div>

		<aside class="pix-sidebar-card" aria-label="<?php esc_attr_e( 'Artwork details', 'pix-gallery' ); ?>">
			<div class="pix-sidebar-badges">
				<?php
				$rating_link = get_term_link( $rating['slug'], 'age_rating' );
				$rating_href = is_wp_error( $rating_link ) ? home_url( '/' ) : (string) $rating_link;
				?>
				<a class="pix-badge pix-badge-rating pix-rating-<?php echo esc_attr( $rating['slug'] ); ?>" href="<?php echo esc_url( $rating_href ); ?>">
					<?php echo esc_html( $rating['name'] ); ?>
				</a>
				<?php if ( $origin ) : ?>
					<?php
					$origin_link = get_term_link( $origin['slug'], 'ai_origin' );
					$origin_href = is_wp_error( $origin_link ) ? home_url( '/' ) : (string) $origin_link;
					?>
					<a class="pix-badge pix-badge-origin pix-origin-<?php echo esc_attr( $origin['slug'] ); ?>" href="<?php echo esc_url( $origin_href ); ?>">
						<?php echo esc_html( $origin['name'] ); ?>
					</a>
				<?php endif; ?>
			</div>

			<div class="pix-author-row">
				<?php echo get_avatar( get_the_author_meta( 'ID' ), 40, '', get_the_author(), array( 'class' => 'pix-author-avatar' ) ); ?>
				<div>
					<div class="pix-author-name"><?php the_author(); ?></div>
					<time class="pix-author-date" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>">
						<?php echo esc_html( get_the_date() ); ?>
					</time>
				</div>
			</div>

			<?php
			$post_categories = array_values(
				array_filter(
					get_the_category( $post_id ),
					static function ( WP_Term $cat ): bool {
						return 'uncategorized' !== $cat->slug;
					}
				)
			);
			if ( ! empty( $post_categories ) ) :
				?>
				<div>
					<h2 class="pix-sidebar-label"><?php esc_html_e( 'Categories', 'pix-gallery' ); ?></h2>
					<div class="pix-tag-list">
						<?php foreach ( $post_categories as $cat ) : ?>
							<?php
							$cat_link = get_category_link( $cat );
							if ( is_wp_error( $cat_link ) ) {
								continue;
							}
							?>
							<a class="pix-chip" href="<?php echo esc_url( (string) $cat_link ); ?>"><?php echo esc_html( $cat->name ); ?></a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) : ?>
				<div>
					<h2 class="pix-sidebar-label"><?php esc_html_e( 'Tags', 'pix-gallery' ); ?></h2>
					<div class="pix-tag-list">
						<?php foreach ( $tags as $tag ) : ?>
							<a class="pix-tag-pill" href="<?php echo esc_url( get_tag_link( $tag ) ); ?>">#<?php echo esc_html( $tag->name ); ?></a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div>
				<h2 class="pix-sidebar-label"><?php esc_html_e( 'Viewing Preferences', 'pix-gallery' ); ?></h2>
				<a class="pix-chip" href="<?php echo esc_url( pix_theme_get_preferences_url() ); ?>">
					<?php esc_html_e( 'Manage rating & MA blur settings', 'pix-gallery' ); ?>
				</a>
			</div>

			<nav class="pix-post-nav" aria-label="<?php esc_attr_e( 'Adjacent artworks', 'pix-gallery' ); ?>">
				<span><?php previous_post_link( '%link', '&larr; ' . __( 'Previous', 'pix-gallery' ) ); ?></span>
				<span><?php next_post_link( '%link', __( 'Next', 'pix-gallery' ) . ' &rarr;' ); ?></span>
			</nav>
		</aside>
	</div>

	<?php
	$related_args = array(
		'post_type'               => 'post',
		'post_status'             => 'publish',
		'posts_per_page'          => 5,
		'post__not_in'            => array( $post_id ),
		'ignore_sticky_posts'     => true,
		'pix_apply_rating_filter' => true,
	);
	$related_query = new WP_Query( $related_args );
	if ( $related_query->have_posts() ) :
		?>
		<section aria-label="<?php esc_attr_e( 'More artworks', 'pix-gallery' ); ?>">
			<h2 class="pix-section-heading"><?php esc_html_e( 'More Artworks', 'pix-gallery' ); ?></h2>
			<div class="pix-grid">
				<?php
				while ( $related_query->have_posts() ) :
					$related_query->the_post();
					get_template_part( 'template-parts/artwork-card' );
				endwhile;
				wp_reset_postdata();
				?>
			</div>
		</section>
		<?php
	endif;
endwhile;

get_footer();
