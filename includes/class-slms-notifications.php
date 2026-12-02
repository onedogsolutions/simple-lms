<?php
/**
 * Course completion email notifications with certificate PDF attachment.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the Course Completed Confirmation email when a native certificate is
 * issued, with the certificate PDF rendered from the frozen snapshot attached.
 *
 * Commerce and enrollment email stays owned by the active checkout layer
 * (PMPro, WooCommerce, …); SimpleLMS sends only course completion and
 * certificate delivery. Emails fire on `simple_lms_certificate_issued`, which
 * `SLMS_Certificates::issue()` fires only when a record is newly created, so
 * idempotent re-checks never double-send and legacy Gravity Forms / Gravity
 * PDF notifications are never duplicated while those providers are active.
 */
final class SLMS_Notifications {
	/**
	 * Register notification hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'simple_lms_certificate_issued', array( self::class, 'handle_certificate_issued' ), 10, 3 );
	}

	/**
	 * Send the completion email for a newly issued certificate.
	 *
	 * @param string $code      Certificate verification code.
	 * @param int    $course_id Course post ID.
	 * @param int    $user_id   User ID.
	 * @return bool Whether an email was sent.
	 */
	public static function handle_certificate_issued( string $code, int $course_id, int $user_id ): bool {
		if ( ! SLMS_Settings::get( 'completion_email_enabled', true ) ) {
			return false;
		}

		$record = SLMS_Certificates::record( $course_id, $user_id );
		if ( null === $record || (string) ( $record['certificate_code'] ?? '' ) !== $code ) {
			return false;
		}

		/**
		 * Filters whether the completion email should be sent for a certificate.
		 *
		 * Return false from bulk imports, tests, or silent admin actions to
		 * suppress mail without disabling the setting.
		 *
		 * @param bool                 $send       Whether to send.
		 * @param array<string, mixed> $certificate Frozen certificate record.
		 * @param int                  $user_id   User ID.
		 * @param int                  $course_id Course post ID.
		 */
		if ( ! apply_filters( 'simple_lms_send_completion_email', true, $record, $user_id, $course_id ) ) {
			return false;
		}

		$args = self::build_email_args( $record, $user_id, $course_id );
		if ( empty( $args['to'] ) ) {
			return false;
		}
		$args['record'] = $record;

		/**
		 * Filters the completion email arguments before wp_mail().
		 *
		 * @param array<string, mixed> $args      Keys: to, subject, message, headers, attachments.
		 * @param array<string, mixed> $certificate Frozen certificate record.
		 */
		$args = (array) apply_filters( 'simple_lms_completion_email_args', $args, $record );

		return self::send( $args );
	}

	/**
	 * Build the mail payload with every merge tag interpolated.
	 *
	 * @param array<string, mixed> $record    Frozen certificate record.
	 * @param int                  $user_id   User ID.
	 * @param int                  $course_id Course post ID.
	 * @return array{to: string, subject: string, message: string, headers: string[], attachments: string[], filename: string}
	 */
	public static function build_email_args( array $record, int $user_id = 0, int $course_id = 0 ): array {
		$user_id   = $user_id > 0 ? $user_id : absint( $record['user_id'] ?? 0 );
		$course_id = $course_id > 0 ? $course_id : absint( $record['course_id'] ?? 0 );
		$context   = self::merge_context( $record, $user_id, $course_id );

		$subject = (string) SLMS_Settings::get( 'completion_email_subject', SLMS_Settings::defaults()['completion_email_subject'] );
		$body    = (string) SLMS_Settings::get( 'completion_email_body', SLMS_Settings::defaults()['completion_email_body'] );

		$to = (string) ( $context['student_email'] ?: (string) ( get_userdata( $user_id )->user_email ?? '' ) );
		// Merge values are escaped for their target context: mail headers must
		// never see newlines, the HTML body must never see raw user data.
		$subject = self::interpolate( $subject, $context, true );
		$message = self::interpolate( wp_kses_post( $body ), $context, false );

		$from_name = sanitize_text_field( (string) SLMS_Settings::get( 'completion_email_from_name', '' ) );
		if ( '' === $from_name ) {
			$from_name = get_bloginfo( 'name' );
		}
		$reply_to = sanitize_email( (string) SLMS_Settings::get( 'completion_email_reply_to', '' ) );
		if ( '' === $reply_to ) {
			$reply_to = (string) get_option( 'admin_email', '' );
		}

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$headers[] = 'From: ' . self::header_value( $from_name ) . ' <' . self::header_value( (string) get_option( 'admin_email', '' ) ) . '>';
		if ( '' !== $reply_to ) {
			$headers[] = 'Reply-To: ' . self::header_value( $reply_to );
		}
		foreach ( self::bcc_recipients() as $bcc ) {
			$headers[] = 'Bcc: ' . $bcc;
		}

		return array(
			'to'          => $to,
			'subject'     => self::header_value( $subject ),
			'message'     => $message,
			'headers'     => $headers,
			'attachments' => array(),
			'filename'    => self::pdf_filename( $record, $context ),
		);
	}

	/**
	 * Resolve the sanitized Bcc list from settings.
	 *
	 * @return string[]
	 */
	public static function bcc_recipients(): array {
		$raw    = (string) SLMS_Settings::get( 'completion_email_bcc', '' );
		$emails = array();
		// "Name <a@b.c>, c@d.e" — split only on commas outside angle brackets,
		// then drop any display-name part so only bare addresses remain.
		$parts = preg_split( '/[,;](?![^<]*>)/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		foreach ( $parts as $address ) {
			if ( preg_match( '/<([^>]*)>/', $address, $matches ) ) {
				$address = $matches[1];
			}
			$email = sanitize_email( $address );
			if ( '' !== $email && ! in_array( $email, $emails, true ) ) {
				$emails[] = $email;
			}
		}
		return $emails;
	}

	/**
	 * Resolve all completion-email merge tags from the frozen record.
	 *
	 * @param array<string, mixed> $record    Frozen certificate record.
	 * @param int                  $user_id   User ID.
	 * @param int                  $course_id Course post ID.
	 * @return array<string, string>
	 */
	public static function merge_context( array $record, int $user_id = 0, int $course_id = 0 ): array {
		$user_id = $user_id > 0 ? $user_id : absint( $record['user_id'] ?? 0 );
		$course_id = $course_id > 0 ? $course_id : absint( $record['course_id'] ?? 0 );
		$code    = (string) ( $record['certificate_code'] ?? '' );
		$user    = get_userdata( $user_id );
		$state   = SLMS_Certificate_Renderer::normalize_state( (string) ( $record['student_state'] ?? '' ) );
		$first   = trim( (string) ( explode( ' ', (string) ( $record['student_name'] ?? '' ) )[0] ?? '' ) );
		if ( '' === $first ) {
			$first = (string) ( $user->first_name ?? '' );
		}

		$completion_date = (string) ( $record['completion_date'] ?? '' );
		$timestamp       = strtotime( $completion_date );

		return array(
			'student_name'         => (string) ( $record['student_name'] ?? '' ),
			'student_first_name'   => $first,
			'student_email'        => (string) ( $record['student_email'] ?? ( $user->user_email ?? '' ) ),
			'student_state'        => $state,
			'student_state_name'   => SLMS_Certificate_Renderer::states()[ $state ] ?? '',
			'course_title'         => (string) ( $record['course_title'] ?? get_the_title( $course_id ) ),
			'course_credit_hours'  => (string) ( $record['course_credit_hours'] ?? '' ),
			'completion_date'      => false !== $timestamp ? date_i18n( (string) get_option( 'date_format', 'F j, Y' ), $timestamp ) : $completion_date,
			'certificate_code'     => $code,
			// Test previews have no real download route; point at the account
			// page (the Form 5 copy tells learners to use their dashboard).
			'certificate_download_url' => '' !== $code && empty( $record['test_preview'] )
				? SLMS_Certificates::download_url( $code )
				: self::account_url( $record, $course_id, $user_id ),
			// Verification lives on the site's certificate page; page 465 on
			// Laser Aesthetics renders the lookup form from the query string.
			'verify_url'           => '' !== $code ? self::verify_url( $code ) : '',
			'site_name'            => (string) ( $record['site_name'] ?? get_bloginfo( 'name' ) ),
		);
	}

	/**
	 * Replace {tag} merge tags. Values are escaped for the target context.
	 *
	 * @param string $text    Template text.
	 * @param array<string, string> $context Merge context.
	 * @param bool   $escape_headers Escape for header/subject use.
	 * @return string
	 */
	private static function interpolate( string $text, array $context, bool $escape_headers = true ): string {
		foreach ( $context as $key => $value ) {
			$replacement = $escape_headers ? self::header_value( $value ) : esc_html( $value );
			if ( in_array( $key, array( 'certificate_download_url', 'verify_url' ), true ) ) {
				$replacement = $escape_headers ? $value : esc_url( $value );
			}
			$text = str_replace( '{' . $key . '}', $replacement, $text );
		}
		return $text;
	}

	/**
	 * Strip newlines so interpolated values can never inject mail headers.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function header_value( string $value ): string {
		return str_replace( array( "\r", "\n" ), '', $value );
	}

	/**
	 * Certificate/account URL for records without a real download route
	 * (test previews): the learner's account page, then any dual-read
	 * certificate URL, then the home URL.
	 *
	 * @param array<string, mixed> $record    Certificate record.
	 * @param int                  $course_id Course post ID.
	 * @param int                  $user_id   User ID.
	 * @return string
	 */
	private static function account_url( array $record, int $course_id, int $user_id ): string {
		$candidates = array();
		if ( ! empty( $record['certificate_download_url'] ) ) {
			$candidates[] = (string) $record['certificate_download_url'];
		}
		$page_id = absint( (string) SLMS_Settings::get( 'account_page_id', 0 ) );
		if ( $page_id > 0 ) {
			$candidates[] = (string) get_permalink( $page_id );
		}
		$resolved = (string) SLMS_Certificates::resolve_url( $course_id, $user_id );
		if ( '' !== $resolved ) {
			$candidates[] = $resolved;
		}
		$candidates[] = home_url( '/' );
		foreach ( $candidates as $url ) {
			if ( '' !== $url && false !== strpos( $url, 'http' ) ) {
				return $url;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Public verification URL for a certificate code.
	 *
	 * Prefers the configured certificate/verification page (the page hosts the
	 * `[simple_lms_verify_certificate]` shortcode, which pre-fills from the
	 * `certificate_code` query string) and falls back to the home URL.
	 *
	 * @param string $code Certificate verification code.
	 * @return string
	 */
	public static function verify_url( string $code ): string {
		$page_id = absint( (string) SLMS_Settings::get( 'verification_page_id', 0 ) );
		$base    = $page_id > 0 ? (string) get_permalink( $page_id ) : '';
		if ( '' === $base || false === strpos( $base, 'http' ) ) {
			$base = home_url( '/' );
		}
		return (string) apply_filters( 'simple_lms_completion_email_verify_url', add_query_arg( 'certificate_code', rawurlencode( $code ), $base ), $code );
	}

	/**
	 * Build the attached PDF filename.
	 *
	 * Mirrors the Gravity PDF feed convention verified on Laser Aesthetics
	 * staging (Phase 0): `{FirstName}-{LastName}-{Course Title}-{Completion
	 * Date}` — e.g. `Sara-Hall-October 28th, 2026.pdf` for the 10 Hour Texas
	 * config. The short certificate-code suffix keeps re-issued certificates
	 * from colliding in the temp directory.
	 *
	 * @param array<string, mixed>    $record  Frozen certificate record.
	 * @param array<string, string>   $context Merge context.
	 * @return string
	 */
	public static function pdf_filename( array $record, array $context = array() ): string {
		$first = '';
		$last  = '';
		$user  = get_userdata( absint( $record['user_id'] ?? 0 ) );
		if ( $user ) {
			$first = (string) $user->first_name;
			$last  = (string) $user->last_name;
		}
		if ( '' === $first || '' === $last ) {
			$parts = preg_split( '/\s+/', trim( (string) ( $record['student_name'] ?? '' ) ) ) ?: array();
			if ( '' === $first ) {
				$first = (string) ( $parts[0] ?? '' );
			}
			if ( '' === $last ) {
				$last = (string) end( $parts );
			}
		}

		$completion = (string) ( $record['completion_date'] ?? '' );
		$timestamp  = strtotime( $completion );
		// Gravity PDF's `{Completion Date:21:F jS&comma; Y}` pattern.
		$date = false !== $timestamp ? gmdate( 'F jS, Y', $timestamp ) : '';

		$course = (string) ( $record['course_title'] ?? '' );
		// The staging pattern omits the course for the 10 Hour Texas feed;
		// keep the full pattern here — the code suffix disambiguates anyway.
		// Gravity PDF renders `{Completion Date:21:F jS&comma; Y}` with the
		// comma; sanitize_file_name() turns it into a dash.
		$date = str_replace( ',', '-', $date );
		$name = implode( '-', array_filter( array( $first, $last, $course, $date ), static fn( $part ): bool => '' !== trim( (string) $part ) ) );
		if ( '' === trim( $name ) ) {
			$name = 'certificate';
		}
		$filename = preg_replace( '/-+/', '-', preg_replace( '/\.pdf$/i', '', sanitize_file_name( $name ) ) );
		$filename .= '-' . substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $record['certificate_code'] ?? '' ) ) ), 0, 8 ) . '.pdf';

		/**
		 * Filters the attached certificate PDF filename.
		 *
		 * @param string               $filename Sanitized filename.
		 * @param array<string, mixed> $record   Frozen certificate record.
		 */
		return (string) apply_filters( 'simple_lms_completion_email_filename', $filename, $record );
	}

	/**
	 * Render the certificate PDF to a protected temp file for attachment.
	 *
	 * @param array<string, mixed> $record Frozen certificate record.
	 * @return string Temp file path, or '' when PDF generation is unavailable.
	 */
	public static function temp_pdf_path( array $record ): string {
		if ( ! SLMS_Settings::get( 'certificate_pdf_enabled', true ) ) {
			return '';
		}

		$pdf = SLMS_Certificates::render_pdf( $record );
		if ( null === $pdf || '' === $pdf ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( '[SimpleLMS] Completion email: certificate PDF generation failed for ' . (string) ( $record['certificate_code'] ?? 'unknown' ) . '; sending without attachment.' );
			}
			return '';
		}

		$upload_dir = wp_upload_dir();
		$tmp_dir    = trailingslashit( $upload_dir['basedir'] ) . 'simple-lms/tmp';
		wp_mkdir_p( $tmp_dir );
		if ( ! file_exists( $tmp_dir . '/index.php' ) ) {
			file_put_contents( $tmp_dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! file_exists( $tmp_dir . '/.htaccess' ) ) {
			file_put_contents( $tmp_dir . '/.htaccess', "Deny from all\n" );
		}

		if ( ! empty( $record['test_preview'] ) ) {
			$preview = SLMS_Certificates::render_preview_pdf(
				is_array( $record['design'] ?? null ) ? $record['design'] : array(),
				is_array( $record['design_context'] ?? null ) ? $record['design_context'] : array()
			);
			if ( null === $preview ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( '[SimpleLMS] Completion email: preview PDF generation failed; sending without attachment.' );
				}
				return '';
			}
			$pdf = $preview;
		}

		$path = $tmp_dir . '/' . sanitize_file_name( (string) ( $record['_email_filename'] ?? 'certificate.pdf' ) );
		if ( false === file_put_contents( $path, $pdf ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( '[SimpleLMS] Completion email: could not write temp PDF at ' . $path );
			}
			return '';
		}

		// The filename is consumed once; later calls must not overwrite it.
		unset( $record['_email_filename'] );

		return $path;
	}

	/**
	 * Send a prepared mail payload, attaching the certificate PDF when enabled.
	 *
	 * The temp PDF is always deleted immediately after wp_mail() returns —
	 * including when wp_mail() fails.
	 *
	 * @param array<string, mixed> $args Keys: to, subject, message, headers, attachments, filename.
	 *                                   Pass `attachments_used` by reference to learn which
	 *                                   files were actually attached to the message.
	 * @return bool
	 */
	public static function send( array $args ): bool {
		$to      = sanitize_email( (string) ( $args['to'] ?? '' ) );
		$subject = (string) ( $args['subject'] ?? '' );
		$message = (string) ( $args['message'] ?? '' );
		$headers = array_values( array_filter( (array) ( $args['headers'] ?? array() ), static fn( $header ): bool => is_string( $header ) && '' !== $header ) );

		$attachments         = array_values( array_filter( (array) ( $args['attachments'] ?? array() ), 'is_string' ) );
		$attachments_used    = null;
		$report_attachments  = isset( $args['attachments_used'] ) && is_array( $args['attachments_used'] );
		$attach_pdf          = (bool) ( $args['attach_pdf'] ?? true ) && SLMS_Settings::get( 'completion_email_attach_pdf', true );
		$record              = is_array( $args['record'] ?? null ) ? $args['record'] : array();
		$filename            = (string) ( $args['filename'] ?? '' );
		$temp_pdf            = '';

		// A test send carries its own draft record; the production path reads
		// the frozen record passed through the `record` key by the caller.
		if ( $attach_pdf && empty( $attachments ) && empty( $record ) && ! empty( $args['certificate'] ) && is_array( $args['certificate'] ) ) {
			$record = $args['certificate'];
		}
		if ( $attach_pdf && empty( $attachments ) && ! empty( $record ) ) {
			if ( '' !== $filename ) {
				$record['_email_filename'] = $filename;
			}
			$temp_pdf = self::temp_pdf_path( $record );
			if ( '' !== $temp_pdf ) {
				$attachments[] = $temp_pdf;
			}
		}

		if ( $report_attachments ) {
			// `send()` receives $args by value, but the caller's array element
			// is a reference, so this writes through to the caller.
			$args['attachments_used'] = $attachments;
		}

		try {
			return (bool) wp_mail( $to, $subject, $message, $headers, $attachments );
		} finally {
			if ( '' !== $temp_pdf && file_exists( $temp_pdf ) ) {
				wp_delete_file( $temp_pdf );
			}
		}
	}

	/**
	 * Send a watermarked sample-PDF test email from the Settings screen.
	 *
	 * @param string               $recipient Recipient email address.
	 * @param array<string, mixed> $options   Optional course_id, student_state, subject, body, attach_pdf.
	 * @return array{sent: bool, attached_pdf: bool, matched_state: string}|\WP_Error
	 */
	public static function send_test( string $recipient, array $options = array() ): \WP_Error|array {
		$recipient = sanitize_email( $recipient );
		if ( ! is_email( $recipient ) ) {
			return new \WP_Error( 'simple_lms_invalid_email', __( 'Enter a valid recipient email address.', 'simple-lms' ), array( 'status' => 400 ) );
		}

		$course_id = absint( $options['course_id'] ?? 0 );
		if ( $course_id < 1 || SLMS_Post_Types::COURSE !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'simple_lms_test_course_required', __( 'Choose a course for the sample certificate.', 'simple-lms' ), array( 'status' => 400 ) );
		}

		$state  = SLMS_Certificate_Renderer::normalize_state( (string) ( $options['student_state'] ?? '' ) );
		$design = SLMS_Certificate_Renderer::design_for( SLMS_Certificates::template_for_course( $course_id ) );
		$code   = wp_generate_uuid4();
		$context = SLMS_Certificate_Renderer::build_context(
			$course_id,
			get_current_user_id(),
			array(
				'student_name'     => __( 'Test Student', 'simple-lms' ),
				'student_email'    => $recipient,
				'student_state'    => $state,
				'completion_date'  => current_time( 'mysql' ),
				'certificate_code' => $code,
			)
		);

		$compiled = SLMS_Certificate_Renderer::render_html( $design, $context );
		$record   = array(
			'certificate_code'    => $code,
			'user_id'             => 0,
			'course_id'           => $course_id,
			'template_id'         => SLMS_Certificates::template_for_course( $course_id ),
			'issued_at'           => current_time( 'mysql' ),
			'student_name'        => $context['student_name'],
			'student_email'       => $recipient,
			'course_title'        => $context['course_title'],
			'completion_date'     => current_time( 'mysql' ),
			'site_name'           => get_bloginfo( 'name' ),
			'student_state'       => $compiled['matched_state'],
			'student_state_name'  => $context['student_state_name'],
			'course_credit_hours' => $context['course_credit_hours'],
			'design'              => $design,
			'design_context'      => $context,
			'html'                => $compiled['html'],
			'matched_overrides'   => $compiled['matched_overrides'],
			'test_preview'        => true,
		);

		$attach = array_key_exists( 'attach_pdf', $options )
			? rest_sanitize_boolean( $options['attach_pdf'] )
			: (bool) SLMS_Settings::get( 'completion_email_attach_pdf', true );

		$args = self::build_email_args( $record, 0, $course_id );
		// merge_context() already resolves a real verify_url from the sample
		// code and points test-preview download links at the account page.
		$merge = self::merge_context( $record, 0, $course_id );
		if ( '' === (string) $merge['certificate_download_url'] ) {
			$merge['certificate_download_url'] = home_url( '/' );
		}
		if ( isset( $options['subject'] ) && '' !== trim( (string) $options['subject'] ) ) {
			$args['subject'] = self::interpolate( (string) $options['subject'], $merge );
		}
		if ( isset( $options['body'] ) && '' !== trim( (string) $options['body'] ) ) {
			$args['message'] = self::interpolate( wp_kses_post( (string) $options['body'] ), $merge, false );
		}
		$args['to']        = $recipient;
		$args['attach_pdf'] = $attach;
		$args['record']    = $record;

		// Report whether a PDF was actually attached. send() records the
		// attachment list it used by reference so the caller never has to
		// render a second sample file just to answer that question.
		$used_attachments = array();
		$args['attachments_used'] =& $used_attachments;

		$sent = self::send( $args );
		if ( ! $sent ) {
			return new \WP_Error( 'simple_lms_test_mail_failed', __( 'The test email could not be sent. Check the site mail transport.', 'simple-lms' ), array( 'status' => 502 ) );
		}

		return array(
			'sent'          => true,
			'attached_pdf'  => ! empty( $used_attachments ),
			'matched_state' => $compiled['matched_state'],
		);
	}
}
