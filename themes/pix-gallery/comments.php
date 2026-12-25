<?php
/**
 * Comments template.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

if ( post_password_required() ) {
	return;
}
?>
<section id="comments" class="pix-comments-card">
	<?php if ( have_comments() ) : ?>
		<h2 class="pix-comments-title">
			<?php
			$comment_count = (int) get_comments_number();
			printf(
				/* translators: %d: Number of comments */
				esc_html( _n( '%d Comment', '%d Comments', $comment_count, 'pix-gallery' ) ),
				$comment_count
			);
			?>
		</h2>

		<ol class="pix-comment-list">
			<?php
			wp_list_comments(
				array(
					'style'      => 'ol',
					'short_ping' => true,
					'callback'   => 'pix_theme_comment_callback',
				)
			);
			?>
		</ol>

		<?php the_comments_navigation(); ?>
	<?php endif; ?>

	<?php if ( ! comments_open() && get_comments_number() && post_type_supports( get_post_type(), 'comments' ) ) : ?>
		<p class="pix-archive-desc"><?php esc_html_e( 'Comments are closed.', 'pix-gallery' ); ?></p>
	<?php endif; ?>

	<?php comment_form(); ?>
</section>
