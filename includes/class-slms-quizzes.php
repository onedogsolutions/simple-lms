<?php
/**
 * Native quiz engine.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores quiz configuration, grades submissions server-side, and keeps an
 * immutable attempt audit trail in user meta. Passing attempts converge on
 * the unified `simple_lms_course_verified` contract through Verification.
 */
final class SLMS_Quizzes {
	public const QUESTIONS_META    = '_slms_quiz_questions';
	public const ATTEMPTS_META     = '_slms_quiz_attempts';
	public const COURSE_BINDING    = '_slms_quiz_id';
	public const REVERSE_BINDING   = '_slms_quiz_course_id';
	public const QUESTION_TYPES    = array( 'single_choice', 'multi_choice', 'true_false', 'attestation' );

	/**
	 * Register quiz hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'simple_lms_native_verification_url', array( self::class, 'native_verification_url' ), 10, 2 );
		add_filter( 'the_content', array( self::class, 'filter_course_content' ), 21 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
	}

	/**
	 * Resolve the published quiz bound to a course.
	 *
	 * @param int $course_id Course post ID.
	 * @return int Quiz post ID or 0.
	 */
	public static function quiz_for_course( int $course_id ): int {
		$quiz_id = absint( get_post_meta( absint( $course_id ), self::COURSE_BINDING, true ) );
		return $quiz_id > 0 && SLMS_Post_Types::QUIZ === get_post_type( $quiz_id ) && 'publish' === get_post_status( $quiz_id ) ? $quiz_id : 0;
	}

	/**
	 * Resolve the course bound to a quiz through the synchronized reverse meta.
	 *
	 * @param int $quiz_id Quiz post ID.
	 * @return int Course post ID or 0.
	 */
	public static function course_for_quiz( int $quiz_id ): int {
		$course_id = absint( get_post_meta( absint( $quiz_id ), self::REVERSE_BINDING, true ) );
		return $course_id > 0 && SLMS_Post_Types::COURSE === get_post_type( $course_id ) ? $course_id : 0;
	}

	/**
	 * Bind a quiz to a course and synchronize both directions.
	 *
	 * A quiz verifies exactly one course; rebinding clears the previous course.
	 *
	 * @param int $quiz_id   Quiz post ID (0 unbinds the course).
	 * @param int $course_id Course post ID.
	 * @return void
	 */
	public static function bind_course( int $quiz_id, int $course_id ): void {
		$quiz_id   = absint( $quiz_id );
		$course_id = absint( $course_id );
		if ( $course_id < 1 ) {
			return;
		}

		$previous_quiz = absint( get_post_meta( $course_id, self::COURSE_BINDING, true ) );
		if ( $previous_quiz > 0 && $previous_quiz !== $quiz_id ) {
			delete_post_meta( $previous_quiz, self::REVERSE_BINDING );
		}
		if ( $quiz_id > 0 ) {
			$previous_course = self::course_for_quiz( $quiz_id );
			if ( $previous_course > 0 && $previous_course !== $course_id ) {
				delete_post_meta( $previous_course, self::COURSE_BINDING );
			}
			update_post_meta( $quiz_id, self::REVERSE_BINDING, $course_id );
		}
		update_post_meta( $course_id, self::COURSE_BINDING, $quiz_id );
	}

	/**
	 * Read the sanitized question set for a quiz.
	 *
	 * @param int $quiz_id Quiz post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function questions( int $quiz_id ): array {
		return self::sanitize_questions( get_post_meta( absint( $quiz_id ), self::QUESTIONS_META, true ) );
	}

	/**
	 * Quiz configuration with defaults.
	 *
	 * @param int $quiz_id Quiz post ID.
	 * @return array{pass_percentage:int,max_attempts:int,require_lessons_complete:bool,course_id:int}
	 */
	public static function config( int $quiz_id ): array {
		$quiz_id = absint( $quiz_id );
		$pass    = get_post_meta( $quiz_id, '_slms_quiz_pass_percentage', true );
		$max     = get_post_meta( $quiz_id, '_slms_quiz_max_attempts', true );
		$require = get_post_meta( $quiz_id, '_slms_quiz_require_lessons_complete', true );

		return array(
			'pass_percentage'          => '' === $pass ? 80 : min( 100, absint( $pass ) ),
			'max_attempts'             => '' === $max ? 0 : absint( $max ),
			'require_lessons_complete' => '' === $require ? true : rest_sanitize_boolean( $require ),
			'course_id'                => self::course_for_quiz( $quiz_id ),
		);
	}

	/**
	 * Persist quiz configuration and questions from the admin builder.
	 *
	 * @param int                  $quiz_id Quiz post ID.
	 * @param array<string, mixed> $input   Builder payload.
	 * @return array<string, mixed> Saved configuration.
	 */
	public static function update_config( int $quiz_id, array $input ): array {
		$quiz_id = absint( $quiz_id );

		if ( array_key_exists( 'questions', $input ) ) {
			update_post_meta( $quiz_id, self::QUESTIONS_META, self::sanitize_questions( $input['questions'] ) );
		}
		if ( array_key_exists( 'pass_percentage', $input ) ) {
			update_post_meta( $quiz_id, '_slms_quiz_pass_percentage', min( 100, absint( $input['pass_percentage'] ) ) );
		}
		if ( array_key_exists( 'max_attempts', $input ) ) {
			update_post_meta( $quiz_id, '_slms_quiz_max_attempts', absint( $input['max_attempts'] ) );
		}
		if ( array_key_exists( 'require_lessons_complete', $input ) ) {
			update_post_meta( $quiz_id, '_slms_quiz_require_lessons_complete', rest_sanitize_boolean( $input['require_lessons_complete'] ) );
		}
		if ( array_key_exists( 'course_id', $input ) ) {
			$course_id = absint( $input['course_id'] );
			if ( $course_id > 0 && SLMS_Post_Types::COURSE === get_post_type( $course_id ) ) {
				self::bind_course( $quiz_id, $course_id );
			} else {
				$previous_course = self::course_for_quiz( $quiz_id );
				if ( $previous_course > 0 ) {
					delete_post_meta( $previous_course, self::COURSE_BINDING );
				}
				delete_post_meta( $quiz_id, self::REVERSE_BINDING );
			}
		}

		return self::config( $quiz_id );
	}

	/**
	 * Normalize a raw question set into the stored schema.
	 *
	 * Accepts an array or a JSON string. Unknown types and empty prompts are
	 * dropped; correct-answer keys are constrained to the declared options.
	 *
	 * @param mixed $raw Raw questions.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_questions( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$questions = array();
		$seen_ids  = array();
		foreach ( array_values( $raw ) as $index => $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}
			$type = sanitize_key( (string) ( $question['type'] ?? '' ) );
			if ( ! in_array( $type, self::QUESTION_TYPES, true ) ) {
				continue;
			}
			$prompt = sanitize_textarea_field( (string) ( $question['prompt'] ?? '' ) );
			if ( '' === $prompt ) {
				continue;
			}
			$id = sanitize_key( (string) ( $question['id'] ?? '' ) );
			if ( '' === $id || isset( $seen_ids[ $id ] ) ) {
				$id = 'q' . ( $index + 1 );
			}
			$seen_ids[ $id ] = true;

			$options = array();
			if ( in_array( $type, array( 'single_choice', 'multi_choice' ), true ) ) {
				$option_ids = array();
				foreach ( array_values( (array) ( $question['options'] ?? array() ) ) as $option_index => $option ) {
					$label = sanitize_text_field( (string) ( is_array( $option ) ? ( $option['label'] ?? '' ) : $option ) );
					if ( '' === $label ) {
						continue;
					}
					$option_id = sanitize_key( (string) ( is_array( $option ) ? ( $option['id'] ?? '' ) : '' ) );
					if ( '' === $option_id || isset( $option_ids[ $option_id ] ) ) {
						$option_id = 'o' . ( $option_index + 1 );
					}
					$option_ids[ $option_id ] = true;
					$options[]                = array(
						'id'    => $option_id,
						'label' => $label,
					);
				}
				if ( count( $options ) < 2 ) {
					continue;
				}
			}

			$correct = self::sanitize_correct( $type, $question['correct'] ?? array(), $options );
			if ( empty( $correct ) ) {
				continue;
			}

			$questions[] = array(
				'id'       => $id,
				'type'     => $type,
				'prompt'   => $prompt,
				'options'  => $options,
				'correct'  => $correct,
				'required' => rest_sanitize_boolean( $question['required'] ?? true ),
			);
		}

		return $questions;
	}

	/**
	 * Constrain a correct-answer key to the question type and options.
	 *
	 * @param string $type    Question type.
	 * @param mixed  $raw     Raw correct key.
	 * @param array  $options Declared options.
	 * @return string[]
	 */
	private static function sanitize_correct( string $type, mixed $raw, array $options ): array {
		if ( 'true_false' === $type ) {
			$value = is_array( $raw ) ? (string) reset( $raw ) : (string) $raw;
			$value = rest_sanitize_boolean( $value ) || 'true' === $value ? 'true' : 'false';
			return array( $value );
		}
		if ( 'attestation' === $type ) {
			return array( 'agree' );
		}

		$valid   = array_column( $options, 'id' );
		$correct = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', (array) $raw ) ) ) ) );
		$correct = array_values( array_intersect( $correct, $valid ) );
		sort( $correct );
		if ( 'single_choice' === $type ) {
			$correct = array_slice( $correct, 0, 1 );
		}
		return $correct;
	}

	/**
	 * Strip correct-answer keys before questions reach learners.
	 *
	 * @param array<int, array<string, mixed>> $questions Stored questions.
	 * @return array<int, array<string, mixed>>
	 */
	public static function public_questions( array $questions ): array {
		return array_map(
			static function ( array $question ): array {
				unset( $question['correct'] );
				if ( 'true_false' === $question['type'] ) {
					$question['options'] = array(
						array( 'id' => 'true', 'label' => __( 'True', 'simple-lms' ) ),
						array( 'id' => 'false', 'label' => __( 'False', 'simple-lms' ) ),
					);
				} elseif ( 'attestation' === $question['type'] ) {
					$question['options'] = array(
						array( 'id' => 'agree', 'label' => __( 'I agree', 'simple-lms' ) ),
					);
				}
				return $question;
			},
			$questions
		);
	}

	/**
	 * Read the immutable attempt log for a user, optionally filtered by quiz.
	 *
	 * @param int $user_id User ID.
	 * @param int $quiz_id Quiz post ID (0 = all quizzes).
	 * @return array<int, array<string, mixed>>
	 */
	public static function attempts( int $user_id, int $quiz_id = 0 ): array {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		$stored  = get_user_meta( $user_id, self::ATTEMPTS_META, true );
		$stored  = is_array( $stored ) ? array_values( $stored ) : array();
		if ( $quiz_id < 1 ) {
			return $stored;
		}
		return array_values( array_filter( $stored, static fn( $attempt ): bool => is_array( $attempt ) && absint( $attempt['quiz_id'] ?? 0 ) === absint( $quiz_id ) ) );
	}

	/**
	 * Normalize submitted answers against the question set.
	 *
	 * @param array<int, array<string, mixed>> $questions Stored questions.
	 * @param array<string, mixed>             $answers   Raw answers keyed by question ID.
	 * @return array<string, string[]>
	 */
	public static function normalize_answers( array $questions, array $answers ): array {
		$normalized = array();
		foreach ( $questions as $question ) {
			$raw = $answers[ $question['id'] ] ?? null;
			if ( 'attestation' === $question['type'] ) {
				$normalized[ $question['id'] ] = rest_sanitize_boolean( $raw ) || 'agree' === $raw ? array( 'agree' ) : array();
				continue;
			}
			$values = array_values( array_unique( array_filter( array_map( static fn( $value ): string => is_scalar( $value ) ? (string) $value : '', (array) $raw ), static fn( string $value ): bool => '' !== $value ) ) );
			sort( $values );
			if ( 'single_choice' === $question['type'] || 'true_false' === $question['type'] ) {
				$values = array_slice( $values, 0, 1 );
			}
			$normalized[ $question['id'] ] = $values;
		}
		return $normalized;
	}

	/**
	 * Grade a normalized answer set server-side.
	 *
	 * Every attestation must be signed for a pass, regardless of score.
	 *
	 * @param array<int, array<string, mixed>> $questions Stored questions.
	 * @param array<string, string[]>          $answers   Normalized answers.
	 * @param int                              $pass_percentage Passing threshold.
	 * @return array{score:int,passed:bool,correct:int,total:int}
	 */
	public static function grade( array $questions, array $answers, int $pass_percentage ): array {
		$total   = count( $questions );
		$correct = 0;
		$signed  = true;
		foreach ( $questions as $question ) {
			$submitted = $answers[ $question['id'] ] ?? array();
			$expected  = (array) $question['correct'];
			sort( $expected );
			if ( $submitted === $expected ) {
				++$correct;
			} elseif ( 'attestation' === $question['type'] ) {
				$signed = false;
			}
		}
		$score = $total > 0 ? (int) round( ( $correct / $total ) * 100 ) : 0;

		return array(
			'score'   => $score,
			'passed'  => $total > 0 && $signed && $score >= $pass_percentage,
			'correct' => $correct,
			'total'   => $total,
		);
	}

	/**
	 * Validate, grade, and log a quiz submission.
	 *
	 * @param int                  $quiz_id Quiz post ID.
	 * @param array<string, mixed> $answers Raw answers keyed by question ID.
	 * @param int                  $user_id User ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function submit( int $quiz_id, array $answers, int $user_id = 0 ): array|\WP_Error {
		$quiz_id = absint( $quiz_id );
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();

		if ( 'native_quiz' !== SLMS_Providers::verification_provider() ) {
			return new \WP_Error( 'simple_lms_quiz_disabled', __( 'Native quizzes are not enabled on this site.', 'simple-lms' ), array( 'status' => 403 ) );
		}
		if ( $quiz_id < 1 || SLMS_Post_Types::QUIZ !== get_post_type( $quiz_id ) || 'publish' !== get_post_status( $quiz_id ) ) {
			return new \WP_Error( 'simple_lms_quiz_missing', __( 'The quiz is not available.', 'simple-lms' ), array( 'status' => 404 ) );
		}

		$config    = self::config( $quiz_id );
		$course_id = $config['course_id'];
		if ( $course_id < 1 || ! SLMS_Access::can_access( $course_id, $user_id ) ) {
			return new \WP_Error( 'simple_lms_quiz_no_access', __( 'Your account does not have access to this course.', 'simple-lms' ), array( 'status' => 403 ) );
		}
		if ( $config['require_lessons_complete'] && ! SLMS_Progress::course_progress( $course_id, $user_id )['complete'] ) {
			return new \WP_Error( 'simple_lms_quiz_locked', __( 'Complete every lesson before submitting the quiz.', 'simple-lms' ), array( 'status' => 403 ) );
		}

		$used = count( self::attempts( $user_id, $quiz_id ) );
		if ( $config['max_attempts'] > 0 && $used >= $config['max_attempts'] ) {
			return new \WP_Error( 'simple_lms_quiz_attempt_limit', __( 'No quiz attempts remain.', 'simple-lms' ), array( 'status' => 403 ) );
		}

		$questions = self::questions( $quiz_id );
		if ( empty( $questions ) ) {
			return new \WP_Error( 'simple_lms_quiz_empty', __( 'The quiz has no questions yet.', 'simple-lms' ), array( 'status' => 400 ) );
		}

		$normalized = self::normalize_answers( $questions, $answers );
		$result     = self::grade( $questions, $normalized, $config['pass_percentage'] );
		$attempt_id = wp_generate_uuid4();

		$attempt = array(
			'id'              => $attempt_id,
			'quiz_id'         => $quiz_id,
			'course_id'       => $course_id,
			'score'           => $result['score'],
			'passed'          => $result['passed'],
			'pass_percentage' => $config['pass_percentage'],
			'question_count'  => $result['total'],
			'answers_snapshot' => $normalized,
			'submitted_at'    => current_time( 'mysql' ),
		);

		// Attempt records are append-only; existing entries are never rewritten.
		$stored   = get_user_meta( $user_id, self::ATTEMPTS_META, true );
		$stored   = is_array( $stored ) ? array_values( $stored ) : array();
		$stored[] = $attempt;
		update_user_meta( $user_id, self::ATTEMPTS_META, $stored );

		/**
		 * Fires after a quiz attempt has been logged.
		 *
		 * @param array<string, mixed> $attempt Immutable attempt record.
		 * @param int                  $user_id User ID.
		 */
		do_action( 'simple_lms_quiz_attempt_submitted', $attempt, $user_id );

		if ( $result['passed'] ) {
			SLMS_Verification::verify(
				$course_id,
				$user_id,
				array(
					'provider'     => 'native_quiz',
					'reference_id' => $attempt_id,
				)
			);
		}

		return array(
			'success'            => true,
			'attempt_id'         => $attempt_id,
			'quiz_id'            => $quiz_id,
			'course_id'          => $course_id,
			'score'              => $result['score'],
			'passed'             => $result['passed'],
			'pass_percentage'    => $config['pass_percentage'],
			'attempts_used'      => $used + 1,
			'attempts_remaining' => $config['max_attempts'] > 0 ? max( 0, $config['max_attempts'] - $used - 1 ) : null,
			'certificate_url'    => $result['passed'] ? SLMS_Providers::certificate_url( $course_id, $user_id ) : '',
		);
	}

	/**
	 * Build the learner-facing quiz payload with answer keys stripped.
	 *
	 * @param int $quiz_id Quiz post ID.
	 * @param int $user_id User ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function learner_payload( int $quiz_id, int $user_id = 0 ): array|\WP_Error {
		$quiz_id = absint( $quiz_id );
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();

		if ( $quiz_id < 1 || SLMS_Post_Types::QUIZ !== get_post_type( $quiz_id ) || 'publish' !== get_post_status( $quiz_id ) ) {
			return new \WP_Error( 'simple_lms_quiz_missing', __( 'The quiz is not available.', 'simple-lms' ), array( 'status' => 404 ) );
		}

		$config    = self::config( $quiz_id );
		$course_id = $config['course_id'];
		if ( $course_id < 1 || ! SLMS_Access::can_access( $course_id, $user_id ) ) {
			return new \WP_Error( 'simple_lms_quiz_no_access', __( 'Your account does not have access to this course.', 'simple-lms' ), array( 'status' => 403 ) );
		}

		$progress = SLMS_Progress::course_progress( $course_id, $user_id );
		$locked   = $config['require_lessons_complete'] && ! $progress['complete'];
		$used     = count( self::attempts( $user_id, $quiz_id ) );
		$verified = SLMS_Progress::is_verified( $course_id, $user_id );

		$states = array();
		foreach ( SLMS_Certificate_Renderer::states() as $code => $name ) {
			$states[] = array( 'code' => $code, 'name' => $name );
		}

		return array(
			'id'                       => $quiz_id,
			'title'                    => get_the_title( $quiz_id ),
			'course_id'                => $course_id,
			'pass_percentage'          => $config['pass_percentage'],
			'max_attempts'             => $config['max_attempts'],
			'require_lessons_complete' => $config['require_lessons_complete'],
			'questions'                => self::public_questions( self::questions( $quiz_id ) ),
			'attempts_used'            => $used,
			'attempts_remaining'       => $config['max_attempts'] > 0 ? max( 0, $config['max_attempts'] - $used ) : null,
			'locked'                   => $locked,
			'lock_reason'              => $locked ? __( 'Complete every lesson to unlock the quiz.', 'simple-lms' ) : '',
			'progress'                 => $progress,
			'verified'                 => $verified,
			'certificate_url'          => $verified ? SLMS_Providers::certificate_url( $course_id, $user_id ) : '',
			'student_state'            => SLMS_Certificate_Renderer::student_state( $user_id ),
			'states'                   => $states,
		);
	}

	/**
	 * Native verification URL: the course page anchors to the quiz section.
	 *
	 * @param int $course_id Course post ID.
	 * @return string
	 */
	public static function verification_url( int $course_id ): string {
		if ( self::quiz_for_course( $course_id ) < 1 ) {
			return '';
		}
		$url = (string) get_permalink( $course_id );
		return '' !== $url ? $url . '#simple-lms-quiz' : '';
	}

	/**
	 * Filter callback for the provider router's native verification URL.
	 *
	 * @param string $url       Default URL.
	 * @param int    $course_id Course post ID.
	 * @return string
	 */
	public static function native_verification_url( string $url, int $course_id ): string {
		$native = self::verification_url( $course_id );
		return '' !== $native ? $native : $url;
	}

	/**
	 * Auto-place the quiz section on single course pages.
	 *
	 * @param string $content Course content.
	 * @return string
	 */
	public static function filter_course_content( string $content ): string {
		if ( ! is_singular( SLMS_Post_Types::COURSE ) || 'native_quiz' !== SLMS_Providers::verification_provider() ) {
			return $content;
		}
		$course_id = absint( get_queried_object_id() );
		$quiz_id   = self::quiz_for_course( $course_id );
		if ( $quiz_id < 1 || str_contains( $content, 'data-simple-lms-quiz' ) ) {
			return $content;
		}

		return $content . self::render_quiz( $quiz_id, $course_id );
	}

	/**
	 * Render the quiz runner container and enqueue its assets.
	 *
	 * @param int $quiz_id   Quiz post ID.
	 * @param int $course_id Course context (0 resolves the binding).
	 * @return string
	 */
	public static function render_quiz( int $quiz_id, int $course_id = 0 ): string {
		$quiz_id = absint( $quiz_id );
		if ( $quiz_id < 1 || SLMS_Post_Types::QUIZ !== get_post_type( $quiz_id ) || 'publish' !== get_post_status( $quiz_id ) ) {
			return '';
		}
		$course_id = $course_id > 0 ? absint( $course_id ) : self::course_for_quiz( $quiz_id );

		self::enqueue_assets( $quiz_id, $course_id );

		return sprintf(
			'<section id="simple-lms-quiz" class="simple-lms-quiz" data-simple-lms-quiz data-quiz-id="%d" data-course-id="%d">' .
			'<h2>%s</h2><p>%s</p><noscript>%s</noscript></section>',
			$quiz_id,
			$course_id,
			esc_html( get_the_title( $quiz_id ) ),
			esc_html__( 'Loading quiz…', 'simple-lms' ),
			esc_html__( 'JavaScript is required to take this quiz.', 'simple-lms' )
		);
	}

	/**
	 * Register frontend quiz assets.
	 *
	 * @return void
	 */
	public static function register_assets(): void {
		$script = SLMS_PLUGIN_DIR . 'build/frontend/quiz.js';
		if ( file_exists( $script ) ) {
			wp_register_script( 'simple-lms-quiz', SLMS_PLUGIN_URL . 'build/frontend/quiz.js', array(), (string) filemtime( $script ), true );
		}
		$style = SLMS_PLUGIN_DIR . 'build/frontend/quiz.css';
		if ( file_exists( $style ) ) {
			wp_register_style( 'simple-lms-quiz', SLMS_PLUGIN_URL . 'build/frontend/quiz.css', array(), (string) filemtime( $style ) );
		}
	}

	/**
	 * Enqueue the quiz runner with its configuration.
	 *
	 * @param int $quiz_id   Quiz post ID.
	 * @param int $course_id Course post ID.
	 * @return void
	 */
	public static function enqueue_assets( int $quiz_id, int $course_id ): void {
		if ( ! wp_script_is( 'simple-lms-quiz', 'registered' ) ) {
			self::register_assets();
		}
		if ( ! wp_script_is( 'simple-lms-quiz', 'registered' ) ) {
			return;
		}
		wp_enqueue_script( 'simple-lms-quiz' );
		wp_enqueue_style( 'simple-lms-quiz' );
		wp_localize_script(
			'simple-lms-quiz',
			'simpleLMSQuiz',
			array(
				'restUrl'  => esc_url_raw( rest_url( SLMS_REST_API::NAMESPACE ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'quizId'   => absint( $quiz_id ),
				'courseId' => absint( $course_id ),
				'loggedIn' => is_user_logged_in(),
				'messages' => array(
					'submit'    => __( 'Submit answers', 'simple-lms' ),
					'submitting' => __( 'Grading…', 'simple-lms' ),
					'passed'    => __( 'You passed.', 'simple-lms' ),
					'failed'    => __( 'You did not pass.', 'simple-lms' ),
					'retry'     => __( 'Try again', 'simple-lms' ),
					'locked'    => __( 'Complete every lesson to unlock the quiz.', 'simple-lms' ),
					'noAttempts' => __( 'No quiz attempts remain.', 'simple-lms' ),
					'error'     => __( 'The quiz could not be submitted. Please try again.', 'simple-lms' ),
					'certificate' => __( 'Download certificate', 'simple-lms' ),
					'signIn'    => __( 'Sign in to take this quiz.', 'simple-lms' ),
					'required'  => __( 'Answer every question before submitting.', 'simple-lms' ),
					'passMark'  => __( 'Pass mark', 'simple-lms' ),
					'attemptsRemaining' => __( 'Attempts remaining', 'simple-lms' ),
					'confirmState' => __( 'Confirm your state for certificate compliance', 'simple-lms' ),
					'stateHint' => __( 'Some states require specific wording on your certificate. Confirm or correct your state before submitting.', 'simple-lms' ),
					'stateRequired' => __( 'Select your state before submitting.', 'simple-lms' ),
					'selectState' => __( 'Select your state…', 'simple-lms' ),
				),
			)
		);
	}
}