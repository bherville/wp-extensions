<?php
/**
 * Theme footer with clean links and full-screen lightbox modal.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;
?>
	</div><!-- .pix-container -->
</main>

<footer class="pix-footer">
	<div class="pix-container pix-footer-inner">
		<div>
			<strong><?php bloginfo( 'name' ); ?></strong>
			<?php if ( get_bloginfo( 'description' ) ) : ?>
				&middot; <?php bloginfo( 'description' ); ?>
			<?php endif; ?>
		</div>
		<nav class="pix-footer-links" aria-label="<?php esc_attr_e( 'Footer links', 'pix-gallery' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Gallery', 'pix-gallery' ); ?></a>
			<?php if ( function_exists( 'pix_get_effective_prefs' ) ) : ?>
				<a href="<?php echo esc_url( pix_theme_get_preferences_url() ); ?>"><?php esc_html_e( 'Content Preferences', 'pix-gallery' ); ?></a>
			<?php endif; ?>
			<?php
			if ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() ) :
				$pix_footer_review_url = pix_theme_get_review_url();
				if ( '' !== $pix_footer_review_url ) :
					?>
					<a href="<?php echo esc_url( $pix_footer_review_url ); ?>"><?php esc_html_e( 'Review Queue', 'pix-gallery' ); ?></a>
					<?php
				endif;
			endif;
			$pix_footer_bookmarks_url = pix_theme_get_bookmarks_url();
			if ( '' !== $pix_footer_bookmarks_url ) :
				?>
				<a href="<?php echo esc_url( $pix_footer_bookmarks_url ); ?>"><?php esc_html_e( 'Bookmarks', 'pix-gallery' ); ?></a>
			<?php endif; ?>
			<?php
			$pix_privacy_url = get_privacy_policy_url();
			if ( $pix_privacy_url ) :
				?>
				<a href="<?php echo esc_url( $pix_privacy_url ); ?>"><?php esc_html_e( 'Privacy Policy', 'pix-gallery' ); ?></a>
			<?php endif; ?>
			<?php if ( is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( get_edit_profile_url( get_current_user_id() ) ); ?>"><?php esc_html_e( 'Profile', 'pix-gallery' ); ?></a>
				<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign Out', 'pix-gallery' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( wp_login_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign In', 'pix-gallery' ); ?></a>
			<?php endif; ?>
		</nav>
	</div>
</footer>

<div class="pix-lightbox" id="pix-lightbox" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Artwork viewer', 'pix-gallery' ); ?>" hidden>
	<div class="pix-lightbox-toolbar">
		<button type="button" class="pix-lightbox-action" data-pix-lightbox-zoom aria-pressed="false" title="<?php esc_attr_e( 'Toggle zoom (Z)', 'pix-gallery' ); ?>">
			<?php esc_html_e( 'Zoom 1×', 'pix-gallery' ); ?>
		</button>
		<a class="pix-lightbox-action" data-pix-lightbox-open href="#" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'Full Res', 'pix-gallery' ); ?>
		</a>
		<button type="button" class="pix-lightbox-close" data-pix-lightbox-close aria-label="<?php esc_attr_e( 'Close viewer', 'pix-gallery' ); ?>">&times;</button>
	</div>
	<button type="button" class="pix-lightbox-nav pix-lightbox-prev" data-pix-lightbox-prev aria-label="<?php esc_attr_e( 'Previous image', 'pix-gallery' ); ?>">&lsaquo;</button>
	<div class="pix-lightbox-stage" data-pix-lightbox-stage>
		<img class="pix-lightbox-img" id="pix-lightbox-img" src="" alt="" />
	</div>
	<button type="button" class="pix-lightbox-nav pix-lightbox-next" data-pix-lightbox-next aria-label="<?php esc_attr_e( 'Next image', 'pix-gallery' ); ?>">&rsaquo;</button>
	<div class="pix-lightbox-counter" id="pix-lightbox-counter"></div>
</div>

<?php
if ( function_exists( 'pix_theme_render_slideshow_modal' ) ) {
	pix_theme_render_slideshow_modal();
}
?>

<?php wp_footer(); ?>
</body>
</html>
