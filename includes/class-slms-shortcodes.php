<?php
/**
 * Frontend shortcodes.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders course, account, and certificate views without jQuery.
 */
final class SLMS_Shortcodes {
	/**
	 * Register shortcode hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_shortcode( 'simple_lms_courses', array( self::class, 'courses' ) );
		add_shortcode( 'simple_lms_account', array( self::class, 'account' ) );
		add_shortcode( 'simple_lms_certificates', array( self::class, 'certificates' ) );
		add_shortcode( 'simple_lms_quiz', array( self::class, 'quiz' ) );
		add_shortcode( 'simple_lms_verify_certificate', array( self::class, 'verify_certificate' ) );
	}

	/**
	 * Render the course catalog.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public static function courses( array $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'limit' => -1,
			),
			$atts,
			'simple_lms_courses'
		);

		$courses = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::COURSE,
				'post_status'    => 'publish',
				'posts_per_page' => (int) $atts['limit'],
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);

		if ( empty( $courses ) ) {
			return '<p>' . esc_html__( 'No courses are currently available.', 'simple-lms' ) . '</p>';
		}

		$output = '<div class="simple-lms-courses">';
		foreach ( $courses as $course ) {
			$output .= self::course_card( $course );
		}

		return $output . '</div>';
	}

	/**
	 * Render the student account tabs.
	 *
	 * @return string
	 */
	public static function account(): string {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Sign in to view your account.', 'simple-lms' ) . '</p>';
		}

		$user = wp_get_current_user();
		ob_start();
		?>
		<div class="simple-lms-account" data-simple-lms-account>
			<div class="simple-lms-account__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Account sections', 'simple-lms' ); ?>">
				<button type="button" role="tab" aria-selected="true" aria-controls="slms-profile" id="slms-tab-profile" data-slms-tab="profile">
					<?php esc_html_e( 'User Profile', 'simple-lms' ); ?>
				</button>
				<button type="button" role="tab" aria-selected="false" aria-controls="slms-courses" id="slms-tab-courses" data-slms-tab="courses" tabindex="-1">
					<?php esc_html_e( 'Purchase History', 'simple-lms' ); ?>
				</button>
				<button type="button" role="tab" aria-selected="false" aria-controls="slms-certificates" id="slms-tab-certificates" data-slms-tab="certificates" tabindex="-1">
					<?php esc_html_e( 'Certificates Earned', 'simple-lms' ); ?>
				</button>
			</div>
			<div id="slms-profile" class="simple-lms-account__panel" role="tabpanel" aria-labelledby="slms-tab-profile" data-slms-panel="profile">
				<h2><?php esc_html_e( 'User Profile', 'simple-lms' ); ?></h2>
				<p><?php esc_html( $user->display_name ); ?></p>
				<p><?php esc_html( $user->user_email ); ?></p>
			</div>
			<div id="slms-courses" class="simple-lms-account__panel" role="tabpanel" aria-labelledby="slms-tab-courses" data-slms-panel="courses" hidden>
				<h2><?php esc_html_e( 'Purchase History', 'simple-lms' ); ?></h2>
				<?php echo wp_kses_post( self::purchased_courses() ); ?>
			</div>
			<div id="slms-certificates" class="simple-lms-account__panel" role="tabpanel" aria-labelledby="slms-tab-certificates" data-slms-panel="certificates" hidden>
				<h2><?php esc_html_e( 'Certificates Earned', 'simple-lms' ); ?></h2>
				<?php echo wp_kses_post( self::certificates() ); ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render the current student's earned certificates.
	 *
	 * Dual-read ledger: native issuance records and historical Gravity PDF
	 * verifications are aggregated so migrating learners keep every credential.
	 *
	 * @return string
	 */
	public static function certificates(): string {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Sign in to view your certificates.', 'simple-lms' ) . '</p>';
		}

		$verified   = SLMS_Progress::verified_courses();
		$native     = SLMS_Certificates::records();
		$course_ids = array_values( array_unique( array_merge( array_keys( $verified ), array_keys( $native ) ) ) );
		if ( empty( $course_ids ) ) {
			return '<p>' . esc_html__( 'No earned certificates yet.', 'simple-lms' ) . '</p>';
		}

		$output = '<ul class="simple-lms-certificates">';
		foreach ( $course_ids as $course_id ) {
			$course_id = absint( $course_id );
			$record    = $native[ $course_id ] ?? null;

			if ( is_array( $record ) ) {
				// Frozen snapshot: historical certificates survive course edits.
				$title = (string) ( $record['course_title'] ?? '' );
				$date  = (string) ( $record['issued_at'] ?? '' );
			} else {
				$course = get_post( $course_id );
				if ( ! $course || SLMS_Post_Types::COURSE !== $course->post_type || 'publish' !== $course->post_status ) {
					continue;
				}
				$title = get_the_title( $course_id );
				$date  = (string) ( $verified[ $course_id ]['verified_at'] ?? '' );
			}

			$url     = SLMS_Providers::certificate_url( $course_id );
			$output .= '<li>';
			$output .= '<span>' . esc_html( $title ) . '</span>';
			if ( '' !== $date ) {
				$output .= ' <time datetime="' . esc_attr( $date ) . '">' . esc_html( self::format_date( $date ) ) . '</time>';
			}
			if ( '' !== $url ) {
				$output .= ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Download PDF', 'simple-lms' ) . '</a>';
			}
			$output .= '</li>';
		}

		return $output . '</ul>';
	}

	/**
	 * Render a quiz runner for custom layouts.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public static function quiz( array $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'        => 0,
				'course_id' => 0,
			),
			$atts,
			'simple_lms_quiz'
		);

		$quiz_id   = absint( $atts['id'] );
		$course_id = absint( $atts['course_id'] );
		if ( $quiz_id < 1 && $course_id > 0 ) {
			$quiz_id = SLMS_Quizzes::quiz_for_course( $course_id );
		}
		if ( $quiz_id < 1 ) {
			return '';
		}

		return SLMS_Quizzes::render_quiz( $quiz_id, $course_id );
	}

	/**
	 * Public certificate verification by code.
	 *
	 * Only the learner name, course title, and issue date are exposed; private
	 * user data such as email addresses never appears in the result.
	 *
	 * @return string
	 */
	public static function verify_certificate(): string {
		$code = isset( $_GET['certificate_code'] ) ? sanitize_text_field( wp_unslash( $_GET['certificate_code'] ) ) : '';

		$output  = '<div class="simple-lms-verify-certificate">';
		$output .= '<form method="get" class="simple-lms-verify-certificate__form">';
		$output .= '<label for="slms-certificate-code">' . esc_html__( 'Certificate code', 'simple-lms' ) . '</label> ';
		$output .= '<input type="text" id="slms-certificate-code" name="certificate_code" value="' . esc_attr( $code ) . '" required /> ';
		$output .= '<button type="submit">' . esc_html__( 'Verify', 'simple-lms' ) . '</button>';
		$output .= '</form>';

		if ( '' !== $code ) {
			$found = SLMS_Certificates::find_by_code( $code );
			if ( null === $found ) {
				$output .= '<p role="status" class="simple-lms-verify-certificate__result simple-lms-verify-certificate__result--invalid">' . esc_html__( 'No certificate matches that code.', 'simple-lms' ) . '</p>';
			} else {
				$record  = $found['record'];
				$output .= '<div role="status" class="simple-lms-verify-certificate__result simple-lms-verify-certificate__result--valid">';
				$output .= '<p>' . esc_html__( 'This certificate is valid.', 'simple-lms' ) . '</p>';
				$output .= '<dl>';
				$output .= '<dt>' . esc_html__( 'Student', 'simple-lms' ) . '</dt><dd>' . esc_html( (string) ( $record['student_name'] ?? '' ) ) . '</dd>';
				$output .= '<dt>' . esc_html__( 'Course', 'simple-lms' ) . '</dt><dd>' . esc_html( (string) ( $record['course_title'] ?? '' ) ) . '</dd>';
				$output .= '<dt>' . esc_html__( 'Issued', 'simple-lms' ) . '</dt><dd>' . esc_html( self::format_date( (string) ( $record['issued_at'] ?? '' ) ) ) . '</dd>';
				$output .= '</dl></div>';
			}
		}

		return $output . '</div>';
	}

	/**
	 * Format a stored MySQL timestamp for display.
	 *
	 * @param string $mysql_timestamp Timestamp.
	 * @return string
	 */
	private static function format_date( string $mysql_timestamp ): string {
		$timestamp = strtotime( $mysql_timestamp );
		if ( false === $timestamp ) {
			return $mysql_timestamp;
		}
		return date_i18n( (string) get_option( 'date_format', 'F j, Y' ), $timestamp );
	}

	/**
	 * Render a course card.
	 *
	 * @param \WP_Post $course Course post.
	 * @return string
	 */
	private static function course_card( \WP_Post $course ): string {
		$user_id   = get_current_user_id();
		$has_access = $user_id > 0 && SLMS_Access::can_access( $course->ID, $user_id );
		$progress  = SLMS_Progress::course_progress( $course->ID, $user_id );
		$url       = (string) get_permalink( $course );
		$label     = __( 'View course', 'simple-lms' );

		if ( $progress['complete'] ) {
			$verification_url = SLMS_Providers::verification_url( $course->ID );
			if ( '' !== $verification_url ) {
				$url   = $verification_url;
				$label = __( 'Get certificate', 'simple-lms' );
			}
		} elseif ( $has_access ) {
			$lesson_id = SLMS_Progress::first_incomplete_lesson( $course->ID, $user_id );
			if ( $lesson_id > 0 ) {
				$url   = SLMS_Relationships::lesson_url( $lesson_id, $course->ID );
				$label = __( 'Continue course', 'simple-lms' );
			}
		} elseif ( 'pmpro' === (string) SLMS_Settings::get( 'access_method', 'native' ) ) {
			// Locked courses point straight at PMPro checkout (or the Levels
			// page when several tiers grant access).
			$checkout_url = SLMS_PMPro::checkout_url( $course->ID );
			if ( '' !== $checkout_url ) {
				$url   = $checkout_url;
				$label = SLMS_PMPro::checkout_cta_label();
			}
		}

		$output = '<article class="simple-lms-course-card">';
		$output .= '<h2><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $course ) ) . '</a></h2>';
		$output .= '<div class="simple-lms-course-card__excerpt">' . wp_kses_post( get_the_excerpt( $course ) ) . '</div>';
		if ( $user_id > 0 && $progress['total'] > 0 ) {
			$output .= '<p>' . esc_html( sprintf( '%1$d%% complete', $progress['percent'] ) ) . '</p>';
		}
		$output .= '<a class="simple-lms-course-card__cta" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		$output .= '</article>';

		return $output;
	}

	/**
	 * Render courses linked to the current student's enrollment.
	 *
	 * @return string
	 */
	private static function purchased_courses(): string {
		$course_ids = SLMS_Access::accessible_course_ids();
		$billing    = '';
		if ( 'pmpro' === (string) SLMS_Settings::get( 'access_method', 'native' ) && function_exists( 'pmpro_url' ) ) {
			$billing = (string) pmpro_url( 'billing' );
		}
		if ( empty( $course_ids ) ) {
			$output = '<p>' . esc_html__( 'No purchased courses yet.', 'simple-lms' ) . '</p>';
			return $output . self::billing_link( $billing );
		}

		$output = '<div class="simple-lms-courses">';
		foreach ( $course_ids as $course_id ) {
			$course = get_post( $course_id );
			if ( $course instanceof \WP_Post ) {
				$output .= self::course_card( $course );
			}
		}

		return $output . '</div>' . self::billing_link( $billing );
	}

	/**
	 * Link to PMPro billing when PMPro drives course access.
	 *
	 * @param string $billing_url PMPro billing URL.
	 * @return string
	 */
	private static function billing_link( string $billing_url ): string {
		if ( '' === $billing_url ) {
			return '';
		}
		return '<p class="simple-lms-account__billing"><a href="' . esc_url( $billing_url ) . '">' . esc_html__( 'Manage billing and orders', 'simple-lms' ) . '</a></p>';
	}
}
