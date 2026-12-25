<?php
/**
 * Main gallery index (also serves archives and search results).
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

get_header();

$pix_restricted = function_exists( 'pix_get_restricted_requested_rating' )
	? pix_get_restricted_requested_rating()
	: null;

if ( is_search() ) : ?>
	<div class="pix-archive-header">
		<h1 class="pix-archive-title">
			<?php
			printf(
				/* translators: %s: Search query */
				esc_html__( 'Search: "%s"', 'pix-gallery' ),
				esc_html( get_search_query() )
			);
			?>
		</h1>
		<span class="pix-archive-count">
			<?php
			global $wp_query;
			printf(
				/* translators: %d: Result count */
				esc_html( _n( '%d artwork', '%d artworks', (int) $wp_query->found_posts, 'pix-gallery' ) ),
				(int) $wp_query->found_posts
			);
			?>
		</span>
	</div>
<?php elseif ( is_archive() ) : ?>
	<div class="pix-archive-header">
		<h1 class="pix-archive-title"><?php echo wp_kses_post( get_the_archive_title() ); ?></h1>
		<?php if ( get_the_archive_description() ) : ?>
			<div class="pix-archive-desc"><?php echo wp_kses_post( get_the_archive_description() ); ?></div>
		<?php endif; ?>
	</div>
<?php endif; ?>

<?php get_template_part( 'template-parts/filter-bar' ); ?>

<?php if ( null !== $pix_restricted && function_exists( 'pix_render_restricted_notice' ) ) : ?>
	<?php echo pix_render_restricted_notice( $pix_restricted, 'archive' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php elseif ( have_posts() ) : ?>
	<section class="pix-grid" aria-label="<?php esc_attr_e( 'Artwork gallery', 'pix-gallery' ); ?>">
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part( 'template-parts/artwork-card' );
		endwhile;
		?>
	</section>

	<nav class="pix-pagination" aria-label="<?php esc_attr_e( 'Gallery pagination', 'pix-gallery' ); ?>">
		<?php
		the_posts_pagination(
			array(
				'mid_size'  => 2,
				'prev_text' => '&lsaquo; ' . __( 'Prev', 'pix-gallery' ),
				'next_text' => __( 'Next', 'pix-gallery' ) . ' &rsaquo;',
			)
		);
		?>
	</nav>
<?php else : ?>
	<div class="pix-empty-state">
		<h2><?php esc_html_e( 'No artworks match this view', 'pix-gallery' ); ?></h2>
		<p><?php esc_html_e( 'Try clearing your filters or adjusting your content rating preferences.', 'pix-gallery' ); ?></p>
		<div class="pix-prefs-actions" style="justify-content:center;">
			<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View All Artworks', 'pix-gallery' ); ?></a>
			<a class="pix-btn pix-btn-secondary" href="<?php echo esc_url( pix_theme_get_preferences_url() ); ?>"><?php esc_html_e( 'Preferences', 'pix-gallery' ); ?></a>
		</div>
	</div>
<?php endif; ?>

<?php get_footer(); ?>
