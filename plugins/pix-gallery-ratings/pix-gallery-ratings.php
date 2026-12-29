<?php
/**
 * Plugin Name:       Pix Gallery & Content Ratings
 * Plugin URI:        https://github.com/bherville/wp-extensions
 * Description:       Age rating (G through MA) and AI origin taxonomies, server-side query filtering, per-user profile preferences, and click-to-unblur controls for artwork galleries.
 * Version:           1.20.2
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Bherville
 * Update URI:        https://github.com/bherville/wp-extensions
 * Text Domain:       pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_RATINGS_VERSION', '1.20.2' );
define( 'PIX_RATINGS_FILE', __FILE__ );
define( 'PIX_RATINGS_DIR', plugin_dir_path( __FILE__ ) );
define( 'PIX_RATINGS_URL', plugin_dir_url( __FILE__ ) );

require_once PIX_RATINGS_DIR . 'includes/taxonomies.php';
require_once PIX_RATINGS_DIR . 'includes/taxonomy-tools.php';
require_once PIX_RATINGS_DIR . 'includes/user-preferences.php';
require_once PIX_RATINGS_DIR . 'includes/muted-filters.php';
require_once PIX_RATINGS_DIR . 'includes/cache.php';
require_once PIX_RATINGS_DIR . 'includes/cache-dashboard.php';
require_once PIX_RATINGS_DIR . 'includes/dashboard-widgets.php';
require_once PIX_RATINGS_DIR . 'includes/query-filter.php';
require_once PIX_RATINGS_DIR . 'includes/rest-guard.php';
require_once PIX_RATINGS_DIR . 'includes/image-optimization.php';
require_once PIX_RATINGS_DIR . 'includes/duplicate-detection.php';
require_once PIX_RATINGS_DIR . 'includes/search.php';
require_once PIX_RATINGS_DIR . 'includes/rendering.php';
require_once PIX_RATINGS_DIR . 'includes/admin-settings.php';
require_once PIX_RATINGS_DIR . 'includes/privacy.php';
require_once PIX_RATINGS_DIR . 'includes/generation-meta.php';
require_once PIX_RATINGS_DIR . 'includes/bookmarks.php';
require_once PIX_RATINGS_DIR . 'includes/collections.php';
require_once PIX_RATINGS_DIR . 'includes/roles-manager.php';
require_once PIX_RATINGS_DIR . 'includes/audit-log.php';
require_once PIX_RATINGS_DIR . 'includes/review-queue.php';
require_once PIX_RATINGS_DIR . 'includes/upload-page.php';
require_once PIX_RATINGS_DIR . 'includes/ai-reclassify.php';
require_once PIX_RATINGS_DIR . 'includes/abilities.php';
require_once PIX_RATINGS_DIR . 'includes/github-updater.php';

/**
 * Ensure a configured page option points to a valid page, optionally creating it on first activation.
 */
function pix_ratings_ensure_default_page( string $option_key, string $slug, string $title, string $shortcode, bool $create_if_missing = false ): int {
	$existing_id = absint( get_option( $option_key, 0 ) );
	if ( $existing_id > 0 ) {
		$status = get_post_status( $existing_id );
		if ( false !== $status && 'trash' !== $status ) {
			return $existing_id;
		}
	}

	$by_slug = get_page_by_path( $slug );
	if ( $by_slug instanceof WP_Post && 'trash' !== $by_slug->post_status ) {
		update_option( $option_key, (int) $by_slug->ID );
		return (int) $by_slug->ID;
	}

	if ( ! $create_if_missing ) {
		return 0;
	}

	$created_id = wp_insert_post(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => $title,
			'post_name'      => $slug,
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'post_content'   => "<!-- wp:shortcode -->\n[" . $shortcode . "]\n<!-- /wp:shortcode -->",
		)
	);

	if ( ! is_wp_error( $created_id ) && $created_id > 0 ) {
		update_option( $option_key, (int) $created_id );
		return (int) $created_id;
	}

	return 0;
}

/**
 * Activation handler: register taxonomies, seed default terms, create default pages, and flush rewrite rules.
 */
function pix_ratings_activate(): void {
	pix_register_taxonomies();
	pix_seed_default_terms();

	if ( false === get_option( 'pix_guest_max_rating' ) ) {
		add_option( 'pix_guest_max_rating', 'pg-13' );
	}
	if ( false === get_option( 'pix_default_user_max_rating' ) ) {
		add_option( 'pix_default_user_max_rating', 'pg-13' );
	}
	if ( false === get_option( 'pix_default_user_ma_mode' ) ) {
		add_option( 'pix_default_user_ma_mode', 'disabled' );
	}
	if ( false === get_option( 'pix_blur_radius' ) ) {
		add_option( 'pix_blur_radius', 24 );
	}
	if ( false === get_option( 'pix_enable_fragment_cache' ) ) {
		add_option( 'pix_enable_fragment_cache', '1' );
	}
	if ( false === get_option( 'pix_cache_generation' ) ) {
		add_option( 'pix_cache_generation', 1, '', true );
	}

	pix_sync_roles_and_caps();
	if ( function_exists( 'pix_audit_ensure_table' ) ) {
		pix_audit_ensure_table();
	}
	pix_ratings_ensure_default_page( 'pix_preferences_page_id', 'preferences', __( 'Content Preferences', 'pix-gallery-ratings' ), 'pix_content_preferences', true );
	pix_ratings_ensure_default_page( 'pix_bookmarks_page_id', 'bookmarks', __( 'Bookmarks', 'pix-gallery-ratings' ), 'pix_bookmarks', true );
	pix_ratings_ensure_default_page( 'pix_review_page_id', 'review', __( 'Review Queue', 'pix-gallery-ratings' ), 'pix_review_queue', true );
	pix_ratings_ensure_default_page( 'pix_upload_page_id', 'upload', __( 'Upload Artwork', 'pix-gallery-ratings' ), 'pix_upload_artwork', true );
	pix_ratings_ensure_default_page( 'pix_explore_page_id', 'explore', __( 'Explore', 'pix-gallery-ratings' ), 'pix_explore', true );

	update_option( 'pix_ratings_flush_rewrite', '1' );
	update_option( 'pix_ratings_version', PIX_RATINGS_VERSION );
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'pix_ratings_activate' );

/**
 * Deactivation handler: flush rewrite rules cleanly.
 */
function pix_ratings_deactivate(): void {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'pix_ratings_deactivate' );

/**
 * Ensure default terms exist and rewrite rules are flushed after install or version update.
 */
function pix_ratings_maybe_upgrade(): void {
	$installed_version = (string) get_option( 'pix_ratings_version', '' );
	$needs_flush       = '1' === (string) get_option( 'pix_ratings_flush_rewrite', '0' );

	if ( $installed_version !== PIX_RATINGS_VERSION ) {
		pix_seed_default_terms();
		pix_sync_roles_and_caps();
		if ( function_exists( 'pix_audit_ensure_table' ) ) {
			pix_audit_ensure_table();
		}
		pix_ratings_ensure_default_page( 'pix_preferences_page_id', 'preferences', __( 'Content Preferences', 'pix-gallery-ratings' ), 'pix_content_preferences', false );
		pix_ratings_ensure_default_page( 'pix_bookmarks_page_id', 'bookmarks', __( 'Bookmarks', 'pix-gallery-ratings' ), 'pix_bookmarks', false );
		pix_ratings_ensure_default_page( 'pix_review_page_id', 'review', __( 'Review Queue', 'pix-gallery-ratings' ), 'pix_review_queue', false );
		pix_ratings_ensure_default_page( 'pix_upload_page_id', 'upload', __( 'Upload Artwork', 'pix-gallery-ratings' ), 'pix_upload_artwork', version_compare( $installed_version, '1.15.0', '<' ) );
		pix_ratings_ensure_default_page( 'pix_explore_page_id', 'explore', __( 'Explore', 'pix-gallery-ratings' ), 'pix_explore', version_compare( $installed_version, '1.18.0', '<' ) );
		update_option( 'pix_ratings_version', PIX_RATINGS_VERSION );
		$needs_flush = true;
	}

	if ( $needs_flush ) {
		delete_option( 'pix_ratings_flush_rewrite' );
		flush_rewrite_rules();
	}
}
add_action( 'init', 'pix_ratings_maybe_upgrade', 20 );

/**
 * Safely read the active wp-admin ?page= slug (avoids fragile $hook matching when menu titles include pending badges).
 */
function pix_get_current_admin_page_slug(): string {
	if ( ! is_admin() ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
}

/**
 * Enqueue shared Review Queue app assets (used by both /review/ shortcode and wp-admin screen).
 */
function pix_enqueue_review_app_assets(): void {
	$in_admin = is_admin();

	wp_enqueue_style(
		'pix-ratings',
		PIX_RATINGS_URL . 'assets/pix-ratings.css',
		array(),
		PIX_RATINGS_VERSION
	);
	$blur_radius = max( 8, min( 60, (int) get_option( 'pix_blur_radius', 24 ) ) );
	$inline_css  = ':root { --pix-blur-radius: ' . $blur_radius . 'px; }';
	if ( function_exists( 'pix_get_dynamic_taxonomy_badge_css' ) ) {
		$inline_css .= "\n" . pix_get_dynamic_taxonomy_badge_css();
	}
	wp_add_inline_style( 'pix-ratings', $inline_css );

	wp_enqueue_script(
		'pix-autocomplete',
		PIX_RATINGS_URL . 'assets/pix-autocomplete.js',
		array(),
		PIX_RATINGS_VERSION,
		true
	);
	wp_localize_script(
		'pix-autocomplete',
		'pixAutocompleteConfig',
		array(
			'suggestUrl' => esc_url_raw( rest_url( 'pix/v1/terms/suggest' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
		)
	);

	wp_enqueue_style(
		'pix-review',
		PIX_RATINGS_URL . 'assets/pix-review.css',
		array( 'pix-ratings' ),
		PIX_RATINGS_VERSION
	);

	wp_enqueue_script(
		'pix-review',
		PIX_RATINGS_URL . 'assets/pix-review.js',
		array(),
		PIX_RATINGS_VERSION,
		true
	);

	$prefs           = pix_get_effective_prefs();
	$effective_agent = pix_get_effective_ai_agent( get_current_user_id() );
	$supported_list  = array();
	foreach ( pix_get_registered_ai_providers() as $prov ) {
		if ( ! empty( $prov['supported'] ) ) {
			$supported_list[] = array(
				'id'    => $prov['id'],
				'label' => $prov['label'],
			);
		}
	}

	wp_localize_script(
		'pix-review',
		'pixReviewConfig',
		array(
			'restBase'        => esc_url_raw( rest_url( 'pix/v1/review' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'homeUrl'         => esc_url_raw( home_url( '/' ) ),
			'reviewUrl'       => esc_url_raw( $in_admin ? admin_url( 'admin.php?page=pix-gallery-review' ) : pix_get_review_page_url() ),
			'isAdmin'         => $in_admin,
			'adminPendingUrl' => esc_url_raw( admin_url( 'edit.php?post_status=pending&post_type=post' ) ),
			'connectorsUrl'   => esc_url_raw( admin_url( 'admin.php?page=pix-gallery-ratings' ) ),
			'defaultBlurMa'   => ( 'blur' === $prefs['ma_mode'] ),
			'canUseAi'        => pix_current_user_can_use_ai(),
			'aiAvailable'     => $effective_agent['available'] && pix_current_user_can_use_ai(),
			'aiProvider'      => $effective_agent,
			'aiProviders'     => $supported_list,
			'aiWarnMinRating' => pix_get_ai_warn_min_rating(),
			'aiWarnSlugs'     => pix_get_ai_warn_rating_slugs(),
			'initialQueue'    => pix_query_review_queue( array( 'order' => 'asc', 'per_page' => 50, 'page' => 1 ) ),
		)
	);
}

/**
 * Enqueue shared Upload Artwork app assets (used by both /upload/ shortcode and wp-admin screen).
 */
function pix_enqueue_upload_app_assets(): void {
	$in_admin = is_admin();

	wp_enqueue_style(
		'pix-ratings',
		PIX_RATINGS_URL . 'assets/pix-ratings.css',
		array(),
		PIX_RATINGS_VERSION
	);

	wp_enqueue_script(
		'pix-autocomplete',
		PIX_RATINGS_URL . 'assets/pix-autocomplete.js',
		array(),
		PIX_RATINGS_VERSION,
		true
	);
	wp_localize_script(
		'pix-autocomplete',
		'pixAutocompleteConfig',
		array(
			'suggestUrl' => esc_url_raw( rest_url( 'pix/v1/terms/suggest' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
		)
	);

	wp_enqueue_style(
		'pix-upload',
		PIX_RATINGS_URL . 'assets/pix-upload.css',
		array( 'pix-ratings' ),
		PIX_RATINGS_VERSION
	);

	wp_enqueue_script(
		'pix-upload',
		PIX_RATINGS_URL . 'assets/pix-upload.js',
		array(),
		PIX_RATINGS_VERSION,
		true
	);

	wp_localize_script(
		'pix-upload',
		'pixUploadConfig',
		array(
			'uploadUrl'          => esc_url_raw( rest_url( 'pix/v1/upload' ) ),
			'duplicatesCheckUrl' => esc_url_raw( rest_url( 'pix/v1/duplicates/check' ) ),
			'nonce'              => wp_create_nonce( 'wp_rest' ),
			'homeUrl'            => esc_url_raw( home_url( '/' ) ),
			'reviewUrl'          => esc_url_raw( $in_admin ? admin_url( 'admin.php?page=pix-gallery-review' ) : pix_get_review_page_url() ),
			'isAdmin'            => $in_admin,
			'options'            => pix_get_upload_form_options(),
		)
	);
}

/**
 * Enqueue shared Roles & Permissions Manager assets (used by both /roles/ shortcode and wp-admin screen).
 */
function pix_enqueue_roles_app_assets(): void {
	wp_enqueue_style(
		'pix-ratings',
		PIX_RATINGS_URL . 'assets/pix-ratings.css',
		array(),
		PIX_RATINGS_VERSION
	);

	wp_enqueue_style(
		'pix-roles',
		PIX_RATINGS_URL . 'assets/pix-roles.css',
		array( 'pix-ratings' ),
		PIX_RATINGS_VERSION
	);

	wp_enqueue_script(
		'pix-roles',
		PIX_RATINGS_URL . 'assets/pix-roles.js',
		array(),
		PIX_RATINGS_VERSION,
		true
	);

	wp_localize_script(
		'pix-roles',
		'pixRolesConfig',
		array(
			'restBase'      => esc_url_raw( rest_url( 'pix/v1/roles' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'homeUrl'       => esc_url_raw( home_url( '/' ) ),
			'adminUsersUrl' => esc_url_raw( admin_url( 'users.php' ) ),
			'settingsUrl'   => esc_url_raw( admin_url( 'admin.php?page=pix-gallery-ratings' ) ),
			'initialState'  => pix_build_roles_manager_state(),
		)
	);
}

/**
 * Enqueue front-end styles and vanilla JS for blur/unblur interactions and preferences UI.
 */
function pix_ratings_enqueue_assets(): void {
	wp_enqueue_style(
		'pix-ratings',
		PIX_RATINGS_URL . 'assets/pix-ratings.css',
		array(),
		PIX_RATINGS_VERSION
	);

	$blur_radius = max( 8, min( 60, (int) get_option( 'pix_blur_radius', 24 ) ) );
	$inline_css  = ':root { --pix-blur-radius: ' . $blur_radius . 'px; }';
	if ( function_exists( 'pix_get_dynamic_taxonomy_badge_css' ) ) {
		$inline_css .= "\n" . pix_get_dynamic_taxonomy_badge_css();
	}
	wp_add_inline_style( 'pix-ratings', $inline_css );

	wp_enqueue_script(
		'pix-ratings',
		PIX_RATINGS_URL . 'assets/pix-ratings.js',
		array(),
		PIX_RATINGS_VERSION,
		true
	);

	if ( is_user_logged_in() ) {
		wp_enqueue_script(
			'pix-autocomplete',
			PIX_RATINGS_URL . 'assets/pix-autocomplete.js',
			array(),
			PIX_RATINGS_VERSION,
			true
		);
		wp_localize_script(
			'pix-autocomplete',
			'pixAutocompleteConfig',
			array(
				'suggestUrl' => esc_url_raw( rest_url( 'pix/v1/terms/suggest' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	wp_localize_script(
		'pix-ratings',
		'pixRatingsData',
		array(
			'toggleUrl'            => esc_url_raw( rest_url( 'pix/v1/bookmarks/toggle' ) ),
			'collectionsUrl'       => esc_url_raw( rest_url( 'pix/v1/collections' ) ),
			'collectionsAssignUrl' => esc_url_raw( rest_url( 'pix/v1/collections/assign' ) ),
			'nonce'                => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'isLoggedIn'           => is_user_logged_in(),
			'loginUrl'             => wp_login_url( is_singular() ? get_permalink() : home_url( '/' ) ),
			'bookmarkedIds'        => is_user_logged_in() ? pix_get_user_bookmarks() : array(),
			'collections'          => ( is_user_logged_in() && function_exists( 'pix_get_user_collections' ) )
				? array_map( 'pix_serialize_collection', pix_get_user_collections() )
				: array(),
		)
	);

	if ( pix_is_review_queue_page() && pix_current_user_can_approve() ) {
		pix_enqueue_review_app_assets();
	}

	if ( function_exists( 'pix_is_upload_page' ) && pix_is_upload_page() && function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() ) {
		pix_enqueue_upload_app_assets();
	}
}
add_action( 'wp_enqueue_scripts', 'pix_ratings_enqueue_assets' );

/**
 * Enqueue unified wp-admin styling and embedded app assets across all Pix Gallery admin screens.
 */
function pix_ratings_admin_enqueue_assets( string $hook ): void {
	$page           = pix_get_current_admin_page_slug();
	$pix_pages      = array(
		'pix-gallery',
		'pix-gallery-ratings',
		'pix-gallery-theme',
		'pix-gallery-cache',
		'pix-gallery-taxonomy-tools',
		'pix-gallery-audit-log',
		'pix-gallery-upload',
		'pix-gallery-review',
		'pix-gallery-roles',
	);
	$is_pix_page    = in_array( $page, $pix_pages, true );
	$is_wp_ctx_page = in_array( $hook, array( 'edit.php', 'profile.php', 'user-edit.php' ), true );

	if ( ! $is_pix_page && ! $is_wp_ctx_page ) {
		return;
	}

	wp_enqueue_style(
		'pix-ratings-admin',
		PIX_RATINGS_URL . 'assets/pix-ratings.css',
		array(),
		PIX_RATINGS_VERSION
	);
	$blur_radius = max( 8, min( 60, (int) get_option( 'pix_blur_radius', 24 ) ) );
	$inline_css  = ':root { --pix-blur-radius: ' . $blur_radius . 'px; }';
	if ( function_exists( 'pix_get_dynamic_taxonomy_badge_css' ) ) {
		$inline_css .= "\n" . pix_get_dynamic_taxonomy_badge_css();
	}
	wp_add_inline_style( 'pix-ratings-admin', $inline_css );

	if ( in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
		wp_enqueue_script(
			'pix-autocomplete',
			PIX_RATINGS_URL . 'assets/pix-autocomplete.js',
			array(),
			PIX_RATINGS_VERSION,
			true
		);
		wp_localize_script(
			'pix-autocomplete',
			'pixAutocompleteConfig',
			array(
				'suggestUrl' => esc_url_raw( rest_url( 'pix/v1/terms/suggest' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	if ( ! $is_pix_page ) {
		return;
	}

	$ui_deps = array( 'pix-ratings-admin' );

	if ( 'pix-gallery-upload' === $page && function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() ) {
		pix_enqueue_upload_app_assets();
		$ui_deps[] = 'pix-upload';
	} elseif ( 'pix-gallery-review' === $page && function_exists( 'pix_current_user_can_approve' ) && pix_current_user_can_approve() ) {
		pix_enqueue_review_app_assets();
		$ui_deps[] = 'pix-review';
	} elseif ( 'pix-gallery-roles' === $page && function_exists( 'pix_current_user_can_manage_roles' ) && pix_current_user_can_manage_roles() ) {
		pix_enqueue_roles_app_assets();
		$ui_deps[] = 'pix-roles';
	}

	if ( ! wp_style_is( 'pix-admin-ui', 'enqueued' ) && ! wp_style_is( 'pix-admin-ui', 'registered' ) ) {
		wp_enqueue_style(
			'pix-admin-ui',
			PIX_RATINGS_URL . 'assets/pix-admin-ui.css',
			$ui_deps,
			PIX_RATINGS_VERSION
		);
	}
}
add_action( 'admin_enqueue_scripts', 'pix_ratings_admin_enqueue_assets', 20 );

/**
 * Add a quick Settings link on the Plugins list screen.
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function pix_ratings_plugin_action_links( array $links ): array {
	$settings_url = admin_url( 'admin.php?page=pix-gallery-ratings' );
	array_unshift(
		$links,
		'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'pix-gallery-ratings' ) . '</a>'
	);
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'pix_ratings_plugin_action_links' );
