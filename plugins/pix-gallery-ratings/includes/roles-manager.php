<?php
/**
 * Granular Roles, Permissions & Role Manager: built-in Pix capabilities,
 * default Pix roles (Artwork Reviewer, Gallery Moderator, Gallery Curator),
 * custom roles & custom capabilities CRUD, REST API, and [pix_role_manager] shortcode.
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_ROLES_SCHEMA_VERSION', 4 );

/**
 * Return the built-in Pix capability groups and definitions.
 *
 * @return array<int, array{
 *     id: string,
 *     label: string,
 *     description: string,
 *     capabilities: array<int, array{
 *         slug: string,
 *         label: string,
 *         description: string,
 *         requires_wp: array<int, string>
 *     }>
 * }>
 */
function pix_get_builtin_capability_groups(): array {
	return array(
		array(
			'id'           => 'upload',
			'label'        => __( 'Uploads', 'pix-gallery-ratings' ),
			'description'  => __( 'Allow manual artwork uploads through the front-end /upload/ page.', 'pix-gallery-ratings' ),
			'capabilities' => array(
				array(
					'slug'        => 'pix_upload_artworks',
					'label'       => __( 'Upload Artworks (Web UI)', 'pix-gallery-ratings' ),
					'description' => __( 'Access /upload/ to upload single artworks or multi-image sets with ratings, tags, and AI generation metadata.', 'pix-gallery-ratings' ),
					'requires_wp' => array(
						'read',
						'edit_posts',
						'upload_files',
					),
				),
			),
		),
		array(
			'id'           => 'review',
			'label'        => __( 'Review Queue', 'pix-gallery-ratings' ),
			'description'  => __( 'Access the pending upload approval wizard and publish queue.', 'pix-gallery-ratings' ),
			'capabilities' => array(
				array(
					'slug'        => 'pix_approve_artworks',
					'label'       => __( 'Approve & Review Pending Artworks', 'pix-gallery-ratings' ),
					'description' => __( 'Access /review/, edit pending metadata, approve & publish, and trash pending uploads.', 'pix-gallery-ratings' ),
					'requires_wp' => array(
						'read',
						'edit_posts',
						'edit_others_posts',
						'publish_posts',
						'delete_posts',
						'delete_others_posts',
						'read_private_posts',
					),
				),
			),
		),
		array(
			'id'           => 'published',
			'label'        => __( 'Published Gallery & Viewers', 'pix-gallery-ratings' ),
			'description'  => __( 'Manage already-published artworks from the main gallery, Bulk Edit, Slideshow, Lightbox, and Single Artwork pages.', 'pix-gallery-ratings' ),
			'capabilities' => array(
				array(
					'slug'        => 'pix_edit_published_artworks',
					'label'       => __( 'Edit Published Artwork Metadata', 'pix-gallery-ratings' ),
					'description' => __( 'Use Bulk Edit to update age rating, AI origin, categories, tags, and series on published artworks.', 'pix-gallery-ratings' ),
					'requires_wp' => array(
						'read',
						'edit_posts',
						'edit_others_posts',
						'edit_published_posts',
					),
				),
				array(
					'slug'        => 'pix_unapprove_artworks',
					'label'       => __( 'Unapprove Published Artworks', 'pix-gallery-ratings' ),
					'description' => __( 'Move already-published artworks back to Pending status from Bulk Edit.', 'pix-gallery-ratings' ),
					'requires_wp' => array(
						'read',
						'edit_posts',
						'edit_others_posts',
						'edit_published_posts',
					),
				),
				array(
					'slug'        => 'pix_trash_published_artworks',
					'label'       => __( 'Trash Published Artworks', 'pix-gallery-ratings' ),
					'description' => __( 'Move already-published artworks to Trash from Slideshow, Lightbox, Single Artwork page, and Bulk Edit.', 'pix-gallery-ratings' ),
					'requires_wp' => array(
						'read',
						'delete_posts',
						'delete_others_posts',
						'delete_published_posts',
					),
				),
			),
		),
		array(
			'id'           => 'ai',
			'label'        => __( 'AI Tools', 'pix-gallery-ratings' ),
			'description'  => __( 'Control access to configured external AI classification providers.', 'pix-gallery-ratings' ),
			'capabilities' => array(
				array(
					'slug'        => 'pix_use_ai_reclassify',
					'label'       => __( 'Use AI Agent Reclassification', 'pix-gallery-ratings' ),
					'description' => __( 'Send artworks to configured AI agents for reclassification and pick a personal default AI provider.', 'pix-gallery-ratings' ),
					'requires_wp' => array( 'read' ),
				),
			),
		),
		array(
			'id'           => 'roles',
			'label'        => __( 'Role Administration', 'pix-gallery-ratings' ),
			'description'  => __( 'Delegate management of Pix roles, custom permissions, and user role assignments.', 'pix-gallery-ratings' ),
			'capabilities' => array(
				array(
					'slug'        => 'pix_manage_roles',
					'label'       => __( 'Manage Roles & Permissions', 'pix-gallery-ratings' ),
					'description' => __( 'Access /roles/, manage role capabilities, create/delete custom roles and permissions, and assign user roles.', 'pix-gallery-ratings' ),
					'requires_wp' => array( 'read' ),
				),
				array(
					'slug'        => 'pix_view_audit_log',
					'label'       => __( 'View Moderation Audit Log', 'pix-gallery-ratings' ),
					'description' => __( 'Inspect and export the Pix Gallery moderation and activity audit log (also exposed via pix/get-audit-log ability).', 'pix-gallery-ratings' ),
					'requires_wp' => array( 'read' ),
				),
			),
		),
	);
}

/**
 * Return a flat associative map of built-in Pix capabilities keyed by slug.
 *
 * @return array<string, array{slug: string, label: string, description: string, group: string, requires_wp: array<int, string>}>
 */
function pix_get_builtin_capabilities(): array {
	$flat = array();
	foreach ( pix_get_builtin_capability_groups() as $group ) {
		foreach ( $group['capabilities'] as $cap ) {
			$flat[ $cap['slug'] ] = array(
				'slug'        => $cap['slug'],
				'label'       => $cap['label'],
				'description' => $cap['description'],
				'group'       => $group['id'],
				'requires_wp' => $cap['requires_wp'],
			);
		}
	}

	return $flat;
}

/**
 * Return curated WordPress core post capabilities shown in the optional accordion.
 *
 * @return array<int, array{slug: string, label: string, description: string}>
 */
function pix_get_wp_core_post_capabilities(): array {
	return array(
		array(
			'slug'        => 'read',
			'label'       => __( 'Read', 'pix-gallery-ratings' ),
			'description' => __( 'Basic access to log in and read public content and profile screens.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'edit_posts',
			'label'       => __( 'Edit Own Posts', 'pix-gallery-ratings' ),
			'description' => __( 'Edit own draft and pending artworks.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'edit_others_posts',
			'label'       => __( "Edit Others' Posts", 'pix-gallery-ratings' ),
			'description' => __( 'Edit artworks created by other authors.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'edit_published_posts',
			'label'       => __( 'Edit Published Posts', 'pix-gallery-ratings' ),
			'description' => __( 'Modify artworks that are already published.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'publish_posts',
			'label'       => __( 'Publish Posts', 'pix-gallery-ratings' ),
			'description' => __( 'Publish artworks live to the gallery.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'delete_posts',
			'label'       => __( 'Delete Own Posts', 'pix-gallery-ratings' ),
			'description' => __( 'Move own draft or pending artworks to Trash.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'delete_others_posts',
			'label'       => __( "Delete Others' Posts", 'pix-gallery-ratings' ),
			'description' => __( 'Move artworks uploaded by other authors to Trash.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'delete_published_posts',
			'label'       => __( 'Delete Published Posts', 'pix-gallery-ratings' ),
			'description' => __( 'Move already-published artworks to Trash.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'read_private_posts',
			'label'       => __( 'Read Private Posts', 'pix-gallery-ratings' ),
			'description' => __( 'View private posts and restricted items in wp-admin.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'upload_files',
			'label'       => __( 'Upload Files', 'pix-gallery-ratings' ),
			'description' => __( 'Upload images and media attachments to the Media Library.', 'pix-gallery-ratings' ),
		),
		array(
			'slug'        => 'manage_categories',
			'label'       => __( 'Manage Categories & Tags', 'pix-gallery-ratings' ),
			'description' => __( 'Create, rename, and organize categories and taxonomy terms.', 'pix-gallery-ratings' ),
		),
	);
}

/**
 * Return sensitive WordPress admin capabilities that non-admins cannot grant/revoke
 * and that custom capabilities cannot collide with.
 *
 * @return array<int, string>
 */
function pix_get_protected_admin_capabilities(): array {
	return array(
		'manage_options',
		'activate_plugins',
		'edit_users',
		'promote_users',
		'delete_users',
		'create_users',
		'install_plugins',
		'update_plugins',
		'delete_plugins',
		'update_core',
		'unfiltered_html',
		'edit_themes',
		'install_themes',
		'delete_themes',
		'switch_themes',
		'edit_plugins',
		'manage_network',
		'manage_sites',
		'manage_network_users',
		'manage_network_plugins',
		'manage_network_themes',
		'manage_network_options',
	);
}

/**
 * Return default Pix role definitions and their baseline capabilities.
 *
 * @return array<string, array{name: string, description: string, caps: array<string, bool>}>
 */
function pix_get_default_pix_roles(): array {
	$reviewer_caps = array(
		'read'                  => true,
		'edit_posts'            => true,
		'edit_others_posts'     => true,
		'publish_posts'         => true,
		'delete_posts'          => true,
		'delete_others_posts'   => true,
		'read_private_posts'    => true,
		'upload_files'          => true,
		'pix_upload_artworks'   => true,
		'pix_approve_artworks'  => true,
		'pix_use_ai_reclassify' => true,
	);

	$moderator_caps = array_merge(
		$reviewer_caps,
		array(
			'edit_published_posts'         => true,
			'delete_published_posts'       => true,
			'pix_edit_published_artworks'  => true,
			'pix_unapprove_artworks'       => true,
			'pix_trash_published_artworks' => true,
		)
	);

	$curator_caps = array(
		'read'                        => true,
		'edit_posts'                  => true,
		'edit_others_posts'           => true,
		'edit_published_posts'        => true,
		'pix_edit_published_artworks' => true,
		'pix_view_audit_log'          => true,
	);

	return array(
		'pix_reviewer'  => array(
			'name'        => __( 'Artwork Reviewer', 'pix-gallery-ratings' ),
			'description' => __( 'Reviews pending uploads in /review/, edits pending metadata, runs AI reclassification, and publishes or trashes pending submissions. Cannot edit, unapprove, or trash already-published artworks.', 'pix-gallery-ratings' ),
			'caps'        => $reviewer_caps,
		),
		'pix_moderator' => array(
			'name'        => __( 'Gallery Moderator', 'pix-gallery-ratings' ),
			'description' => __( 'Full review and gallery moderation access: approve pending uploads, edit published metadata, unapprove back to pending, trash published artworks, and run AI reclassification.', 'pix-gallery-ratings' ),
			'caps'        => $moderator_caps,
		),
		'pix_curator'   => array(
			'name'        => __( 'Gallery Curator', 'pix-gallery-ratings' ),
			'description' => __( 'Organizes already-published artworks (ratings, AI origin, categories, tags, series) via Bulk Edit without publishing, unapproving, or trashing rights.', 'pix-gallery-ratings' ),
			'caps'        => $curator_caps,
		),
	);
}

/**
 * Return default Pix capabilities granted to WordPress core roles.
 *
 * @return array<string, array<int, string>>
 */
function pix_get_default_wp_role_pix_caps(): array {
	return array(
		'administrator' => array(
			'pix_upload_artworks',
			'pix_approve_artworks',
			'pix_edit_published_artworks',
			'pix_unapprove_artworks',
			'pix_trash_published_artworks',
			'pix_use_ai_reclassify',
			'pix_manage_roles',
			'pix_view_audit_log',
		),
		'editor'        => array(
			'pix_upload_artworks',
			'pix_approve_artworks',
			'pix_edit_published_artworks',
			'pix_unapprove_artworks',
			'pix_trash_published_artworks',
			'pix_use_ai_reclassify',
		),
		'author'        => array(
			'pix_upload_artworks',
		),
	);
}

/**
 * Return all core WordPress role slugs that cannot be deleted.
 *
 * @return array<int, string>
 */
function pix_get_core_wp_role_slugs(): array {
	return array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' );
}

/**
 * Seed or upgrade default Pix roles and capabilities without overwriting user edits
 * after the schema version has been seeded. Pass $force_reset = true to restore defaults.
 */
function pix_sync_roles_and_caps( bool $force_reset = false ): void {
	$default_roles   = pix_get_default_pix_roles();
	$wp_role_caps    = pix_get_default_wp_role_pix_caps();
	$builtin_pix     = array_keys( pix_get_builtin_capabilities() );
	$curated_wp_caps = wp_list_pluck( pix_get_wp_core_post_capabilities(), 'slug' );
	$managed_caps    = array_values( array_unique( array_merge( $builtin_pix, $curated_wp_caps ) ) );
	$seeded_version  = (int) get_option( 'pix_roles_seeded_version', 0 );

	if ( $force_reset || $seeded_version < PIX_ROLES_SCHEMA_VERSION ) {
		foreach ( $default_roles as $role_slug => $role_def ) {
			$role = get_role( $role_slug );
			if ( ! $role instanceof WP_Role ) {
				add_role( $role_slug, $role_def['name'], $role_def['caps'] );
				continue;
			}

			if ( $force_reset ) {
				foreach ( $managed_caps as $cap_slug ) {
					if ( ! empty( $role_def['caps'][ $cap_slug ] ) ) {
						$role->add_cap( $cap_slug );
					} else {
						$role->remove_cap( $cap_slug );
					}
				}
			} else {
				foreach ( $role_def['caps'] as $cap_slug => $grant ) {
					if ( $grant ) {
						$role->add_cap( $cap_slug );
					}
				}
				if ( 'pix_reviewer' === $role_slug ) {
					$disallow_on_reviewer = array(
						'edit_published_posts',
						'delete_published_posts',
						'pix_edit_published_artworks',
						'pix_unapprove_artworks',
						'pix_trash_published_artworks',
					);
					foreach ( $disallow_on_reviewer as $disallowed_cap ) {
						$role->remove_cap( $disallowed_cap );
					}
				}
			}
		}

		foreach ( $wp_role_caps as $wp_slug => $caps_to_grant ) {
			$role = get_role( $wp_slug );
			if ( ! $role instanceof WP_Role ) {
				continue;
			}
			foreach ( $caps_to_grant as $cap_slug ) {
				$role->add_cap( $cap_slug );
			}
			if ( $force_reset && 'editor' === $wp_slug ) {
				$role->remove_cap( 'pix_manage_roles' );
			}
		}

		update_option( 'pix_roles_seeded_version', PIX_ROLES_SCHEMA_VERSION );
	}

	// Lockout protection: administrator always keeps manage_options and pix_manage_roles.
	$admin_role = get_role( 'administrator' );
	if ( $admin_role instanceof WP_Role ) {
		if ( empty( $admin_role->capabilities['manage_options'] ) ) {
			$admin_role->add_cap( 'manage_options' );
		}
		if ( empty( $admin_role->capabilities['pix_manage_roles'] ) ) {
			$admin_role->add_cap( 'pix_manage_roles' );
		}
	}
}

/**
 * Resolve a user ID for capability helpers (defaults to current logged-in user).
 */
function pix_resolve_cap_user_id( ?int $user_id = null ): int {
	if ( null !== $user_id ) {
		return max( 0, $user_id );
	}
	return is_user_logged_in() ? get_current_user_id() : 0;
}

/**
 * Check whether a user can access the front-end /upload/ page to submit artworks.
 */
function pix_current_user_can_upload( ?int $user_id = null ): bool {
	$uid = pix_resolve_cap_user_id( $user_id );
	if ( $uid <= 0 ) {
		return false;
	}
	if ( user_can( $uid, 'manage_options' ) ) {
		return true;
	}
	return user_can( $uid, 'pix_upload_artworks' )
		&& user_can( $uid, 'upload_files' )
		&& user_can( $uid, 'edit_posts' );
}

/**
 * Check whether a user can access the Role & Permission Manager.
 */
function pix_current_user_can_manage_roles( ?int $user_id = null ): bool {
	$uid = pix_resolve_cap_user_id( $user_id );
	if ( $uid <= 0 ) {
		return false;
	}
	return user_can( $uid, 'pix_manage_roles' ) || user_can( $uid, 'manage_options' );
}

/**
 * Check whether a user can edit metadata on already-published artworks via Bulk Edit.
 */
function pix_current_user_can_edit_published( ?int $user_id = null ): bool {
	$uid = pix_resolve_cap_user_id( $user_id );
	if ( $uid <= 0 ) {
		return false;
	}
	$has_pix = user_can( $uid, 'pix_edit_published_artworks' ) || user_can( $uid, 'manage_options' );
	$has_wp  = user_can( $uid, 'edit_published_posts' ) || user_can( $uid, 'edit_others_posts' );
	return $has_pix && $has_wp;
}

/**
 * Check whether a user can unapprove (move to Pending) already-published artworks.
 */
function pix_current_user_can_unapprove( ?int $user_id = null ): bool {
	$uid = pix_resolve_cap_user_id( $user_id );
	if ( $uid <= 0 ) {
		return false;
	}
	$has_pix = user_can( $uid, 'pix_unapprove_artworks' ) || user_can( $uid, 'manage_options' );
	$has_wp  = user_can( $uid, 'edit_published_posts' ) || user_can( $uid, 'edit_others_posts' );
	return $has_pix && $has_wp;
}

/**
 * Check whether a user can move already-published artworks to Trash.
 */
function pix_current_user_can_trash_published( ?int $user_id = null ): bool {
	$uid = pix_resolve_cap_user_id( $user_id );
	if ( $uid <= 0 ) {
		return false;
	}
	$has_pix = user_can( $uid, 'pix_trash_published_artworks' ) || user_can( $uid, 'manage_options' );
	$has_wp  = user_can( $uid, 'delete_published_posts' ) || user_can( $uid, 'delete_others_posts' );
	return $has_pix && $has_wp;
}

/**
 * Check whether a user can run AI Agent reclassification and choose a personal default AI agent.
 */
function pix_current_user_can_use_ai( ?int $user_id = null ): bool {
	$uid = pix_resolve_cap_user_id( $user_id );
	if ( $uid <= 0 ) {
		return false;
	}
	return user_can( $uid, 'pix_use_ai_reclassify' ) || user_can( $uid, 'manage_options' );
}

/**
 * Return custom user-defined capabilities stored in the pix_custom_capabilities option.
 *
 * @return array<string, array{slug: string, label: string, description: string}>
 */
function pix_get_custom_capabilities(): array {
	$raw = get_option( 'pix_custom_capabilities', array() );
	if ( ! is_array( $raw ) ) {
		return array();
	}

	$out = array();
	foreach ( $raw as $key => $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$slug = sanitize_key( (string) ( $entry['slug'] ?? $key ) );
		if ( '' === $slug || ! preg_match( '/^[a-z][a-z0-9_]{1,48}$/', $slug ) ) {
			continue;
		}
		$label = sanitize_text_field( (string) ( $entry['label'] ?? $slug ) );
		$desc  = sanitize_text_field( (string) ( $entry['description'] ?? '' ) );
		$out[ $slug ] = array(
			'slug'        => $slug,
			'label'       => '' !== $label ? $label : $slug,
			'description' => $desc,
		);
	}

	return $out;
}

/**
 * Return the list of capability slugs reserved against custom capability creation.
 *
 * @return array<int, string>
 */
function pix_get_reserved_capability_slugs(): array {
	$builtin = array_keys( pix_get_builtin_capabilities() );
	$core    = wp_list_pluck( pix_get_wp_core_post_capabilities(), 'slug' );
	$admin   = pix_get_protected_admin_capabilities();
	return array_values( array_unique( array_merge( $builtin, $core, $admin ) ) );
}

/**
 * Return the front-end Role Manager page URL, or empty string if none is configured/published.
 */
function pix_get_roles_page_url(): string {
	$page_id = absint( get_option( 'pix_roles_page_id', 0 ) );
	if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
		return (string) get_permalink( $page_id );
	}

	$page = get_page_by_path( 'roles' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		return (string) get_permalink( $page );
	}

	return '';
}

/**
 * Check whether the current front-end request is rendering the Role Manager page.
 */
function pix_is_role_manager_page(): bool {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return false;
	}

	$post_id = get_queried_object_id();
	if ( $post_id <= 0 ) {
		return false;
	}

	$configured_id = absint( get_option( 'pix_roles_page_id', 0 ) );
	if ( $configured_id > 0 && $post_id === $configured_id ) {
		return true;
	}

	$post = get_post( $post_id );
	return $post instanceof WP_Post && has_shortcode( $post->post_content, 'pix_role_manager' );
}

/**
 * Prevent caching on the Role Manager page.
 */
function pix_roles_send_nocache_headers(): void {
	if ( pix_is_role_manager_page() ) {
		nocache_headers();
	}
}
add_action( 'template_redirect', 'pix_roles_send_nocache_headers', 5 );

/**
 * Prevent search engines from indexing the Role Manager page.
 */
function pix_roles_output_noindex(): void {
	if ( pix_is_role_manager_page() ) {
		echo "<meta name=\"robots\" content=\"noindex, nofollow\" />\n";
	}
}
add_action( 'wp_head', 'pix_roles_output_noindex', 1 );

/**
 * Classify a role slug as 'core', 'pix', or 'custom'.
 */
function pix_classify_role_type( string $role_slug ): string {
	if ( in_array( $role_slug, pix_get_core_wp_role_slugs(), true ) ) {
		return 'core';
	}
	if ( array_key_exists( $role_slug, pix_get_default_pix_roles() ) ) {
		return 'pix';
	}
	return 'custom';
}

/**
 * Collect the full serialized state used by the Role Manager UI.
 *
 * @param array{search?: string, role?: string, page?: int, per_page?: int} $user_args Query args for the Users tab.
 * @return array<string, mixed>
 */
function pix_build_roles_manager_state( array $user_args = array() ): array {
	$wp_roles       = wp_roles();
	$user_counts    = count_users();
	$avail_roles    = isset( $user_counts['avail_roles'] ) && is_array( $user_counts['avail_roles'] ) ? $user_counts['avail_roles'] : array();
	$default_pix    = pix_get_default_pix_roles();
	$custom_caps    = pix_get_custom_capabilities();
	$builtin_groups = pix_get_builtin_capability_groups();
	$core_caps      = pix_get_wp_core_post_capabilities();
	$protected_caps = pix_get_protected_admin_capabilities();

	$all_tracked_caps = array_values(
		array_unique(
			array_merge(
				array_keys( pix_get_builtin_capabilities() ),
				wp_list_pluck( $core_caps, 'slug' ),
				array_keys( $custom_caps ),
				array( 'manage_options' )
			)
		)
	);

	$roles_list = array();
	foreach ( $wp_roles->roles as $slug => $data ) {
		$type     = pix_classify_role_type( $slug );
		$raw_caps = isset( $data['capabilities'] ) && is_array( $data['capabilities'] ) ? $data['capabilities'] : array();
		$caps_map = array();

		foreach ( $all_tracked_caps as $cap_slug ) {
			$caps_map[ $cap_slug ] = ! empty( $raw_caps[ $cap_slug ] );
		}

		$locked_caps = array();
		if ( 'administrator' === $slug ) {
			$locked_caps = array( 'manage_options', 'pix_manage_roles' );
		}

		$roles_list[] = array(
			'slug'        => $slug,
			'name'        => translate_user_role( (string) ( $data['name'] ?? $slug ) ),
			'type'        => $type,
			'description' => isset( $default_pix[ $slug ]['description'] ) ? $default_pix[ $slug ]['description'] : '',
			'userCount'   => isset( $avail_roles[ $slug ] ) ? (int) $avail_roles[ $slug ] : 0,
			'caps'        => $caps_map,
			'canDelete'   => 'custom' === $type,
			'canRename'   => 'custom' === $type,
			'lockedCaps'  => $locked_caps,
		);
	}

	// Users listing with optional search, role filter, and pagination.
	$search   = isset( $user_args['search'] ) ? trim( sanitize_text_field( (string) $user_args['search'] ) ) : '';
	$role_f   = isset( $user_args['role'] ) ? sanitize_key( (string) $user_args['role'] ) : '';
	$page     = isset( $user_args['page'] ) ? max( 1, absint( $user_args['page'] ) ) : 1;
	$per_page = isset( $user_args['per_page'] ) ? max( 1, min( 100, absint( $user_args['per_page'] ) ) ) : 25;

	$query_args = array(
		'number'  => $per_page,
		'paged'   => $page,
		'orderby' => 'display_name',
		'order'   => 'ASC',
	);
	if ( '' !== $role_f && isset( $wp_roles->roles[ $role_f ] ) ) {
		$query_args['role'] = $role_f;
	}
	if ( '' !== $search ) {
		$query_args['search']         = '*' . $search . '*';
		$query_args['search_columns'] = array( 'user_login', 'user_email', 'display_name', 'user_nicename' );
	}

	$uq         = new WP_User_Query( $query_args );
	$users_list = array();
	$can_admin  = current_user_can( 'manage_options' );
	$admin_cnt  = isset( $avail_roles['administrator'] ) ? (int) $avail_roles['administrator'] : 0;

	foreach ( $uq->get_results() as $user ) {
		if ( ! $user instanceof WP_User ) {
			continue;
		}
		$u_roles  = array_values( (array) $user->roles );
		$primary  = ! empty( $u_roles ) ? (string) $u_roles[0] : '';
		$is_admin = in_array( 'administrator', $u_roles, true );
		$is_self  = (int) $user->ID === get_current_user_id();

		$users_list[] = array(
			'id'            => (int) $user->ID,
			'displayName'   => (string) $user->display_name,
			'username'      => (string) $user->user_login,
			'email'         => (string) $user->user_email,
			'avatarUrl'     => (string) get_avatar_url( $user->ID, array( 'size' => 64 ) ),
			'role'          => $primary,
			'roles'         => $u_roles,
			'isSelf'        => $is_self,
			'isLastAdmin'   => $is_admin && $admin_cnt <= 1,
			'cannotEdit'    => ( ! $can_admin && $is_admin ),
		);
	}

	$total_filtered = (int) $uq->get_total();

	return array(
		'roles'           => $roles_list,
		'builtinGroups'   => $builtin_groups,
		'wpCoreCaps'      => $core_caps,
		'customCaps'      => array_values( $custom_caps ),
		'protectedCaps'   => $protected_caps,
		'users'           => $users_list,
		'totalUsers'      => isset( $user_counts['total_users'] ) ? (int) $user_counts['total_users'] : $total_filtered,
		'filteredUsers'   => $total_filtered,
		'usersPage'       => $page,
		'usersPerPage'    => $per_page,
		'usersTotalPages' => max( 1, (int) ceil( $total_filtered / $per_page ) ),
		'currentUserId'   => get_current_user_id(),
		'isAdmin'         => $can_admin,
	);
}

/**
 * Wrap a REST payload with strict no-store headers.
 *
 * @param mixed $data Response payload.
 */
function pix_roles_nocache_response( $data, int $status = 200 ): WP_REST_Response {
	$response = new WP_REST_Response( $data, $status );
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
	$response->header( 'Vary', 'Cookie' );
	return $response;
}

/**
 * Register Role Manager REST API routes under pix/v1/roles/*.
 */
function pix_register_roles_rest_routes(): void {
	$perm_manage_roles = static function (): bool {
		return pix_current_user_can_manage_roles();
	};

	register_rest_route(
		'pix/v1',
		'/roles/state',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => $perm_manage_roles,
			'args'                => array(
				'search'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'role'     => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_key',
				),
				'page'     => array(
					'type'              => 'integer',
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
				'per_page' => array(
					'type'              => 'integer',
					'default'           => 25,
					'sanitize_callback' => 'absint',
				),
			),
			'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response {
				$state = pix_build_roles_manager_state(
					array(
						'search'   => (string) $request->get_param( 'search' ),
						'role'     => (string) $request->get_param( 'role' ),
						'page'     => (int) $request->get_param( 'page' ),
						'per_page' => (int) $request->get_param( 'per_page' ),
					)
				);
				return pix_roles_nocache_response( $state );
			},
		)
	);

	register_rest_route(
		'pix/v1',
		'/roles/save',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm_manage_roles,
			'args'                => array(
				'role' => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
				),
				'caps' => array(
					'required' => true,
					'type'     => 'object',
				),
				'name' => array(
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
			'callback'            => 'pix_rest_roles_save',
		)
	);

	register_rest_route(
		'pix/v1',
		'/roles/create',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm_manage_roles,
			'args'                => array(
				'name'       => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'slug'       => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
				),
				'clone_from' => array(
					'required'          => false,
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_key',
				),
			),
			'callback'            => 'pix_rest_roles_create',
		)
	);

	register_rest_route(
		'pix/v1',
		'/roles/delete',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm_manage_roles,
			'args'                => array(
				'role'        => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
				),
				'reassign_to' => array(
					'required'          => false,
					'type'              => 'string',
					'default'           => 'subscriber',
					'sanitize_callback' => 'sanitize_key',
				),
			),
			'callback'            => 'pix_rest_roles_delete',
		)
	);

	register_rest_route(
		'pix/v1',
		'/roles/reset-defaults',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm_manage_roles,
			'callback'            => 'pix_rest_roles_reset_defaults',
		)
	);

	register_rest_route(
		'pix/v1',
		'/roles/capabilities/create',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm_manage_roles,
			'args'                => array(
				'slug'        => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
				),
				'label'       => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'description' => array(
					'required'          => false,
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
			'callback'            => 'pix_rest_roles_cap_create',
		)
	);

	register_rest_route(
		'pix/v1',
		'/roles/capabilities/delete',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm_manage_roles,
			'args'                => array(
				'slug' => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
				),
			),
			'callback'            => 'pix_rest_roles_cap_delete',
		)
	);

	register_rest_route(
		'pix/v1',
		'/roles/users/assign',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => $perm_manage_roles,
			'args'                => array(
				'user_id' => array(
					'required'          => true,
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
					'validate_callback' => static function ( $val ): bool {
						return absint( $val ) > 0;
					},
				),
				'role'    => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
				),
			),
			'callback'            => 'pix_rest_roles_user_assign',
		)
	);
}
add_action( 'rest_api_init', 'pix_register_roles_rest_routes' );

/**
 * REST handler: POST /pix/v1/roles/save.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_roles_save( WP_REST_Request $request ) {
	$role_slug = sanitize_key( (string) $request->get_param( 'role' ) );
	$caps      = $request->get_param( 'caps' );
	$new_name  = $request->get_param( 'name' );

	$role = get_role( $role_slug );
	if ( ! $role instanceof WP_Role ) {
		return new WP_Error(
			'pix_role_not_found',
			__( 'Role not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	if ( ! is_array( $caps ) ) {
		return new WP_Error(
			'pix_invalid_caps',
			__( 'Invalid capabilities payload.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$allowed_caps = array_values(
		array_unique(
			array_merge(
				array_keys( pix_get_builtin_capabilities() ),
				wp_list_pluck( pix_get_wp_core_post_capabilities(), 'slug' ),
				array_keys( pix_get_custom_capabilities() )
			)
		)
	);
	$protected    = pix_get_protected_admin_capabilities();
	$can_admin    = current_user_can( 'manage_options' );

	if ( ! $can_admin && 'administrator' === $role_slug ) {
		return new WP_Error(
			'pix_forbidden_role',
			__( 'Only Administrators can modify the Administrator role.', 'pix-gallery-ratings' ),
			array( 'status' => 403 )
		);
	}

	foreach ( $caps as $cap_key => $grant ) {
		$cap_slug = sanitize_key( (string) $cap_key );
		if ( '' === $cap_slug ) {
			continue;
		}
		$should_grant = rest_sanitize_boolean( $grant );

		if ( 'administrator' === $role_slug && in_array( $cap_slug, array( 'manage_options', 'pix_manage_roles' ), true ) && ! $should_grant ) {
			continue;
		}

		if ( in_array( $cap_slug, $protected, true ) ) {
			if ( ! $can_admin ) {
				continue;
			}
			// Do not permit altering protected admin caps via this UI except locking admin.
			continue;
		}

		if ( ! in_array( $cap_slug, $allowed_caps, true ) ) {
			continue;
		}

		if ( $should_grant ) {
			$role->add_cap( $cap_slug );
		} else {
			$role->remove_cap( $cap_slug );
		}
	}

	// Safety check: administrator always keeps lockout-protected caps.
	if ( 'administrator' === $role_slug ) {
		$role->add_cap( 'manage_options' );
		$role->add_cap( 'pix_manage_roles' );
	}

	// Optional rename for custom roles only.
	if ( 'custom' === pix_classify_role_type( $role_slug ) && is_string( $new_name ) ) {
		$trimmed = trim( sanitize_text_field( $new_name ) );
		if ( '' !== $trimmed ) {
			$wp_roles = wp_roles();
			if ( isset( $wp_roles->roles[ $role_slug ] ) ) {
				$wp_roles->roles[ $role_slug ]['name'] = $trimmed;
				$wp_roles->role_names[ $role_slug ]    = $trimmed;
				update_option( $wp_roles->role_key, $wp_roles->roles );
			}
		}
	}

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event( 'role_updated', 'role', 0, $role_slug );
	}

	return pix_roles_nocache_response(
		array(
			'saved' => $role_slug,
			'state' => pix_build_roles_manager_state(),
		)
	);
}

/**
 * REST handler: POST /pix/v1/roles/create.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_roles_create( WP_REST_Request $request ) {
	$name       = trim( sanitize_text_field( (string) $request->get_param( 'name' ) ) );
	$slug       = sanitize_key( (string) $request->get_param( 'slug' ) );
	$clone_from = sanitize_key( (string) $request->get_param( 'clone_from' ) );

	if ( '' === $name ) {
		return new WP_Error(
			'pix_missing_role_name',
			__( 'Please enter a display name for the new role.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( ! preg_match( '/^[a-z][a-z0-9_]{1,39}$/', $slug ) ) {
		return new WP_Error(
			'pix_invalid_role_slug',
			__( 'Role slug must start with a letter and use only lowercase letters, numbers, and underscores (2–40 chars).', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$reserved_slugs = array_merge( pix_get_core_wp_role_slugs(), array_keys( pix_get_default_pix_roles() ), array( 'all', 'none' ) );
	if ( in_array( $slug, $reserved_slugs, true ) || get_role( $slug ) instanceof WP_Role ) {
		return new WP_Error(
			'pix_role_exists',
			__( 'A role with that slug already exists or is reserved.', 'pix-gallery-ratings' ),
			array( 'status' => 409 )
		);
	}

	$initial_caps = array( 'read' => true );
	if ( '' !== $clone_from ) {
		$source_role = get_role( $clone_from );
		if ( $source_role instanceof WP_Role && is_array( $source_role->capabilities ) ) {
			$protected = pix_get_protected_admin_capabilities();
			$can_admin = current_user_can( 'manage_options' );
			foreach ( $source_role->capabilities as $cap_slug => $grant ) {
				if ( ! $grant ) {
					continue;
				}
				if ( in_array( $cap_slug, $protected, true ) && ! $can_admin ) {
					continue;
				}
				if ( 'pix_manage_roles' === $cap_slug && ! $can_admin ) {
					continue;
				}
				$initial_caps[ $cap_slug ] = true;
			}
			$initial_caps['read'] = true;
		}
	}

	$created = add_role( $slug, $name, $initial_caps );
	if ( ! $created instanceof WP_Role ) {
		return new WP_Error(
			'pix_role_create_failed',
			__( 'Could not create the custom role.', 'pix-gallery-ratings' ),
			array( 'status' => 500 )
		);
	}

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event( 'role_created', 'role', 0, $slug, array( 'name' => $name, 'clone_from' => $clone_from ) );
	}

	return pix_roles_nocache_response(
		array(
			'created' => $slug,
			'state'   => pix_build_roles_manager_state(),
		),
		201
	);
}

/**
 * REST handler: POST /pix/v1/roles/delete.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_roles_delete( WP_REST_Request $request ) {
	$role_slug   = sanitize_key( (string) $request->get_param( 'role' ) );
	$reassign_to = sanitize_key( (string) $request->get_param( 'reassign_to' ) );
	if ( '' === $reassign_to ) {
		$reassign_to = 'subscriber';
	}

	$role = get_role( $role_slug );
	if ( ! $role instanceof WP_Role ) {
		return new WP_Error(
			'pix_role_not_found',
			__( 'Role not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	if ( 'custom' !== pix_classify_role_type( $role_slug ) ) {
		return new WP_Error(
			'pix_cannot_delete_builtin',
			__( 'Built-in WordPress and default Pix roles cannot be deleted.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( $reassign_to === $role_slug || ! get_role( $reassign_to ) instanceof WP_Role ) {
		return new WP_Error(
			'pix_invalid_reassign_role',
			__( 'Please choose a valid existing role to reassign affected users to.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( 'administrator' === $reassign_to && ! current_user_can( 'manage_options' ) ) {
		return new WP_Error(
			'pix_forbidden_reassign',
			__( 'Only Administrators can reassign users to the Administrator role.', 'pix-gallery-ratings' ),
			array( 'status' => 403 )
		);
	}

	$affected_users = get_users(
		array(
			'role'   => $role_slug,
			'fields' => 'all',
		)
	);
	$reassigned_count = 0;
	foreach ( $affected_users as $u ) {
		if ( ! $u instanceof WP_User ) {
			continue;
		}
		$u->remove_role( $role_slug );
		if ( empty( $u->roles ) ) {
			$u->set_role( $reassign_to );
		}
		$reassigned_count++;
	}

	remove_role( $role_slug );

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event( 'role_deleted', 'role', 0, $role_slug, array( 'reassigned' => $reassigned_count, 'reassign_to' => $reassign_to ) );
	}

	return pix_roles_nocache_response(
		array(
			'deleted'    => $role_slug,
			'reassigned' => $reassigned_count,
			'reassignTo' => $reassign_to,
			'state'      => pix_build_roles_manager_state(),
		)
	);
}

/**
 * REST handler: POST /pix/v1/roles/reset-defaults.
 */
function pix_rest_roles_reset_defaults(): WP_REST_Response {
	pix_sync_roles_and_caps( true );
	return pix_roles_nocache_response(
		array(
			'reset' => true,
			'state' => pix_build_roles_manager_state(),
		)
	);
}

/**
 * REST handler: POST /pix/v1/roles/capabilities/create.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_roles_cap_create( WP_REST_Request $request ) {
	$slug  = sanitize_key( (string) $request->get_param( 'slug' ) );
	$label = trim( sanitize_text_field( (string) $request->get_param( 'label' ) ) );
	$desc  = trim( sanitize_text_field( (string) $request->get_param( 'description' ) ) );

	if ( '' === $label ) {
		return new WP_Error(
			'pix_missing_cap_label',
			__( 'Please enter a display label for the permission.', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	if ( ! preg_match( '/^[a-z][a-z0-9_]{1,48}$/', $slug ) ) {
		return new WP_Error(
			'pix_invalid_cap_slug',
			__( 'Permission slug must start with a letter and use only lowercase letters, numbers, and underscores (2–49 chars).', 'pix-gallery-ratings' ),
			array( 'status' => 400 )
		);
	}

	$reserved = pix_get_reserved_capability_slugs();
	if ( in_array( $slug, $reserved, true ) ) {
		return new WP_Error(
			'pix_reserved_cap_slug',
			__( 'That capability slug conflicts with a built-in WordPress or Pix capability.', 'pix-gallery-ratings' ),
			array( 'status' => 409 )
		);
	}

	$custom = pix_get_custom_capabilities();
	if ( isset( $custom[ $slug ] ) ) {
		return new WP_Error(
			'pix_cap_exists',
			__( 'A custom permission with that slug already exists.', 'pix-gallery-ratings' ),
			array( 'status' => 409 )
		);
	}

	$custom[ $slug ] = array(
		'slug'        => $slug,
		'label'       => $label,
		'description' => $desc,
	);
	update_option( 'pix_custom_capabilities', $custom );

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event( 'cap_created', 'capability', 0, $slug, array( 'label' => $label ) );
	}

	return pix_roles_nocache_response(
		array(
			'created' => $slug,
			'state'   => pix_build_roles_manager_state(),
		),
		201
	);
}

/**
 * REST handler: POST /pix/v1/roles/capabilities/delete.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_roles_cap_delete( WP_REST_Request $request ) {
	$slug   = sanitize_key( (string) $request->get_param( 'slug' ) );
	$custom = pix_get_custom_capabilities();

	if ( ! isset( $custom[ $slug ] ) ) {
		return new WP_Error(
			'pix_cap_not_found',
			__( 'Custom permission not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	unset( $custom[ $slug ] );
	update_option( 'pix_custom_capabilities', $custom );

	// Strip the removed custom capability from all existing roles.
	$wp_roles = wp_roles();
	foreach ( array_keys( $wp_roles->roles ) as $role_slug ) {
		$role = get_role( $role_slug );
		if ( $role instanceof WP_Role ) {
			$role->remove_cap( $slug );
		}
	}

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event( 'cap_deleted', 'capability', 0, $slug );
	}

	return pix_roles_nocache_response(
		array(
			'deleted' => $slug,
			'state'   => pix_build_roles_manager_state(),
		)
	);
}

/**
 * REST handler: POST /pix/v1/roles/users/assign.
 *
 * @return WP_REST_Response|WP_Error
 */
function pix_rest_roles_user_assign( WP_REST_Request $request ) {
	$user_id   = absint( $request->get_param( 'user_id' ) );
	$role_slug = sanitize_key( (string) $request->get_param( 'role' ) );

	$user = get_user_by( 'id', $user_id );
	if ( ! $user instanceof WP_User ) {
		return new WP_Error(
			'pix_user_not_found',
			__( 'User not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	$target_role = get_role( $role_slug );
	if ( ! $target_role instanceof WP_Role ) {
		return new WP_Error(
			'pix_role_not_found',
			__( 'Target role not found.', 'pix-gallery-ratings' ),
			array( 'status' => 404 )
		);
	}

	$can_admin        = current_user_can( 'manage_options' );
	$current_roles    = (array) $user->roles;
	$target_is_admin  = in_array( 'administrator', $current_roles, true );
	$new_is_admin     = ( 'administrator' === $role_slug );

	if ( ! $can_admin && ( $target_is_admin || $new_is_admin ) ) {
		return new WP_Error(
			'pix_forbidden_admin_assign',
			__( 'Only Administrators can assign or modify Administrator accounts.', 'pix-gallery-ratings' ),
			array( 'status' => 403 )
		);
	}

	// Guard: prevent removing the last administrator on the site.
	if ( $target_is_admin && ! $new_is_admin ) {
		$counts     = count_users();
		$admin_cnt  = isset( $counts['avail_roles']['administrator'] ) ? (int) $counts['avail_roles']['administrator'] : 0;
		if ( $admin_cnt <= 1 ) {
			return new WP_Error(
				'pix_last_admin',
				__( 'Cannot change the role of the last Administrator on the site.', 'pix-gallery-ratings' ),
				array( 'status' => 409 )
			);
		}
	}

	// Guard: prevent self-lockout from Role Manager / Admin.
	if ( $user_id === get_current_user_id() ) {
		$new_caps = is_array( $target_role->capabilities ) ? $target_role->capabilities : array();
		if ( $target_is_admin && ! $new_is_admin ) {
			return new WP_Error(
				'pix_self_demote_admin',
				__( 'You cannot remove your own Administrator role.', 'pix-gallery-ratings' ),
				array( 'status' => 409 )
			);
		}
		if ( empty( $new_caps['pix_manage_roles'] ) && empty( $new_caps['manage_options'] ) ) {
			return new WP_Error(
				'pix_self_lockout',
				__( 'You cannot assign yourself a role without Manage Roles & Permissions access.', 'pix-gallery-ratings' ),
				array( 'status' => 409 )
			);
		}
	}

	$user->set_role( $role_slug );

	if ( function_exists( 'pix_log_audit_event' ) ) {
		pix_log_audit_event(
			'user_role_assigned',
			'user',
			(int) $user->ID,
			$user->user_login,
			array(
				'from' => $current_roles,
				'to'   => $role_slug,
			)
		);
	}

	return pix_roles_nocache_response(
		array(
			'updated' => array(
				'id'   => (int) $user->ID,
				'role' => $role_slug,
			),
			'state'   => pix_build_roles_manager_state(),
		)
	);
}

/**
 * Shortcode [pix_role_manager] rendering the front-end Roles & Permissions Manager.
 */
function pix_render_role_manager_shortcode(): string {
	if ( ! is_user_logged_in() ) {
		$current_url = is_singular() ? get_permalink() : ( pix_get_roles_page_url() ?: home_url( '/' ) );
		$login_url   = wp_login_url( $current_url );

		ob_start();
		?>
		<div class="pix-prefs-card pix-prefs-guest">
			<div class="pix-prefs-header">
				<span class="pix-prefs-eyebrow"><?php esc_html_e( 'Roles & Permissions', 'pix-gallery-ratings' ); ?></span>
				<h2><?php esc_html_e( 'Sign in to manage roles', 'pix-gallery-ratings' ); ?></h2>
				<p><?php esc_html_e( 'Configure Pix gallery roles, custom capabilities, and user permissions from a single dashboard.', 'pix-gallery-ratings' ); ?></p>
			</div>
			<div class="pix-prefs-actions">
				<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( $login_url ); ?>">
					<?php esc_html_e( 'Sign In', 'pix-gallery-ratings' ); ?>
				</a>
				<a class="pix-btn pix-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php esc_html_e( 'Back to Gallery', 'pix-gallery-ratings' ); ?>
				</a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	if ( ! pix_current_user_can_manage_roles() ) {
		ob_start();
		?>
		<div class="pix-restricted-card">
			<span class="pix-prefs-eyebrow"><?php esc_html_e( 'Access Restricted', 'pix-gallery-ratings' ); ?></span>
			<h2><?php esc_html_e( 'Role Manager access required', 'pix-gallery-ratings' ); ?></h2>
			<p><?php esc_html_e( 'Your account does not have permission to manage roles and capabilities. Ask an administrator for the Manage Roles & Permissions capability.', 'pix-gallery-ratings' ); ?></p>
			<div class="pix-prefs-actions">
				<a class="pix-btn pix-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php esc_html_e( 'Back to Gallery', 'pix-gallery-ratings' ); ?>
				</a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	ob_start();
	?>
	<div class="pix-roles-app" data-pix-roles-app="1">
		<div class="pix-roles-loading">
			<?php esc_html_e( 'Loading roles & permissions…', 'pix-gallery-ratings' ); ?>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'pix_role_manager', 'pix_render_role_manager_shortcode' );

/**
 * Register native wp-admin submenu: Pix Gallery -> Roles & Permissions (priority 18).
 */
function pix_register_roles_admin_menu(): void {
	if ( empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) ) {
		return;
	}
	$cap = current_user_can( 'manage_options' ) ? 'manage_options' : 'pix_manage_roles';
	add_submenu_page(
		'pix-gallery',
		__( 'Roles & Permissions', 'pix-gallery-ratings' ),
		__( 'Roles & Permissions', 'pix-gallery-ratings' ),
		$cap,
		'pix-gallery-roles',
		'pix_render_roles_admin_page'
	);
}
add_action( 'admin_menu', 'pix_register_roles_admin_menu', 18 );

/**
 * Render the native wp-admin Roles & Permissions page using the unified admin chrome.
 */
function pix_render_roles_admin_page(): void {
	if ( ! pix_current_user_can_manage_roles() ) {
		wp_die( esc_html__( 'You do not have permission to manage roles and permissions.', 'pix-gallery-ratings' ), 403 );
	}
	$front_url = pix_get_roles_page_url();
	?>
	<div class="wrap pix-admin-page">
		<div class="pix-admin-header">
			<div class="pix-admin-header-main">
				<h1><?php esc_html_e( 'Roles & Permissions', 'pix-gallery-ratings' ); ?></h1>
				<p class="description"><?php esc_html_e( 'Manage built-in Pix roles, custom roles, custom capabilities, and user role assignments.', 'pix-gallery-ratings' ); ?></p>
			</div>
			<div class="pix-admin-header-actions">
				<a class="button" href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'WordPress Users', 'pix-gallery-ratings' ); ?></a>
				<?php if ( '' !== $front_url ) : ?>
					<a class="button" href="<?php echo esc_url( $front_url ); ?>"><?php esc_html_e( 'Open Front-End Page ↗', 'pix-gallery-ratings' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<div class="pix-roles-app" data-pix-roles-app="1">
			<div class="pix-roles-loading"><?php esc_html_e( 'Loading roles & permissions…', 'pix-gallery-ratings' ); ?></div>
		</div>
	</div>
	<?php
}
