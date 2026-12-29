<?php
/**
 * Minimal zero-dependency WordPress core stubs for unit-testing Pix Gallery PHP modules.
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['__wp_options']   = array();
$GLOBALS['__wp_user_meta'] = array();
$GLOBALS['__wp_post_meta'] = array();
$GLOBALS['__wp_posts']     = array();
$GLOBALS['__wp_terms']     = array(); // [taxonomy][slug] => WP_Term
$GLOBALS['__wp_term_meta'] = array(); // [term_id][key] => val
$GLOBALS['__wp_obj_terms'] = array(); // [post_id][taxonomy] => WP_Term[]
$GLOBALS['__wp_cache']     = array();
$GLOBALS['__wp_abilities'] = array();
$GLOBALS['__wp_routes']    = array();
$GLOBALS['__wp_user_id']   = 0;
$GLOBALS['__wp_caps']      = array(); // [user_id][cap] => bool
$GLOBALS['__wp_users']     = array();
$GLOBALS['__wp_filters']   = array();

class WP_Error {
	public string $code;
	public string $message;
	public $data;
	public function __construct( string $code = '', string $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data() { return $this->data; }
}

class WP_Post {
	public int $ID;
	public string $post_type = 'post';
	public string $post_status = 'publish';
	public string $post_title = '';
	public string $post_content = '';
	public string $post_modified_gmt = '2026-01-01 00:00:00';
	public int $post_parent = 0;
	public int $post_author = 1;
	public function __construct( array $props = array() ) {
		foreach ( $props as $k => $v ) {
			$this->$k = $v;
		}
	}
}

class WP_Term {
	public int $term_id;
	public string $name;
	public string $slug;
	public string $taxonomy;
	public string $description = '';
	public int $count = 0;
	public function __construct( int $id, string $name, string $slug, string $taxonomy, int $count = 0 ) {
		$this->term_id  = $id;
		$this->name     = $name;
		$this->slug     = $slug;
		$this->taxonomy = $taxonomy;
		$this->count    = $count;
	}
}

class WP_User {
	public int $ID;
	public string $user_login = 'user';
	public string $display_name = 'User';
	public array $roles = array();
	public function __construct( int $id, string $login = 'user', string $display = 'User' ) {
		$this->ID           = $id;
		$this->user_login   = $login;
		$this->display_name = $display;
	}
}

class WP_REST_Request {
	private string $method;
	private string $route;
	private array $params;
	public function __construct( string $method = 'GET', string $route = '', array $params = array() ) {
		$this->method = strtoupper( $method );
		$this->route  = $route;
		$this->params = $params;
	}
	public function get_method(): string { return $this->method; }
	public function get_route(): string { return $this->route; }
	public function get_param( string $key ) { return $this->params[ $key ] ?? null; }
	public function get_params(): array { return $this->params; }
}

class WP_REST_Response {
	public $data;
	public int $status;
	public array $headers = array();
	public function __construct( $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
	public function get_data() { return $this->data; }
	public function set_data( $d ): void { $this->data = $d; }
	public function header( string $k, string $v ): void { $this->headers[ $k ] = $v; }
}

class WP_REST_Server {
	public const READABLE  = 'GET';
	public const CREATABLE = 'POST';
	public const EDITABLE  = 'POST, PUT, PATCH';
	public const DELETABLE = 'DELETE';
}

function is_wp_error( $v ): bool { return $v instanceof WP_Error; }
function __( string $t, string $d = '' ): string { return $t; }
function _e( string $t, string $d = '' ): void { echo $t; }
function esc_html( string $t ): string { return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $t ): string { return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( string $t ): string { return $t; }
function esc_url_raw( string $t ): string { return $t; }
function esc_html__( string $t, string $d = '' ): string { return esc_html( $t ); }
function esc_attr__( string $t, string $d = '' ): string { return esc_attr( $t ); }
function wp_unslash( $v ) { return $v; }
function sanitize_key( string $k ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $k ) ) ?? ''; }
function sanitize_title( string $s ): string {
	$s = strtolower( trim( $s ) );
	$s = preg_replace( '/[^a-z0-9\-\s_]+/', '', $s ) ?? '';
	return trim( preg_replace( '/[\s_]+/', '-', $s ) ?? '', '-' );
}
function sanitize_text_field( string $s ): string { return trim( strip_tags( $s ) ); }
function sanitize_textarea_field( string $s ): string { return trim( strip_tags( $s ) ); }
function wp_strip_all_tags( string $s ): string { return trim( strip_tags( $s ) ); }
function absint( $v ): int { return abs( (int) $v ); }
function wp_json_encode( $v, int $flags = 0 ) { return json_encode( $v, $flags ); }
function home_url( string $path = '/' ): string { return 'https://gallery.example' . ( str_starts_with( $path, '/' ) ? $path : '/' . $path ); }
function admin_url( string $path = '' ): string { return 'https://gallery.example/wp-admin/' . ltrim( $path, '/' ); }
function rest_url( string $path = '' ): string { return 'https://gallery.example/wp-json/' . ltrim( $path, '/' ); }
function add_query_arg( $k, $v = '', string $url = '' ): string {
	$params = is_array( $k ) ? $k : array( $k => $v );
	$base   = is_array( $k ) ? (string) $v : $url;
	if ( '' === $base ) {
		$base = home_url( '/' );
	}
	$sep = str_contains( $base, '?' ) ? '&' : '?';
	return $base . $sep . http_build_query( $params );
}
function rest_ensure_response( $data ) {
	return ( $data instanceof WP_REST_Response || $data instanceof WP_Error ) ? $data : new WP_REST_Response( $data, 200 );
}

function add_action( string $tag, $cb, int $prio = 10, int $args = 1 ): void {}
function do_action( string $tag, ...$args ): void {}
function remove_action( string $tag, $cb, int $prio = 10 ): bool { return true; }
function remove_filter( string $tag, $cb, int $prio = 10 ): bool { return true; }
function add_filter( string $tag, $cb, int $prio = 10, int $args = 1 ): void {
	$GLOBALS['__wp_filters'][ $tag ][] = $cb;
}
function apply_filters( string $tag, $value, ...$args ) {
	foreach ( $GLOBALS['__wp_filters'][ $tag ] ?? array() as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}
function add_shortcode( string $tag, $cb ): void {}

function is_admin(): bool { return false; }
function is_singular( string $type = '' ): bool { return false; }
function is_tax( string $tax = '' ): bool { return false; }
function get_queried_object() { return null; }
function get_queried_object_id(): int { return 0; }
function get_bloginfo( string $key = 'name' ): string { return 'Example Gallery'; }

function get_option( string $k, $default = false ) { return array_key_exists( $k, $GLOBALS['__wp_options'] ) ? $GLOBALS['__wp_options'][ $k ] : $default; }
function add_option( string $k, $v, string $d = '', $autoload = true ): bool {
	if ( array_key_exists( $k, $GLOBALS['__wp_options'] ) ) { return false; }
	$GLOBALS['__wp_options'][ $k ] = $v;
	return true;
}
function update_option( string $k, $v, $autoload = null ): bool { $GLOBALS['__wp_options'][ $k ] = $v; return true; }
function delete_option( string $k ): bool { unset( $GLOBALS['__wp_options'][ $k ] ); return true; }
function delete_transient( string $k ): bool { return true; }

function get_current_user_id(): int { return (int) $GLOBALS['__wp_user_id']; }
function is_user_logged_in(): bool { return $GLOBALS['__wp_user_id'] > 0; }
function current_user_can( string $cap, ...$args ): bool {
	$uid = get_current_user_id();
	return ! empty( $GLOBALS['__wp_caps'][ $uid ][ $cap ] );
}
function user_can( int $uid, string $cap ): bool { return ! empty( $GLOBALS['__wp_caps'][ $uid ][ $cap ] ); }
function get_userdata( int $uid ) { return $GLOBALS['__wp_users'][ $uid ] ?? false; }

function get_user_meta( int $uid, string $key, bool $single = false ) {
	if ( ! isset( $GLOBALS['__wp_user_meta'][ $uid ][ $key ] ) ) {
		return $single ? '' : array();
	}
	return $GLOBALS['__wp_user_meta'][ $uid ][ $key ];
}
function update_user_meta( int $uid, string $key, $val ): bool { $GLOBALS['__wp_user_meta'][ $uid ][ $key ] = $val; return true; }
function delete_user_meta( int $uid, string $key ): bool { unset( $GLOBALS['__wp_user_meta'][ $uid ][ $key ] ); return true; }

function get_page_by_path( string $path ) { return null; }
function get_post( $id ) {
	$id = (int) $id;
	return $GLOBALS['__wp_posts'][ $id ] ?? null;
}
function get_post_type( $id ): string { return ( $GLOBALS['__wp_posts'][ (int) $id ]->post_type ?? '' ); }
function get_post_status( $id ) { return ( $GLOBALS['__wp_posts'][ (int) $id ]->post_status ?? false ); }
function get_permalink( $id ): string { return home_url( '/artwork/' . (int) $id . '/' ); }
function get_the_title( $p ): string { return $p instanceof WP_Post ? $p->post_title : ( $GLOBALS['__wp_posts'][ (int) $p ]->post_title ?? '' ); }
function get_post_meta( int $pid, string $key, bool $single = false ) {
	if ( ! isset( $GLOBALS['__wp_post_meta'][ $pid ][ $key ] ) ) { return $single ? '' : array(); }
	return $GLOBALS['__wp_post_meta'][ $pid ][ $key ];
}
function update_post_meta( int $pid, string $key, $val ): bool { $GLOBALS['__wp_post_meta'][ $pid ][ $key ] = $val; return true; }
function wp_get_post_parent_id( int $id ): int { return (int) ( $GLOBALS['__wp_posts'][ $id ]->post_parent ?? 0 ); }
function get_post_thumbnail_id( int $id ): int { return (int) get_post_meta( $id, '_thumbnail_id', true ); }
function has_post_thumbnail( int $id ): bool { return get_post_thumbnail_id( $id ) > 0; }
function get_the_post_thumbnail_url( int $id, string $size = 'full' ) {
	$tid = get_post_thumbnail_id( $id );
	return $tid > 0 ? wp_get_attachment_image_url( $tid, $size ) : false;
}
function get_term_link( $term ) {
	if ( $term instanceof WP_Term ) {
		return home_url( '/' . $term->taxonomy . '/' . $term->slug . '/' );
	}
	return home_url( '/' );
}
function get_posts( array $args = array() ): array {
	$posts = array_values( $GLOBALS['__wp_posts'] );
	if ( ! empty( $args['post_status'] ) && 'any' !== $args['post_status'] ) {
		$status = (string) $args['post_status'];
		$posts  = array_values( array_filter( $posts, static fn( $p ) => $p instanceof WP_Post && $p->post_status === $status ) );
	}
	if ( ( $args['fields'] ?? '' ) === 'ids' ) {
		return array_map( static fn( $p ) => (int) $p->ID, $posts );
	}
	return $posts;
}
function wp_get_attachment_image_url( int $id, string $size = 'full' ) { return home_url( '/media/' . $id . '.webp' ); }
function wp_get_attachment_url( int $id ) { return home_url( '/media/' . $id . '.png' ); }
function wp_get_attachment_metadata( int $id ) { return array( 'width' => 800, 'height' => 1200 ); }
function get_the_excerpt( $p ): string { return ''; }
function get_post_time( string $fmt, bool $gmt, $p ): string { return '2026-01-01T00:00:00+00:00'; }
function get_edit_post_link( $p, string $ctx = '' ): string { return ''; }
function get_preview_post_link( $p ): string { return ''; }

function taxonomy_exists( string $tax ): bool { return in_array( $tax, array( 'age_rating', 'ai_origin', 'category', 'post_tag', 'pix_series' ), true ); }
function get_the_terms( int $pid, string $tax ) { return $GLOBALS['__wp_obj_terms'][ $pid ][ $tax ] ?? array(); }
function get_term_by( string $field, string $val, string $tax ) {
	foreach ( $GLOBALS['__wp_terms'][ $tax ] ?? array() as $t ) {
		if ( ( 'slug' === $field && $t->slug === $val ) || ( 'name' === $field && strtolower( $t->name ) === strtolower( $val ) ) ) {
			return $t;
		}
	}
	return false;
}
function get_terms( array $args = array() ) {
	$tax = (string) ( $args['taxonomy'] ?? 'post_tag' );
	return array_values( $GLOBALS['__wp_terms'][ $tax ] ?? array() );
}
function get_term_meta( int $term_id, string $key = '', bool $single = false ) {
	if ( '' === $key ) {
		return $GLOBALS['__wp_term_meta'][ $term_id ] ?? array();
	}
	if ( ! isset( $GLOBALS['__wp_term_meta'][ $term_id ][ $key ] ) ) {
		return $single ? '' : array();
	}
	return $GLOBALS['__wp_term_meta'][ $term_id ][ $key ];
}
function update_term_meta( int $term_id, string $key, $val ): bool {
	$GLOBALS['__wp_term_meta'][ $term_id ][ $key ] = $val;
	return true;
}
function wp_get_post_categories( int $pid, array $args = array() ): array { return array(); }
function wp_get_post_tags( int $pid, array $args = array() ): array { return array(); }
function wp_get_object_terms( int $pid, string $tax, array $args = array() ): array { return array(); }

function wp_using_ext_object_cache(): bool { return false; }
function wp_cache_get( string $key, string $group = '', bool $force = false, ?bool &$found = null ) {
	$found = isset( $GLOBALS['__wp_cache'][ $group ][ $key ] );
	return $found ? $GLOBALS['__wp_cache'][ $group ][ $key ] : false;
}
function wp_cache_set( string $key, $val, string $group = '', int $ttl = 0 ): bool {
	$GLOBALS['__wp_cache'][ $group ][ $key ] = $val;
	return true;
}

function register_rest_route( string $ns, string $route, array $args ): void {
	$GLOBALS['__wp_routes'][] = array( 'ns' => $ns, 'route' => $route, 'args' => $args );
}
function wp_register_ability_category( string $slug, array $args ): void {}
function wp_register_ability( string $slug, array $args ): void {
	$GLOBALS['__wp_abilities'][ $slug ] = $args;
}
function rest_sanitize_boolean( $v ): bool {
	if ( is_bool( $v ) ) { return $v; }
	return in_array( strtolower( trim( (string) $v ) ), array( '1', 'true', 'yes', 'on' ), true );
}
