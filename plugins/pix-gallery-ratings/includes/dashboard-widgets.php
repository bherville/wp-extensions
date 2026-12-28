<?php
/**
 * WordPress main Dashboard (wp-admin/index.php) widgets for Pix Gallery.
 *
 * Registers up to three capability-scoped widgets:
 *  - pix_dashboard_overview     (Published/Pending/Draft/Bookmarks KPIs, rating & AI origin breakdowns, quick links)
 *  - pix_dashboard_review_queue (5 oldest pending artworks with blur-safe thumbnails & one-click Approve)
 *  - pix_dashboard_cache        (Hit rate, latency, Redis/backend telemetry, WebP status, one-click Purge)
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Determine whether the current user can see the Pix Gallery Overview dashboard widget.
 */
function pix_dashboard_can_view_overview(): bool {
	return current_user_can( 'edit_posts' )
		|| current_user_can( 'manage_options' )
		|| current_user_can( 'edit_theme_options' )
		|| current_user_can( 'manage_categories' )
		|| ( function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() )
		|| ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() )
		|| ( function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles() )
		|| ( function_exists( 'pix_current_user_can_view_audit_log' ) && pix_current_user_can_view_audit_log() );
}

/**
 * Register Pix Gallery dashboard widgets on wp-admin/index.php.
 */
function pix_register_dashboard_widgets(): void {
	if ( ! defined( 'PIX_DASHBOARD_WIDGETS_REGISTERED' ) ) {
		define( 'PIX_DASHBOARD_WIDGETS_REGISTERED', true );
	}

	if ( pix_dashboard_can_view_overview() ) {
		wp_add_dashboard_widget(
			'pix_dashboard_overview',
			__( 'Pix Gallery Overview', 'pix-gallery-ratings' ),
			'pix_render_dashboard_overview_widget'
		);
	}

	if ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() ) {
		wp_add_dashboard_widget(
			'pix_dashboard_review_queue',
			__( 'Pix Review Queue', 'pix-gallery-ratings' ),
			'pix_render_dashboard_review_queue_widget'
		);
	}

	if ( function_exists( 'pix_current_user_can_manage_cache' ) && pix_current_user_can_manage_cache() ) {
		wp_add_dashboard_widget(
			'pix_dashboard_cache',
			__( 'Pix Cache & Performance', 'pix-gallery-ratings' ),
			'pix_render_dashboard_cache_widget'
		);
	}
}
add_action( 'wp_dashboard_setup', 'pix_register_dashboard_widgets', 10 );

/**
 * Enqueue widget CSS/JS strictly on wp-admin/index.php when the user can see at least one widget.
 */
function pix_dashboard_enqueue_assets( string $hook ): void {
	if ( 'index.php' !== $hook ) {
		return;
	}

	$can_overview = pix_dashboard_can_view_overview();
	$can_review   = function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();
	$can_cache    = function_exists( 'pix_current_user_can_manage_cache' ) && pix_current_user_can_manage_cache();

	if ( ! $can_overview && ! $can_review && ! $can_cache ) {
		return;
	}

	wp_enqueue_style(
		'pix-dashboard-widgets',
		PIX_RATINGS_URL . 'assets/pix-dashboard-widgets.css',
		array(),
		PIX_RATINGS_VERSION
	);

	if ( $can_review || $can_cache ) {
		wp_enqueue_script(
			'pix-dashboard-widgets',
			PIX_RATINGS_URL . 'assets/pix-dashboard-widgets.js',
			array(),
			PIX_RATINGS_VERSION,
			true
		);

		wp_localize_script(
			'pix-dashboard-widgets',
			'pixDashboardConfig',
			array(
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'approveUrl' => esc_url_raw( rest_url( 'pix/v1/review/approve' ) ),
				'purgeUrl'   => esc_url_raw( rest_url( 'pix/v1/cache/purge' ) ),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'pix_dashboard_enqueue_assets' );

/**
 * Compute (and cache per generation) overview KPIs, rating distribution, and AI origin distribution.
 *
 * @return array{
 *     published: int,
 *     pending: int,
 *     draft: int,
 *     total_bookmarks: int,
 *     ratings: array<string, int>,
 *     unrated: int,
 *     origins: array<string, int>
 * }
 */
function pix_dashboard_get_overview_metrics(): array {
	if ( function_exists( 'pix_cache_get' ) ) {
		$found  = false;
		$cached = pix_cache_get( 'dashboard_overview_metrics', $found, 'queries' );
		if ( $found && is_array( $cached ) ) {
			return $cached;
		}
	}

	global $wpdb;

	$counts    = wp_count_posts( 'post' );
	$published = ( is_object( $counts ) && isset( $counts->publish ) ) ? (int) $counts->publish : 0;
	$pending   = ( is_object( $counts ) && isset( $counts->pending ) ) ? (int) $counts->pending : 0;
	$draft     = ( is_object( $counts ) && isset( $counts->draft ) ) ? (int) $counts->draft : 0;

	$total_bookmarks = (int) $wpdb->get_var(
		"SELECT COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0)
		 FROM {$wpdb->postmeta} pm
		 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key = 'pix_bookmark_count'
		   AND p.post_type = 'post'
		   AND p.post_status = 'publish'"
	);

	$rating_levels = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
	$ratings       = array();
	foreach ( array_keys( $rating_levels ) as $slug ) {
		$ratings[ $slug ] = 0;
	}

	$rating_rows = $wpdb->get_results(
		"SELECT t.slug, COUNT(DISTINCT p.ID) AS cnt
		 FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'age_rating'
		 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
		 WHERE p.post_type = 'post'
		   AND p.post_status = 'publish'
		 GROUP BY t.slug"
	);

	$rated_total = 0;
	if ( is_array( $rating_rows ) ) {
		foreach ( $rating_rows as $row ) {
			$slug = sanitize_key( (string) ( $row->slug ?? '' ) );
			$cnt  = (int) ( $row->cnt ?? 0 );
			if ( '' !== $slug && isset( $ratings[ $slug ] ) ) {
				$ratings[ $slug ] = $cnt;
				$rated_total     += $cnt;
			}
		}
	}

	$rated_distinct = (int) $wpdb->get_var(
		"SELECT COUNT(DISTINCT p.ID)
		 FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'age_rating'
		 WHERE p.post_type = 'post'
		   AND p.post_status = 'publish'"
	);
	$unrated = max( 0, $published - $rated_distinct );

	$origin_defs = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();
	$origins     = array();
	foreach ( array_keys( $origin_defs ) as $slug ) {
		$origins[ $slug ] = 0;
	}

	$origin_rows = $wpdb->get_results(
		"SELECT t.slug, COUNT(DISTINCT p.ID) AS cnt
		 FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'ai_origin'
		 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
		 WHERE p.post_type = 'post'
		   AND p.post_status = 'publish'
		 GROUP BY t.slug"
	);

	if ( is_array( $origin_rows ) ) {
		foreach ( $origin_rows as $row ) {
			$slug = sanitize_key( (string) ( $row->slug ?? '' ) );
			$cnt  = (int) ( $row->cnt ?? 0 );
			if ( '' !== $slug && isset( $origins[ $slug ] ) ) {
				$origins[ $slug ] = $cnt;
			}
		}
	}

	$metrics = array(
		'published'       => $published,
		'pending'         => $pending,
		'draft'           => $draft,
		'total_bookmarks' => $total_bookmarks,
		'ratings'         => $ratings,
		'unrated'         => $unrated,
		'origins'         => $origins,
	);

	if ( function_exists( 'pix_cache_set' ) ) {
		pix_cache_set( 'dashboard_overview_metrics', $metrics, 300, 'queries' );
	}

	return $metrics;
}

/**
 * Cached count of attachments still needing WebP sub-size conversion.
 */
function pix_dashboard_get_webp_pending_count(): int {
	if ( ! function_exists( 'pix_webp_subsizes_active' ) || ! pix_webp_subsizes_active() || ! function_exists( 'pix_get_webp_regeneration_queue' ) ) {
		return 0;
	}

	if ( function_exists( 'pix_cache_get' ) ) {
		$found  = false;
		$cached = pix_cache_get( 'dashboard_webp_pending', $found, 'queries' );
		if ( $found && is_int( $cached ) ) {
			return $cached;
		}
	}

	$count = count( pix_get_webp_regeneration_queue() );

	if ( function_exists( 'pix_cache_set' ) ) {
		pix_cache_set( 'dashboard_webp_pending', $count, 300, 'queries' );
	}

	return $count;
}

/**
 * Render the Pix Gallery Overview dashboard widget.
 */
function pix_render_dashboard_overview_widget(): void {
	$m             = pix_dashboard_get_overview_metrics();
	$levels        = function_exists( 'pix_get_rating_levels' ) ? pix_get_rating_levels() : array();
	$origins       = function_exists( 'pix_get_ai_origins' ) ? pix_get_ai_origins() : array();
	$review_url    = admin_url( 'admin.php?page=pix-gallery-review' );
	$upload_url    = admin_url( 'admin.php?page=pix-gallery-upload' );
	$can_upload     = function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload();
	$can_approve    = function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve();
	$can_edit_posts = current_user_can( 'edit_posts' );
	$roles_url      = admin_url( 'admin.php?page=pix-gallery-roles' );
	$pending_link   = ( '' !== $review_url && $can_approve )
		? $review_url
		: ( $can_edit_posts ? admin_url( 'edit.php?post_status=pending&post_type=post' ) : '' );
	$rating_total   = array_sum( $m['ratings'] ) + (int) $m['unrated'];
	?>
	<div class="pix-dw">
		<div class="pix-dw-kpis">
			<?php if ( $can_edit_posts ) : ?>
				<a class="pix-dw-kpi" href="<?php echo esc_url( admin_url( 'edit.php?post_status=publish&post_type=post' ) ); ?>">
					<span class="pix-dw-kpi-val" data-pix-dw-published><?php echo esc_html( number_format_i18n( $m['published'] ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Published', 'pix-gallery-ratings' ); ?></span>
				</a>
			<?php else : ?>
				<div class="pix-dw-kpi is-static">
					<span class="pix-dw-kpi-val" data-pix-dw-published><?php echo esc_html( number_format_i18n( $m['published'] ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Published', 'pix-gallery-ratings' ); ?></span>
				</div>
			<?php endif; ?>
			<?php if ( '' !== $pending_link ) : ?>
				<a class="pix-dw-kpi<?php echo $m['pending'] > 0 ? ' is-attention' : ''; ?>" href="<?php echo esc_url( $pending_link ); ?>" data-pix-dw-pending-tile>
					<span class="pix-dw-kpi-val" data-pix-dw-pending><?php echo esc_html( number_format_i18n( $m['pending'] ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Pending Review', 'pix-gallery-ratings' ); ?></span>
				</a>
			<?php else : ?>
				<div class="pix-dw-kpi is-static<?php echo $m['pending'] > 0 ? ' is-attention' : ''; ?>" data-pix-dw-pending-tile>
					<span class="pix-dw-kpi-val" data-pix-dw-pending><?php echo esc_html( number_format_i18n( $m['pending'] ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Pending Review', 'pix-gallery-ratings' ); ?></span>
				</div>
			<?php endif; ?>
			<?php if ( $can_edit_posts ) : ?>
				<a class="pix-dw-kpi" href="<?php echo esc_url( admin_url( 'edit.php?post_status=draft&post_type=post' ) ); ?>">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $m['draft'] ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Drafts', 'pix-gallery-ratings' ); ?></span>
				</a>
			<?php else : ?>
				<div class="pix-dw-kpi is-static">
					<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $m['draft'] ) ); ?></span>
					<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Drafts', 'pix-gallery-ratings' ); ?></span>
				</div>
			<?php endif; ?>
			<div class="pix-dw-kpi is-static">
				<span class="pix-dw-kpi-val"><?php echo esc_html( number_format_i18n( $m['total_bookmarks'] ) ); ?></span>
				<span class="pix-dw-kpi-lbl"><?php esc_html_e( 'Bookmarks', 'pix-gallery-ratings' ); ?></span>
			</div>
		</div>

		<?php if ( ! empty( $levels ) ) : ?>
			<div class="pix-dw-section">
				<div class="pix-dw-section-title"><?php esc_html_e( 'Age Rating Breakdown', 'pix-gallery-ratings' ); ?></div>
				<?php if ( $rating_total > 0 ) : ?>
					<div class="pix-dw-segbar" role="img" aria-label="<?php esc_attr_e( 'Published artworks by age rating', 'pix-gallery-ratings' ); ?>">
						<?php foreach ( $levels as $slug => $meta ) : ?>
							<?php
							$cnt = (int) ( $m['ratings'][ $slug ] ?? 0 );
							if ( $cnt <= 0 ) {
								continue;
							}
							$pct   = ( $cnt / $rating_total ) * 100;
							$color = ! empty( $meta['color'] ) ? (string) $meta['color'] : '#64748b';
							$title = sprintf( '%s: %d', (string) ( $meta['label'] ?? strtoupper( $slug ) ), $cnt );
							?>
							<span class="pix-dw-seg" style="width:<?php echo esc_attr( number_format( $pct, 2, '.', '' ) ); ?>%;background:<?php echo esc_attr( $color ); ?>;" title="<?php echo esc_attr( $title ); ?>"></span>
						<?php endforeach; ?>
						<?php if ( $m['unrated'] > 0 ) : ?>
							<?php $pct = ( $m['unrated'] / $rating_total ) * 100; ?>
							<span class="pix-dw-seg" style="width:<?php echo esc_attr( number_format( $pct, 2, '.', '' ) ); ?>%;background:#94a3b8;" title="<?php echo esc_attr( sprintf( __( 'Unrated: %d', 'pix-gallery-ratings' ), $m['unrated'] ) ); ?>"></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<div class="pix-dw-chips">
					<?php foreach ( $levels as $slug => $meta ) : ?>
						<?php
						$cnt   = (int) ( $m['ratings'][ $slug ] ?? 0 );
						$color = ! empty( $meta['color'] ) ? (string) $meta['color'] : '#64748b';
						$url   = admin_url( 'edit.php?post_type=post&age_rating=' . rawurlencode( $slug ) );
						?>
						<?php if ( $can_edit_posts ) : ?>
							<a class="pix-dw-chip" href="<?php echo esc_url( $url ); ?>">
								<span class="pix-dw-dot" style="background:<?php echo esc_attr( $color ); ?>;"></span>
								<span><?php echo esc_html( (string) ( $meta['label'] ?? strtoupper( $slug ) ) ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $cnt ) ); ?></strong>
							</a>
						<?php else : ?>
							<span class="pix-dw-chip is-static">
								<span class="pix-dw-dot" style="background:<?php echo esc_attr( $color ); ?>;"></span>
								<span><?php echo esc_html( (string) ( $meta['label'] ?? strtoupper( $slug ) ) ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $cnt ) ); ?></strong>
							</span>
						<?php endif; ?>
					<?php endforeach; ?>
					<?php if ( $m['unrated'] > 0 ) : ?>
						<span class="pix-dw-chip is-static">
							<span class="pix-dw-dot" style="background:#94a3b8;"></span>
							<span><?php esc_html_e( 'Unrated', 'pix-gallery-ratings' ); ?></span>
							<strong><?php echo esc_html( number_format_i18n( $m['unrated'] ) ); ?></strong>
						</span>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $origins ) ) : ?>
			<div class="pix-dw-section">
				<div class="pix-dw-section-title"><?php esc_html_e( 'AI Origin Breakdown', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-dw-chips">
					<?php foreach ( $origins as $slug => $meta ) : ?>
						<?php
						$cnt   = (int) ( $m['origins'][ $slug ] ?? 0 );
						$color = ! empty( $meta['color'] ) ? (string) $meta['color'] : '#64748b';
						$url   = admin_url( 'edit.php?post_type=post&ai_origin=' . rawurlencode( $slug ) );
						?>
						<?php if ( $can_edit_posts ) : ?>
							<a class="pix-dw-chip" href="<?php echo esc_url( $url ); ?>">
								<span class="pix-dw-dot" style="background:<?php echo esc_attr( $color ); ?>;"></span>
								<span><?php echo esc_html( (string) ( $meta['label'] ?? $slug ) ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $cnt ) ); ?></strong>
							</a>
						<?php else : ?>
							<span class="pix-dw-chip is-static">
								<span class="pix-dw-dot" style="background:<?php echo esc_attr( $color ); ?>;"></span>
								<span><?php echo esc_html( (string) ( $meta['label'] ?? $slug ) ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $cnt ) ); ?></strong>
							</span>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

		<div class="pix-dw-footer">
			<div class="pix-dw-links">
				<?php if ( $can_upload && '' !== $upload_url ) : ?>
					<a class="button button-primary button-small" href="<?php echo esc_url( $upload_url ); ?>"><?php esc_html_e( 'Upload Artwork', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<a class="button button-small" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery-ratings' ); ?></a>
				<?php if ( '' !== $review_url && function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $review_url ); ?>"><?php esc_html_e( 'Review Queue', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-ratings' ) ); ?>"><?php esc_html_e( 'Ratings Settings', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<?php if ( defined( 'PIX_THEME_VERSION' ) && current_user_can( 'edit_theme_options' ) ) : ?>
					<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-theme' ) ); ?>"><?php esc_html_e( 'Theme Settings', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== $roles_url && function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles() ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $roles_url ); ?>"><?php esc_html_e( 'Roles', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<?php if ( function_exists( 'pix_current_user_can_view_audit_log' ) && pix_current_user_can_view_audit_log() ) : ?>
					<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-audit-log' ) ); ?>"><?php esc_html_e( 'Audit Log', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
				<?php if ( current_user_can( 'manage_categories' ) ) : ?>
					<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-taxonomy-tools' ) ); ?>"><?php esc_html_e( 'Tag Cleanup', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Render the Pix Review Queue dashboard widget with blur-safe thumbnails and one-click Approve.
 */
function pix_render_dashboard_review_queue_widget(): void {
	$pending_count = function_exists( 'pix_get_pending_review_count' ) ? pix_get_pending_review_count() : 0;
	$review_url    = admin_url( 'admin.php?page=pix-gallery-review' );
	$upload_url    = admin_url( 'admin.php?page=pix-gallery-upload' );
	$can_upload    = function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload();
	$add_new_href  = ( $can_upload && '' !== $upload_url ) ? $upload_url : admin_url( 'post-new.php' );
	$queue_href    = '' !== $review_url ? $review_url : admin_url( 'edit.php?post_status=pending&post_type=post' );
	$prefs         = function_exists( 'pix_get_effective_prefs' ) ? pix_get_effective_prefs() : array( 'ma_mode' => 'disabled' );
	$ma_mode       = (string) ( $prefs['ma_mode'] ?? 'disabled' );
	?>
	<div class="pix-dw" data-pix-dw-review>
		<?php if ( $pending_count <= 0 ) : ?>
			<div class="pix-dw-empty">
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<div>
					<strong><?php esc_html_e( 'All caught up!', 'pix-gallery-ratings' ); ?></strong>
					<p><?php esc_html_e( 'No artworks are currently awaiting review.', 'pix-gallery-ratings' ); ?></p>
				</div>
			</div>
			<div class="pix-dw-footer">
				<div class="pix-dw-links">
					<a class="button button-primary button-small" href="<?php echo esc_url( $add_new_href ); ?>"><?php esc_html_e( 'Upload Artwork', 'pix-gallery-ratings' ); ?></a>
					<a class="button button-small" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View Gallery', 'pix-gallery-ratings' ); ?></a>
				</div>
			</div>
		<?php else : ?>
			<?php
			$items = get_posts(
				array(
					'post_type'              => 'post',
					'post_status'            => 'pending',
					'posts_per_page'         => 5,
					'orderby'                => 'date',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_term_cache' => true,
					'update_post_meta_cache' => true,
				)
			);
			?>
			<ul class="pix-dw-list">
				<?php foreach ( $items as $post ) : ?>
					<?php
					if ( ! $post instanceof WP_Post ) {
						continue;
					}
					$post_id     = (int) $post->ID;
					$rating      = function_exists( 'pix_get_post_rating' ) ? pix_get_post_rating( $post_id ) : array( 'slug' => 'g', 'label' => 'G', 'color' => '#16a34a' );
					$origin      = function_exists( 'pix_get_post_ai_origin' ) ? pix_get_post_ai_origin( $post_id ) : null;
					$is_explicit = function_exists( 'pix_is_explicit_rating' ) && pix_is_explicit_rating( (string) $rating['slug'] );
					$should_blur = $is_explicit && 'show' !== $ma_mode;
					$thumb_id    = get_post_thumbnail_id( $post_id );
					$thumb_url   = $thumb_id > 0 ? (string) wp_get_attachment_image_url( $thumb_id, 'pix-card' ) : '';
					if ( '' === $thumb_url && $thumb_id > 0 ) {
						$thumb_url = (string) wp_get_attachment_image_url( $thumb_id, 'thumbnail' );
					}
					$edit_link = (string) get_edit_post_link( $post_id );
					$author    = get_the_author_meta( 'display_name', (int) $post->post_author );
					$post_ts   = (int) get_post_time( 'U', true, $post );
					$ago       = $post_ts > 0 ? human_time_diff( $post_ts, time() ) : '';
					$r_color   = ! empty( $rating['color'] ) ? (string) $rating['color'] : '#64748b';
					?>
					<li class="pix-dw-item" data-pix-dw-row="<?php echo esc_attr( (string) $post_id ); ?>">
						<a class="pix-dw-thumb<?php echo $should_blur ? ' is-blurred' : ''; ?>" href="<?php echo esc_url( '' !== $edit_link ? $edit_link : $queue_href ); ?>" title="<?php echo $should_blur ? esc_attr__( 'Explicit preview blurred per your preferences', 'pix-gallery-ratings' ) : esc_attr( get_the_title( $post_id ) ); ?>">
							<?php if ( '' !== $thumb_url ) : ?>
								<img src="<?php echo esc_url( $thumb_url ); ?>" alt="" width="44" height="44" loading="lazy" />
							<?php else : ?>
								<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
							<?php endif; ?>
						</a>
						<div class="pix-dw-item-main">
							<a class="pix-dw-item-title" href="<?php echo esc_url( '' !== $edit_link ? $edit_link : $queue_href ); ?>">
								<?php echo esc_html( '' !== trim( $post->post_title ) ? $post->post_title : __( '(no title)', 'pix-gallery-ratings' ) ); ?>
							</a>
							<div class="pix-dw-item-meta">
								<span class="pix-dw-badge" style="background:<?php echo esc_attr( $r_color ); ?>;">
									<?php echo esc_html( (string) ( $rating['label'] ?? strtoupper( (string) $rating['slug'] ) ) ); ?>
								</span>
								<?php if ( is_array( $origin ) && ! empty( $origin['label'] ) ) : ?>
									<span class="pix-dw-origin"><?php echo esc_html( (string) $origin['label'] ); ?></span>
								<?php endif; ?>
								<span class="pix-dw-sub">
									<?php
									if ( '' !== $author && '' !== $ago ) {
										/* translators: 1: Author display name, 2: Relative time */
										echo esc_html( sprintf( __( '%1$s · %2$s ago', 'pix-gallery-ratings' ), $author, $ago ) );
									} elseif ( '' !== $ago ) {
										/* translators: %s: Relative time */
										echo esc_html( sprintf( __( '%s ago', 'pix-gallery-ratings' ), $ago ) );
									} else {
										echo esc_html( $author );
									}
									?>
								</span>
							</div>
						</div>
						<button type="button" class="button button-small button-primary pix-dw-approve-btn" data-pix-dw-approve data-post-id="<?php echo esc_attr( (string) $post_id ); ?>">
							<?php esc_html_e( 'Approve', 'pix-gallery-ratings' ); ?>
						</button>
					</li>
				<?php endforeach; ?>
			</ul>

			<div class="pix-dw-status" data-pix-dw-review-status role="status" aria-live="polite" hidden></div>

			<div class="pix-dw-footer">
				<span class="pix-dw-remaining" data-pix-dw-remaining data-count="<?php echo esc_attr( (string) $pending_count ); ?>">
					<?php
					/* translators: %s: Pending artwork count */
					echo esc_html( sprintf( _n( '%s awaiting review', '%s awaiting review', $pending_count, 'pix-gallery-ratings' ), number_format_i18n( $pending_count ) ) );
					?>
				</span>
				<div class="pix-dw-links">
					<?php if ( $can_upload && '' !== $upload_url ) : ?>
						<a class="button button-small" href="<?php echo esc_url( $upload_url ); ?>"><?php esc_html_e( 'Upload', 'pix-gallery-ratings' ); ?></a>
					<?php endif; ?>
					<a class="button button-primary button-small" href="<?php echo esc_url( $queue_href ); ?>">
						<?php esc_html_e( 'Open Review Queue', 'pix-gallery-ratings' ); ?>
					</a>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Render the Pix Cache & Performance dashboard widget.
 */
function pix_render_dashboard_cache_widget(): void {
	if ( ! function_exists( 'pix_get_cache_dashboard_snapshot' ) ) {
		return;
	}

	$snap         = pix_get_cache_dashboard_snapshot();
	$cfg          = is_array( $snap['config'] ?? null ) ? $snap['config'] : array();
	$stats        = is_array( $snap['stats'] ?? null ) ? $snap['stats'] : array();
	$oc           = is_array( $snap['object_cache'] ?? null ) ? $snap['object_cache'] : array();
	$gen          = (int) ( $snap['generation'] ?? 1 );
	$enabled      = ! empty( $cfg['enabled'] );
	$audience     = (string) ( $cfg['audience'] ?? 'all' );
	$hit_pct      = (float) ( $stats['hit_rate_pct'] ?? 0.0 );
	$hits         = (int) ( $stats['hits'] ?? 0 );
	$lookups      = (int) ( $stats['total_lookups'] ?? 0 );
	$rest_304     = (int) ( $stats['rest_304'] ?? 0 );
	$avg_hit      = (float) ( $stats['avg_hit_ms'] ?? 0.0 );
	$avg_miss     = (float) ( $stats['avg_miss_ms'] ?? 0.0 );
	$time_saved   = (float) ( $stats['time_saved_ms'] ?? 0.0 );
	$last_purge   = (int) ( $stats['last_purge_at'] ?? 0 );
	$last_reason  = (string) ( $stats['last_purge_reason'] ?? '' );
	$purge_url    = function_exists( 'pix_get_purge_cache_url' ) ? pix_get_purge_cache_url() : '';
	$toggle_url   = function_exists( 'pix_get_toggle_cache_url' ) ? pix_get_toggle_cache_url() : '';
	$webp_on      = function_exists( 'pix_webp_subsizes_active' ) && pix_webp_subsizes_active();
	$webp_pending = $webp_on ? pix_dashboard_get_webp_pending_count() : 0;

	if ( $enabled && 'guests' === $audience ) {
		$pill_class = 'is-warn';
		$pill_text  = __( 'Guests Only', 'pix-gallery-ratings' );
	} elseif ( $enabled ) {
		$pill_class = 'is-ok';
		$pill_text  = __( 'Active', 'pix-gallery-ratings' );
	} else {
		$pill_class = 'is-off';
		$pill_text  = __( 'Disabled', 'pix-gallery-ratings' );
	}

	if ( ! empty( $oc['connected'] ) ) {
		$mem_used    = (string) ( $oc['used_memory_human'] ?? '' );
		$mem_max     = (string) ( $oc['maxmemory_human'] ?? '' );
		$db_keys     = isset( $oc['db_keys'] ) ? (int) $oc['db_keys'] : null;
		$backend_str = ! empty( $oc['engine'] ) ? (string) $oc['engine'] : 'Redis';
		if ( '' !== $mem_used ) {
			$backend_str .= ' · ' . $mem_used . ( '' !== $mem_max ? ' / ' . $mem_max : '' );
		}
		if ( null !== $db_keys ) {
			$backend_str .= sprintf( ' · %s keys', number_format_i18n( $db_keys ) );
		}
	} elseif ( ! empty( $oc['persistent'] ) ) {
		$backend_str = ! empty( $oc['engine'] ) ? (string) $oc['engine'] : __( 'Persistent Object Cache', 'pix-gallery-ratings' );
	} else {
		$backend_str = __( 'In-Request + Browser ETag', 'pix-gallery-ratings' );
	}

	$last_purge_str = $last_purge > 0
		? sprintf(
			/* translators: %s: Relative time */
			__( '%s ago', 'pix-gallery-ratings' ),
			function_exists( 'pix_cache_format_relative_time' ) ? pix_cache_format_relative_time( $last_purge ) : human_time_diff( $last_purge, time() )
		)
		: __( 'Never', 'pix-gallery-ratings' );

	if ( ! $webp_on ) {
		$webp_str = __( 'Disabled', 'pix-gallery-ratings' );
	} elseif ( 0 === $webp_pending ) {
		$webp_str = __( 'Active · All converted', 'pix-gallery-ratings' );
	} else {
		/* translators: %s: Pending image count */
		$webp_str = sprintf( _n( 'Active · %s pending', 'Active · %s pending', $webp_pending, 'pix-gallery-ratings' ), number_format_i18n( $webp_pending ) );
	}
	?>
	<div class="pix-dw" data-pix-dw-cache>
		<div class="pix-dw-cache-head">
			<span class="pix-dw-pill <?php echo esc_attr( $pill_class ); ?>"><?php echo esc_html( $pill_text ); ?></span>
			<span class="pix-dw-gen"><?php esc_html_e( 'Generation', 'pix-gallery-ratings' ); ?> <strong data-pix-dw-gen>#<?php echo esc_html( (string) $gen ); ?></strong></span>
		</div>

		<div class="pix-dw-hitblock">
			<div class="pix-dw-hitrow">
				<span class="pix-dw-hitpct"><?php echo esc_html( number_format( $hit_pct, 1 ) ); ?>%</span>
				<span class="pix-dw-hitmeta">
					<?php
					printf(
						/* translators: 1: Hits, 2: Total lookups, 3: 304 count */
						esc_html__( '%1$s / %2$s lookups · %3$s 304s', 'pix-gallery-ratings' ),
						esc_html( number_format_i18n( $hits ) ),
						esc_html( number_format_i18n( $lookups ) ),
						esc_html( number_format_i18n( $rest_304 ) )
					);
					?>
				</span>
			</div>
			<div class="pix-dw-bar" aria-hidden="true">
				<span class="pix-dw-bar-fill" style="width:<?php echo esc_attr( number_format( max( 0.0, min( 100.0, $hit_pct ) ), 1, '.', '' ) ); ?>%;"></span>
			</div>
		</div>

		<dl class="pix-dw-dl">
			<div>
				<dt><?php esc_html_e( 'Avg Hit / Miss', 'pix-gallery-ratings' ); ?></dt>
				<dd>
					<?php
					printf(
						/* translators: 1: Avg hit ms, 2: Avg miss ms */
						esc_html__( '%1$s ms / %2$s ms', 'pix-gallery-ratings' ),
						esc_html( number_format( $avg_hit, 1 ) ),
						esc_html( number_format( $avg_miss, 1 ) )
					);
					if ( $time_saved >= 1000 ) {
						echo ' <span class="pix-dw-saved">(' . esc_html( number_format( $time_saved / 1000, 1 ) ) . 's saved)</span>';
					} elseif ( $time_saved > 0 ) {
						echo ' <span class="pix-dw-saved">(' . esc_html( number_format( $time_saved, 0 ) ) . 'ms saved)</span>';
					}
					?>
				</dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Backend', 'pix-gallery-ratings' ); ?></dt>
				<dd><?php echo esc_html( $backend_str ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Last Purge', 'pix-gallery-ratings' ); ?></dt>
				<dd data-pix-dw-last-purge>
					<?php echo esc_html( $last_purge_str ); ?>
					<?php if ( '' !== $last_reason ) : ?>
						<span class="pix-dw-sub">· <?php echo esc_html( $last_reason ); ?></span>
					<?php endif; ?>
				</dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'WebP Thumbnails', 'pix-gallery-ratings' ); ?></dt>
				<dd><?php echo esc_html( $webp_str ); ?></dd>
			</div>
		</dl>

		<div class="pix-dw-status" data-pix-dw-cache-status role="status" aria-live="polite" hidden></div>

		<div class="pix-dw-footer">
			<div class="pix-dw-links">
				<a class="button button-primary button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-cache' ) ); ?>">
					<?php esc_html_e( 'Cache Dashboard', 'pix-gallery-ratings' ); ?>
				</a>
				<?php if ( '' !== $purge_url ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $purge_url ); ?>" data-pix-dw-purge>
						<?php esc_html_e( 'Purge Cache', 'pix-gallery-ratings' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $toggle_url && empty( $cfg['enabled_locked'] ) ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $toggle_url ); ?>">
						<?php echo $enabled ? esc_html__( 'Disable', 'pix-gallery-ratings' ) : esc_html__( 'Enable', 'pix-gallery-ratings' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}
