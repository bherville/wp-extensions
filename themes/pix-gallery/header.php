<?php
/**
 * Theme header with sticky Pixiv-inspired navigation bar.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

$pix_prefs_url    = pix_theme_get_preferences_url();
$pix_login_url    = wp_login_url( is_singular() ? get_permalink() : home_url( add_query_arg( array() ) ) );
$pix_search_val   = get_search_query();
$pix_default_mode = function_exists( 'pix_theme_get_default_mode' ) ? pix_theme_get_default_mode() : 'system';
?>
<!doctype html>
<html <?php language_attributes(); ?> data-theme-pref="<?php echo esc_attr( $pix_default_mode ); ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<header class="pix-header">
	<div class="pix-container pix-header-inner">
		<a class="pix-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
			<?php if ( has_custom_logo() ) : ?>
				<?php the_custom_logo(); ?>
			<?php else : ?>
				<?php
				$pix_brand_name = trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) );
				if ( '' !== $pix_brand_name ) {
					$pix_brand_initial = function_exists( 'mb_substr' )
						? mb_strtoupper( mb_substr( $pix_brand_name, 0, 1, 'UTF-8' ), 'UTF-8' )
						: strtoupper( substr( $pix_brand_name, 0, 1 ) );
				} else {
					$pix_brand_initial = 'P';
				}
				?>
				<span class="pix-brand-mark" aria-hidden="true"><?php echo esc_html( $pix_brand_initial ); ?></span>
				<span class="pix-brand-text"><?php bloginfo( 'name' ); ?></span>
			<?php endif; ?>
		</a>

		<form class="pix-search-form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<label class="screen-reader-text" for="pix-header-search"><?php esc_html_e( 'Search artworks and tags', 'pix-gallery' ); ?></label>
			<input
				id="pix-header-search"
				class="pix-search-input"
				type="search"
				name="s"
				value="<?php echo esc_attr( $pix_search_val ); ?>"
				placeholder="<?php esc_attr_e( 'Search artworks, prompts, or tags...', 'pix-gallery' ); ?>"
			/>
			<button type="submit" class="pix-search-submit" aria-label="<?php esc_attr_e( 'Search', 'pix-gallery' ); ?>">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<circle cx="11" cy="11" r="8"></circle>
					<line x1="21" y1="21" x2="16.65" y2="16.65"></line>
				</svg>
			</button>
		</form>

		<div class="pix-header-actions">
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'pix-nav-list',
					'depth'          => 1,
					'fallback_cb'    => false,
				)
			);
			?>

			<?php
			$pix_explore_url = function_exists( 'pix_theme_get_explore_url' ) ? pix_theme_get_explore_url() : '';
			if ( '' !== $pix_explore_url ) :
				?>
				<a class="pix-icon-link pix-explore-nav-link" href="<?php echo esc_url( $pix_explore_url ); ?>" title="<?php esc_attr_e( 'Explore Categories, Series & Tags', 'pix-gallery' ); ?>" aria-label="<?php esc_attr_e( 'Explore', 'pix-gallery' ); ?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="10"></circle>
						<polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>
					</svg>
				</a>
			<?php endif; ?>

			<?php if ( is_user_logged_in() && function_exists( 'pix_get_effective_prefs' ) ) : ?>
				<?php
				$pix_header_prefs = pix_theme_get_prefs();
				$pix_ma_mode      = (string) ( $pix_header_prefs['ma_mode'] ?? 'disabled' );
				?>
				<div class="pix-ma-switcher" data-pix-ma-switcher role="group" aria-label="<?php esc_attr_e( 'MA+ content visibility', 'pix-gallery' ); ?>">
					<span class="pix-ma-switcher-label" aria-hidden="true"><?php esc_html_e( 'MA+', 'pix-gallery' ); ?></span>
					<button type="button" class="pix-ma-opt<?php echo 'disabled' === $pix_ma_mode ? ' is-active' : ''; ?>" data-pix-ma-mode="disabled" aria-pressed="<?php echo 'disabled' === $pix_ma_mode ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Hide all MA+ explicit content', 'pix-gallery' ); ?>"><?php esc_html_e( 'Hide', 'pix-gallery' ); ?></button>
					<button type="button" class="pix-ma-opt<?php echo 'blur' === $pix_ma_mode ? ' is-active' : ''; ?>" data-pix-ma-mode="blur" aria-pressed="<?php echo 'blur' === $pix_ma_mode ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Blur MA+ explicit content by default', 'pix-gallery' ); ?>"><?php esc_html_e( 'Blur', 'pix-gallery' ); ?></button>
					<button type="button" class="pix-ma-opt<?php echo 'show' === $pix_ma_mode ? ' is-active' : ''; ?>" data-pix-ma-mode="show" aria-pressed="<?php echo 'show' === $pix_ma_mode ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Show MA+ explicit content unblurred', 'pix-gallery' ); ?>"><?php esc_html_e( 'Show', 'pix-gallery' ); ?></button>
				</div>
			<?php endif; ?>

			<div class="pix-theme-switcher" role="group" aria-label="<?php esc_attr_e( 'Theme mode', 'pix-gallery' ); ?>">
				<button type="button" class="pix-theme-opt<?php echo 'system' === $pix_default_mode ? ' is-active' : ''; ?>" data-theme-value="system" aria-pressed="<?php echo 'system' === $pix_default_mode ? 'true' : 'false'; ?>" aria-label="<?php esc_attr_e( 'System theme', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'System theme', 'pix-gallery' ); ?>">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
						<line x1="8" y1="21" x2="16" y2="21"></line>
						<line x1="12" y1="17" x2="12" y2="21"></line>
					</svg>
				</button>
				<button type="button" class="pix-theme-opt<?php echo 'light' === $pix_default_mode ? ' is-active' : ''; ?>" data-theme-value="light" aria-pressed="<?php echo 'light' === $pix_default_mode ? 'true' : 'false'; ?>" aria-label="<?php esc_attr_e( 'Light theme', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Light theme', 'pix-gallery' ); ?>">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="5"></circle>
						<line x1="12" y1="1" x2="12" y2="3"></line>
						<line x1="12" y1="21" x2="12" y2="23"></line>
						<line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
						<line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
						<line x1="1" y1="12" x2="3" y2="12"></line>
						<line x1="21" y1="12" x2="23" y2="12"></line>
						<line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
						<line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
					</svg>
				</button>
				<button type="button" class="pix-theme-opt<?php echo 'dark' === $pix_default_mode ? ' is-active' : ''; ?>" data-theme-value="dark" aria-pressed="<?php echo 'dark' === $pix_default_mode ? 'true' : 'false'; ?>" aria-label="<?php esc_attr_e( 'Dark theme', 'pix-gallery' ); ?>" title="<?php esc_attr_e( 'Dark theme', 'pix-gallery' ); ?>">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
					</svg>
				</button>
			</div>

			<?php if ( is_user_logged_in() ) : ?>
				<?php
				if ( function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() ) :
					$pix_upload_url = pix_theme_get_upload_url();
					if ( '' !== $pix_upload_url ) :
						?>
						<a class="pix-icon-link pix-upload-nav-link" href="<?php echo esc_url( $pix_upload_url ); ?>" title="<?php esc_attr_e( 'Upload Artwork', 'pix-gallery' ); ?>" aria-label="<?php esc_attr_e( 'Upload Artwork', 'pix-gallery' ); ?>">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
								<polyline points="17 8 12 3 7 8"></polyline>
								<line x1="12" y1="3" x2="12" y2="15"></line>
							</svg>
						</a>
						<?php
					endif;
				endif;
				if ( function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() ) :
					$pix_review_url = pix_theme_get_review_url();
					if ( '' !== $pix_review_url ) :
						$pix_pending_count = pix_theme_get_pending_review_count();
						?>
						<a class="pix-icon-link pix-review-nav-link" href="<?php echo esc_url( $pix_review_url ); ?>" title="<?php esc_attr_e( 'Review Queue', 'pix-gallery' ); ?>" aria-label="<?php esc_attr_e( 'Review Queue', 'pix-gallery' ); ?>">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
								<rect x="9" y="3" width="6" height="4" rx="1"></rect>
								<path d="m9 14 2 2 4-4"></path>
							</svg>
							<span class="pix-review-count-badge" data-pix-review-count<?php echo $pix_pending_count <= 0 ? ' hidden' : ''; ?>><?php echo esc_html( (string) $pix_pending_count ); ?></span>
						</a>
						<?php
					endif;
				endif;
				$pix_bookmarks_url = pix_theme_get_bookmarks_url();
				if ( '' !== $pix_bookmarks_url ) :
					?>
					<a class="pix-icon-link" href="<?php echo esc_url( $pix_bookmarks_url ); ?>" title="<?php esc_attr_e( 'Bookmarks', 'pix-gallery' ); ?>" aria-label="<?php esc_attr_e( 'Bookmarks', 'pix-gallery' ); ?>">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
						</svg>
					</a>
				<?php endif; ?>
				<?php $pix_user = wp_get_current_user(); ?>
				<a class="pix-account-link is-logged-in" href="<?php echo esc_url( $pix_prefs_url ); ?>">
					<?php echo esc_html( $pix_user->display_name ); ?>
				</a>
			<?php else : ?>
				<a class="pix-account-link" href="<?php echo esc_url( $pix_login_url ); ?>">
					<?php esc_html_e( 'Sign In', 'pix-gallery' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
</header>

<main class="pix-main" id="main-content">
	<div class="pix-container">
