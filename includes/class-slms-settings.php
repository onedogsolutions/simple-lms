<?php
/**
 * Settings storage and sanitization.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores native SimpleLMS settings and integration identifiers.
 */
final class SLMS_Settings {
	public const COURSE_POST_TYPE = 'slms_course';
	public const LESSON_POST_TYPE = 'slms_lesson';
	public const ENROLLMENT_META = '_slms_enrolled_courses';

	/**
	 * Option name.
	 */
	private const OPTION = 'simple_lms_settings';

	/**
	 * Default settings verified against the staging integration.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'course_post_type'                    => self::COURSE_POST_TYPE,
			'lesson_post_type'                    => self::LESSON_POST_TYPE,
			'enrollment_meta_key'                 => self::ENROLLMENT_META,
			'access_method'                       => 'native',
			'woocommerce_course_meta'             => '_slms_course_id',
			'pmpro_course_meta'                   => '_slms_course_ids',
			'tracking_enabled'                    => true,
			'presto_event'                        => 'endedMedia',
			'verification_page_id'                => 465,
			'verification_form_id'                => 5,
			'course_field_id'                     => '18',
			'course_title_field_id'               => '',
			'user_name_field_id'                  => '1',
			'user_name_first_field_id'            => '1.3',
			'user_name_last_field_id'             => '1.6',
			'user_email_field_id'                 => '17',
			'state_field_id'                      => '6',
			'completion_date_field_id'            => '21',
			'pdf_template_id'                     => 324,
			'pdf_template_slug'                   => 'aala-certificate',
			'account_page_id'                     => 322,
			'verification_provider'               => 'gravity_forms',
			'certificate_provider'                => 'gravity_pdf',
			'enable_native_quizzes'               => false,
			'enable_native_certificates'          => false,
			'default_certificate_template_id'     => 0,
			'certificate_pdf_enabled'             => true,
			'presto_video_placement'              => 'above',
			'presto_auto_complete'                => true,
			'enable_legacy_cpt_override'          => false,
			'completed_lessons_meta'              => '_slms_completed_lessons',
			'completed_courses_meta'              => '_slms_completed_courses',
			'verified_courses_meta'               => '_slms_verified_courses',
			'pmpro_sync_native_enrollment'        => false,
			'pmpro_show_course_links_on_confirmation' => true,
			'pmpro_allow_manual_enrollment_override'  => true,
			'pmpro_default_checkout_cta_label'    => 'Enroll Now',
		);
	}

	/**
	 * Get all settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return self::normalize( array_replace( self::defaults(), array_intersect_key( $saved, self::defaults() ) ) );
	}

	/**
	 * Coerce types, validate enums, and enforce the native schema locks.
	 *
	 * @param array<string, mixed> $settings Merged settings.
	 * @return array<string, mixed>
	 */
	private static function normalize( array $settings ): array {
		$booleans = array( 'tracking_enabled', 'enable_native_quizzes', 'enable_native_certificates', 'certificate_pdf_enabled', 'presto_auto_complete', 'enable_legacy_cpt_override', 'pmpro_sync_native_enrollment', 'pmpro_show_course_links_on_confirmation', 'pmpro_allow_manual_enrollment_override' );
		foreach ( $booleans as $key ) {
			$settings[ $key ] = rest_sanitize_boolean( $settings[ $key ] ?? false );
		}

		// The checkout CTA label always has a usable fallback.
		$settings['pmpro_default_checkout_cta_label'] = sanitize_text_field( (string) ( $settings['pmpro_default_checkout_cta_label'] ?? '' ) );
		if ( '' === $settings['pmpro_default_checkout_cta_label'] ) {
			$settings['pmpro_default_checkout_cta_label'] = self::defaults()['pmpro_default_checkout_cta_label'];
		}

		$enums = array(
			'access_method'          => array( 'native', 'woocommerce', 'pmpro', 'logged_in' ),
			'verification_provider'  => array( 'gravity_forms', 'native_quiz' ),
			'certificate_provider'   => array( 'gravity_pdf', 'native_certificate' ),
			'presto_video_placement' => array( 'above', 'below', 'manual' ),
		);
		foreach ( $enums as $key => $allowed ) {
			if ( ! in_array( $settings[ $key ] ?? null, $allowed, true ) ) {
				$settings[ $key ] = self::defaults()[ $key ];
			}
		}

		// Native providers stay dark until their feature flags are enabled.
		if ( 'native_quiz' === $settings['verification_provider'] && ! $settings['enable_native_quizzes'] ) {
			$settings['verification_provider'] = 'gravity_forms';
		}
		if ( 'native_certificate' === $settings['certificate_provider'] && ! $settings['enable_native_certificates'] ) {
			$settings['certificate_provider'] = 'gravity_pdf';
		}

		if ( $settings['enable_legacy_cpt_override'] ) {
			$course = sanitize_key( (string) $settings['course_post_type'] );
			$lesson = sanitize_key( (string) $settings['lesson_post_type'] );
			$settings['course_post_type'] = '' !== $course ? $course : self::COURSE_POST_TYPE;
			$settings['lesson_post_type'] = '' !== $lesson ? $lesson : self::LESSON_POST_TYPE;
		} else {
			$settings['course_post_type'] = self::COURSE_POST_TYPE;
			$settings['lesson_post_type'] = self::LESSON_POST_TYPE;
		}
		$settings['enrollment_meta_key'] = self::ENROLLMENT_META;

		return $settings;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( string $key, mixed $default = null ): mixed {
		$settings = self::all();

		return $settings[ $key ] ?? $default;
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$clean = array();

		$keys = array(
			'woocommerce_course_meta',
			'pmpro_course_meta',
			'presto_event',
			'course_field_id',
			'course_title_field_id',
			'user_name_field_id',
			'user_name_first_field_id',
			'user_name_last_field_id',
			'user_email_field_id',
			'state_field_id',
			'completion_date_field_id',
			'pdf_template_slug',
			'completed_lessons_meta',
			'completed_courses_meta',
			'verified_courses_meta',
			'pmpro_default_checkout_cta_label',
		);
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}

		$ids = array( 'verification_page_id', 'verification_form_id', 'pdf_template_id', 'account_page_id', 'default_certificate_template_id' );
		foreach ( $ids as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = absint( $input[ $key ] );
			}
		}

		$booleans = array( 'tracking_enabled', 'enable_native_quizzes', 'enable_native_certificates', 'certificate_pdf_enabled', 'presto_auto_complete', 'enable_legacy_cpt_override', 'pmpro_sync_native_enrollment', 'pmpro_show_course_links_on_confirmation', 'pmpro_allow_manual_enrollment_override' );
		foreach ( $booleans as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = rest_sanitize_boolean( $input[ $key ] );
			}
		}

		$enums = array(
			'access_method'          => array( 'native', 'woocommerce', 'pmpro', 'logged_in' ),
			'verification_provider'  => array( 'gravity_forms', 'native_quiz' ),
			'certificate_provider'   => array( 'gravity_pdf', 'native_certificate' ),
			'presto_video_placement' => array( 'above', 'below', 'manual' ),
		);
		foreach ( $enums as $key => $allowed ) {
			if ( array_key_exists( $key, $input ) ) {
				$value = sanitize_key( (string) $input[ $key ] );
				$clean[ $key ] = in_array( $value, $allowed, true ) ? $value : self::defaults()[ $key ];
			}
		}

		// Legacy CPT slugs are only writable while the override toggle is unlocked.
		$override = array_key_exists( 'enable_legacy_cpt_override', $input )
			? rest_sanitize_boolean( $input['enable_legacy_cpt_override'] )
			: (bool) self::get( 'enable_legacy_cpt_override', false );
		if ( $override ) {
			foreach ( array( 'course_post_type', 'lesson_post_type' ) as $key ) {
				if ( array_key_exists( $key, $input ) ) {
					$value = sanitize_key( (string) $input[ $key ] );
					$clean[ $key ] = '' !== $value ? $value : self::defaults()[ $key ];
				}
			}
		}

		return $clean;
	}

	/**
	 * Persist settings.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed>
	 */
	public static function update( array $input ): array {
		$settings = self::normalize( array_replace( self::all(), self::sanitize( $input ) ) );
		update_option( self::OPTION, $settings, false );

		return $settings;
	}

	/**
	 * Whether required integration values are present.
	 *
	 * @return bool
	 */
	public static function is_configured(): bool {
		$settings = self::all();

		$access_ok = match ( $settings['access_method'] ) {
			'native', 'logged_in' => '' !== $settings['enrollment_meta_key'],
			'woocommerce'         => '' !== $settings['woocommerce_course_meta'],
			'pmpro'               => '' !== $settings['pmpro_course_meta'],
			default               => false,
		};

		$gravity_required = 'gravity_forms' === $settings['verification_provider'];

		return $access_ok
			&& post_type_exists( (string) $settings['course_post_type'] )
			&& post_type_exists( (string) $settings['lesson_post_type'] )
			&& ( ! $gravity_required || ( absint( $settings['verification_form_id'] ) > 0 && '' !== $settings['course_field_id'] ) );
	}
}
