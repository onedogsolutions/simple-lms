<?php
/**
 * Verification provider facade.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes course verification between the legacy Gravity Forms integration
 * and the native quiz engine, mirroring the adapter pattern in Access.
 *
 * Both providers converge on SLMS_Progress::mark_course_verified(), which fires
 * the unified `simple_lms_course_verified` action with a provider context
 * (provider, timestamp, reference ID, user/course pair).
 */
final class SLMS_Verification {
	/**
	 * Active verification provider.
	 *
	 * @return string gravity_forms|native_quiz
	 */
	public static function provider(): string {
		return SLMS_Providers::verification_provider();
	}

	/**
	 * Resolve the verification URL for a completed course.
	 *
	 * @param int $course_id Course post ID.
	 * @return string
	 */
	public static function url( int $course_id ): string {
		return SLMS_Providers::verification_url( $course_id );
	}

	/**
	 * Record a verification through the unified completion contract.
	 *
	 * @param int                  $course_id Course post ID.
	 * @param int                  $user_id   User ID.
	 * @param array<string, mixed> $context   Provider context: provider, reference_id,
	 *                                        optional entry_id and pdf_config_id for legacy calls.
	 * @return bool
	 */
	public static function verify( int $course_id, int $user_id, array $context = array() ): bool {
		return SLMS_Progress::mark_course_verified(
			$course_id,
			absint( $context['entry_id'] ?? 0 ),
			$user_id,
			(string) ( $context['pdf_config_id'] ?? '' ),
			$context
		);
	}
}