<?php
/**
 * Admin settings page: Settings -> Pix Ratings.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register Settings -> Pix Ratings menu page.
 */
function pix_register_settings_page(): void {
	add_options_page(
		__( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ),
		__( 'Pix Ratings', 'pix-gallery-ratings' ),
		'manage_options',
		'pix-gallery-ratings',
		'pix_render_settings_page'
	);
}
add_action( 'admin_menu', 'pix_register_settings_page' );

/**
 * Register plugin settings with sanitization callbacks.
 */
function pix_register_settings(): void {
	register_setting(
		'pix_ratings_settings_group',
		'pix_guest_max_rating',
		array(
			'type'              => 'string',
			'default'           => 'pg-13',
			'sanitize_callback' => static function ( $value ): string {
				$levels = pix_get_rating_levels();
				$slug   = sanitize_key( (string) $value );
				if ( ! isset( $levels[ $slug ] ) ) {
					return 'pg-13';
				}
				// Explicit tiers (MA, MA-Scat) are always restricted to logged-in accounts.
				return pix_is_explicit_rating( $slug ) ? 'r' : $slug;
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_default_user_max_rating',
		array(
			'type'              => 'string',
			'default'           => 'pg-13',
			'sanitize_callback' => static function ( $value ): string {
				$levels = pix_get_rating_levels();
				$slug   = sanitize_key( (string) $value );
				return isset( $levels[ $slug ] ) ? $slug : 'pg-13';
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_default_user_ma_mode',
		array(
			'type'              => 'string',
			'default'           => 'disabled',
			'sanitize_callback' => static function ( $value ): string {
				$modes = pix_get_ma_modes();
				$mode  = sanitize_key( (string) $value );
				return isset( $modes[ $mode ] ) ? $mode : 'disabled';
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_blur_radius',
		array(
			'type'              => 'integer',
			'default'           => 24,
			'sanitize_callback' => static function ( $value ): int {
				return max( 8, min( 60, absint( $value ) ) );
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_preferences_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_bookmarks_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_review_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_roles_page_id',
		array(
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_default_ai_agent',
		array(
			'type'              => 'string',
			'default'           => 'auto',
			'sanitize_callback' => static function ( $value ): string {
				$clean = sanitize_key( (string) $value );
				return '' !== $clean ? $clean : 'auto';
			},
		)
	);

	register_setting(
		'pix_ratings_settings_group',
		'pix_ai_warn_min_rating',
		array(
			'type'              => 'string',
			'default'           => 'ma',
			'sanitize_callback' => static function ( $value ): string {
				$clean = sanitize_key( (string) $value );
				if ( 'never' === $clean ) {
					return 'never';
				}
				$levels = pix_get_rating_levels();
				return isset( $levels[ $clean ] ) ? $clean : 'ma';
			},
		)
	);
}
add_action( 'admin_init', 'pix_register_settings' );

/**
 * Render the Settings -> Pix Ratings page.
 */
function pix_render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$levels            = pix_get_rating_levels();
	$modes             = pix_get_ma_modes();
	$guest_max         = pix_get_guest_max_rating();
	$default_user_max  = sanitize_key( (string) get_option( 'pix_default_user_max_rating', 'pg-13' ) );
	$default_user_mode = sanitize_key( (string) get_option( 'pix_default_user_ma_mode', 'disabled' ) );
	$blur_radius       = (int) get_option( 'pix_blur_radius', 24 );
	$prefs_page_id     = absint( get_option( 'pix_preferences_page_id', 0 ) );
	$bookmarks_page_id = absint( get_option( 'pix_bookmarks_page_id', 0 ) );
	$review_page_id    = absint( get_option( 'pix_review_page_id', 0 ) );
	$roles_page_id     = absint( get_option( 'pix_roles_page_id', 0 ) );
	$roles_url         = function_exists( 'pix_get_roles_page_url' ) ? pix_get_roles_page_url() : '';
	$default_ai_agent  = pix_get_site_default_ai_agent();
	$ai_warn_min       = pix_get_ai_warn_min_rating();
	$ai_providers      = pix_get_registered_ai_providers();
	$prefs_url         = pix_get_preferences_page_url();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Pix Gallery & Content Ratings', 'pix-gallery-ratings' ); ?></h1>
		<p>
			<?php
			printf(
				/* translators: %s: Link to front-end preferences page */
				wp_kses_post( __( 'Logged-in users manage their own rating ceiling and MA blur mode on their <a href="%s">Preferences page</a> or in <strong>Users &rarr; Profile</strong>.', 'pix-gallery-ratings' ) ),
				esc_url( $prefs_url )
			);
			?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'pix_ratings_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="pix_guest_max_rating"><?php esc_html_e( 'Guest Maximum Rating', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_guest_max_rating" id="pix_guest_max_rating">
							<?php foreach ( $levels as $slug => $meta ) : ?>
								<?php if ( pix_is_explicit_rating( $slug ) ) { continue; } ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $guest_max, $slug ); ?>>
									<?php echo esc_html( $meta['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Logged-out visitors can see up to this level. MA (Explicit) always requires sign-in.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_default_user_max_rating"><?php esc_html_e( 'Default New-User Rating', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_default_user_max_rating" id="pix_default_user_max_rating">
							<?php foreach ( $levels as $slug => $meta ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $default_user_max, $slug ); ?>>
									<?php echo esc_html( $meta['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Initial rating ceiling for logged-in accounts that have not saved preferences yet.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_default_user_ma_mode"><?php esc_html_e( 'Default New-User MA Display', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_default_user_ma_mode" id="pix_default_user_ma_mode">
							<?php foreach ( $modes as $mode_key => $mode_meta ) : ?>
								<option value="<?php echo esc_attr( $mode_key ); ?>" <?php selected( $default_user_mode, $mode_key ); ?>>
									<?php echo esc_html( $mode_meta['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Initial MA display behavior before a user chooses their own preference.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_blur_radius"><?php esc_html_e( 'Blur Radius (px)', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<input
							type="number"
							name="pix_blur_radius"
							id="pix_blur_radius"
							value="<?php echo esc_attr( (string) $blur_radius ); ?>"
							min="8"
							max="60"
							step="1"
							class="small-text"
						/>
						<p class="description">
							<?php esc_html_e( 'Strength of CSS blur on MA images when blurred by default (8–60px, default 24px).', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_preferences_page_id"><?php esc_html_e( 'Preferences Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_preferences_page_id',
								'id'                => 'pix_preferences_page_id',
								'selected'          => $prefs_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_content_preferences] shortcode (falls back to slug "preferences").', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_bookmarks_page_id"><?php esc_html_e( 'Bookmarks Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_bookmarks_page_id',
								'id'                => 'pix_bookmarks_page_id',
								'selected'          => $bookmarks_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_bookmarks] shortcode (falls back to slug "bookmarks").', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_review_page_id"><?php esc_html_e( 'Review Queue Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_review_page_id',
								'id'                => 'pix_review_page_id',
								'selected'          => $review_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_review_queue] shortcode (falls back to slug "review"). Assign the "Artwork Reviewer" or "Gallery Moderator" role in the Role Manager to grant access.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_roles_page_id"><?php esc_html_e( 'Role Manager Page', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'pix_roles_page_id',
								'id'                => 'pix_roles_page_id',
								'selected'          => $roles_page_id,
								'show_option_none'  => __( '— Auto-detect by slug —', 'pix-gallery-ratings' ),
								'option_none_value' => '0',
							)
						);
						if ( '' !== $roles_url ) :
							?>
							<a class="button button-secondary" style="margin-left:8px;" href="<?php echo esc_url( $roles_url ); ?>">
								<?php esc_html_e( 'Open Role Manager →', 'pix-gallery-ratings' ); ?>
							</a>
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( 'Page containing the [pix_role_manager] shortcode (falls back to slug "roles"). Manage Pix roles, custom roles, custom permissions, and user assignments.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_default_ai_agent"><?php esc_html_e( 'Default AI Classification Agent', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<select name="pix_default_ai_agent" id="pix_default_ai_agent">
							<option value="auto" <?php selected( $default_ai_agent, 'auto' ); ?>>
								<?php esc_html_e( 'Auto (First Available Provider)', 'pix-gallery-ratings' ); ?>
							</option>
							<?php foreach ( $ai_providers as $prov ) : ?>
								<option value="<?php echo esc_attr( $prov['id'] ); ?>" <?php selected( $default_ai_agent, $prov['id'] ); ?>>
									<?php
									echo esc_html(
										$prov['label'] . ' — ' . (
											$prov['supported']
												? __( 'Ready', 'pix-gallery-ratings' )
												: __( 'Not configured', 'pix-gallery-ratings' )
										)
									);
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Any WordPress AI Client provider plugin (Google/Gemini, Anthropic/Claude, OpenAI/ChatGPT, OpenRouter, etc.) configured in Settings → Connectors appears here automatically. Reviewers can override their own default on the Preferences page or in Users → Profile.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pix_ai_warn_min_rating"><?php esc_html_e( 'AI Agent Confirmation Warning', 'pix-gallery-ratings' ); ?></label>
					</th>
					<td>
						<?php
						$level_keys    = array_keys( $levels );
						$highest_slug  = end( $level_keys );
						?>
						<select name="pix_ai_warn_min_rating" id="pix_ai_warn_min_rating">
							<option value="never" <?php selected( $ai_warn_min, 'never' ); ?>>
								<?php esc_html_e( 'Never warn (send all ratings immediately)', 'pix-gallery-ratings' ); ?>
							</option>
							<?php foreach ( $levels as $slug => $meta ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $ai_warn_min, $slug ); ?>>
									<?php
									if ( $slug === $highest_slug ) {
										/* translators: %s: Rating name */
										printf( esc_html__( '%s only', 'pix-gallery-ratings' ), esc_html( $meta['name'] ) );
									} else {
										/* translators: %s: Rating name */
										printf( esc_html__( '%s and above', 'pix-gallery-ratings' ), esc_html( $meta['name'] ) );
									}
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Show a confirmation popup (and require server confirmation) before sending artworks rated at or above this level to an external AI provider in the Review Queue.', 'pix-gallery-ratings' ); ?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<hr />
		<h2><?php esc_html_e( 'Shortcodes', 'pix-gallery-ratings' ); ?></h2>
		<ul>
			<li><code>[pix_content_preferences]</code> &mdash; <?php esc_html_e( 'Front-end user rating & MA display preferences panel.', 'pix-gallery-ratings' ); ?></li>
			<li><code>[pix_bookmarks]</code> &mdash; <?php esc_html_e( 'Signed-in user saved artworks grid.', 'pix-gallery-ratings' ); ?></li>
			<li><code>[pix_review_queue]</code> &mdash; <?php esc_html_e( 'Pending artwork approval wizard & bulk grid (requires Artwork Reviewer, Gallery Moderator, Editor, or Administrator role).', 'pix-gallery-ratings' ); ?></li>
			<li><code>[pix_role_manager]</code> &mdash; <?php esc_html_e( 'Front-end role, permission, custom capability, and user role management UI (requires Role Manager or Administrator access).', 'pix-gallery-ratings' ); ?></li>
		</ul>
	</div>
	<?php
}
