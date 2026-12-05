<?php
/**
 * React admin shell.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the scoped SimpleLMS admin page.
 */
final class SLMS_Admin {
	/**
	 * Hook suffixes returned by add_menu_page()/add_submenu_page().
	 *
	 * WordPress derives the hook suffix from the *sanitized* parent slug, so
	 * hardcoding `simplelms_page_*` / `simple-lms_page_*` strings is wrong:
	 * the real suffix for the Certificates submenu is built from `slms`
	 * (e.g. `slms_page_simple-lms-certificates`). Always compare against the
	 * suffixes WordPress actually returned.
	 *
	 * @var string[]
	 */
	private static array $page_hooks = array();

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Register the admin menu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		$top_hook = add_menu_page(
			__( 'SimpleLMS', 'simple-lms' ),
			__( 'SimpleLMS', 'simple-lms' ),
			'manage_options',
			'simple-lms',
			array( self::class, 'render_page' ),
			'dashicons-welcome-learn-more',
			58
		);
		$cert_hook = add_submenu_page(
			'simple-lms',
			__( 'Certificates', 'simple-lms' ),
			__( 'Certificates', 'simple-lms' ),
			'manage_options',
			'simple-lms-certificates',
			array( self::class, 'render_page' )
		);

		foreach ( array( $top_hook, $cert_hook ) as $hook ) {
			if ( is_string( $hook ) && '' !== $hook ) {
				self::$page_hooks[] = $hook;
			}
		}
	}

	/**
	 * Enqueue the React bundle only on the SimpleLMS screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, self::$page_hooks, true ) ) {
			return;
		}

		$asset = SLMS_PLUGIN_DIR . 'build/admin/admin.js';
		if ( ! file_exists( $asset ) ) {
			return;
		}

		// The certificate builder picks backgrounds, logos, and signatures
		// through the core WP Media Library modal.
		wp_enqueue_media();

		// The bundle shares a React chunk with the lesson picker, so it must load as an ES module.
		wp_enqueue_script_module(
			'simple-lms-admin',
			SLMS_PLUGIN_URL . 'build/admin/admin.js',
			array(),
			(string) filemtime( $asset )
		);

		// Belt and braces: if the menu callback never ran (or another plugin
		// replaced the screen), fall back to the page query arg so the React
		// workspace still mounts instead of rendering a blank screen.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, array( 'simple-lms', 'simple-lms-certificates' ), true ) ) {
			return;
		}

		$config = self::page_config();
		wp_add_inline_script(
			'jquery-core',
			'window.simpleLMSAdmin = window.simpleLMSAdmin || ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Configuration object consumed by the React admin bundle.
	 *
	 * @return array<string, mixed>
	 */
	public static function page_config(): array {
		$style_asset = SLMS_PLUGIN_DIR . 'build/admin/admin.css';
		$style_ver   = file_exists( $style_asset ) ? (string) filemtime( $style_asset ) : SLMS_VERSION;
		return array(
			'restUrl'    => esc_url_raw( rest_url( SLMS_REST_API::NAMESPACE ) ),
			'cssUrl'     => esc_url_raw( SLMS_PLUGIN_URL . 'build/admin/admin.css?ver=' . $style_ver ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'courseType' => SLMS_Post_Types::COURSE,
			'lessonType' => SLMS_Post_Types::LESSON,
			'page'       => isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'simple-lms',
		);
	}

	/**
	 * Render the React mount point and its configuration.
	 *
	 * The config is printed as a classic inline script because script modules
	 * are deferred: it always runs before the module, unlike inline data
	 * attached to a module handle.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		$config = self::page_config();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SimpleLMS', 'simple-lms' ); ?></h1>
			<script>window.simpleLMSAdmin = <?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
			<div id="simple-lms-admin-root"></div>
			<noscript><?php esc_html_e( 'JavaScript is required to manage SimpleLMS settings.', 'simple-lms' ); ?></noscript>
		</div>
		<?php
	}
}
