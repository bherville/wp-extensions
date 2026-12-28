<?php
/**
 * Moderation & Activity Audit Log.
 *
 * Stores append-only audit events in {$wpdb->prefix}pix_audit_log with automatic
 * retention pruning, a filterable wp-admin screen (Pix Gallery -> Audit Log),
 * CSV export, and integration with the WordPress Abilities API (pix/get-audit-log).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

define( 'PIX_AUDIT_DB_VERSION', '1' );
if ( ! defined( 'PIX_AUDIT_RETENTION_DAYS' ) ) {
	define( 'PIX_AUDIT_RETENTION_DAYS', 90 );
}

/**
 * Return the audit log table name.
 */
function pix_audit_table_name(): string {
	global $wpdb;
	return $wpdb->prefix . 'pix_audit_log';
}

/**
 * Whether the current user can view the Audit Log.
 */
function pix_current_user_can_view_audit_log( ?int $user_id = null ): bool {
	if ( null === $user_id ) {
		return current_user_can( 'manage_options' ) || current_user_can( 'pix_view_audit_log' );
	}
	return user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'pix_view_audit_log' );
}

/**
 * Create or upgrade the audit log table via dbDelta().
 */
function pix_audit_ensure_table(): bool {
	global $wpdb;

	$table           = pix_audit_table_name();
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		created_at datetime NOT NULL,
		actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
		actor_login varchar(60) NOT NULL DEFAULT '',
		action varchar(64) NOT NULL,
		object_type varchar(40) NOT NULL DEFAULT '',
		object_id bigint(20) unsigned NOT NULL DEFAULT 0,
		object_label varchar(191) NOT NULL DEFAULT '',
		details longtext NULL,
		ip_hash char(64) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY idx_created (created_at),
		KEY idx_action (action, created_at),
		KEY idx_actor (actor_id, created_at),
		KEY idx_object (object_type, object_id)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( $sql );

	// Verify table exists before recording DB version.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$exists = (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	if ( $exists === $table ) {
		update_option( 'pix_audit_db_version', PIX_AUDIT_DB_VERSION, false );
		return true;
	}

	return false;
}

/**
 * Known audit action labels for UI badges and filters.
 *
 * @return array<string, array{label: string, tone: string}>
 */
function pix_audit_action_meta(): array {
	return array(
		'artwork_uploaded'     => array( 'label' => __( 'Artwork Uploaded', 'pix-gallery-ratings' ), 'tone' => 'info' ),
		'artwork_approved'     => array( 'label' => __( 'Artwork Approved', 'pix-gallery-ratings' ), 'tone' => 'success' ),
		'artwork_edited'       => array( 'label' => __( 'Artwork Edited', 'pix-gallery-ratings' ), 'tone' => 'neutral' ),
		'artwork_bulk_edited'  => array( 'label' => __( 'Bulk Edited', 'pix-gallery-ratings' ), 'tone' => 'neutral' ),
		'artwork_unapproved'   => array( 'label' => __( 'Unapproved', 'pix-gallery-ratings' ), 'tone' => 'warn' ),
		'artwork_trashed'      => array( 'label' => __( 'Trashed', 'pix-gallery-ratings' ), 'tone' => 'danger' ),
		'artwork_reclassified' => array( 'label' => __( 'AI Reclassified', 'pix-gallery-ratings' ), 'tone' => 'purple' ),
		'role_updated'         => array( 'label' => __( 'Role Updated', 'pix-gallery-ratings' ), 'tone' => 'warn' ),
		'role_created'         => array( 'label' => __( 'Role Created', 'pix-gallery-ratings' ), 'tone' => 'info' ),
		'role_deleted'         => array( 'label' => __( 'Role Deleted', 'pix-gallery-ratings' ), 'tone' => 'danger' ),
		'cap_created'          => array( 'label' => __( 'Capability Created', 'pix-gallery-ratings' ), 'tone' => 'info' ),
		'cap_deleted'          => array( 'label' => __( 'Capability Deleted', 'pix-gallery-ratings' ), 'tone' => 'danger' ),
		'user_role_assigned'   => array( 'label' => __( 'User Role Assigned', 'pix-gallery-ratings' ), 'tone' => 'warn' ),
		'tag_merged'           => array( 'label' => __( 'Term Merged', 'pix-gallery-ratings' ), 'tone' => 'purple' ),
		'tag_pruned'           => array( 'label' => __( 'Unused Terms Pruned', 'pix-gallery-ratings' ), 'tone' => 'warn' ),
		'cache_purged'         => array( 'label' => __( 'Cache Purged', 'pix-gallery-ratings' ), 'tone' => 'neutral' ),
	);
}

/**
 * Append a moderation or admin activity event to the audit log.
 *
 * @param array<string, mixed> $details Structured metadata (JSON-encoded).
 */
function pix_log_audit_event(
	string $action,
	string $object_type,
	int $object_id = 0,
	string $object_label = '',
	array $details = array(),
	?int $actor_id = null
): int {
	global $wpdb;

	if ( PIX_AUDIT_DB_VERSION !== (string) get_option( 'pix_audit_db_version', '' ) ) {
		if ( ! pix_audit_ensure_table() ) {
			return 0;
		}
	}

	if ( null === $actor_id ) {
		$actor_id = get_current_user_id();
	}
	$actor_login = 'system';
	if ( $actor_id > 0 ) {
		$user = get_userdata( $actor_id );
		if ( $user instanceof WP_User ) {
			$actor_login = (string) $user->user_login;
		}
	}

	$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$ip_hash = '' !== $ip ? hash( 'sha256', wp_salt( 'auth' ) . '|' . $ip ) : '';
	$table   = pix_audit_table_name();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	$ok = $wpdb->insert(
		$table,
		array(
			'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			'actor_id'     => max( 0, $actor_id ),
			'actor_login'  => mb_substr( $actor_login, 0, 60 ),
			'action'       => mb_substr( sanitize_key( $action ), 0, 64 ),
			'object_type'  => mb_substr( sanitize_key( $object_type ), 0, 40 ),
			'object_id'    => max( 0, $object_id ),
			'object_label' => mb_substr( wp_strip_all_tags( $object_label ), 0, 191 ),
			'details'      => ! empty( $details ) ? (string) wp_json_encode( $details ) : null,
			'ip_hash'      => $ip_hash,
		),
		array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
	);

	if ( ! $ok ) {
		return 0;
	}

	$insert_id = (int) $wpdb->insert_id;

	// Lazy once-per-day retention prune.
	if ( false === get_transient( 'pix_audit_prune_lock' ) ) {
		set_transient( 'pix_audit_prune_lock', '1', DAY_IN_SECONDS );
		$retention = max( 7, (int) apply_filters( 'pix_audit_retention_days', PIX_AUDIT_RETENTION_DAYS ) );
		$cutoff    = gmdate( 'Y-m-d H:i:s', time() - ( $retention * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	return $insert_id;
}

/**
 * Query audit log events with filtering, pagination, and KPI summary.
 *
 * @param array<string, mixed> $filters Query filters.
 * @return array<string, mixed>
 */
function pix_query_audit_log( array $filters = array() ): array {
	global $wpdb;

	if ( PIX_AUDIT_DB_VERSION !== (string) get_option( 'pix_audit_db_version', '' ) ) {
		pix_audit_ensure_table();
	}

	$table    = pix_audit_table_name();
	$where    = array( '1=1' );
	$params   = array();
	$per_page = max( 1, min( 100, (int) ( $filters['per_page'] ?? 30 ) ) );
	$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );
	$offset   = ( $page - 1 ) * $per_page;

	if ( ! empty( $filters['action'] ) ) {
		$where[]  = 'action = %s';
		$params[] = sanitize_key( (string) $filters['action'] );
	}
	if ( ! empty( $filters['object_type'] ) ) {
		$where[]  = 'object_type = %s';
		$params[] = sanitize_key( (string) $filters['object_type'] );
	}
	if ( ! empty( $filters['object_id'] ) ) {
		$where[]  = 'object_id = %d';
		$params[] = absint( $filters['object_id'] );
	}
	if ( ! empty( $filters['actor_id'] ) ) {
		$where[]  = 'actor_id = %d';
		$params[] = absint( $filters['actor_id'] );
	}
	if ( ! empty( $filters['date_from'] ) ) {
		$where[]  = 'created_at >= %s';
		$params[] = sanitize_text_field( (string) $filters['date_from'] ) . ' 00:00:00';
	}
	if ( ! empty( $filters['date_to'] ) ) {
		$where[]  = 'created_at <= %s';
		$params[] = sanitize_text_field( (string) $filters['date_to'] ) . ' 23:59:59';
	}
	if ( ! empty( $filters['search'] ) ) {
		$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['search'] ) ) . '%';
		$where[]  = '(object_label LIKE %s OR actor_login LIKE %s OR details LIKE %s)';
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
	}

	$where_sql = implode( ' AND ', $where );

	// Total matching count.
	$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
	$total = (int) $wpdb->get_var( empty( $params ) ? $count_sql : $wpdb->prepare( $count_sql, $params ) );

	// Page rows.
	$list_sql    = "SELECT id, created_at, actor_id, actor_login, action, object_type, object_id, object_label, details FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
	$list_params = array_merge( $params, array( $per_page, $offset ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A );

	$items = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			$decoded = ! empty( $row['details'] ) ? json_decode( (string) $row['details'], true ) : null;
			$items[] = array(
				'id'           => (int) $row['id'],
				'created_at'   => (string) $row['created_at'],
				'actor_id'     => (int) $row['actor_id'],
				'actor_login'  => (string) $row['actor_login'],
				'action'       => (string) $row['action'],
				'object_type'  => (string) $row['object_type'],
				'object_id'    => (int) $row['object_id'],
				'object_label' => (string) $row['object_label'],
				'details'      => is_array( $decoded ) ? $decoded : array(),
			);
		}
	}

	// Summary KPIs.
	$since_24h = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
	$since_7d  = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$cnt_all = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$cnt_24h = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s", $since_24h ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$cnt_7d  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s", $since_7d ) );

	return array(
		'items'    => $items,
		'total'    => $total,
		'page'     => $page,
		'per_page' => $per_page,
		'pages'    => max( 1, (int) ceil( $total / $per_page ) ),
		'summary'  => array(
			'last_24h' => $cnt_24h,
			'last_7d'  => $cnt_7d,
			'total'    => $cnt_all,
		),
	);
}

/**
 * Register the wp-admin "Audit Log" submenu under Pix Gallery (priority 15).
 */
function pix_register_audit_log_menu(): void {
	if ( empty( $GLOBALS['admin_page_hooks']['pix-gallery'] ) ) {
		return;
	}
	$cap = current_user_can( 'manage_options' ) ? 'manage_options' : 'pix_view_audit_log';
	add_submenu_page(
		'pix-gallery',
		__( 'Moderation Audit Log', 'pix-gallery-ratings' ),
		__( 'Audit Log', 'pix-gallery-ratings' ),
		$cap,
		'pix-gallery-audit-log',
		'pix_render_audit_log_page'
	);
}
add_action( 'admin_menu', 'pix_register_audit_log_menu', 15 );

/**
 * Export filtered audit log rows as CSV.
 */
function pix_handle_audit_log_csv_export(): void {
	if ( ! pix_current_user_can_view_audit_log() ) {
		wp_die( esc_html__( 'Permission denied.', 'pix-gallery-ratings' ), 403 );
	}
	if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( (string) wp_unslash( $_GET['_wpnonce'] ) ), 'pix_export_audit_log' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'pix-gallery-ratings' ), 403 );
	}

	$data = pix_query_audit_log(
		array(
			'action'      => sanitize_key( (string) wp_unslash( $_GET['filter_action'] ?? '' ) ),
			'object_type' => sanitize_key( (string) wp_unslash( $_GET['object_type'] ?? '' ) ),
			'search'      => sanitize_text_field( (string) wp_unslash( $_GET['s'] ?? '' ) ),
			'date_from'   => sanitize_text_field( (string) wp_unslash( $_GET['date_from'] ?? '' ) ),
			'date_to'     => sanitize_text_field( (string) wp_unslash( $_GET['date_to'] ?? '' ) ),
			'per_page'    => 100,
			'page'        => 1,
		)
	);

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="pix-audit-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

	$out = fopen( 'php://output', 'w' );
	if ( false === $out ) {
		exit;
	}
	fputcsv( $out, array( 'ID', 'Timestamp (UTC)', 'Actor', 'Action', 'Object Type', 'Object ID', 'Object Label', 'Details' ) );
	foreach ( $data['items'] as $row ) {
		fputcsv(
			$out,
			array(
				$row['id'],
				$row['created_at'],
				$row['actor_login'],
				$row['action'],
				$row['object_type'],
				$row['object_id'],
				$row['object_label'],
				wp_json_encode( $row['details'] ),
			)
		);
	}
	fclose( $out );
	exit;
}
add_action( 'admin_post_pix_export_audit_log', 'pix_handle_audit_log_csv_export' );

/**
 * Render the wp-admin Moderation Audit Log screen.
 */
function pix_render_audit_log_page(): void {
	if ( ! pix_current_user_can_view_audit_log() ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$f_action = isset( $_GET['filter_action'] ) ? sanitize_key( (string) wp_unslash( $_GET['filter_action'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$f_type   = isset( $_GET['object_type'] ) ? sanitize_key( (string) wp_unslash( $_GET['object_type'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$f_search = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$f_from   = isset( $_GET['date_from'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['date_from'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$f_to     = isset( $_GET['date_to'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['date_to'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

	$data        = pix_query_audit_log(
		array(
			'action'      => $f_action,
			'object_type' => $f_type,
			'search'      => $f_search,
			'date_from'   => $f_from,
			'date_to'     => $f_to,
			'per_page'    => 30,
			'page'        => $paged,
		)
	);
	$action_meta = pix_audit_action_meta();
	$tone_colors = array(
		'info'    => array( '#dbeafe', '#1e40af' ),
		'success' => array( '#dcfce7', '#166534' ),
		'warn'    => array( '#fef3c7', '#92400e' ),
		'danger'  => array( '#fee2e2', '#991b1b' ),
		'purple'  => array( '#ede9fe', '#5b21b6' ),
		'neutral' => array( '#f3f4f6', '#374151' ),
	);

	$export_url = wp_nonce_url(
		add_query_arg(
			array(
				'action'        => 'pix_export_audit_log',
				'filter_action' => $f_action,
				'object_type'   => $f_type,
				's'             => $f_search,
				'date_from'     => $f_from,
				'date_to'       => $f_to,
			),
			admin_url( 'admin-post.php' )
		),
		'pix_export_audit_log'
	);
	?>
	<div class="wrap">
		<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
			<h1><?php esc_html_e( 'Moderation & Activity Audit Log', 'pix-gallery-ratings' ); ?></h1>
			<a class="button button-secondary" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Export CSV', 'pix-gallery-ratings' ); ?></a>
		</div>

		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:16px 0;">
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;">
				<div style="font-size:12px;color:#646970;"><?php esc_html_e( 'Last 24 Hours', 'pix-gallery-ratings' ); ?></div>
				<div style="font-size:24px;font-weight:700;"><?php echo esc_html( number_format_i18n( (int) $data['summary']['last_24h'] ) ); ?></div>
			</div>
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;">
				<div style="font-size:12px;color:#646970;"><?php esc_html_e( 'Last 7 Days', 'pix-gallery-ratings' ); ?></div>
				<div style="font-size:24px;font-weight:700;"><?php echo esc_html( number_format_i18n( (int) $data['summary']['last_7d'] ) ); ?></div>
			</div>
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;">
				<div style="font-size:12px;color:#646970;"><?php esc_html_e( 'Total Logged Events', 'pix-gallery-ratings' ); ?></div>
				<div style="font-size:24px;font-weight:700;"><?php echo esc_html( number_format_i18n( (int) $data['summary']['total'] ) ); ?></div>
			</div>
		</div>

		<form method="get" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px;">
			<input type="hidden" name="page" value="pix-gallery-audit-log" />
			<select name="filter_action">
				<option value=""><?php esc_html_e( 'All actions', 'pix-gallery-ratings' ); ?></option>
				<?php foreach ( $action_meta as $slug => $meta ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $f_action, $slug ); ?>><?php echo esc_html( $meta['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="text" name="object_type" value="<?php echo esc_attr( $f_type ); ?>" placeholder="<?php esc_attr_e( 'Object type…', 'pix-gallery-ratings' ); ?>" />
			<input type="date" name="date_from" value="<?php echo esc_attr( $f_from ); ?>" />
			<input type="date" name="date_to" value="<?php echo esc_attr( $f_to ); ?>" />
			<input type="search" name="s" value="<?php echo esc_attr( $f_search ); ?>" placeholder="<?php esc_attr_e( 'Search actor/label/details…', 'pix-gallery-ratings' ); ?>" />
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'pix-gallery-ratings' ); ?></button>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pix-gallery-audit-log' ) ); ?>"><?php esc_html_e( 'Reset', 'pix-gallery-ratings' ); ?></a>
		</form>

		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:155px;"><?php esc_html_e( 'Time (UTC)', 'pix-gallery-ratings' ); ?></th>
					<th style="width:130px;"><?php esc_html_e( 'Actor', 'pix-gallery-ratings' ); ?></th>
					<th style="width:170px;"><?php esc_html_e( 'Action', 'pix-gallery-ratings' ); ?></th>
					<th><?php esc_html_e( 'Target', 'pix-gallery-ratings' ); ?></th>
					<th><?php esc_html_e( 'Details', 'pix-gallery-ratings' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $data['items'] ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No audit events match your filter.', 'pix-gallery-ratings' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $data['items'] as $row ) : ?>
						<?php
						$meta   = $action_meta[ $row['action'] ] ?? array( 'label' => $row['action'], 'tone' => 'neutral' );
						$colors = $tone_colors[ $meta['tone'] ] ?? $tone_colors['neutral'];
						?>
						<tr>
							<td><code><?php echo esc_html( $row['created_at'] ); ?></code></td>
							<td><?php echo esc_html( $row['actor_login'] ); ?></td>
							<td>
								<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:<?php echo esc_attr( $colors[0] ); ?>;color:<?php echo esc_attr( $colors[1] ); ?>;">
									<?php echo esc_html( $meta['label'] ); ?>
								</span>
							</td>
							<td>
								<?php if ( 'post' === $row['object_type'] && $row['object_id'] > 0 && 'trash' !== get_post_status( $row['object_id'] ) ) : ?>
									<a href="<?php echo esc_url( (string) get_edit_post_link( $row['object_id'] ) ); ?>">
										<?php echo esc_html( '' !== $row['object_label'] ? $row['object_label'] : '#' . $row['object_id'] ); ?>
									</a>
								<?php else : ?>
									<?php echo esc_html( ( '' !== $row['object_label'] ? $row['object_label'] : $row['object_type'] ) . ( $row['object_id'] > 0 ? ' (#' . $row['object_id'] . ')' : '' ) ); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! empty( $row['details'] ) ) : ?>
									<details>
										<summary style="cursor:pointer;font-size:12px;color:#2271b1;"><?php esc_html_e( 'View JSON', 'pix-gallery-ratings' ); ?></summary>
										<pre style="margin:6px 0 0;padding:6px 8px;background:#f6f7f7;border-radius:4px;font-size:11px;max-width:460px;overflow:auto;"><?php echo esc_html( (string) wp_json_encode( $row['details'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></pre>
									</details>
								<?php else : ?>
									<span style="color:#8c8f94;">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ( $data['pages'] > 1 ) : ?>
			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => $data['pages'],
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
}
