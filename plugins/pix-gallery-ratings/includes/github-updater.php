<?php
/**
 * Native WordPress Update URI integration backed by GitHub Releases.
 *
 * Uses WordPress 5.8+ `update_plugins_{$hostname}` filter against
 * `https://github.com/bherville/wp-extensions` releases tagged `pix-gallery-ratings@<version>`
 * with an attached `pix-gallery-ratings.zip` release asset.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'PIX_RATINGS_GH_REPO' ) ) {
	define( 'PIX_RATINGS_GH_REPO', 'bherville/wp-extensions' );
}
define( 'PIX_RATINGS_GH_SLUG', 'pix-gallery-ratings' );
define( 'PIX_RATINGS_GH_TAG_PREFIX', 'pix-gallery-ratings@' );
define( 'PIX_RATINGS_GH_ASSET', 'pix-gallery-ratings.zip' );
define( 'PIX_RATINGS_GH_TRANSIENT', 'pix_ratings_gh_release' );
define( 'PIX_RATINGS_GH_SHARED_TRANSIENT', 'pix_wp_extensions_gh_releases' );

/**
 * Fetch the latest stable GitHub Release for pix-gallery-ratings.
 *
 * @param bool $force Bypass the transient cache.
 * @return array{version: string, package: string, url: string, body: string, published_at: string}|null
 */
function pix_ratings_fetch_latest_github_release( bool $force = false ): ?array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$force_check = $force || ( isset( $_GET['force-check'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['force-check'] ) ) );

	if ( ! $force_check ) {
		$cached = get_site_transient( PIX_RATINGS_GH_TRANSIENT );
		if ( 'none' === $cached ) {
			return null;
		}
		if ( is_array( $cached ) && isset( $cached['version'], $cached['package'] ) ) {
			return $cached;
		}
	}

	$releases = ! $force_check ? get_site_transient( PIX_RATINGS_GH_SHARED_TRANSIENT ) : false;
	if ( ! is_array( $releases ) ) {
		$response = wp_remote_get(
			'https://api.github.com/repos/' . PIX_RATINGS_GH_REPO . '/releases?per_page=30',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'WordPress/' . PIX_RATINGS_GH_SLUG . '/' . PIX_RATINGS_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_site_transient( PIX_RATINGS_GH_TRANSIENT, 'none', 5 * MINUTE_IN_SECONDS );
			return null;
		}

		$releases = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $releases ) ) {
			set_site_transient( PIX_RATINGS_GH_TRANSIENT, 'none', 5 * MINUTE_IN_SECONDS );
			return null;
		}

		set_site_transient( PIX_RATINGS_GH_SHARED_TRANSIENT, $releases, 6 * HOUR_IN_SECONDS );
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
		if ( ! str_starts_with( $tag_name, PIX_RATINGS_GH_TAG_PREFIX ) ) {
			continue;
		}

		$version = ltrim( substr( $tag_name, strlen( PIX_RATINGS_GH_TAG_PREFIX ) ), 'v' );
		if ( '' === $version ) {
			continue;
		}

		$package_url = '';
		$assets      = isset( $release['assets'] ) && is_array( $release['assets'] ) ? $release['assets'] : array();
		foreach ( $assets as $asset ) {
			if ( is_array( $asset ) && ( $asset['name'] ?? '' ) === PIX_RATINGS_GH_ASSET ) {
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
			'url'          => (string) ( $release['html_url'] ?? 'https://github.com/' . PIX_RATINGS_GH_REPO . '/releases' ),
			'body'         => (string) ( $release['body'] ?? '' ),
			'published_at' => (string) ( $release['published_at'] ?? '' ),
		);

		if ( null === $best || version_compare( $candidate['version'], $best['version'], '>' ) ) {
			$best = $candidate;
		}
	}

	if ( null === $best ) {
		set_site_transient( PIX_RATINGS_GH_TRANSIENT, 'none', 5 * MINUTE_IN_SECONDS );
		return null;
	}

	set_site_transient( PIX_RATINGS_GH_TRANSIENT, $best, 6 * HOUR_IN_SECONDS );
	return $best;
}

/**
 * Return branded plugin icon URLs for WordPress Updates and plugin info modals.
 *
 * @return array{svg: string, 2x: string, 1x: string, default: string}
 */
function pix_ratings_get_plugin_icons(): array {
	return array(
		'svg'     => PIX_RATINGS_URL . 'assets/icon.svg',
		'2x'      => PIX_RATINGS_URL . 'assets/icon-256x256.png',
		'1x'      => PIX_RATINGS_URL . 'assets/icon-128x128.png',
		'default' => PIX_RATINGS_URL . 'assets/icon-256x256.png',
	);
}

/**
 * Provide update metadata to WordPress via Update URI (`github.com`).
 *
 * @param array<string, mixed>|false $update      Existing update data.
 * @param array<string, mixed>       $plugin_data Plugin header data.
 * @param string                     $plugin_file Plugin basename.
 * @param array<int, string>         $locales     Installed locales.
 * @return array<string, mixed>|false
 */
function pix_ratings_check_github_update( $update, array $plugin_data, string $plugin_file, array $locales ) {
	if ( plugin_basename( PIX_RATINGS_FILE ) !== $plugin_file ) {
		return $update;
	}

	$release        = pix_ratings_fetch_latest_github_release();
	$remote_version = ( null !== $release ) ? $release['version'] : PIX_RATINGS_VERSION;
	$has_update     = ( null !== $release ) && version_compare( $remote_version, PIX_RATINGS_VERSION, '>' );

	// Always return metadata so WordPress populates `no_update` and exposes the
	// native "Enable auto-updates" UI toggle in WP Admin -> Plugins.
	return array(
		'id'           => 'https://github.com/' . PIX_RATINGS_GH_REPO . '#' . PIX_RATINGS_GH_SLUG,
		'slug'         => PIX_RATINGS_GH_SLUG,
		'version'      => $remote_version,
		'url'          => ( null !== $release ) ? $release['url'] : 'https://github.com/' . PIX_RATINGS_GH_REPO,
		'package'      => $has_update ? $release['package'] : '',
		'icons'        => pix_ratings_get_plugin_icons(),
		'tested'       => '7.2',
		'requires_php' => '8.0',
	);
}
add_filter( 'update_plugins_github.com', 'pix_ratings_check_github_update', 10, 4 );

/**
 * Populate the "View version details" modal inside WP Admin for pix-gallery-ratings.
 *
 * @param false|object|array<string, mixed> $result Existing plugins_api response.
 * @param string                            $action Requested action.
 * @param object                            $args   Request arguments.
 * @return false|object|array<string, mixed>
 */
function pix_ratings_plugin_info_modal( $result, string $action, object $args ) {
	if ( 'plugin_information' !== $action ) {
		return $result;
	}

	$requested_slug = isset( $args->slug ) ? (string) $args->slug : '';
	if ( PIX_RATINGS_GH_SLUG !== $requested_slug ) {
		return $result;
	}

	$release = pix_ratings_fetch_latest_github_release();
	if ( null === $release ) {
		return $result;
	}

	$info                = new stdClass();
	$info->name          = 'Pix Gallery & Content Ratings';
	$info->slug          = PIX_RATINGS_GH_SLUG;
	$info->version       = $release['version'];
	$info->author        = '<a href="https://github.com/bherville">Brad Herring</a>';
	$info->homepage      = 'https://github.com/' . PIX_RATINGS_GH_REPO;
	$info->requires      = '6.2';
	$info->requires_php  = '8.0';
	$info->tested        = '7.2';
	$info->last_updated  = $release['published_at'];
	$info->download_link = $release['package'];
	$info->icons         = pix_ratings_get_plugin_icons();
	$info->sections      = array(
		'description' => esc_html__( 'Age rating (G through MA) and AI origin taxonomies, server-side query filtering, per-user profile preferences, and click-to-unblur controls for artwork galleries.', 'pix-gallery-ratings' ),
		'changelog'   => '' !== $release['body']
			? nl2br( esc_html( $release['body'] ) )
			: '<a href="' . esc_url( $release['url'] ) . '">' . esc_html__( 'View release notes on GitHub', 'pix-gallery-ratings' ) . '</a>',
	);

	return $info;
}
add_filter( 'plugins_api', 'pix_ratings_plugin_info_modal', 10, 3 );

/**
 * Clear the cached release transient after this plugin finishes updating.
 *
 * @param WP_Upgrader          $upgrader Upgrader instance.
 * @param array<string, mixed> $options  Upgrade options.
 */
function pix_ratings_clear_update_cache( $upgrader, array $options ): void {
	if ( 'update' !== ( $options['action'] ?? '' ) || 'plugin' !== ( $options['type'] ?? '' ) ) {
		return;
	}

	$plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
	if ( in_array( plugin_basename( PIX_RATINGS_FILE ), $plugins, true ) ) {
		delete_site_transient( PIX_RATINGS_GH_TRANSIENT );
		delete_site_transient( PIX_RATINGS_GH_SHARED_TRANSIENT );
	}
}
add_action( 'upgrader_process_complete', 'pix_ratings_clear_update_cache', 10, 2 );

/**
 * Make "Check again" (update-core.php?force-check=1) bypass WP core's 60s throttle
 * and purge the cached GitHub release transient immediately.
 */
function pix_ratings_handle_force_check(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$is_force = isset( $_GET['force-check'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['force-check'] ) );
	if ( ! $is_force || ! current_user_can( 'update_plugins' ) ) {
		return;
	}

	delete_site_transient( PIX_RATINGS_GH_TRANSIENT );
	delete_site_transient( PIX_RATINGS_GH_SHARED_TRANSIENT );

	$current = get_site_transient( 'update_plugins' );
	if ( is_object( $current ) ) {
		$current->last_checked = 0;
		set_site_transient( 'update_plugins', $current );
	}
}
add_action( 'load-update-core.php', 'pix_ratings_handle_force_check', 1 );

/**
 * Clear the cached GitHub release transient whenever WordPress clears plugin updates.
 */
function pix_ratings_on_delete_update_plugins(): void {
	delete_site_transient( PIX_RATINGS_GH_TRANSIENT );
	delete_site_transient( PIX_RATINGS_GH_SHARED_TRANSIENT );
}
add_action( 'delete_site_transient_update_plugins', 'pix_ratings_on_delete_update_plugins' );
