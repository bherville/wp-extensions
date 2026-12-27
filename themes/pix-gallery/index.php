<?php
/**
 * Main gallery index (also serves archives and search results).
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

get_header();

global $wp_query;

$pix_bundle = function_exists( 'pix_theme_get_current_page_gallery_bundle' )
	? pix_theme_get_current_page_gallery_bundle()
	: null;
?>

<div class="pix-gallery-app" data-pix-gallery-app="1">
	<div class="pix-archive-header-slot" data-pix-archive-header>
		<?php
		if ( is_array( $pix_bundle ) ) {
			echo $pix_bundle['archiveHeaderHtml']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			$pix_filters = function_exists( 'pix_theme_get_current_filter_state' ) ? pix_theme_get_current_filter_state() : array();
			echo pix_theme_render_archive_header_html( $pix_filters, (int) $wp_query->found_posts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
	</div>

	<?php get_template_part( 'template-parts/filter-bar' ); ?>

	<?php
	if ( function_exists( 'pix_theme_render_bulk_edit_ui' ) ) {
		pix_theme_render_bulk_edit_ui();
	}
	?>

	<div class="pix-gallery-results" data-pix-gallery-results aria-live="polite">
		<?php
		if ( is_array( $pix_bundle ) ) {
			echo $pix_bundle['gridHtml']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			$pix_restricted = function_exists( 'pix_get_restricted_requested_rating' ) ? pix_get_restricted_requested_rating() : null;
			$pix_filters    = function_exists( 'pix_theme_get_current_filter_state' ) ? pix_theme_get_current_filter_state() : array();
			echo pix_theme_render_gallery_results_html( $wp_query, $pix_filters, $pix_restricted ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
	</div>
</div>

<?php get_footer(); ?>
