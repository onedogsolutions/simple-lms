<?php
/**
 * Native course and lesson post types.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the native content schema and its admin columns.
 */
final class SLMS_Post_Types {
	public const COURSE      = 'slms_course';
	public const LESSON      = 'slms_lesson';
	public const QUIZ        = 'slms_quiz';
	public const CERTIFICATE = 'slms_certificate';
	public const ARCHIVE     = 'courses';

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		self::register_rewrite_precedence();
		add_action( 'init', array( self::class, 'register' ) );
		add_filter( 'manage_edit-' . self::COURSE . '_columns', array( self::class, 'course_columns' ) );
		add_action( 'manage_' . self::COURSE . '_posts_custom_column', array( self::class, 'course_column' ), 10, 2 );
		add_filter( 'manage_edit-' . self::LESSON . '_columns', array( self::class, 'lesson_columns' ) );
		add_action( 'manage_' . self::LESSON . '_posts_custom_column', array( self::class, 'lesson_column' ), 10, 2 );
		add_filter( 'the_content', array( self::class, 'filter_lesson_content' ), 20 );
		add_action( 'add_meta_boxes', array( self::class, 'add_video_meta_box' ) );
		add_action( 'save_post_' . self::LESSON, array( self::class, 'save_video_meta' ), 10, 2 );
		add_action( 'add_meta_boxes', array( self::class, 'add_course_meta_boxes' ) );
		add_action( 'save_post_' . self::COURSE, array( self::class, 'save_course_meta' ), 10, 2 );
		add_action( 'add_meta_boxes', array( self::class, 'add_certificate_meta_boxes' ) );
		add_action( 'save_post_' . self::CERTIFICATE, array( self::class, 'save_certificate_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_video_picker' ) );
		add_action( 'admin_print_footer_scripts', array( self::class, 'print_video_picker_config' ) );
	}

	/**
	 * Register the native schema and persist its rewrite rules on activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::register_rewrite_precedence();
		self::register();
		flush_rewrite_rules();
	}

	/**
	 * Register post types, taxonomy, and native meta.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			self::COURSE,
			array(
				'labels'       => array(
					'name'          => __( 'Courses', 'simple-lms' ),
					'singular_name' => __( 'Course', 'simple-lms' ),
					'menu_name'     => __( 'Courses', 'simple-lms' ),
					'add_new_item'  => __( 'Add New Course', 'simple-lms' ),
					'edit_item'     => __( 'Edit Course', 'simple-lms' ),
				),
				'public'       => true,
				'has_archive'  => self::ARCHIVE,
				'show_ui'      => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-welcome-learn-more',
				'rewrite'      => array( 'slug' => self::ARCHIVE, 'with_front' => false ),
				'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'revisions' ),
			)
		);

		register_post_type(
			self::LESSON,
			array(
				'labels'       => array(
					'name'          => __( 'Lessons', 'simple-lms' ),
					'singular_name' => __( 'Lesson', 'simple-lms' ),
					'menu_name'     => __( 'Lessons', 'simple-lms' ),
					'add_new_item'  => __( 'Add New Lesson', 'simple-lms' ),
					'edit_item'     => __( 'Edit Lesson', 'simple-lms' ),
				),
				'public'       => true,
				'has_archive'  => false,
				'show_ui'      => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-play-alt-video',
				'rewrite'      => array( 'slug' => 'lessons', 'with_front' => false ),
				'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'revisions' ),
			)
		);

		register_post_type(
			self::QUIZ,
			array(
				'labels'          => array(
					'name'          => __( 'Quizzes', 'simple-lms' ),
					'singular_name' => __( 'Quiz', 'simple-lms' ),
					'menu_name'     => __( 'Quizzes', 'simple-lms' ),
					'add_new_item'  => __( 'Add New Quiz', 'simple-lms' ),
					'edit_item'     => __( 'Edit Quiz', 'simple-lms' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_rest'    => true,
				'menu_icon'       => 'dashicons-forms',
				'supports'        => array( 'title' ),
			)
		);

		register_post_type(
			self::CERTIFICATE,
			array(
				'labels'          => array(
					'name'          => __( 'Certificate Templates', 'simple-lms' ),
					'singular_name' => __( 'Certificate Template', 'simple-lms' ),
					'menu_name'     => __( 'Certificate Templates', 'simple-lms' ),
					'add_new_item'  => __( 'Add New Certificate Template', 'simple-lms' ),
					'edit_item'     => __( 'Edit Certificate Template', 'simple-lms' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_rest'    => true,
				'menu_icon'       => 'dashicons-awards',
				'supports'        => array( 'title' ),
			)
		);

		register_taxonomy(
			'slms_course_cat',
			array( self::COURSE, self::LESSON ),
			array(
				'labels'            => array(
					'name'          => __( 'Course Categories', 'simple-lms' ),
					'singular_name' => __( 'Course Category', 'simple-lms' ),
				),
				'public'            => true,
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'rewrite'           => array( 'slug' => 'course-category' ),
			)
		);

		self::register_meta( self::COURSE, '_slms_lesson_ids', 'array' );
		self::register_meta( self::COURSE, '_lms_guard_mode', 'string' );
		self::register_meta( self::COURSE, '_lms_access_days', 'integer' );
		self::register_meta( self::COURSE, '_lms_certificate_form', 'integer' );
		self::register_meta( self::COURSE, '_slms_course_price', 'number' );
		self::register_meta( self::COURSE, '_lms_completion_redirect', 'string' );
		self::register_meta( self::COURSE, '_lms_pmpro_levels', 'array' );
		self::register_meta( self::COURSE, SLMS_PMPro::COURSE_LEVEL_META, 'array' );
		self::register_meta( self::COURSE, '_slms_quiz_id', 'integer' );
		self::register_meta( self::COURSE, '_slms_certificate_id', 'integer' );
		self::register_meta( self::LESSON, '_slms_course_ids', 'array' );
		self::register_meta( self::LESSON, '_lms_lesson_type', 'string' );
		self::register_meta( self::LESSON, '_lms_presto_video_id', 'integer' );
		self::register_meta( self::LESSON, '_lms_gravity_form_id', 'integer' );
		self::register_meta( self::LESSON, '_lms_quiz_timer', 'integer' );
		self::register_meta( self::LESSON, '_lms_quiz_pass_field', 'string' );
		self::register_meta( self::LESSON, '_lms_quiz_pass_score', 'number' );
		self::register_meta( self::LESSON, '_lms_drip_days', 'integer' );
		self::register_meta( self::LESSON, '_lms_video_gate_pct', 'integer' );

		// Quiz answer keys must never leak through the core REST meta surface.
		self::register_meta( self::QUIZ, '_slms_quiz_questions', 'array', false, array( SLMS_Quizzes::class, 'sanitize_questions' ) );
		self::register_meta( self::QUIZ, '_slms_quiz_pass_percentage', 'integer' );
		self::register_meta( self::QUIZ, '_slms_quiz_max_attempts', 'integer' );
		self::register_meta( self::QUIZ, '_slms_quiz_require_lessons_complete', 'boolean' );

		self::register_meta( self::CERTIFICATE, '_slms_certificate_layout', 'string' );
		self::register_meta( self::CERTIFICATE, '_slms_certificate_orientation', 'string' );
		self::register_meta( self::CERTIFICATE, '_slms_certificate_background_id', 'integer' );
		self::register_meta( self::CERTIFICATE, '_slms_certificate_logo_id', 'integer' );
		self::register_meta( self::CERTIFICATE, '_slms_certificate_signature_id', 'integer' );
		self::register_meta( self::CERTIFICATE, '_slms_certificate_signature_name', 'string' );
		self::register_meta( self::CERTIFICATE, '_slms_certificate_body', 'string', true, 'wp_kses_post' );
	}

	/**
	 * Register the late filter that resolves legacy archive-rule collisions.
	 *
	 * @return void
	 */
	private static function register_rewrite_precedence(): void {
		add_filter( 'rewrite_rules_array', array( self::class, 'prefer_course_archive' ), PHP_INT_MAX );
	}

	/**
	 * Prefer native archive routes without changing legacy single-course URLs.
	 *
	 * @param array<string,string> $rules Existing rewrite rules.
	 * @return array<string,string>
	 */
	public static function prefer_course_archive( array $rules ): array {
		$pagination_base = $GLOBALS['wp_rewrite']->pagination_base ?? 'page';
		$pagination_base = is_string( $pagination_base ) && '' !== $pagination_base ? $pagination_base : 'page';

		$archive_rules = array(
			self::ARCHIVE . '/?$' => 'index.php?post_type=' . self::COURSE,
		);
		$archive_rules[ self::ARCHIVE . '/' . preg_quote( $pagination_base ) . '/([0-9]{1,})/?$' ] =
			'index.php?post_type=' . self::COURSE . '&paged=$matches[1]';

		return $archive_rules + $rules;
	}

	/**
	 * Add course overview columns.
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public static function course_columns( array $columns ): array {
		$columns['slms_lessons']  = __( 'Lessons', 'simple-lms' );
		$columns['slms_products'] = __( 'Assigned Product / Level', 'simple-lms' );
		return $columns;
	}

	/**
	 * Render course overview values.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Course post ID.
	 * @return void
	 */
	public static function course_column( string $column, int $post_id ): void {
		if ( 'slms_lessons' === $column ) {
			$count = count( SLMS_Relationships::get_course_lesson_ids( $post_id, true ) );
			echo esc_html( number_format_i18n( $count ) );
			return;
		}
		if ( 'slms_products' !== $column ) {
			return;
		}

		$links = array();
		foreach ( self::course_assignments( $post_id ) as $assignment ) {
			$links[] = sprintf(
				'<a href="%s">%s <span class="slms-admin-badge">#%d</span></a>',
				esc_url( $assignment['url'] ),
				esc_html( $assignment['label'] ),
				absint( $assignment['id'] )
			);
		}
		echo wp_kses_post( empty( $links ) ? '<span class="slms-admin-muted">—</span>' : implode( '<br>', $links ) );
	}

	/**
	 * Add lesson overview columns.
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public static function lesson_columns( array $columns ): array {
		$columns['slms_courses'] = __( 'Assigned Courses', 'simple-lms' );
		$columns['slms_video']   = __( 'Lesson Video', 'simple-lms' );
		return $columns;
	}

	/**
	 * Render lesson overview values.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Lesson post ID.
	 * @return void
	 */
	public static function lesson_column( string $column, int $post_id ): void {
		if ( 'slms_courses' === $column ) {
			$links = array();
			foreach ( SLMS_Relationships::get_lesson_courses( $post_id, true ) as $course_id ) {
				$links[] = sprintf(
					'<a href="%s">%s <span class="slms-admin-badge">#%d</span></a>',
					esc_url( (string) get_edit_post_link( $course_id, 'raw' ) ),
					esc_html( get_the_title( $course_id ) ),
					absint( $course_id )
				);
			}
			echo wp_kses_post( empty( $links ) ? '<span class="slms-admin-muted">Unassigned</span>' : implode( '<br>', $links ) );
			return;
		}
		if ( 'slms_video' !== $column ) {
			return;
		}

		$video_id = self::presto_video_id( $post_id );
		if ( $video_id > 0 ) {
			printf( '<span class="slms-admin-badge">ID %d</span><br><span class="slms-admin-muted">Configured</span>', absint( $video_id ) );
		} else {
			echo '<span class="slms-admin-muted">Not set</span>';
		}
	}

	/**
	 * Resolve a Presto Player ID from native meta or a legacy embed.
	 *
	 * @param int $post_id Lesson post ID.
	 * @return int
	 */
	public static function presto_video_id( int $post_id ): int {
		$video_id = absint( get_post_meta( $post_id, '_lms_presto_video_id', true ) );
		if ( $video_id > 0 ) {
			return $video_id;
		}

		$content = (string) get_post_meta( $post_id, 'lesson_video', true ) . ' ' . (string) get_post_field( 'post_content', $post_id );
		if ( preg_match( '/\[presto_player\b[^\]]*\bid\s*=\s*["\']?(\d+)/i', $content, $matches ) ) {
			return absint( $matches[1] );
		}
		if ( preg_match( '/presto[-_]player[^\s"\'<>]*\b(?:id|video_id)=["\']?(\d+)/i', $content, $matches ) ) {
			return absint( $matches[1] );
		}

		return 0;
	}

	/**
	 * Whether a lesson already embeds a Presto player in its rendered content.
	 *
	 * Prevents double-rendering when auto-injection is enabled for a lesson
	 * whose post_content still carries a player shortcode or block. Legacy
	 * `lesson_video` meta is intentionally ignored: it is never rendered by
	 * native templates and only feeds the video ID fallback.
	 *
	 * @param int $post_id Lesson post ID.
	 * @return bool
	 */
	public static function has_inline_presto_embed( int $post_id ): bool {
		$content = (string) get_post_field( 'post_content', $post_id );

		return (bool) preg_match( '/\[presto_player\b/i', $content ) || str_contains( $content, 'wp:presto-player' );
	}

	/**
	 * Inject the configured Presto player into single lesson content.
	 *
	 * @param string $content  Lesson content.
	 * @param int    $post_id  Lesson post ID.
	 * @return string
	 */
	public static function render_lesson_video( string $content, int $post_id ): string {
		if ( self::LESSON !== get_post_type( $post_id ) ) {
			return $content;
		}

		$placement = (string) SLMS_Settings::get( 'presto_video_placement', 'above' );
		if ( 'manual' === $placement || ! post_type_exists( 'pp_video_block' ) ) {
			return $content;
		}

		$video_id = self::presto_video_id( $post_id );
		if ( $video_id < 1 || self::has_inline_presto_embed( $post_id ) ) {
			return $content;
		}

		$player = '<div class="simple-lms-lesson-video">' . do_shortcode( '[presto_player id="' . $video_id . '"]' ) . '</div>';

		return 'below' === $placement ? $content . $player : $player . $content;
	}

	/**
	 * Auto-render the lesson player on singular lesson views.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_lesson_content( string $content ): string {
		if ( ! is_singular( self::LESSON ) ) {
			return $content;
		}

		return self::render_lesson_video( $content, absint( get_queried_object_id() ) );
	}

	/**
	 * Register the Presto Player video picker meta box on lessons.
	 *
	 * @return void
	 */
	public static function add_video_meta_box(): void {
		add_meta_box(
			'slms_lesson_video',
			__( 'Lesson Video', 'simple-lms' ),
			array( self::class, 'video_meta_box' ),
			self::LESSON,
			'side',
			'default'
		);
	}

	/**
	 * Render the picker mount point and its hidden form input.
	 *
	 * @param \WP_Post $post Lesson post.
	 * @return void
	 */
	public static function video_meta_box( \WP_Post $post ): void {
		$video_id = absint( get_post_meta( $post->ID, '_lms_presto_video_id', true ) );
		wp_nonce_field( 'slms_save_video', 'slms_video_nonce' );
		printf( '<input type="hidden" name="slms_lesson_video_id" id="slms-lesson-video-input" value="%d" />', absint( $video_id ) );
		printf( '<div id="slms-lesson-video-picker" data-video-id="%d"></div>', absint( $video_id ) );
		echo '<noscript>' . esc_html__( 'JavaScript is required to pick a lesson video.', 'simple-lms' ) . '</noscript>';
	}

	/**
	 * Persist the selected lesson video ID with the lesson.
	 *
	 * @param int      $post_id Lesson post ID.
	 * @param \WP_Post $post    Lesson post.
	 * @return void
	 */
	public static function save_video_meta( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['slms_video_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['slms_video_nonce'] ) ), 'slms_save_video' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! isset( $_POST['slms_lesson_video_id'] ) ) {
			return;
		}

		update_post_meta( $post_id, '_lms_presto_video_id', absint( $_POST['slms_lesson_video_id'] ) );
	}

	/**
	 * Enqueue the React video picker only on the lesson edit screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_video_picker( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::LESSON !== $screen->post_type ) {
			return;
		}
		$asset = SLMS_PLUGIN_DIR . 'build/admin/lesson-video.js';
		if ( ! file_exists( $asset ) ) {
			return;
		}

		// The picker shares a React chunk with the settings bundle, so it loads as an ES module.
		wp_enqueue_script_module(
			'simple-lms-lesson-video',
			SLMS_PLUGIN_URL . 'build/admin/lesson-video.js',
			array(),
			(string) filemtime( $asset )
		);
	}

	/**
	 * Print the picker configuration as a classic footer script.
	 *
	 * Script modules are deferred, so a classic inline script printed in the
	 * footer always runs first. Inline data attached to a module handle is not
	 * reliably printed, which left the picker without configuration.
	 *
	 * @return void
	 */
	public static function print_video_picker_config(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::LESSON !== $screen->post_type ) {
			return;
		}
		$asset = SLMS_PLUGIN_DIR . 'build/admin/lesson-video.js';
		if ( ! file_exists( $asset ) ) {
			return;
		}

		$post_id  = isset( $GLOBALS['post']->ID ) ? absint( $GLOBALS['post']->ID ) : 0;
		$video_id = $post_id > 0 ? absint( get_post_meta( $post_id, '_lms_presto_video_id', true ) ) : 0;
		$style    = SLMS_PLUGIN_DIR . 'build/admin/lesson-video.css';
		$config   = array(
			'restUrl'       => esc_url_raw( rest_url( SLMS_REST_API::NAMESPACE ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'cssUrl'        => file_exists( $style ) ? esc_url_raw( SLMS_PLUGIN_URL . 'build/admin/lesson-video.css?ver=' . (string) filemtime( $style ) ) : '',
			'videoId'       => $video_id,
			'videoTitle'    => $video_id > 0 ? get_the_title( $video_id ) : '',
			'libraryActive' => post_type_exists( 'pp_video_block' ),
		);

		echo '<script>window.simpleLMSLessonVideo = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script>';
	}

	/**
	 * Register the quiz and certificate assignment meta box on courses.
	 *
	 * @return void
	 */
	public static function add_course_meta_boxes(): void {
		add_meta_box(
			'slms_course_verification',
			__( 'Verification & Certificate', 'simple-lms' ),
			array( self::class, 'course_meta_box' ),
			self::COURSE,
			'side',
			'default'
		);
		if ( SLMS_PMPro::is_active() ) {
			add_meta_box(
				'slms_course_membership',
				__( 'Membership Access', 'simple-lms' ),
				array( self::class, 'membership_meta_box' ),
				self::COURSE,
				'side',
				'default'
			);
		}
	}

	/**
	 * Read-only summary of the PMPro levels that grant access to a course.
	 *
	 * @param \WP_Post $post Course post.
	 * @return void
	 */
	public static function membership_meta_box( \WP_Post $post ): void {
		$levels = SLMS_PMPro::levels_for_course( $post->ID );
		if ( 'pmpro' !== (string) SLMS_Settings::get( 'access_method', 'native' ) ) {
			echo '<p class="description">' . esc_html__( 'Access mode is not PMPro; these bindings are informational.', 'simple-lms' ) . '</p>';
		}
		if ( empty( $levels ) ) {
			echo '<p>' . esc_html__( 'No PMPro levels grant access to this course yet.', 'simple-lms' ) . '</p>';
			return;
		}
		echo '<ul style="margin:0;">';
		foreach ( $levels as $level_id => $level ) {
			printf(
				'<li style="margin-bottom:8px;"><a href="%s">%s</a><br><span class="slms-admin-muted">%s</span></li>',
				esc_url( SLMS_PMPro::level_edit_url( (int) $level_id ) ),
				esc_html( (string) ( $level->name ?? __( 'Level', 'simple-lms' ) . ' #' . $level_id ) ),
				esc_html( SLMS_PMPro::price_summary( $level ) )
			);
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Edit bindings on the PMPro level screen.', 'simple-lms' ) . '</p>';
	}

	/**
	 * Render the course quiz and certificate template selectors.
	 *
	 * @param \WP_Post $post Course post.
	 * @return void
	 */
	public static function course_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'slms_save_course_meta', 'slms_course_meta_nonce' );
		$quiz_id        = absint( get_post_meta( $post->ID, '_slms_quiz_id', true ) );
		$certificate_id = absint( get_post_meta( $post->ID, '_slms_certificate_id', true ) );
		?>
		<p>
			<label for="slms-course-quiz"><?php esc_html_e( 'Course Quiz', 'simple-lms' ); ?></label>
			<select name="slms_course_quiz_id" id="slms-course-quiz" class="widefat">
				<option value="0"><?php esc_html_e( 'None', 'simple-lms' ); ?></option>
				<?php foreach ( self::published_posts( self::QUIZ ) as $quiz ) : ?>
					<option value="<?php echo absint( $quiz->ID ); ?>" <?php selected( $quiz_id, $quiz->ID ); ?>><?php echo esc_html( get_the_title( $quiz ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="slms-course-certificate"><?php esc_html_e( 'Certificate Template', 'simple-lms' ); ?></label>
			<select name="slms_course_certificate_id" id="slms-course-certificate" class="widefat">
				<option value="0"><?php esc_html_e( 'Site default', 'simple-lms' ); ?></option>
				<?php foreach ( self::published_posts( self::CERTIFICATE ) as $template ) : ?>
					<option value="<?php echo absint( $template->ID ); ?>" <?php selected( $certificate_id, $template->ID ); ?>><?php echo esc_html( get_the_title( $template ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'Used when the native quiz and certificate providers are enabled in Settings.', 'simple-lms' ); ?></p>
		<?php
	}

	/**
	 * Persist the course quiz and certificate assignments.
	 *
	 * @param int      $post_id Course post ID.
	 * @param \WP_Post $post    Course post.
	 * @return void
	 */
	public static function save_course_meta( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['slms_course_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['slms_course_meta_nonce'] ) ), 'slms_save_course_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['slms_course_quiz_id'] ) ) {
			SLMS_Quizzes::bind_course( absint( $_POST['slms_course_quiz_id'] ), $post_id );
		}
		if ( isset( $_POST['slms_course_certificate_id'] ) ) {
			update_post_meta( $post_id, '_slms_certificate_id', absint( $_POST['slms_course_certificate_id'] ) );
		}
	}

	/**
	 * Register the design meta box on certificate templates.
	 *
	 * @return void
	 */
	public static function add_certificate_meta_boxes(): void {
		add_meta_box(
			'slms_certificate_design',
			__( 'Certificate Design', 'simple-lms' ),
			array( self::class, 'certificate_meta_box' ),
			self::CERTIFICATE,
			'normal',
			'default'
		);
	}

	/**
	 * Render the certificate template design fields.
	 *
	 * @param \WP_Post $post Certificate template post.
	 * @return void
	 */
	public static function certificate_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'slms_save_certificate_meta', 'slms_certificate_meta_nonce' );
		$layout      = (string) get_post_meta( $post->ID, '_slms_certificate_layout', true );
		$orientation = (string) get_post_meta( $post->ID, '_slms_certificate_orientation', true );
		$body        = (string) get_post_meta( $post->ID, '_slms_certificate_body', true );
		?>
		<p>
			<label for="slms-certificate-layout"><?php esc_html_e( 'Layout preset', 'simple-lms' ); ?></label>
			<select name="slms_certificate_layout" id="slms-certificate-layout">
				<option value="classic" <?php selected( $layout, 'classic' ); ?>><?php esc_html_e( 'Classic', 'simple-lms' ); ?></option>
				<option value="modern" <?php selected( $layout, 'modern' ); ?>><?php esc_html_e( 'Modern', 'simple-lms' ); ?></option>
			</select>
			<label for="slms-certificate-orientation"><?php esc_html_e( 'Orientation', 'simple-lms' ); ?></label>
			<select name="slms_certificate_orientation" id="slms-certificate-orientation">
				<option value="landscape" <?php selected( $orientation, 'landscape' ); ?>><?php esc_html_e( 'Landscape', 'simple-lms' ); ?></option>
				<option value="portrait" <?php selected( $orientation, 'portrait' ); ?>><?php esc_html_e( 'Portrait', 'simple-lms' ); ?></option>
			</select>
		</p>
		<p>
			<label for="slms-certificate-background"><?php esc_html_e( 'Background image attachment ID', 'simple-lms' ); ?></label>
			<input type="number" min="0" name="slms_certificate_background_id" id="slms-certificate-background" value="<?php echo absint( get_post_meta( $post->ID, '_slms_certificate_background_id', true ) ); ?>" />
			<label for="slms-certificate-logo"><?php esc_html_e( 'Logo attachment ID', 'simple-lms' ); ?></label>
			<input type="number" min="0" name="slms_certificate_logo_id" id="slms-certificate-logo" value="<?php echo absint( get_post_meta( $post->ID, '_slms_certificate_logo_id', true ) ); ?>" />
		</p>
		<p>
			<label for="slms-certificate-signature"><?php esc_html_e( 'Signature image attachment ID', 'simple-lms' ); ?></label>
			<input type="number" min="0" name="slms_certificate_signature_id" id="slms-certificate-signature" value="<?php echo absint( get_post_meta( $post->ID, '_slms_certificate_signature_id', true ) ); ?>" />
			<label for="slms-certificate-signature-name"><?php esc_html_e( 'Signature name', 'simple-lms' ); ?></label>
			<input type="text" name="slms_certificate_signature_name" id="slms-certificate-signature-name" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_slms_certificate_signature_name', true ) ); ?>" />
		</p>
		<p>
			<label for="slms-certificate-body"><?php esc_html_e( 'Certificate body (HTML)', 'simple-lms' ); ?></label>
			<textarea name="slms_certificate_body" id="slms-certificate-body" rows="8" class="widefat"><?php echo esc_textarea( $body ); ?></textarea>
		</p>
		<p class="description"><?php esc_html_e( 'Merge tags: {student_name}, {student_email}, {course_title}, {completion_date}, {certificate_code}, {site_name}. Leave the body empty to use the built-in layout.', 'simple-lms' ); ?></p>
		<?php
	}

	/**
	 * Persist the certificate template design fields.
	 *
	 * @param int      $post_id Certificate template post ID.
	 * @param \WP_Post $post    Certificate template post.
	 * @return void
	 */
	public static function save_certificate_meta( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['slms_certificate_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['slms_certificate_meta_nonce'] ) ), 'slms_save_certificate_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$enums = array(
			'slms_certificate_layout'      => array( '_slms_certificate_layout', array( 'classic', 'modern' ), 'classic' ),
			'slms_certificate_orientation' => array( '_slms_certificate_orientation', array( 'landscape', 'portrait' ), 'landscape' ),
		);
		foreach ( $enums as $field => list( $meta_key, $allowed, $fallback ) ) {
			if ( isset( $_POST[ $field ] ) ) {
				$value = sanitize_key( wp_unslash( $_POST[ $field ] ) );
				update_post_meta( $post_id, $meta_key, in_array( $value, $allowed, true ) ? $value : $fallback );
			}
		}

		$ids = array(
			'slms_certificate_background_id' => '_slms_certificate_background_id',
			'slms_certificate_logo_id'       => '_slms_certificate_logo_id',
			'slms_certificate_signature_id'  => '_slms_certificate_signature_id',
		);
		foreach ( $ids as $field => $meta_key ) {
			if ( isset( $_POST[ $field ] ) ) {
				update_post_meta( $post_id, $meta_key, absint( $_POST[ $field ] ) );
			}
		}

		if ( isset( $_POST['slms_certificate_signature_name'] ) ) {
			update_post_meta( $post_id, '_slms_certificate_signature_name', sanitize_text_field( wp_unslash( $_POST['slms_certificate_signature_name'] ) ) );
		}
		if ( isset( $_POST['slms_certificate_body'] ) ) {
			update_post_meta( $post_id, '_slms_certificate_body', wp_kses_post( wp_unslash( $_POST['slms_certificate_body'] ) ) );
		}
	}

	/**
	 * List published posts of an internal type for admin selectors.
	 *
	 * @param string $post_type Post type.
	 * @return \WP_Post[]
	 */
	private static function published_posts( string $post_type ): array {
		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);
	}

	/**
	 * Register one protected post meta field.
	 *
	 * @param string $post_type    Post type.
	 * @param string $key          Meta key.
	 * @param string $type         REST schema type.
	 * @param bool   $show_in_rest Whether the field is exposed through core REST meta.
	 * @param mixed  $sanitize     Optional custom sanitize callback.
	 * @return void
	 */
	private static function register_meta( string $post_type, string $key, string $type, bool $show_in_rest = true, mixed $sanitize = null ): void {
		$sanitize_callback = $sanitize ?? match ( $type ) {
			'array'   => array( __CLASS__, 'sanitize_ids' ),
			'integer' => 'absint',
			'boolean' => 'rest_sanitize_boolean',
			default   => null,
		};
		// WordPress refuses to register array meta for REST unless the item schema is
		// explicit: `show_in_rest => true` alone returns false and registers nothing.
		$rest = $show_in_rest;
		if ( $show_in_rest && 'array' === $type ) {
			$rest = array(
				'schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			);
		}
		register_post_meta(
			$post_type,
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'show_in_rest'      => $rest,
				'sanitize_callback' => $sanitize_callback,
				'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Sanitize an ID array for registered REST meta.
	 *
	 * @param mixed $value Raw IDs.
	 * @return int[]
	 */
	public static function sanitize_ids( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}

	/**
	 * Find products and membership levels mapped to a course.
	 *
	 * PMPro levels live in a custom table (not a post type), so they resolve
	 * through the synchronized reverse lookup instead of a meta query.
	 *
	 * @param int $course_id Course post ID.
	 * @return array<int,array{id:int,label:string,url:string}>
	 */
	private static function course_assignments( int $course_id ): array {
		$assignments = array();
		$queries     = array(
			array( 'product', '_slms_course_id', __( 'Product', 'simple-lms' ) ),
			array( 'product_variation', '_slms_course_id', __( 'Variation', 'simple-lms' ) ),
		);
		foreach ( $queries as list( $post_type, $meta_key, $label ) ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'posts_per_page' => 20,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'     => $meta_key,
							'value'   => $course_id,
							'compare' => '=',
						),
					),
				)
			);
			foreach ( $posts as $id ) {
				$assignments[ (int) $id ] = array(
					'id'    => (int) $id,
					'label' => $label,
					'url'   => (string) get_edit_post_link( (int) $id, 'raw' ),
				);
			}
		}
		foreach ( SLMS_PMPro::levels_for_course( $course_id ) as $level_id => $level ) {
			$assignments[ 1000000 + (int) $level_id ] = array(
				'id'    => (int) $level_id,
				'label' => __( 'Membership level', 'simple-lms' ),
				'url'   => SLMS_PMPro::level_edit_url( (int) $level_id ),
			);
		}
		return array_values( $assignments );
	}
}
