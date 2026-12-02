<?php
/**
 * Versioned REST API.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes completion and settings endpoints under /simple-lms/v1.
 */
final class SLMS_REST_API {
	/**
	 * REST namespace.
	 */
	public const NAMESPACE = 'simple-lms/v1';

	/**
	 * Register REST hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/complete',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'complete' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'lesson_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'course_id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'courses' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'args'                => array(
					'search'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'per_page' => array( 'type' => 'integer', 'default' => 100, 'minimum' => 1, 'maximum' => 200 ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lessons',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'lessons' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'args'                => array(
					'search'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'per_page' => array( 'type' => 'integer', 'default' => 100, 'minimum' => 1, 'maximum' => 200 ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/videos',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'videos' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'args'                => array(
					'search'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/lessons',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'update_course_lessons' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'args'                => array(
					'id'         => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					'lesson_ids' => array( 'type' => 'array', 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'quizzes' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_quiz' ),
					'permission_callback' => static fn(): bool => is_user_logged_in(),
					'args'                => array(
						'id'      => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
						'context' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'update_quiz' ),
					'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
					'args'                => array(
						'id' => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/submit',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'submit_quiz' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'id'      => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					'answers' => array( 'type' => 'object', 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/certificates/(?P<code>[a-f0-9\-]+)/download',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'download_certificate' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'code' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/certificates',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'certificate_templates' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/certificates/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_certificate_template' ),
					'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
					'args'                => array(
						'id' => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'update_certificate_template' ),
					'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
					'args'                => array(
						'id' => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/certificates/(?P<id>\d+)/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'preview_certificate' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'id'     => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					'format' => array( 'type' => 'string', 'default' => 'html', 'sanitize_callback' => 'sanitize_key' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/me/state',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'update_student_state' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'state' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pmpro/levels',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'pmpro_levels' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/notifications/test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'test_notification' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'recipient_email' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email' ),
					'course_id'       => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					'student_state'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_settings' ),
					'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'update_settings' ),
					'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				),
			)
		);
	}

	/**
	 * Record a lesson completion and return current course progress.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function complete( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$lesson_id = absint( $request->get_param( 'lesson_id' ) );
		$course_id = absint( $request->get_param( 'course_id' ) );
		$user_id   = get_current_user_id();

		if ( ! SLMS_Progress::mark_lesson_complete( $lesson_id, $course_id, $user_id ) ) {
			return new \WP_Error(
				'simple_lms_cannot_complete',
				__( 'The lesson could not be completed. Confirm enrollment and course access.', 'simple-lms' ),
				array( 'status' => 403 )
			);
		}

		$course_id = SLMS_Progress::resolve_course_id( $lesson_id, $course_id );
		$progress  = SLMS_Progress::course_progress( $course_id, $user_id );

		return new \WP_REST_Response(
			array(
				'success'          => true,
				'lesson_id'        => $lesson_id,
				'course_id'        => $course_id,
				'progress'         => $progress,
				'next_step_url'    => SLMS_Progress::get_next_step_url( $course_id, $lesson_id, $user_id ),
				'verification_url' => $progress['complete'] ? SLMS_Providers::verification_url( $course_id ) : '',
			),
			200
		);
	}

	/**
	 * List courses for the curriculum builder.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function courses( \WP_REST_Request $request ): \WP_REST_Response {
		$posts = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::COURSE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => (int) $request->get_param( 'per_page' ),
				's'              => (string) $request->get_param( 'search' ),
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			)
		);
		$items = array_map(
			static fn( \WP_Post $post ): array => array(
				'id'         => $post->ID,
				'title'      => get_the_title( $post ),
				'status'     => $post->post_status,
				'url'        => (string) get_permalink( $post ),
				'lesson_ids' => SLMS_Relationships::get_course_lesson_ids( $post->ID, true ),
			),
			$posts
		);
		return new \WP_REST_Response( array( 'courses' => $items ), 200 );
	}

	/**
	 * List canonical lessons for the curriculum builder.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function lessons( \WP_REST_Request $request ): \WP_REST_Response {
		$posts = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::LESSON,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => (int) $request->get_param( 'per_page' ),
				's'              => (string) $request->get_param( 'search' ),
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			)
		);
		$items = array_map(
			static fn( \WP_Post $post ): array => array(
				'id'         => $post->ID,
				'title'      => get_the_title( $post ),
				'status'     => $post->post_status,
				'video_id'    => SLMS_Post_Types::presto_video_id( $post->ID ),
				'course_ids' => SLMS_Relationships::get_lesson_courses( $post->ID, true ),
			),
			$posts
		);
		return new \WP_REST_Response( array( 'lessons' => $items ), 200 );
	}

	/**
	 * Search the video library for the lesson video picker.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function videos( \WP_REST_Request $request ): \WP_REST_Response {
		$per_page = max( 1, (int) $request->get_param( 'per_page' ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );

		if ( ! post_type_exists( 'pp_video_block' ) ) {
			return new \WP_REST_Response(
				array(
					'videos'        => array(),
					'presto_active' => false,
					'total'         => 0,
					'page'          => $page,
					'per_page'      => $per_page,
				),
				200
			);
		}

		$query = array(
			'post_type'   => 'pp_video_block',
			'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
			's'           => (string) $request->get_param( 'search' ),
			'orderby'     => array( 'title' => 'ASC' ),
		);

		$total = count( get_posts( array_merge( $query, array( 'posts_per_page' => -1, 'fields' => 'ids' ) ) ) );
		$posts = get_posts(
			array_merge(
				$query,
				array(
					'posts_per_page' => $per_page,
					'offset'         => ( $page - 1 ) * $per_page,
				)
			)
		);
		$items = array_map(
			static fn( \WP_Post $post ): array => array(
				'id'     => $post->ID,
				'title'  => get_the_title( $post ),
				'status' => $post->post_status,
			),
			$posts
		);

		return new \WP_REST_Response(
			array(
				'videos'        => $items,
				'presto_active' => true,
				'total'         => $total,
				'page'          => $page,
				'per_page'      => $per_page,
			),
			200
		);
	}

	/**
	 * Save a course's ordered canonical lesson list.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_course_lessons( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$course_id = absint( $request->get_param( 'id' ) );
		if ( SLMS_Post_Types::COURSE !== get_post_type( $course_id ) || ! current_user_can( 'edit_post', $course_id ) ) {
			return new \WP_Error( 'simple_lms_cannot_edit_course', __( 'You cannot edit this course.', 'simple-lms' ), array( 'status' => 403 ) );
		}
		$lesson_ids = $request->get_param( 'lesson_ids' );
		if ( ! is_array( $lesson_ids ) || ! SLMS_Relationships::set_course_lesson_ids( $course_id, $lesson_ids ) ) {
			return new \WP_Error( 'simple_lms_invalid_curriculum', __( 'The curriculum contains invalid lessons.', 'simple-lms' ), array( 'status' => 400 ) );
		}
		return new \WP_REST_Response(
			array(
				'success'    => true,
				'course_id'  => $course_id,
				'lesson_ids' => SLMS_Relationships::get_course_lesson_ids( $course_id, true ),
			),
			200
		);
	}

	/**
	 * List quizzes for the admin Quiz Builder.
	 *
	 * @return \WP_REST_Response
	 */
	public static function quizzes(): \WP_REST_Response {
		$posts = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::QUIZ,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 200,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);
		$items = array_map(
			static function ( \WP_Post $post ): array {
				$config = SLMS_Quizzes::config( $post->ID );
				return array(
					'id'                       => $post->ID,
					'title'                    => get_the_title( $post ),
					'status'                   => $post->post_status,
					'course_id'                => $config['course_id'],
					'question_count'           => count( SLMS_Quizzes::questions( $post->ID ) ),
					'pass_percentage'          => $config['pass_percentage'],
					'max_attempts'             => $config['max_attempts'],
					'require_lessons_complete' => $config['require_lessons_complete'],
				);
			},
			$posts
		);
		return new \WP_REST_Response( array( 'quizzes' => $items ), 200 );
	}

	/**
	 * Get one quiz: sanitized learner payload, or the full editor payload.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_quiz( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$quiz_id = absint( $request->get_param( 'id' ) );

		if ( 'edit' === (string) $request->get_param( 'context' ) ) {
			if ( ! current_user_can( 'edit_post', $quiz_id ) ) {
				return new \WP_Error( 'simple_lms_cannot_edit_quiz', __( 'You cannot edit this quiz.', 'simple-lms' ), array( 'status' => 403 ) );
			}
			if ( SLMS_Post_Types::QUIZ !== get_post_type( $quiz_id ) ) {
				return new \WP_Error( 'simple_lms_quiz_missing', __( 'The quiz is not available.', 'simple-lms' ), array( 'status' => 404 ) );
			}
			$config = SLMS_Quizzes::config( $quiz_id );
			return new \WP_REST_Response(
				array(
					'id'                       => $quiz_id,
					'title'                    => get_the_title( $quiz_id ),
					'status'                   => get_post_status( $quiz_id ),
					'course_id'                => $config['course_id'],
					'pass_percentage'          => $config['pass_percentage'],
					'max_attempts'             => $config['max_attempts'],
					'require_lessons_complete' => $config['require_lessons_complete'],
					'questions'                => SLMS_Quizzes::questions( $quiz_id ),
				),
				200
			);
		}

		$payload = SLMS_Quizzes::learner_payload( $quiz_id );
		if ( $payload instanceof \WP_Error ) {
			return $payload;
		}
		return new \WP_REST_Response( $payload, 200 );
	}

	/**
	 * Create or update a quiz from the admin Quiz Builder.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_quiz( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$quiz_id = absint( $request->get_param( 'id' ) );
		$params  = (array) $request->get_params();

		if ( $quiz_id < 1 ) {
			$title = sanitize_text_field( (string) ( $params['title'] ?? '' ) );
			if ( '' === $title ) {
				return new \WP_Error( 'simple_lms_quiz_title_required', __( 'A quiz title is required.', 'simple-lms' ), array( 'status' => 400 ) );
			}
			$quiz_id = wp_insert_post(
				array(
					'post_type'   => SLMS_Post_Types::QUIZ,
					'post_status' => 'publish',
					'post_title'  => $title,
				),
				true
			);
			if ( $quiz_id instanceof \WP_Error ) {
				return $quiz_id;
			}
		} elseif ( SLMS_Post_Types::QUIZ !== get_post_type( $quiz_id ) || ! current_user_can( 'edit_post', $quiz_id ) ) {
			return new \WP_Error( 'simple_lms_cannot_edit_quiz', __( 'You cannot edit this quiz.', 'simple-lms' ), array( 'status' => 403 ) );
		} elseif ( isset( $params['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $quiz_id,
					'post_title' => sanitize_text_field( (string) $params['title'] ),
				)
			);
		}

		$config = SLMS_Quizzes::update_config( $quiz_id, $params );

		return new \WP_REST_Response(
			array(
				'success'                  => true,
				'id'                       => $quiz_id,
				'title'                    => get_the_title( $quiz_id ),
				'course_id'                => $config['course_id'],
				'pass_percentage'          => $config['pass_percentage'],
				'max_attempts'             => $config['max_attempts'],
				'require_lessons_complete' => $config['require_lessons_complete'],
				'questions'                => SLMS_Quizzes::questions( $quiz_id ),
			),
			200
		);
	}

	/**
	 * Grade and log an enrolled learner's quiz submission.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function submit_quiz( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$answers = $request->get_param( 'answers' );
		$result  = SLMS_Quizzes::submit( absint( $request->get_param( 'id' ) ), is_array( $answers ) ? $answers : array() );
		if ( $result instanceof \WP_Error ) {
			return $result;
		}
		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Stream a native certificate download after an ownership check.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_Error
	 */
	public static function download_certificate( \WP_REST_Request $request ): \WP_Error {
		$code  = (string) $request->get_param( 'code' );
		$found = SLMS_Certificates::find_by_code( $code );
		if ( null === $found ) {
			return new \WP_Error( 'simple_lms_certificate_missing', __( 'The certificate was not found.', 'simple-lms' ), array( 'status' => 404 ) );
		}
		if ( ! SLMS_Certificates::can_download( $code ) ) {
			return new \WP_Error( 'simple_lms_certificate_forbidden', __( 'You cannot download this certificate.', 'simple-lms' ), array( 'status' => 403 ) );
		}

		SLMS_Certificates::stream( $code );
		return new \WP_Error( 'simple_lms_certificate_stream_failed', __( 'The certificate could not be streamed.', 'simple-lms' ), array( 'status' => 500 ) );
	}

	/**
	 * List certificate templates for the Visual Certificate Builder.
	 *
	 * @return \WP_REST_Response
	 */
	public static function certificate_templates(): \WP_REST_Response {
		$posts   = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::CERTIFICATE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 200,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);
		$default = absint( SLMS_Settings::get( 'default_certificate_template_id', 0 ) );
		$items   = array_map(
			static function ( \WP_Post $post ) use ( $default ): array {
				$design    = SLMS_Certificate_Renderer::design_for( $post->ID );
				$overrides = 0;
				foreach ( $design['blocks'] as $block ) {
					if ( 'state_text' === $block['type'] ) {
						$overrides += count( $block['state_overrides'] ?? array() );
					}
				}
				return array(
					'id'                   => $post->ID,
					'title'                => get_the_title( $post ),
					'status'               => $post->post_status,
					'bound_course_ids'     => self::courses_bound_to_template( $post->ID ),
					'is_default'           => $default === $post->ID,
					'state_override_count' => $overrides,
					'modified'             => $post->post_modified,
				);
			},
			$posts
		);
		return new \WP_REST_Response( array( 'certificates' => $items ), 200 );
	}

	/**
	 * Get one template with the full builder metadata (id 0 = new draft).
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_certificate_template( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$template_id = absint( $request->get_param( 'id' ) );
		if ( $template_id > 0 && SLMS_Post_Types::CERTIFICATE !== get_post_type( $template_id ) ) {
			return new \WP_Error( 'simple_lms_certificate_missing', __( 'The certificate template was not found.', 'simple-lms' ), array( 'status' => 404 ) );
		}

		$courses = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::COURSE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);

		$states = array();
		foreach ( SLMS_Certificate_Renderer::states() as $code => $name ) {
			$states[] = array( 'code' => $code, 'name' => $name );
		}
		$merge_tags = array();
		foreach ( SLMS_Certificate_Renderer::merge_tags() as $tag => $label ) {
			$merge_tags[] = array( 'tag' => $tag, 'label' => $label );
		}

		return new \WP_REST_Response(
			array(
				'id'               => $template_id,
				'title'            => $template_id > 0 ? get_the_title( $template_id ) : '',
				'design'           => SLMS_Certificate_Renderer::design_for( $template_id ),
				'bound_course_ids' => $template_id > 0 ? self::courses_bound_to_template( $template_id ) : array(),
				'is_default'       => $template_id > 0 && absint( SLMS_Settings::get( 'default_certificate_template_id', 0 ) ) === $template_id,
				'schema_version'   => SLMS_Certificate_Renderer::SCHEMA_VERSION,
				'merge_tags'       => $merge_tags,
				'states'           => $states,
				'fonts'            => SLMS_Certificate_Renderer::available_fonts(),
				'courses'          => array_map(
					static fn( \WP_Post $course ): array => array(
						'id'    => $course->ID,
						'title' => get_the_title( $course ),
					),
					$courses
				),
				'presets'          => SLMS_Certificate_Renderer::presets(),
			),
			200
		);
	}

	/**
	 * Create (id 0) or update a certificate template and its course bindings.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_certificate_template( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$template_id = absint( $request->get_param( 'id' ) );
		$params      = (array) $request->get_params();

		if ( $template_id < 1 ) {
			$title = sanitize_text_field( (string) ( $params['title'] ?? '' ) );
			if ( '' === $title ) {
				return new \WP_Error( 'simple_lms_certificate_title_required', __( 'A certificate title is required.', 'simple-lms' ), array( 'status' => 400 ) );
			}
			$template_id = wp_insert_post(
				array(
					'post_type'   => SLMS_Post_Types::CERTIFICATE,
					'post_status' => 'publish',
					'post_title'  => $title,
				),
				true
			);
			if ( $template_id instanceof \WP_Error ) {
				return $template_id;
			}
		} elseif ( SLMS_Post_Types::CERTIFICATE !== get_post_type( $template_id ) ) {
			return new \WP_Error( 'simple_lms_certificate_missing', __( 'The certificate template was not found.', 'simple-lms' ), array( 'status' => 404 ) );
		} elseif ( isset( $params['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $template_id,
					'post_title' => sanitize_text_field( (string) $params['title'] ),
				)
			);
		}

		if ( isset( $params['design'] ) ) {
			$design = SLMS_Certificate_Renderer::sanitize_design( $params['design'] );
			update_post_meta( $template_id, SLMS_Certificate_Renderer::DESIGN_META, $design );
			update_post_meta( $template_id, SLMS_Certificate_Renderer::VERSION_META, SLMS_Certificate_Renderer::SCHEMA_VERSION );
		}

		if ( isset( $params['bound_course_ids'] ) && is_array( $params['bound_course_ids'] ) ) {
			$bound = array_map( 'absint', $params['bound_course_ids'] );
			foreach ( get_posts( array( 'post_type' => SLMS_Post_Types::COURSE, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => 200 ) ) as $course ) {
				$current = absint( get_post_meta( $course->ID, SLMS_Certificates::TEMPLATE_META, true ) );
				if ( in_array( $course->ID, $bound, true ) ) {
					update_post_meta( $course->ID, SLMS_Certificates::TEMPLATE_META, $template_id );
				} elseif ( $current === $template_id ) {
					update_post_meta( $course->ID, SLMS_Certificates::TEMPLATE_META, 0 );
				}
			}
		}

		if ( array_key_exists( 'is_default', $params ) ) {
			$is_default = rest_sanitize_boolean( $params['is_default'] );
			$current    = absint( SLMS_Settings::get( 'default_certificate_template_id', 0 ) );
			if ( $is_default && $current !== $template_id ) {
				SLMS_Settings::update( array( 'default_certificate_template_id' => $template_id ) );
			} elseif ( ! $is_default && $current === $template_id ) {
				SLMS_Settings::update( array( 'default_certificate_template_id' => 0 ) );
			}
		}

		return new \WP_REST_Response(
			array(
				'success'          => true,
				'id'               => $template_id,
				'title'            => get_the_title( $template_id ),
				'design'           => SLMS_Certificate_Renderer::design_for( $template_id ),
				'bound_course_ids' => self::courses_bound_to_template( $template_id ),
				'is_default'       => absint( SLMS_Settings::get( 'default_certificate_template_id', 0 ) ) === $template_id,
			),
			200
		);
	}

	/**
	 * Live preview of an unsaved design draft with a simulated learner context.
	 *
	 * `?format=html` returns the compiled document plus the matched variant
	 * trace; `?format=pdf` returns a watermarked PREVIEW PDF as base64.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function preview_certificate( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$template_id = absint( $request->get_param( 'id' ) );
		$params      = (array) $request->get_params();
		$design      = isset( $params['design'] )
			? SLMS_Certificate_Renderer::sanitize_design( $params['design'] )
			: SLMS_Certificate_Renderer::design_for( $template_id );

		$preview   = is_array( $params['preview_context'] ?? null ) ? $params['preview_context'] : array();
		$course_id = absint( $preview['course_id'] ?? 0 );
		$context   = SLMS_Certificate_Renderer::build_context(
			$course_id,
			get_current_user_id(),
			array(
				'student_name'     => sanitize_text_field( (string) ( $preview['student_name'] ?? __( 'Sample Student', 'simple-lms' ) ) ),
				'student_state'    => (string) ( $preview['student_state'] ?? '' ),
				'completion_date'  => (string) ( $preview['completion_date'] ?? current_time( 'mysql' ) ),
				'certificate_code' => 'preview-0000-0000-000000000000',
			)
		);
		if ( $course_id < 1 ) {
			$context['course_title'] = __( 'Sample Course', 'simple-lms' );
		}

		$compiled = SLMS_Certificate_Renderer::render_html( $design, $context );
		$payload  = array(
			'matched_state'     => $compiled['matched_state'],
			'matched_overrides' => $compiled['matched_overrides'],
			'variant'           => empty( $compiled['matched_overrides'] )
				? __( 'Base Certificate', 'simple-lms' )
				: implode( ', ', $compiled['matched_overrides'] ),
		);

		if ( 'pdf' === (string) $request->get_param( 'format' ) ) {
			$pdf = SLMS_Certificates::render_preview_pdf( $design, $context );
			if ( null === $pdf ) {
				return new \WP_Error( 'simple_lms_preview_pdf_unavailable', __( 'PDF rendering is unavailable; use the HTML preview.', 'simple-lms' ), array( 'status' => 503 ) );
			}
			$payload['pdf_base64'] = base64_encode( $pdf );
			return new \WP_REST_Response( $payload, 200 );
		}

		$payload['html'] = $compiled['html'];
		return new \WP_REST_Response( $payload, 200 );
	}

	/**
	 * Confirm or correct the learner's compliance state before issuance.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_student_state( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$raw   = (string) $request->get_param( 'state' );
		$state = SLMS_Certificate_Renderer::normalize_state( $raw );
		if ( '' === $state ) {
			return new \WP_Error( 'simple_lms_invalid_state', __( 'Select a valid US state.', 'simple-lms' ), array( 'status' => 400 ) );
		}
		update_user_meta( get_current_user_id(), SLMS_Certificate_Renderer::STATE_META, $state );
		return new \WP_REST_Response(
			array(
				'success'            => true,
				'student_state'      => $state,
				'student_state_name' => SLMS_Certificate_Renderer::states()[ $state ] ?? '',
			),
			200
		);
	}

	/**
	 * Resolve the courses bound to a certificate template.
	 *
	 * @param int $template_id Template post ID.
	 * @return int[]
	 */
	private static function courses_bound_to_template( int $template_id ): array {
		$bound = array();
		foreach ( get_posts( array( 'post_type' => SLMS_Post_Types::COURSE, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => 200 ) ) as $course ) {
			if ( absint( get_post_meta( $course->ID, SLMS_Certificates::TEMPLATE_META, true ) ) === $template_id ) {
				$bound[] = $course->ID;
			}
		}
		return $bound;
	}

	/**
	 * List PMPro levels, groups, and course bindings for admin tooling.
	 *
	 * @return \WP_REST_Response
	 */
	public static function pmpro_levels(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'active'                     => SLMS_PMPro::is_active(),
				'version'                    => defined( 'PMPRO_VERSION' ) ? PMPRO_VERSION : null,
				'levels'                     => SLMS_PMPro::levels_summary(),
				'groups'                     => array_values( SLMS_PMPro::groups() ),
				'multi_select_group_ready'   => SLMS_PMPro::multi_select_group_ready(),
			),
			200
		);
	}

	/**
	 * Send a completion-email test with a watermarked sample PDF.
	 *
	 * Accepts unsaved draft subject/body/attach_pdf so admins can verify copy
	 * before saving. Admins only; sends through SLMS_Notifications.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function test_notification( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = SLMS_Notifications::send_test(
			(string) $request->get_param( 'recipient_email' ),
			(array) $request->get_params()
		);
		if ( $result instanceof \WP_Error ) {
			return $result;
		}
		return new \WP_REST_Response( array( 'success' => true ) + $result, 200 );
	}

	/**
	 * Get settings and system status for the admin shell.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_settings(): \WP_REST_Response {
		$system = self::system_status();

		return new \WP_REST_Response(
			array(
				'settings' => SLMS_Settings::all(),
				'system'   => $system,
				'status'   => $system,
				'meta'     => self::settings_meta(),
			),
			200
		);
	}

	/**
	 * Update settings.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$settings = SLMS_Settings::update( (array) $request->get_params() );
		$system   = self::system_status();

		return new \WP_REST_Response(
			array(
				'settings' => $settings,
				'system'   => $system,
				'status'   => $system,
				'meta'     => self::settings_meta(),
			),
			200
		);
	}

	/**
	 * Build the additive picker metadata and integration diagnostics.
	 *
	 * @return array<string, mixed>
	 */
	private static function settings_meta(): array {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);

		$meta = array(
			'pages'                       => array_map(
				static fn( \WP_Post $page ): array => array(
					'id'    => $page->ID,
					'title' => get_the_title( $page ),
				),
				$pages
			),
			'forms'                       => array(),
			'pdf_templates'               => array(),
			'pdf_template_posts'          => array(),
			'certificate_templates'       => array(),
			'gravity_pdf_mismatch'        => false,
			'gravity_pdf_mismatch_reasons' => array(),
			'presto_player'               => post_type_exists( 'pp_video_block' ),
			'pmpro_levels'                => SLMS_PMPro::is_active() ? SLMS_PMPro::levels_summary() : array(),
		);

		$certificate_templates = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::CERTIFICATE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);
		foreach ( $certificate_templates as $certificate_template ) {
			$meta['certificate_templates'][] = array(
				'id'    => $certificate_template->ID,
				'title' => get_the_title( $certificate_template ),
			);
		}

		if ( class_exists( 'GFAPI' ) && method_exists( 'GFAPI', 'get_forms' ) ) {
			$forms = \GFAPI::get_forms();
			if ( is_array( $forms ) ) {
				foreach ( $forms as $form ) {
					$meta['forms'][] = array(
						'id'    => absint( $form['id'] ?? 0 ),
						'title' => (string) ( $form['title'] ?? '' ),
					);
				}
			}

			$form_id = absint( SLMS_Settings::get( 'verification_form_id', 0 ) );
			$form    = $form_id > 0 ? \GFAPI::get_form( $form_id ) : null;
			if ( is_array( $form ) ) {
				$templates = array();
				foreach ( (array) ( $form['gfpdf_form_settings'] ?? array() ) as $config ) {
					if ( empty( $config['active'] ) ) {
						continue;
					}
					$template = (string) ( $config['template'] ?? '' );
					if ( '' !== $template ) {
						$templates[] = $template;
					}
				}
				$meta['pdf_templates'] = array_values( array_unique( $templates ) );
			}
		}

		$template_posts = get_posts(
			array(
				'post_type'      => 'pdf_template',
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);
		foreach ( $template_posts as $template_post ) {
			$meta['pdf_template_posts'][] = array(
				'id'    => $template_post->ID,
				'title' => get_the_title( $template_post ),
			);
		}

		$reasons     = array();
		$saved_slug  = (string) SLMS_Settings::get( 'pdf_template_slug', '' );
		$saved_id    = absint( SLMS_Settings::get( 'pdf_template_id', 0 ) );
		if ( ! empty( $meta['pdf_templates'] ) && '' !== $saved_slug && ! in_array( $saved_slug, $meta['pdf_templates'], true ) ) {
			$reasons[] = 'slug_not_in_active_configs';
		}
		if ( $saved_id > 0 && ! get_post( $saved_id ) ) {
			$reasons[] = 'template_post_missing';
		}
		$meta['gravity_pdf_mismatch']         = ! empty( $reasons );
		$meta['gravity_pdf_mismatch_reasons'] = $reasons;

		return $meta;
	}

	/**
	 * Get a compact system status snapshot.
	 *
	 * @return array<string, mixed>
	 */
	private static function system_status(): array {
		return array(
			'wordpress_version' => get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
			'plugin_version'    => defined( 'SLMS_VERSION' ) ? SLMS_VERSION : '',
			'configured'        => SLMS_Settings::is_configured(),
			'course_post_type'  => SLMS_Post_Types::COURSE,
			'lesson_post_type'  => SLMS_Post_Types::LESSON,
			'lesson_meta'       => SLMS_Relationships::COURSE_LESSONS,
			'enrollment_meta'   => SLMS_Settings::ENROLLMENT_META,
			'presto_player'     => defined( 'PRESTO_PLAYER_VERSION' ) ? PRESTO_PLAYER_VERSION : false,
			'woocommerce'       => class_exists( 'WooCommerce' ),
			'pmpro'             => function_exists( 'pmpro_getMembershipLevelsForUser' ),
			'pmpro_active'      => SLMS_PMPro::is_active(),
			'pmpro_version'     => defined( 'PMPRO_VERSION' ) ? PMPRO_VERSION : false,
			'pmpro_level_count' => count( SLMS_PMPro::all_levels() ),
			'pmpro_multi_select_group_ready' => SLMS_PMPro::multi_select_group_ready(),
			'gravity_forms'     => class_exists( 'GFCommon' ) ? (string) ( \GFCommon::$version ?? '' ) : false,
			'gravity_pdf'       => class_exists( 'GFPDF_Core_Model' ) || defined( 'GFPDF_VERSION' ),
			'namespace'         => self::NAMESPACE,
		);
	}
}
