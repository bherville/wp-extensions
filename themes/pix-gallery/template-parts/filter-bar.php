<?php
/**
 * Filter bar: AI Origin pills, Allowed Rating pills, Sort selector, Category/Series rows, #tags ribbon, and active filter status.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

global $wp_query;

$pix_prefs   = pix_theme_get_prefs();
$pix_levels  = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
$pix_origins = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();
$pix_state   = function_exists( 'pix_theme_get_current_filter_state' )
	? pix_theme_get_current_filter_state()
	: array(
		'origin'   => '',
		'rating'   => '',
		'sort'     => 'newest',
		'category' => '',
		'tag'      => '',
		'series'   => '',
		's'        => '',
		'author'   => 0,
		'year'     => 0,
		'monthnum' => 0,
		'day'      => 0,
		'paged'    => 1,
	);

$pix_active_origin = ( '' !== $pix_state['origin'] ) ? $pix_state['origin'] : 'all';
$pix_active_rating = (string) $pix_state['rating'];
$pix_active_sort   = (string) $pix_state['sort'];
$pix_active_cat    = (string) $pix_state['category'];
$pix_active_series = (string) $pix_state['series'];
$pix_active_tag    = (string) $pix_state['tag'];
$pix_restricted    = function_exists( 'pix_get_restricted_requested_rating' )
	? pix_get_restricted_requested_rating()
	: null;
$pix_found_posts   = ( $wp_query instanceof WP_Query ) ? (int) $wp_query->found_posts : 0;
$pix_can_slideshow = function_exists( 'pix_theme_is_gallery_listing_view' ) && pix_theme_is_gallery_listing_view();
$pix_hide_ss_btn   = ( $pix_found_posts <= 0 || null !== $pix_restricted );

$pix_build_url = static function ( array $overrides ) use ( $pix_state ): string {
	$merged          = array_merge( $pix_state, $overrides );
	$merged['paged'] = 1;
	if ( function_exists( 'pix_theme_build_gallery_url' ) ) {
		return pix_theme_build_gallery_url( $merged, 1 );
	}
	return home_url( '/' );
};

$pix_popular_tags = get_tags(
	array(
		'orderby'    => 'count',
		'order'      => 'DESC',
		'number'     => 24,
		'hide_empty' => true,
	)
);

$pix_categories = array_values(
	array_filter(
		get_categories(
			array(
				'orderby'    => 'name',
				'order'      => 'ASC',
				'hide_empty' => false,
			)
		),
		static function ( WP_Term $cat ): bool {
			return 'uncategorized' !== $cat->slug;
		}
	)
);
?>

<section class="pix-filter-bar" data-pix-filter-bar aria-label="<?php esc_attr_e( 'Artwork filters', 'pix-gallery' ); ?>">
	<div class="pix-filter-progress" data-pix-filter-progress aria-hidden="true"></div>

	<div class="pix-filter-row">
		<?php if ( ! empty( $pix_origins ) ) : ?>
			<div class="pix-chip-group">
				<span class="pix-chip-group-label"><?php esc_html_e( 'Origin', 'pix-gallery' ); ?></span>
				<a
					class="pix-chip <?php echo ( 'all' === $pix_active_origin ) ? 'is-active' : ''; ?>"
					href="<?php echo esc_url( $pix_build_url( array( 'origin' => 'all' ) ) ); ?>"
					data-filter-type="origin"
					data-filter-value="all"
					data-filter-label="<?php esc_attr_e( 'All', 'pix-gallery' ); ?>"
					aria-pressed="<?php echo ( 'all' === $pix_active_origin ) ? 'true' : 'false'; ?>"
				>
					<?php esc_html_e( 'All', 'pix-gallery' ); ?>
				</a>
				<?php foreach ( $pix_origins as $slug => $meta ) : ?>
					<a
						class="pix-chip <?php echo ( $pix_active_origin === $slug ) ? 'is-active' : ''; ?>"
						href="<?php echo esc_url( $pix_build_url( array( 'origin' => $slug ) ) ); ?>"
						data-filter-type="origin"
						data-filter-value="<?php echo esc_attr( $slug ); ?>"
						data-filter-label="<?php echo esc_attr( $meta['name'] ); ?>"
						aria-pressed="<?php echo ( $pix_active_origin === $slug ) ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $meta['name'] ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $pix_levels ) && ! empty( $pix_prefs['allowed_ratings'] ) ) : ?>
			<div class="pix-chip-group">
				<span class="pix-chip-group-label"><?php esc_html_e( 'Rating', 'pix-gallery' ); ?></span>
				<a
					class="pix-chip <?php echo ( '' === $pix_active_rating ) ? 'is-active' : ''; ?>"
					href="<?php echo esc_url( $pix_build_url( array( 'rating' => '' ) ) ); ?>"
					data-filter-type="rating"
					data-filter-value=""
					data-filter-label="<?php esc_attr_e( 'All Allowed', 'pix-gallery' ); ?>"
					aria-pressed="<?php echo ( '' === $pix_active_rating ) ? 'true' : 'false'; ?>"
				>
					<?php esc_html_e( 'All Allowed', 'pix-gallery' ); ?>
				</a>
				<?php foreach ( $pix_prefs['allowed_ratings'] as $allowed_slug ) : ?>
					<?php if ( ! isset( $pix_levels[ $allowed_slug ] ) ) { continue; } ?>
					<a
						class="pix-chip <?php echo ( $pix_active_rating === $allowed_slug ) ? 'is-active' : ''; ?>"
						href="<?php echo esc_url( $pix_build_url( array( 'rating' => $allowed_slug ) ) ); ?>"
						data-filter-type="rating"
						data-filter-value="<?php echo esc_attr( $allowed_slug ); ?>"
						data-filter-label="<?php echo esc_attr( $pix_levels[ $allowed_slug ]['label'] ); ?>"
						aria-pressed="<?php echo ( $pix_active_rating === $allowed_slug ) ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $pix_levels[ $allowed_slug ]['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<div class="pix-filter-utilities">
			<form class="pix-sort-wrap" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php if ( '' !== $pix_state['s'] ) : ?>
					<input type="hidden" name="s" value="<?php echo esc_attr( (string) $pix_state['s'] ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $pix_active_cat ) : ?>
					<input type="hidden" name="category_name" value="<?php echo esc_attr( $pix_active_cat ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $pix_active_series ) : ?>
					<input type="hidden" name="pix_series" value="<?php echo esc_attr( $pix_active_series ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $pix_active_tag ) : ?>
					<input type="hidden" name="tag" value="<?php echo esc_attr( $pix_active_tag ); ?>" />
				<?php endif; ?>
				<?php if ( 'all' !== $pix_active_origin && '' !== $pix_active_origin ) : ?>
					<input type="hidden" name="origin" value="<?php echo esc_attr( $pix_active_origin ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $pix_active_rating ) : ?>
					<input type="hidden" name="rating" value="<?php echo esc_attr( $pix_active_rating ); ?>" />
				<?php endif; ?>
				<label for="pix-sort-select"><?php esc_html_e( 'Sort', 'pix-gallery' ); ?></label>
				<select id="pix-sort-select" class="pix-sort-select" name="sort" data-pix-sort-select onchange="this.form.submit()">
					<option value="newest" <?php selected( $pix_active_sort, 'newest' ); ?>><?php esc_html_e( 'Newest', 'pix-gallery' ); ?></option>
					<option value="oldest" <?php selected( $pix_active_sort, 'oldest' ); ?>><?php esc_html_e( 'Oldest', 'pix-gallery' ); ?></option>
					<option value="title" <?php selected( $pix_active_sort, 'title' ); ?>><?php esc_html_e( 'Title A–Z', 'pix-gallery' ); ?></option>
				</select>
			</form>

			<?php if ( $pix_can_slideshow ) : ?>
				<button
					type="button"
					class="pix-slideshow-trigger"
					data-pix-slideshow-trigger
					<?php echo $pix_hide_ss_btn ? 'hidden' : ''; ?>
					title="<?php esc_attr_e( 'Start fullscreen slideshow of filtered artworks', 'pix-gallery' ); ?>"
				>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
						<path d="M8 5v14l11-7z"></path>
					</svg>
					<span><?php esc_html_e( 'Slideshow', 'pix-gallery' ); ?></span>
				</button>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( ! empty( $pix_categories ) ) : ?>
		<nav class="pix-filter-row" aria-label="<?php esc_attr_e( 'Categories', 'pix-gallery' ); ?>">
			<div class="pix-chip-group">
				<span class="pix-chip-group-label"><?php esc_html_e( 'Category', 'pix-gallery' ); ?></span>
				<a
					class="pix-chip <?php echo ( '' === $pix_active_cat ) ? 'is-active' : ''; ?>"
					href="<?php echo esc_url( $pix_build_url( array( 'category' => '' ) ) ); ?>"
					data-filter-type="category"
					data-filter-value=""
					data-filter-label="<?php esc_attr_e( 'All', 'pix-gallery' ); ?>"
					aria-pressed="<?php echo ( '' === $pix_active_cat ) ? 'true' : 'false'; ?>"
				>
					<?php esc_html_e( 'All', 'pix-gallery' ); ?>
				</a>
				<?php foreach ( $pix_categories as $cat ) : ?>
					<?php $is_cur_cat = ( $pix_active_cat === $cat->slug ); ?>
					<a
						class="pix-chip <?php echo $is_cur_cat ? 'is-active' : ''; ?>"
						href="<?php echo esc_url( $pix_build_url( array( 'category' => $cat->slug ) ) ); ?>"
						data-filter-type="category"
						data-filter-value="<?php echo esc_attr( $cat->slug ); ?>"
						data-filter-label="<?php echo esc_attr( $cat->name ); ?>"
						aria-pressed="<?php echo $is_cur_cat ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $cat->name ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		</nav>
	<?php endif; ?>

	<?php
	$pix_series_terms = taxonomy_exists( 'pix_series' )
		? get_terms(
			array(
				'taxonomy'   => 'pix_series',
				'orderby'    => 'name',
				'order'      => 'ASC',
				'hide_empty' => true,
			)
		)
		: array();
	if ( ! empty( $pix_series_terms ) && ! is_wp_error( $pix_series_terms ) ) :
		?>
		<nav class="pix-filter-row" aria-label="<?php esc_attr_e( 'Series', 'pix-gallery' ); ?>">
			<div class="pix-chip-group">
				<span class="pix-chip-group-label"><?php esc_html_e( 'Series', 'pix-gallery' ); ?></span>
				<?php foreach ( $pix_series_terms as $series_term ) : ?>
					<?php $is_cur_series = ( $pix_active_series === $series_term->slug ); ?>
					<a
						class="pix-chip <?php echo $is_cur_series ? 'is-active' : ''; ?>"
						href="<?php echo esc_url( $pix_build_url( array( 'series' => $series_term->slug ) ) ); ?>"
						data-filter-type="series"
						data-filter-value="<?php echo esc_attr( $series_term->slug ); ?>"
						data-filter-label="<?php echo esc_attr( $series_term->name ); ?>"
						aria-pressed="<?php echo $is_cur_series ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $series_term->name ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		</nav>
	<?php endif; ?>

	<?php if ( ! empty( $pix_popular_tags ) && ! is_wp_error( $pix_popular_tags ) ) : ?>
		<nav class="pix-tag-ribbon" aria-label="<?php esc_attr_e( 'Popular tags', 'pix-gallery' ); ?>">
			<?php foreach ( $pix_popular_tags as $tag ) : ?>
				<?php $is_cur_tag = ( $pix_active_tag === $tag->slug ); ?>
				<a
					class="pix-tag-pill <?php echo $is_cur_tag ? 'is-active' : ''; ?>"
					href="<?php echo esc_url( $pix_build_url( array( 'tag' => $tag->slug ) ) ); ?>"
					data-filter-type="tag"
					data-filter-value="<?php echo esc_attr( $tag->slug ); ?>"
					data-filter-label="<?php echo esc_attr( $tag->name ); ?>"
					aria-pressed="<?php echo $is_cur_tag ? 'true' : 'false'; ?>"
				>
					#<?php echo esc_html( $tag->name ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<div class="pix-filter-status" data-pix-filter-status>
		<span class="pix-result-count" data-pix-result-count>
			<?php
			printf(
				/* translators: %d: Result count */
				esc_html( _n( '%d artwork', '%d artworks', $pix_found_posts, 'pix-gallery' ) ),
				$pix_found_posts
			);
			?>
		</span>
		<div class="pix-active-pills" data-pix-active-pills></div>
		<button type="button" class="pix-clear-filters-btn" data-pix-clear-filters hidden>
			<?php esc_html_e( 'Clear all', 'pix-gallery' ); ?>
		</button>
	</div>
</section>
