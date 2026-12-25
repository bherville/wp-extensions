<?php
/**
 * WordPress Privacy Tools integration (Export / Erase Personal Data).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register personal data exporter for Pix content preferences and bookmarks.
 *
 * @param array<string, array<string, mixed>> $exporters Registered exporters.
 * @return array<string, array<string, mixed>>
 */
function pix_register_privacy_exporter( array $exporters ): array {
	$exporters['pix-gallery-ratings'] = array(
		'exporter_friendly_name' => __( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ),
		'callback'               => 'pix_export_user_privacy_data',
	);
	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'pix_register_privacy_exporter' );

/**
 * Export user content rating preferences and bookmarked artwork IDs.
 *
 * @param string $email_address User email address.
 * @param int    $page          Pagination page.
 * @return array{data: array<int, array<string, mixed>>, done: bool}
 */
function pix_export_user_privacy_data( string $email_address, int $page = 1 ): array {
	unset( $page );
	$export_items = array();
	$user         = get_user_by( 'email', $email_address );

	if ( $user instanceof WP_User ) {
		$user_id   = (int) $user->ID;
		$data      = array();
		$max_rate  = get_user_meta( $user_id, 'pix_max_rating', true );
		$ma_mode   = get_user_meta( $user_id, 'pix_ma_mode', true );
		$ai_filter = get_user_meta( $user_id, 'pix_ai_filter', true );
		$ai_agent  = get_user_meta( $user_id, 'pix_preferred_ai_agent', true );
		$bookmarks = get_user_meta( $user_id, 'pix_bookmarked_posts', true );

		if ( '' !== $max_rate ) {
			$data[] = array(
				'name'  => __( 'Maximum Allowed Age Rating', 'pix-gallery-ratings' ),
				'value' => (string) $max_rate,
			);
		}
		if ( '' !== $ma_mode ) {
			$data[] = array(
				'name'  => __( 'MA / Explicit Display Mode', 'pix-gallery-ratings' ),
				'value' => (string) $ma_mode,
			);
		}
		if ( '' !== $ai_filter ) {
			$data[] = array(
				'name'  => __( 'Default AI Content Filter', 'pix-gallery-ratings' ),
				'value' => (string) $ai_filter,
			);
		}
		if ( '' !== $ai_agent ) {
			$data[] = array(
				'name'  => __( 'Default AI Classification Agent', 'pix-gallery-ratings' ),
				'value' => (string) $ai_agent,
			);
		}
		if ( is_array( $bookmarks ) && ! empty( $bookmarks ) ) {
			$labels = array();
			foreach ( array_map( 'absint', $bookmarks ) as $post_id ) {
				if ( $post_id <= 0 ) {
					continue;
				}
				$title    = get_the_title( $post_id );
				$labels[] = $title ? sprintf( '#%d (%s)', $post_id, $title ) : '#' . $post_id;
			}
			$data[] = array(
				'name'  => sprintf(
					/* translators: %d: Bookmark count */
					__( 'Bookmarked Artworks (%d)', 'pix-gallery-ratings' ),
					count( $labels )
				),
				'value' => implode( ', ', $labels ),
			);
		}

		if ( ! empty( $data ) ) {
			$export_items[] = array(
				'group_id'          => 'pix-gallery-ratings',
				'group_label'       => __( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ),
				'group_description' => __( 'Saved content rating preferences, AI filters, and bookmarked artworks.', 'pix-gallery-ratings' ),
				'item_id'           => 'pix-prefs-' . $user_id,
				'data'              => $data,
			);
		}
	}

	return array(
		'data' => $export_items,
		'done' => true,
	);
}

/**
 * Register personal data eraser for Pix content preferences and bookmarks.
 *
 * @param array<string, array<string, mixed>> $erasers Registered erasers.
 * @return array<string, array<string, mixed>>
 */
function pix_register_privacy_eraser( array $erasers ): array {
	$erasers['pix-gallery-ratings'] = array(
		'eraser_friendly_name' => __( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ),
		'callback'             => 'pix_erase_user_privacy_data',
	);
	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'pix_register_privacy_eraser' );

/**
 * Erase stored content preferences and bookmarked artwork IDs for a user.
 *
 * @param string $email_address User email address.
 * @param int    $page          Pagination page.
 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
 */
function pix_erase_user_privacy_data( string $email_address, int $page = 1 ): array {
	unset( $page );
	$items_removed = false;
	$user          = get_user_by( 'email', $email_address );

	if ( $user instanceof WP_User ) {
		$user_id = (int) $user->ID;
		$keys    = array(
			'pix_max_rating',
			'pix_ma_mode',
			'pix_ai_filter',
			'pix_preferred_ai_agent',
			'pix_bookmarked_posts',
		);

		foreach ( $keys as $meta_key ) {
			if ( metadata_exists( 'user', $user_id, $meta_key ) ) {
				delete_user_meta( $user_id, $meta_key );
				$items_removed = true;
			}
		}
	}

	return array(
		'items_removed'  => $items_removed,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}
