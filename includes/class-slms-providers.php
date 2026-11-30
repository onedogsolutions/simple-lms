<?php
/**
 * Verification and certificate provider routing.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes verification and certificate surfaces between legacy Gravity
 * integrations and the upcoming native quiz/certificate modules, mirroring
 * the adapter pattern in Access. Both providers converge on the
 * `simple_lms_course_verified` action fired by SLMS_Progress::mark_course_verified(),
 * so account and certificate shortcodes remain provider-agnostic.
 */
final class SLMS_Providers {
	/**
	 * Active course verification provider.
	 *
	 * @return string gravity_forms|native_quiz
	 */
	public static function verification_provider(): string {
		return (string) SLMS_Settings::get( 'verification_provider', 'gravity_forms' );
	}

	/**
	 * Active certificate engine.
	 *
	 * @return string gravity_pdf|native_certificate
	 */
	public static function certificate_provider(): string {
		return (string) SLMS_Settings::get( 'certificate_provider', 'gravity_pdf' );
	}

	/**
	 * Resolve the verification URL for a completed course.
	 *
	 * @param int $course_id Course post ID.
	 * @return string
	 */
	public static function verification_url( int $course_id ): string {
		if ( 'native_quiz' === self::verification_provider() ) {
			/**
			 * Filters the native quiz verification URL.
			 *
			 * @param string $url       Verification URL. Empty until the native module registers it.
			 * @param int    $course_id Course post ID.
			 */
			return (string) apply_filters( 'simple_lms_native_verification_url', '', $course_id );
		}

		return SLMS_Gravity_Forms::verification_url( $course_id );
	}

	/**
	 * Resolve the certificate download URL for a verified course.
	 *
	 * Dual-read: an issued native certificate always wins (even when the
	 * active engine is Gravity PDF), and historical Gravity PDF certificates
	 * remain resolvable under the native engine, so migrating learners never
	 * lose earned credentials.
	 *
	 * @param int $course_id Course post ID.
	 * @param int $user_id   User ID.
	 * @return string
	 */
	public static function certificate_url( int $course_id, int $user_id = 0 ): string {
		/**
		 * Filters the native certificate download URL.
		 *
		 * @param string $url       Certificate URL. Empty when no native record exists.
		 * @param int    $course_id Course post ID.
		 * @param int    $user_id   User ID.
		 */
		$url = (string) apply_filters( 'simple_lms_native_certificate_url', '', $course_id, $user_id );
		if ( '' !== $url ) {
			return $url;
		}

		return SLMS_Progress::certificate_url( $course_id, $user_id );
	}
}