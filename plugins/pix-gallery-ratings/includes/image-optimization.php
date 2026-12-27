<?php
/**
 * Image optimization: generate WebP intermediate sub-sizes (card, stage, thumbnails) while leaving the
 * original upload untouched, plus a batched "regenerate existing sub-sizes" admin tool.
 *
 * Uses WordPress core's `image_editor_output_format` filter, so no third-party plugin is required.
 * Works with media offloaders: the regeneration helper is flagged via `advmo_is_thumbnail_regeneration_request`
 * so Advanced Media Offloader re-hydrates the original from cloud storage and syncs the result.
 *
 * Override in wp-config.php: define( 'PIX_WEBP_SUBSIZES', true|false );
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the admin enabled (or wp-config forced) WebP sub-sizes.
 */
function pix_webp_subsizes_setting_enabled(): bool {
	if ( defined( 'PIX_WEBP_SUBSIZES' ) ) {
		return (bool) PIX_WEBP_SUBSIZES;
	}

	return '0' !== (string) get_option( 'pix_webp_subsizes', '1' );
}

/**
 * Whether WebP sub-sizes are enabled AND the server image editor can write WebP.
 */
function pix_webp_subsizes_active(): bool {
	static $supported = null;

	if ( ! pix_webp_subsizes_setting_enabled() ) {
		return false;
	}

	if ( null === $supported ) {
		$supported = (bool) wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	return $supported;
}

/**
 * Convert PNG/JPEG intermediate sub-sizes to WebP. Originals and "-scaled"/"-rotated" masters are untouched.
 *
 * @param array<string, string> $formats   Mime conversion map.
 * @param string                $filename  Destination filename (may be empty).
 * @param string                $mime_type Source mime type.
 * @return array<string, string>
 */
function pix_filter_image_output_format( $formats, $filename = '', $mime_type = '' ) {
	if ( ! is_array( $formats ) || ! pix_webp_subsizes_active() ) {
		return $formats;
	}

	// WP_Image_Editor::make_subsize() invokes _save() with $filename = null (or another plugin may
	// pass an explicit "-{w}x{h}" sub-size path). Original masters and "-scaled"/"-rotated" paths
	// always pass a non-empty filename without dimensions, so they stay untouched and lossless.
	if ( is_string( $filename ) && '' !== $filename && ! preg_match( '/-\d+x\d+\.(?:png|jpe?g)$/i', $filename ) ) {
		return $formats;
	}

	$formats['image/png']  = 'image/webp';
	$formats['image/jpeg'] = 'image/webp';

	return $formats;
}
add_filter( 'image_editor_output_format', 'pix_filter_image_output_format', 20, 3 );

/**
 * Register the setting (rendered inside the main Pix settings form).
 */
function pix_register_image_optimization_settings(): void {
	register_setting(
		'pix_ratings_settings_group',
		'pix_webp_subsizes',
		array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => static function ( $value ): string {
				return in_array( (string) $value, array( '1', 'on', 'true' ), true ) ? '1' : '0';
			},
		)
	);
}
add_action( 'admin_init', 'pix_register_image_optimization_settings' );

/**
 * Whether an attachment still has PNG/JPEG intermediate sub-sizes that could be WebP.
 */
function pix_attachment_needs_webp_regeneration( int $attachment_id ): bool {
	$mime = (string) get_post_mime_type( $attachment_id );
	if ( ! in_array( $mime, array( 'image/png', 'image/jpeg' ), true ) ) {
		return false;
	}

	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( ! is_array( $meta ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
		return false;
	}

	foreach ( $meta['sizes'] as $size ) {
		if ( is_array( $size ) && ! empty( $size['mime-type'] ) && 'image/webp' !== $size['mime-type'] ) {
			return true;
		}
	}

	return false;
}

/**
 * IDs of attachments whose sub-sizes should be regenerated as WebP.
 *
 * @param array<int, int> $skip Attachment IDs to exclude (previously failed in this run).
 * @return array<int, int>
 */
function pix_get_webp_regeneration_queue( array $skip = array() ): array {
	$ids = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'inherit',
			'post_mime_type'   => array( 'image/png', 'image/jpeg' ),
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
		if ( pix_attachment_needs_webp_regeneration( $id ) ) {
			$queue[] = $id;
		}
	}

	return $queue;
}

/**
 * Regenerate all sub-sizes for one attachment (WebP when enabled), cleaning up superseded local files.
 *
 * @return true|WP_Error
 */
function pix_regenerate_media_subsizes( int $attachment_id ) {
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	add_filter( 'advmo_is_thumbnail_regeneration_request', '__return_true' );

	try {
		$old_meta = wp_get_attachment_metadata( $attachment_id );
		$file     = get_attached_file( $attachment_id ); // Offloaders re-hydrate the original from cloud storage here.

		if ( ! $file || ! file_exists( $file ) ) {
			return new WP_Error( 'pix_missing_original', __( 'Original file is not available locally.', 'pix-gallery-ratings' ) );
		}

		$new_meta = wp_generate_attachment_metadata( $attachment_id, $file );
		if ( is_wp_error( $new_meta ) || empty( $new_meta ) || ! is_array( $new_meta ) ) {
			return new WP_Error( 'pix_regen_failed', __( 'WordPress could not regenerate the sub-sizes.', 'pix-gallery-ratings' ) );
		}

		wp_update_attachment_metadata( $attachment_id, $new_meta );

		// Remove superseded local sub-size files (cloud copies are handled by the offloader).
		if ( is_array( $old_meta ) && ! empty( $old_meta['sizes'] ) ) {
			$new_files = array();
			foreach ( (array) ( $new_meta['sizes'] ?? array() ) as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$new_files[ $size['file'] ] = true;
				}
			}
			$dir = trailingslashit( dirname( $file ) );
			foreach ( $old_meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) && empty( $new_files[ $size['file'] ] ) && file_exists( $dir . $size['file'] ) ) {
					wp_delete_file( $dir . $size['file'] );
				}
			}
		}

		return true;
	} finally {
		remove_filter( 'advmo_is_thumbnail_regeneration_request', '__return_true' );
	}
}

/**
 * AJAX: regenerate a small batch and report progress.
 */
function pix_ajax_regenerate_subsizes(): void {
	check_ajax_referer( 'pix_regenerate_subsizes', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'pix-gallery-ratings' ) ), 403 );
	}

	if ( ! pix_webp_subsizes_active() ) {
		wp_send_json_error( array( 'message' => __( 'WebP sub-sizes are disabled or unsupported on this server.', 'pix-gallery-ratings' ) ), 400 );
	}

	$skip = isset( $_POST['skip'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['skip'] ) ) ) ) ) : array();
	$all  = pix_get_webp_regeneration_queue( $skip );
	$done = array();
	$fail = array();

	@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

	foreach ( array_slice( $all, 0, 3 ) as $id ) {
		$result = pix_regenerate_media_subsizes( $id );
		if ( true === $result ) {
			$done[] = $id;
		} else {
			$fail[ $id ] = is_wp_error( $result ) ? $result->get_error_message() : 'error';
		}
	}

	$remaining = pix_get_webp_regeneration_queue( array_merge( $skip, array_keys( $fail ) ) );

	if ( ! empty( $done ) && function_exists( 'pix_bump_cache_generation' ) ) {
		pix_bump_cache_generation( true, 'webp-regeneration' );
	}

	wp_send_json_success(
		array(
			'done'      => $done,
			'failed'    => $fail,
			'remaining' => count( $remaining ),
		)
	);
}
add_action( 'wp_ajax_pix_regenerate_subsizes', 'pix_ajax_regenerate_subsizes' );

/**
 * Render the Image Optimization row inside the Pix settings table.
 */
function pix_render_image_optimization_settings_row(): void {
	$locked    = defined( 'PIX_WEBP_SUBSIZES' );
	$enabled   = pix_webp_subsizes_setting_enabled();
	$supported = (bool) wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	$pending   = ( $enabled && $supported ) ? count( pix_get_webp_regeneration_queue() ) : 0;
	?>
	<tr>
		<th scope="row"><?php esc_html_e( 'WebP Thumbnails', 'pix-gallery-ratings' ); ?></th>
		<td>
			<label>
				<input type="hidden" name="pix_webp_subsizes" value="0" />
				<input type="checkbox" name="pix_webp_subsizes" value="1" <?php checked( $enabled ); ?> <?php disabled( $locked ); ?> />
				<?php esc_html_e( 'Generate card, stage and thumbnail sizes as WebP (original uploads stay untouched and lossless)', 'pix-gallery-ratings' ); ?>
			</label>
			<p class="description">
				<?php
				if ( ! $supported ) {
					esc_html_e( 'This server\'s image library cannot write WebP, so the option has no effect.', 'pix-gallery-ratings' );
				} elseif ( $locked ) {
					esc_html_e( 'This value is set in wp-config.php (PIX_WEBP_SUBSIZES) and cannot be changed here.', 'pix-gallery-ratings' );
				} else {
					esc_html_e( 'Typically makes gallery thumbnails 80–90% smaller. Applies to new uploads automatically.', 'pix-gallery-ratings' );
				}
				?>
			</p>
			<?php if ( $enabled && $supported ) : ?>
				<p>
					<button type="button" class="button" id="pix-regen-webp" data-nonce="<?php echo esc_attr( wp_create_nonce( 'pix_regenerate_subsizes' ) ); ?>" <?php disabled( 0 === $pending ); ?>>
						<?php esc_html_e( 'Convert existing thumbnails to WebP', 'pix-gallery-ratings' ); ?>
					</button>
					<span id="pix-regen-webp-status" class="description" style="margin-left:8px;">
						<?php
						echo esc_html(
							0 === $pending
								? __( 'All existing thumbnails are already WebP.', 'pix-gallery-ratings' )
								/* translators: %d: number of images */
								: sprintf( _n( '%d image needs conversion.', '%d images need conversion.', $pending, 'pix-gallery-ratings' ), $pending )
						);
						?>
					</span>
				</p>
				<script>
				(function () {
					var btn = document.getElementById('pix-regen-webp');
					var out = document.getElementById('pix-regen-webp-status');
					if (!btn) { return; }
					btn.addEventListener('click', function () {
						var skip = [], converted = 0, failed = 0;
						btn.disabled = true;
						function step() {
							var body = new URLSearchParams({ action: 'pix_regenerate_subsizes', nonce: btn.dataset.nonce, skip: skip.join(',') });
							fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
								.then(function (r) { return r.json(); })
								.then(function (res) {
									if (!res.success) { out.textContent = (res.data && res.data.message) || 'Error'; btn.disabled = false; return; }
									converted += res.data.done.length;
									Object.keys(res.data.failed).forEach(function (id) { skip.push(id); failed++; });
									out.textContent = 'Converted ' + converted + (failed ? ' (' + failed + ' failed)' : '') + ' — ' + res.data.remaining + ' remaining…';
									if (res.data.remaining > 0 && (res.data.done.length || Object.keys(res.data.failed).length)) { step(); }
									else { out.textContent = 'Done: ' + converted + ' converted' + (failed ? ', ' + failed + ' failed (original file unavailable).' : '.'); btn.disabled = false; }
								})
								.catch(function () { out.textContent = 'Request failed — click again to resume.'; btn.disabled = false; });
						}
						step();
					});
				})();
				</script>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}
add_action( 'pix_ratings_settings_rows', 'pix_render_image_optimization_settings_row' );
