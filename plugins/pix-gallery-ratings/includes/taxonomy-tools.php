<?php
/**
 * Taxonomy tools:
 * - Live tag/series/category autocomplete REST endpoint (/pix/v1/terms/suggest)
 * - wp-admin Tag & Series Cleanup / Merge / Prune screen (Pix Gallery -> Tag Cleanup)
 * - Front-end Explore directory ([pix_explore] shortcode on /explore/)
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the front-end Explore page URL, or empty string if none is configured/published.
 */
function pix_get_explore_page_url(): string {
	$page_id = absint( get_option( 'pix_explore_page_id', 0 ) );
	if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
		return (string) get_permalink( $page_id );
	}

	$page = get_page_by_path( 'explore' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	return '';
}

/**
 * Register REST endpoint: GET /wp-json/pix/v1/terms/suggest.
 */
function pix_register_terms_suggest_route(): void {
	register_rest_route(
		'pix/v1',
		'/terms/suggest',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => static function (): bool {
				return is_user_logged_in();
			},
			'args'                => array(
				'taxonomy' => array(
					'type'    => 'string',
					'default' => 'post_tag',
				),
				'q'        => array(
					'type'    => 'string',
					'default' => '',
				),
				'limit'    => array(
					'type'    => 'integer',
					'default' => 12,
				),
			),
			'callback'            => 'pix_rest_terms_suggest',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_terms_suggest_route' );

/**
 * Return autocomplete term suggestions prioritizing prefix matches over substring matches.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_terms_suggest( WP_REST_Request $request ) {
	$allowed_tax = array( 'post_tag', 'category', 'pix_series' );
	$taxonomy    = sanitize_key( (string) $request->get_param( 'taxonomy' ) );
	if ( ! in_array( $taxonomy, $allowed_tax, true ) || ! taxonomy_exists( $taxonomy ) ) {
		return new WP_Error(
			'pix_invalid_taxonomy',
			__( 'Unsupported taxonomy.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$q     = trim( sanitize_text_field( (string) $request->get_param( 'q' ) ) );
	$limit = max( 1, min( 25, (int) $request->get_param( 'limit' ) ) );

	$args = array(
		'taxonomy'   => $taxonomy,
		'hide_empty' => false,
		'number'     => '' === $q ? $limit : 50,
		'orderby'    => 'count',
		'order'      => 'DESC',
	);
	if ( '' !== $q ) {
		$args['name__like'] = $q;
	}

	$terms = get_terms( $args );
	if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
		return rest_ensure_response( array( 'terms' => array() ) );
	}

	$q_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q, 'UTF-8' ) : strtolower( $q );
	$prefix  = array();
	$partial = array();

	foreach ( $terms as $term ) {
		if ( ! $term instanceof WP_Term ) {
			continue;
		}
		if ( 'category' === $taxonomy && 'uncategorized' === $term->slug ) {
			continue;
		}
		$entry = array(
			'id'    => (int) $term->term_id,
			'slug'  => (string) $term->slug,
			'name'  => (string) $term->name,
			'count' => (int) $term->count,
		);
		if ( '' === $q_lower ) {
			$prefix[] = $entry;
			continue;
		}
		$name_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $term->name, 'UTF-8' ) : strtolower( $term->name );
		if ( str_starts_with( $name_lower, $q_lower ) ) {
			$prefix[] = $entry;
		} else {
			$partial[] = $entry;
		}
	}

	$merged = array_slice( array_merge( $prefix, $partial ), 0, $limit );
	return rest_ensure_response(
		array(
			'taxonomy' => $taxonomy,
			'query'    => $q,
			'terms'    => $merged,
		)
	);
}

/**
 * Normalize a term name for near-duplicate grouping (strips separators and basic plural suffixes).
 */
function pix_normalize_term_stem( string $name ): string {
	$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $name ), 'UTF-8' ) : strtolower( trim( $name ) );
	$s = (string) preg_replace( '/[\s_\-\/]+/', '', $s );
	if ( strlen( $s ) >= 5 && str_ends_with( $s, 'es' ) && ! str_ends_with( $s, 'ses' ) ) {
		$s = substr( $s, 0, -2 );
	} elseif ( strlen( $s ) >= 4 && str_ends_with( $s, 's' ) && ! str_ends_with( $s, 'ss' ) ) {
		$s = substr( $s, 0, -1 );
	}
	return $s;
}

/**
 * Detect potential duplicate/near-duplicate groups within a taxonomy.
 *
 * @param array<int, WP_Term> $terms Terms list.
 * @return array<int, array<int, WP_Term>>
 */
function pix_find_duplicate_term_groups( array $terms ): array {
	$buckets = array();
	foreach ( $terms as $term ) {
		if ( ! $term instanceof WP_Term ) {
			continue;
		}
		$stem = pix_normalize_term_stem( $term->name );
		if ( '' === $stem ) {
			continue;
		}
		$buckets[ $stem ][] = $term;
	}

	$groups = array();
	foreach ( $buckets as $group ) {
		if ( count( $group ) < 2 ) {
			continue;
		}
		usort(
			$group,
			static function ( WP_Term $a, WP_Term $b ): int {
				return (int) $b->count <=> (int) $a->count;
			}
		);
		$groups[] = $group;
	}

	return $groups;
}

/**
 * Register the wp-admin "Tag Cleanup" submenu under Pix Gallery (priority 14).
 */
function pix_register_taxonomy_tools_menu(): void {
	if ( empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) ) {
		return;
	}
	add_submenu_page(
		'pix-gallery',
		__( 'Tag & Series Cleanup', 'pix-gallery-ratings' ),
		__( 'Tag Cleanup', 'pix-gallery-ratings' ),
		'manage_categories',
		'pix-gallery-taxonomy-tools',
		'pix_render_taxonomy_tools_page'
	);
}
add_action( 'admin_menu', 'pix_register_taxonomy_tools_menu', 14 );

/**
 * Handle POST actions on the Tag & Series Cleanup admin screen.
 */
function pix_handle_taxonomy_tools_post(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['pix_tax_tool_action'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_categories' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'pix-gallery-ratings' ), 403 );
	}
	if ( ! isset( $_POST['pix_tax_tool_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( (string) wp_unslash( $_POST['pix_tax_tool_nonce'] ) ), 'pix_tax_tools' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'pix-gallery-ratings' ), 403 );
	}

	$action   = sanitize_key( (string) wp_unslash( $_POST['pix_tax_tool_action'] ) );
	$taxonomy = sanitize_key( (string) wp_unslash( $_POST['taxonomy'] ?? 'post_tag' ) );
	if ( ! in_array( $taxonomy, array( 'post_tag', 'pix_series' ), true ) || ! taxonomy_exists( $taxonomy ) ) {
		$taxonomy = 'post_tag';
	}

	$redirect = admin_url( 'admin.php?page=pix-gallery-taxonomy-tools&tax=' . $taxonomy );

	if ( 'merge' === $action ) {
		$source_ids = isset( $_POST['source_ids'] ) ? array_filter( array_map( 'absint', (array) $_POST['source_ids'] ) ) : array();
		$target_id  = absint( $_POST['target_id'] ?? 0 );
		$new_name   = trim( sanitize_text_field( (string) wp_unslash( $_POST['target_new_name'] ?? '' ) ) );

		if ( empty( $source_ids ) ) {
			wp_safe_redirect( add_query_arg( 'msg', 'no_sources', $redirect ) );
			exit;
		}

		$target_term = null;
		if ( '' !== $new_name ) {
			$existing = get_term_by( 'name', $new_name, $taxonomy );
			if ( $existing instanceof WP_Term ) {
				$target_term = $existing;
			} else {
				$created = wp_insert_term( $new_name, $taxonomy );
				if ( ! is_wp_error( $created ) && ! empty( $created['term_id'] ) ) {
					$target_term = get_term( (int) $created['term_id'], $taxonomy );
				}
			}
		} elseif ( $target_id > 0 ) {
			$target_term = get_term( $target_id, $taxonomy );
		}

		if ( ! $target_term instanceof WP_Term ) {
			wp_safe_redirect( add_query_arg( 'msg', 'invalid_target', $redirect ) );
			exit;
		}

		$merged_names = array();
		$reassigned   = 0;
		foreach ( $source_ids as $sid ) {
			if ( $sid === (int) $target_term->term_id ) {
				continue;
			}
			$src_term = get_term( $sid, $taxonomy );
			if ( ! $src_term instanceof WP_Term ) {
				continue;
			}
			$obj_ids = get_objects_in_term( $sid, $taxonomy );
			if ( is_array( $obj_ids ) ) {
				foreach ( $obj_ids as $oid ) {
					wp_set_object_terms( (int) $oid, array( (int) $target_term->term_id ), $taxonomy, true );
					++$reassigned;
				}
			}
			$merged_names[] = $src_term->name;
			wp_delete_term( $sid, $taxonomy );
		}

		if ( ! empty( $merged_names ) ) {
			if ( function_exists( 'pix_bump_cache_generation' ) ) {
				pix_bump_cache_generation( true, 'taxonomy-merge' );
			}
			if ( function_exists( 'pix_log_audit_event' ) ) {
				pix_log_audit_event(
					'tag_merged',
					$taxonomy,
					(int) $target_term->term_id,
					$target_term->name,
					array(
						'merged_from' => $merged_names,
						'reassigned'  => $reassigned,
					)
				);
			}
		}

		wp_safe_redirect( add_query_arg( array( 'msg' => 'merged', 'count' => count( $merged_names ) ), $redirect ) );
		exit;
	}

	if ( 'prune_unused' === $action ) {
		$terms  = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		$pruned = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( $term instanceof WP_Term && 0 === (int) $term->count ) {
					$pruned[] = $term->name;
					wp_delete_term( (int) $term->term_id, $taxonomy );
				}
			}
		}

		if ( ! empty( $pruned ) ) {
			if ( function_exists( 'pix_bump_cache_generation' ) ) {
				pix_bump_cache_generation( true, 'taxonomy-prune' );
			}
			if ( function_exists( 'pix_log_audit_event' ) ) {
				pix_log_audit_event(
					'tag_pruned',
					$taxonomy,
					0,
					$taxonomy,
					array(
						'pruned_count' => count( $pruned ),
						'sample'       => array_slice( $pruned, 0, 20 ),
					)
				);
			}
		}

		wp_safe_redirect( add_query_arg( array( 'msg' => 'pruned', 'count' => count( $pruned ) ), $redirect ) );
		exit;
	}
}
add_action( 'admin_init', 'pix_handle_taxonomy_tools_post' );

/**
 * Render the Tag & Series Cleanup admin screen.
 */
function pix_render_taxonomy_tools_page(): void {
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$taxonomy = isset( $_GET['tax'] ) ? sanitize_key( (string) wp_unslash( $_GET['tax'] ) ) : 'post_tag';
	if ( ! in_array( $taxonomy, array( 'post_tag', 'pix_series' ), true ) || ! taxonomy_exists( $taxonomy ) ) {
		$taxonomy = 'post_tag';
	}

	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
	$terms = is_array( $terms ) ? $terms : array();

	$dup_groups = pix_find_duplicate_term_groups( $terms );
	$unused     = array_values(
		array_filter(
			$terms,
			static function ( $t ): bool {
				return $t instanceof WP_Term && 0 === (int) $t->count;
			}
		)
	);

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$msg = isset( $_GET['msg'] ) ? sanitize_key( (string) wp_unslash( $_GET['msg'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1><?php esc_html_e( 'Tag & Series Cleanup', 'pix-gallery-ratings' ); ?></h1>
				<p class="description">
					<?php esc_html_e( 'Merge near-duplicate tags generated by vision models, consolidate series names, and prune unused terms.', 'pix-gallery-ratings' ); ?>
				</p>
			</div>
			<div class="pix-admin-header-actions">
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery' ) ); ?>"><?php esc_html_e( 'Overview', 'pix-gallery-ratings' ); ?></a>
				<?php if ( function_exists( 'pix_get_explore_page_url' ) && '' !== pix_get_explore_page_url() ) : ?>
					<a class="button" href="<?php echo esc_url( pix_get_explore_page_url() ); ?>"><?php esc_html_e( 'Explore Directory ↗', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( 'merged' === $msg ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( _n( 'Merged %d term successfully.', 'Merged %d terms successfully.', $count, 'pix-gallery-ratings' ), $count ) ); ?></p></div>
		<?php elseif ( 'pruned' === $msg ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( _n( 'Deleted %d unused term.', 'Deleted %d unused terms.', $count, 'pix-gallery-ratings' ), $count ) ); ?></p></div>
		<?php elseif ( 'no_sources' === $msg || 'invalid_target' === $msg ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Please select at least one source term and a valid target term.', 'pix-gallery-ratings' ); ?></p></div>
		<?php endif; ?>

		<div class="pix-admin-kpi-grid">
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php echo 'pix_series' === $taxonomy ? esc_html__( 'Total Series', 'pix-gallery-ratings' ) : esc_html__( 'Total Tags', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format_i18n( count( $terms ) ) ); ?></div>
			</div>
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Near-Duplicate Groups', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format_i18n( count( $dup_groups ) ) ); ?></div>
			</div>
			<div class="pix-admin-kpi">
				<div class="pix-admin-kpi-label"><?php esc_html_e( 'Unused Terms', 'pix-gallery-ratings' ); ?></div>
				<div class="pix-admin-kpi-value"><?php echo esc_html( number_format_i18n( count( $unused ) ) ); ?></div>
			</div>
		</div>

		<h2 class="nav-tab-wrapper" style="margin-top:8px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-taxonomy-tools&tax=post_tag' ) ); ?>" class="nav-tab <?php echo 'post_tag' === $taxonomy ? 'nav-tab-active' : ''; ?>">
				<?php esc_html_e( 'Tags', 'pix-gallery-ratings' ); ?>
			</a>
			<?php if ( taxonomy_exists( 'pix_series' ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-taxonomy-tools&tax=pix_series' ) ); ?>" class="nav-tab <?php echo 'pix_series' === $taxonomy ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Series', 'pix-gallery-ratings' ); ?>
				</a>
			<?php endif; ?>
		</h2>

		<div class="pix-admin-card">
			<h2><?php esc_html_e( 'Detected Near-Duplicate Groups', 'pix-gallery-ratings' ); ?> (<?php echo esc_html( (string) count( $dup_groups ) ); ?>)</h2>
			<?php if ( empty( $dup_groups ) ) : ?>
				<p><?php esc_html_e( 'No near-duplicate terms detected.', 'pix-gallery-ratings' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Primary (Target)', 'pix-gallery-ratings' ); ?></th>
							<th><?php esc_html_e( 'Duplicate(s) to Merge', 'pix-gallery-ratings' ); ?></th>
							<th><?php esc_html_e( 'Action', 'pix-gallery-ratings' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $dup_groups as $group ) : ?>
							<?php
							$primary = $group[0];
							$others  = array_slice( $group, 1 );
							?>
							<tr>
								<td><strong><?php echo esc_html( $primary->name ); ?></strong> (<?php echo esc_html( (string) $primary->count ); ?>)</td>
								<td>
									<?php
									$parts = array();
									foreach ( $others as $o ) {
										$parts[] = $o->name . ' (' . $o->count . ')';
									}
									echo esc_html( implode( ', ', $parts ) );
									?>
								</td>
								<td>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field( 'pix_tax_tools', 'pix_tax_tool_nonce' ); ?>
										<input type="hidden" name="pix_tax_tool_action" value="merge" />
										<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>" />
										<input type="hidden" name="target_id" value="<?php echo esc_attr( (string) $primary->term_id ); ?>" />
										<?php foreach ( $others as $o ) : ?>
											<input type="hidden" name="source_ids[]" value="<?php echo esc_attr( (string) $o->term_id ); ?>" />
										<?php endforeach; ?>
										<button type="submit" class="button button-primary button-small">
											<?php echo esc_html( sprintf( __( 'Merge into "%s"', 'pix-gallery-ratings' ), $primary->name ) ); ?>
										</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div class="pix-admin-card">
			<h2><?php esc_html_e( 'Manual Merge', 'pix-gallery-ratings' ); ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'pix_tax_tools', 'pix_tax_tool_nonce' ); ?>
				<input type="hidden" name="pix_tax_tool_action" value="merge" />
				<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="pix-merge-sources"><?php esc_html_e( 'Source Terms (will be deleted)', 'pix-gallery-ratings' ); ?></label></th>
						<td>
							<select id="pix-merge-sources" name="source_ids[]" multiple size="10" style="min-width:280px;">
								<?php foreach ( $terms as $term ) : ?>
									<option value="<?php echo esc_attr( (string) $term->term_id ); ?>">
										<?php echo esc_html( $term->name . ' (' . $term->count . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pix-merge-target"><?php esc_html_e( 'Target Existing Term', 'pix-gallery-ratings' ); ?></label></th>
						<td>
							<select id="pix-merge-target" name="target_id" style="min-width:280px;">
								<option value="0"><?php esc_html_e( '— Select target —', 'pix-gallery-ratings' ); ?></option>
								<?php foreach ( $terms as $term ) : ?>
									<option value="<?php echo esc_attr( (string) $term->term_id ); ?>">
										<?php echo esc_html( $term->name . ' (' . $term->count . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pix-merge-new"><?php esc_html_e( 'Or Create New Target Name', 'pix-gallery-ratings' ); ?></label></th>
						<td><input type="text" id="pix-merge-new" name="target_new_name" class="regular-text" placeholder="<?php esc_attr_e( 'Optional replacement term name', 'pix-gallery-ratings' ); ?>" /></td>
					</tr>
				</table>
				<?php submit_button( __( 'Merge Selected Terms', 'pix-gallery-ratings' ) ); ?>
			</form>
		</div>

		<div class="pix-admin-card">
			<h2><?php esc_html_e( 'Unused Terms', 'pix-gallery-ratings' ); ?> (<?php echo esc_html( (string) count( $unused ) ); ?>)</h2>
			<?php if ( empty( $unused ) ) : ?>
				<p><?php esc_html_e( 'No unused terms found.', 'pix-gallery-ratings' ); ?></p>
			<?php else : ?>
				<p>
					<?php
					$names = array_map(
						static function ( WP_Term $t ): string {
							return $t->name;
						},
						array_slice( $unused, 0, 40 )
					);
					echo esc_html( implode( ', ', $names ) );
					if ( count( $unused ) > 40 ) {
						echo ' ' . esc_html( sprintf( __( '…and %d more.', 'pix-gallery-ratings' ), count( $unused ) - 40 ) );
					}
					?>
				</p>
				<form method="post" onsubmit="return confirm('Delete all unused terms?');">
					<?php wp_nonce_field( 'pix_tax_tools', 'pix_tax_tool_nonce' ); ?>
					<input type="hidden" name="pix_tax_tool_action" value="prune_unused" />
					<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>" />
					<button type="submit" class="button button-secondary">
						<?php echo esc_html( sprintf( __( 'Delete All %d Unused Terms', 'pix-gallery-ratings' ), count( $unused ) ) ); ?>
					</button>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Compute viewer-safe Explore directory data (cached per viewer cache bucket).
 *
 * @return array<string, mixed>
 */
function pix_get_explore_directory_data(): array {
	$bucket    = function_exists( 'pix_get_viewer_cache_bucket' ) ? pix_get_viewer_cache_bucket() : 'default';
	$cache_key = 'explore_dir:' . $bucket;

	if ( function_exists( 'pix_cache_get' ) ) {
		$hit    = false;
		$cached = pix_cache_get( $cache_key, $hit, 'terms' );
		if ( $hit && is_array( $cached ) ) {
			return $cached;
		}
	}

	$tax_clauses = array();
	if ( function_exists( 'pix_build_rating_tax_clauses' ) ) {
		$tax_clauses = pix_build_rating_tax_clauses( false );
	}

	$query_args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => 1000,
		'fields'              => 'ids',
		'orderby'             => 'date',
		'order'               => 'DESC',
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	);
	if ( ! empty( $tax_clauses ) ) {
		$query_args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_clauses );
	}

	$visible_ids = get_posts( $query_args );
	$visible_ids = is_array( $visible_ids ) ? array_map( 'intval', $visible_ids ) : array();

	$categories = array();
	$series     = array();
	$tags       = array();
	$models     = array();

	if ( ! empty( $visible_ids ) ) {
		$collect_tax = static function ( string $taxonomy, array &$bucket_map ) use ( $visible_ids ): void {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				return;
			}
			foreach ( $visible_ids as $pid ) {
				$post_terms = get_the_terms( $pid, $taxonomy );
				if ( ! is_array( $post_terms ) ) {
					continue;
				}
				foreach ( $post_terms as $term ) {
					if ( ! $term instanceof WP_Term ) {
						continue;
					}
					if ( 'category' === $taxonomy && 'uncategorized' === $term->slug ) {
						continue;
					}
					$slug = $term->slug;
					if ( ! isset( $bucket_map[ $slug ] ) ) {
						$bucket_map[ $slug ] = array(
							'slug'          => $slug,
							'name'          => $term->name,
							'count'         => 0,
							'cover'         => '',
							'cover_safe'    => false,
							'cover_blurred' => false,
							'url'           => (string) get_term_link( $term ),
						);
					}
					if ( 'post_tag' !== $taxonomy && function_exists( 'pix_get_artwork_image_url' ) && empty( $bucket_map[ $slug ]['cover_safe'] ) ) {
						$post_rating = function_exists( 'pix_get_post_rating' ) ? pix_get_post_rating( $pid ) : array( 'slug' => 'g' );
						$is_explicit = function_exists( 'pix_is_explicit_rating' ) && pix_is_explicit_rating( (string) ( $post_rating['slug'] ?? 'g' ) );
						$is_blurred  = function_exists( 'pix_should_blur_post' ) && pix_should_blur_post( $pid );
						$is_safe     = ! $is_explicit && ! $is_blurred;
						if ( $is_safe ) {
							$url = pix_get_artwork_image_url( $pid, 'pix-card' );
							if ( '' !== $url ) {
								$bucket_map[ $slug ]['cover']         = $url;
								$bucket_map[ $slug ]['cover_safe']    = true;
								$bucket_map[ $slug ]['cover_blurred'] = false;
							}
						} elseif ( '' === $bucket_map[ $slug ]['cover'] ) {
							$url = pix_get_artwork_image_url( $pid, 'pix-card' );
							if ( '' !== $url ) {
								$bucket_map[ $slug ]['cover']         = $url;
								$bucket_map[ $slug ]['cover_blurred'] = ( $is_blurred || $is_explicit );
							}
						}
					}
					++$bucket_map[ $slug ]['count'];
				}
			}
		};

		$collect_tax( 'category', $categories );
		$collect_tax( 'pix_series', $series );
		$collect_tax( 'post_tag', $tags );

		foreach ( $visible_ids as $pid ) {
			$model = trim( (string) get_post_meta( $pid, 'pix_gen_model', true ) );
			if ( '' === $model ) {
				continue;
			}
			if ( ! isset( $models[ $model ] ) ) {
				$models[ $model ] = array(
					'name'  => $model,
					'count' => 0,
					'url'   => add_query_arg( 's', $model, home_url( '/' ) ),
				);
			}
			++$models[ $model ]['count'];
		}
	}

	$sort_desc = static function ( array &$map ): void {
		uasort(
			$map,
			static function ( array $a, array $b ): int {
				$cmp = (int) $b['count'] <=> (int) $a['count'];
				return 0 !== $cmp ? $cmp : strcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);
		$map = array_values( $map );
	};

	$sort_desc( $categories );
	$sort_desc( $series );
	$sort_desc( $tags );
	$sort_desc( $models );

	$data = array(
		'total_visible' => count( $visible_ids ),
		'categories'    => $categories,
		'series'        => $series,
		'tags'          => $tags,
		'models'        => $models,
	);

	if ( function_exists( 'pix_cache_set' ) ) {
		pix_cache_set( $cache_key, $data, null, 'terms' );
	}

	return $data;
}

/**
 * Shortcode [pix_explore] rendering the viewer-safe Explore directory.
 */
function pix_render_explore_shortcode(): string {
	$data = pix_get_explore_directory_data();

	wp_enqueue_style(
		'pix-taxonomy-tools',
		PIX_RATINGS_URL . 'assets/pix-taxonomy-tools.css',
		array( 'pix-ratings' ),
		PIX_RATINGS_VERSION
	);

	ob_start();
	?>
	<div class="pix-explore-wrap" data-pix-explore>
		<div class="pix-explore-hero">
			<div>
				<span class="pix-prefs-eyebrow"><?php esc_html_e( 'Explore Directory', 'pix-gallery-ratings' ); ?></span>
				<h2><?php esc_html_e( 'Browse Categories, Series, Models & Tags', 'pix-gallery-ratings' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %d: Number of artworks visible to this visitor */
						esc_html( _n( 'Counts reflect %d artwork visible under your current content preferences.', 'Counts reflect %d artworks visible under your current content preferences.', (int) $data['total_visible'], 'pix-gallery-ratings' ) ),
						(int) $data['total_visible']
					);
					?>
				</p>
			</div>
			<a class="pix-btn pix-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to Gallery', 'pix-gallery-ratings' ); ?></a>
		</div>

		<?php if ( ! empty( $data['categories'] ) ) : ?>
			<section class="pix-explore-section">
				<h3><?php esc_html_e( 'Categories', 'pix-gallery-ratings' ); ?></h3>
				<div class="pix-explore-card-grid">
					<?php foreach ( $data['categories'] as $cat ) : ?>
						<a class="pix-explore-card" href="<?php echo esc_url( $cat['url'] ); ?>">
							<?php if ( '' !== $cat['cover'] ) : ?>
								<img class="pix-explore-cover<?php echo ! empty( $cat['cover_blurred'] ) ? ' is-blurred' : ''; ?>" src="<?php echo esc_url( $cat['cover'] ); ?>" alt="" loading="lazy" />
							<?php endif; ?>
							<div class="pix-explore-card-meta">
								<strong><?php echo esc_html( $cat['name'] ); ?></strong>
								<span><?php echo esc_html( sprintf( _n( '%d artwork', '%d artworks', (int) $cat['count'], 'pix-gallery-ratings' ), (int) $cat['count'] ) ); ?></span>
							</div>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( ! empty( $data['series'] ) ) : ?>
			<section class="pix-explore-section">
				<h3><?php esc_html_e( 'Series', 'pix-gallery-ratings' ); ?></h3>
				<div class="pix-explore-card-grid">
					<?php foreach ( $data['series'] as $ser ) : ?>
						<a class="pix-explore-card" href="<?php echo esc_url( $ser['url'] ); ?>">
							<?php if ( '' !== $ser['cover'] ) : ?>
								<img class="pix-explore-cover<?php echo ! empty( $ser['cover_blurred'] ) ? ' is-blurred' : ''; ?>" src="<?php echo esc_url( $ser['cover'] ); ?>" alt="" loading="lazy" />
							<?php endif; ?>
							<div class="pix-explore-card-meta">
								<strong><?php echo esc_html( $ser['name'] ); ?></strong>
								<span><?php echo esc_html( sprintf( _n( '%d artwork', '%d artworks', (int) $ser['count'], 'pix-gallery-ratings' ), (int) $ser['count'] ) ); ?></span>
							</div>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( ! empty( $data['models'] ) ) : ?>
			<section class="pix-explore-section">
				<h3><?php esc_html_e( 'AI Models', 'pix-gallery-ratings' ); ?></h3>
				<div class="pix-explore-tag-cloud">
					<?php foreach ( $data['models'] as $model ) : ?>
						<a class="pix-explore-pill is-model" href="<?php echo esc_url( $model['url'] ); ?>">
							<span><?php echo esc_html( $model['name'] ); ?></span>
							<small><?php echo esc_html( (string) $model['count'] ); ?></small>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( ! empty( $data['tags'] ) ) : ?>
			<section class="pix-explore-section">
				<div class="pix-explore-tags-head">
					<h3><?php esc_html_e( 'Tags', 'pix-gallery-ratings' ); ?> (<?php echo esc_html( (string) count( $data['tags'] ) ); ?>)</h3>
					<div class="pix-explore-tags-controls">
						<input type="search" class="pix-explore-filter-input" data-pix-explore-tag-filter placeholder="<?php esc_attr_e( 'Filter tags…', 'pix-gallery-ratings' ); ?>" />
						<select class="pix-explore-sort-select" data-pix-explore-tag-sort aria-label="<?php esc_attr_e( 'Sort tags', 'pix-gallery-ratings' ); ?>">
							<option value="popular"><?php esc_html_e( 'Popular', 'pix-gallery-ratings' ); ?></option>
							<option value="alpha"><?php esc_html_e( 'A–Z', 'pix-gallery-ratings' ); ?></option>
						</select>
					</div>
				</div>
				<div class="pix-explore-tag-cloud" data-pix-explore-tag-list>
					<?php foreach ( $data['tags'] as $tag ) : ?>
						<a
							class="pix-explore-pill"
							href="<?php echo esc_url( $tag['url'] ); ?>"
							data-name="<?php echo esc_attr( strtolower( $tag['name'] ) ); ?>"
							data-count="<?php echo esc_attr( (string) $tag['count'] ); ?>"
						>
							<span>#<?php echo esc_html( $tag['name'] ); ?></span>
							<small><?php echo esc_html( (string) $tag['count'] ); ?></small>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>
	</div>
	<script>
	(function () {
		var root = document.querySelector('[data-pix-explore]');
		if (!root) { return; }
		var input = root.querySelector('[data-pix-explore-tag-filter]');
		var sortSel = root.querySelector('[data-pix-explore-tag-sort]');
		var list = root.querySelector('[data-pix-explore-tag-list]');
		if (!list) { return; }
		var items = Array.prototype.slice.call(list.children);
		function update() {
			var q = input ? input.value.trim().toLowerCase() : '';
			var mode = sortSel ? sortSel.value : 'popular';
			var sorted = items.slice().sort(function (a, b) {
				if (mode === 'alpha') {
					return (a.dataset.name || '').localeCompare(b.dataset.name || '');
				}
				var dc = (parseInt(b.dataset.count, 10) || 0) - (parseInt(a.dataset.count, 10) || 0);
				return dc !== 0 ? dc : (a.dataset.name || '').localeCompare(b.dataset.name || '');
			});
			sorted.forEach(function (el) {
				var match = !q || (el.dataset.name || '').indexOf(q) !== -1;
				el.hidden = !match;
				list.appendChild(el);
			});
		}
		if (input) { input.addEventListener('input', update); }
		if (sortSel) { sortSel.addEventListener('change', update); }
	})();
	</script>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'pix_explore', 'pix_render_explore_shortcode' );
