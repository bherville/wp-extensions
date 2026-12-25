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
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'pix-page-card' ); ?>>
		<h1 class="pix-page-title"><?php the_title(); ?></h1>
		<div class="pix-page-content">
			<?php the_content(); ?>
		</div>
	</article>
	<?php
endwhile;

get_footer();
