<?php
/**
 * Visual certificate design schema and Dompdf-safe renderer.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compiles the `_slms_cert_design` JSON schema (Base Certificate + State
 * Overrides) into deterministic CSS 2.1 HTML for Dompdf and the live preview.
 *
 * Every recipient receives the Base Certificate unless their normalized
 * 2-letter state matches a `state_text` override or a per-block `states`
 * filter. No raw HTML is ever trusted: visual text inputs are limited to a
 * bold/italic/line-break allowlist plus `**bold**` / `*italic*` markers.
 */
final class SLMS_Certificate_Renderer {
	public const SCHEMA_VERSION = 1;
	public const DESIGN_META    = '_slms_cert_design';
	public const VERSION_META   = '_slms_cert_schema_version';
	public const STATE_META     = '_slms_student_state';
	public const CREDIT_META    = '_slms_credit_hours';

	/**
	 * US states, DC, and territories for normalization and the builder UI.
	 *
	 * @return array<string, string> code => name
	 */
	public static function states(): array {
		return array(
			'AL' => 'Alabama',
			'AK' => 'Alaska',
			'AZ' => 'Arizona',
			'AR' => 'Arkansas',
			'CA' => 'California',
			'CO' => 'Colorado',
			'CT' => 'Connecticut',
			'DE' => 'Delaware',
			'DC' => 'District of Columbia',
			'FL' => 'Florida',
			'GA' => 'Georgia',
			'HI' => 'Hawaii',
			'ID' => 'Idaho',
			'IL' => 'Illinois',
			'IN' => 'Indiana',
			'IA' => 'Iowa',
			'KS' => 'Kansas',
			'KY' => 'Kentucky',
			'LA' => 'Louisiana',
			'ME' => 'Maine',
			'MD' => 'Maryland',
			'MA' => 'Massachusetts',
			'MI' => 'Michigan',
			'MN' => 'Minnesota',
			'MS' => 'Mississippi',
			'MO' => 'Missouri',
			'MT' => 'Montana',
			'NE' => 'Nebraska',
			'NV' => 'Nevada',
			'NH' => 'New Hampshire',
			'NJ' => 'New Jersey',
			'NM' => 'New Mexico',
			'NY' => 'New York',
			'NC' => 'North Carolina',
			'ND' => 'North Dakota',
			'OH' => 'Ohio',
			'OK' => 'Oklahoma',
			'OR' => 'Oregon',
			'PA' => 'Pennsylvania',
			'RI' => 'Rhode Island',
			'SC' => 'South Carolina',
			'SD' => 'South Dakota',
			'TN' => 'Tennessee',
			'TX' => 'Texas',
			'UT' => 'Utah',
			'VT' => 'Vermont',
			'VA' => 'Virginia',
			'WA' => 'Washington',
			'WV' => 'West Virginia',
			'WI' => 'Wisconsin',
			'WY' => 'Wyoming',
			'AS' => 'American Samoa',
			'GU' => 'Guam',
			'MP' => 'Northern Mariana Islands',
			'PR' => 'Puerto Rico',
			'VI' => 'U.S. Virgin Islands',
		);
	}

	/**
	 * Normalize a raw state value ("Georgia", "ga", "GA") to its 2-letter code.
	 *
	 * Legacy Form 5 entries are free text, so full names and case variants
	 * must resolve; unknown values (cities, provinces) return an empty string
	 * and fall back to the Base Certificate.
	 *
	 * @param string $raw Raw state input.
	 * @return string Uppercase code or ''.
	 */
	public static function normalize_state( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		$code = strtoupper( $raw );
		if ( isset( self::states()[ $code ] ) ) {
			return $code;
		}
		foreach ( self::states() as $state_code => $name ) {
			if ( 0 === strcasecmp( $raw, $name ) ) {
				return $state_code;
			}
		}
		return '';
	}

	/**
	 * Merge tags available in every visual text field.
	 *
	 * @return array<string, string> token => label
	 */
	public static function merge_tags(): array {
		return array(
			'{student_name}'        => __( 'Student Name', 'simple-lms' ),
			'{student_email}'       => __( 'Student Email', 'simple-lms' ),
			'{student_state}'       => __( 'State Code', 'simple-lms' ),
			'{student_state_name}'  => __( 'State Name', 'simple-lms' ),
			'{course_title}'        => __( 'Course Title', 'simple-lms' ),
			'{course_credit_hours}' => __( 'Credit Hours', 'simple-lms' ),
			'{completion_date}'     => __( 'Completion Date', 'simple-lms' ),
			'{certificate_code}'    => __( 'Certificate Code', 'simple-lms' ),
			'{verify_url}'          => __( 'Verification URL', 'simple-lms' ),
			'{site_name}'           => __( 'Site Name', 'simple-lms' ),
		);
	}

	/**
	 * The default Base Certificate design.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_design(): array {
		return array(
			'page'   => array(
				'size'                     => 'letter',
				'orientation'              => 'landscape',
				'margins'                  => array(
					'top'    => 28,
					'right'  => 36,
					'bottom' => 28,
					'left'   => 36,
				),
				'background_attachment_id' => 0,
				'border_style'             => 'double',
				'border_color'             => '#1e293b',
				'font_family'              => 'DejaVu Serif',
				'text_color'               => '#111827',
				'accent_color'             => '#9a7b4f',
			),
			'blocks' => array(
				array(
					'id'            => 'blk_logo',
					'type'          => 'image',
					'attachment_id' => 0,
					'width_pt'      => 140,
					'align'         => 'center',
					'states'        => array(),
				),
				array(
					'id'           => 'blk_title',
					'type'         => 'heading',
					'text'         => __( 'Certificate of Completion', 'simple-lms' ),
					'font_size_pt' => 28,
					'align'        => 'center',
					'uppercase'    => true,
					'states'       => array(),
				),
				array(
					'id'           => 'blk_recipient',
					'type'         => 'recipient_name',
					'prefix'       => __( 'Presented to', 'simple-lms' ),
					'text'         => '{student_name}',
					'font_size_pt' => 24,
					'align'        => 'center',
					'states'       => array(),
				),
				array(
					'id'              => 'blk_state_lines',
					'type'            => 'state_text',
					'label'           => __( 'State-Specific Verbiage (Below Name)', 'simple-lms' ),
					'font_size_pt'    => 11,
					'align'           => 'center',
					'base_text'       => '',
					'state_overrides' => array(),
					'states'          => array(),
				),
				array(
					'id'           => 'blk_course',
					'type'         => 'text',
					'text'         => __( 'For successfully completing **{course_title}** on {completion_date}.', 'simple-lms' ),
					'font_size_pt' => 13,
					'align'        => 'center',
					'states'       => array(),
				),
				array(
					'id'      => 'blk_signatures',
					'type'    => 'signatures',
					'columns' => array(
						array(
							'image_attachment_id' => 0,
							'name'                => __( 'Instructor Name', 'simple-lms' ),
							'title'               => __( 'Program Director', 'simple-lms' ),
						),
						array(
							'image_attachment_id' => 0,
							'name'                => '{completion_date}',
							'title'               => __( 'Date Issued', 'simple-lms' ),
						),
					),
					'states'  => array(),
				),
				array(
					'id'           => 'blk_footer',
					'type'         => 'footer',
					'text'         => __( 'Certificate ID: {certificate_code} • Verify at {verify_url}', 'simple-lms' ),
					'font_size_pt' => 9,
					'align'        => 'center',
					'states'       => array(),
				),
			),
		);
	}

	/**
	 * Starter presets, including the Laser Aesthetics layouts verified against
	 * staging Gravity PDF configs (Phase 10A discovery, 2026-12-01).
	 *
	 * Legacy overrides are Texas and North Carolina; Georgia and Minnesota
	 * receive the Base Certificate. Verbatim compliance lines — including the
	 * source wording — are preserved from the live PDF configurations.
	 *
	 * @return array<int, array{id: string, label: string, description: string, design: array<string, mixed>}>
	 */
	public static function presets(): array {
		$tx_line = 'Has completed %s hours of continuing education as required by 16 Texas Administrative Code 118.35 Laser Hair Removal Program Administrative Rules';
		$nc_line = 'Has completed %s hours of continuing education as required by North Carolina General Statues § 88A-13 Electrolosis practice act Laser Hair Removal Program Administrative Rules';
		$base    = 'Has completed %s hours of continuing education for laser hair reduction that meet or exceed national standards.';

		$presets = array(
			array(
				'id'          => 'default',
				'label'       => __( 'Base Certificate', 'simple-lms' ),
				'description' => __( 'Clean default layout with an empty state-verbiage slot.', 'simple-lms' ),
				'design'      => self::default_design(),
			),
		);

		foreach ( array(
			array( 'ten', '10', '10 Hour', true ),
			array( 'eight', '8', '8 Hour', false ),
			array( 'five', '5', '5 Hour', true ),
		) as list( $word, $numeral, $label, $has_nc ) ) {
			// Verbatim live-config wording: "ten (10) hours", "eight (8) hours", "five (5) hours".
			$hours     = $word . ' (' . $numeral . ')';
			$overrides = array(
				array(
					'id'     => 'ovr_tx',
					'label'  => 'Texas',
					'states' => array( 'TX' ),
					'text'   => sprintf( $tx_line, $hours ),
				),
			);
			if ( $has_nc ) {
				$overrides[] = array(
					'id'     => 'ovr_nc',
					'label'  => 'North Carolina',
					'states' => array( 'NC' ),
					'text'   => sprintf( $nc_line, $hours ),
				);
			}
			$presets[] = array(
				'id'          => 'laser-aesthetics-' . $word,
				'label'       => sprintf( 'Laser Aesthetics — %s CE', $label ),
				'description' => __( 'AALP base layout with the verified Texas / North Carolina compliance overrides.', 'simple-lms' ),
				'design'      => self::laser_aesthetics_design( sprintf( $base, $hours ), $overrides ),
			);
		}

		$presets[] = array(
			'id'          => 'laser-aesthetics-single',
			'label'       => __( 'Laser Aesthetics — Single Course', 'simple-lms' ),
			'description' => __( 'AALP base layout for single courses; no state overrides.', 'simple-lms' ),
			'design'      => self::laser_aesthetics_design( 'Has completed a {course_title} Class.', array() ),
		);

		return $presets;
	}

	/**
	 * Build the AALP base layout captured from `aalp-certificate.php`.
	 *
	 * @param string              $course_info Base course-information line.
	 * @param array<int, array>   $overrides   State override rows.
	 * @return array<string, mixed>
	 */
	private static function laser_aesthetics_design( string $course_info, array $overrides ): array {
		$design                          = self::default_design();
		$design['page']['font_family']   = 'Lora';
		$design['page']['border_style']  = 'none';
		$design['page']['text_color']    = '#000000';
		$design['page']['accent_color']  = '#000000';
		$design['page']['margins']       = array(
			'top'    => 60,
			'right'  => 72,
			'bottom' => 60,
			'left'   => 72,
		);
		$design['blocks'] = array(
			array(
				'id'           => 'blk_business',
				'type'         => 'heading',
				'text'         => 'Association of Aesthetic Laser Professionals',
				'font_size_pt' => 20,
				'align'        => 'center',
				'uppercase'    => false,
				'states'       => array(),
			),
			array(
				'id'           => 'blk_board',
				'type'         => 'text',
				'text'         => 'By the authority of the AALP Board of Directors Hereby states that',
				'font_size_pt' => 20,
				'align'        => 'center',
				'states'       => array(),
			),
			array(
				'id'           => 'blk_recipient',
				'type'         => 'recipient_name',
				'prefix'       => '',
				'text'         => '{student_name}',
				'font_size_pt' => 32,
				'align'        => 'center',
				'uppercase'    => true,
				'states'       => array(),
			),
			array(
				'id'              => 'blk_state_lines',
				'type'            => 'state_text',
				'label'           => __( 'Course Information (State Conditional)', 'simple-lms' ),
				'font_size_pt'    => 16,
				'align'           => 'center',
				'base_text'       => $course_info,
				'state_overrides' => $overrides,
				'states'          => array(),
			),
			array(
				'id'           => 'blk_presented',
				'type'         => 'text',
				'text'         => 'Presented on {completion_date}',
				'font_size_pt' => 12,
				'align'        => 'center',
				'states'       => array(),
			),
			array(
				'id'      => 'blk_signatures',
				'type'    => 'signatures',
				'columns' => array(
					array(
						'image_attachment_id' => 0,
						'name'                => '',
						'title'               => '',
					),
					array(
						'image_attachment_id' => 0,
						'name'                => 'Michelle Eades, President',
						'title'               => 'Association of Aesthetic Laser Professionals',
					),
				),
				'states'  => array(),
			),
			array(
				'id'           => 'blk_footer',
				'type'         => 'footer',
				'text'         => __( 'Certificate ID: {certificate_code} • Verify at {verify_url}', 'simple-lms' ),
				'font_size_pt' => 8,
				'align'        => 'center',
				'states'       => array(),
			),
		);
		return $design;
	}

	/**
	 * Sanitize an untrusted design payload into the canonical schema.
	 *
	 * Unknown block types and keys are dropped, enums fall back to defaults,
	 * and every visual text field passes through the bold/italic/br allowlist.
	 *
	 * @param mixed $design Raw design (decoded JSON or array).
	 * @return array<string, mixed>
	 */
	public static function sanitize_design( mixed $design ): array {
		$defaults = self::default_design();
		if ( is_string( $design ) ) {
			$design = json_decode( $design, true );
		}
		if ( ! is_array( $design ) ) {
			return $defaults;
		}

		$page = is_array( $design['page'] ?? null ) ? $design['page'] : array();
		$clean_page = $defaults['page'];
		$clean_page['size']        = in_array( $page['size'] ?? '', array( 'letter', 'a4' ), true ) ? $page['size'] : 'letter';
		$clean_page['orientation'] = in_array( $page['orientation'] ?? '', array( 'landscape', 'portrait' ), true ) ? $page['orientation'] : 'landscape';
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$clean_page['margins'][ $side ] = min( 200, absint( $page['margins'][ $side ] ?? $defaults['page']['margins'][ $side ] ) );
		}
		$clean_page['background_attachment_id'] = absint( $page['background_attachment_id'] ?? 0 );
		$clean_page['border_style'] = in_array( $page['border_style'] ?? '', array( 'none', 'solid', 'double', 'dashed' ), true ) ? $page['border_style'] : 'double';
		foreach ( array( 'border_color', 'text_color', 'accent_color' ) as $color_key ) {
			$color = sanitize_hex_color( (string) ( $page[ $color_key ] ?? '' ) );
			$clean_page[ $color_key ] = null !== $color && '' !== $color ? $color : $defaults['page'][ $color_key ];
		}
		$font = sanitize_text_field( (string) ( $page['font_family'] ?? '' ) );
		$clean_page['font_family'] = '' !== $font ? $font : $defaults['page']['font_family'];

		$blocks = array();
		foreach ( is_array( $design['blocks'] ?? null ) ? $design['blocks'] : array() as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$clean = self::sanitize_block( $block );
			if ( null !== $clean ) {
				$blocks[] = $clean;
			}
		}

		return array(
			'page'   => $clean_page,
			'blocks' => ! empty( $blocks ) ? $blocks : $defaults['blocks'],
		);
	}

	/**
	 * Sanitize one design block.
	 *
	 * @param array<string, mixed> $block Raw block.
	 * @return array<string, mixed>|null Null when the type is unknown.
	 */
	private static function sanitize_block( array $block ): ?array {
		$type = (string) ( $block['type'] ?? '' );
		if ( ! in_array( $type, array( 'image', 'heading', 'recipient_name', 'text', 'state_text', 'signatures', 'footer' ), true ) ) {
			return null;
		}

		$clean = array(
			'id'     => sanitize_key( (string) ( $block['id'] ?? '' ) ) !== '' ? sanitize_key( (string) $block['id'] ) : 'blk_' . wp_generate_uuid4(),
			'type'   => $type,
			'states' => self::sanitize_state_list( $block['states'] ?? array() ),
		);

		if ( in_array( $type, array( 'heading', 'recipient_name', 'text', 'state_text', 'footer' ), true ) ) {
			$clean['font_size_pt'] = max( 6, min( 72, absint( $block['font_size_pt'] ?? 12 ) ) );
			$clean['align']        = in_array( $block['align'] ?? '', array( 'left', 'center', 'right' ), true ) ? $block['align'] : 'center';
		}

		switch ( $type ) {
			case 'image':
				$clean['attachment_id'] = absint( $block['attachment_id'] ?? 0 );
				$clean['width_pt']      = max( 10, min( 600, absint( $block['width_pt'] ?? 140 ) ) );
				$clean['align']         = in_array( $block['align'] ?? '', array( 'left', 'center', 'right' ), true ) ? $block['align'] : 'center';
				break;
			case 'heading':
				$clean['text']      = self::sanitize_text( (string) ( $block['text'] ?? '' ) );
				$clean['uppercase'] = rest_sanitize_boolean( $block['uppercase'] ?? false );
				break;
			case 'recipient_name':
				$clean['prefix']    = self::sanitize_text( (string) ( $block['prefix'] ?? '' ) );
				$clean['text']      = self::sanitize_text( (string) ( $block['text'] ?? '{student_name}' ) );
				$clean['uppercase'] = rest_sanitize_boolean( $block['uppercase'] ?? false );
				break;
			case 'text':
			case 'footer':
				$clean['text'] = self::sanitize_text( (string) ( $block['text'] ?? '' ) );
				break;
			case 'state_text':
				$clean['label']           = sanitize_text_field( (string) ( $block['label'] ?? '' ) );
				$clean['base_text']       = self::sanitize_text( (string) ( $block['base_text'] ?? '' ) );
				$clean['state_overrides'] = array();
				foreach ( is_array( $block['state_overrides'] ?? null ) ? $block['state_overrides'] : array() as $override ) {
					if ( ! is_array( $override ) ) {
						continue;
					}
					$states = self::sanitize_state_list( $override['states'] ?? array() );
					if ( empty( $states ) ) {
						continue;
					}
					$clean['state_overrides'][] = array(
						'id'     => sanitize_key( (string) ( $override['id'] ?? '' ) ) !== '' ? sanitize_key( (string) $override['id'] ) : 'ovr_' . wp_generate_uuid4(),
						'label'  => sanitize_text_field( (string) ( $override['label'] ?? '' ) ),
						'states' => $states,
						'text'   => self::sanitize_text( (string) ( $override['text'] ?? '' ) ),
					);
				}
				break;
			case 'signatures':
				$clean['columns'] = array();
				foreach ( array_slice( is_array( $block['columns'] ?? null ) ? $block['columns'] : array(), 0, 3 ) as $column ) {
					if ( ! is_array( $column ) ) {
						continue;
					}
					$clean['columns'][] = array(
						'image_attachment_id' => absint( $column['image_attachment_id'] ?? 0 ),
						'name'                => self::sanitize_text( (string) ( $column['name'] ?? '' ) ),
						'title'               => self::sanitize_text( (string) ( $column['title'] ?? '' ) ),
					);
				}
				break;
		}

		return $clean;
	}

	/**
	 * Normalize a list of raw state values to unique valid codes.
	 *
	 * @param mixed $states Raw list.
	 * @return string[]
	 */
	private static function sanitize_state_list( mixed $states ): array {
		if ( ! is_array( $states ) ) {
			return array();
		}
		$clean = array();
		foreach ( $states as $state ) {
			$code = self::normalize_state( (string) $state );
			if ( '' !== $code ) {
				$clean[] = $code;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * Allowlist-sanitize a visual text field (bold, italic, line breaks only).
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function sanitize_text( string $text ): string {
		return wp_kses(
			$text,
			array(
				'b'      => array(),
				'strong' => array(),
				'i'      => array(),
				'em'     => array(),
				'br'     => array(),
			)
		);
	}

	/**
	 * Read the stored design for a certificate template.
	 *
	 * @param int $template_id Template post ID (0 = built-in default).
	 * @return array<string, mixed>
	 */
	public static function design_for( int $template_id ): array {
		if ( $template_id < 1 ) {
			return self::default_design();
		}
		$stored = get_post_meta( $template_id, self::DESIGN_META, true );
		if ( is_string( $stored ) && '' !== $stored ) {
			$stored = json_decode( $stored, true );
		}
		return is_array( $stored ) && ! empty( $stored ) ? self::sanitize_design( $stored ) : self::default_design();
	}

	/**
	 * Whether a template stores a visual design.
	 *
	 * @param int $template_id Template post ID.
	 * @return bool
	 */
	public static function has_design( int $template_id ): bool {
		if ( $template_id < 1 ) {
			return false;
		}
		$stored = get_post_meta( $template_id, self::DESIGN_META, true );
		return is_array( $stored ) ? ! empty( $stored ) : ( is_string( $stored ) && '' !== trim( $stored ) );
	}

	/**
	 * Resolve the learner's confirmed compliance state.
	 *
	 * The native confirmation meta wins; PMPro billing state is the fallback
	 * for sites that populate it (Laser Aesthetics staging does not).
	 *
	 * @param int $user_id User ID.
	 * @return string Normalized code or ''.
	 */
	public static function student_state( int $user_id ): string {
		$confirmed = self::normalize_state( (string) get_user_meta( $user_id, self::STATE_META, true ) );
		if ( '' !== $confirmed ) {
			return $confirmed;
		}
		return self::normalize_state( (string) get_user_meta( $user_id, 'pmpro_bstate', true ) );
	}

	/**
	 * Build the merge-tag context for a course/user pair.
	 *
	 * @param int                  $course_id Course post ID.
	 * @param int                  $user_id   User ID.
	 * @param array<string, mixed> $overrides Frozen or simulated values that win over live data.
	 * @return array<string, string>
	 */
	public static function build_context( int $course_id, int $user_id, array $overrides = array() ): array {
		$user  = get_userdata( $user_id );
		$first = (string) ( $user->first_name ?? '' );
		$last  = (string) ( $user->last_name ?? '' );
		$name  = trim( $first . ' ' . $last );
		if ( '' === $name ) {
			$name = (string) ( $user->display_name ?? '' );
		}

		$state = self::student_state( $user_id );
		$code  = (string) ( $overrides['certificate_code'] ?? '' );

		$context = array(
			'student_name'        => $name,
			'student_email'       => (string) ( $user->user_email ?? '' ),
			'student_state'       => $state,
			'student_state_name'  => self::states()[ $state ] ?? '',
			'course_title'        => get_the_title( $course_id ),
			'course_credit_hours' => (string) get_post_meta( $course_id, self::CREDIT_META, true ),
			'completion_date'     => self::format_date( current_time( 'mysql' ) ),
			'certificate_code'    => $code,
			'verify_url'          => '' !== $code ? add_query_arg( 'certificate_code', $code, home_url( '/' ) ) : '',
			'site_name'           => get_bloginfo( 'name' ),
		);

		foreach ( $overrides as $key => $value ) {
			if ( array_key_exists( $key, $context ) && is_scalar( $value ) ) {
				$context[ $key ] = (string) $value;
			}
		}
		if ( isset( $overrides['student_state'] ) ) {
			$context['student_state']      = self::normalize_state( (string) $overrides['student_state'] );
			$context['student_state_name'] = self::states()[ $context['student_state'] ] ?? '';
		}
		if ( isset( $overrides['completion_date'] ) ) {
			$context['completion_date'] = self::format_date( (string) $overrides['completion_date'] );
		}
		if ( '' !== $context['certificate_code'] ) {
			$context['verify_url'] = add_query_arg( 'certificate_code', $context['certificate_code'], home_url( '/' ) );
		}

		return $context;
	}

	/**
	 * Compile a design + context into a self-contained CSS 2.1 HTML document.
	 *
	 * @param array<string, mixed> $design       Sanitized design.
	 * @param array<string, string> $context     Merge-tag context.
	 * @param bool                 $local_assets Use filesystem paths for attachments (Dompdf).
	 * @param bool                 $watermark    Overlay a PREVIEW watermark.
	 * @return array{html: string, matched_state: string, matched_overrides: string[]}
	 */
	public static function render_html( array $design, array $context, bool $local_assets = false, bool $watermark = false ): array {
		$design = self::sanitize_design( $design );
		$page   = $design['page'];
		$state  = self::normalize_state( (string) ( $context['student_state'] ?? '' ) );

		$landscape = 'landscape' === $page['orientation'];
		$sizes     = array(
			'letter' => array( 792, 612 ),
			'a4'     => array( 841.89, 595.28 ),
		);
		list( $long, $short ) = $sizes[ $page['size'] ];
		$width  = $landscape ? $long : $short;
		$height = $landscape ? $short : $long;

		$background = self::asset_src( absint( $page['background_attachment_id'] ), $local_assets );
		$border     = 'none' === $page['border_style'] ? 'none' : '3pt ' . $page['border_style'] . ' ' . $page['border_color'];

		$html  = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . esc_html( (string) ( $context['course_title'] ?? '' ) ) . '</title>';
		$html .= '<style>'
			. '@page { size: ' . $width . 'pt ' . $height . 'pt; margin: ' . $page['margins']['top'] . 'pt ' . $page['margins']['right'] . 'pt ' . $page['margins']['bottom'] . 'pt ' . $page['margins']['left'] . 'pt; }'
			. 'body { margin: 0; padding: 0; font-family: "' . esc_attr( $page['font_family'] ) . '", DejaVu Serif, serif; color: ' . $page['text_color'] . '; font-size: 12pt; }'
			. '.slms-cert-frame { position: relative; border: ' . $border . '; padding: 12pt 20pt; text-align: center; }'
			. '.slms-cert-block { margin: 0 0 10pt 0; }'
			. '.slms-cert-heading { font-weight: bold; color: ' . $page['accent_color'] . '; }'
			. '.slms-cert-recipient { font-weight: bold; }'
			. '.slms-cert-prefix { font-weight: normal; font-size: 11pt; margin-bottom: 4pt; }'
			. '.slms-cert-signatures { width: 100%; margin-top: 12pt; border-collapse: collapse; }'
			. '.slms-cert-signatures td { vertical-align: bottom; padding: 0 12pt; text-align: center; }'
			. '.slms-cert-signature-line { border-top: 1pt solid ' . $page['text_color'] . '; padding-top: 4pt; font-size: 10pt; }'
			. '.slms-cert-footer { color: ' . $page['text_color'] . '; }'
			. ( $watermark ? '.slms-cert-watermark { position: absolute; top: 40%; left: 0; right: 0; text-align: center; font-size: 90pt; font-weight: bold; color: #94a3b8; opacity: 0.25; }' : '' )
			. '</style></head><body>';
		// Dompdf only rasterizes SVG through <img>, never CSS background-image,
		// so the background is a full-page absolutely-positioned image behind
		// the frame (negative offsets cancel the @page margins).
		if ( '' !== $background ) {
			$html .= '<img class="slms-cert-bg" src="' . esc_url( $background ) . '" alt="" style="position: absolute; top: -' . $page['margins']['top'] . 'pt; left: -' . $page['margins']['left'] . 'pt; width: ' . $width . 'pt; height: ' . $height . 'pt;" />';
		}
		if ( $watermark ) {
			$html .= '<div class="slms-cert-watermark">PREVIEW</div>';
		}
		$html .= '<div class="slms-cert-frame">';

		$matched = array();
		foreach ( $design['blocks'] as $block ) {
			$filter = $block['states'] ?? array();
			if ( ! empty( $filter ) && ! in_array( $state, $filter, true ) ) {
				continue;
			}
			$html .= self::render_block( $block, $context, $state, $local_assets, $matched );
		}

		$html .= '</div></body></html>';

		return array(
			'html'              => $html,
			'matched_state'     => $state,
			'matched_overrides' => $matched,
		);
	}

	/**
	 * Render one block; empty state_text blocks emit no markup at all.
	 *
	 * @param array<string, mixed> $block        Sanitized block.
	 * @param array<string, string> $context     Merge-tag context.
	 * @param string               $state        Normalized learner state.
	 * @param bool                 $local_assets Use filesystem paths.
	 * @param string[]             $matched      Collected override labels (by reference).
	 * @return string
	 */
	private static function render_block( array $block, array $context, string $state, bool $local_assets, array &$matched ): string {
		$align = (string) ( $block['align'] ?? 'center' );
		$size  = absint( $block['font_size_pt'] ?? 12 );
		$style = 'text-align: ' . $align . '; font-size: ' . $size . 'pt;';

		switch ( $block['type'] ) {
			case 'image':
				$src = self::asset_src( absint( $block['attachment_id'] ?? 0 ), $local_assets );
				if ( '' === $src ) {
					return '';
				}
				return '<div class="slms-cert-block" style="text-align: ' . $align . ';"><img src="' . esc_url( $src ) . '" style="width: ' . absint( $block['width_pt'] ?? 140 ) . 'pt;" alt="" /></div>';

			case 'heading':
				$text = self::format_text( (string) ( $block['text'] ?? '' ), $context );
				if ( '' === trim( wp_strip_all_tags( $text ) ) ) {
					return '';
				}
				if ( ! empty( $block['uppercase'] ) ) {
					$style .= ' text-transform: uppercase;';
				}
				return '<div class="slms-cert-block slms-cert-heading" style="' . $style . '">' . $text . '</div>';

			case 'recipient_name':
				$name = self::format_text( (string) ( $block['text'] ?? '{student_name}' ), $context );
				if ( '' === trim( wp_strip_all_tags( $name ) ) ) {
					return '';
				}
				$prefix = self::format_text( (string) ( $block['prefix'] ?? '' ), $context );
				$html   = '<div class="slms-cert-block" style="' . $style . '">';
				if ( '' !== trim( wp_strip_all_tags( $prefix ) ) ) {
					$html .= '<div class="slms-cert-prefix">' . $prefix . '</div>';
				}
				$recipient_style = ! empty( $block['uppercase'] ) ? ' style="text-transform: uppercase;"' : '';
				return $html . '<div class="slms-cert-recipient"' . $recipient_style . '>' . $name . '</div></div>';

			case 'state_text':
				$text  = (string) ( $block['base_text'] ?? '' );
				foreach ( $block['state_overrides'] ?? array() as $override ) {
					if ( '' !== $state && in_array( $state, $override['states'] ?? array(), true ) ) {
						$text      = (string) ( $override['text'] ?? '' );
						$matched[] = ( '' !== ( $override['label'] ?? '' ) ? $override['label'] : implode( ', ', $override['states'] ) ) . ' (' . $state . ')';
						break;
					}
				}
				$formatted = self::format_text( $text, $context );
				// Base states with an empty slot get zero markup and zero gap.
				if ( '' === trim( wp_strip_all_tags( $formatted ) ) ) {
					return '';
				}
				return '<div class="slms-cert-block slms-cert-state-text" style="' . $style . '">' . $formatted . '</div>';

			case 'signatures':
				$columns = $block['columns'] ?? array();
				if ( empty( $columns ) ) {
					return '';
				}
				$html  = '<table class="slms-cert-signatures"><tr>';
				$width = (int) floor( 100 / count( $columns ) );
				foreach ( $columns as $column ) {
					$src   = self::asset_src( absint( $column['image_attachment_id'] ?? 0 ), $local_assets );
					$html .= '<td style="width: ' . $width . '%;">';
					if ( '' !== $src ) {
						$html .= '<img src="' . esc_url( $src ) . '" style="max-height: 36pt; width: auto;" alt="" /><br />';
					}
					$name  = self::format_text( (string) ( $column['name'] ?? '' ), $context );
					$title = self::format_text( (string) ( $column['title'] ?? '' ), $context );
					$html .= '<div class="slms-cert-signature-line">' . ( '' !== trim( wp_strip_all_tags( $name ) ) ? $name : '&nbsp;' ) . '</div>';
					if ( '' !== trim( wp_strip_all_tags( $title ) ) ) {
						$html .= '<div style="font-size: 9pt;">' . $title . '</div>';
					}
					$html .= '</td>';
				}
				return $html . '</tr></table>';

			case 'text':
			case 'footer':
			default:
				$text = self::format_text( (string) ( $block['text'] ?? '' ), $context );
				if ( '' === trim( wp_strip_all_tags( $text ) ) ) {
					return '';
				}
				$class = 'footer' === $block['type'] ? ' slms-cert-footer' : '';
				return '<div class="slms-cert-block' . $class . '" style="' . $style . '">' . $text . '</div>';
		}
	}

	/**
	 * Substitute merge tags and compile the visual formatting markers.
	 *
	 * Values are HTML-escaped; only the allowlisted bold/italic/br markup and
	 * `**bold**` / `*italic*` markers survive, so no raw HTML is ever trusted.
	 *
	 * @param string                $text    Sanitized visual text.
	 * @param array<string, string> $context Merge-tag context.
	 * @return string
	 */
	public static function format_text( string $text, array $context ): string {
		foreach ( self::merge_tags() as $tag => $label ) {
			$text = str_replace( $tag, esc_html( (string) ( $context[ trim( $tag, '{}' ) ] ?? '' ) ), $text );
		}
		$text = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text ) ?? $text;
		$text = preg_replace( '/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '<em>$1</em>', $text ) ?? $text;
		$text = nl2br( $text );
		return self::sanitize_text( $text );
	}

	/**
	 * Resolve an attachment to a URL or a local filesystem path for Dompdf.
	 *
	 * @param int  $attachment_id Attachment post ID.
	 * @param bool $local         Prefer the filesystem path.
	 * @return string
	 */
	private static function asset_src( int $attachment_id, bool $local ): string {
		if ( $attachment_id < 1 ) {
			return '';
		}
		if ( $local && function_exists( 'get_attached_file' ) ) {
			$path = (string) get_attached_file( $attachment_id );
			if ( '' !== $path && file_exists( $path ) ) {
				return $path;
			}
		}
		return (string) wp_get_attachment_url( $attachment_id );
	}

	/**
	 * Bundled Dompdf font families plus custom `.ttf` files in assets/fonts/.
	 *
	 * @return array<int, array{family: string, label: string, custom: bool}>
	 */
	public static function available_fonts(): array {
		$fonts = array(
			array( 'family' => 'DejaVu Sans', 'label' => 'DejaVu Sans', 'custom' => false ),
			array( 'family' => 'DejaVu Serif', 'label' => 'DejaVu Serif', 'custom' => false ),
			array( 'family' => 'DejaVu Sans Mono', 'label' => 'DejaVu Sans Mono', 'custom' => false ),
		);
		foreach ( self::custom_font_files() as $family => $files ) {
			$fonts[] = array(
				'family' => $family,
				'label'  => $family . ' (' . __( 'custom', 'simple-lms' ) . ')',
				'custom' => true,
			);
		}
		return $fonts;
	}

	/**
	 * Group custom font files by family and variant.
	 *
	 * @return array<string, array<string, string>> family => variant => path
	 */
	public static function custom_font_files(): array {
		$dir = SLMS_PLUGIN_DIR . 'assets/fonts';
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$families = array();
		foreach ( (array) glob( $dir . '/*.ttf' ) as $path ) {
			$base   = basename( $path, '.ttf' );
			$family = preg_replace( '/[-_ ]?(BoldItalic|BoldOblique|SemiBoldItalic|MediumItalic|LightItalic|Bold|Italic|Oblique|Regular|Medium|Light|SemiBold)$/i', '', $base ) ?? $base;
			$lower  = strtolower( $base );
			$weight = str_contains( $lower, 'bold' ) ? 'bold' : 'normal';
			$style  = ( str_contains( $lower, 'italic' ) || str_contains( $lower, 'oblique' ) ) ? 'italic' : 'normal';
			$families[ $family ][ $weight . '_' . $style ] = $path;
			// Guarantee a normal/normal entry so Dompdf can resolve the family.
			if ( ! isset( $families[ $family ]['normal_normal'] ) ) {
				$families[ $family ]['normal_normal'] = $path;
			}
		}
		return $families;
	}

	/**
	 * Register custom fonts with a scoped Dompdf instance.
	 *
	 * @param object $dompdf Scoped Dompdf engine.
	 * @return void
	 */
	public static function register_fonts( object $dompdf ): void {
		if ( ! method_exists( $dompdf, 'getFontMetrics' ) ) {
			return;
		}
		$metrics = $dompdf->getFontMetrics();
		foreach ( self::custom_font_files() as $family => $variants ) {
			foreach ( $variants as $variant => $path ) {
				list( $weight, $style ) = explode( '_', $variant );
				$metrics->registerFont(
					array(
						'family' => $family,
						'style'  => $style,
						'weight' => $weight,
					),
					$path
				);
			}
		}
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
}