<?php
/**
 * Plugin Name: SimpleLMS
 * Description: Native course and lesson LMS with Presto Player, Gravity Forms, and Gravity PDF integrations.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: SimpleLMS
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: simple-lms
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SLMS_VERSION', '0.1.0' );
define( 'SLMS_PLUGIN_FILE', __FILE__ );
define( 'SLMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SLMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Autoload SLMS_* classes from includes/class-slms-*.php.
spl_autoload_register( static function ( string $class ): void {
	if ( ! str_starts_with( $class, 'SLMS_' ) ) {
		return;
	}

	$slug = strtolower( str_replace( '_', '-', $class ) );
	$file = SLMS_PLUGIN_DIR . 'includes/class-' . $slug . '.php';

	if ( is_readable( $file ) ) {
		require_once $file;
	}
} );

/**
 * Whether a user can access a course.
 *
 * @param int $user_id   User ID.
 * @param int $course_id Course post ID.
 * @return bool
 */
function simple_lms_user_has_course_access( int $user_id, int $course_id ): bool {
	return SLMS_Access::can_access( $course_id, $user_id );
}

/**
 * Resolve the native courses that share a canonical lesson.
 *
 * @param int $lesson_id Lesson post ID.
 * @return int[]
 */
function simple_lms_get_lesson_courses( int $lesson_id ): array {
	return SLMS_Relationships::get_lesson_courses( $lesson_id );
}

/**
 * Initialize plugin modules.
 *
 * @return void
 */
function simple_lms_init(): void {
	SLMS_Post_Types::init();
	SLMS_Access::init();
	SLMS_PMPro::init();
	SLMS_Gravity_Forms::init();
	SLMS_Quizzes::init();
	SLMS_Certificates::init();
	SLMS_Notifications::init();
	SLMS_REST_API::init();
	SLMS_Shortcodes::init();
	SLMS_Admin::init();

	add_action( 'update_option_simple_lms_settings', array( SLMS_Access::class, 'flush_cache' ) );
	add_action( 'update_user_meta', array( SLMS_Access::class, 'flush_cache' ) );
	add_action( 'wp_enqueue_scripts', 'simple_lms_enqueue_frontend_assets' );
}

add_action( 'plugins_loaded', 'simple_lms_init' );
register_activation_hook( SLMS_PLUGIN_FILE, array( SLMS_Post_Types::class, 'activate' ) );

/**
 * Enqueue vanilla frontend assets for the current request.
 *
 * @return void
 */
function simple_lms_enqueue_frontend_assets(): void {
	if ( SLMS_Settings::get( 'tracking_enabled', true ) && SLMS_Settings::get( 'presto_auto_complete', true ) && is_singular( SLMS_Post_Types::LESSON ) ) {
		$lesson_id  = absint( get_queried_object_id() );
		$requested  = absint( $_GET['course_id'] ?? 0 );
		$requested  = $requested > 0 && in_array( $lesson_id, SLMS_Progress::lesson_ids_for_course( $requested ), true ) ? $requested : 0;
		$course_id  = $requested > 0 ? $requested : ( absint( $_GET['course_id'] ?? 0 ) > 0 ? 0 : SLMS_Progress::course_for_lesson( $lesson_id ) );
		$asset      = SLMS_PLUGIN_DIR . 'build/frontend/player-tracker.js';

		if ( $course_id > 0 && SLMS_Access::can_access( $course_id ) && file_exists( $asset ) ) {
			wp_enqueue_script(
				'simple-lms-player-tracker',
				SLMS_PLUGIN_URL . 'build/frontend/player-tracker.js',
				array(),
				(string) filemtime( $asset ),
				true
			);
			wp_localize_script(
				'simple-lms-player-tracker',
				'simpleLMSPlayer',
				array(
					'restUrl'   => esc_url_raw( rest_url( SLMS_REST_API::NAMESPACE . '/complete' ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'lessonId'  => $lesson_id,
					'courseId'  => $course_id,
					'lessonUrl' => SLMS_Relationships::lesson_url( $lesson_id, $course_id ),
					'eventName' => (string) SLMS_Settings::get( 'presto_event', 'endedMedia' ),
					'loggedIn'  => is_user_logged_in(),
					'messages'  => array(
						'saving'   => __( 'Saving progress…', 'simple-lms' ),
						'saved'    => __( 'Progress saved.', 'simple-lms' ),
						'complete' => __( 'Course complete. Your certificate form is ready.', 'simple-lms' ),
						'error'    => __( 'Progress could not be saved. Please try again.', 'simple-lms' ),
					),
				)
			);
		}
	}

	$account_page_id = absint( SLMS_Settings::get( 'account_page_id', 0 ) );
	$account_asset   = SLMS_PLUGIN_DIR . 'build/frontend/account.js';
	if ( $account_page_id > 0 && is_page( $account_page_id ) && file_exists( $account_asset ) ) {
		wp_enqueue_script(
			'simple-lms-account',
			SLMS_PLUGIN_URL . 'build/frontend/account.js',
			array(),
			(string) filemtime( $account_asset ),
			true
		);

		$account_style = SLMS_PLUGIN_DIR . 'build/frontend/account.css';
		if ( file_exists( $account_style ) ) {
			wp_enqueue_style(
				'simple-lms-account',
				SLMS_PLUGIN_URL . 'build/frontend/account.css',
				array(),
				(string) filemtime( $account_style )
			);
		}
	}
}
