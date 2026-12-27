<?php
/**
 * Standard page template (hosts [pix_content_preferences] cleanly).
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	if ( ( function_exists( 'pix_is_review_queue_page' ) && pix_is_review_queue_page() )
		|| ( function_exists( 'pix_is_role_manager_page' ) && pix_is_role_manager_page() ) ) :
		?>
		<div class="pix-review-page-wrap">
			<?php the_content(); ?>
		</div>
		<?php
	else :
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'pix-page-card' ); ?>>
			<h1 class="pix-page-title"><?php the_title(); ?></h1>
			<div class="pix-page-content">
				<?php the_content(); ?>
			</div>
		</article>
		<?php
	endif;
endwhile;

get_footer();
