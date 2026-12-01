<?php
/**
 * Native certificate issuance and rendering.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Issues idempotent native certificate records on the unified
 * `simple_lms_course_verified` action, renders them through a scoped Dompdf
 * engine with an HTML print fallback, and resolves download URLs for both
 * native and historical Gravity PDF certificates (dual-read ledger).
 */
final class SLMS_Certificates {
	public const RECORDS_META = '_slms_certificates';
	public const CODE_INDEX   = 'simple_lms_certificate_codes';
	public const TEMPLATE_META = '_slms_certificate_id';

	/**
	 * Register certificate hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'simple_lms_course_verified', array( self::class, 'maybe_issue' ), 10, 4 );
		add_filter( 'simple_lms_native_certificate_url', array( self::class, 'native_url' ), 10, 3 );
	}

	/**
	 * Active certificate engine.
	 *
	 * @return string gravity_pdf|native_certificate
	 */
	public static function provider(): string {
		return SLMS_Providers::certificate_provider();
	}

	/**
	 * Issue a native certificate when the native engine is active.
	 *
	 * @param int                  $course_id Course post ID.
	 * @param int                  $entry_id  Legacy entry ID (unused).
	 * @param int                  $user_id   User ID.
	 * @param array<string, mixed> $context   Provider context.
	 * @return void
	 */
	public static function maybe_issue( int $course_id, int $entry_id = 0, int $user_id = 0, array $context = array() ): void {
		if ( 'native_certificate' !== self::provider() ) {
			return;
		}
		self::issue( $course_id, $user_id );
	}

	/**
	 * Resolve the certificate template for a course with the site default fallback.
	 *
	 * @param int $course_id Course post ID.
	 * @return int Template post ID or 0 for the built-in layout.
	 */
	public static function template_for_course( int $course_id ): int {
		foreach ( array(
			absint( get_post_meta( absint( $course_id ), self::TEMPLATE_META, true ) ),
			absint( SLMS_Settings::get( 'default_certificate_template_id', 0 ) ),
		) as $template_id ) {
			if ( $template_id > 0 && SLMS_Post_Types::CERTIFICATE === get_post_type( $template_id ) && 'publish' === get_post_status( $template_id ) ) {
				return $template_id;
			}
		}
		return 0;
	}

	/**
	 * Issue an idempotent certificate record with frozen snapshot values.
	 *
	 * Re-verification never rewrites an existing record, so later profile or
	 * course edits cannot alter historical certificates.
	 *
	 * @param int $course_id Course post ID.
	 * @param int $user_id   User ID.
	 * @return array<string, mixed>|null Issued record or null on failure.
	 */
	public static function issue( int $course_id, int $user_id ): ?array {
		$course_id = absint( $course_id );
		$user_id   = absint( $user_id );
		if ( $course_id < 1 || $user_id < 1 || SLMS_Post_Types::COURSE !== get_post_type( $course_id ) ) {
			return null;
		}

		$existing = self::record( $course_id, $user_id );
		if ( null !== $existing ) {
			return $existing;
		}

		$user  = get_userdata( $user_id );
		$first = (string) ( $user->first_name ?? '' );
		$last  = (string) ( $user->last_name ?? '' );
		$name  = trim( $first . ' ' . $last );
		if ( '' === $name ) {
			$name = (string) ( $user->display_name ?? '' );
		}
		if ( '' === $name ) {
			$name = __( 'Student', 'simple-lms' );
		}

		$verified    = SLMS_Progress::verified_courses( $user_id );
		$verified_at = (string) ( $verified[ $course_id ]['verified_at'] ?? current_time( 'mysql' ) );
		$code        = wp_generate_uuid4();

		$record = array(
			'certificate_code' => $code,
			'user_id'          => $user_id,
			'course_id'        => $course_id,
			'template_id'      => self::template_for_course( $course_id ),
			'issued_at'        => current_time( 'mysql' ),
			'student_name'     => $name,
			'student_email'    => (string) ( $user->user_email ?? '' ),
			'course_title'     => get_the_title( $course_id ),
			'completion_date'  => $verified_at,
			'site_name'        => get_bloginfo( 'name' ),
		);

		// Freeze the visual design, its resolved context, and the compiled HTML
		// so later edits to Base or state-override wording never alter this record.
		$design  = SLMS_Certificate_Renderer::design_for( (int) $record['template_id'] );
		$context = SLMS_Certificate_Renderer::build_context(
			$course_id,
			$user_id,
			array(
				'student_name'     => $record['student_name'],
				'student_email'    => $record['student_email'],
				'course_title'     => $record['course_title'],
				'completion_date'  => $verified_at,
				'certificate_code' => $code,
				'site_name'        => $record['site_name'],
			)
		);
		$compiled = SLMS_Certificate_Renderer::render_html( $design, $context );

		$record['student_state']      = $context['student_state'];
		$record['student_state_name'] = $context['student_state_name'];
		$record['course_credit_hours'] = $context['course_credit_hours'];
		$record['schema_version']     = SLMS_Certificate_Renderer::SCHEMA_VERSION;
		$record['design']             = $design;
		$record['design_context']     = $context;
		$record['html']               = $compiled['html'];
		$record['matched_overrides']  = $compiled['matched_overrides'];

		$records              = self::records( $user_id );
		$records[ $course_id ] = $record;
		update_user_meta( $user_id, self::RECORDS_META, $records );

		$index          = get_option( self::CODE_INDEX, array() );
		$index          = is_array( $index ) ? $index : array();
		$index[ $code ] = array(
			'user_id'   => $user_id,
			'course_id' => $course_id,
		);
		update_option( self::CODE_INDEX, $index, false );

		/**
		 * Fires after a native certificate has been issued.
		 *
		 * @param string $code      Certificate verification code.
		 * @param int    $course_id Course post ID.
		 * @param int    $user_id   User ID.
		 */
		do_action( 'simple_lms_certificate_issued', $code, $course_id, $user_id );

		return $record;
	}

	/**
	 * Get all native certificate records for a user, keyed by course ID.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function records( int $user_id = 0 ): array {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		$records = get_user_meta( $user_id, self::RECORDS_META, true );
		return is_array( $records ) ? $records : array();
	}

	/**
	 * Get one native certificate record.
	 *
	 * @param int $course_id Course post ID.
	 * @param int $user_id   User ID.
	 * @return array<string, mixed>|null
	 */
	public static function record( int $course_id, int $user_id = 0 ): ?array {
		$records = self::records( $user_id );
		$record  = $records[ absint( $course_id ) ] ?? null;
		return is_array( $record ) && ! empty( $record['certificate_code'] ) ? $record : null;
	}

	/**
	 * Look up an issued certificate by its public verification code.
	 *
	 * @param string $code Certificate code.
	 * @return array{record: array<string, mixed>, user_id: int, course_id: int}|null
	 */
	public static function find_by_code( string $code ): ?array {
		$code = strtolower( trim( $code ) );
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $code ) ) {
			return null;
		}
		$index = get_option( self::CODE_INDEX, array() );
		$entry = is_array( $index ) ? ( $index[ $code ] ?? null ) : null;
		if ( ! is_array( $entry ) ) {
			return null;
		}
		$user_id   = absint( $entry['user_id'] ?? 0 );
		$course_id = absint( $entry['course_id'] ?? 0 );
		$record    = self::record( $course_id, $user_id );
		if ( null === $record || ( $record['certificate_code'] ?? '' ) !== $code ) {
			return null;
		}
		return array(
			'record'    => $record,
			'user_id'   => $user_id,
			'course_id' => $course_id,
		);
	}

	/**
	 * Whether a user may download a certificate (owner or administrator).
	 *
	 * @param string $code    Certificate code.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	public static function can_download( string $code, int $user_id = 0 ): bool {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		$found   = self::find_by_code( $code );
		if ( null === $found || $user_id < 1 ) {
			return false;
		}
		return $found['user_id'] === $user_id || current_user_can( 'manage_options' );
	}

	/**
	 * Build the authenticated REST download URL for a certificate.
	 *
	 * The nonce rides in the query string so plain browser links work with
	 * cookie authentication.
	 *
	 * @param string $code Certificate code.
	 * @return string
	 */
	public static function download_url( string $code ): string {
		return add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( SLMS_REST_API::NAMESPACE . '/certificates/' . rawurlencode( $code ) . '/download' ) );
	}

	/**
	 * Native certificate URL filter for the provider router.
	 *
	 * @param string $url       Default URL.
	 * @param int    $course_id Course post ID.
	 * @param int    $user_id   User ID.
	 * @return string
	 */
	public static function native_url( string $url, int $course_id, int $user_id = 0 ): string {
		$record = self::record( $course_id, $user_id );
		return null !== $record ? self::download_url( (string) $record['certificate_code'] ) : $url;
	}

	/**
	 * Dual-read download resolution: native records first, legacy Gravity PDF
	 * second, so migrating learners never lose earned credentials.
	 *
	 * @param int $course_id Course post ID.
	 * @param int $user_id   User ID.
	 * @return string
	 */
	public static function resolve_url( int $course_id, int $user_id = 0 ): string {
		$record = self::record( $course_id, $user_id );
		if ( null !== $record ) {
			return self::download_url( (string) $record['certificate_code'] );
		}
		return SLMS_Progress::certificate_url( $course_id, $user_id );
	}

	/**
	 * Render the certificate as a self-contained HTML document.
	 *
	 * Issued records carry a frozen compiled snapshot; templates with a visual
	 * design compile through the renderer; older raw-HTML templates keep the
	 * legacy CSS 2.1 layout (no flexbox/grid) for historical records.
	 *
	 * @param array<string, mixed> $record Issued certificate record.
	 * @return string
	 */
	public static function render_html( array $record ): string {
		if ( ! empty( $record['html'] ) && is_string( $record['html'] ) ) {
			return $record['html'];
		}

		$template_id = absint( $record['template_id'] ?? 0 );
		if ( SLMS_Certificate_Renderer::has_design( $template_id ) ) {
			$compiled = SLMS_Certificate_Renderer::render_html(
				SLMS_Certificate_Renderer::design_for( $template_id ),
				self::record_context( $record )
			);
			return $compiled['html'];
		}

		$orientation = 'portrait' === get_post_meta( $template_id, '_slms_certificate_orientation', true ) ? 'portrait' : 'landscape';
		$layout      = 'modern' === get_post_meta( $template_id, '_slms_certificate_layout', true ) ? 'modern' : 'classic';
		$body        = (string) get_post_meta( $template_id, '_slms_certificate_body', true );
		if ( '' === trim( $body ) ) {
			$body = self::default_body();
		}

		$values = array(
			'{student_name}'    => (string) ( $record['student_name'] ?? '' ),
			'{student_email}'   => (string) ( $record['student_email'] ?? '' ),
			'{course_title}'    => (string) ( $record['course_title'] ?? '' ),
			'{completion_date}' => self::format_date( (string) ( $record['completion_date'] ?? '' ) ),
			'{certificate_code}' => (string) ( $record['certificate_code'] ?? '' ),
			'{site_name}'       => (string) ( $record['site_name'] ?? '' ),
		);
		foreach ( $values as $tag => $value ) {
			$body = str_replace( $tag, esc_html( $value ), $body );
		}

		$background_id = absint( get_post_meta( $template_id, '_slms_certificate_background_id', true ) );
		$logo_id       = absint( get_post_meta( $template_id, '_slms_certificate_logo_id', true ) );
		$signature_id  = absint( get_post_meta( $template_id, '_slms_certificate_signature_id', true ) );
		$signature     = (string) get_post_meta( $template_id, '_slms_certificate_signature_name', true );
		$background    = $background_id > 0 ? (string) wp_get_attachment_url( $background_id ) : '';
		$logo          = $logo_id > 0 ? (string) wp_get_attachment_url( $logo_id ) : '';
		$signature_img = $signature_id > 0 ? (string) wp_get_attachment_url( $signature_id ) : '';

		$page_width  = 'landscape' === $orientation ? '1056px' : '816px';
		$page_height = 'landscape' === $orientation ? '816px' : '1056px';
		$accent      = 'modern' === $layout ? '#011638' : '#5b4a2f';
		$border      = 'modern' === $layout ? '4px solid ' . $accent : '10px double ' . $accent;

		$html  = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . esc_html( (string) ( $record['course_title'] ?? '' ) ) . '</title>';
		$html .= '<style>'
			. '@page { margin: 0; }'
			. 'body { margin: 0; padding: 0; font-family: DejaVu Sans, sans-serif; color: #1f2937; }'
			. '.slms-cert-page { width: ' . $page_width . '; height: ' . $page_height . '; position: relative; background-color: #ffffff;'
			. ( '' !== $background ? ' background-image: url(' . esc_url( $background ) . '); background-size: cover;' : '' ) . ' }'
			. '.slms-cert-frame { position: absolute; top: 36px; left: 36px; right: 36px; bottom: 36px; border: ' . $border . '; text-align: center; }'
			. '.slms-cert-inner { padding: 64px 72px; }'
			. '.slms-cert-logo { max-height: 72px; margin-bottom: 18px; }'
			. '.slms-cert-body h1 { font-size: 40px; margin: 12px 0; color: ' . $accent . '; }'
			. '.slms-cert-body h2 { font-size: 26px; margin: 12px 0; }'
			. '.slms-cert-body p { font-size: 16px; margin: 10px 0; }'
			. '.slms-cert-signature { margin-top: 48px; }'
			. '.slms-cert-signature img { max-height: 56px; }'
			. '.slms-cert-signature-name { border-top: 1px solid #9ca3af; display: inline-block; padding-top: 6px; font-size: 14px; }'
			. '.slms-cert-code { font-size: 11px; color: #6b7280; margin-top: 28px; }'
			. '</style></head><body>';
		$html .= '<div class="slms-cert-page"><div class="slms-cert-frame"><div class="slms-cert-inner">';
		if ( '' !== $logo ) {
			$html .= '<img class="slms-cert-logo" src="' . esc_url( $logo ) . '" alt="" />';
		}
		$html .= '<div class="slms-cert-body">' . $body . '</div>';
		if ( '' !== $signature_img || '' !== $signature ) {
			$html .= '<div class="slms-cert-signature">';
			if ( '' !== $signature_img ) {
				$html .= '<img src="' . esc_url( $signature_img ) . '" alt="" /><br />';
			}
			if ( '' !== $signature ) {
				$html .= '<span class="slms-cert-signature-name">' . esc_html( $signature ) . '</span>';
			}
			$html .= '</div>';
		}
		$html .= '<p class="slms-cert-code">' . esc_html__( 'Certificate code', 'simple-lms' ) . ': ' . esc_html( (string) ( $record['certificate_code'] ?? '' ) ) . '</p>';
		$html .= '</div></div></div></body></html>';

		return $html;
	}

	/**
	 * Build a merge-tag context from a stored record's frozen values.
	 *
	 * @param array<string, mixed> $record Issued certificate record.
	 * @return array<string, string>
	 */
	private static function record_context( array $record ): array {
		if ( ! empty( $record['design_context'] ) && is_array( $record['design_context'] ) ) {
			return $record['design_context'];
		}
		$code = (string) ( $record['certificate_code'] ?? '' );
		return array(
			'student_name'        => (string) ( $record['student_name'] ?? '' ),
			'student_email'       => (string) ( $record['student_email'] ?? '' ),
			'student_state'       => (string) ( $record['student_state'] ?? '' ),
			'student_state_name'  => (string) ( $record['student_state_name'] ?? '' ),
			'course_title'        => (string) ( $record['course_title'] ?? '' ),
			'course_credit_hours' => (string) ( $record['course_credit_hours'] ?? '' ),
			'completion_date'     => self::format_date( (string) ( $record['completion_date'] ?? '' ) ),
			'certificate_code'    => $code,
			'verify_url'          => '' !== $code ? add_query_arg( 'certificate_code', $code, home_url( '/' ) ) : '',
			'site_name'           => (string) ( $record['site_name'] ?? '' ),
		);
	}

	/**
	 * Default certificate body with merge tags.
	 *
	 * @return string
	 */
	private static function default_body(): string {
		return '<p>' . esc_html__( 'Certificate of Completion', 'simple-lms' ) . '</p>'
			. '<p>' . esc_html__( 'This certifies that', 'simple-lms' ) . '</p>'
			. '<h1>{student_name}</h1>'
			. '<p>' . esc_html__( 'has successfully completed', 'simple-lms' ) . '</p>'
			. '<h2>{course_title}</h2>'
			. '<p>' . esc_html__( 'on', 'simple-lms' ) . ' {completion_date}</p>'
			. '<p>{site_name}</p>';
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
	 * Build scoped Dompdf options with all runtime writes under uploads.
	 *
	 * Dompdf's registerFont() writes font artifacts into fontDir and its
	 * file:// validation only reads inside chroot, so fontDir is a seeded
	 * mirror of the bundled fonts inside the uploads cache (symlinks when
	 * available, copies otherwise) and chroot covers the plugin, uploads,
	 * and cache trees. The plugin directory itself stays read-only.
	 *
	 * @return \SimpleLMS\Vendor\Dompdf\Options
	 */
	private static function pdf_options(): \SimpleLMS\Vendor\Dompdf\Options {
		$upload_dir = wp_upload_dir();
		$cache_dir  = trailingslashit( $upload_dir['basedir'] ) . 'simple-lms/dompdf-cache';
		wp_mkdir_p( $cache_dir );
		if ( ! file_exists( $cache_dir . '/index.php' ) ) {
			file_put_contents( $cache_dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}

		$font_dir    = $cache_dir . '/fonts';
		$bundled_dir = SLMS_PLUGIN_DIR . 'lib/vendor/dompdf/dompdf/lib/fonts';
		wp_mkdir_p( $font_dir );
		foreach ( (array) glob( $bundled_dir . '/*' ) as $bundled ) {
			$target = $font_dir . '/' . basename( $bundled );
			if ( file_exists( $target ) || ! is_file( $bundled ) ) {
				continue;
			}
			if ( ! @symlink( $bundled, $target ) ) {
				@copy( $bundled, $target );
			}
		}

		$options = new \SimpleLMS\Vendor\Dompdf\Options();
		$options->set( 'isRemoteEnabled', true );
		$options->set( 'fontDir', $font_dir );
		$options->set( 'fontCache', $cache_dir );
		$options->set( 'tempDir', $cache_dir );
		$options->set( 'chroot', array( SLMS_PLUGIN_DIR, $upload_dir['basedir'], $cache_dir ) );
		return $options;
	}

	/**
	 * Render the certificate PDF through the scoped Dompdf engine.
	 *
	 * Returns null when PDF generation is disabled, the engine is absent, or
	 * rendering fails (for example under memory pressure); callers fall back
	 * to the HTML print preview.
	 *
	 * @param array<string, mixed> $record Issued certificate record.
	 * @return string|null PDF bytes.
	 */
	public static function render_pdf( array $record ): ?string {
		if ( ! SLMS_Settings::get( 'certificate_pdf_enabled', true ) ) {
			return null;
		}

		$autoloader = SLMS_PLUGIN_DIR . 'lib/vendor/autoload.php';
		if ( ! class_exists( '\SimpleLMS\Vendor\Dompdf\Dompdf' ) && file_exists( $autoloader ) ) {
			require_once $autoloader;
		}
		if ( ! class_exists( '\SimpleLMS\Vendor\Dompdf\Dompdf' ) ) {
			return null;
		}

		try {
			$dompdf = new \SimpleLMS\Vendor\Dompdf\Dompdf( self::pdf_options() );
			SLMS_Certificate_Renderer::register_fonts( $dompdf );

			// Frozen design + context recompiles deterministically with local
			// asset paths; template edits after issuance cannot change it.
			$design = is_array( $record['design'] ?? null ) ? $record['design'] : null;
			if ( null === $design && SLMS_Certificate_Renderer::has_design( absint( $record['template_id'] ?? 0 ) ) ) {
				$design = SLMS_Certificate_Renderer::design_for( absint( $record['template_id'] ?? 0 ) );
			}

			if ( null !== $design ) {
				$compiled = SLMS_Certificate_Renderer::render_html( $design, self::record_context( $record ), true );
				$dompdf->loadHtml( $compiled['html'] );
				$dompdf->setPaper( $design['page']['size'], $design['page']['orientation'] );
			} else {
				$dompdf->loadHtml( self::render_html( $record ) );
				$orientation = 'portrait' === get_post_meta( absint( $record['template_id'] ?? 0 ), '_slms_certificate_orientation', true ) ? 'portrait' : 'landscape';
				$dompdf->setPaper( 'letter', $orientation );
			}
			$dompdf->render();
			return $dompdf->output();
		} catch ( \Throwable $error ) {
			error_log( '[SimpleLMS] Certificate PDF rendering failed: ' . $error->getMessage() );
			return null;
		}
	}

	/**
	 * Render an unsaved design draft as a watermarked preview PDF.
	 *
	 * @param array<string, mixed>  $design  Sanitized design draft.
	 * @param array<string, string> $context Simulated merge-tag context.
	 * @return string|null PDF bytes or null when the engine is unavailable.
	 */
	public static function render_preview_pdf( array $design, array $context ): ?string {
		$autoloader = SLMS_PLUGIN_DIR . 'lib/vendor/autoload.php';
		if ( ! class_exists( '\SimpleLMS\Vendor\Dompdf\Dompdf' ) && file_exists( $autoloader ) ) {
			require_once $autoloader;
		}
		if ( ! class_exists( '\SimpleLMS\Vendor\Dompdf\Dompdf' ) ) {
			return null;
		}

		try {
			$dompdf = new \SimpleLMS\Vendor\Dompdf\Dompdf( self::pdf_options() );
			SLMS_Certificate_Renderer::register_fonts( $dompdf );

			$compiled = SLMS_Certificate_Renderer::render_html( $design, $context, true, true );
			$dompdf->loadHtml( $compiled['html'] );
			$dompdf->setPaper( $design['page']['size'], $design['page']['orientation'] );
			$dompdf->render();
			return $dompdf->output();
		} catch ( \Throwable $error ) {
			error_log( '[SimpleLMS] Certificate preview PDF rendering failed: ' . $error->getMessage() );
			return null;
		}
	}

	/**
	 * Stream a certificate download (PDF when available, HTML fallback).
	 *
	 * Ownership must already be verified by the caller.
	 *
	 * @param string $code Certificate code.
	 * @return void
	 */
	public static function stream( string $code ): void {
		$found = self::find_by_code( $code );
		if ( null === $found ) {
			status_header( 404 );
			exit;
		}

		$record   = $found['record'];
		$filename = 'certificate-' . substr( (string) $record['certificate_code'], 0, 8 );
		$pdf      = self::render_pdf( $record );

		nocache_headers();
		if ( null !== $pdf ) {
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: inline; filename="' . $filename . '.pdf"' );
			header( 'Content-Length: ' . strlen( $pdf ) );
			echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF bytes.
		} else {
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'Content-Disposition: inline; filename="' . $filename . '.html"' );
			echo self::render_html( $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped template document.
		}
		exit;
	}
}