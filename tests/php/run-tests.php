<?php
/**
 * Zero-dependency PHP unit & static-safety test suite for Pix Gallery.
 * Run with: php tests/php/run-tests.php
 */

declare( strict_types=1 );

require __DIR__ . '/wp-stubs.php';

$root   = dirname( __DIR__, 2 );
$plugin = $root . '/plugins/pix-gallery-ratings';
$theme  = $root . '/themes/pix-gallery';

require_once $plugin . '/includes/taxonomies.php';
require_once $plugin . '/includes/taxonomy-tools.php';
require_once $plugin . '/includes/rendering.php';
require_once $plugin . '/includes/user-preferences.php';
require_once $plugin . '/includes/muted-filters.php';
require_once $plugin . '/includes/cache.php';
require_once $plugin . '/includes/query-filter.php';
require_once $plugin . '/includes/bookmarks.php';
require_once $plugin . '/includes/collections.php';
require_once $plugin . '/includes/duplicate-detection.php';
require_once $plugin . '/includes/roles-manager.php';
require_once $plugin . '/includes/abilities.php';

$passed = 0;
$failed = 0;

function t_assert( bool $cond, string $name, string $detail = '' ): void {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
		echo "  [PASS] {$name}\n";
	} else {
		++$failed;
		echo "  [FAIL] {$name}" . ( '' !== $detail ? " — {$detail}" : '' ) . "\n";
	}
}

function reset_fixtures(): void {
	$GLOBALS['__wp_options']   = array(
		'pix_guest_max_rating'        => 'pg-13',
		'pix_default_user_max_rating' => 'pg-13',
		'pix_default_user_ma_mode'    => 'disabled',
		'pix_enable_fragment_cache'   => '1',
		'pix_cache_generation'        => 1,
		'posts_per_page'              => 20,
	);
	$GLOBALS['__wp_user_meta'] = array();
	$GLOBALS['__wp_post_meta'] = array();
	$GLOBALS['__wp_posts']     = array();
	$GLOBALS['__wp_terms']     = array();
	$GLOBALS['__wp_obj_terms'] = array();
	$GLOBALS['__wp_cache']     = array();
	$GLOBALS['__wp_abilities'] = array();
	$GLOBALS['__wp_user_id']   = 0;
	$GLOBALS['__wp_caps']      = array();
	$GLOBALS['__wp_users']     = array( 1 => new WP_User( 1, 'alice', 'Alice' ) );
	$GLOBALS['__wp_cache_gen_bumped_once'] = false;
	$GLOBALS['pix_cache_gen_bumped_once']  = false;
	unset( $GLOBALS['pix_cache_gen_memo'], $GLOBALS['pix_cache_cfg_memo'] );
	pix_reset_prefs_memo();

	$GLOBALS['__wp_terms']['post_tag']['gore']   = new WP_Term( 10, 'Gore', 'gore', 'post_tag', 3 );
	$GLOBALS['__wp_terms']['category']['horror'] = new WP_Term( 20, 'Horror', 'horror', 'category', 2 );

	$GLOBALS['__wp_posts'][101] = new WP_Post( array( 'ID' => 101, 'post_title' => 'Safe Art', 'post_status' => 'publish' ) );
	$GLOBALS['__wp_posts'][102] = new WP_Post( array( 'ID' => 102, 'post_title' => 'Explicit Art', 'post_status' => 'publish' ) );
	$GLOBALS['__wp_posts'][103] = new WP_Post( array( 'ID' => 103, 'post_title' => 'Muted Tag Art', 'post_status' => 'publish' ) );

	$GLOBALS['__wp_obj_terms'][101]['age_rating'] = array( new WP_Term( 1, 'G', 'g', 'age_rating' ) );
	$GLOBALS['__wp_obj_terms'][102]['age_rating'] = array( new WP_Term( 2, 'MA', 'ma', 'age_rating' ) );
	$GLOBALS['__wp_obj_terms'][103]['age_rating'] = array( new WP_Term( 3, 'PG', 'pg', 'age_rating' ) );
	$GLOBALS['__wp_obj_terms'][103]['post_tag']   = array( $GLOBALS['__wp_terms']['post_tag']['gore'] );
}

echo "\n1. Ratings & Muted Filters\n";
reset_fixtures();
$GLOBALS['__wp_options']['pix_guest_max_rating'] = 'ma';
t_assert( 'r' === pix_get_guest_max_rating(), 'Guest ceiling capped at R even if option set to MA' );
$GLOBALS['__wp_options']['pix_guest_max_rating'] = 'pg-13';
$guest_prefs = pix_get_effective_prefs( 0 );
t_assert( ! in_array( 'ma', $guest_prefs['allowed_ratings'], true ), 'Guest cannot view MA' );
t_assert( ! in_array( 'ma-scat', $guest_prefs['allowed_ratings'], true ), 'Guest cannot view MA-Scat' );
t_assert( pix_can_view_post( 101, 0 ), 'Guest can view G artwork' );
t_assert( ! pix_can_view_post( 102, 0 ), 'Guest cannot view MA artwork' );

$norm = pix_normalize_rating_prefs( 'pg', 'blur', 'ma_mode' );
t_assert( 'ma' === $norm['max_rating'] && 'blur' === $norm['ma_mode'], 'Normalization lifts max_rating to MA when ma_mode=blur' );
$norm2 = pix_normalize_rating_prefs( 'pg-13', 'show', 'max_rating' );
t_assert( 'pg-13' === $norm2['max_rating'] && 'disabled' === $norm2['ma_mode'], 'Normalization disables MA when max_rating priority below MA' );

// Muted tags hide vs blur.
$GLOBALS['__wp_user_id'] = 1;
pix_save_user_muted_prefs( 1, 'Gore', array(), 'hide' );
t_assert( ! pix_can_view_post( 103, 1 ), 'Muted tag in hide mode hides matching post' );
t_assert( ! pix_should_blur_post( 103, 1 ), 'Muted tag in hide mode does not set blur' );
pix_save_user_muted_prefs( 1, 'gore', array(), 'blur' );
t_assert( pix_can_view_post( 103, 1 ), 'Muted tag in blur mode keeps post viewable' );
t_assert( pix_should_blur_post( 103, 1 ), 'Muted tag in blur mode blurs matching post' );

// Explicit ?rating=ma blocked for guests.
$GLOBALS['__wp_user_id'] = 0;
pix_reset_prefs_memo();
$_GET['rating'] = 'ma';
$clauses = pix_build_rating_tax_clauses( true );
$blocked = false;
foreach ( $clauses as $c ) {
	if ( ( $c['taxonomy'] ?? '' ) === 'age_rating' && ( $c['terms'] ?? array() ) === array( '__pix_blocked__' ) ) {
		$blocked = true;
	}
}
t_assert( $blocked, 'Guest ?rating=ma produces __pix_blocked__ tax clause' );
unset( $_GET['rating'] );

echo "\n2. REST Guard & Leak Prevention\n";
reset_fixtures();
$req   = new WP_REST_Request( 'GET', '/wp/v2/posts/102' );
$guard = pix_guard_single_rest_post_request( null, array(), $req );
t_assert( is_wp_error( $guard ) && 403 === ( $guard->get_error_data()['status'] ?? 0 ), 'Single REST GET blocks MA artwork for guest with 403' );
$rest_args = pix_filter_rest_post_query( array(), new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
t_assert( ! empty( $rest_args['tax_query'] ), 'REST posts query injects NOT IN tax_query for guest' );
$sm_args = pix_filter_sitemap_posts_query_args( array(), 'post' );
t_assert( ! empty( $sm_args['tax_query'] ), 'Sitemap posts query excludes explicit & above-guest ratings' );
t_assert( pix_is_post_preview_restricted( 102 ), 'OG preview restricted on MA artwork' );
t_assert( ! pix_is_post_preview_restricted( 101 ), 'OG preview allowed on G artwork' );

echo "\n3. Cache Bucket Isolation & Invalidation\n";
reset_fixtures();
$b_guest = pix_get_viewer_cache_bucket( 0, false );
$GLOBALS['__wp_user_id'] = 1;
$b_user = pix_get_viewer_cache_bucket( 1, false );
t_assert( $b_guest !== $b_user, 'Guest and logged-in user have distinct cache buckets' );
pix_save_user_muted_prefs( 1, 'gore', array(), 'hide' );
$b_muted_hide = pix_get_viewer_cache_bucket( 1, false );
t_assert( $b_muted_hide !== $b_user, 'Muted tag changes viewer cache bucket' );
pix_save_user_muted_prefs( 1, 'gore', array(), 'blur' );
$b_muted_blur = pix_get_viewer_cache_bucket( 1, false );
t_assert( $b_muted_blur !== $b_muted_hide, 'Mute mode hide vs blur changes viewer cache bucket' );
$gen_before = pix_get_cache_generation();
$gen_after  = pix_bump_cache_generation( true, 'unit-test' );
t_assert( $gen_after === $gen_before + 1, 'Manual cache purge increments generation atomically' );

echo "\n4. Roles, Capabilities & PHP 8.3 REST permission_callback Safety\n";
reset_fixtures();
$all_caps = array();
foreach ( pix_get_builtin_capability_groups() as $g ) {
	foreach ( $g['capabilities'] as $c ) {
		$all_caps[] = $c['slug'];
	}
}
t_assert( in_array( 'pix_upload_artworks', $all_caps, true ), 'Built-in caps include pix_upload_artworks' );
t_assert( in_array( 'pix_view_audit_log', $all_caps, true ), 'Built-in caps include pix_view_audit_log' );
t_assert( 4 === PIX_ROLES_SCHEMA_VERSION, 'PIX_ROLES_SCHEMA_VERSION bumped to 4' );

// Static check: ensure no register_rest_route passes a string permission_callback whose target takes non-WP_REST_Request arg #1.
$php_files = array_merge(
	glob( $plugin . '/includes/*.php' ) ?: array(),
	glob( $theme . '/inc/*.php' ) ?: array()
);
$bad_callbacks = array();
foreach ( $php_files as $file ) {
	$src = (string) file_get_contents( $file );
	if ( preg_match_all( "/'permission_callback'\s*=>\s*'([a-zA-Z0-9_]+)'/", $src, $m ) ) {
		foreach ( $m[1] as $fn ) {
			if ( function_exists( $fn ) ) {
				$rf     = new ReflectionFunction( $fn );
				$params = $rf->getParameters();
				if ( ! empty( $params ) ) {
					$type = $params[0]->getType();
					$name = $type instanceof ReflectionNamedType ? $type->getName() : '';
					if ( 'WP_REST_Request' !== $name ) {
						$bad_callbacks[] = basename( $file ) . ':' . $fn . '(' . $name . ')';
					}
				}
			}
		}
	}
}
t_assert( empty( $bad_callbacks ), 'No string REST permission_callback with non-WP_REST_Request arg #1', implode( ', ', $bad_callbacks ) );

echo "\n5. WordPress Abilities API & MCP Schema Compliance\n";
reset_fixtures();
pix_register_abilities();
$abilities = $GLOBALS['__wp_abilities'];
t_assert( 12 === count( $abilities ), 'All 12 pix/* abilities registered (got ' . count( $abilities ) . ')' );
t_assert( isset( $abilities['pix/get-audit-log'] ), 'pix/get-audit-log ability is registered' );
$schema_errors = array();
foreach ( $abilities as $slug => $cfg ) {
	if ( empty( $cfg['meta']['show_in_rest'] ) ) {
		$schema_errors[] = "{$slug}: missing meta.show_in_rest";
	}
	if ( empty( $cfg['meta']['mcp']['public'] ) ) {
		$schema_errors[] = "{$slug}: missing meta.mcp.public";
	}
	$schema   = $cfg['input_schema'] ?? array();
	$required = $schema['required'] ?? array();
	if ( empty( $required ) && ! array_key_exists( 'default', $schema ) ) {
		$schema_errors[] = "{$slug}: missing default=>[] on optional/no-input schema";
	}
}
t_assert( empty( $schema_errors ), 'All 12 abilities satisfy REST, MCP, and default-empty-input schema rules', implode( '; ', $schema_errors ) );

echo "\n6. Duplicate Detection dHash & Named Collections\n";
reset_fixtures();
t_assert( 0 === pix_dhash_hamming_distance( '0000000000000000', '0000000000000000' ), 'Identical dHash distance is 0' );
t_assert( 1 === pix_dhash_hamming_distance( '0000000000000000', '0000000000000001' ), 'Single-bit dHash distance is 1' );
t_assert( 8 === pix_dhash_hamming_distance( '00000000000000ff', '0000000000000000' ), 'Single-byte dHash distance is 8' );
t_assert( 64 === pix_dhash_hamming_distance( 'ffffffffffffffff', '0000000000000000' ), 'Inverted dHash distance is 64' );
t_assert( 64 === pix_dhash_hamming_distance( 'short', '0000000000000000' ), 'Invalid dHash returns 64' );

$GLOBALS['__wp_user_id'] = 1;
$col = pix_create_user_collection( 1, 'Favorites', 'Best pieces', true );
t_assert( is_array( $col ) && ! empty( $col['share_token'] ), 'Create public collection mints share token' );
$resolved = pix_resolve_shared_collection( (string) $col['share_token'] );
t_assert( is_array( $resolved ) && 'Favorites' === $resolved['name'], 'Shared collection resolves via O(1) index' );
$assigned = pix_set_post_collections( 1, 101, array( (string) $col['id'] ) );
t_assert( is_array( $assigned ) && true === $assigned['bookmarked'], 'Assigning to collection auto-bookmarks post' );
$updated = pix_update_user_collection( 1, (string) $col['id'], array( 'is_public' => false ) );
t_assert( is_array( $updated ) && null === pix_resolve_shared_collection( (string) $col['share_token'] ), 'Disabling share revokes token immediately' );
t_assert( pix_delete_user_collection( 1, (string) $col['id'] ), 'Deleting collection succeeds' );

echo "\n7. Unified WP-Admin Access Contract\n";
$admin_settings_src = (string) file_get_contents( $plugin . '/includes/admin-settings.php' );
$plugin_main_src    = (string) file_get_contents( $plugin . '/pix-gallery-ratings.php' );
$upload_src         = (string) file_get_contents( $plugin . '/includes/upload-page.php' );
$review_src         = (string) file_get_contents( $plugin . '/includes/review-queue.php' );
$roles_src          = (string) file_get_contents( $plugin . '/includes/roles-manager.php' );
t_assert( str_contains( $plugin_main_src, 'function pix_get_current_admin_page_slug' ), 'pix_get_current_admin_page_slug helper exists' );
t_assert( ! str_contains( $admin_settings_src, 'pix_register_admin_frontend_shortcuts' ), 'Legacy front-end submenu shortcut hack removed' );
t_assert( str_contains( $upload_src, 'function pix_render_upload_admin_page' ), 'Native Upload Artwork admin page exists' );
t_assert( str_contains( $review_src, 'function pix_render_review_admin_page' ), 'Native Review Queue admin page exists' );
t_assert( str_contains( $roles_src, 'function pix_render_roles_admin_page' ), 'Native Roles & Permissions admin page exists' );
t_assert( ! function_exists( 'pix_render_role_manager_shortcode' ), 'Front-end [pix_role_manager] shortcode removed' );
t_assert( ! function_exists( 'pix_is_role_manager_page' ), 'Front-end pix_is_role_manager_page helper removed' );
$cache_dash_src = (string) file_get_contents( $plugin . '/includes/cache-dashboard.php' );
$widgets_src    = (string) file_get_contents( $plugin . '/includes/dashboard-widgets.php' );
t_assert( str_contains( $admin_settings_src, "return 'edit_theme_options';" ), 'pix_get_admin_menu_capability allows edit_theme_options' );
t_assert( str_contains( $cache_dash_src, 'option_page_capability_pix_cache_settings_group' ) && str_contains( $cache_dash_src, 'pix_current_user_can_manage_cache' ), 'Cache Dashboard allows edit_theme_options consistently' );
t_assert( str_contains( $upload_src, '! pix_current_user_can_upload()' ) && str_contains( $review_src, '! pix_current_user_can_approve()' ), 'Upload and Review submenus match render capability checks' );
t_assert( str_contains( $roles_src, "\$role->add_cap( 'read' );" ) && str_contains( $roles_src, "current_user_can( 'list_users' )" ), 'Role Manager enforces read on wp-admin roles and gates users.php link' );
t_assert( str_contains( $widgets_src, 'pix_current_user_can_manage_roles' ) && str_contains( $widgets_src, 'pix_current_user_can_view_audit_log' ), 'Dashboard Overview widget includes delegated Role/Audit capabilities' );
$wp_core_caps = pix_get_wp_core_post_capabilities();
$has_eto_cap  = false;
foreach ( $wp_core_caps as $cap_def ) {
	if ( 'edit_theme_options' === ( $cap_def['slug'] ?? '' ) && ! empty( $cap_def['admin_only'] ) ) {
		$has_eto_cap = true;
		break;
	}
}
$theme_dw_src   = (string) file_get_contents( $theme . '/inc/dashboard-widgets.php' );
$theme_menu_src = (string) file_get_contents( $theme . '/inc/admin-menu.php' );
t_assert( $has_eto_cap, 'Role Manager exposes edit_theme_options as admin_only' );
t_assert( str_contains( $roles_src, "'edit_theme_options' === \$cap_slug && ! \$can_admin" ) && str_contains( $roles_src, "array( 'pix_manage_roles', 'edit_theme_options' )" ), 'Role Manager blocks non-admins from mutating or cloning edit_theme_options' );
t_assert( str_contains( $admin_settings_src, "current_user_can( 'switch_themes' )" ), 'Overview gates Manage Themes button on switch_themes' );
t_assert( str_contains( $theme_dw_src, "\$can_edit_posts = current_user_can( 'edit_posts' );" ), 'Standalone theme Dashboard widget gates edit.php links on edit_posts' );
t_assert( str_contains( $theme_menu_src, "current_user_can( 'activate_plugins' )" ) && str_contains( $theme_menu_src, "current_user_can( 'manage_options' )" ), 'Standalone theme Overview gates plugins.php and options-reading.php links' );
$review_js_src = (string) file_get_contents( $plugin . '/assets/pix-review.js' );
t_assert( str_contains( $review_src, "'/review/bulk-update'" ) && str_contains( $review_src, 'function pix_rest_review_bulk_update' ), 'Review Queue registers /review/bulk-update REST endpoint' );
t_assert( str_contains( $review_js_src, "'/bulk-update'" ) && str_contains( $review_js_src, 'renderBulkEditorPanel' ), 'Review Queue JS renders Bulk Edit panel wired to /bulk-update' );
t_assert( file_exists( $plugin . '/assets/pix-admin-ui.css' ) && file_exists( $theme . '/assets/css/pix-admin-ui.css' ), 'Shared pix-admin-ui.css exists in both plugin and theme' );

echo "\n8. Dynamic Rating & Origin Taxonomies\n";
reset_fixtures();
$GLOBALS['__wp_term_meta'] = array();
pix_reset_taxonomy_memos();
$t_g = new WP_Term( 3, 'G', 'g', 'age_rating', 0 );
$t_ma = new WP_Term( 8, 'MA', 'ma', 'age_rating', 4 );
$t_ext = new WP_Term( 63, 'MA-Extreme', 'ma-extreme', 'age_rating', 1 );
$GLOBALS['__wp_terms']['age_rating'] = array( 'g' => $t_g, 'ma' => $t_ma, 'ma-extreme' => $t_ext );
$GLOBALS['__wp_term_meta'][63] = array(
	'_pix_rating_level'    => 6,
	'_pix_rating_explicit' => '1',
	'_pix_rating_color'    => '#881337',
);
$dyn_levels = pix_get_rating_levels();
t_assert( isset( $dyn_levels['ma-extreme'] ) && 'MA-Extreme' === $dyn_levels['ma-extreme']['label'], 'Live renamed term MA-Extreme appears in pix_get_rating_levels()' );
t_assert( ! isset( $dyn_levels['ma-scat'] ), 'Old hardcoded ma-scat slug does not appear when renamed live' );
t_assert( 6 === (int) $dyn_levels['ma-extreme']['level'] && pix_is_explicit_rating( 'ma-extreme' ), 'Renamed MA-Extreme retains level 6 and explicit flag' );
$dyn_css = pix_get_dynamic_taxonomy_badge_css();
t_assert( str_contains( $dyn_css, '.pix-rating-ma-extreme{background:#881337;}' ), 'Dynamic badge CSS includes .pix-rating-ma-extreme' );
$GLOBALS['__wp_user_id'] = 1;
$GLOBALS['__wp_user_meta'][1]['pix_max_rating'] = 'ma-extreme';
$GLOBALS['__wp_user_meta'][1]['pix_ma_mode']    = 'blur';
$GLOBALS['__wp_obj_terms'][501]['age_rating']   = array( $t_ext );
pix_reset_prefs_memo();
$blur_html = pix_wrap_blur_html( '<img src="x.png" alt="x" />', 501, 'card' );
t_assert( str_contains( $blur_html, 'MA-Extreme · Explicit' ) && ! str_contains( $blur_html, 'MA-Scat' ), 'Blur overlay uses live MA-Extreme label (no hardcoded MA-Scat)' );
pix_reset_taxonomy_memos();

require_once $plugin . '/includes/ai-reclassify.php';
$google_models = pix_get_google_preferred_models();
t_assert( ! empty( $google_models ) && ! in_array( 'gemini-4-argon', $google_models, true ) && 'gemini-3-flash-preview' === $google_models[0], 'Google AI preference avoids deprecated gemini-4-argon and prioritizes gemini-3-flash-preview' );
$GLOBALS['__wp_options']['pix_google_ai_model'] = 'gemini-3.5-flash-lite';
$google_override = pix_get_google_preferred_models();
t_assert( 'gemini-3.5-flash-lite' === $google_override[0], 'pix_google_ai_model option overrides primary Gemini model' );
unset( $GLOBALS['__wp_options']['pix_google_ai_model'] );
$ai_reclassify_src = (string) file_get_contents( $plugin . '/includes/ai-reclassify.php' );
t_assert( ! str_contains( $ai_reclassify_src, "method_exists( \$builder, 'using_model_preference' )" ), 'ai-reclassify does not guard __call() using_model_preference with method_exists()' );
t_assert( pix_is_retryable_ai_model_error( 'This model models/gemini-4-argon is no longer available to new users. Please update your code to use models/gemini-4-carbon' ), 'Detects deprecated Gemini 404 as retryable' );
t_assert( 'gemini-4-carbon' === pix_extract_suggested_model_from_error( 'Please update your code to use models/gemini-4-carbon for the latest features' ), 'Extracts suggested replacement model from Google 404 message' );
$single_src = (string) file_get_contents( $theme . '/single.php' );
t_assert( str_contains( $single_src, "'' !== \$gen_meta['prompt'] ? ' open' : ''" ), 'Single artwork view expands Generation Details by default when positive prompt exists' );
t_assert( str_contains( $review_js_src, 'pix-review-card-prompt' ), 'Review Queue Bulk Grid cards render positive prompt preview' );

echo "\n9. Header MA+ Toggle & Explore Cover Censoring\n";
reset_fixtures();
$GLOBALS['__wp_term_meta'] = array();
pix_reset_taxonomy_memos();
$t_g2   = new WP_Term( 3, 'G', 'g', 'age_rating', 1 );
$t_r2   = new WP_Term( 7, 'R', 'r', 'age_rating', 0 );
$t_ma2  = new WP_Term( 8, 'MA', 'ma', 'age_rating', 2 );
$t_ext2 = new WP_Term( 63, 'MA-Extreme', 'ma-extreme', 'age_rating', 1 );
$GLOBALS['__wp_terms']['age_rating'] = array( 'g' => $t_g2, 'r' => $t_r2, 'ma' => $t_ma2, 'ma-extreme' => $t_ext2 );
$GLOBALS['__wp_term_meta'][63] = array( '_pix_rating_level' => 6, '_pix_rating_explicit' => '1', '_pix_rating_color' => '#881337' );
$GLOBALS['__wp_user_id'] = 1;
pix_save_user_preferences( 1, 'ma-extreme', 'show', 'all' );
t_assert( 'ma-extreme' === pix_get_effective_prefs( 1 )['max_rating'], 'Initial explicit ceiling set to ma-extreme' );
pix_save_user_preferences( 1, 'ma-extreme', 'disabled', 'all' );
t_assert( 'r' === pix_get_effective_prefs( 1 )['max_rating'] && 'disabled' === pix_get_effective_prefs( 1 )['ma_mode'], 'Disabling MA+ downgrades max_rating to r' );
pix_save_user_preferences( 1, 'r', 'blur', 'all' );
t_assert( 'ma-extreme' === pix_get_effective_prefs( 1 )['max_rating'] && 'blur' === pix_get_effective_prefs( 1 )['ma_mode'], 'Re-enabling MA+ restores previous ma-extreme ceiling' );

// Explore directory cover selection & censoring.
$GLOBALS['__wp_cache'] = array();
$GLOBALS['__wp_posts'] = array(
	// Newer explicit post listed first in Anime category.
	201 => new WP_Post( array( 'ID' => 201, 'post_title' => 'New Explicit Anime', 'post_status' => 'publish' ) ),
	// Older safe post listed second in Anime category.
	202 => new WP_Post( array( 'ID' => 202, 'post_title' => 'Safe Anime', 'post_status' => 'publish' ) ),
	// Category with ONLY explicit posts.
	203 => new WP_Post( array( 'ID' => 203, 'post_title' => 'Only Explicit', 'post_status' => 'publish' ) ),
);
$GLOBALS['__wp_post_meta'] = array(
	201 => array( '_thumbnail_id' => 901 ),
	202 => array( '_thumbnail_id' => 902 ),
	203 => array( '_thumbnail_id' => 903 ),
);
$cat_anime    = new WP_Term( 30, 'Anime', 'anime', 'category', 2 );
$cat_explicit = new WP_Term( 31, 'AdultOnly', 'adultonly', 'category', 1 );
$GLOBALS['__wp_obj_terms'] = array(
	201 => array( 'age_rating' => array( $t_ma2 ), 'category' => array( $cat_anime ) ),
	202 => array( 'age_rating' => array( $t_g2 ), 'category' => array( $cat_anime ) ),
	203 => array( 'age_rating' => array( $t_ma2 ), 'category' => array( $cat_explicit ) ),
);
pix_save_user_preferences( 1, 'ma-extreme', 'show', 'all' );
$explore = pix_get_explore_directory_data();
$by_slug = array();
foreach ( $explore['categories'] as $c ) {
	$by_slug[ $c['slug'] ] = $c;
}
t_assert( isset( $by_slug['anime'] ) && str_contains( $by_slug['anime']['cover'], '/902.webp' ) && empty( $by_slug['anime']['cover_blurred'] ), 'Explore prefers non-explicit cover over newer explicit post in same category' );
t_assert( isset( $by_slug['adultonly'] ) && str_contains( $by_slug['adultonly']['cover'], '/903.webp' ) && ! empty( $by_slug['adultonly']['cover_blurred'] ), 'Explore blurs fallback explicit cover even when ma_mode=show' );

$header_src     = (string) file_get_contents( $theme . '/header.php' );
$filter_bar_src = (string) file_get_contents( $theme . '/template-parts/filter-bar.php' );
t_assert(
	! str_contains( $header_src, 'data-pix-ma-switcher' )
	&& str_contains( $filter_bar_src, 'data-pix-ma-switcher' )
	&& str_contains( $filter_bar_src, 'data-pix-ma-mode="disabled"' )
	&& str_contains( $filter_bar_src, 'data-pix-ma-mode="blur"' )
	&& str_contains( $filter_bar_src, 'data-pix-ma-mode="show"' ),
	'MA+ Hide/Blur/Show switcher moved from header to filter bar'
);
t_assert(
	str_contains( $filter_bar_src, 'data-pix-filters-toggle' )
	&& str_contains( $filter_bar_src, 'data-pix-filters-panel' )
	&& str_contains( $filter_bar_src, 'data-pix-active-bar' ),
	'Filter bar renders collapsible Filters drawer and conditional active bar'
);

echo "\nResults: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
