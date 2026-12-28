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
			<?php
			$pix_footer_explore_url = function_exists( 'pix_theme_get_explore_url' ) ? pix_theme_get_explore_url() : '';
			if ( '' !== $pix_footer_explore_url ) :
				?>
				<a href="<?php echo esc_url( $pix_footer_explore_url ); ?>"><?php esc_html_e( 'Explore', 'pix-gallery' ); ?></a>
			<?php endif; ?>
			<?php if ( function_exists( 'pix_get_effective_prefs' ) ) : ?>
				<a href="<?php echo esc_url( pix_theme_get_preferences_url() ); ?>"><?php esc_html_e( 'Content Preferences', 'pix-gallery' ); ?></a>
			<?php endif; ?>
			<?php
			if ( function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() ) :
				$pix_footer_upload_url = pix_theme_get_upload_url();
				if ( '' !== $pix_footer_upload_url ) :
					?>
					<a href="<?php echo esc_url( $pix_footer_upload_url ); ?>"><?php esc_html_e( 'Upload Artwork', 'pix-gallery' ); ?></a>
					<?php
				endif;
			endif;
			if ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() ) :
				$pix_footer_review_url = pix_theme_get_review_url();
				if ( '' !== $pix_footer_review_url ) :
					?>
					<a href="<?php echo esc_url( $pix_footer_review_url ); ?>"><?php esc_html_e( 'Review Queue', 'pix-gallery' ); ?></a>
					<?php
				endif;
			endif;
			if ( function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles() ) :
				$pix_footer_roles_url = pix_theme_get_roles_url();
				if ( '' !== $pix_footer_roles_url ) :
					?>
					<a href="<?php echo esc_url( $pix_footer_roles_url ); ?>"><?php esc_html_e( 'Roles', 'pix-gallery' ); ?></a>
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

<?php $pix_lb_can_trash = function_exists( 'pix_theme_current_user_can_trash_artwork' ) && pix_theme_current_user_can_trash_artwork(); ?>
<div class="pix-lightbox" id="pix-lightbox" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Artwork viewer', 'pix-gallery' ); ?>" hidden>
	<div class="pix-lightbox-toolbar">
		<button type="button" class="pix-lightbox-action" data-pix-lightbox-zoom aria-pressed="false" title="<?php esc_attr_e( 'Toggle zoom (Z)', 'pix-gallery' ); ?>">
			<?php esc_html_e( 'Zoom 1×', 'pix-gallery' ); ?>
		</button>
		<a class="pix-lightbox-action" data-pix-lightbox-open href="#" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'Full Res', 'pix-gallery' ); ?>
		</a>
		<?php if ( $pix_lb_can_trash ) : ?>
			<button type="button" class="pix-lightbox-action pix-lightbox-action-danger" data-pix-lightbox-trash hidden title="<?php esc_attr_e( 'Move artwork to Trash', 'pix-gallery' ); ?>">
				<?php esc_html_e( 'Trash', 'pix-gallery' ); ?>
			</button>
		<?php endif; ?>
		<button type="button" class="pix-lightbox-close" data-pix-lightbox-close aria-label="<?php esc_attr_e( 'Close viewer', 'pix-gallery' ); ?>">&times;</button>
	</div>
	<button type="button" class="pix-lightbox-nav pix-lightbox-prev" data-pix-lightbox-prev aria-label="<?php esc_attr_e( 'Previous image', 'pix-gallery' ); ?>">&lsaquo;</button>
	<div class="pix-lightbox-stage" data-pix-lightbox-stage>
		<img class="pix-lightbox-img" id="pix-lightbox-img" src="" alt="" />
	</div>
	<button type="button" class="pix-lightbox-nav pix-lightbox-next" data-pix-lightbox-next aria-label="<?php esc_attr_e( 'Next image', 'pix-gallery' ); ?>">&rsaquo;</button>
	<div class="pix-lightbox-counter" id="pix-lightbox-counter"></div>
	<?php if ( $pix_lb_can_trash ) : ?>
		<div class="pix-ss-confirm" data-pix-lb-confirm role="alertdialog" aria-modal="true" aria-labelledby="pix-lb-confirm-title" hidden>
			<div class="pix-ss-confirm-card">
				<h3 id="pix-lb-confirm-title"><?php esc_html_e( 'Move artwork to Trash?', 'pix-gallery' ); ?></h3>
				<p class="pix-ss-confirm-desc" data-pix-lb-confirm-desc></p>
				<div class="pix-ss-confirm-actions">
					<button type="button" class="pix-ss-btn pix-ss-btn-text" data-pix-lb-confirm-cancel><?php esc_html_e( 'Cancel', 'pix-gallery' ); ?></button>
					<button type="button" class="pix-ss-btn pix-ss-btn-text pix-ss-btn-danger-solid" data-pix-lb-confirm-ok><?php esc_html_e( 'Move to Trash', 'pix-gallery' ); ?></button>
				</div>
			</div>
		</div>
	<?php endif; ?>
</div>

<?php
if ( function_exists( 'pix_theme_render_slideshow_modal' ) ) {
	pix_theme_render_slideshow_modal();
}
?>

<?php wp_footer(); ?>
</body>
</html>
