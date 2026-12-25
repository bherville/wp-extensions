<?php
/**
 * 404 Not Found template.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="pix-empty-state">
	<h1><?php esc_html_e( '404 — Page Not Found', 'pix-gallery' ); ?></h1>
	<p><?php esc_html_e( 'The artwork or page you are looking for does not exist or may have been moved.', 'pix-gallery' ); ?></p>
	<div class="pix-prefs-actions" style="justify-content:center;">
		<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to Gallery', 'pix-gallery' ); ?></a>
	</div>
</div>
<?php
get_footer();
