<?php
/**
 * Filter bar: multi-select AI Origin, Rating, Category, Series, and Tag chips with Sort, Slideshow, and active filter status.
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
		'origin'   => array(),
		'rating'   => array(),
		'sort'     => 'newest',
		'category' => array(),
		'tag'      => array(),
		'series'   => array(),
		's'        => '',
		'author'   => 0,
		'year'     => 0,
		'monthnum' => 0,
		'day'      => 0,
		'paged'    => 1,
	);

$pix_active_origins = is_array( $pix_state['origin'] ) ? $pix_state['origin'] : array();
$pix_active_ratings = is_array( $pix_state['rating'] ) ? $pix_state['rating'] : array();
$pix_active_sort    = (string) $pix_state['sort'];
$pix_active_cats    = is_array( $pix_state['category'] ) ? $pix_state['category'] : array();
$pix_active_series  = is_array( $pix_state['series'] ) ? $pix_state['series'] : array();
$pix_active_tags    = is_array( $pix_state['tag'] ) ? $pix_state['tag'] : array();

$pix_origin_all_active = empty( $pix_active_origins ) || ( 1 === count( $pix_active_origins ) && 'all' === $pix_active_origins[0] );

$pix_restricted    = function_exists( 'pix_get_restricted_requested_rating' )
	? pix_get_restricted_requested_rating()
	: null;
$pix_found_posts   = ( $wp_query instanceof WP_Query ) ? (int) $wp_query->found_posts : 0;
$pix_can_slideshow = function_exists( 'pix_theme_should_enable_slideshow' )
	? pix_theme_should_enable_slideshow()
	: ( function_exists( 'pix_theme_is_gallery_listing_view' ) && pix_theme_is_gallery_listing_view() );
$pix_hide_ss_btn   = ( $pix_found_posts <= 0 || null !== $pix_restricted );

$pix_build_url = static function ( array $overrides ) use ( $pix_state ): string {
	$merged          = array_merge( $pix_state, $overrides );
	$merged['paged'] = 1;
	if ( function_exists( 'pix_theme_build_gallery_url' ) ) {
		return pix_theme_build_gallery_url( $merged, 1 );
	}
	return home_url( '/' );
};

$pix_toggle_url = static function ( string $group, string $slug ) use ( $pix_state, $pix_build_url ): string {
	$current = isset( $pix_state[ $group ] ) && is_array( $pix_state[ $group ] ) ? $pix_state[ $group ] : array();
	$current = array_values(
		array_filter(
			$current,
			static function ( string $item ) use ( $group ): bool {
				return ! ( 'origin' === $group && 'all' === $item );
			}
		)
	);
	$idx = array_search( $slug, $current, true );
	if ( false !== $idx ) {
		unset( $current[ $idx ] );
		$current = array_values( $current );
	} else {
		$current[] = $slug;
	}
	return $pix_build_url( array( $group => $current ) );
};

$pix_cached_terms = function_exists( 'pix_theme_get_cached_filter_bar_terms' )
	? pix_theme_get_cached_filter_bar_terms()
	: array(
		'categories' => array(),
		'series'     => array(),
		'tags'       => array(),
	);
$pix_popular_tags = $pix_cached_terms['tags'];
$pix_categories   = $pix_cached_terms['categories'];
$pix_series_terms = $pix_cached_terms['series'];

$pix_active_origins_non_all = array_values(
	array_filter(
		$pix_active_origins,
		static function ( string $item ): bool {
			return 'all' !== $item;
		}
	)
);
$pix_origin_form_val = implode( ',', $pix_active_origins_non_all );
$pix_panel_active_count = count( $pix_active_origins_non_all )
	+ count( $pix_active_ratings )
	+ count( $pix_active_cats )
	+ count( $pix_active_series )
	+ count( $pix_active_tags );
$pix_has_initial_active = $pix_panel_active_count > 0
	|| '' !== (string) $pix_state['s']
	|| (int) $pix_state['author'] > 0
	|| (int) $pix_state['year'] > 0
	|| 'newest' !== $pix_active_sort;
$pix_has_panel_filters = ! empty( $pix_origins )
	|| ( ! empty( $pix_levels ) && ! empty( $pix_prefs['allowed_ratings'] ) )
	|| ! empty( $pix_categories )
	|| ! empty( $pix_series_terms )
	|| ! empty( $pix_popular_tags );
?>

<section class="pix-filter-bar" data-pix-filter-bar aria-label="<?php esc_attr_e( 'Artwork filters', 'pix-gallery' ); ?>">
	<div class="pix-filter-progress" data-pix-filter-progress aria-hidden="true"></div>

	<div class="pix-filter-toolbar">
		<div class="pix-filter-toolbar-left">
			<?php if ( $pix_has_panel_filters ) : ?>
				<button
					type="button"
					class="pix-filters-toggle<?php echo $pix_panel_active_count > 0 ? ' has-active' : ''; ?>"
					data-pix-filters-toggle
					aria-expanded="false"
					aria-controls="pix-filters-panel"
				>
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<line x1="4" y1="6" x2="20" y2="6"></line>
						<line x1="7" y1="12" x2="17" y2="12"></line>
						<line x1="10" y1="18" x2="14" y2="18"></line>
					</svg>
					<span><?php esc_html_e( 'Filters', 'pix-gallery' ); ?></span>
					<span class="pix-filters-count" data-pix-filter-count<?php echo 0 === $pix_panel_active_count ? ' hidden' : ''; ?>><?php echo esc_html( (string) $pix_panel_active_count ); ?></span>
					<svg class="pix-filters-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="6 9 12 15 18 9"></polyline>
					</svg>
				</button>
			<?php endif; ?>

			<span class="pix-result-count" data-pix-result-count>
				<?php
				printf(
					/* translators: %d: Result count */
					esc_html( _n( '%d artwork', '%d artworks', $pix_found_posts, 'pix-gallery' ) ),
					$pix_found_posts
				);
				?>
			</span>
		</div>

		<div class="pix-filter-utilities">
			<?php if ( is_user_logged_in() && function_exists( 'pix_get_effective_prefs' ) ) : ?>
				<?php $pix_ma_mode = (string) ( $pix_prefs['ma_mode'] ?? 'disabled' ); ?>
				<div class="pix-ma-switcher" data-pix-ma-switcher role="group" aria-label="<?php esc_attr_e( 'MA+ content visibility', 'pix-gallery' ); ?>">
					<span class="pix-ma-switcher-label" aria-hidden="true"><?php esc_html_e( 'MA+', 'pix-gallery' ); ?></span>
					<button type="button" class="pix-ma-opt<?php echo 'disabled' === $pix_ma_mode ? ' is-active' : ''; ?>" data-pix-ma-mode="disabled" aria-pressed="<?php echo 'disabled' === $pix_ma_mode ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Hide all MA+ explicit content', 'pix-gallery' ); ?>"><?php esc_html_e( 'Hide', 'pix-gallery' ); ?></button>
					<button type="button" class="pix-ma-opt<?php echo 'blur' === $pix_ma_mode ? ' is-active' : ''; ?>" data-pix-ma-mode="blur" aria-pressed="<?php echo 'blur' === $pix_ma_mode ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Blur MA+ explicit content by default', 'pix-gallery' ); ?>"><?php esc_html_e( 'Blur', 'pix-gallery' ); ?></button>
					<button type="button" class="pix-ma-opt<?php echo 'show' === $pix_ma_mode ? ' is-active' : ''; ?>" data-pix-ma-mode="show" aria-pressed="<?php echo 'show' === $pix_ma_mode ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Show MA+ explicit content unblurred', 'pix-gallery' ); ?>"><?php esc_html_e( 'Show', 'pix-gallery' ); ?></button>
				</div>
			<?php endif; ?>

			<div class="pix-view-switchers" role="group" aria-label="<?php esc_attr_e( 'Gallery layout and density', 'pix-gallery' ); ?>">
				<div class="pix-segmented-ctrl pix-layout-switcher" role="group" aria-label="<?php esc_attr_e( 'Layout mode', 'pix-gallery' ); ?>">
					<button type="button" class="pix-seg-btn is-active" data-pix-layout="grid" aria-pressed="true" title="<?php esc_attr_e( 'Square grid', 'pix-gallery' ); ?>" aria-label="<?php esc_attr_e( 'Square grid', 'pix-gallery' ); ?>">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
							<rect x="3" y="3" width="7" height="7" rx="1"></rect>
							<rect x="14" y="3" width="7" height="7" rx="1"></rect>
							<rect x="3" y="14" width="7" height="7" rx="1"></rect>
							<rect x="14" y="14" width="7" height="7" rx="1"></rect>
						</svg>
					</button>
					<button type="button" class="pix-seg-btn" data-pix-layout="masonry" aria-pressed="false" title="<?php esc_attr_e( 'Masonry (natural aspect)', 'pix-gallery' ); ?>" aria-label="<?php esc_attr_e( 'Masonry layout', 'pix-gallery' ); ?>">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
							<rect x="3" y="3" width="7" height="11" rx="1"></rect>
							<rect x="14" y="3" width="7" height="7" rx="1"></rect>
							<rect x="3" y="17" width="7" height="4" rx="1"></rect>
							<rect x="14" y="13" width="7" height="8" rx="1"></rect>
						</svg>
					</button>
				</div>
				<div class="pix-segmented-ctrl pix-density-switcher" role="group" aria-label="<?php esc_attr_e( 'Card density', 'pix-gallery' ); ?>">
					<button type="button" class="pix-seg-btn" data-pix-density="compact" aria-pressed="false" title="<?php esc_attr_e( 'Compact cards', 'pix-gallery' ); ?>"><?php esc_html_e( 'S', 'pix-gallery' ); ?></button>
					<button type="button" class="pix-seg-btn is-active" data-pix-density="cozy" aria-pressed="true" title="<?php esc_attr_e( 'Cozy cards', 'pix-gallery' ); ?>"><?php esc_html_e( 'M', 'pix-gallery' ); ?></button>
					<button type="button" class="pix-seg-btn" data-pix-density="large" aria-pressed="false" title="<?php esc_attr_e( 'Large cards', 'pix-gallery' ); ?>"><?php esc_html_e( 'L', 'pix-gallery' ); ?></button>
				</div>
			</div>

			<form class="pix-sort-wrap" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php if ( '' !== $pix_state['s'] ) : ?>
					<input type="hidden" name="s" value="<?php echo esc_attr( (string) $pix_state['s'] ); ?>" />
				<?php endif; ?>
				<?php if ( ! empty( $pix_active_cats ) ) : ?>
					<input type="hidden" name="category_name" value="<?php echo esc_attr( implode( ',', $pix_active_cats ) ); ?>" />
				<?php endif; ?>
				<?php if ( ! empty( $pix_active_series ) ) : ?>
					<input type="hidden" name="pix_series" value="<?php echo esc_attr( implode( ',', $pix_active_series ) ); ?>" />
				<?php endif; ?>
				<?php if ( ! empty( $pix_active_tags ) ) : ?>
					<input type="hidden" name="tag" value="<?php echo esc_attr( implode( ',', $pix_active_tags ) ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $pix_origin_form_val ) : ?>
					<input type="hidden" name="origin" value="<?php echo esc_attr( $pix_origin_form_val ); ?>" />
				<?php endif; ?>
				<?php if ( ! empty( $pix_active_ratings ) ) : ?>
					<input type="hidden" name="rating" value="<?php echo esc_attr( implode( ',', $pix_active_ratings ) ); ?>" />
				<?php endif; ?>
				<label class="screen-reader-text" for="pix-sort-select"><?php esc_html_e( 'Sort', 'pix-gallery' ); ?></label>
				<select id="pix-sort-select" class="pix-sort-select" name="sort" data-pix-sort-select onchange="this.form.submit()">
					<?php foreach ( pix_theme_get_sort_options() as $pix_sort_val => $pix_sort_label ) : ?>
						<option value="<?php echo esc_attr( $pix_sort_val ); ?>" <?php selected( $pix_active_sort, $pix_sort_val ); ?>><?php echo esc_html( $pix_sort_label ); ?></option>
					<?php endforeach; ?>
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

			<?php if ( function_exists( 'pix_theme_current_user_can_bulk_manage' ) && pix_theme_current_user_can_bulk_manage() ) : ?>
				<button
					type="button"
					class="pix-bulk-mode-trigger"
					data-pix-bulk-toggle
					aria-pressed="false"
					title="<?php esc_attr_e( 'Toggle Bulk Edit mode for managing artworks', 'pix-gallery' ); ?>"
				>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="m3 17 2 2 4-4"></path>
						<path d="m3 7 2 2 4-4"></path>
						<path d="M13 6h8"></path>
						<path d="M13 12h8"></path>
						<path d="M13 18h8"></path>
					</svg>
					<span><?php esc_html_e( 'Bulk Edit', 'pix-gallery' ); ?></span>
				</button>
			<?php endif; ?>
		</div>
	</div>

	<div class="pix-filter-active-bar" data-pix-active-bar<?php echo $pix_has_initial_active ? '' : ' hidden'; ?>>
		<div class="pix-active-pills" data-pix-active-pills></div>
		<button type="button" class="pix-clear-filters-btn" data-pix-clear-filters<?php echo $pix_has_initial_active ? '' : ' hidden'; ?>>
			<?php esc_html_e( 'Clear all', 'pix-gallery' ); ?>
		</button>
	</div>

	<?php if ( $pix_has_panel_filters ) : ?>
		<div id="pix-filters-panel" class="pix-filters-panel" data-pix-filters-panel hidden>
			<?php if ( ! empty( $pix_origins ) ) : ?>
				<div class="pix-filter-panel-row">
					<span class="pix-chip-group-label"><?php esc_html_e( 'Origin', 'pix-gallery' ); ?></span>
					<div class="pix-chip-group">
						<a
							class="pix-chip <?php echo $pix_origin_all_active ? 'is-active' : ''; ?>"
							href="<?php echo esc_url( $pix_build_url( array( 'origin' => array( 'all' ) ) ) ); ?>"
							data-filter-type="origin"
							data-filter-value="all"
							data-filter-label="<?php esc_attr_e( 'All', 'pix-gallery' ); ?>"
							aria-pressed="<?php echo $pix_origin_all_active ? 'true' : 'false'; ?>"
						>
							<?php esc_html_e( 'All', 'pix-gallery' ); ?>
						</a>
						<?php foreach ( $pix_origins as $slug => $meta ) : ?>
							<?php $is_cur_origin = in_array( $slug, $pix_active_origins, true ); ?>
							<a
								class="pix-chip <?php echo $is_cur_origin ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( $pix_toggle_url( 'origin', $slug ) ); ?>"
								data-filter-type="origin"
								data-filter-value="<?php echo esc_attr( $slug ); ?>"
								data-filter-label="<?php echo esc_attr( $meta['name'] ); ?>"
								aria-pressed="<?php echo $is_cur_origin ? 'true' : 'false'; ?>"
							>
								<?php echo esc_html( $meta['name'] ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $pix_levels ) && ! empty( $pix_prefs['allowed_ratings'] ) ) : ?>
				<div class="pix-filter-panel-row">
					<span class="pix-chip-group-label"><?php esc_html_e( 'Rating', 'pix-gallery' ); ?></span>
					<div class="pix-chip-group">
						<a
							class="pix-chip <?php echo empty( $pix_active_ratings ) ? 'is-active' : ''; ?>"
							href="<?php echo esc_url( $pix_build_url( array( 'rating' => array() ) ) ); ?>"
							data-filter-type="rating"
							data-filter-value=""
							data-filter-label="<?php esc_attr_e( 'All Allowed', 'pix-gallery' ); ?>"
							aria-pressed="<?php echo empty( $pix_active_ratings ) ? 'true' : 'false'; ?>"
						>
							<?php esc_html_e( 'All Allowed', 'pix-gallery' ); ?>
						</a>
						<?php foreach ( $pix_prefs['allowed_ratings'] as $allowed_slug ) : ?>
							<?php if ( ! isset( $pix_levels[ $allowed_slug ] ) ) { continue; } ?>
							<?php $is_cur_rating = in_array( $allowed_slug, $pix_active_ratings, true ); ?>
							<a
								class="pix-chip <?php echo $is_cur_rating ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( $pix_toggle_url( 'rating', $allowed_slug ) ); ?>"
								data-filter-type="rating"
								data-filter-value="<?php echo esc_attr( $allowed_slug ); ?>"
								data-filter-label="<?php echo esc_attr( $pix_levels[ $allowed_slug ]['label'] ); ?>"
								aria-pressed="<?php echo $is_cur_rating ? 'true' : 'false'; ?>"
							>
								<?php echo esc_html( $pix_levels[ $allowed_slug ]['label'] ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $pix_categories ) ) : ?>
				<nav class="pix-filter-panel-row" aria-label="<?php esc_attr_e( 'Categories', 'pix-gallery' ); ?>">
					<span class="pix-chip-group-label"><?php esc_html_e( 'Category', 'pix-gallery' ); ?></span>
					<div class="pix-chip-group">
						<a
							class="pix-chip <?php echo empty( $pix_active_cats ) ? 'is-active' : ''; ?>"
							href="<?php echo esc_url( $pix_build_url( array( 'category' => array() ) ) ); ?>"
							data-filter-type="category"
							data-filter-value=""
							data-filter-label="<?php esc_attr_e( 'All', 'pix-gallery' ); ?>"
							aria-pressed="<?php echo empty( $pix_active_cats ) ? 'true' : 'false'; ?>"
						>
							<?php esc_html_e( 'All', 'pix-gallery' ); ?>
						</a>
						<?php foreach ( $pix_categories as $cat ) : ?>
							<?php $is_cur_cat = in_array( $cat['slug'], $pix_active_cats, true ); ?>
							<a
								class="pix-chip <?php echo $is_cur_cat ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( $pix_toggle_url( 'category', $cat['slug'] ) ); ?>"
								data-filter-type="category"
								data-filter-value="<?php echo esc_attr( $cat['slug'] ); ?>"
								data-filter-label="<?php echo esc_attr( $cat['name'] ); ?>"
								aria-pressed="<?php echo $is_cur_cat ? 'true' : 'false'; ?>"
							>
								<?php echo esc_html( $cat['name'] ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				</nav>
			<?php endif; ?>

			<?php if ( ! empty( $pix_series_terms ) ) : ?>
				<nav class="pix-filter-panel-row" aria-label="<?php esc_attr_e( 'Series', 'pix-gallery' ); ?>">
					<span class="pix-chip-group-label"><?php esc_html_e( 'Series', 'pix-gallery' ); ?></span>
					<div class="pix-chip-group">
						<?php foreach ( $pix_series_terms as $series_term ) : ?>
							<?php $is_cur_series = in_array( $series_term['slug'], $pix_active_series, true ); ?>
							<a
								class="pix-chip <?php echo $is_cur_series ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( $pix_toggle_url( 'series', $series_term['slug'] ) ); ?>"
								data-filter-type="series"
								data-filter-value="<?php echo esc_attr( $series_term['slug'] ); ?>"
								data-filter-label="<?php echo esc_attr( $series_term['name'] ); ?>"
								aria-pressed="<?php echo $is_cur_series ? 'true' : 'false'; ?>"
							>
								<?php echo esc_html( $series_term['name'] ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				</nav>
			<?php endif; ?>

			<?php if ( ! empty( $pix_popular_tags ) ) : ?>
				<nav class="pix-filter-panel-row" aria-label="<?php esc_attr_e( 'Popular tags', 'pix-gallery' ); ?>">
					<span class="pix-chip-group-label"><?php esc_html_e( 'Tags', 'pix-gallery' ); ?></span>
					<div class="pix-tag-ribbon">
						<?php foreach ( $pix_popular_tags as $tag ) : ?>
							<?php $is_cur_tag = in_array( $tag['slug'], $pix_active_tags, true ); ?>
							<a
								class="pix-tag-pill <?php echo $is_cur_tag ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( $pix_toggle_url( 'tag', $tag['slug'] ) ); ?>"
								data-filter-type="tag"
								data-filter-value="<?php echo esc_attr( $tag['slug'] ); ?>"
								data-filter-label="<?php echo esc_attr( $tag['name'] ); ?>"
								aria-pressed="<?php echo $is_cur_tag ? 'true' : 'false'; ?>"
							>
								#<?php echo esc_html( $tag['name'] ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				</nav>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</section>
