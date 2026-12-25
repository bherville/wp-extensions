<?php
/**
 * Filter bar: AI Origin pills, Allowed Rating pills, Sort selector, and popular #tags ribbon.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

$pix_prefs   = pix_theme_get_prefs();
$pix_levels  = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
$pix_origins = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();

$pix_active_origin = isset( $_GET['origin'] ) ? sanitize_key( wp_unslash( $_GET['origin'] ) ) : '';
if ( '' === $pix_active_origin && is_tax( 'ai_origin' ) ) {
	$obj = get_queried_object();
	if ( $obj instanceof WP_Term ) {
		$pix_active_origin = sanitize_key( $obj->slug );
	}
} elseif ( '' === $pix_active_origin ) {
	$pix_active_origin = 'all';
}

$pix_active_rating = isset( $_GET['rating'] ) ? sanitize_key( wp_unslash( $_GET['rating'] ) ) : '';
if ( '' === $pix_active_rating && is_tax( 'age_rating' ) ) {
	$obj = get_queried_object();
	if ( $obj instanceof WP_Term ) {
		$pix_active_rating = sanitize_key( $obj->slug );
	}
}

$pix_active_sort = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'newest';
if ( ! in_array( $pix_active_sort, array( 'newest', 'oldest', 'title' ), true ) ) {
	$pix_active_sort = 'newest';
}

if ( is_search() ) {
	$pix_base_url = add_query_arg( 's', get_search_query(), home_url( '/' ) );
} elseif ( is_tag() || is_category() || is_tax( 'pix_series' ) ) {
	$term_link    = get_term_link( get_queried_object() );
	$pix_base_url = is_wp_error( $term_link ) ? home_url( '/' ) : (string) $term_link;
} else {
	$pix_base_url = home_url( '/' );
}

$pix_build_url = static function ( array $overrides ) use ( $pix_base_url, $pix_active_origin, $pix_active_rating, $pix_active_sort ): string {
	$params = array(
		'origin' => $pix_active_origin,
		'rating' => $pix_active_rating,
		'sort'   => $pix_active_sort,
	);
	foreach ( $overrides as $k => $v ) {
		$params[ $k ] = $v;
	}
	if ( empty( $params['origin'] ) || 'all' === $params['origin'] ) {
		unset( $params['origin'] );
	}
	if ( empty( $params['rating'] ) ) {
		unset( $params['rating'] );
	}
	if ( empty( $params['sort'] ) || 'newest' === $params['sort'] ) {
		unset( $params['sort'] );
	}

	return empty( $params ) ? $pix_base_url : add_query_arg( $params, $pix_base_url );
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

$pix_build_archive_url = static function ( string $base ) use ( $pix_active_origin, $pix_active_rating, $pix_active_sort ): string {
	$params = array();
	if ( 'all' !== $pix_active_origin && '' !== $pix_active_origin ) {
		$params['origin'] = $pix_active_origin;
	}
	if ( '' !== $pix_active_rating ) {
		$params['rating'] = $pix_active_rating;
	}
	if ( '' !== $pix_active_sort && 'newest' !== $pix_active_sort ) {
		$params['sort'] = $pix_active_sort;
	}

	return empty( $params ) ? $base : add_query_arg( $params, $base );
};
?>

<section class="pix-filter-bar" aria-label="<?php esc_attr_e( 'Artwork filters', 'pix-gallery' ); ?>">
	<div class="pix-filter-row">
		<?php if ( ! empty( $pix_origins ) ) : ?>
			<div class="pix-chip-group">
				<span class="pix-chip-group-label"><?php esc_html_e( 'Origin', 'pix-gallery' ); ?></span>
				<a class="pix-chip <?php echo ( 'all' === $pix_active_origin ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( $pix_build_url( array( 'origin' => 'all' ) ) ); ?>">
					<?php esc_html_e( 'All', 'pix-gallery' ); ?>
				</a>
				<?php foreach ( $pix_origins as $slug => $meta ) : ?>
					<a class="pix-chip <?php echo ( $pix_active_origin === $slug ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( $pix_build_url( array( 'origin' => $slug ) ) ); ?>">
						<?php echo esc_html( $meta['name'] ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $pix_levels ) && ! empty( $pix_prefs['allowed_ratings'] ) ) : ?>
			<div class="pix-chip-group">
				<span class="pix-chip-group-label"><?php esc_html_e( 'Rating', 'pix-gallery' ); ?></span>
				<a class="pix-chip <?php echo ( '' === $pix_active_rating ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( $pix_build_url( array( 'rating' => '' ) ) ); ?>">
					<?php esc_html_e( 'All Allowed', 'pix-gallery' ); ?>
				</a>
				<?php foreach ( $pix_prefs['allowed_ratings'] as $allowed_slug ) : ?>
					<?php if ( ! isset( $pix_levels[ $allowed_slug ] ) ) { continue; } ?>
					<a class="pix-chip <?php echo ( $pix_active_rating === $allowed_slug ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( $pix_build_url( array( 'rating' => $allowed_slug ) ) ); ?>">
						<?php echo esc_html( $pix_levels[ $allowed_slug ]['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<div class="pix-filter-utilities">
			<form class="pix-sort-wrap" method="get" action="<?php echo esc_url( $pix_base_url ); ?>">
				<?php if ( is_search() ) : ?>
					<input type="hidden" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" />
				<?php endif; ?>
				<?php if ( 'all' !== $pix_active_origin && '' !== $pix_active_origin ) : ?>
					<input type="hidden" name="origin" value="<?php echo esc_attr( $pix_active_origin ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $pix_active_rating ) : ?>
					<input type="hidden" name="rating" value="<?php echo esc_attr( $pix_active_rating ); ?>" />
				<?php endif; ?>
				<label for="pix-sort-select"><?php esc_html_e( 'Sort', 'pix-gallery' ); ?></label>
				<select id="pix-sort-select" class="pix-sort-select" name="sort" onchange="this.form.submit()">
					<option value="newest" <?php selected( $pix_active_sort, 'newest' ); ?>><?php esc_html_e( 'Newest', 'pix-gallery' ); ?></option>
					<option value="oldest" <?php selected( $pix_active_sort, 'oldest' ); ?>><?php esc_html_e( 'Oldest', 'pix-gallery' ); ?></option>
					<option value="title" <?php selected( $pix_active_sort, 'title' ); ?>><?php esc_html_e( 'Title A–Z', 'pix-gallery' ); ?></option>
				</select>
			</form>

			<?php if ( function_exists( 'pix_theme_should_enable_slideshow' ) && pix_theme_should_enable_slideshow() ) : ?>
				<button
					type="button"
					class="pix-slideshow-trigger"
					data-pix-slideshow-trigger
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
				<a class="pix-chip <?php echo ( ! is_category() ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( $pix_build_archive_url( home_url( '/' ) ) ); ?>">
					<?php esc_html_e( 'All', 'pix-gallery' ); ?>
				</a>
				<?php foreach ( $pix_categories as $cat ) : ?>
					<?php
					$cat_link = get_category_link( $cat );
					if ( is_wp_error( $cat_link ) ) {
						continue;
					}
					$is_cur_cat = is_category( $cat->term_id );
					?>
					<a class="pix-chip <?php echo $is_cur_cat ? 'is-active' : ''; ?>" href="<?php echo esc_url( $pix_build_archive_url( (string) $cat_link ) ); ?>">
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
					<?php
					$series_link = get_term_link( $series_term );
					if ( is_wp_error( $series_link ) ) {
						continue;
					}
					$is_cur_series = is_tax( 'pix_series', $series_term->term_id );
					?>
					<a class="pix-chip <?php echo $is_cur_series ? 'is-active' : ''; ?>" href="<?php echo esc_url( $pix_build_archive_url( (string) $series_link ) ); ?>">
						<?php echo esc_html( $series_term->name ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		</nav>
	<?php endif; ?>

	<?php if ( ! empty( $pix_popular_tags ) && ! is_wp_error( $pix_popular_tags ) ) : ?>
		<nav class="pix-tag-ribbon" aria-label="<?php esc_attr_e( 'Popular tags', 'pix-gallery' ); ?>">
			<?php foreach ( $pix_popular_tags as $tag ) : ?>
				<?php $is_cur_tag = is_tag( $tag->term_id ); ?>
				<a class="pix-tag-pill <?php echo $is_cur_tag ? 'is-active' : ''; ?>" href="<?php echo esc_url( get_tag_link( $tag ) ); ?>">
					#<?php echo esc_html( $tag->name ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
</section>
