<?php
/**
 * Native WordPress Update URI integration for the Pix Gallery theme backed by GitHub Releases.
 *
 * Uses WordPress 5.8+ `update_themes_{$hostname}` filter against
 * `https://github.com/bherville/wp-extensions` releases tagged `pix-gallery@<version>`
 * with an attached `pix-gallery.zip` release asset.
 *
 * @package pix-gallery
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'PIX_THEME_GH_REPO' ) ) {
	define( 'PIX_THEME_GH_REPO', 'bherville/wp-extensions' );
}
define( 'PIX_THEME_GH_SLUG', 'pix-gallery' );
define( 'PIX_THEME_GH_TAG_PREFIX', 'pix-gallery@' );
define( 'PIX_THEME_GH_ASSET', 'pix-gallery.zip' );
define( 'PIX_THEME_GH_TRANSIENT', 'pix_gallery_gh_release' );
define( 'PIX_THEME_GH_SHARED_TRANSIENT', 'pix_wp_extensions_gh_releases' );

/**
 * Fetch the latest stable GitHub Release for pix-gallery.
 *
 * @param bool $force Bypass the transient cache.
 * @return array{version: string, package: string, url: string, body: string, published_at: string}|null
 */
function pix_theme_fetch_latest_github_release( bool $force = false ): ?array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$force_check = $force || ( isset( $_GET['force-check'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['force-check'] ) ) );

	if ( ! $force_check ) {
		$cached = get_site_transient( PIX_THEME_GH_TRANSIENT );
		if ( 'none' === $cached ) {
			return null;
		}
		if ( is_array( $cached ) && isset( $cached['version'], $cached['package'] ) ) {
			return $cached;
		}
	}

	$releases = ! $force_check ? get_site_transient( PIX_THEME_GH_SHARED_TRANSIENT ) : false;
	if ( ! is_array( $releases ) ) {
		$response = wp_remote_get(
			'https://api.github.com/repos/' . PIX_THEME_GH_REPO . '/releases?per_page=30',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'WordPress/' . PIX_THEME_GH_SLUG . '/' . PIX_THEME_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_site_transient( PIX_THEME_GH_TRANSIENT, 'none', 5 * MINUTE_IN_SECONDS );
			return null;
		}

		$releases = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $releases ) ) {
			set_site_transient( PIX_THEME_GH_TRANSIENT, 'none', 5 * MINUTE_IN_SECONDS );
			return null;
		}

		set_site_transient( PIX_THEME_GH_SHARED_TRANSIENT, $releases, 6 * HOUR_IN_SECONDS );
	}

	$best = null;
	foreach ( $releases as $release ) {
		if ( ! is_array( $release ) ) {
			continue;
		}
		if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) {
			continue;
		}
		$tag_name = (string) ( $release['tag_name'] ?? '' );
		if ( ! str_starts_with( $tag_name, PIX_THEME_GH_TAG_PREFIX ) ) {
			continue;
		}

		$version = ltrim( substr( $tag_name, strlen( PIX_THEME_GH_TAG_PREFIX ) ), 'v' );
		if ( '' === $version ) {
			continue;
		}

		$package_url = '';
		$assets      = isset( $release['assets'] ) && is_array( $release['assets'] ) ? $release['assets'] : array();
		foreach ( $assets as $asset ) {
			if ( is_array( $asset ) && ( $asset['name'] ?? '' ) === PIX_THEME_GH_ASSET ) {
				$package_url = (string) ( $asset['browser_download_url'] ?? '' );
				break;
			}
		}

		if ( '' === $package_url ) {
			continue;
		}

		$candidate = array(
			'version'      => $version,
			'package'      => $package_url,
			'url'          => (string) ( $release['html_url'] ?? 'https://github.com/' . PIX_THEME_GH_REPO . '/releases' ),
			'body'         => (string) ( $release['body'] ?? '' ),
			'published_at' => (string) ( $release['published_at'] ?? '' ),
		);

		if ( null === $best || version_compare( $candidate['version'], $best['version'], '>' ) ) {
			$best = $candidate;
		}
	}

	if ( null === $best ) {
		set_site_transient( PIX_THEME_GH_TRANSIENT, 'none', 5 * MINUTE_IN_SECONDS );
		return null;
	}

	set_site_transient( PIX_THEME_GH_TRANSIENT, $best, 6 * HOUR_IN_SECONDS );
	return $best;
}

/**
 * Provide theme update metadata to WordPress via Update URI (`github.com`).
 *
 * @param array<string, mixed>|false $update           Existing update data.
 * @param array<string, mixed>       $theme_data       Theme header data.
 * @param string                     $theme_stylesheet Theme stylesheet slug.
 * @param array<int, string>         $locales          Installed locales.
 * @return array<string, mixed>|false
 */
function pix_theme_check_github_update( $update, array $theme_data, string $theme_stylesheet, array $locales ) {
	if ( PIX_THEME_GH_SLUG !== $theme_stylesheet ) {
		return $update;
	}

	$release        = pix_theme_fetch_latest_github_release();
	$remote_version = ( null !== $release ) ? $release['version'] : PIX_THEME_VERSION;
	$has_update     = ( null !== $release ) && version_compare( $remote_version, PIX_THEME_VERSION, '>' );

	// Always return metadata so WordPress populates `no_update` and exposes the
	// native "Enable auto-updates" UI toggle in Appearance -> Themes.
	return array(
		'theme'   => PIX_THEME_GH_SLUG,
		'version' => $remote_version,
		'url'     => ( null !== $release ) ? $release['url'] : 'https://github.com/' . PIX_THEME_GH_REPO,
		'package' => $has_update ? $release['package'] : '',
	);
}
add_filter( 'update_themes_github.com', 'pix_theme_check_github_update', 10, 4 );

/**
 * Clear the cached release transient after this theme finishes updating.
 *
 * @param WP_Upgrader          $upgrader Upgrader instance.
 * @param array<string, mixed> $options  Upgrade options.
 */
function pix_theme_clear_update_cache( $upgrader, array $options ): void {
	if ( 'update' !== ( $options['action'] ?? '' ) || 'theme' !== ( $options['type'] ?? '' ) ) {
		return;
	}

	$themes = isset( $options['themes'] ) && is_array( $options['themes'] ) ? $options['themes'] : array();
	if ( in_array( PIX_THEME_GH_SLUG, $themes, true ) ) {
		delete_site_transient( PIX_THEME_GH_TRANSIENT );
		delete_site_transient( PIX_THEME_GH_SHARED_TRANSIENT );
	}
}
add_action( 'upgrader_process_complete', 'pix_theme_clear_update_cache', 10, 2 );

/**
 * Make "Check again" (update-core.php?force-check=1) bypass WP core's 60s throttle
 * and purge the cached GitHub release transient immediately.
 */
function pix_theme_handle_force_check(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$is_force = isset( $_GET['force-check'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['force-check'] ) );
	if ( ! $is_force || ! current_user_can( 'update_themes' ) ) {
		return;
	}

	delete_site_transient( PIX_THEME_GH_TRANSIENT );
	delete_site_transient( PIX_THEME_GH_SHARED_TRANSIENT );

	$current = get_site_transient( 'update_themes' );
	if ( is_object( $current ) ) {
		$current->last_checked = 0;
		set_site_transient( 'update_themes', $current );
	}
}
add_action( 'load-update-core.php', 'pix_theme_handle_force_check', 1 );

/**
 * Clear the cached GitHub release transient whenever WordPress clears theme updates.
 */
function pix_theme_on_delete_update_themes(): void {
	delete_site_transient( PIX_THEME_GH_TRANSIENT );
	delete_site_transient( PIX_THEME_GH_SHARED_TRANSIENT );
}
add_action( 'delete_site_transient_update_themes', 'pix_theme_on_delete_update_themes' );
