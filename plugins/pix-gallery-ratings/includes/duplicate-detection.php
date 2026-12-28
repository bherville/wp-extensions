<?php
/**
 * Duplicate & Near-Duplicate Image Detection (SHA-256 exact + 8x8 perceptual dHash).
 *
 * Indexes attachments on upload/metadata generation, provides a batched admin backfill
 * compatible with media offloaders (Advanced Media Offloader), and exposes
 * POST /wp-json/pix/v1/duplicates/check for both the web uploader and local CLI tools.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_DUPLICATE_DHASH_THRESHOLD', 8 );

/**
 * Compute a 64-bit difference hash (dHash) as a 16-char lowercase hex string.
 * Uses Imagick when available, falling back to GD. Returns '' safely on failure.
 */
function pix_compute_dhash_from_file( string $file_path ): string {
	if ( '' === $file_path || ! is_readable( $file_path ) ) {
		return '';
	}

	// Prefer Imagick for wide format support (WebP, PNG, JPEG, GIF).
	if ( class_exists( 'Imagick' ) ) {
		try {
			$img = new Imagick();
			$img->readImage( $file_path );
			// Handle animated GIF/WebP by reading only the first frame.
			if ( $img->getNumberImages() > 1 ) {
				$img->setIteratorIndex( 0 );
				$frame = $img->getImage();
				$img->clear();
				$img->destroy();
				$img = $frame;
			}
			$img->setImageColorspace( Imagick::COLORSPACE_GRAY );
			$img->resizeImage( 9, 8, Imagick::FILTER_TRIANGLE, 1, false );

			$bits = '';
			for ( $y = 0; $y < 8; $y++ ) {
				for ( $x = 0; $x < 8; $x++ ) {
					$left  = $img->getImagePixelColor( $x, $y )->getColor( 2 );
					$right = $img->getImagePixelColor( $x + 1, $y )->getColor( 2 );
					$luma_l = 0.299 * ( $left['r'] ?? 0 ) + 0.587 * ( $left['g'] ?? 0 ) + 0.114 * ( $left['b'] ?? 0 );
					$luma_r = 0.299 * ( $right['r'] ?? 0 ) + 0.587 * ( $right['g'] ?? 0 ) + 0.114 * ( $right['b'] ?? 0 );
					$bits  .= ( $luma_l > $luma_r ) ? '1' : '0';
				}
			}

			$img->clear();
			$img->destroy();

			$hex = '';
			for ( $i = 0; $i < 64; $i += 4 ) {
				$hex .= dechex( (int) bindec( substr( $bits, $i, 4 ) ) );
			}
			return strtolower( $hex );
		} catch ( Throwable $e ) {
			// Fall through to GD fallback.
		}
	}

	if ( function_exists( 'imagecreatefromstring' ) && function_exists( 'imagecreatetruecolor' ) ) {
		$bytes = @file_get_contents( $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $bytes ) {
			return '';
		}
		$src = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $src ) {
			return '';
		}
		$dst = imagecreatetruecolor( 9, 8 );
		if ( false === $dst ) {
			imagedestroy( $src );
			return '';
		}
		imagecopyresampled( $dst, $src, 0, 0, 0, 0, 9, 8, imagesx( $src ), imagesy( $src ) );
		imagedestroy( $src );

		$bits = '';
		for ( $y = 0; $y < 8; $y++ ) {
			for ( $x = 0; $x < 8; $x++ ) {
				$c1 = imagecolorat( $dst, $x, $y );
				$c2 = imagecolorat( $dst, $x + 1, $y );
				$l1 = 0.299 * ( ( $c1 >> 16 ) & 0xFF ) + 0.587 * ( ( $c1 >> 8 ) & 0xFF ) + 0.114 * ( $c1 & 0xFF );
				$l2 = 0.299 * ( ( $c2 >> 16 ) & 0xFF ) + 0.587 * ( ( $c2 >> 8 ) & 0xFF ) + 0.114 * ( $c2 & 0xFF );
				$bits .= ( $l1 > $l2 ) ? '1' : '0';
			}
		}
		imagedestroy( $dst );

		$hex = '';
		for ( $i = 0; $i < 64; $i += 4 ) {
			$hex .= dechex( (int) bindec( substr( $bits, $i, 4 ) ) );
		}
		return strtolower( $hex );
	}

	return '';
}

/**
 * Compute both exact SHA-256 and perceptual 64-bit dHash for an image file.
 *
 * @return array{sha256: string, dhash: string}
 */
function pix_compute_image_hashes( string $file_path ): array {
	if ( '' === $file_path || ! is_readable( $file_path ) ) {
		return array(
			'sha256' => '',
			'dhash'  => '',
		);
	}

	$sha256 = (string) ( @hash_file( 'sha256', $file_path ) ?: '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$dhash  = pix_compute_dhash_from_file( $file_path );

	return array(
		'sha256' => strtolower( $sha256 ),
		'dhash'  => strtolower( $dhash ),
	);
}

/**
 * Compute Hamming distance (0..64) between two 16-char hex dHash strings.
 * Uses 32-bit half-word XOR so it works identically on 32-bit and 64-bit PHP.
 */
function pix_dhash_hamming_distance( string $h1, string $h2 ): int {
	$h1 = strtolower( trim( $h1 ) );
	$h2 = strtolower( trim( $h2 ) );
	if ( 16 !== strlen( $h1 ) || 16 !== strlen( $h2 ) ) {
		return 64;
	}
	if ( ! ctype_xdigit( $h1 ) || ! ctype_xdigit( $h2 ) ) {
		return 64;
	}

	$dist = 0;
	for ( $i = 0; $i < 16; $i += 2 ) {
		$xor = hexdec( substr( $h1, $i, 2 ) ) ^ hexdec( substr( $h2, $i, 2 ) );
		while ( $xor > 0 ) {
			$dist += ( $xor & 1 );
			$xor >>= 1;
		}
	}
	return $dist;
}

/**
 * Copy an attachment's indexed hashes onto its parent post if it is the featured image.
 */
function pix_sync_primary_hashes_to_post( int $post_id, int $attachment_id ): void {
	if ( $post_id <= 0 || $attachment_id <= 0 ) {
		return;
	}
	$sha   = (string) get_post_meta( $attachment_id, '_pix_file_sha256', true );
	$dhash = (string) get_post_meta( $attachment_id, '_pix_image_dhash', true );
	if ( '' !== $sha ) {
		update_post_meta( $post_id, '_pix_primary_sha256', $sha );
	}
	if ( '' !== $dhash ) {
		update_post_meta( $post_id, '_pix_primary_dhash', $dhash );
	}
}

/**
 * Compute and store SHA-256 and dHash metadata for a WordPress attachment.
 *
 * @return array{sha256: string, dhash: string}
 */
function pix_index_attachment_hashes( int $attachment_id, ?string $file_path = null ): array {
	if ( $attachment_id <= 0 ) {
		return array( 'sha256' => '', 'dhash' => '' );
	}

	$path = ( null !== $file_path && '' !== $file_path ) ? $file_path : (string) get_attached_file( $attachment_id );
	if ( '' === $path || ! is_readable( $path ) ) {
		return array( 'sha256' => '', 'dhash' => '' );
	}

	$hashes = pix_compute_image_hashes( $path );
	if ( '' !== $hashes['sha256'] ) {
		update_post_meta( $attachment_id, '_pix_file_sha256', $hashes['sha256'] );
	}
	if ( '' !== $hashes['dhash'] ) {
		update_post_meta( $attachment_id, '_pix_image_dhash', $hashes['dhash'] );
	}

	$parent_id = (int) wp_get_post_parent_id( $attachment_id );
	if ( $parent_id > 0 && (int) get_post_thumbnail_id( $parent_id ) === $attachment_id ) {
		pix_sync_primary_hashes_to_post( $parent_id, $attachment_id );
	}

	return $hashes;
}

/**
 * Auto-index newly uploaded image attachments.
 *
 * @param array<string, mixed> $metadata      Generated attachment metadata.
 * @param int                  $attachment_id Attachment ID.
 * @return array<string, mixed>
 */
function pix_hook_index_attachment_on_metadata( array $metadata, int $attachment_id ): array {
	$mime = (string) get_post_mime_type( $attachment_id );
	if ( ! str_starts_with( $mime, 'image/' ) ) {
		return $metadata;
	}
	if ( '' === (string) get_post_meta( $attachment_id, '_pix_file_sha256', true ) ) {
		pix_index_attachment_hashes( $attachment_id );
	}
	return $metadata;
}
add_filter( 'wp_generate_attachment_metadata', 'pix_hook_index_attachment_on_metadata', 25, 2 );

/**
 * Sync primary hashes onto parent post whenever _thumbnail_id is updated.
 *
 * @param mixed $meta_id    Meta row ID.
 * @param int   $object_id  Post ID.
 * @param string $meta_key  Meta key.
 * @param mixed $meta_value Attachment ID.
 */
function pix_hook_sync_thumbnail_hashes( $meta_id, int $object_id, string $meta_key, $meta_value ): void {
	if ( '_thumbnail_id' !== $meta_key || 'post' !== get_post_type( $object_id ) ) {
		return;
	}
	$att_id = absint( $meta_value );
	if ( $att_id > 0 ) {
		pix_sync_primary_hashes_to_post( $object_id, $att_id );
	}
}
add_action( 'added_post_meta', 'pix_hook_sync_thumbnail_hashes', 10, 4 );
add_action( 'updated_post_meta', 'pix_hook_sync_thumbnail_hashes', 10, 4 );

/**
 * Format a matched attachment/post into a duplicate match payload.
 *
 * @return array<string, mixed>|null
 */
function pix_format_duplicate_match( int $attachment_id, string $match_type, int $distance, int $exclude_post_id = 0 ): ?array {
	$parent_id = (int) wp_get_post_parent_id( $attachment_id );
	$post      = $parent_id > 0 ? get_post( $parent_id ) : null;
	if ( $post instanceof WP_Post ) {
		if ( in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
			return null;
		}
		if ( $exclude_post_id > 0 && (int) $post->ID === $exclude_post_id ) {
			return null;
		}
		$post_id = (int) $post->ID;
		$title   = wp_strip_all_tags( get_the_title( $post ) );
		$status  = (string) $post->post_status;
		$url     = 'publish' === $status ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post );
		$edit    = (string) get_edit_post_link( $post, 'raw' );
	} else {
		$att = get_post( $attachment_id );
		if ( ! $att instanceof WP_Post || 'trash' === $att->post_status ) {
			return null;
		}
		$post_id = 0;
		$title   = wp_strip_all_tags( get_the_title( $att ) );
		$status  = 'media';
		$url     = (string) wp_get_attachment_url( $attachment_id );
		$edit    = (string) get_edit_post_link( $att, 'raw' );
	}

	$thumb = (string) wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
	if ( '' === $thumb ) {
		$thumb = (string) wp_get_attachment_url( $attachment_id );
	}

	return array(
		'match_type'    => $match_type,
		'distance'      => $distance,
		'attachment_id' => $attachment_id,
		'post_id'       => $post_id,
		'title'         => $title,
		'status'        => $status,
		'url'           => $url,
		'edit_url'      => $edit,
		'thumbnail_url' => $thumb,
	);
}

/**
 * Find exact (SHA-256) and near-duplicate (dHash Hamming distance <= threshold) artworks.
 *
 * @return array<int, array<string, mixed>>
 */
function pix_find_duplicate_artworks( string $sha256, string $dhash = '', int $exclude_post_id = 0, ?int $threshold = null ): array {
	global $wpdb;

	$sha256 = strtolower( trim( $sha256 ) );
	$dhash  = strtolower( trim( $dhash ) );
	if ( null === $threshold ) {
		$threshold = max( 0, min( 20, (int) apply_filters( 'pix_duplicate_dhash_threshold', PIX_DUPLICATE_DHASH_THRESHOLD ) ) );
	}

	$matches = array();
	$seen    = array();

	if ( 64 === strlen( $sha256 ) && ctype_xdigit( $sha256 ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$exact_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_pix_file_sha256' AND meta_value = %s LIMIT 20",
				$sha256
			)
		);
		if ( is_array( $exact_ids ) ) {
			foreach ( $exact_ids as $att_id ) {
				$att_id = (int) $att_id;
				$entry  = pix_format_duplicate_match( $att_id, 'exact', 0, $exclude_post_id );
				if ( null !== $entry ) {
					$dedup_key = $entry['post_id'] > 0 ? 'p:' . $entry['post_id'] : 'a:' . $att_id;
					if ( ! isset( $seen[ $dedup_key ] ) ) {
						$seen[ $dedup_key ] = true;
						$matches[]          = $entry;
					}
				}
			}
		}
	}

	if ( 16 === strlen( $dhash ) && ctype_xdigit( $dhash ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_pix_image_dhash' LIMIT 10000"
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$dist = pix_dhash_hamming_distance( $dhash, (string) $row->meta_value );
				if ( $dist > $threshold ) {
					continue;
				}
				$att_id = (int) $row->post_id;
				$type   = 0 === $dist ? 'exact' : 'similar';
				$entry  = pix_format_duplicate_match( $att_id, $type, $dist, $exclude_post_id );
				if ( null !== $entry ) {
					$dedup_key = $entry['post_id'] > 0 ? 'p:' . $entry['post_id'] : 'a:' . $att_id;
					if ( ! isset( $seen[ $dedup_key ] ) ) {
						$seen[ $dedup_key ] = true;
						$matches[]          = $entry;
					}
				}
			}
		}
	}

	usort(
		$matches,
		static function ( array $a, array $b ): int {
			return (int) $a['distance'] <=> (int) $b['distance'];
		}
	);

	return array_slice( $matches, 0, 10 );
}

/**
 * Register REST endpoint: POST /wp-json/pix/v1/duplicates/check.
 */
function pix_register_duplicates_rest_route(): void {
	register_rest_route(
		'pix/v1',
		'/duplicates/check',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => static function (): bool {
				return ( function_exists( 'pix_current_user_can_upload' ) && pix_current_user_can_upload() )
					|| current_user_can( 'upload_files' );
			},
			'callback'            => 'pix_rest_check_duplicates',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_duplicates_rest_route' );

/**
 * Check one or up to 20 candidate SHA-256 / dHash pairs against the gallery index.
 */
function pix_rest_check_duplicates( WP_REST_Request $request ): WP_REST_Response {
	$raw_items = $request->get_param( 'items' );
	$items     = array();

	if ( is_array( $raw_items ) && ! empty( $raw_items ) ) {
		foreach ( array_slice( $raw_items, 0, 20 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$items[] = array(
				'name'   => sanitize_text_field( (string) ( $item['name'] ?? '' ) ),
				'sha256' => strtolower( trim( (string) ( $item['sha256'] ?? '' ) ) ),
				'dhash'  => strtolower( trim( (string) ( $item['dhash'] ?? '' ) ) ),
			);
		}
	} else {
		$items[] = array(
			'name'   => sanitize_text_field( (string) $request->get_param( 'name' ) ),
			'sha256' => strtolower( trim( (string) $request->get_param( 'sha256' ) ) ),
			'dhash'  => strtolower( trim( (string) $request->get_param( 'dhash' ) ) ),
		);
	}

	$results        = array();
	$has_duplicates = false;

	foreach ( $items as $item ) {
		$matches = pix_find_duplicate_artworks( $item['sha256'], $item['dhash'] );
		if ( ! empty( $matches ) ) {
			$has_duplicates = true;
		}
		$results[] = array(
			'name'    => $item['name'],
			'matches' => $matches,
		);
	}

	return rest_ensure_response(
		array(
			'has_duplicates' => $has_duplicates,
			'results'        => $results,
		)
	);
}

/**
 * Return attachment IDs missing SHA-256 or dHash metadata.
 *
 * @param array<int, int> $skip IDs to skip.
 * @return array<int, int>
 */
function pix_get_unhashed_attachments_queue( array $skip = array() ): array {
	$ids = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'inherit',
			'post_mime_type'   => array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ),
			'fields'           => 'ids',
			'posts_per_page'   => -1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		)
	);

	$queue = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( in_array( $id, $skip, true ) ) {
			continue;
		}
		$sha   = (string) get_post_meta( $id, '_pix_file_sha256', true );
		$dhash = (string) get_post_meta( $id, '_pix_image_dhash', true );
		if ( '' === $sha || '' === $dhash ) {
			$queue[] = $id;
		}
	}

	return $queue;
}

/**
 * Batched AJAX backfill for computing SHA-256 & dHash on existing attachments.
 */
function pix_ajax_backfill_image_hashes(): void {
	check_ajax_referer( 'pix_backfill_image_hashes', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'pix-gallery-ratings' ) ), 403 );
	}

	$skip = isset( $_POST['skip'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( (string) wp_unslash( $_POST['skip'] ) ) ) ) ) : array();
	$all  = pix_get_unhashed_attachments_queue( $skip );
	$done = array();
	$fail = array();

	@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	add_filter( 'advmo_is_thumbnail_regeneration_request', '__return_true' );

	try {
		foreach ( array_slice( $all, 0, 5 ) as $id ) {
			$file = (string) get_attached_file( $id );
			if ( '' === $file || ! file_exists( $file ) ) {
				$fail[ $id ] = 'missing';
				continue;
			}
			$hashes = pix_index_attachment_hashes( $id, $file );
			if ( '' !== $hashes['sha256'] ) {
				$done[] = $id;
			} else {
				$fail[ $id ] = 'hash_error';
			}
		}
	} finally {
		remove_filter( 'advmo_is_thumbnail_regeneration_request', '__return_true' );
	}

	$remaining = pix_get_unhashed_attachments_queue( array_merge( $skip, array_keys( $fail ) ) );

	wp_send_json_success(
		array(
			'done'      => $done,
			'failed'    => $fail,
			'remaining' => count( $remaining ),
		)
	);
}
add_action( 'wp_ajax_pix_backfill_image_hashes', 'pix_ajax_backfill_image_hashes' );

/**
 * Render the Duplicate Detection Index row in Pix Gallery -> Ratings & Content settings.
 */
function pix_render_duplicate_index_settings_row(): void {
	$pending = count( pix_get_unhashed_attachments_queue() );
	?>
	<tr>
		<th scope="row"><?php esc_html_e( 'Duplicate Detection Index', 'pix-gallery-ratings' ); ?></th>
		<td>
			<p>
				<button type="button" class="button" id="pix-backfill-hashes" data-nonce="<?php echo esc_attr( wp_create_nonce( 'pix_backfill_image_hashes' ) ); ?>" <?php disabled( 0 === $pending ); ?>>
					<?php esc_html_e( 'Index existing artwork hashes', 'pix-gallery-ratings' ); ?>
				</button>
				<span id="pix-backfill-hashes-status" class="description" style="margin-left:8px;">
					<?php
					echo esc_html(
						0 === $pending
							? __( 'All existing images are indexed (SHA-256 + dHash).', 'pix-gallery-ratings' )
							/* translators: %d: number of images */
							: sprintf( _n( '%d image needs hashing.', '%d images need hashing.', $pending, 'pix-gallery-ratings' ), $pending )
					);
					?>
				</span>
			</p>
			<p class="description">
				<?php esc_html_e( 'Stores exact SHA-256 and perceptual 8×8 dHash fingerprints so /upload/ and local CLI uploads catch duplicate and re-compressed artworks.', 'pix-gallery-ratings' ); ?>
			</p>
			<script>
			(function () {
				var btn = document.getElementById('pix-backfill-hashes');
				var out = document.getElementById('pix-backfill-hashes-status');
				if (!btn) { return; }
				btn.addEventListener('click', function () {
					var skip = [], done = 0, failed = 0;
					btn.disabled = true;
					function step() {
						var body = new URLSearchParams({ action: 'pix_backfill_image_hashes', nonce: btn.dataset.nonce, skip: skip.join(',') });
						fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
							.then(function (r) { return r.json(); })
							.then(function (res) {
								if (!res.success) { out.textContent = (res.data && res.data.message) || 'Error'; btn.disabled = false; return; }
								done += res.data.done.length;
								Object.keys(res.data.failed).forEach(function (id) { skip.push(id); failed++; });
								out.textContent = 'Indexed ' + done + (failed ? ' (' + failed + ' failed)' : '') + ' — ' + res.data.remaining + ' remaining…';
								if (res.data.remaining > 0 && (res.data.done.length || Object.keys(res.data.failed).length)) { step(); }
								else { out.textContent = 'Done: ' + done + ' indexed' + (failed ? ', ' + failed + ' failed.' : '.'); btn.disabled = false; }
							})
							.catch(function () { out.textContent = 'Request failed — click again to resume.'; btn.disabled = false; });
					}
					step();
				});
			})();
			</script>
		</td>
	</tr>
	<?php
}
add_action( 'pix_ratings_settings_rows', 'pix_render_duplicate_index_settings_row' );
