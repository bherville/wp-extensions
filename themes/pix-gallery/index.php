<?php
/**
 * Main gallery index (also serves archives and search results).
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

get_header();

global $wp_query;

$pix_restricted = function_exists( 'pix_get_restricted_requested_rating' )
	? pix_get_restricted_requested_rating()
	: null;
$pix_filters    = function_exists( 'pix_theme_get_current_filter_state' )
	? pix_theme_get_current_filter_state()
	: array();
?>

<div class="pix-gallery-app" data-pix-gallery-app="1">
	<div class="pix-archive-header-slot" data-pix-archive-header>
		<?php echo pix_theme_render_archive_header_html( $pix_filters, (int) $wp_query->found_posts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>

	<?php get_template_part( 'template-parts/filter-bar' ); ?>

	<?php
	if ( function_exists( 'pix_theme_render_bulk_edit_ui' ) ) {
		pix_theme_render_bulk_edit_ui();
	}
	?>

	<div class="pix-gallery-results" data-pix-gallery-results aria-live="polite">
		<?php echo pix_theme_render_gallery_results_html( $wp_query, $pix_filters, $pix_restricted ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</div>

<?php get_footer(); ?>
