<?php
/**
 * Dependency-free native SimpleLMS integration tests.
 *
 * Run with: php tests/run.php
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'SLMS_VERSION', '0.1.0' );
	define( 'SLMS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
	define( 'SLMS_PLUGIN_URL', 'https://example.test/wp-content/plugins/simple-lms/' );

	final class WP_Post {
		public function __construct(
			public int $ID,
			public string $post_type,
			public string $post_status = 'publish',
			public int $post_parent = 0,
			public string $post_title = '',
			public string $post_content = '',
			public string $post_excerpt = '',
			public int $menu_order = 0,
			public string $post_modified = '2026-11-26 12:00:00'
		) {
		}
	}

	final class WP_REST_Server {
		public const READABLE  = 'GET';
		public const CREATABLE = 'POST';
	}

	final class WP_REST_Request {
		public function __construct( private array $params = array() ) {
		}
		public function get_param( string $key ): mixed {
			return $this->params[ $key ] ?? null;
		}
		public function get_params(): array {
			return $this->params;
		}
	}

	final class WP_REST_Response {
		public function __construct( public mixed $data, public int $status = 200 ) {
		}
	}

	final class WP_Error {
		public function __construct( public string $code, public string $message, public array $data = array() ) {
		}
		public function get_error_message(): string {
			return $this->message;
		}
	}

	$GLOBALS['slms_posts']       = array();
	$GLOBALS['slms_post_meta']   = array();
	$GLOBALS['slms_user_meta']   = array();
	$GLOBALS['slms_options']     = array();
	$GLOBALS['slms_actions']     = array();
	$GLOBALS['slms_filters']     = array();
	$GLOBALS['slms_post_types']  = array();
	$GLOBALS['slms_taxonomies']  = array();
	$GLOBALS['slms_meta_fields'] = array();
	$GLOBALS['slms_current_user'] = 1;
	$GLOBALS['slms_query_count'] = 0;
	$GLOBALS['slms_assertions']  = 0;

	function add_action( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$GLOBALS['slms_actions'][ $hook ][] = array( $callback, $accepted_args );
	}
	function add_filter( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$GLOBALS['slms_filters'][ $hook ][] = array( $callback, $accepted_args );
	}
	function do_action( string $hook, mixed ...$args ): void {
		$GLOBALS['slms_actions_run'][] = array( $hook, $args );
		foreach ( $GLOBALS['slms_actions'][ $hook ] ?? array() as list( $callback, $accepted_args ) ) {
			$callback( ...array_slice( $args, 0, $accepted_args ) );
		}
	}
	function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
		foreach ( $GLOBALS['slms_filters'][ $hook ] ?? array() as list( $callback, $accepted_args ) ) {
			$value = $callback( ...array_slice( array( $value, ...$args ), 0, $accepted_args ) );
		}
		return $value;
	}
	function absint( mixed $value ): int {
		return abs( (int) $value );
	}
	function sanitize_key( string $value ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) ?? '';
	}
	function sanitize_text_field( string $value ): string {
		return trim( strip_tags( $value ) );
	}
	function sanitize_textarea_field( string $value ): string {
		return trim( strip_tags( $value ) );
	}
	function wp_unslash( mixed $value ): mixed {
		return $value;
	}
	function rest_sanitize_boolean( mixed $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true', 'yes' ), true );
	}
	function __( string $text, string $domain = '' ): string {
		return $text;
	}
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
	function esc_html_e( string $text, string $domain = '' ): void {
		echo esc_html( $text );
	}
	function esc_html__( string $text, string $domain = '' ): string {
		return esc_html( $text );
	}
	function esc_attr__( string $text, string $domain = '' ): string {
		return esc_html( $text );
	}
	function esc_attr_e( string $text, string $domain = '' ): void {
		echo esc_html( $text );
	}
	function esc_url( string $url ): string {
		return $url;
	}
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
	function esc_textarea( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
	function selected( mixed $selected, mixed $current = true ): void {
		echo (string) $selected === (string) $current ? ' selected="selected"' : '';
	}
	function esc_url_raw( string $url ): string {
		return $url;
	}
	function wp_kses_post( string $html ): string {
		return $html;
	}
	function wp_kses( string $html, array $allowed ): string {
		// Mirrors wp_kses for simple allowlists: unknown tags are removed
		// entirely (script/style element content too), allowed tags keep only
		// their allowlisted attributes, and unsafe URL protocols are dropped.
		// Attributes are tokenized quote-aware so a ">" inside a quoted value
		// cannot split the tag or leak into the next one.
		$attr_re = '/([a-z][-a-z0-9]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'<>]+))/i';
		$out        = '';
		$offset     = 0;
		$skip_until = '';
		$length     = strlen( $html );
		$at         = 0;
		while ( false !== $start = strpos( $html, '<', $at ) ) {
			// While skipping a removed element, scan for its closing tag.
			if ( '' !== $skip_until ) {
				if ( preg_match( '/<\/' . $skip_until . '\b[^>]*>/i', $html, $close, PREG_OFFSET_CAPTURE, $at ) ) {
					$at         = $close[0][1] + strlen( $close[0][0] );
					$offset     = $at;
					$skip_until = '';
				} else {
					$at     = $length;
					$offset = $length;
					break;
				}
				continue;
			}
			if ( ! preg_match( '%^</?([a-z0-9]+)((?:\s+[a-z][-a-z0-9]*(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'<>]+))?)*)\s*/?>%i', substr( $html, $start ), $tag_match ) ) {
				$out .= substr( $html, $offset, $start - $offset ) . '<';
				$offset = $start + 1;
				$at     = $offset;
				continue;
			}
			$full    = $tag_match[0];
			$closing = '/' === $full[1];
			$tag     = strtolower( $tag_match[1] );
			$attrs   = $tag_match[2];
			$out    .= substr( $html, $offset, $start - $offset );
			$offset  = $start + strlen( $full );
			$at      = $offset;

			if ( ! isset( $allowed[ $tag ] ) ) {
				if ( ! $closing && in_array( $tag, array( 'script', 'style' ), true ) ) {
					$skip_until = $tag;
				}
				continue;
			}
			if ( $closing ) {
				$out .= '</' . $tag . '>';
				continue;
			}
			if ( in_array( $tag, array( 'br', 'img', 'hr' ), true ) ) {
				$out .= '<' . $tag . ' />';
				continue;
			}
			$kept = array();
			preg_match_all( $attr_re, $attrs, $attributes, PREG_SET_ORDER );
			// WordPress allowlists map tag => attr => allowed-protocols|array,
			// so the permitted attribute names are the KEYS of that map.
			$allowed_attrs = array_keys( (array) $allowed[ $tag ] );
			$kept = array();
			foreach ( $attributes as $attribute ) {
				$value = $attribute[2];
				if ( '' === $value && isset( $attribute[3] ) && '' !== $attribute[3] ) {
					$value = $attribute[3];
				} elseif ( '' === $value && isset( $attribute[4] ) ) {
					$value = $attribute[4];
				}
				$name = strtolower( $attribute[1] );
				if ( ! in_array( $name, $allowed_attrs, true ) ) {
					continue;
				}
				if ( 'href' === $name && preg_match( '/^\s*javascript:/i', $value ) ) {
					continue;
				}
				$kept[] = $name . '="' . $value . '"';
			}
			$out .= '<' . $tag . ( $kept ? ' ' . implode( ' ', $kept ) : '' ) . '>';
		}
		return $out . substr( $html, $offset );
	}
	function wp_strip_all_tags( string $text ): string {
		return trim( strip_tags( $text ) );
	}
	function sanitize_hex_color( string $color ): ?string {
		if ( '' === $color ) {
			return '';
		}
		return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $color ) ? $color : null;
	}
	function get_attached_file( int $attachment_id ): string|false {
		return $GLOBALS['slms_attached_files'][ $attachment_id ] ?? false;
	}
	function add_menu_page( string $page_title, string $menu_title, string $capability, string $slug, ?callable $callback = null, string $icon = '', int $position = 0 ): string {
		$GLOBALS['slms_menu_pages'][ $slug ] = $callback;
		return 'toplevel_page_' . $slug;
	}
	function add_submenu_page( string $parent, string $page_title, string $menu_title, string $capability, string $slug, ?callable $callback = null ): string {
		$GLOBALS['slms_submenu_pages'][ $slug ] = $callback;
		// Mirror WP core (wp-admin/plugin.php): the hook suffix is built from
		// the *sanitized* parent slug — `sanitize_title( $parent, remove spaces )`
		// collapses "simple-lms" to "slms". Hardcoding the raw parent slug in a
		// guard therefore never matches on a real site.
		$parent_hook = sanitize_title( $parent, true );
		return $parent_hook . '_page_' . $slug;
	}
	function wp_enqueue_media(): void {
		$GLOBALS['slms_media_enqueued'] = true;
	}
	function number_format_i18n( int $number ): string {
		return (string) $number;
	}
	function current_time( string $type ): string {
		return 'mysql' === $type ? '2026-11-26 12:00:00' : time();
	}
	function get_current_user_id(): int {
		return (int) $GLOBALS['slms_current_user'];
	}
	function wp_get_current_user(): \stdClass {
		$uid = (int) $GLOBALS['slms_current_user'];
		return (object) array( 'ID' => $uid, 'display_name' => 'User ' . $uid, 'user_email' => 'user' . $uid . '@example.test' );
	}
	function current_user_can( string $capability, int ...$args ): bool {
		return in_array( $capability, array( 'manage_options', 'edit_posts', 'edit_post' ), true )
			? (bool) ( $GLOBALS['slms_admin'] ?? true )
			: false;
	}
	function get_userdata( int $user_id ): \stdClass|false {
		if ( $user_id < 1 ) {
			return false;
		}
		$fixture = $GLOBALS['slms_users'][ $user_id ] ?? array();
		return (object) array_merge(
			array(
				'ID'           => $user_id,
				'first_name'   => '',
				'last_name'    => '',
				'display_name' => 'User ' . $user_id,
				'user_email'   => 'user' . $user_id . '@example.test',
			),
			$fixture
		);
	}
	function is_user_logged_in(): bool {
		return get_current_user_id() > 0;
	}
	function get_option( string $key, mixed $default = false ): mixed {
		return $GLOBALS['slms_options'][ $key ] ?? $default;
	}
	function update_option( string $key, mixed $value, bool $autoload = true ): bool {
		$GLOBALS['slms_options'][ $key ] = $value;
		return true;
	}
	function register_post_type( string $type, array $args ): void {
		$GLOBALS['slms_post_types'][ $type ] = $args;
	}
	function flush_rewrite_rules(): void {
		++$GLOBALS['slms_rewrite_flushes'];
	}
	function register_taxonomy( string $taxonomy, array $types, array $args ): void {
		$GLOBALS['slms_taxonomies'][ $taxonomy ] = array( 'types' => $types, 'args' => $args );
	}
	function register_post_meta( string $type, string $key, array $args ): bool {
		// Mirrors WordPress: array meta with show_in_rest === true and no item schema
		// is refused outright and never registered.
		if ( 'array' === ( $args['type'] ?? '' ) && true === ( $args['show_in_rest'] ?? false ) ) {
			return false;
		}
		$GLOBALS['slms_meta_fields'][ $type ][ $key ] = $args;
		return true;
	}
	function register_meta( string $type, string $key, array $args ): void {
		$GLOBALS['slms_meta_fields'][ $type ][ $key ] = $args;
	}
	function post_type_exists( string $type ): bool {
		return isset( $GLOBALS['slms_post_types'][ $type ] );
	}
	function get_post( int $id ): WP_Post|false {
		return $GLOBALS['slms_posts'][ $id ] ?? false;
	}
	function get_post_type( int $id ): string {
		return isset( $GLOBALS['slms_posts'][ $id ] ) ? $GLOBALS['slms_posts'][ $id ]->post_type : '';
	}
	function get_post_status( int $id ): string {
		return isset( $GLOBALS['slms_posts'][ $id ] ) ? $GLOBALS['slms_posts'][ $id ]->post_status : '';
	}
	function get_post_field( string $field, int $id ): mixed {
		return isset( $GLOBALS['slms_posts'][ $id ] ) ? ( $GLOBALS['slms_posts'][ $id ]->$field ?? '' ) : '';
	}
	function get_the_title( int|WP_Post $post ): string {
		$id = $post instanceof WP_Post ? $post->ID : $post;
		return isset( $GLOBALS['slms_posts'][ $id ] ) ? $GLOBALS['slms_posts'][ $id ]->post_title : '';
	}
	function get_the_excerpt( int|WP_Post $post ): string {
		$id = $post instanceof WP_Post ? $post->ID : $post;
		return isset( $GLOBALS['slms_posts'][ $id ] ) ? $GLOBALS['slms_posts'][ $id ]->post_excerpt : '';
	}
	function get_permalink( int|WP_Post $post ): string {
		$id = $post instanceof WP_Post ? $post->ID : $post;
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}
		$base = 'slms_course' === $post->post_type ? 'courses' : ( 'slms_lesson' === $post->post_type ? 'lessons' : 'pages' );
		return 'https://example.test/' . $base . '/' . sanitize_key( $post->post_title ) . '/';
	}
	function get_edit_post_link( int $id, string $context = 'display' ): string {
		return 'https://example.test/wp-admin/post.php?post=' . $id . '&action=edit';
	}
	function add_query_arg( string|array $key, mixed $value = '', string $url = '' ): string {
		if ( is_array( $key ) ) {
			$url = $value;
			$pairs = array();
			foreach ( $key as $name => $item ) {
				$pairs[] = rawurlencode( (string) $name ) . '=' . rawurlencode( (string) $item );
			}
			return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . implode( '&', $pairs );
		}
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . rawurlencode( $key ) . '=' . rawurlencode( (string) $value );
	}
	function get_post_meta( int $id, string $key, bool $single = false ): mixed {
		$value = $GLOBALS['slms_post_meta'][ $id ][ $key ] ?? '';
		return $single ? $value : ( '' === $value ? array() : array( $value ) );
	}
	function update_post_meta( int $id, string $key, mixed $value ): bool {
		$GLOBALS['slms_post_meta'][ $id ][ $key ] = $value;
		return true;
	}
	function delete_post_meta( int $id, string $key ): bool {
		unset( $GLOBALS['slms_post_meta'][ $id ][ $key ] );
		return true;
	}
	function wp_insert_post( array $args, bool $wp_error = false ): int|WP_Error {
		$id = $GLOBALS['slms_posts'] ? max( array_keys( $GLOBALS['slms_posts'] ) ) + 1 : 1;
		$GLOBALS['slms_posts'][ $id ] = new WP_Post( $id, (string) ( $args['post_type'] ?? 'post' ), (string) ( $args['post_status'] ?? 'publish' ), 0, (string) ( $args['post_title'] ?? '' ) );
		return $id;
	}
	function wp_update_post( array $args ): int {
		$id = absint( $args['ID'] ?? 0 );
		if ( isset( $GLOBALS['slms_posts'][ $id ], $args['post_title'] ) ) {
			$GLOBALS['slms_posts'][ $id ]->post_title = (string) $args['post_title'];
		}
		return $id;
	}
	function wp_generate_uuid4(): string {
		$bytes = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}
	function date_i18n( string $format, int $timestamp ): string {
		return date( $format, $timestamp );
	}
	function wp_get_attachment_url( int $attachment_id ): string|false {
		return $attachment_id > 0 ? 'https://example.test/uploads/attachment-' . $attachment_id . '.png' : false;
	}
	function shortcode_atts( array $defaults, array $atts, string $shortcode = '' ): array {
		return array_merge( $defaults, array_intersect_key( (array) $atts, $defaults ) );
	}
	function add_shortcode( string $tag, callable $callback ): void {
		$GLOBALS['slms_shortcodes'][ $tag ] = $callback;
	}
	function wp_register_script( string $handle, string $src, array $deps = array(), string $ver = '', bool $footer = false ): void {
		$GLOBALS['slms_scripts'][ $handle ] = 'registered';
	}
	function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), string $ver = '', bool $footer = false ): void {
		$GLOBALS['slms_scripts'][ $handle ] = 'enqueued';
	}
	function wp_register_style( string $handle, string $src, array $deps = array(), string $ver = '' ): void {
		$GLOBALS['slms_styles'][ $handle ] = 'registered';
	}
	function wp_enqueue_style( string $handle, string $src = '', array $deps = array(), string $ver = '' ): void {
		$GLOBALS['slms_styles'][ $handle ] = 'enqueued';
	}
	function wp_localize_script( string $handle, string $name, array $data ): bool {
		$GLOBALS['slms_localized'][ $handle ] = array( $name, $data );
		return true;
	}
	function wp_script_is( string $handle, string $list = 'enqueued' ): bool {
		$status = $GLOBALS['slms_scripts'][ $handle ] ?? '';
		return 'registered' === $list ? '' !== $status : 'enqueued' === $status;
	}
	function wp_enqueue_script_module( string $handle, string $src, array $deps = array(), string $ver = '' ): void {
		$GLOBALS['slms_script_modules'][ $handle ] = array( 'src' => $src, 'ver' => $ver );
	}
	function wp_add_inline_script( string $handle, string $data, string $position = 'after' ): bool {
		$GLOBALS['slms_inline_scripts'][] = array( 'handle' => $handle, 'data' => $data, 'position' => $position );
		return true;
	}
	function sanitize_title( string $title, bool $remove_spaces = false ): string {
		// Mirrors WP core sanitize_title_with_dashes( $title, '', 'save' ) with
		// $remove_spaces = true: spaces/underscores are stripped, other
		// non-alphanumerics collapse to dashes, and when removing spaces the
		// remaining dashes are stripped too — so "simple-lms" becomes "slms",
		// which is the prefix WordPress uses for submenu hook suffixes.
		$title = strtolower( $title );
		$title = preg_replace( '/[\s_]+/', '', $title );
		$title = preg_replace( '/[^a-z0-9-]+/', '-', $title );
		$title = preg_replace( '/-+/', '-', $title );
		$title = trim( $title, '-' );
		return $remove_spaces ? str_replace( '-', '', $title ) : $title;
	}
	function status_header( int $code ): void {
		$GLOBALS['slms_status_header'] = $code;
	}
	function nocache_headers(): void {
	}
	function clean_post_cache( int $id ): void {
		++$GLOBALS['slms_query_count'];
	}
	function get_user_meta( int $user_id, string $key, bool $single = false ): mixed {
		$value = $GLOBALS['slms_user_meta'][ $user_id ][ $key ] ?? '';
		return $single ? $value : ( '' === $value ? array() : array( $value ) );
	}
	function update_user_meta( int $user_id, string $key, mixed $value ): int|bool {
		$GLOBALS['slms_user_meta'][ $user_id ][ $key ] = $value;
		return 1;
	}
	function wp_cache_delete( int $key, string $group = '' ): bool {
		return true;
	}
	function get_posts( array $args ): array {
		++$GLOBALS['slms_query_count'];
		$types   = (array) ( $args['post_type'] ?? array_keys( $GLOBALS['slms_post_types'] ) );
		$statuses = (array) ( $args['post_status'] ?? array( 'publish' ) );
		$posts   = array_values(
			array_filter(
				$GLOBALS['slms_posts'],
				static function ( WP_Post $post ) use ( $args, $types, $statuses ): bool {
					if ( ! in_array( $post->post_type, $types, true ) ) {
						return false;
					}
					if ( ! in_array( 'any', $statuses, true ) && ! in_array( $post->post_status, $statuses, true ) ) {
						return false;
					}
					if ( isset( $args['post_parent'] ) && $args['post_parent'] !== $post->post_parent ) {
						return false;
					}
					if ( ! empty( $args['s'] ) && ! str_contains( strtolower( $post->post_title ), strtolower( $args['s'] ) ) ) {
						return false;
					}
					return true;
				}
			)
		);
		usort( $posts, static fn( WP_Post $left, WP_Post $right ): int => ( $left->menu_order <=> $right->menu_order ) ?: strcmp( $left->post_title, $right->post_title ) );
		if ( isset( $args['offset'] ) ) {
			$posts = array_slice( $posts, (int) $args['offset'] );
		}
		if ( isset( $args['posts_per_page'] ) && -1 !== $args['posts_per_page'] ) {
			$posts = array_slice( $posts, 0, (int) $args['posts_per_page'] );
		}
		if ( 'ids' === ( $args['fields'] ?? '' ) ) {
			return array_map( static fn( WP_Post $post ): int => $post->ID, $posts );
		}
		return $posts;
	}
	function rest_url( string $path = '' ): string {
		return 'https://example.test/wp-json/' . ltrim( $path, '/' );
	}
	function wp_create_nonce( string $action ): string {
		return 'test-nonce';
	}
	function register_rest_route( string $namespace, string $route, array $args ): void {
		$GLOBALS['slms_routes'][ $namespace ][ $route ] = $args;
	}
	function home_url( string $path = '/' ): string {
		return 'https://example.test' . $path;
	}
	function url_to_postid( string $url ): int {
		return 0;
	}
	function wp_parse_url( string $url, int $component = -1 ): mixed {
		return parse_url( $url, $component );
	}
	function untrailingslashit( string $value ): string {
		return rtrim( $value, '/' );
	}
	function trailingslashit( string $value ): string {
		return rtrim( $value, '/' ) . '/';
	}
	function wp_upload_dir(): array {
		return array( 'basedir' => sys_get_temp_dir() . '/slms-test-uploads', 'baseurl' => 'https://example.test/uploads' );
	}
	function wp_mkdir_p( string $dir ): bool {
		return is_dir( $dir ) || mkdir( $dir, 0755, true );
	}
	function sanitize_email( string $email ): string {
		$email = trim( $email );
		return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}
	function is_email( string $email ): bool {
		return (bool) filter_var( trim( $email ), FILTER_VALIDATE_EMAIL );
	}
	function sanitize_file_name( string $name ): string {
		$name = str_replace( array( '%20', '..' ), array( '-', '' ), $name );
		$name = preg_replace( '/[^A-Za-z0-9_\\-.]/', '-', $name ) ?? '';
		return trim( $name, '-_' ) ?: 'file';
	}
	function wp_delete_file( string $path ): void {
		if ( is_file( $path ) ) {
			unlink( $path );
		}
		$GLOBALS['slms_deleted_files'][] = $path;
	}
	function wp_mail( string $to, string $subject, string $message, array|string $headers = array(), array $attachments = array() ): bool {
		$GLOBALS['slms_mails'][] = array(
			'to'          => $to,
			'subject'     => $subject,
			'message'     => $message,
			'headers'     => (array) $headers,
			'attachments' => $attachments,
			// Snapshot attachment contents at send time (mirrors what PHP hands
			// to mail()); proves the temp PDF existed while wp_mail() ran.
			'attachment_bytes' => array_map(
				static fn( string $path ): string => is_file( $path ) ? (string) file_get_contents( $path ) : '',
				$attachments
			),
		);
		return (bool) ( $GLOBALS['slms_mail_result'] ?? true );
	}
	function is_singular( string $type ): bool {
		return ( $GLOBALS['slms_singular'] ?? '' ) === $type;
	}
	function is_page( int $id ): bool {
		return false;
	}
	function get_queried_object_id(): int {
		return (int) ( $GLOBALS['slms_queried_id'] ?? 0 );
	}
	function do_shortcode( string $content ): string {
		return $content;
	}
	function get_bloginfo( string $show = '' ): string {
		return 'version' === $show ? '7.1.5-test' : 'SimpleLMS Test';
	}
	function wp_json_encode( mixed $data, int $flags = 0 ): string {
		return (string) json_encode( $data, $flags );
	}
	function checked( mixed $checked, mixed $current = true ): void {
		echo (string) $checked === (string) $current ? ' checked="checked"' : '';
	}
	function admin_url( string $path = '' ): string {
		return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
	}
	function wp_verify_nonce( string $nonce, string $action = '' ): bool {
		return 'test-nonce' === $nonce;
	}
	function wp_nonce_field( string $action = '', string $name = '_wpnonce' ): void {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="test-nonce" />';
	}

	// ---- Lightweight PMPro 3.x stubs (levels live in tables, not posts) ----
	define( 'ARRAY_A', 'ARRAY_A' );
	$GLOBALS['slms_pmpro_levels']       = array();
	$GLOBALS['slms_pmpro_user_levels']  = array();
	$GLOBALS['slms_pmpro_level_meta']   = array();
	$GLOBALS['slms_pmpro_groups']       = array();
	$GLOBALS['slms_pmpro_levels_groups'] = array();

	function pmpro_getAllLevels( bool $include_hidden = false ): array {
		return $GLOBALS['slms_pmpro_levels'];
	}
	function pmpro_getMembershipLevelsForUser( int $user_id ): array {
		return $GLOBALS['slms_pmpro_user_levels'][ $user_id ] ?? array();
	}
	function get_pmpro_membership_level_meta( int $level_id, string $key, bool $single = false ): mixed {
		$value = $GLOBALS['slms_pmpro_level_meta'][ $level_id ][ $key ] ?? '';
		return $single ? $value : ( '' === $value ? array() : array( $value ) );
	}
	function update_pmpro_membership_level_meta( int $level_id, string $key, mixed $value ): bool {
		$GLOBALS['slms_pmpro_level_meta'][ $level_id ][ $key ] = $value;
		return true;
	}
	function pmpro_url( string $page, string $query = '' ): string {
		return 'https://example.test/membership-' . $page . '/' . $query;
	}

	final class SLMS_Test_WPDB {
		public string $pmpro_groups = 'wp_pmpro_groups';
		public string $pmpro_membership_levels_groups = 'wp_pmpro_membership_levels_groups';
		public string $pmpro_membership_orders = 'wp_pmpro_membership_orders';
		public string $pmpro_discount_codes_uses = 'wp_pmpro_discount_codes_uses';
		public string $pmpro_discount_codes = 'wp_pmpro_discount_codes';
		public function get_results( string $query, string $output = 'OBJECT' ): array {
			if ( preg_match( '/FROM wp_pmpro_membership_orders WHERE user_id = (\d+)/', $query, $matches ) ) {
				$rows = array_values( array_filter(
					$GLOBALS['slms_pmpro_orders'] ?? array(),
					static fn( array $row ): bool => (int) $row['user_id'] === (int) $matches[1] && in_array( $row['status'], array( 'success', 'refunded' ), true )
				) );
				usort( $rows, static fn( array $a, array $b ): int => strcmp( (string) $b['timestamp'], (string) $a['timestamp'] ) );
				return $rows;
			}
			return str_contains( $query, 'pmpro_groups' ) ? $GLOBALS['slms_pmpro_groups'] : array();
		}
		public function get_var( string $query ): mixed {
			// Mirrors PMPro's real schema: `level` and `group`, not level_id/group_id.
			if ( preg_match( '/`level` = (\d+)/', $query, $matches ) ) {
				foreach ( $GLOBALS['slms_pmpro_levels_groups'] as $row ) {
					if ( (int) $row['level'] === (int) $matches[1] ) {
							return $row['group'];
					}
				}
			}
			if ( preg_match( '/SELECT c.code FROM wp_pmpro_discount_codes_uses u JOIN wp_pmpro_discount_codes c ON c.id = u.code_id WHERE u.order_id = (\d+)/', $query, $matches ) ) {
				foreach ( $GLOBALS['slms_pmpro_code_uses'] ?? array() as $use ) {
					if ( (int) $use['order_id'] === (int) $matches[1] ) {
						foreach ( $GLOBALS['slms_pmpro_codes'] ?? array() as $code ) {
							if ( (int) $code['id'] === (int) $use['code_id'] ) {
								return $code['code'];
							}
						}
					}
				}
				return null;
			}
			return null;
		}
		public function prepare( string $query, mixed ...$args ): string {
			foreach ( $args as $arg ) {
				$query = preg_replace( '/%[ds]/', (string) $arg, $query, 1 );
			}
			return $query;
		}
	}
	$GLOBALS['wpdb'] = new SLMS_Test_WPDB();

	require_once dirname( __DIR__ ) . '/includes/class-slms-settings.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-post-types.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-relationships.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-pmpro.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-access.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-progress.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-providers.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-verification.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-quizzes.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-certificate-renderer.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-certificates.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-notifications.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-gravity-forms.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-rest-api.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-shortcodes.php';
	require_once dirname( __DIR__ ) . '/includes/class-slms-admin.php';


	function check( bool $condition, string $message ): void {
		++$GLOBALS['slms_assertions'];
		if ( ! $condition ) {
			throw new \RuntimeException( $message );
		}
	}
	function same( mixed $expected, mixed $actual, string $message ): void {
		check( $expected === $actual, $message . ' Expected: ' . var_export( $expected, true ) . ' Actual: ' . var_export( $actual, true ) );
	}
	function slms_post( int $id, string $type, string $title, string $status = 'publish' ): void {
		$GLOBALS['slms_posts'][ $id ] = new WP_Post( $id, $type, $status, 0, $title );
	}

	$defaults = SLMS_Settings::defaults();
	same( 'slms_course', $defaults['course_post_type'], 'Native course CPT should be the default.' );
	same( 'slms_lesson', $defaults['lesson_post_type'], 'Native lesson CPT should be the default.' );
	same( '_slms_enrolled_courses', $defaults['enrollment_meta_key'], 'Native enrollment meta should be the default.' );
	same( 324, $defaults['pdf_template_id'], 'Requested Gravity PDF template ID should be retained.' );
	same( 'aala-certificate', $defaults['pdf_template_slug'], 'Requested Gravity PDF template slug should be retained.' );
	check( ! isset( $defaults['relationship_mode'] ) && ! isset( $defaults['pods_access_field'] ), 'Legacy Pods settings should be removed.' );
	$GLOBALS['slms_options']['simple_lms_settings'] = array(
		'course_post_type'  => 'course',
		'lesson_post_type'  => 'course',
		'relationship_mode' => 'post_parent',
		'access_method'     => 'pods',
	);
	same( 'slms_course', SLMS_Settings::get( 'course_post_type' ), 'Saved legacy CPT settings must not override the native schema.' );
	same( 'native', SLMS_Settings::get( 'access_method' ), 'Invalid saved access methods should fall back to native enrollment.' );
	$GLOBALS['slms_options'] = array();

	SLMS_Post_Types::register();
	check( isset( $GLOBALS['slms_post_types']['slms_course'], $GLOBALS['slms_post_types']['slms_lesson'] ), 'Both native CPTs should register.' );
	$GLOBALS['slms_rewrite_flushes'] = 0;
	SLMS_Post_Types::activate();
	same( 1, $GLOBALS['slms_rewrite_flushes'], 'Activation should persist native CPT rewrite rules.' );
	same( true, $GLOBALS['slms_post_types']['slms_course']['show_in_rest'], 'Courses should support the REST API.' );
	same( 'courses', $GLOBALS['slms_post_types']['slms_course']['rewrite']['slug'], 'Course archive should use /courses/.' );
	$legacy_rewrite_rules = array(
		'courses/?$'                            => 'index.php?post_type=course',
		'courses/page/([0-9]{1,})/?$'            => 'index.php?post_type=course&paged=$matches[1]',
		'course/([^/]+)/?$'                      => 'index.php?post_type=course&name=$matches[1]',
		'courses/sample-course/?$'               => 'index.php?post_type=slms_course&name=$matches[1]',
		'uncollided-page/?$'                     => 'index.php?pagename=uncollided-page',
	);
	$preferred_rewrite_rules = SLMS_Post_Types::prefer_course_archive( $legacy_rewrite_rules );
	same( 'index.php?post_type=slms_course', $preferred_rewrite_rules['courses/?$'], 'Native courses should win the archive root rewrite collision.' );
	same( 'index.php?post_type=slms_course&paged=$matches[1]', $preferred_rewrite_rules['courses/page/([0-9]{1,})/?$'], 'Native courses should win paginated archive routing.' );
	same(
		array( 'courses/?$', 'courses/page/([0-9]{1,})/?$', 'course/([^/]+)/?$', 'courses/sample-course/?$', 'uncollided-page/?$' ),
		array_keys( $preferred_rewrite_rules ),
		'Native archive rules should take precedence without disturbing unrelated legacy rules.'
	);
	same( 'index.php?post_type=course&name=$matches[1]', $preferred_rewrite_rules['course/([^/]+)/?$'], 'Legacy single-course URLs should remain untouched.' );
	same( 'index.php?pagename=uncollided-page', $preferred_rewrite_rules['uncollided-page/?$'], 'Unrelated rewrite rules should remain untouched.' );
	check( in_array( 'excerpt', $GLOBALS['slms_post_types']['slms_lesson']['supports'], true ), 'Lessons should support excerpts.' );
	check( isset( $GLOBALS['slms_meta_fields']['slms_course']['_slms_lesson_ids'] ), 'Ordered lesson meta should be registered.' );
	// Every REST-exposed array meta needs an explicit item schema, or WordPress drops it.
	foreach ( array( 'slms_course' => array( '_slms_lesson_ids', '_lms_pmpro_levels', '_slms_pmpro_level_ids' ), 'slms_lesson' => array( '_slms_course_ids' ) ) as $meta_type => $meta_keys ) {
		foreach ( $meta_keys as $meta_key ) {
			$registered = $GLOBALS['slms_meta_fields'][ $meta_type ][ $meta_key ] ?? null;
			check( null !== $registered, sprintf( 'Array meta %s should register.', $meta_key ) );
			same( 'integer', $registered['show_in_rest']['schema']['items']['type'] ?? null, sprintf( 'Array meta %s should declare an integer item schema.', $meta_key ) );
		}
	}
	SLMS_Access::register_meta();
	check( isset( $GLOBALS['slms_meta_fields']['user']['_slms_enrolled_courses'] ), 'Native enrollment meta should be registered.' );

	slms_post( 1, 'slms_course', '10 Hour Course' );
	slms_post( 2, 'slms_course', '8 Hour Course' );
	slms_post( 3, 'slms_course', '5 Hour Course' );
	slms_post( 201, 'slms_lesson', 'Bloodborne Pathogens' );
	slms_post( 202, 'slms_lesson', 'Shared Safety' );
	slms_post( 203, 'slms_lesson', 'Eight Hour Final' );
	slms_post( 465, 'page', 'Certificate' );
	$GLOBALS['slms_post_meta'][201]['_lms_presto_video_id'] = 920;
	$GLOBALS['slms_post_meta'][202]['lesson_video']         = '[presto_player id=921]';
	$GLOBALS['slms_posts'][202]->post_content              = 'Intro [presto_player id=921] outro';

	same( 920, SLMS_Post_Types::presto_video_id( 201 ), 'Native Presto IDs should resolve.' );
	same( 921, SLMS_Post_Types::presto_video_id( 202 ), 'Legacy Presto embeds should resolve without Pods.' );
	check( SLMS_Relationships::set_course_lesson_ids( 1, array( 201, 202, 201 ) ), 'Course curriculum should save.' );
	check( SLMS_Relationships::set_course_lesson_ids( 2, array( 202, 203 ) ), 'Shared curriculum should save.' );
	check( SLMS_Relationships::set_course_lesson_ids( 3, array( 202 ) ), 'Third shared curriculum should save.' );
	same( array( 201, 202 ), SLMS_Relationships::get_course_lesson_ids( 1 ), 'Curriculum order should be preserved and deduplicated.' );
	same( array( 1, 2, 3 ), SLMS_Relationships::get_lesson_courses( 202 ), 'Reverse lookup should resolve every sharing course.' );
	$GLOBALS['slms_query_count'] = 0;
	SLMS_Relationships::get_lesson_courses( 202 );
	same( 0, $GLOBALS['slms_query_count'], 'Reverse lookup should be O(1) meta access without a course scan.' );
	check( str_contains( SLMS_Relationships::lesson_url( 202, 2 ), 'course_id=2' ), 'Lesson links should carry their course context.' );
	check( SLMS_Relationships::set_course_lesson_ids( 1, array( 202, 201 ) ), 'Curriculum reorder should save.' );
	same( array( 1, 2, 3 ), SLMS_Relationships::get_lesson_courses( 202 ), 'Reordering must not duplicate reverse assignments.' );
	check( SLMS_Relationships::set_course_lesson_ids( 1, array( 201 ) ), 'Removing a shared lesson should save.' );
	same( array( 2, 3 ), SLMS_Relationships::get_lesson_courses( 202 ), 'Removing one course must preserve the other reverse links.' );
	check( SLMS_Relationships::set_course_lesson_ids( 1, array( 201, 202 ) ), 'Restore shared lesson for progress tests.' );

	check( SLMS_Access::enroll_user( 1, array( 1, 2, 3 ) ), 'Native enrollment should be written.' );
	same( array( 1, 2, 3 ), SLMS_Access::enrolled_course_ids( 1 ), 'Enrollment IDs should normalize.' );
	same( true, SLMS_Access::can_access( 2, 1 ), 'Enrolled users should access their courses.' );
	check( SLMS_Access::enroll_user( 1, array( 2 ) ), 'Repeated enrollment should be idempotent.' );
	same( array( 1, 2, 3 ), SLMS_Access::enrolled_course_ids( 1 ), 'Repeated enrollment must not duplicate IDs.' );

	$GLOBALS['slms_actions_run'] = array();
	check( SLMS_Progress::mark_lesson_complete( 202, 2, 1 ), 'A shared lesson should complete in an explicit course context.' );
	same( array( 202 ), SLMS_Progress::completed_lesson_ids( 1 ), 'Completion should be keyed by the canonical lesson ID.' );
	same( array( 201, 202 ), SLMS_Progress::lesson_ids_for_course( 1 ), 'Progress alias should use native ordered relationships.' );
	same( 1, SLMS_Progress::course_progress( 1, 1 )['completed'], 'Canonical completion should count in every sharing course.' );
	same( 1, SLMS_Progress::course_progress( 2, 1 )['completed'], 'Canonical completion should count in the active 8-hour course.' );
	same( true, SLMS_Progress::course_progress( 3, 1 )['complete'], 'A one-lesson sharing course should complete from the shared lesson.' );
	check( SLMS_Progress::mark_lesson_complete( 202, 2, 1 ), 'Repeated completion in another context should remain idempotent.' );
	same( 1, count( $GLOBALS['slms_user_meta'][1]['_slms_completed_lessons'] ), 'Repeated shared completion must not create duplicate lesson records.' );
	$next = SLMS_Progress::get_next_step_url( 2, 202, 1 );
	check( str_contains( $next, 'lesson' ) && str_contains( $next, 'course_id=2' ), 'Next step must stay in the 8-hour course context.' );
	check( ! str_contains( $next, '10-hour' ), 'Next step must not jump to the 10-hour course.' );
	check( SLMS_Progress::mark_lesson_complete( 201, 1, 1 ), 'First course lesson should complete.' );
	same( true, SLMS_Progress::course_progress( 1, 1 )['complete'], 'The 10-hour fixture course should complete.' );
	check( SLMS_Progress::mark_lesson_complete( 203, 2, 1 ), 'Second course final lesson should complete.' );
	same( true, SLMS_Progress::course_progress( 2, 1 )['complete'], 'The 8-hour fixture course should complete.' );
	check( str_contains( SLMS_Progress::get_next_step_url( 2, 203, 1 ), 'simple_lms_course=2' ), 'Completed courses should advance to their own verification URL.' );

	$GLOBALS['slms_current_user'] = 99;
	same( false, SLMS_Progress::mark_lesson_complete( 202, 2, 99 ), 'Unenrolled users must not complete lessons.' );
	same( false, SLMS_Progress::mark_lesson_complete( 202, 1, 99 ), 'An unrelated user must not receive shared completion.' );
	$GLOBALS['slms_current_user'] = 1;
	check( SLMS_Access::unenroll_user( 1, array( 3 ) ), 'Native unenrollment should work.' );
	same( false, SLMS_Access::can_access( 3, 1 ), 'Removed enrollment should revoke access.' );

	SLMS_REST_API::register_routes();
	check( isset( $GLOBALS['slms_routes']['simple-lms/v1']['/courses'] ), 'Curriculum course endpoint should register.' );
	check( isset( $GLOBALS['slms_routes']['simple-lms/v1']['/lessons'] ), 'Curriculum lesson endpoint should register.' );
	$course_response = SLMS_REST_API::courses( new WP_REST_Request( array( 'per_page' => 100 ) ) );
	same( 3, count( $course_response->data['courses'] ), 'Course endpoint should list native courses.' );
	$lesson_response = SLMS_REST_API::lessons( new WP_REST_Request( array( 'per_page' => 100, 'search' => 'Safety' ) ) );
	same( 202, $lesson_response->data['lessons'][0]['id'], 'Lesson endpoint should search canonical lessons.' );
	$curriculum = SLMS_REST_API::update_course_lessons( new WP_REST_Request( array( 'id' => 2, 'lesson_ids' => array( 203, 202 ) ) ) );
	check( ! $curriculum instanceof WP_Error, 'Authorized curriculum updates should succeed.' );
	same( array( 203, 202 ), $curriculum->data['lesson_ids'], 'REST should persist the submitted order.' );
	$GLOBALS['slms_admin'] = false;
	$denied = SLMS_REST_API::update_course_lessons( new WP_REST_Request( array( 'id' => 2, 'lesson_ids' => array() ) ) );
	check( $denied instanceof WP_Error, 'Unauthorized curriculum updates should fail.' );
	$GLOBALS['slms_admin'] = true;
	$completion = SLMS_REST_API::complete( new WP_REST_Request( array( 'lesson_id' => 202, 'course_id' => 2 ) ) );
	check( ! $completion instanceof WP_Error, 'Context-aware completion should succeed.' );
	same( 2, $completion->data['course_id'], 'REST should return the active course context.' );
	check( str_contains( $completion->data['next_step_url'], 'simple_lms_course=2' ), 'REST next step should preserve completed-course verification context.' );
	$invalid_context = SLMS_REST_API::complete( new WP_REST_Request( array( 'lesson_id' => 202, 'course_id' => 999 ) ) );
	check( $invalid_context instanceof WP_Error, 'REST should reject an invalid explicit course context.' );

	// Settings refactor: new defaults hydrate without breaking the flat schema.
	$refactor_defaults = SLMS_Settings::defaults();
	same( 'gravity_forms', $refactor_defaults['verification_provider'], 'Verification provider should default to Gravity Forms.' );
	same( 'gravity_pdf', $refactor_defaults['certificate_provider'], 'Certificate provider should default to Gravity PDF.' );
	same( false, $refactor_defaults['enable_native_quizzes'], 'Native quizzes should stay dark by default.' );
	same( false, $refactor_defaults['enable_native_certificates'], 'Native certificates should stay dark by default.' );
	same( 'above', $refactor_defaults['presto_video_placement'], 'Video placement should default to above.' );
	same( true, $refactor_defaults['presto_auto_complete'], 'Presto auto-complete should default to enabled.' );
	same( false, $refactor_defaults['enable_legacy_cpt_override'], 'Legacy CPT override should default to locked.' );

	// Partial-merge saves: one tab must never overwrite another.
	SLMS_Settings::update( array( 'presto_event' => 'customEnded', 'pdf_template_slug' => 'aalp-certificate' ) );
	SLMS_Settings::update( array( 'account_page_id' => 999 ) );
	same( 'customEnded', SLMS_Settings::get( 'presto_event' ), 'Saving General fields must preserve Advanced values.' );
	same( 'aalp-certificate', SLMS_Settings::get( 'pdf_template_slug' ), 'Saving General fields must preserve Integration values.' );
	same( 999, SLMS_Settings::get( 'account_page_id' ), 'Partial save should persist the submitted field.' );

	// CPT lock enforcement.
	SLMS_Settings::update( array( 'course_post_type' => 'course', 'lesson_post_type' => 'course' ) );
	same( 'slms_course', SLMS_Settings::get( 'course_post_type' ), 'CPT slugs must stay locked without the override.' );
	same( 'slms_lesson', SLMS_Settings::get( 'lesson_post_type' ), 'Lesson CPT must stay locked without the override.' );
	SLMS_Settings::update( array( 'enable_legacy_cpt_override' => true, 'course_post_type' => 'course', 'lesson_post_type' => 'legacy_lesson' ) );
	same( 'course', SLMS_Settings::get( 'course_post_type' ), 'Unlocked override should accept a legacy course CPT.' );
	same( 'legacy_lesson', SLMS_Settings::get( 'lesson_post_type' ), 'Unlocked override should accept a legacy lesson CPT.' );
	SLMS_Settings::update( array( 'enable_legacy_cpt_override' => false ) );
	same( 'slms_course', SLMS_Settings::get( 'course_post_type' ), 'Relocking must restore the native course CPT.' );
	same( 'slms_lesson', SLMS_Settings::get( 'lesson_post_type' ), 'Relocking must restore the native lesson CPT.' );

	// Provider switches stay dark until their feature flags are enabled.
	SLMS_Settings::update( array( 'verification_provider' => 'native_quiz' ) );
	same( 'gravity_forms', SLMS_Settings::get( 'verification_provider' ), 'Native quiz provider requires its feature flag.' );
	SLMS_Settings::update( array( 'enable_native_quizzes' => true, 'verification_provider' => 'native_quiz' ) );
	same( 'native_quiz', SLMS_Settings::get( 'verification_provider' ), 'Enabled flag should allow the native quiz provider.' );
	same( '', SLMS_Providers::verification_url( 1 ), 'Native verification URL stays empty until the module registers it.' );
	SLMS_Settings::update( array( 'enable_native_quizzes' => false ) );
	same( 'gravity_forms', SLMS_Settings::get( 'verification_provider' ), 'Disabling the flag must revert the provider.' );
	check( str_contains( SLMS_Providers::verification_url( 1 ), 'simple_lms_course=1' ), 'Legacy provider routing must preserve verification URLs.' );
	SLMS_Settings::update( array( 'certificate_provider' => 'native_certificate' ) );
	same( 'gravity_pdf', SLMS_Settings::get( 'certificate_provider' ), 'Native certificate provider requires its feature flag.' );
	SLMS_Settings::update( array( 'presto_video_placement' => 'sideways' ) );
	same( 'above', SLMS_Settings::get( 'presto_video_placement' ), 'Invalid placements should fall back to above.' );

	// GET /settings keeps settings/system and adds status + meta.
	$settings_response = SLMS_REST_API::get_settings();
	check( isset( $settings_response->data['settings'], $settings_response->data['system'], $settings_response->data['status'], $settings_response->data['meta'] ), 'Settings response should expose settings, system, status, and meta.' );
	same( $settings_response->data['system'], $settings_response->data['status'], 'The status alias should mirror system.' );
	$settings_meta = $settings_response->data['meta'];
	check( in_array( 465, array_column( $settings_meta['pages'], 'id' ), true ), 'meta.pages should list published pages.' );
	same( true, $settings_meta['gravity_pdf_mismatch'], 'A missing saved template post should flag a mismatch.' );
	check( in_array( 'template_post_missing', $settings_meta['gravity_pdf_mismatch_reasons'], true ), 'Mismatch reasons should name the missing template post.' );
	slms_post( 334, 'pdf_template', 'Certificate' );
	SLMS_Settings::update( array( 'pdf_template_id' => 334 ) );
	$settings_meta = SLMS_REST_API::get_settings()->data['meta'];
	same( false, $settings_meta['gravity_pdf_mismatch'], 'A resolvable template post should clear the mismatch.' );
	check( in_array( 334, array_column( $settings_meta['pdf_template_posts'], 'id' ), true ), 'meta should list candidate template posts.' );

	// REST partial save: General-only payload must preserve other tabs.
	$partial_rest = SLMS_REST_API::update_settings( new WP_REST_Request( array( 'account_page_id' => 322 ) ) );
	same( 'customEnded', $partial_rest->data['settings']['presto_event'], 'REST partial save must preserve Advanced values.' );
	same( 'aalp-certificate', $partial_rest->data['settings']['pdf_template_slug'], 'REST partial save must preserve Integration values.' );
	check( isset( $partial_rest->data['status'], $partial_rest->data['meta'] ), 'REST save response should include status and meta.' );

	// Presto Player Media Hub endpoint.
	check( isset( $GLOBALS['slms_routes']['simple-lms/v1']['/videos'] ), 'Video endpoint should register.' );
	$inactive_videos = SLMS_REST_API::videos( new WP_REST_Request( array( 'per_page' => 20, 'page' => 1 ) ) );
	same( false, $inactive_videos->data['presto_active'], 'Inactive Presto Player should report presto_active false.' );
	same( array(), $inactive_videos->data['videos'], 'Inactive Presto Player should return an empty list.' );
	register_post_type( 'pp_video_block', array() );
	slms_post( 920, 'pp_video_block', 'Sterilization and Sanitation' );
	slms_post( 921, 'pp_video_block', 'Malpractice Versus Gross Negligence' );
	slms_post( 922, 'pp_video_block', 'Melasma and Laser Hair Removal' );
	$video_search = SLMS_REST_API::videos( new WP_REST_Request( array( 'per_page' => 20, 'page' => 1, 'search' => 'Laser' ) ) );
	same( true, $video_search->data['presto_active'], 'Registered Media Hub should report presto_active true.' );
	same( 1, count( $video_search->data['videos'] ), 'Video search should match Media Hub titles.' );
	same( 922, $video_search->data['videos'][0]['id'], 'Video search should return the matching Media Hub post.' );
	$video_page_1 = SLMS_REST_API::videos( new WP_REST_Request( array( 'per_page' => 2, 'page' => 1 ) ) );
	same( 3, $video_page_1->data['total'], 'Video endpoint should report the full match count.' );
	same( 2, count( $video_page_1->data['videos'] ), 'Video endpoint should honor per_page.' );
	$video_page_2 = SLMS_REST_API::videos( new WP_REST_Request( array( 'per_page' => 2, 'page' => 2 ) ) );
	same( 1, count( $video_page_2->data['videos'] ), 'Video pagination should return the remainder.' );

	// Lesson video auto-injection and double-render guard.
	same( 'absint', $GLOBALS['slms_meta_fields']['slms_lesson']['_lms_presto_video_id']['sanitize_callback'], 'Video meta should sanitize with absint.' );
	$rendered_above = SLMS_Post_Types::render_lesson_video( 'Lesson body.', 201 );
	check( str_starts_with( $rendered_above, '<div class="simple-lms-lesson-video">' ), 'Above placement should prepend the player.' );
	check( str_contains( $rendered_above, '[presto_player id="920"]' ), 'Injector should render the configured video shortcode.' );
	SLMS_Settings::update( array( 'presto_video_placement' => 'below' ) );
	$rendered_below = SLMS_Post_Types::render_lesson_video( 'Lesson body.', 201 );
	check( str_starts_with( $rendered_below, 'Lesson body.' ), 'Below placement should append the player.' );
	check( str_ends_with( $rendered_below, '</div>' ), 'Below placement should end with the player wrapper.' );
	SLMS_Settings::update( array( 'presto_video_placement' => 'manual' ) );
	same( 'Lesson body.', SLMS_Post_Types::render_lesson_video( 'Lesson body.', 201 ), 'Manual placement must skip auto-injection.' );
	SLMS_Settings::update( array( 'presto_video_placement' => 'above' ) );
	check( SLMS_Post_Types::has_inline_presto_embed( 202 ), 'Inline content embeds should be detected.' );
	same( 'Lesson body.', SLMS_Post_Types::render_lesson_video( 'Lesson body.', 202 ), 'Existing inline embeds must not double-render.' );
	check( ! SLMS_Post_Types::has_inline_presto_embed( 201 ), 'Legacy lesson_video meta alone must not block injection.' );
	same( 'Course body.', SLMS_Post_Types::render_lesson_video( 'Course body.', 1 ), 'Non-lesson content must stay untouched.' );

	// The settings screen must print its module config as a classic inline script.
	ob_start();
	SLMS_Admin::render_page();
	$admin_page_html = (string) ob_get_clean();
	check( str_contains( $admin_page_html, 'window.simpleLMSAdmin' ), 'Settings page should print the module configuration inline.' );
	check( str_contains( $admin_page_html, 'simple-lms-admin-root' ), 'Settings page should render the React mount point.' );
	check( str_contains( $admin_page_html, 'cssUrl' ), 'Printed configuration should include the scoped stylesheet URL.' );

	// Regression: the enqueue guard must compare against the hook suffixes
	// WordPress actually returns. Core builds the submenu suffix from the
	// sanitized parent slug (sanitize_title strips the dash: "simple-lms" →
	// "simplelms"), so the guard used to hardcode `simple-lms_page_*` and the
	// Certificates screen loaded no assets at all — a blank workspace under
	// intact admin chrome.
	$GLOBALS['slms_menu_pages'] = array();
	$GLOBALS['slms_submenu_pages'] = array();
	$GLOBALS['slms_script_modules'] = array();
	$GLOBALS['slms_media_enqueued'] = false;
	$GLOBALS['slms_inline_scripts'] = array();
	SLMS_Admin::register_menu();
	check( isset( $GLOBALS['slms_menu_pages']['simple-lms'], $GLOBALS['slms_submenu_pages']['simple-lms-certificates'] ), 'Admin menu should register both SimpleLMS screens.' );
	$real_cert_hook = add_submenu_page( 'simple-lms', 'Certificates', 'Certificates', 'manage_options', 'simple-lms-certificates', null );
	same( 'simplelms_page_simple-lms-certificates', $real_cert_hook, 'Submenu hook suffix should use the sanitized parent slug.' );
	SLMS_Admin::enqueue_assets( $real_cert_hook );
	check( isset( $GLOBALS['slms_script_modules']['simple-lms-admin'] ), 'Certificates screen (sanitized-parent hook) must enqueue the React bundle.' );
	check( ! empty( $GLOBALS['slms_media_enqueued'] ), 'Certificates screen must enqueue the core media modal for image pickers.' );
	$GLOBALS['slms_inline_scripts'] = array();
	$_GET['page'] = 'simple-lms-certificates';
	SLMS_Admin::enqueue_assets( 'toplevel_page_simple-lms' );
	$inline = array_values( array_filter( $GLOBALS['slms_inline_scripts'], static fn( array $item ): bool => str_contains( $item['data'], 'window.simpleLMSAdmin' ) ) );
	check( $inline !== array(), 'SimpleLMS screens must print the module config as a classic inline script fallback.' );
	same( 'before', $inline[0]['position'] ?? null, 'Config fallback must print before the module scripts.' );
	check( str_contains( $inline[0]['data'] ?? '', 'simple-lms-certificates' ), 'Config fallback should carry the certificates page flag.' );
	unset( $_GET['page'] );
	SLMS_Admin::enqueue_assets( 'toplevel_page_simple-lms' );
	check( isset( $GLOBALS['slms_script_modules']['simple-lms-admin'] ), 'Top-level SimpleLMS screen must enqueue the React bundle.' );
	$GLOBALS['slms_script_modules'] = array();
	SLMS_Admin::enqueue_assets( 'edit-post' );
	check( ! isset( $GLOBALS['slms_script_modules']['simple-lms-admin'] ), 'Unrelated admin screens must not load the bundle.' );

	// ---- Phase 5: provider seam, unified completion contract ----
	SLMS_Quizzes::init();
	SLMS_Certificates::init();
	SLMS_Shortcodes::init();

	check( isset( $GLOBALS['slms_post_types']['slms_quiz'], $GLOBALS['slms_post_types']['slms_certificate'] ), 'Quiz and certificate template CPTs should register.' );
	same( true, $GLOBALS['slms_post_types']['slms_quiz']['show_in_rest'], 'Quizzes should support the REST API.' );
	same( false, $GLOBALS['slms_post_types']['slms_quiz']['public'], 'Quizzes should not be publicly queryable.' );
	same( false, $GLOBALS['slms_meta_fields']['slms_quiz']['_slms_quiz_questions']['show_in_rest'], 'Quiz answer keys must never expose through core REST meta.' );
	check( isset( $GLOBALS['slms_meta_fields']['slms_course']['_slms_quiz_id'], $GLOBALS['slms_meta_fields']['slms_course']['_slms_certificate_id'] ), 'Course binding meta should register.' );

	SLMS_Settings::update( array( 'enable_native_quizzes' => true, 'verification_provider' => 'native_quiz', 'enable_native_certificates' => true, 'certificate_provider' => 'native_certificate' ) );
	same( 'native_quiz', SLMS_Verification::provider(), 'Verification facade should route to the native quiz provider.' );
	same( 'native_certificate', SLMS_Certificates::provider(), 'Certificate facade should route to the native engine.' );
	check( isset( $GLOBALS['slms_routes']['simple-lms/v1']['/quizzes'] ), 'Quiz list endpoint should register.' );
	check( isset( $GLOBALS['slms_routes']['simple-lms/v1']['/quizzes/(?P<id>\d+)/submit'] ), 'Quiz submit endpoint should register.' );
	check( isset( $GLOBALS['slms_routes']['simple-lms/v1']['/certificates/(?P<code>[a-f0-9\-]+)/download'] ), 'Certificate download endpoint should register.' );

	// ---- Phase 6: quiz builder CRUD and answer-key stripping ----
	$GLOBALS['slms_users'][1] = array( 'first_name' => 'Test', 'last_name' => 'Learner', 'user_email' => 'learner@example.test' );
	$created = SLMS_REST_API::update_quiz( new WP_REST_Request( array( 'id' => 0, 'title' => 'Safety Verification' ) ) );
	check( ! $created instanceof WP_Error, 'Admin quiz creation should succeed.' );
	$quiz_id = absint( $created->data['id'] );
	same( 'slms_quiz', get_post_type( $quiz_id ), 'Created quiz should use the native CPT.' );

	$questions = array(
		array( 'id' => 'q1', 'type' => 'single_choice', 'prompt' => 'Best PPE?', 'options' => array( array( 'id' => 'a', 'label' => 'Gloves' ), array( 'id' => 'b', 'label' => 'None' ) ), 'correct' => array( 'a' ) ),
		array( 'id' => 'q2', 'type' => 'multi_choice', 'prompt' => 'Select hazards', 'options' => array( array( 'id' => 'a', 'label' => 'Laser' ), array( 'id' => 'b', 'label' => 'Smoke' ), array( 'id' => 'c', 'label' => 'Music' ) ), 'correct' => array( 'a', 'b' ) ),
		array( 'id' => 'q3', 'type' => 'true_false', 'prompt' => 'Lasers emit light', 'correct' => array( 'true' ) ),
		array( 'id' => 'q4', 'type' => 'attestation', 'prompt' => 'I attest completion', 'correct' => array( 'agree' ) ),
	);
	$saved = SLMS_REST_API::update_quiz( new WP_REST_Request( array( 'id' => $quiz_id, 'questions' => $questions, 'course_id' => 1, 'pass_percentage' => 80, 'max_attempts' => 2, 'require_lessons_complete' => true ) ) );
	check( ! $saved instanceof WP_Error, 'Admin quiz save should succeed.' );
	same( 1, $saved->data['course_id'], 'Quiz should bind to the submitted course.' );
	same( $quiz_id, SLMS_Quizzes::quiz_for_course( 1 ), 'Course-to-quiz binding should resolve.' );
	same( 1, SLMS_Quizzes::course_for_quiz( $quiz_id ), 'Quiz-to-course reverse lookup should be synchronized.' );

	$edit_payload = SLMS_REST_API::get_quiz( new WP_REST_Request( array( 'id' => $quiz_id, 'context' => 'edit' ) ) );
	check( ! $edit_payload instanceof WP_Error, 'Editor context should load for admins.' );
	same( array( 'a' ), $edit_payload->data['questions'][0]['correct'], 'Editor context should include answer keys.' );

	$learner_payload = SLMS_REST_API::get_quiz( new WP_REST_Request( array( 'id' => $quiz_id ) ) );
	check( ! $learner_payload instanceof WP_Error, 'Enrolled learners should load the quiz.' );
	foreach ( $learner_payload->data['questions'] as $public_question ) {
		check( ! isset( $public_question['correct'] ), 'Learner payload must strip every correct-answer key.' );
	}
	same( false, $learner_payload->data['locked'], 'Completed courses should unlock the quiz.' );
	same( 2, $learner_payload->data['attempts_remaining'], 'Fresh quizzes should report the full attempt budget.' );

	$GLOBALS['slms_current_user'] = 99;
	$denied_quiz = SLMS_REST_API::get_quiz( new WP_REST_Request( array( 'id' => $quiz_id ) ) );
	check( $denied_quiz instanceof WP_Error && 403 === $denied_quiz->data['status'], 'Unenrolled learners must not read the quiz.' );
	$GLOBALS['slms_current_user'] = 1;

	// ---- Phase 6: server-side grading and attempt audit ----
	$stored_questions = SLMS_Quizzes::questions( $quiz_id );
	$perfect = SLMS_Quizzes::normalize_answers( $stored_questions, array( 'q1' => 'a', 'q2' => array( 'a', 'b' ), 'q3' => 'true', 'q4' => true ) );
	$grade = SLMS_Quizzes::grade( $stored_questions, $perfect, 80 );
	same( 100, $grade['score'], 'Perfect answers should score 100.' );
	same( true, $grade['passed'], 'Perfect answers should pass.' );
	$unsigned = SLMS_Quizzes::normalize_answers( $stored_questions, array( 'q1' => 'a', 'q2' => array( 'a', 'b' ), 'q3' => 'true', 'q4' => false ) );
	$unsigned_grade = SLMS_Quizzes::grade( $stored_questions, $unsigned, 75 );
	same( 75, $unsigned_grade['score'], 'An unsigned attestation should lose its question point.' );
	same( false, $unsigned_grade['passed'], 'An unsigned attestation must block a pass even above the threshold.' );

	$failed = SLMS_REST_API::submit_quiz( new WP_REST_Request( array( 'id' => $quiz_id, 'answers' => array( 'q1' => 'b', 'q2' => array( 'a', 'b' ), 'q3' => 'true', 'q4' => true ) ) ) );
	check( ! $failed instanceof WP_Error, 'A failing attempt should still be accepted and logged.' );
	same( 75, $failed->data['score'], 'Server grading should score the failing attempt.' );
	same( false, $failed->data['passed'], 'Below-threshold attempts must not pass.' );
	same( '', $failed->data['certificate_url'], 'Failing attempts must not issue certificates.' );
	same( 1, $failed->data['attempts_remaining'], 'Attempt budget should decrement.' );
	check( ! SLMS_Progress::is_verified( 1, 1 ), 'Failing attempts must not verify the course.' );
	check( null === SLMS_Certificates::record( 1, 1 ), 'Failing attempts must not issue a certificate record.' );
	$first_attempt = SLMS_Quizzes::attempts( 1, $quiz_id )[0];
	same( array( 'b' ), $first_attempt['answers_snapshot']['q1'], 'Attempt snapshots should capture the submitted answers.' );

	$GLOBALS['slms_actions_run'] = array();
	$passed = SLMS_REST_API::submit_quiz( new WP_REST_Request( array( 'id' => $quiz_id, 'answers' => array( 'q1' => 'a', 'q2' => array( 'a', 'b' ), 'q3' => 'true', 'q4' => true ) ) ) );
	check( ! $passed instanceof WP_Error, 'A passing attempt should succeed.' );
	same( true, $passed->data['passed'], 'Perfect submissions should pass.' );
	same( 0, $passed->data['attempts_remaining'], 'The attempt budget should exhaust.' );
	check( str_contains( $passed->data['certificate_url'], '/certificates/' ), 'Passing attempts should return the native certificate URL.' );
	check( SLMS_Progress::is_verified( 1, 1 ), 'Passing attempts should verify the course.' );
	$verified_record = SLMS_Progress::verified_courses( 1 )[1];
	same( 'native_quiz', $verified_record['provider'], 'Verification records should carry the provider.' );
	same( $passed->data['attempt_id'], $verified_record['reference_id'], 'Verification records should reference the attempt.' );
	$verified_hooks = array_values( array_filter( $GLOBALS['slms_actions_run'], static fn( array $run ): bool => 'simple_lms_course_verified' === $run[0] ) );
	same( 1, count( $verified_hooks ), 'The unified verification action should fire once.' );
	same( 'native_quiz', $verified_hooks[0][1][3]['provider'], 'The verification context should name the provider.' );
	same( 1, $verified_hooks[0][1][3]['user_id'], 'The verification context should carry the user ID.' );
	check( '' !== $verified_hooks[0][1][3]['verified_at'], 'The verification context should carry a timestamp.' );

	$limited = SLMS_REST_API::submit_quiz( new WP_REST_Request( array( 'id' => $quiz_id, 'answers' => array( 'q1' => 'a', 'q2' => array( 'a', 'b' ), 'q3' => 'true', 'q4' => true ) ) ) );
	check( $limited instanceof WP_Error && 'simple_lms_quiz_attempt_limit' === $limited->code, 'Exhausted attempt budgets must be enforced server-side.' );
	same( $first_attempt, SLMS_Quizzes::attempts( 1, $quiz_id )[0], 'Attempt records must stay immutable across later submissions.' );
	same( 2, count( SLMS_Quizzes::attempts( 1, $quiz_id ) ), 'Every submission should append one audit record.' );

	// ---- Phase 6: lesson-completion prerequisite ----
	slms_post( 4, 'slms_course', 'Prerequisite Course' );
	slms_post( 204, 'slms_lesson', 'Locked Lesson' );
	SLMS_Relationships::set_course_lesson_ids( 4, array( 204 ) );
	SLMS_Access::enroll_user( 1, array( 4 ) );
	$prereq = SLMS_REST_API::update_quiz( new WP_REST_Request( array( 'id' => 0, 'title' => 'Prereq Quiz', 'course_id' => 4, 'questions' => array( $questions[0] ), 'pass_percentage' => 80, 'max_attempts' => 0 ) ) );
	$prereq_id = absint( $prereq->data['id'] );
	$locked_submit = SLMS_REST_API::submit_quiz( new WP_REST_Request( array( 'id' => $prereq_id, 'answers' => array( 'q1' => 'a' ) ) ) );
	check( $locked_submit instanceof WP_Error && 'simple_lms_quiz_locked' === $locked_submit->code, 'Incomplete lessons must block quiz submission.' );
	same( true, SLMS_Quizzes::learner_payload( $prereq_id, 1 )['locked'], 'Learner payload should report the locked state.' );
	SLMS_Progress::mark_lesson_complete( 204, 4, 1 );
	same( false, SLMS_Quizzes::learner_payload( $prereq_id, 1 )['locked'], 'Completing the last lesson should unlock the quiz.' );

	// ---- Phase 7: idempotent issuance and frozen snapshots ----
	$record = SLMS_Certificates::record( 1, 1 );
	check( null !== $record, 'The passing attempt should have issued a certificate through the unified hook.' );
	$code = (string) $record['certificate_code'];
	check( 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $code ), 'Certificate codes should be UUIDs.' );
	same( 'Test Learner', $record['student_name'], 'Issuance should freeze the learner name.' );
	same( $code, SLMS_Certificates::issue( 1, 1 )['certificate_code'], 'Re-issuance must be idempotent.' );
	$GLOBALS['slms_posts'][1]->post_title = 'Renamed Course';
	same( '10 Hour Course', SLMS_Certificates::issue( 1, 1 )['course_title'], 'Frozen snapshots must survive course edits.' );
	check( isset( get_option( 'simple_lms_certificate_codes', array() )[ $code ] ), 'The public code index should map the code to its owner.' );
	check( null !== SLMS_Certificates::find_by_code( $code ), 'Valid codes should resolve.' );
	check( null === SLMS_Certificates::find_by_code( 'not-a-code' ), 'Malformed codes must not resolve.' );

	same( true, SLMS_Certificates::can_download( $code, 1 ), 'Owners should download their certificates.' );
	$GLOBALS['slms_admin'] = false;
	same( false, SLMS_Certificates::can_download( $code, 99 ), 'Other learners must not download the certificate.' );
	$GLOBALS['slms_current_user'] = 99;
	$forbidden = SLMS_REST_API::download_certificate( new WP_REST_Request( array( 'code' => $code ) ) );
	check( $forbidden instanceof WP_Error && 403 === $forbidden->data['status'], 'Unauthorized downloads should return 403.' );
	$GLOBALS['slms_current_user'] = 1;
	$GLOBALS['slms_admin'] = true;
	same( true, SLMS_Certificates::can_download( $code, 99 ), 'Administrators may download any certificate.' );
	$missing = SLMS_REST_API::download_certificate( new WP_REST_Request( array( 'code' => '00000000-0000-4000-8000-000000000000' ) ) );
	check( $missing instanceof WP_Error && 404 === $missing->data['status'], 'Unknown codes should return 404.' );

	// ---- Phase 5/7: dual-read certificate ledger ----
	SLMS_Settings::update( array( 'certificate_provider' => 'gravity_pdf' ) );
	SLMS_Progress::mark_course_verified( 2, 555, 1, 'cfg-legacy' );
	$legacy_record = SLMS_Progress::verified_courses( 1 )[2];
	same( 'gravity_forms', $legacy_record['provider'], 'Legacy submissions should record the gravity_forms provider.' );
	same( '555', $legacy_record['reference_id'], 'Legacy submissions should reference the entry ID.' );
	check( null === SLMS_Certificates::record( 2, 1 ), 'The legacy engine must not issue native records.' );
	$legacy_url = SLMS_Providers::certificate_url( 2, 1 );
	check( str_contains( $legacy_url, 'gpdf=1' ) && str_contains( $legacy_url, 'lid=555' ), 'Historical Gravity PDF certificates should stay resolvable.' );
	check( str_contains( SLMS_Providers::certificate_url( 1, 1 ), '/certificates/' ), 'Native certificates must stay resolvable under the legacy engine.' );
	$ledger = SLMS_Shortcodes::certificates();
	check( str_contains( $ledger, '10 Hour Course' ), 'The ledger should show the frozen native certificate title.' );
	check( str_contains( $ledger, '8 Hour Course' ), 'The ledger should aggregate historical Gravity PDF certificates.' );

	// ---- Phase 7: rendering, verification shortcode, auto-placement ----
	$html = SLMS_Certificates::render_html( $record );
	check( str_contains( $html, 'Test Learner' ) && str_contains( $html, '10 Hour Course' ), 'Merge tags should resolve from the frozen snapshot.' );
	check( ! str_contains( $html, '{student_name}' ), 'No unresolved merge tags may remain.' );
	check( ! str_contains( $html, 'display: flex' ) && ! str_contains( $html, 'display: grid' ), 'Certificate layout must stay CSS 2.1 for deterministic PDF output.' );
	$pdf = SLMS_Certificates::render_pdf( $record );
	check( null !== $pdf && str_starts_with( $pdf, '%PDF' ), 'The scoped Dompdf engine should produce a PDF.' );
	check( ! class_exists( 'Dompdf\\Dompdf' ), 'The scoped engine must not declare the global Dompdf namespace.' );
	check( is_dir( wp_upload_dir()['basedir'] . '/simple-lms/dompdf-cache' ), 'Dompdf caches should be redirected to the uploads directory.' );
	check( ! file_exists( SLMS_PLUGIN_DIR . 'dompdf_font_family_cache.php' ), 'Dompdf must not write font caches into the plugin root.' );
	SLMS_Settings::update( array( 'certificate_pdf_enabled' => false ) );
	check( null === SLMS_Certificates::render_pdf( $record ), 'Disabling PDF generation should fall back to HTML.' );
	SLMS_Settings::update( array( 'certificate_pdf_enabled' => true ) );

	$_GET['certificate_code'] = $code;
	$verify_output = SLMS_Shortcodes::verify_certificate();
	check( str_contains( $verify_output, 'Test Learner' ) && str_contains( $verify_output, '10 Hour Course' ), 'Public verification should show name and course.' );
	check( ! str_contains( $verify_output, 'learner@example.test' ), 'Public verification must never expose private user data.' );
	$_GET['certificate_code'] = 'invalid';
	check( str_contains( SLMS_Shortcodes::verify_certificate(), 'No certificate matches' ), 'Invalid codes should report a friendly failure.' );
	unset( $_GET['certificate_code'] );

	$GLOBALS['slms_singular']   = 'slms_course';
	$GLOBALS['slms_queried_id'] = 1;
	$auto = SLMS_Quizzes::filter_course_content( 'Course body.' );
	check( str_contains( $auto, 'data-simple-lms-quiz' ), 'Completed native courses should auto-place the quiz runner.' );
	same( $auto, SLMS_Quizzes::filter_course_content( $auto ), 'Auto-placement must not double-render an existing quiz.' );
	$GLOBALS['slms_singular']   = '';
	$GLOBALS['slms_queried_id'] = 0;
	check( str_contains( SLMS_Shortcodes::quiz( array( 'id' => $quiz_id ) ), 'data-quiz-id="' . $quiz_id . '"' ), 'The quiz shortcode should render the runner container.' );
	check( str_contains( SLMS_Quizzes::verification_url( 1 ), '#simple-lms-quiz' ), 'Native verification URLs should anchor to the quiz.' );

	// ---- Phase 7: template binding and settings additions ----
	$template_id = wp_insert_post( array( 'post_type' => 'slms_certificate', 'post_status' => 'publish', 'post_title' => 'Default Template' ) );
	SLMS_Settings::update( array( 'default_certificate_template_id' => $template_id ) );
	SLMS_Settings::update( array( 'account_page_id' => 322 ) );
	same( $template_id, SLMS_Settings::get( 'default_certificate_template_id' ), 'Partial saves must preserve the default certificate template.' );
	same( $template_id, SLMS_Certificates::template_for_course( 3 ), 'Unassigned courses should fall back to the site default template.' );
	$custom_template = wp_insert_post( array( 'post_type' => 'slms_certificate', 'post_status' => 'publish', 'post_title' => 'Custom Template' ) );
	update_post_meta( 1, '_slms_certificate_id', $custom_template );
	same( $custom_template, SLMS_Certificates::template_for_course( 1 ), 'Course assignments should override the site default.' );
	SLMS_Settings::update( array( 'verification_form_id' => 0 ) );
	same( true, SLMS_Settings::is_configured(), 'Native verification mode must not require Gravity Forms identifiers.' );
	SLMS_Settings::update( array( 'verification_form_id' => 5 ) );

	// ---- Phase 9: PMPro level bindings and reverse lookup ----
	slms_post( 5, 'slms_course', 'Checkout Course' );
	$level_a = (object) array( 'id' => 10, 'name' => 'Course A Level', 'initial_payment' => 185.0, 'billing_amount' => 0, 'cycle_number' => 0, 'cycle_period' => '', 'expiration_number' => 0, 'expiration_period' => '', 'allow_signups' => 1 );
	$level_b = (object) array( 'id' => 11, 'name' => 'Course B Level', 'initial_payment' => 159.0, 'billing_amount' => 0, 'cycle_number' => 0, 'cycle_period' => '', 'expiration_number' => 0, 'expiration_period' => '', 'allow_signups' => 1 );
	$level_bundle = (object) array( 'id' => 12, 'name' => 'Bundle Level', 'initial_payment' => 300.0, 'billing_amount' => 0, 'cycle_number' => 0, 'cycle_period' => '', 'expiration_number' => 0, 'expiration_period' => '', 'allow_signups' => 1 );
	$level_solo = (object) array( 'id' => 13, 'name' => 'Solo Level', 'initial_payment' => 50.0, 'billing_amount' => 0, 'cycle_number' => 0, 'cycle_period' => '', 'expiration_number' => 0, 'expiration_period' => '', 'allow_signups' => 1 );
	$GLOBALS['slms_pmpro_levels'] = array( 10 => $level_a, 11 => $level_b, 12 => $level_bundle, 13 => $level_solo );

	check( SLMS_PMPro::is_active(), 'PMPro stubs should activate the integration.' );
	check( SLMS_PMPro::set_level_course_ids( 10, array( 1 ) ), 'Level A bindings should save.' );
	check( SLMS_PMPro::set_level_course_ids( 11, array( 2 ) ), 'Level B bindings should save.' );
	check( SLMS_PMPro::set_level_course_ids( 12, array( 1, 2 ) ), 'Bundle bindings should save.' );
	check( SLMS_PMPro::set_level_course_ids( 13, array( 5 ) ), 'Solo bindings should save.' );
	same( array( 1 ), SLMS_PMPro::level_course_ids( 10 ), 'Level meta should persist through the PMPro levelmeta API.' );
	same( array( 10, 12 ), SLMS_PMPro::course_level_ids( 1 ), 'Course reverse lookup should aggregate every binding level.' );
	same( array( 11, 12 ), SLMS_PMPro::course_level_ids( 2 ), 'Shared courses should resolve both tiers.' );
	same( array( 13 ), SLMS_PMPro::course_level_ids( 5 ), 'Single-tier courses should resolve one level.' );
	check( SLMS_PMPro::set_level_course_ids( 13, array( 201 ) ), 'Non-course posts should be filtered out of bindings.' );
	same( array(), SLMS_PMPro::level_course_ids( 13 ), 'Invalid bindings should save as an empty list.' );
	SLMS_PMPro::set_level_course_ids( 13, array( 5 ) );

	// Nonce-protected admin save path.
	$_POST['slms_pmpro_course_ids_present'] = '1';
	$_POST['slms_pmpro_level_nonce']        = 'test-nonce';
	$_POST['slms_pmpro_course_ids']         = array( '5', '3' );
	SLMS_PMPro::save_level_settings( 13 );
	same( array( 5, 3 ), SLMS_PMPro::level_course_ids( 13 ), 'The level edit form should save submitted course IDs.' );
	same( array( 13 ), SLMS_PMPro::course_level_ids( 3 ), 'Form saves should synchronize the reverse lookup.' );
	$_POST['slms_pmpro_level_nonce'] = 'bad-nonce';
	SLMS_PMPro::save_level_settings( 13 );
	same( array( 5, 3 ), SLMS_PMPro::level_course_ids( 13 ), 'Invalid nonces must not change bindings.' );
	$_POST['slms_pmpro_level_nonce'] = 'test-nonce';
	$_POST['slms_pmpro_course_ids']  = array( '5' );
	SLMS_PMPro::save_level_settings( 13 );
	unset( $_POST['slms_pmpro_course_ids_present'], $_POST['slms_pmpro_level_nonce'], $_POST['slms_pmpro_course_ids'] );

	// ---- Phase 9: multi-level access resolution and manual overrides ----
	SLMS_Settings::update( array( 'access_method' => 'pmpro' ) );
	SLMS_Access::flush_cache();
	$GLOBALS['slms_pmpro_user_levels'][50] = array( $level_a, $level_b );
	same( array( 1, 2 ), SLMS_Access::accessible_course_ids( 50 ), 'Multiple active levels should union their course bindings.' );
	same( true, SLMS_Access::can_access( 1, 50 ), 'Level A should grant its course.' );
	same( true, SLMS_Access::can_access( 2, 50 ), 'Level B should grant its course simultaneously.' );
	same( false, SLMS_Access::can_access( 5, 50 ), 'Unheld levels must not grant access.' );

	check( SLMS_Access::enroll_user( 50, array( 3 ) ), 'Admins should comp native enrollment under PMPro mode.' );
	same( true, SLMS_Access::can_access( 3, 50 ), 'Manual overrides should grant access by default.' );
	SLMS_Settings::update( array( 'pmpro_allow_manual_enrollment_override' => false ) );
	SLMS_Access::flush_cache();
	same( false, SLMS_Access::can_access( 3, 50 ), 'Disabling overrides must hide manual comps.' );
	same( array( 1, 2 ), SLMS_Access::accessible_course_ids( 50 ), 'Disabled overrides must not leak comps into the accessible list.' );
	SLMS_Settings::update( array( 'pmpro_allow_manual_enrollment_override' => true ) );
	SLMS_Access::flush_cache();
	same( true, SLMS_Access::can_access( 3, 50 ), 'Re-enabled overrides should restore comp access.' );

	// ---- Phase 9: checkout CTA resolution ----
	check( str_contains( SLMS_PMPro::checkout_url( 5 ), 'membership-checkout/?pmpro_level=13' ), 'Single-tier courses should link to the exact level checkout.' );
	check( str_contains( SLMS_PMPro::checkout_url( 1 ), 'membership-levels/' ), 'Multi-tier courses should link to the Levels page.' );
	same( '', SLMS_PMPro::checkout_url( 4 ), 'Unbound courses must not produce a checkout URL.' );
	same( 'Enroll Now', SLMS_PMPro::checkout_cta_label(), 'The default CTA label should be Enroll Now.' );
	$GLOBALS['slms_current_user'] = 99;
	$catalog = SLMS_Shortcodes::courses();
	check( str_contains( $catalog, 'membership-checkout/?pmpro_level=13' ) && str_contains( $catalog, 'Enroll Now' ), 'Locked catalog cards should render the PMPro checkout CTA.' );
	$GLOBALS['slms_current_user'] = 1;

	// ---- Phase 9: enrollment lifecycle sync ----
	$GLOBALS['slms_actions_run'] = array();
	SLMS_PMPro::handle_level_changes( array( 50 => array( $level_a ) ) );
	$enrolled_hooks = array_values( array_filter( $GLOBALS['slms_actions_run'], static fn( array $run ): bool => 'simple_lms_user_enrolled' === $run[0] ) );
	$unenrolled_hooks = array_values( array_filter( $GLOBALS['slms_actions_run'], static fn( array $run ): bool => 'simple_lms_user_unenrolled' === $run[0] ) );
	same( 1, count( $enrolled_hooks ), 'Only newly granted courses should fire the enrollment hook.' );
	same( 2, $enrolled_hooks[0][1][1], 'The enrollment hook should name the newly granted course.' );
	same( 'pmpro', $enrolled_hooks[0][1][2]['source'], 'The enrollment context should name PMPro as the source.' );
	same( array( 10, 11 ), $enrolled_hooks[0][1][2]['level_ids'], 'The enrollment context should carry the active level IDs.' );
	same( 0, count( $unenrolled_hooks ), 'Adding a level must not unenroll anything.' );
	check( ! in_array( 2, SLMS_Access::enrolled_course_ids( 50 ), true ), 'Dynamic mode must not mirror checkout into native enrollment.' );

	SLMS_Settings::update( array( 'pmpro_sync_native_enrollment' => true ) );
	$GLOBALS['slms_pmpro_user_levels'][51] = array( $level_solo );
	SLMS_PMPro::handle_level_changes( array( 51 => array() ) );
	same( array( 5 ), SLMS_Access::enrolled_course_ids( 51 ), 'Mirroring enabled should write native enrollment on checkout.' );
	SLMS_Settings::update( array( 'pmpro_sync_native_enrollment' => false ) );

	$GLOBALS['slms_pmpro_user_levels'][50] = array( $level_b );
	$GLOBALS['slms_actions_run'] = array();
	SLMS_PMPro::handle_level_changes( array( 50 => array( $level_a, $level_b ) ) );
	$revoked = array_values( array_filter( $GLOBALS['slms_actions_run'], static fn( array $run ): bool => 'simple_lms_user_unenrolled' === $run[0] ) );
	same( 1, count( $revoked ), 'Canceling a level should fire one unenrollment hook.' );
	same( 1, $revoked[0][1][1], 'The unenrollment hook should name the revoked course.' );
	same( false, SLMS_Access::can_access( 1, 50 ), 'Revoked levels must lock their courses again.' );
	same( true, SLMS_Access::can_access( 2, 50 ), 'The remaining level must keep its course unlocked.' );

	$GLOBALS['slms_pmpro_user_levels'][52] = array( $level_a, $level_bundle );
	$GLOBALS['slms_actions_run'] = array();
	$GLOBALS['slms_pmpro_user_levels'][52] = array( $level_bundle );
	SLMS_PMPro::handle_level_changes( array( 52 => array( $level_a, $level_bundle ) ) );
	$still_covered = array_values( array_filter( $GLOBALS['slms_actions_run'], static fn( array $run ): bool => 'simple_lms_user_unenrolled' === $run[0] ) );
	same( 0, count( $still_covered ), 'Courses covered by another active level must not be unenrolled.' );

	// ---- Phase 9: reverse lookup cleanup on unbind and delete ----
	SLMS_PMPro::set_level_course_ids( 12, array() );
	same( array( 10 ), SLMS_PMPro::course_level_ids( 1 ), 'Unbinding a level should prune the reverse lookup.' );
	same( array( 11 ), SLMS_PMPro::course_level_ids( 2 ), 'Unbinding must preserve other levels.' );
	unset( $GLOBALS['slms_pmpro_levels'][10], $GLOBALS['slms_pmpro_level_meta'][10] );
	SLMS_PMPro::delete_level( 10 );
	same( '', get_post_meta( 1, SLMS_PMPro::COURSE_LEVEL_META, true ), 'Deleting the last binding level should remove the reverse meta.' );
	same( array( 11 ), SLMS_PMPro::course_level_ids( 2 ), 'Level deletion must not disturb unrelated courses.' );
	same( array( 13 ), SLMS_PMPro::course_level_ids( 5 ), 'Level deletion must preserve solo bindings.' );

	// ---- Phase 9: groups, REST surface, and confirmation ----
	$GLOBALS['slms_pmpro_groups'] = array( array( 'id' => 7, 'name' => 'Courses', 'allow_multiple_selections' => 1 ) );
	$GLOBALS['slms_pmpro_levels_groups'] = array( array( 'level' => 11, 'group' => 7 ) );
	same( true, SLMS_PMPro::multi_select_group_ready(), 'A multi-select group should be detected.' );
	same( 'Courses', SLMS_PMPro::group_for_level( 11 )['name'], 'Grouped levels should resolve their group.' );
	check( null === SLMS_PMPro::group_for_level( 12 ), 'Ungrouped levels should resolve null.' );

	SLMS_REST_API::register_routes();
	check( isset( $GLOBALS['slms_routes']['simple-lms/v1']['/pmpro/levels'] ), 'The PMPro levels endpoint should register.' );
	$levels_response = SLMS_REST_API::pmpro_levels();
	same( true, $levels_response->data['active'], 'The levels endpoint should report PMPro active.' );
	same( 3, count( $levels_response->data['levels'] ), 'The levels endpoint should list remaining levels.' );
	$settings_response = SLMS_REST_API::get_settings();
	same( true, $settings_response->data['status']['pmpro_active'], 'System status should report pmpro_active.' );
	same( 3, $settings_response->data['status']['pmpro_level_count'], 'System status should count levels.' );
	same( true, $settings_response->data['status']['pmpro_multi_select_group_ready'], 'System status should report group readiness.' );
	check( ! empty( $settings_response->data['meta']['pmpro_levels'] ), 'Settings meta should expose pmpro_levels.' );

	$confirmation = SLMS_PMPro::confirmation_courses( 'Thanks!', (object) array( 'membership_level_id' => 13 ) );
	check( str_contains( $confirmation, 'Start Your Course' ) && str_contains( $confirmation, 'Checkout Course' ), 'Confirmation should link every course unlocked by the purchased level.' );
	SLMS_Settings::update( array( 'pmpro_show_course_links_on_confirmation' => false ) );
	same( 'Thanks!', SLMS_PMPro::confirmation_courses( 'Thanks!', (object) array( 'membership_level_id' => 13 ) ), 'Disabling confirmation links must leave the message untouched.' );
	SLMS_Settings::update( array( 'pmpro_show_course_links_on_confirmation' => true ) );

	// ---- Phase 9: settings defaults and sanitization ----
	$pmpro_defaults = SLMS_Settings::defaults();
	same( false, $pmpro_defaults['pmpro_sync_native_enrollment'], 'Native mirroring should default off (dynamic access recommended).' );
	same( true, $pmpro_defaults['pmpro_show_course_links_on_confirmation'], 'Confirmation links should default on.' );
	same( true, $pmpro_defaults['pmpro_allow_manual_enrollment_override'], 'Manual comps should default on.' );
	SLMS_Settings::update( array( 'pmpro_default_checkout_cta_label' => '' ) );
	same( 'Enroll Now', SLMS_Settings::get( 'pmpro_default_checkout_cta_label' ), 'Empty CTA labels should fall back to the default.' );
	SLMS_Settings::update( array( 'pmpro_default_checkout_cta_label' => 'Buy this course' ) );
	same( 'Buy this course', SLMS_PMPro::checkout_cta_label(), 'Custom CTA labels should apply.' );
	SLMS_Settings::update( array( 'pmpro_default_checkout_cta_label' => 'Enroll Now' ) );

	// ---- Phase 10: 90-day expiration guard and purchase history ----
	// Fixed test "now" is 2026-11-26 12:00:00 (current_time stub).
	$expired_level = clone $level_b;
	$expired_level->enddate = strtotime( '2026-11-25 12:00:00' );
	$active_level = clone $level_solo;
	$active_level->enddate = strtotime( '2026-12-26 12:00:00' );
	$lifetime_level = clone $level_solo;
	$lifetime_level->id = 14;
	$lifetime_level->enddate = '0000-00-00 00:00:00';
	check( SLMS_PMPro::level_is_expired( $expired_level ), 'A past enddate must count as expired even while status is active.' );
	check( ! SLMS_PMPro::level_is_expired( $active_level ), 'A future enddate must stay active.' );
	check( ! SLMS_PMPro::level_is_expired( $lifetime_level ), 'Zero enddates must never expire.' );
	check( SLMS_PMPro::level_is_expired( (object) array( 'id' => 11, 'enddate' => '2026-11-25 12:00:00' ) ), 'String enddates should be compared in the site-local frame.' );
	$GLOBALS['slms_pmpro_user_levels'][60] = array( $expired_level, $active_level );
	SLMS_Access::flush_cache();
	same( array( 13 ), SLMS_PMPro::user_level_ids( 60 ), 'Expired levels must be excluded from the active level list.' );
	same( array( 5 ), SLMS_Access::accessible_course_ids( 60 ), 'Expired levels must not unlock their courses.' );
	same( false, SLMS_Access::can_access( 2, 60 ), 'The expired level\'s course must stay locked.' );
	same( true, SLMS_Access::can_access( 5, 60 ), 'The active level\'s course must stay unlocked.' );

	$GLOBALS['slms_pmpro_orders'] = array(
		array( 'id' => 901, 'code' => 'SLMSGF101', 'user_id' => 60, 'membership_id' => 13, 'subtotal' => 50.0, 'total' => 50.0, 'status' => 'success', 'timestamp' => '2026-11-20 10:00:00', 'payment_transaction_id' => 'pi_101' ),
		array( 'id' => 902, 'code' => 'SLMSGF102', 'user_id' => 60, 'membership_id' => 11, 'subtotal' => 159.0, 'total' => 143.10, 'status' => 'success', 'timestamp' => '2026-07-01 09:00:00', 'payment_transaction_id' => 'pi_102' ),
		array( 'id' => 903, 'code' => 'OTHER', 'user_id' => 61, 'membership_id' => 11, 'subtotal' => 159.0, 'total' => 159.0, 'status' => 'success', 'timestamp' => '2026-11-01 09:00:00', 'payment_transaction_id' => 'pi_103' ),
	);
	$GLOBALS['slms_pmpro_codes'] = array( array( 'id' => 5, 'code' => 'HALFOFFCLASS' ) );
	$GLOBALS['slms_pmpro_code_uses'] = array( array( 'code_id' => 5, 'user_id' => 60, 'order_id' => 902, 'timestamp' => '2026-07-01 09:00:00' ) );
	$history = SLMS_PMPro::order_history( 60 );
	same( 2, count( $history ), 'Order history should include only the student\'s orders.' );
	same( 'SLMSGF101', $history[0]['code'], 'Order history should sort newest first.' );
	same( 'active', $history[0]['access_status'], 'Recent purchases should show active access.' );
	same( '2027-02-18 10:00:00', $history[0]['expires'], 'Access expiration should be purchase + 90 days.' );
	same( 'expired', $history[1]['access_status'], 'Old purchases should show expired access.' );
	same( 'HALFOFFCLASS', $history[1]['coupon'], 'Order history should surface the coupon used.' );
	same( 143.10, $history[1]['total'], 'Order history should show the actual amount paid.' );
	check( in_array( 'Checkout Course', $history[0]['course_titles'], true ), 'Order history should resolve linked course titles.' );
	same( array(), SLMS_PMPro::order_history( 0 ), 'Guests must not see order history.' );

	$GLOBALS['slms_current_user'] = 60;
	$account_html = SLMS_Shortcodes::account();
	check( str_contains( $account_html, 'simple-lms-orders-table' ), 'The PMPro account tab should render the order ledger.' );
	check( str_contains( $account_html, 'SLMSGF101' ) && str_contains( $account_html, 'HALFOFFCLASS' ), 'The ledger should show order codes and coupons.' );
	check( str_contains( $account_html, 'simple-lms-badge--active' ) && str_contains( $account_html, 'simple-lms-badge--expired' ), 'The ledger should badge active and expired access.' );
	$GLOBALS['slms_current_user'] = 1;
	$GLOBALS['slms_pmpro_orders'] = array();
	$GLOBALS['slms_pmpro_code_uses'] = array();

	// Restore shared state for any later assertions.
	SLMS_Settings::update( array( 'access_method' => 'native' ) );
	SLMS_Access::flush_cache();
	$GLOBALS['slms_pmpro_user_levels'] = array();

	// ---- Phase 10A: state normalization ----
	same( 'GA', SLMS_Certificate_Renderer::normalize_state( 'Georgia' ), 'Full state names should normalize.' );
	same( 'GA', SLMS_Certificate_Renderer::normalize_state( 'ga' ), 'Lowercase codes should normalize.' );
	same( 'GA', SLMS_Certificate_Renderer::normalize_state( ' GA ' ), 'Whitespace should be trimmed.' );
	same( 'TX', SLMS_Certificate_Renderer::normalize_state( 'texas' ), 'Legacy lowercase full names should normalize.' );
	same( 'NC', SLMS_Certificate_Renderer::normalize_state( 'North Carolina' ), 'Multi-word state names should normalize.' );
	same( '', SLMS_Certificate_Renderer::normalize_state( 'Madison' ), 'Unknown values must fall back to the Base Certificate.' );
	same( '', SLMS_Certificate_Renderer::normalize_state( '' ), 'Empty state input should stay empty.' );

	// ---- Phase 10A: design sanitization ----
	$raw_design = SLMS_Certificate_Renderer::default_design();
	$raw_design['page']['size'] = 'tabloid';
	$raw_design['page']['margins']['top'] = 9999;
	$raw_design['page']['border_color'] = 'javascript:alert(1)';
	$raw_design['blocks'][] = array( 'id' => 'evil', 'type' => 'script', 'text' => '<script>alert(1)</script>' );
	$raw_design['blocks'][1]['text'] = 'Title <script>alert(1)</script><b onclick="x">bold</b>';
	$clean_design = SLMS_Certificate_Renderer::sanitize_design( $raw_design );
	same( 'letter', $clean_design['page']['size'], 'Unknown paper sizes should fall back to letter.' );
	same( 200, $clean_design['page']['margins']['top'], 'Margins should clamp to 200pt.' );
	same( '#1e293b', $clean_design['page']['border_color'], 'Invalid colors should fall back to the default.' );
	check( ! in_array( 'script', array_column( $clean_design['blocks'], 'type' ), true ), 'Unknown block types must be dropped.' );
	check( ! str_contains( $clean_design['blocks'][1]['text'], '<script>' ), 'Script tags must be stripped from visual text.' );
	check( str_contains( $clean_design['blocks'][1]['text'], '<b>' ) && ! str_contains( $clean_design['blocks'][1]['text'], 'onclick' ), 'Allowlisted bold survives without attributes.' );
	same( '<b>ok</b>', SLMS_Certificate_Renderer::sanitize_text( '<b class="x">ok</b><iframe src="x"></iframe>' ), 'The visual allowlist keeps b/strong/i/em/br only.' );

	// ---- Phase 10A: Base vs. State Override resolution ----
	$presets = SLMS_Certificate_Renderer::presets();
	$ten_preset = null;
	foreach ( $presets as $preset ) {
		if ( 'laser-aesthetics-ten' === $preset['id'] ) {
			$ten_preset = $preset['design'];
		}
	}
	check( null !== $ten_preset, 'The Laser Aesthetics 10-hour preset should exist.' );
	$base_context = SLMS_Certificate_Renderer::build_context( 1, 1, array( 'student_name' => 'Jane Doe', 'student_state' => 'MN' ) );
	$mn = SLMS_Certificate_Renderer::render_html( $ten_preset, $base_context );
	$ga = SLMS_Certificate_Renderer::render_html( $ten_preset, array_merge( $base_context, array( 'student_state' => 'GA', 'student_state_name' => 'Georgia' ) ) );
	$tx = SLMS_Certificate_Renderer::render_html( $ten_preset, array_merge( $base_context, array( 'student_state' => 'TX', 'student_state_name' => 'Texas' ) ) );
	$nc = SLMS_Certificate_Renderer::render_html( $ten_preset, array_merge( $base_context, array( 'student_state' => 'NC', 'student_state_name' => 'North Carolina' ) ) );
	same( $mn['html'], $ga['html'], 'MN and GA must receive identical Base Certificate output.' );
	check( str_contains( $mn['html'], 'meet or exceed national standards' ), 'Base states should render the base verbiage.' );
	check( str_contains( $tx['html'], '16 Texas Administrative Code 118.35' ), 'TX should render the Texas compliance line.' );
	check( str_contains( $nc['html'], 'North Carolina General Statues' ), 'NC should render the North Carolina compliance line.' );
	check( ! str_contains( $mn['html'], '16 Texas Administrative Code' ), 'Base output must not contain override text.' );
	same( array(), $mn['matched_overrides'], 'Base matches should report no overrides.' );
	same( array( 'Texas (TX)' ), $tx['matched_overrides'], 'The preview trace should name the matched override.' );
	same( 'TX', $tx['matched_state'], 'The matched state should be normalized.' );
	check( str_contains( $mn['html'], 'ten (10) hours of continuing education' ), 'The AALP base line must match the live config wording verbatim (word + numeral).' );
	check( str_contains( $tx['html'], 'ten (10) hours of continuing education as required by 16 Texas' ), 'The TX override must keep the verbatim hour wording.' );
	check( str_contains( $mn['html'], 'slms-cert-recipient" style="text-transform: uppercase;' ), 'The AALP recipient name must render uppercase like the source h3.' );

	// Empty base_text omission: no wrapper markup or gap for non-override states.
	$empty_base = SLMS_Certificate_Renderer::default_design();
	$empty_base['blocks'][3]['state_overrides'] = array(
		array( 'id' => 'ovr_tx', 'label' => 'Texas', 'states' => array( 'TX' ), 'text' => 'Texas extra line' ),
	);
	$mn_empty = SLMS_Certificate_Renderer::render_html( $empty_base, $base_context );
	$tx_empty = SLMS_Certificate_Renderer::render_html( $empty_base, array_merge( $base_context, array( 'student_state' => 'TX' ) ) );
	check( ! str_contains( $mn_empty['html'], 'slms-cert-state-text' ), 'Empty base_text must emit zero wrapper markup.' );
	check( str_contains( $tx_empty['html'], 'Texas extra line' ), 'Override states should still render their lines.' );

	// Per-block states filter.
	$filtered = SLMS_Certificate_Renderer::default_design();
	$filtered['blocks'][] = array( 'id' => 'ga_seal', 'type' => 'text', 'text' => 'Georgia seal line', 'font_size_pt' => 10, 'align' => 'center', 'states' => array( 'GA' ) );
	$ga_filtered = SLMS_Certificate_Renderer::render_html( $filtered, array_merge( $base_context, array( 'student_state' => 'GA' ) ) );
	$mn_filtered = SLMS_Certificate_Renderer::render_html( $filtered, $base_context );
	check( str_contains( $ga_filtered['html'], 'Georgia seal line' ), 'State-filtered blocks should render for their state.' );
	check( ! str_contains( $mn_filtered['html'], 'Georgia seal line' ), 'State-filtered blocks must hide for other states.' );

	// Merge-tag escaping and visual formatting.
	$evil_context = array_merge( $base_context, array( 'student_name' => '<script>alert(1)</script>' ) );
	$evil = SLMS_Certificate_Renderer::render_html( $ten_preset, $evil_context );
	check( ! str_contains( $evil['html'], '<script>alert(1)</script>' ), 'Merge-tag values must be HTML-escaped.' );
	check( str_contains( $evil['html'], '&lt;script&gt;' ), 'Escaped merge values should render as text.' );
	$formatted = SLMS_Certificate_Renderer::format_text( '**bold** and *italic* and {student_name}', array( 'student_name' => 'Jane' ) );
	check( str_contains( $formatted, '<strong>bold</strong>' ) && str_contains( $formatted, '<em>italic</em>' ) && str_contains( $formatted, 'Jane' ), 'Visual formatting markers should compile.' );

	// Backgrounds render as a full-page <img> (Dompdf skips SVG CSS backgrounds).
	$bg_design = SLMS_Certificate_Renderer::sanitize_design( array_replace_recursive( $ten_preset, array( 'page' => array( 'background_attachment_id' => 9 ) ) ) );
	$bg_html = SLMS_Certificate_Renderer::render_html( $bg_design, $base_context )['html'];
	check( str_contains( $bg_html, 'slms-cert-bg' ) && str_contains( $bg_html, 'attachment-9.png' ), 'Background attachments should render as a positioned image.' );
	check( ! str_contains( $bg_html, 'background-image' ), 'SVG-unsafe CSS background-image must not be used.' );

	// ---- Phase 10A: student state resolution ----
	update_user_meta( 70, 'pmpro_bstate', 'georgia' );
	same( 'GA', SLMS_Certificate_Renderer::student_state( 70 ), 'PMPro billing state should be the fallback source.' );
	update_user_meta( 70, SLMS_Certificate_Renderer::STATE_META, 'TX' );
	same( 'TX', SLMS_Certificate_Renderer::student_state( 70 ), 'The confirmed state meta must win over PMPro billing.' );
	$state_response = SLMS_REST_API::update_student_state( new WP_REST_Request( array( 'state' => 'north carolina' ) ) );
	same( 'NC', $state_response->data['student_state'], 'The state endpoint should normalize full names.' );
	same( 'NC', get_user_meta( 1, SLMS_Certificate_Renderer::STATE_META, true ), 'The confirmed state should persist to user meta.' );
	$bad_state = SLMS_REST_API::update_student_state( new WP_REST_Request( array( 'state' => 'Atlantis' ) ) );
	check( $bad_state instanceof WP_Error && 400 === $bad_state->data['status'], 'Invalid states must be rejected.' );

	// ---- Phase 10A: frozen issuance snapshot ----
	SLMS_Settings::update( array( 'enable_native_certificates' => true, 'certificate_provider' => 'native_certificate' ) );
	slms_post( 40, 'slms_course', 'Phase 10A CE Course' );
	slms_post( 41, 'slms_certificate', 'Phase 10A Template' );
	update_post_meta( 40, '_slms_certificate_id', 41 );
	update_post_meta( 40, SLMS_Certificate_Renderer::CREDIT_META, '10' );
	update_post_meta( 41, SLMS_Certificate_Renderer::DESIGN_META, $ten_preset );
	$GLOBALS['slms_users'][71] = array( 'first_name' => 'Tina', 'last_name' => 'Texas' );
	update_user_meta( 71, SLMS_Certificate_Renderer::STATE_META, 'TX' );
	$issued = SLMS_Certificates::issue( 40, 71 );
	check( null !== $issued, 'Design-backed issuance should succeed.' );
	same( 'TX', $issued['student_state'], 'Issuance should freeze the resolved state.' );
	same( '10', $issued['course_credit_hours'], 'Issuance should freeze credit hours.' );
	check( str_contains( $issued['html'], '16 Texas Administrative Code 118.35' ), 'The frozen snapshot should contain the TX override.' );
	same( array( 'Texas (TX)' ), $issued['matched_overrides'], 'The snapshot should record the matched variant.' );
	$frozen_html = SLMS_Certificates::render_html( $issued );

	// Edit the Texas override AFTER issuance; the issued record must not change.
	$edited_design = $ten_preset;
	foreach ( $edited_design['blocks'] as &$edited_block ) {
		if ( 'state_text' === $edited_block['type'] ) {
			$edited_block['state_overrides'][0]['text'] = 'REVISED TEXAS WORDING';
		}
	}
	unset( $edited_block );
	update_post_meta( 41, SLMS_Certificate_Renderer::DESIGN_META, $edited_design );
	same( $frozen_html, SLMS_Certificates::render_html( $issued ), 'Template edits must never alter an issued certificate.' );
	check( ! str_contains( SLMS_Certificates::render_html( $issued ), 'REVISED TEXAS WORDING' ), 'The frozen snapshot must exclude later edits.' );
	$GLOBALS['slms_users'][72] = array( 'first_name' => 'New', 'last_name' => 'Learner' );
	update_user_meta( 72, SLMS_Certificate_Renderer::STATE_META, 'TX' );
	$new_issue = SLMS_Certificates::issue( 40, 72 );
	check( str_contains( $new_issue['html'], 'REVISED TEXAS WORDING' ), 'New issuances should pick up the edited override.' );

	// ---- Phase 10A: REST builder CRUD ----
	$create_response = SLMS_REST_API::update_certificate_template( new WP_REST_Request( array(
		'id'               => 0,
		'title'            => 'Builder Template',
		'design'           => $ten_preset,
		'bound_course_ids' => array( 40 ),
		'is_default'       => true,
	) ) );
	check( ! $create_response instanceof WP_Error, 'Template creation should succeed.' );
	$builder_id = $create_response->data['id'];
	check( $builder_id > 0, 'Creation should return a real post ID.' );
	check( SLMS_Certificate_Renderer::has_design( $builder_id ), 'The design meta should persist.' );
	same( $builder_id, absint( get_post_meta( 40, '_slms_certificate_id', true ) ), 'Course bindings should update on save.' );
	same( $builder_id, absint( SLMS_Settings::get( 'default_certificate_template_id' ) ), 'Site Default should update the settings store.' );
	$list = SLMS_REST_API::certificate_templates();
	$listed = null;
	foreach ( $list->data['certificates'] as $item ) {
		if ( $item['id'] === $builder_id ) {
			$listed = $item;
		}
	}
	check( null !== $listed, 'The list endpoint should include the new template.' );
	same( 2, $listed['state_override_count'], 'The list should count TX + NC overrides.' );
	same( array( 40 ), $listed['bound_course_ids'], 'The list should report bound courses.' );
	check( $listed['is_default'], 'The list should flag the site default.' );
	$get_one = SLMS_REST_API::get_certificate_template( new WP_REST_Request( array( 'id' => $builder_id ) ) );
	check( ! empty( $get_one->data['merge_tags'] ) && ! empty( $get_one->data['states'] ) && ! empty( $get_one->data['fonts'] ) && ! empty( $get_one->data['presets'] ), 'Builder metadata should ship merge tags, states, fonts, and presets.' );
	$unbind = SLMS_REST_API::update_certificate_template( new WP_REST_Request( array( 'id' => $builder_id, 'bound_course_ids' => array(), 'is_default' => false ) ) );
	same( 0, absint( get_post_meta( 40, '_slms_certificate_id', true ) ), 'Removing a binding should clear the course meta.' );
	same( 0, absint( SLMS_Settings::get( 'default_certificate_template_id' ) ), 'Unsetting Site Default should clear the setting.' );

	// ---- Phase 10A: preview authorization + output ----
	$preview_route = $GLOBALS['slms_routes']['simple-lms/v1']['/certificates/(?P<id>\d+)/preview'];
	$GLOBALS['slms_admin'] = false;
	check( false === ( $preview_route['permission_callback'] )(), 'Non-admins must get 403 on preview.' );
	$GLOBALS['slms_admin'] = true;
	check( true === ( $preview_route['permission_callback'] )(), 'Admins may preview.' );
	$preview_mn = SLMS_REST_API::preview_certificate( new WP_REST_Request( array(
		'id'              => 0,
		'format'          => 'html',
		'design'          => $ten_preset,
		'preview_context' => array( 'student_state' => 'MN', 'student_name' => 'Preview Student' ),
	) ) );
	check( str_contains( $preview_mn->data['html'], 'meet or exceed national standards' ), 'HTML preview should render the Base variant for MN.' );
	same( array(), $preview_mn->data['matched_overrides'], 'MN preview should trace no overrides.' );
	$preview_tx = SLMS_REST_API::preview_certificate( new WP_REST_Request( array(
		'id'              => 0,
		'format'          => 'html',
		'design'          => $ten_preset,
		'preview_context' => array( 'student_state' => 'TX' ),
	) ) );
	check( str_contains( $preview_tx->data['html'], '16 Texas Administrative Code' ), 'HTML preview should render the TX override.' );

	$pdf_mn = SLMS_REST_API::preview_certificate( new WP_REST_Request( array(
		'id'              => 0,
		'format'          => 'pdf',
		'design'          => $ten_preset,
		'preview_context' => array( 'student_state' => 'MN' ),
	) ) );
	if ( $pdf_mn instanceof WP_Error ) {
		check( ! file_exists( SLMS_PLUGIN_DIR . 'lib/vendor/autoload.php' ), 'PDF preview must succeed when the scoped engine is bundled.' );
		check( 'simple_lms_preview_pdf_unavailable' === $pdf_mn->code, 'PDF preview may only fail when the scoped engine is absent.' );
	} else {
		check( str_starts_with( (string) base64_decode( $pdf_mn->data['pdf_base64'] ), '%PDF-' ), 'Base (MN) preview must be a real PDF.' );
		check( str_contains( (string) base64_decode( $pdf_mn->data['pdf_base64'] ), 'Lora' ), 'The AALP preset PDF must embed the bundled Lora font.' );
		$pdf_tx = SLMS_REST_API::preview_certificate( new WP_REST_Request( array(
			'id'              => 0,
			'format'          => 'pdf',
			'design'          => $ten_preset,
			'preview_context' => array( 'student_state' => 'TX' ),
		) ) );
		check( str_starts_with( (string) base64_decode( $pdf_tx->data['pdf_base64'] ), '%PDF-' ), 'Override (TX) preview must be a real PDF.' );
		$tx_pdf_bytes = (string) base64_decode( $pdf_tx->data['pdf_base64'] );
		same( 1, preg_match_all( '/\/Type\s*\/Page[^s]/', $tx_pdf_bytes ), 'The TX override must fit on a single page (signatures never push to page 2).' );
		$mn_pdf_bytes = (string) base64_decode( $pdf_mn->data['pdf_base64'] );
		same( 1, preg_match_all( '/\/Type\s*\/Page[^s]/', $mn_pdf_bytes ), 'The Base Certificate must fit on a single page.' );
		check( is_dir( sys_get_temp_dir() . '/slms-test-uploads/simple-lms/dompdf-cache' ), 'Dompdf caches must write strictly under uploads/simple-lms/dompdf-cache.' );
		$issued_pdf = SLMS_Certificates::render_pdf( $issued );
		check( null !== $issued_pdf && str_starts_with( $issued_pdf, '%PDF-' ), 'Issued certificates should render through the frozen design.' );
	}

	// ---- Phase 10B: completion email + certificate PDF attachment ----
	$GLOBALS['slms_mails']         = array();
	$GLOBALS['slms_deleted_files'] = array();
	$GLOBALS['slms_mail_result']   = true;
	SLMS_Notifications::init();
	SLMS_Settings::update( array(
		'enable_native_certificates' => true,
		'certificate_provider'       => 'native_certificate',
		'completion_email_bcc'       => 'Admin Copy <admin@example.test>, not-an-email',
	) );

	same( 'Your Certificate of Completion — {course_title}', SLMS_Settings::defaults()['completion_email_subject'], 'Completion subject should default to the requested copy.' );
	check( SLMS_Settings::defaults()['completion_email_enabled'] && SLMS_Settings::defaults()['completion_email_attach_pdf'], 'Completion email + PDF attach should default on.' );
	same( array( 'admin@example.test' ), SLMS_Notifications::bcc_recipients(), 'Bcc settings should sanitize per address and drop raw-name entries.' );
	$dirty_body_save = SLMS_Settings::update( array( 'completion_email_body' => '<p>Body</p><script>alert(1)</script><a href="javascript:alert(1)">x</a><a href="https://ok.test">ok</a>' ) );
	check( ! str_contains( $dirty_body_save['completion_email_body'], '<script>' ), 'Completion email body must strip scripts.' );
	check( ! str_contains( $dirty_body_save['completion_email_body'], 'javascript:' ), 'Completion email body links must reject unsafe protocols.' );
	check( str_contains( $dirty_body_save['completion_email_body'], '<a href="https://ok.test">ok</a>' ), 'Safe body links must survive sanitization.' );
	// Restore the default copy so the send-path assertions below exercise the
	// merge-tag template rather than this sanitization fixture.
	SLMS_Settings::update( array( 'completion_email_body' => SLMS_Settings::defaults()['completion_email_body'] ) );

	slms_post( 42, 'slms_course', 'Completion Email Course' );
	update_post_meta( 42, SLMS_Certificate_Renderer::CREDIT_META, '10' );
	update_post_meta( 42, '_slms_certificate_id', 41 );
	$GLOBALS['slms_users'][73] = array( 'first_name' => 'Wendy', 'last_name' => 'Winner', 'user_email' => 'wendy@example.test' );
	update_user_meta( 73, SLMS_Certificate_Renderer::STATE_META, 'MN' );
	$before_issue_mails = count( $GLOBALS['slms_mails'] );
	$issued_10b = SLMS_Certificates::issue( 42, 73 );
	check( null !== $issued_10b, 'Phase 10B issuance should succeed.' );
	$tmp_dir = sys_get_temp_dir() . '/slms-test-uploads/simple-lms/tmp';
	check( is_file( $tmp_dir . '/index.php' ) && is_file( $tmp_dir . '/.htaccess' ), 'The temp PDF directory must ship index.php and a Deny-from-all .htaccess.' );
	same( $before_issue_mails + 1, count( $GLOBALS['slms_mails'] ), 'Issuing a certificate should send exactly one completion email.' );
	$mail = $GLOBALS['slms_mails'][0];
	same( 'wendy@example.test', $mail['to'], 'The completion email should go to the learner.' );
	same( 'Your Certificate of Completion — Completion Email Course', $mail['subject'], 'The subject merge tag should interpolate.' );
	check( str_contains( $mail['message'], 'Wendy' ) && str_contains( $mail['message'], 'Completion Email Course' ), 'Body merge tags should interpolate.' );
	check( str_contains( $mail['message'], (string) $issued_10b['certificate_code'] ), 'The body should carry the certificate code.' );
	check( str_contains( implode( '|', $mail['headers'] ), 'Content-Type: text/html; charset=UTF-8' ), 'The email should send as UTF-8 HTML.' );
	check( in_array( 'Bcc: admin@example.test', $mail['headers'], true ), 'Sanitized admin Bcc header should be present.' );
	same( 1, count( $mail['attachments'] ), 'A PDF should be attached.' );
	same( '%PDF-', substr( $mail['attachment_bytes'][0], 0, 5 ), 'The attached file must be a real PDF at send time.' );
	check( (bool) preg_match( '/^Wendy-Winner-Completion-Email-Course-[A-Za-z]+-\d+\w{2}-\d{4}-[a-f0-9]{8}\.pdf$/', basename( $mail['attachments'][0] ) ), 'The filename should follow the Gravity PDF {First}-{Last}-{Course}-{Date} convention.' );
	check( ! is_file( $mail['attachments'][0] ), 'The temp PDF must be deleted immediately after wp_mail().' );
	check( in_array( $mail['attachments'][0], $GLOBALS['slms_deleted_files'], true ), 'Cleanup should go through wp_delete_file().' );

	// Idempotent re-issue sends no second email.
	SLMS_Certificates::issue( 42, 73 );
	same( $before_issue_mails + 1, count( $GLOBALS['slms_mails'] ), 'Idempotent re-checks must never double-send.' );

	// Temp PDF is cleaned up even when wp_mail() fails.
	$GLOBALS['slms_mail_result'] = false;
	$fail_before = count( $GLOBALS['slms_deleted_files'] );
	$GLOBALS['slms_users'][74] = array( 'first_name' => 'Faye', 'last_name' => 'Failure', 'user_email' => 'faye@example.test' );
	SLMS_Certificates::issue( 42, 74 );
	same( $fail_before + 1, count( $GLOBALS['slms_deleted_files'] ), 'The temp PDF must be deleted even when wp_mail() returns false.' );
	$GLOBALS['slms_mail_result'] = true;

	// verify_url points at the configured certificate/verification page.
	slms_post( 465, 'page', 'Certificate' );
	SLMS_Settings::update( array( 'verification_page_id' => 465 ) );
	$verify_ctx = SLMS_Notifications::merge_context( array( 'certificate_code' => 'abc-123' ) );
	check( str_contains( $verify_ctx['verify_url'], '/pages/certificate/' ) && str_contains( $verify_ctx['verify_url'], 'certificate_code=abc-123' ), 'verify_url should target the configured verification page with the code.' );
	SLMS_Settings::update( array( 'verification_page_id' => 0 ) );
	$verify_home = SLMS_Notifications::merge_context( array( 'certificate_code' => 'abc-123' ) );
	check( str_contains( $verify_home['verify_url'], 'certificate_code=abc-123' ), 'verify_url falls back to the home URL with the code.' );

	// Test-preview sends carry a real account-page download link, never an empty href.
	slms_post( 322, 'page', 'My Account Page' );
	SLMS_Settings::update( array( 'account_page_id' => 322 ) );
	$preview_ctx = SLMS_Notifications::merge_context( array( 'certificate_code' => 'abc-123', 'test_preview' => true, 'course_id' => 42, 'user_id' => 73 ) );
	check( str_contains( $preview_ctx['certificate_download_url'], '/pages/myaccountpage/' ), 'Test-preview download links should point at the account page, not an empty URL.' );

	// Disabling the attach setting still sends the email with the download link.
	SLMS_Settings::update( array( 'completion_email_attach_pdf' => false ) );
	$GLOBALS['slms_users'][75] = array( 'first_name' => 'Nora', 'last_name' => 'NoPDF', 'user_email' => 'nora@example.test' );
	update_user_meta( 75, SLMS_Certificate_Renderer::STATE_META, 'TX' );
	$no_attach = SLMS_Certificates::issue( 42, 75 );
	$no_attach_mail = $GLOBALS['slms_mails'][ count( $GLOBALS['slms_mails'] ) - 1 ];
	same( array(), $no_attach_mail['attachments'], 'Disabling attach_pdf must send with no attachment.' );
	check( str_contains( $no_attach_mail['message'], '/certificates/' . rawurlencode( (string) $no_attach['certificate_code'] ) . '/download' ) || str_contains( $no_attach_mail['message'], (string) $no_attach['certificate_code'] ), 'The email must still carry the certificate download link.' );
	SLMS_Settings::update( array( 'completion_email_attach_pdf' => true, 'certificate_pdf_enabled' => false ) );
	$GLOBALS['slms_users'][76] = array( 'first_name' => 'Owen', 'last_name' => 'Off', 'user_email' => 'owen@example.test' );
	$no_pdf = SLMS_Certificates::issue( 42, 76 );
	$no_pdf_mail = $GLOBALS['slms_mails'][ count( $GLOBALS['slms_mails'] ) - 1 ];
	same( array(), $no_pdf_mail['attachments'], 'Disabling certificate_pdf_enabled must send without an attachment.' );
	check( str_contains( $no_pdf_mail['message'], (string) $no_pdf['certificate_code'] ), 'The download link must remain valid without a PDF.' );
	SLMS_Settings::update( array( 'certificate_pdf_enabled' => true ) );

	// Master switch + filter suppression send zero emails.
	$count_before = count( $GLOBALS['slms_mails'] );
	SLMS_Settings::update( array( 'completion_email_enabled' => false ) );
	$GLOBALS['slms_users'][77] = array( 'first_name' => 'Sue', 'last_name' => 'Silent' );
	SLMS_Certificates::issue( 42, 77 );
	same( $count_before, count( $GLOBALS['slms_mails'] ), 'Disabling completion_email_enabled must send zero emails.' );
	SLMS_Settings::update( array( 'completion_email_enabled' => true ) );
	$suppress = static fn(): bool => false;
	add_filter( 'simple_lms_send_completion_email', $suppress, 10, 4 );
	$GLOBALS['slms_users'][78] = array( 'first_name' => 'Fay', 'last_name' => 'Filtered' );
	SLMS_Certificates::issue( 42, 78 );
	same( $count_before, count( $GLOBALS['slms_mails'] ), 'simple_lms_send_completion_email => false must send zero emails.' );
	$GLOBALS['slms_filters'] = array_filter(
		$GLOBALS['slms_filters'],
		static fn( array $hooks ): array => array_values( array_filter( $hooks, static fn( array $hook ): bool => $hook[0] !== $suppress ) )
	);

	// Test endpoint: authorization + validation + real send.
	$test_route = $GLOBALS['slms_routes']['simple-lms/v1']['/notifications/test'];
	$GLOBALS['slms_admin'] = false;
	check( false === ( $test_route['permission_callback'] )(), 'Non-admins must get 403 on /notifications/test.' );
	$GLOBALS['slms_admin'] = true;
	check( true === ( $test_route['permission_callback'] )(), 'Admins may call /notifications/test.' );
	$bad_email = SLMS_REST_API::test_notification( new WP_REST_Request( array( 'recipient_email' => 'not-an-email', 'course_id' => 42 ) ) );
	check( $bad_email instanceof WP_Error && 400 === $bad_email->data['status'], 'Invalid recipient emails must be rejected.' );
	$no_course = SLMS_REST_API::test_notification( new WP_REST_Request( array( 'recipient_email' => 'boss@example.test' ) ) );
	check( $no_course instanceof WP_Error && 400 === $no_course->data['status'], 'A valid course is required for a test send.' );
	$count_before = count( $GLOBALS['slms_mails'] );
	$test_send = SLMS_REST_API::test_notification( new WP_REST_Request( array(
		'recipient_email' => 'boss@example.test',
		'course_id'       => 42,
		'student_state'   => 'texas',
		'subject'         => 'TEST — {course_title}',
		'body'            => '<p>Preview for {student_name} in {student_state}.</p>',
		'attach_pdf'      => true,
	) ) );
	check( ! $test_send instanceof WP_Error, 'Admin test sends should succeed.' );
	same( true, $test_send->data['sent'], 'The test endpoint should report sent.' );
	same( 'TX', $test_send->data['matched_state'], 'The test endpoint should report the normalized matched state.' );
	same( $count_before + 1, count( $GLOBALS['slms_mails'] ), 'The test endpoint should send exactly one email.' );
	$test_mail = $GLOBALS['slms_mails'][ count( $GLOBALS['slms_mails'] ) - 1 ];
	same( 'boss@example.test', $test_mail['to'], 'The test email should go to the requested recipient.' );
	same( 'TEST — Completion Email Course', $test_mail['subject'], 'Draft subject merge tags should apply to test sends.' );
	check( str_contains( $test_mail['message'], 'TX' ), 'Draft body merge tags should apply to test sends.' );
	same( 1, count( $test_mail['attachments'] ), 'The test email should attach the sample PDF.' );
	same( '%PDF-', substr( $test_mail['attachment_bytes'][0], 0, 5 ), 'The sample attachment must be a real PDF.' );
	check( ! is_file( $test_mail['attachments'][0] ), 'The sample temp PDF must be cleaned up after the test send.' );
	same( array(), array_values( array_filter( (array) glob( $tmp_dir . '/*.pdf' ), 'is_file' ) ), 'No PDF files may be left in uploads/simple-lms/tmp.' );

	// Restore the legacy engine defaults for any later assertions.
	SLMS_Settings::update( array( 'certificate_provider' => 'gravity_pdf', 'enable_native_certificates' => false ) );

	echo 'PASS: ' . $GLOBALS['slms_assertions'] . " assertions\n";
}
