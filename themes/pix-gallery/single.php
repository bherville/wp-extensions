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
	$can_trash   = function_exists( 'pix_theme_current_user_can_trash_artwork' ) && pix_theme_current_user_can_trash_artwork( $post_id );
	$trash_redir = home_url( '/' );
	if ( $can_trash ) {
		$next_post = get_next_post();
		$prev_post = get_previous_post();
		if ( $next_post instanceof WP_Post ) {
			$trash_redir = (string) get_permalink( $next_post );
		} elseif ( $prev_post instanceof WP_Post ) {
			$trash_redir = (string) get_permalink( $prev_post );
		}
	}

	if ( ! $can_view && function_exists( 'pix_render_restricted_notice' ) ) {
		echo pix_render_restricted_notice( $rating['slug'], 'post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		continue;
	}
	?>
	<div class="pix-single-layout">
		<div class="pix-stage-column">
			<article
				id="post-<?php echo esc_attr( (string) $post_id ); ?>"
				<?php post_class( 'pix-stage-card' ); ?>
				<?php if ( $can_trash ) : ?>
					data-pix-single-post-id="<?php echo esc_attr( (string) $post_id ); ?>"
					data-pix-single-title="<?php echo esc_attr( wp_strip_all_tags( get_the_title( $post_id ) ) ); ?>"
					data-pix-single-trash-redirect="<?php echo esc_url( $trash_redir ); ?>"
				<?php endif; ?>
			>
				<?php if ( $has_thumb ) : ?>
					<div class="pix-stage-canvas">
						<?php
						$full_url  = (string) get_the_post_thumbnail_url( $post_id, 'full' );
						$stage_url = (string) get_the_post_thumbnail_url( $post_id, 'pix-stage' );
						$img_html  = sprintf(
							'<img class="pix-stage-img" src="%s" data-lightbox-src="%s" alt="%s" decoding="async" fetchpriority="high" />',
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

					<?php
					$gen_meta = function_exists( 'pix_get_generation_meta' ) ? pix_get_generation_meta( $post_id ) : null;
					if ( null !== $gen_meta ) :
						?>
						<details class="pix-gen-details"<?php echo '' !== $gen_meta['prompt'] ? ' open' : ''; ?>>
							<summary class="pix-gen-summary">
								<span class="pix-gen-summary-title"><?php esc_html_e( 'Generation Details', 'pix-gallery' ); ?></span>
								<span class="pix-gen-summary-badges">
									<?php if ( '' !== $gen_meta['generator'] ) : ?>
										<span class="pix-gen-badge"><?php echo esc_html( $gen_meta['generator'] ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $gen_meta['model'] ) : ?>
										<span class="pix-gen-badge is-model"><?php echo esc_html( $gen_meta['model'] ); ?></span>
									<?php endif; ?>
								</span>
							</summary>
							<div class="pix-gen-body">
								<?php if ( '' !== $gen_meta['prompt'] ) : ?>
									<div class="pix-gen-block">
										<div class="pix-gen-block-head">
											<span class="pix-gen-label"><?php esc_html_e( 'Positive Prompt', 'pix-gallery' ); ?></span>
											<button type="button" class="pix-copy-prompt-btn" data-copy-target="pix-gen-prompt-<?php echo esc_attr( (string) $post_id ); ?>">
												<?php esc_html_e( 'Copy Prompt', 'pix-gallery' ); ?>
											</button>
										</div>
										<pre class="pix-gen-code" id="pix-gen-prompt-<?php echo esc_attr( (string) $post_id ); ?>"><?php echo esc_html( $gen_meta['prompt'] ); ?></pre>
									</div>
								<?php endif; ?>

								<?php if ( '' !== $gen_meta['negative_prompt'] ) : ?>
									<div class="pix-gen-block">
										<div class="pix-gen-block-head">
											<span class="pix-gen-label"><?php esc_html_e( 'Negative Prompt', 'pix-gallery' ); ?></span>
											<button type="button" class="pix-copy-prompt-btn" data-copy-target="pix-gen-neg-<?php echo esc_attr( (string) $post_id ); ?>">
												<?php esc_html_e( 'Copy', 'pix-gallery' ); ?>
											</button>
										</div>
										<pre class="pix-gen-code" id="pix-gen-neg-<?php echo esc_attr( (string) $post_id ); ?>"><?php echo esc_html( $gen_meta['negative_prompt'] ); ?></pre>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $gen_meta['param_chips'] ) ) : ?>
									<div class="pix-gen-params">
										<?php foreach ( $gen_meta['param_chips'] as $chip ) : ?>
											<span class="pix-gen-param-chip">
												<strong><?php echo esc_html( $chip['label'] ); ?>:</strong>
												<?php echo esc_html( $chip['value'] ); ?>
											</span>
										<?php endforeach; ?>
									</div>
								<?php elseif ( '' !== $gen_meta['params'] ) : ?>
									<div class="pix-gen-params">
										<span class="pix-gen-param-chip"><?php echo esc_html( $gen_meta['params'] ); ?></span>
									</div>
								<?php endif; ?>
							</div>
						</details>
					<?php endif; ?>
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
			if ( function_exists( 'pix_render_bookmark_button' ) ) {
				echo pix_render_bookmark_button( $post_id, 'stage' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			$can_quick_edit = function_exists( 'pix_theme_current_user_can_quick_edit' ) && pix_theme_current_user_can_quick_edit( $post_id );
			if ( $can_quick_edit || $can_trash ) :
				?>
				<div class="pix-stage-mod-actions">
					<?php if ( $can_quick_edit ) : ?>
						<button type="button" class="pix-edit-stage-btn" data-pix-quick-edit>
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M12 20h9"></path>
								<path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"></path>
							</svg>
							<span><?php esc_html_e( 'Edit Artwork', 'pix-gallery' ); ?></span>
						</button>
					<?php endif; ?>
					<?php if ( $can_trash ) : ?>
						<button
							type="button"
							class="pix-trash-stage-btn"
							data-pix-single-trash
							data-post-id="<?php echo esc_attr( (string) $post_id ); ?>"
							data-post-title="<?php echo esc_attr( wp_strip_all_tags( get_the_title( $post_id ) ) ); ?>"
							data-redirect-url="<?php echo esc_url( $trash_redir ); ?>"
						>
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<polyline points="3 6 5 6 21 6"></polyline>
								<path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
								<path d="M10 11v6"></path>
								<path d="M14 11v6"></path>
								<path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
							</svg>
							<span><?php esc_html_e( 'Move to Trash', 'pix-gallery' ); ?></span>
						</button>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php
			$pix_dims = pix_theme_get_artwork_dimensions( $post_id );
			if ( null !== $pix_dims ) :
				$pix_full_link = (string) get_the_post_thumbnail_url( $post_id, 'full' );
				?>
				<div class="pix-image-info-row">
					<span class="pix-image-dims">
						<?php echo esc_html( $pix_dims['width'] . ' × ' . $pix_dims['height'] ); ?>
						<span class="pix-image-ratio"><?php echo esc_html( $pix_dims['ratio'] ); ?></span>
					</span>
					<?php if ( '' !== $pix_full_link ) : ?>
						<a class="pix-image-full-link" href="<?php echo esc_url( $pix_full_link ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Full Res', 'pix-gallery' ); ?> &nearr;
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php
			$pix_series = function_exists( 'pix_get_post_series_context' ) ? pix_get_post_series_context( $post_id ) : null;
			if ( null !== $pix_series ) :
				?>
				<div class="pix-series-box">
					<div class="pix-series-head">
						<span class="pix-sidebar-label" style="margin:0;">
							<?php
							printf(
								/* translators: 1: Position in series, 2: Total artworks in series */
								esc_html__( 'Series · Part %1$d of %2$d', 'pix-gallery' ),
								(int) $pix_series['position'],
								(int) $pix_series['total']
							);
							?>
						</span>
					</div>
					<a class="pix-series-name" href="<?php echo esc_url( $pix_series['url'] ); ?>">
						<?php echo esc_html( $pix_series['name'] ); ?>
					</a>
					<?php if ( $pix_series['prev_id'] > 0 || $pix_series['next_id'] > 0 ) : ?>
						<div class="pix-series-nav">
							<span>
								<?php if ( $pix_series['prev_id'] > 0 ) : ?>
									<a href="<?php echo esc_url( (string) get_permalink( $pix_series['prev_id'] ) ); ?>">&larr; <?php esc_html_e( 'Prev in Series', 'pix-gallery' ); ?></a>
								<?php endif; ?>
							</span>
							<span>
								<?php if ( $pix_series['next_id'] > 0 ) : ?>
									<a href="<?php echo esc_url( (string) get_permalink( $pix_series['next_id'] ) ); ?>"><?php esc_html_e( 'Next in Series', 'pix-gallery' ); ?> &rarr;</a>
								<?php endif; ?>
							</span>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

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

			<?php if ( function_exists( 'pix_get_effective_prefs' ) ) : ?>
				<div>
					<h2 class="pix-sidebar-label"><?php esc_html_e( 'Viewing Preferences', 'pix-gallery' ); ?></h2>
					<a class="pix-chip" href="<?php echo esc_url( pix_theme_get_preferences_url() ); ?>">
						<?php esc_html_e( 'Manage rating & MA blur settings', 'pix-gallery' ); ?>
					</a>
				</div>
			<?php endif; ?>

			<nav class="pix-post-nav" aria-label="<?php esc_attr_e( 'Adjacent artworks', 'pix-gallery' ); ?>">
				<span><?php previous_post_link( '%link', '&larr; ' . __( 'Previous', 'pix-gallery' ) ); ?></span>
				<span><?php next_post_link( '%link', __( 'Next', 'pix-gallery' ) . ' &rarr;' ); ?></span>
			</nav>
			<div class="pix-kbd-hints">
				<?php esc_html_e( '←/→ navigate · B bookmark · Click image to zoom', 'pix-gallery' ); ?>
			</div>
		</aside>
	</div>

	<?php
	$related_query = pix_theme_get_related_artworks_query( $post_id, 5 );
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
