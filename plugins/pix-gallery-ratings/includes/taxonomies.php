<?php
/**
 * Custom taxonomies: age_rating and ai_origin.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Baseline default age rating definitions used for initial seeding and fallbacks.
 *
 * @return array<string, array{slug: string, label: string, name: string, description: string, level: int, color: string, is_explicit: bool}>
 */
function pix_get_default_rating_definitions(): array {
	return array(
		'g'       => array(
			'slug'        => 'g',
			'label'       => 'G',
			'name'        => 'G — General',
			'description' => 'General audiences. Safe for all ages.',
			'level'       => 1,
			'color'       => '#16a34a',
			'is_explicit' => false,
		),
		'pg'      => array(
			'slug'        => 'pg',
			'label'       => 'PG',
			'name'        => 'PG — Parental Guidance',
			'description' => 'Mild themes or stylized fantasy elements.',
			'level'       => 2,
			'color'       => '#0284c7',
			'is_explicit' => false,
		),
		'pg-13'   => array(
			'slug'        => 'pg-13',
			'label'       => 'PG-13',
			'name'        => 'PG-13 — Teens 13+',
			'description' => 'Suggestive themes, mild violence, or partial stylization.',
			'level'       => 3,
			'color'       => '#d97706',
			'is_explicit' => false,
		),
		'r'       => array(
			'slug'        => 'r',
			'label'       => 'R',
			'name'        => 'R — Mature',
			'description' => 'Mature themes, strong artistic violence, or non-explicit sensuality.',
			'level'       => 4,
			'color'       => '#ea580c',
			'is_explicit' => false,
		),
		'ma'      => array(
			'slug'        => 'ma',
			'label'       => 'MA',
			'name'        => 'MA — Explicit',
			'description' => 'Explicit adult artwork. Respects user MA display mode (hidden, blurred, or unblurred).',
			'level'       => 5,
			'color'       => '#e11d48',
			'is_explicit' => true,
		),
		'ma-scat' => array(
			'slug'        => 'ma-scat',
			'label'       => 'MA-Scat',
			'name'        => 'MA — Explicit (Scat)',
			'description' => 'Explicit adult artwork involving scat themes. Respects user MA display mode (hidden, blurred, or unblurred).',
			'level'       => 6,
			'color'       => '#881337',
			'is_explicit' => true,
		),
	);
}

/**
 * Fallback badge color derived from numeric rating level.
 */
function pix_default_rating_color_for_level( int $level ): string {
	if ( $level >= 6 ) {
		return '#881337';
	}
	if ( 5 === $level ) {
		return '#e11d48';
	}
	if ( 4 === $level ) {
		return '#ea580c';
	}
	if ( 3 === $level ) {
		return '#d97706';
	}
	if ( 2 === $level ) {
		return '#0284c7';
	}
	return '#16a34a';
}

/**
 * Heuristic rating level for live terms without _pix_rating_level term meta.
 */
function pix_infer_rating_level_from_slug( string $slug, string $name ): int {
	$defaults = pix_get_default_rating_definitions();
	if ( isset( $defaults[ $slug ] ) ) {
		return (int) $defaults[ $slug ]['level'];
	}
	$hay = strtolower( $slug . ' ' . $name );
	if ( preg_match( '/\b(?:ma[\-_ ]|extreme|scat|explicit|nsfw|18\+|nc[\-_ ]?17|adult|hentai|x)\b/', $hay ) ) {
		return 6;
	}
	if ( preg_match( '/\b(?:r[\-_ ]|mature|17\+)\b/', $hay ) ) {
		return 4;
	}
	if ( preg_match( '/\b(?:pg[\-_ ]?13|13\+|teen)\b/', $hay ) ) {
		return 3;
	}
	if ( preg_match( '/\bpg\b/', $hay ) ) {
		return 2;
	}
	if ( preg_match( '/\b(?:g|general|safe|sfw)\b/', $hay ) ) {
		return 1;
	}
	return 5;
}

/**
 * Sanitize a hex color string, returning empty string if invalid.
 */
function pix_sanitize_badge_hex_color( string $color ): string {
	$color = trim( $color );
	if ( '' === $color ) {
		return '';
	}
	if ( function_exists( 'sanitize_hex_color' ) ) {
		$clean = sanitize_hex_color( $color );
		return is_string( $clean ) ? $clean : '';
	}
	return preg_match( '/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', $color ) ? strtolower( $color ) : '';
}

/**
 * Ordered live age rating definitions pulled from the WordPress age_rating taxonomy.
 *
 * Falls back to pix_get_default_rating_definitions() only before the taxonomy has any terms.
 *
 * @return array<string, array{slug: string, label: string, name: string, description: string, level: int, color: string, is_explicit: bool, term_id?: int}>
 */
function pix_get_rating_levels(): array {
	if ( isset( $GLOBALS['pix_rating_levels_memo'] ) && is_array( $GLOBALS['pix_rating_levels_memo'] ) ) {
		return $GLOBALS['pix_rating_levels_memo'];
	}

	$defaults = pix_get_default_rating_definitions();

	if ( ! taxonomy_exists( 'age_rating' ) || ! function_exists( 'get_terms' ) ) {
		return $defaults;
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'age_rating',
			'hide_empty' => false,
		)
	);

	if ( is_wp_error( $terms ) || empty( $terms ) || ! is_array( $terms ) ) {
		return $defaults;
	}

	$items = array();
	foreach ( $terms as $term ) {
		if ( ! $term instanceof WP_Term ) {
			continue;
		}
		$slug = sanitize_key( $term->slug );
		if ( '' === $slug ) {
			continue;
		}
		$tid = (int) $term->term_id;
		$def = $defaults[ $slug ] ?? null;

		$raw_level = function_exists( 'get_term_meta' ) ? get_term_meta( $tid, '_pix_rating_level', true ) : '';
		if ( '' !== $raw_level && is_numeric( $raw_level ) ) {
			$level = max( 1, min( 20, (int) $raw_level ) );
		} else {
			$level = null !== $def ? (int) $def['level'] : pix_infer_rating_level_from_slug( $slug, $term->name );
		}

		$raw_explicit = function_exists( 'get_term_meta' ) ? (string) get_term_meta( $tid, '_pix_rating_explicit', true ) : '';
		if ( '1' === $raw_explicit ) {
			$is_explicit = true;
		} elseif ( '0' === $raw_explicit ) {
			$is_explicit = false;
		} else {
			$is_explicit = null !== $def ? ! empty( $def['is_explicit'] ) : ( $level >= 5 );
		}

		$raw_color = function_exists( 'get_term_meta' ) ? (string) get_term_meta( $tid, '_pix_rating_color', true ) : '';
		$color     = pix_sanitize_badge_hex_color( $raw_color );
		if ( '' === $color ) {
			$color = null !== $def ? (string) $def['color'] : pix_default_rating_color_for_level( $level );
		}

		$label = trim( (string) $term->name );
		if ( '' === $label ) {
			$label = strtoupper( $slug );
		}

		// Preserve full descriptive name only when the live term name still matches the default label.
		if ( false !== strpos( $label, '—' ) ) {
			$name = $label;
		} elseif ( null !== $def && strtolower( $label ) === strtolower( (string) $def['label'] ) ) {
			$name = (string) $def['name'];
		} else {
			$name = $label;
		}

		$desc = trim( (string) $term->description );
		if ( '' === $desc && null !== $def ) {
			$desc = (string) $def['description'];
		}

		$items[ $slug ] = array(
			'slug'        => $slug,
			'label'       => $label,
			'name'        => $name,
			'description' => $desc,
			'level'       => $level,
			'color'       => $color,
			'is_explicit' => $is_explicit,
			'term_id'     => $tid,
		);
	}

	if ( empty( $items ) ) {
		return $defaults;
	}

	uasort(
		$items,
		static function ( array $a, array $b ): int {
			if ( (int) $a['level'] !== (int) $b['level'] ) {
				return (int) $a['level'] <=> (int) $b['level'];
			}
			return (int) ( $a['term_id'] ?? 0 ) <=> (int) ( $b['term_id'] ?? 0 );
		}
	);

	$GLOBALS['pix_rating_levels_memo'] = $items;
	return $items;
}

/**
 * Determine whether a rating slug is an explicit (login-required, MA-mode governed) tier.
 */
function pix_is_explicit_rating( string $slug ): bool {
	$levels = pix_get_rating_levels();
	$key    = sanitize_key( $slug );
	if ( ! isset( $levels[ $key ] ) ) {
		return false;
	}

	return ! empty( $levels[ $key ]['is_explicit'] ) || ( (int) $levels[ $key ]['level'] >= 5 );
}

/**
 * Baseline default AI origin definitions used for initial seeding and fallbacks.
 *
 * @return array<string, array{slug: string, label: string, name: string, description: string, color: string}>
 */
function pix_get_default_origin_definitions(): array {
	return array(
		'ai-generated' => array(
			'slug'        => 'ai-generated',
			'label'       => 'AI',
			'name'        => 'AI-Generated',
			'description' => 'Fully AI-generated artwork.',
			'color'       => '#7c3aed',
		),
		'ai-assisted'  => array(
			'slug'        => 'ai-assisted',
			'label'       => 'AI+',
			'name'        => 'AI-Assisted',
			'description' => 'Created with AI assistance.',
			'color'       => '#2563eb',
		),
		'human'        => array(
			'slug'        => 'human',
			'label'       => 'Original',
			'name'        => 'Human / Original',
			'description' => 'Human-created artwork without AI.',
			'color'       => '#0f766e',
		),
	);
}

/**
 * Live AI origin definitions pulled from the WordPress ai_origin taxonomy.
 *
 * @return array<string, array{slug: string, label: string, name: string, description: string, color: string, term_id?: int}>
 */
function pix_get_ai_origins(): array {
	if ( isset( $GLOBALS['pix_ai_origins_memo'] ) && is_array( $GLOBALS['pix_ai_origins_memo'] ) ) {
		return $GLOBALS['pix_ai_origins_memo'];
	}

	$defaults = pix_get_default_origin_definitions();

	if ( ! taxonomy_exists( 'ai_origin' ) || ! function_exists( 'get_terms' ) ) {
		return $defaults;
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'ai_origin',
			'hide_empty' => false,
		)
	);

	if ( is_wp_error( $terms ) || empty( $terms ) || ! is_array( $terms ) ) {
		return $defaults;
	}

	$items = array();
	foreach ( $terms as $term ) {
		if ( ! $term instanceof WP_Term ) {
			continue;
		}
		$slug = sanitize_key( $term->slug );
		if ( '' === $slug ) {
			continue;
		}
		$tid  = (int) $term->term_id;
		$def  = $defaults[ $slug ] ?? null;
		$name = trim( (string) $term->name );
		if ( '' === $name ) {
			$name = $slug;
		}

		$raw_short = function_exists( 'get_term_meta' ) ? trim( (string) get_term_meta( $tid, '_pix_origin_short_label', true ) ) : '';
		if ( '' !== $raw_short ) {
			$label = $raw_short;
		} elseif ( null !== $def && strtolower( $name ) === strtolower( (string) $def['name'] ) ) {
			$label = (string) $def['label'];
		} else {
			$label = $name;
		}

		$raw_color = function_exists( 'get_term_meta' ) ? (string) get_term_meta( $tid, '_pix_origin_color', true ) : '';
		$color     = pix_sanitize_badge_hex_color( $raw_color );
		if ( '' === $color ) {
			$color = null !== $def ? (string) $def['color'] : '#6b7280';
		}

		$desc = trim( (string) $term->description );
		if ( '' === $desc && null !== $def ) {
			$desc = (string) $def['description'];
		}

		$items[ $slug ] = array(
			'slug'        => $slug,
			'label'       => $label,
			'name'        => $name,
			'description' => $desc,
			'color'       => $color,
			'term_id'     => $tid,
		);
	}

	if ( empty( $items ) ) {
		return $defaults;
	}

	$order = array_keys( $defaults );
	uksort(
		$items,
		static function ( string $a, string $b ) use ( $order ): int {
			$ia = array_search( $a, $order, true );
			$ib = array_search( $b, $order, true );
			$oa = false === $ia ? 999 : (int) $ia;
			$ob = false === $ib ? 999 : (int) $ib;
			if ( $oa !== $ob ) {
				return $oa <=> $ob;
			}
			return strcmp( $a, $b );
		}
	);

	$GLOBALS['pix_ai_origins_memo'] = $items;
	return $items;
}

/**
 * Clear in-request taxonomy and preference memos whenever terms change.
 */
function pix_reset_taxonomy_memos(): void {
	unset( $GLOBALS['pix_rating_levels_memo'], $GLOBALS['pix_ai_origins_memo'] );
	if ( function_exists( 'pix_reset_prefs_memo' ) ) {
		pix_reset_prefs_memo();
	}
}
add_action( 'created_term', 'pix_reset_taxonomy_memos', 5, 0 );
add_action( 'edited_term', 'pix_reset_taxonomy_memos', 5, 0 );
add_action( 'delete_term', 'pix_reset_taxonomy_memos', 5, 0 );
add_action( 'saved_term', 'pix_reset_taxonomy_memos', 5, 0 );

/**
 * Remember the previous slug before an age_rating term is edited so renames can migrate settings.
 */
function pix_capture_old_rating_slug( int $term_id, string $taxonomy ): void {
	if ( 'age_rating' !== $taxonomy || ! function_exists( 'get_term' ) ) {
		return;
	}
	$term = get_term( $term_id, 'age_rating' );
	if ( $term instanceof WP_Term ) {
		$GLOBALS['pix_renaming_rating_slugs'][ $term_id ] = sanitize_key( $term->slug );
	}
}
add_action( 'edit_terms', 'pix_capture_old_rating_slug', 5, 2 );

/**
 * Migrate stored rating-slug options and user preferences when an age_rating term slug is renamed.
 */
function pix_migrate_renamed_rating_slug( string $old_slug, string $new_slug ): int {
	$old_slug = sanitize_key( $old_slug );
	$new_slug = sanitize_key( $new_slug );
	if ( '' === $old_slug || '' === $new_slug || $old_slug === $new_slug ) {
		return 0;
	}

	foreach ( array( 'pix_guest_max_rating', 'pix_default_user_max_rating', 'pix_ai_warn_min_rating' ) as $opt_key ) {
		if ( sanitize_key( (string) get_option( $opt_key, '' ) ) === $old_slug ) {
			update_option( $opt_key, $new_slug );
		}
	}

	$updated_users = 0;
	global $wpdb;
	if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->usermeta ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$res = $wpdb->update(
			$wpdb->usermeta,
			array( 'meta_value' => $new_slug ),
			array(
				'meta_key'   => 'pix_max_rating',
				'meta_value' => $old_slug,
			),
			array( '%s' ),
			array( '%s', '%s' )
		);
		if ( is_int( $res ) && $res > 0 ) {
			$updated_users = $res;
		}
	}

	pix_reset_taxonomy_memos();
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
	if ( function_exists( 'pix_bump_cache_generation' ) ) {
		pix_bump_cache_generation( false, 'Rating slug renamed: ' . $old_slug . ' -> ' . $new_slug );
	}

	return $updated_users;
}

/**
 * Trigger rating-slug migration after editing an age_rating term.
 */
function pix_on_edited_age_rating_slug_check( int $term_id ): void {
	$old_slug = $GLOBALS['pix_renaming_rating_slugs'][ $term_id ] ?? '';
	unset( $GLOBALS['pix_renaming_rating_slugs'][ $term_id ] );
	if ( '' === $old_slug || ! function_exists( 'get_term' ) ) {
		return;
	}
	$term = get_term( $term_id, 'age_rating' );
	if ( $term instanceof WP_Term && sanitize_key( $term->slug ) !== $old_slug ) {
		pix_migrate_renamed_rating_slug( $old_slug, sanitize_key( $term->slug ) );
	}
}
add_action( 'edited_age_rating', 'pix_on_edited_age_rating_slug_check', 10, 1 );

/**
 * Generate inline CSS for live age_rating and ai_origin badge & selected-pill colors.
 */
function pix_get_dynamic_taxonomy_badge_css(): string {
	$rules = array();
	foreach ( pix_get_rating_levels() as $slug => $meta ) {
		$color = pix_sanitize_badge_hex_color( (string) ( $meta['color'] ?? '' ) );
		if ( '' === $color ) {
			continue;
		}
		$esc     = esc_attr( $slug );
		$rules[] = ".pix-rating-{$esc}{background:{$color};}";
		$rules[] = ".pix-review-choice-pill.is-selected.pix-rating-{$esc},.pix-up-pill.is-selected.pix-rating-{$esc},.pix-bulk-pill.is-selected.pix-rating-{$esc}{background:{$color};border-color:{$color};color:#fff;}";
	}
	foreach ( pix_get_ai_origins() as $slug => $meta ) {
		$color = pix_sanitize_badge_hex_color( (string) ( $meta['color'] ?? '' ) );
		if ( '' === $color ) {
			continue;
		}
		$esc     = esc_attr( $slug );
		$rules[] = ".pix-origin-{$esc}{background:{$color};}";
		$rules[] = ".pix-review-choice-pill.is-selected.pix-origin-{$esc},.pix-up-pill.is-selected.pix-origin-{$esc},.pix-bulk-pill.is-selected.pix-origin-{$esc}{background:{$color};border-color:{$color};color:#fff;}";
	}
	return implode( "\n", $rules );
}

/**
 * Render custom metadata fields on the Add Age Rating screen.
 */
function pix_age_rating_add_term_fields(): void {
	?>
	<div class="form-field">
		<label for="pix_rating_level"><?php esc_html_e( 'Severity Level', 'pix-gallery-ratings' ); ?></label>
		<input type="number" name="pix_rating_level" id="pix_rating_level" min="1" max="20" value="5" />
		<p class="description"><?php esc_html_e( 'Ordering & ceiling rank (1 = safest, 5+ = explicit by default).', 'pix-gallery-ratings' ); ?></p>
	</div>
	<div class="form-field">
		<label><input type="checkbox" name="pix_rating_explicit" value="1" checked /> <?php esc_html_e( 'Explicit / login-required (governed by MA display mode)', 'pix-gallery-ratings' ); ?></label>
	</div>
	<div class="form-field">
		<label for="pix_rating_color"><?php esc_html_e( 'Badge Color', 'pix-gallery-ratings' ); ?></label>
		<input type="color" name="pix_rating_color" id="pix_rating_color" value="#e11d48" />
	</div>
	<?php
}
add_action( 'age_rating_add_form_fields', 'pix_age_rating_add_term_fields' );

/**
 * Render custom metadata fields on the Edit Age Rating screen.
 */
function pix_age_rating_edit_term_fields( WP_Term $term ): void {
	$levels      = pix_get_rating_levels();
	$slug        = sanitize_key( $term->slug );
	$cur_level   = isset( $levels[ $slug ] ) ? (int) $levels[ $slug ]['level'] : pix_infer_rating_level_from_slug( $slug, $term->name );
	$cur_exp     = isset( $levels[ $slug ] ) ? ! empty( $levels[ $slug ]['is_explicit'] ) : ( $cur_level >= 5 );
	$cur_color   = isset( $levels[ $slug ]['color'] ) ? (string) $levels[ $slug ]['color'] : pix_default_rating_color_for_level( $cur_level );
	?>
	<tr class="form-field">
		<th scope="row"><label for="pix_rating_level"><?php esc_html_e( 'Severity Level', 'pix-gallery-ratings' ); ?></label></th>
		<td>
			<input type="number" name="pix_rating_level" id="pix_rating_level" min="1" max="20" value="<?php echo esc_attr( (string) $cur_level ); ?>" />
			<p class="description"><?php esc_html_e( 'Ordering & ceiling rank (1 = safest, 5+ = explicit by default).', 'pix-gallery-ratings' ); ?></p>
		</td>
	</tr>
	<tr class="form-field">
		<th scope="row"><?php esc_html_e( 'Explicit Tier', 'pix-gallery-ratings' ); ?></th>
		<td>
			<label><input type="checkbox" name="pix_rating_explicit" value="1" <?php checked( $cur_exp ); ?> /> <?php esc_html_e( 'Login-required and governed by user MA display mode (hide/blur/show).', 'pix-gallery-ratings' ); ?></label>
		</td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="pix_rating_color"><?php esc_html_e( 'Badge Color', 'pix-gallery-ratings' ); ?></label></th>
		<td>
			<input type="color" name="pix_rating_color" id="pix_rating_color" value="<?php echo esc_attr( $cur_color ); ?>" />
		</td>
	</tr>
	<?php
}
add_action( 'age_rating_edit_form_fields', 'pix_age_rating_edit_term_fields' );

/**
 * Save custom metadata fields for age_rating terms.
 */
function pix_save_age_rating_term_fields( int $term_id ): void {
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	if ( isset( $_POST['pix_rating_level'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$level = max( 1, min( 20, absint( wp_unslash( $_POST['pix_rating_level'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_term_meta( $term_id, '_pix_rating_level', $level );
		$explicit = ! empty( $_POST['pix_rating_explicit'] ) ? '1' : '0'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_term_meta( $term_id, '_pix_rating_explicit', $explicit );
	}
	if ( isset( $_POST['pix_rating_color'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$color = pix_sanitize_badge_hex_color( (string) wp_unslash( $_POST['pix_rating_color'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $color ) {
			update_term_meta( $term_id, '_pix_rating_color', $color );
		}
	}
	pix_reset_taxonomy_memos();
}
add_action( 'created_age_rating', 'pix_save_age_rating_term_fields', 10, 1 );
add_action( 'edited_age_rating', 'pix_save_age_rating_term_fields', 12, 1 );

/**
 * Render custom metadata fields on the Add AI Origin screen.
 */
function pix_ai_origin_add_term_fields(): void {
	?>
	<div class="form-field">
		<label for="pix_origin_short_label"><?php esc_html_e( 'Compact Badge Label', 'pix-gallery-ratings' ); ?></label>
		<input type="text" name="pix_origin_short_label" id="pix_origin_short_label" placeholder="AI" />
		<p class="description"><?php esc_html_e( 'Short label shown on artwork card corner badges (optional).', 'pix-gallery-ratings' ); ?></p>
	</div>
	<div class="form-field">
		<label for="pix_origin_color"><?php esc_html_e( 'Badge Color', 'pix-gallery-ratings' ); ?></label>
		<input type="color" name="pix_origin_color" id="pix_origin_color" value="#7c3aed" />
	</div>
	<?php
}
add_action( 'ai_origin_add_form_fields', 'pix_ai_origin_add_term_fields' );

/**
 * Render custom metadata fields on the Edit AI Origin screen.
 */
function pix_ai_origin_edit_term_fields( WP_Term $term ): void {
	$origins   = pix_get_ai_origins();
	$slug      = sanitize_key( $term->slug );
	$cur_short = isset( $origins[ $slug ]['label'] ) ? (string) $origins[ $slug ]['label'] : $term->name;
	$cur_color = isset( $origins[ $slug ]['color'] ) ? (string) $origins[ $slug ]['color'] : '#6b7280';
	?>
	<tr class="form-field">
		<th scope="row"><label for="pix_origin_short_label"><?php esc_html_e( 'Compact Badge Label', 'pix-gallery-ratings' ); ?></label></th>
		<td>
			<input type="text" name="pix_origin_short_label" id="pix_origin_short_label" value="<?php echo esc_attr( $cur_short ); ?>" />
		</td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="pix_origin_color"><?php esc_html_e( 'Badge Color', 'pix-gallery-ratings' ); ?></label></th>
		<td>
			<input type="color" name="pix_origin_color" id="pix_origin_color" value="<?php echo esc_attr( $cur_color ); ?>" />
		</td>
	</tr>
	<?php
}
add_action( 'ai_origin_edit_form_fields', 'pix_ai_origin_edit_term_fields' );

/**
 * Save custom metadata fields for ai_origin terms.
 */
function pix_save_ai_origin_term_fields( int $term_id ): void {
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	if ( isset( $_POST['pix_origin_short_label'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$short = sanitize_text_field( (string) wp_unslash( $_POST['pix_origin_short_label'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_term_meta( $term_id, '_pix_origin_short_label', $short );
	}
	if ( isset( $_POST['pix_origin_color'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$color = pix_sanitize_badge_hex_color( (string) wp_unslash( $_POST['pix_origin_color'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $color ) {
			update_term_meta( $term_id, '_pix_origin_color', $color );
		}
	}
	pix_reset_taxonomy_memos();
}
add_action( 'created_ai_origin', 'pix_save_ai_origin_term_fields', 10, 1 );
add_action( 'edited_ai_origin', 'pix_save_ai_origin_term_fields', 12, 1 );

/**
 * Register age_rating and ai_origin taxonomies on standard posts.
 */
function pix_register_taxonomies(): void {
	$rating_labels = array(
		'name'              => _x( 'Age Ratings', 'taxonomy general name', 'pix-gallery-ratings' ),
		'singular_name'     => _x( 'Age Rating', 'taxonomy singular name', 'pix-gallery-ratings' ),
		'search_items'      => __( 'Search Age Ratings', 'pix-gallery-ratings' ),
		'all_items'         => __( 'All Age Ratings', 'pix-gallery-ratings' ),
		'edit_item'         => __( 'Edit Age Rating', 'pix-gallery-ratings' ),
		'update_item'       => __( 'Update Age Rating', 'pix-gallery-ratings' ),
		'add_new_item'      => __( 'Add New Age Rating', 'pix-gallery-ratings' ),
		'new_item_name'     => __( 'New Age Rating Name', 'pix-gallery-ratings' ),
		'menu_name'         => __( 'Age Ratings', 'pix-gallery-ratings' ),
		'not_found'         => __( 'No age ratings found.', 'pix-gallery-ratings' ),
	);

	register_taxonomy(
		'age_rating',
		array( 'post' ),
		array(
			'hierarchical'      => true,
			'labels'            => $rating_labels,
			'public'            => true,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_nav_menus' => true,
			'show_in_rest'      => true,
			'rest_base'         => 'age_ratings',
			'show_admin_column' => false,
			'show_tagcloud'     => false,
			'query_var'         => true,
			'rewrite'           => array(
				'slug'       => 'rating',
				'with_front' => false,
			),
			'default_term'      => array(
				'name'        => 'G',
				'slug'        => 'g',
				'description' => 'General audiences. Safe for all ages.',
			),
		)
	);

	$origin_labels = array(
		'name'              => _x( 'AI Origins', 'taxonomy general name', 'pix-gallery-ratings' ),
		'singular_name'     => _x( 'AI Origin', 'taxonomy singular name', 'pix-gallery-ratings' ),
		'search_items'      => __( 'Search AI Origins', 'pix-gallery-ratings' ),
		'all_items'         => __( 'All AI Origins', 'pix-gallery-ratings' ),
		'edit_item'         => __( 'Edit AI Origin', 'pix-gallery-ratings' ),
		'update_item'       => __( 'Update AI Origin', 'pix-gallery-ratings' ),
		'add_new_item'      => __( 'Add New AI Origin', 'pix-gallery-ratings' ),
		'new_item_name'     => __( 'New AI Origin Name', 'pix-gallery-ratings' ),
		'menu_name'         => __( 'AI Origins', 'pix-gallery-ratings' ),
		'not_found'         => __( 'No AI origins found.', 'pix-gallery-ratings' ),
	);

	register_taxonomy(
		'ai_origin',
		array( 'post' ),
		array(
			'hierarchical'      => true,
			'labels'            => $origin_labels,
			'public'            => true,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_nav_menus' => true,
			'show_in_rest'      => true,
			'rest_base'         => 'ai_origins',
			'show_admin_column' => false,
			'show_tagcloud'     => false,
			'query_var'         => true,
			'rewrite'           => array(
				'slug'       => 'origin',
				'with_front' => false,
			),
			'default_term'      => array(
				'name'        => 'AI-Generated',
				'slug'        => 'ai-generated',
				'description' => 'Fully AI-generated artwork.',
			),
		)
	);

	$series_labels = array(
		'name'              => _x( 'Series', 'taxonomy general name', 'pix-gallery-ratings' ),
		'singular_name'     => _x( 'Series', 'taxonomy singular name', 'pix-gallery-ratings' ),
		'search_items'      => __( 'Search Series', 'pix-gallery-ratings' ),
		'all_items'         => __( 'All Series', 'pix-gallery-ratings' ),
		'parent_item'       => __( 'Parent Series', 'pix-gallery-ratings' ),
		'parent_item_colon' => __( 'Parent Series:', 'pix-gallery-ratings' ),
		'edit_item'         => __( 'Edit Series', 'pix-gallery-ratings' ),
		'update_item'       => __( 'Update Series', 'pix-gallery-ratings' ),
		'add_new_item'      => __( 'Add New Series', 'pix-gallery-ratings' ),
		'new_item_name'     => __( 'New Series Name', 'pix-gallery-ratings' ),
		'menu_name'         => __( 'Series', 'pix-gallery-ratings' ),
		'not_found'         => __( 'No series found.', 'pix-gallery-ratings' ),
	);

	register_taxonomy(
		'pix_series',
		array( 'post' ),
		array(
			'hierarchical'      => true,
			'labels'            => $series_labels,
			'public'            => true,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_nav_menus' => true,
			'show_in_rest'      => true,
			'rest_base'         => 'series',
			'show_admin_column' => true,
			'query_var'         => true,
			'rewrite'           => array(
				'slug'       => 'series',
				'with_front' => false,
			),
		)
	);
}
add_action( 'init', 'pix_register_taxonomies', 5 );

/**
 * Idempotently seed default age_rating and ai_origin terms once without resurrecting renamed/deleted terms.
 */
function pix_seed_default_terms(): void {
	$seeded = get_option( 'pix_seeded_default_terms', array() );
	if ( ! is_array( $seeded ) ) {
		$seeded = array();
	}
	$dirty = false;

	if ( taxonomy_exists( 'age_rating' ) ) {
		$seeded['age_rating'] = isset( $seeded['age_rating'] ) && is_array( $seeded['age_rating'] ) ? $seeded['age_rating'] : array();
		foreach ( pix_get_default_rating_definitions() as $slug => $meta ) {
			if ( isset( $seeded['age_rating'][ $slug ] ) ) {
				continue;
			}
			$existing = get_term_by( 'slug', $slug, 'age_rating' );
			if ( $existing instanceof WP_Term ) {
				$tid = (int) $existing->term_id;
			} else {
				$created = wp_insert_term(
					$meta['label'],
					'age_rating',
					array(
						'slug'        => $slug,
						'description' => $meta['description'],
					)
				);
				if ( is_wp_error( $created ) || empty( $created['term_id'] ) ) {
					continue;
				}
				$tid = (int) $created['term_id'];
			}
			if ( '' === (string) get_term_meta( $tid, '_pix_rating_level', true ) ) {
				update_term_meta( $tid, '_pix_rating_level', (int) $meta['level'] );
			}
			if ( '' === (string) get_term_meta( $tid, '_pix_rating_explicit', true ) ) {
				update_term_meta( $tid, '_pix_rating_explicit', ! empty( $meta['is_explicit'] ) ? '1' : '0' );
			}
			if ( '' === (string) get_term_meta( $tid, '_pix_rating_color', true ) ) {
				update_term_meta( $tid, '_pix_rating_color', (string) $meta['color'] );
			}
			$seeded['age_rating'][ $slug ] = $tid;
			$dirty                         = true;
		}

		// Ensure all live age_rating terms (including renamed or custom terms) carry durable term meta.
		$live_ratings = get_terms(
			array(
				'taxonomy'   => 'age_rating',
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $live_ratings ) && is_array( $live_ratings ) ) {
			foreach ( $live_ratings as $term ) {
				if ( ! $term instanceof WP_Term ) {
					continue;
				}
				$tid   = (int) $term->term_id;
				$slug  = sanitize_key( $term->slug );
				$level = pix_infer_rating_level_from_slug( $slug, $term->name );
				if ( '' === (string) get_term_meta( $tid, '_pix_rating_level', true ) ) {
					update_term_meta( $tid, '_pix_rating_level', $level );
				}
				if ( '' === (string) get_term_meta( $tid, '_pix_rating_explicit', true ) ) {
					update_term_meta( $tid, '_pix_rating_explicit', $level >= 5 ? '1' : '0' );
				}
				if ( '' === (string) get_term_meta( $tid, '_pix_rating_color', true ) ) {
					update_term_meta( $tid, '_pix_rating_color', pix_default_rating_color_for_level( $level ) );
				}
			}
		}
	}

	if ( taxonomy_exists( 'ai_origin' ) ) {
		$seeded['ai_origin'] = isset( $seeded['ai_origin'] ) && is_array( $seeded['ai_origin'] ) ? $seeded['ai_origin'] : array();
		foreach ( pix_get_default_origin_definitions() as $slug => $meta ) {
			if ( isset( $seeded['ai_origin'][ $slug ] ) ) {
				continue;
			}
			$existing = get_term_by( 'slug', $slug, 'ai_origin' );
			if ( $existing instanceof WP_Term ) {
				$tid = (int) $existing->term_id;
			} else {
				$created = wp_insert_term(
					$meta['name'],
					'ai_origin',
					array(
						'slug'        => $slug,
						'description' => $meta['description'],
					)
				);
				if ( is_wp_error( $created ) || empty( $created['term_id'] ) ) {
					continue;
				}
				$tid = (int) $created['term_id'];
			}
			if ( '' === (string) get_term_meta( $tid, '_pix_origin_short_label', true ) ) {
				update_term_meta( $tid, '_pix_origin_short_label', (string) $meta['label'] );
			}
			if ( '' === (string) get_term_meta( $tid, '_pix_origin_color', true ) ) {
				update_term_meta( $tid, '_pix_origin_color', (string) $meta['color'] );
			}
			$seeded['ai_origin'][ $slug ] = $tid;
			$dirty                        = true;
		}
	}

	if ( $dirty ) {
		update_option( 'pix_seeded_default_terms', $seeded );
	}
	pix_reset_taxonomy_memos();
}

/**
 * Add styled Rating and AI Origin columns to the wp-admin Posts list table.
 *
 * @param array<string, string> $columns Existing columns.
 * @return array<string, string>
 */
function pix_add_admin_post_columns( array $columns ): array {
	$new_columns = array();
	foreach ( $columns as $key => $label ) {
		$new_columns[ $key ] = $label;
		if ( 'title' === $key ) {
			$new_columns['pix_age_rating'] = __( 'Rating', 'pix-gallery-ratings' );
			$new_columns['pix_ai_origin']  = __( 'AI Origin', 'pix-gallery-ratings' );
		}
	}
	return $new_columns;
}
add_filter( 'manage_post_posts_columns', 'pix_add_admin_post_columns' );

/**
 * Render custom badge columns in the wp-admin Posts list table.
 */
function pix_render_admin_post_column( string $column, int $post_id ): void {
	if ( 'pix_age_rating' === $column ) {
		$rating = pix_get_post_rating( $post_id );
		printf(
			'<span class="pix-badge pix-badge-rating pix-rating-%s">%s</span>',
			esc_attr( $rating['slug'] ),
			esc_html( $rating['label'] )
		);
	} elseif ( 'pix_ai_origin' === $column ) {
		$origin = pix_get_post_ai_origin( $post_id );
		if ( $origin ) {
			printf(
				'<span class="pix-badge pix-badge-origin pix-origin-%s">%s</span>',
				esc_attr( $origin['slug'] ),
				esc_html( $origin['name'] )
			);
		} else {
			echo '<span aria-hidden="true">&mdash;</span>';
		}
	}
}
add_action( 'manage_post_posts_custom_column', 'pix_render_admin_post_column', 10, 2 );

/**
 * Retrieve series context (position, total, prev/next viewable IDs) for a post.
 *
 * @return array{
 *     term: WP_Term,
 *     name: string,
 *     slug: string,
 *     url: string,
 *     position: int,
 *     total: int,
 *     prev_id: int,
 *     next_id: int
 * }|null
 */
function pix_get_post_series_context( int $post_id ): ?array {
	if ( ! taxonomy_exists( 'pix_series' ) ) {
		return null;
	}

	$terms = get_the_terms( $post_id, 'pix_series' );
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return null;
	}

	$term = reset( $terms );
	if ( ! $term instanceof WP_Term ) {
		return null;
	}

	$series_query = new WP_Query(
		array(
			'post_type'               => 'post',
			'post_status'             => 'publish',
			'orderby'                 => 'date',
			'order'                   => 'ASC',
			'posts_per_page'          => 200,
			'fields'                  => 'ids',
			'no_found_rows'           => true,
			'ignore_sticky_posts'     => true,
			'pix_apply_rating_filter' => true,
			'tax_query'               => array(
				array(
					'taxonomy' => 'pix_series',
					'field'    => 'term_id',
					'terms'    => array( (int) $term->term_id ),
				),
			),
		)
	);

	$ids = array_map( 'intval', $series_query->posts );
	$idx = array_search( $post_id, $ids, true );
	if ( false === $idx ) {
		return null;
	}

	$term_link = get_term_link( $term );

	return array(
		'term'     => $term,
		'name'     => $term->name,
		'slug'     => $term->slug,
		'url'      => is_wp_error( $term_link ) ? home_url( '/' ) : (string) $term_link,
		'position' => $idx + 1,
		'total'    => count( $ids ),
		'prev_id'  => ( $idx > 0 ) ? $ids[ $idx - 1 ] : 0,
		'next_id'  => ( $idx + 1 < count( $ids ) ) ? $ids[ $idx + 1 ] : 0,
	);
}
