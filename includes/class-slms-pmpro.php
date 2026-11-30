<?php
/**
 * Paid Memberships Pro integration.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Binds PMPro membership levels to courses and syncs the enrollment lifecycle.
 *
 * Loads without PMPro: every runtime path is guarded by is_active() so the
 * class is safe to initialize on sites where PMPro is absent.
 */
final class SLMS_PMPro {
	/**
	 * Reverse lookup meta on slms_course posts: level IDs granting access.
	 */
	public const COURSE_LEVEL_META = '_slms_pmpro_level_ids';

	/**
	 * Register PMPro hooks only when the plugin is active.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! self::is_active() ) {
			return;
		}

		add_action( 'pmpro_membership_level_after_other_settings', array( self::class, 'render_level_settings' ) );
		add_action( 'pmpro_save_membership_level', array( self::class, 'save_level_settings' ) );
		add_action( 'pmpro_delete_membership_level', array( self::class, 'delete_level' ) );
		add_action( 'pmpro_membership_levels_table_extra_cols_header', array( self::class, 'levels_table_header' ) );
		add_action( 'pmpro_membership_levels_table_extra_cols_body', array( self::class, 'levels_table_body' ) );
		add_action( 'pmpro_after_all_membership_level_changes', array( self::class, 'handle_level_changes' ) );
		add_filter( 'pmpro_confirmation_message', array( self::class, 'confirmation_courses' ), 10, 2 );
		add_action( 'pmpro_account_bullets_bottom', array( self::class, 'account_billing_link' ) );
	}

	/**
	 * Whether PMPro 3.x is available.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return function_exists( 'pmpro_getAllLevels' );
	}

	/**
	 * The configured level-to-course meta key.
	 *
	 * @return string
	 */
	public static function course_meta_key(): string {
		return (string) SLMS_Settings::get( 'pmpro_course_meta', '_slms_course_ids' );
	}

	/**
	 * Course IDs bound to one membership level (PMPro levelmeta table).
	 *
	 * @param int $level_id Level ID.
	 * @return int[]
	 */
	public static function level_course_ids( int $level_id ): array {
		if ( $level_id < 1 || ! function_exists( 'get_pmpro_membership_level_meta' ) ) {
			return array();
		}
		return SLMS_Relationships::normalize_ids( get_pmpro_membership_level_meta( $level_id, self::course_meta_key(), true ) );
	}

	/**
	 * Persist level-to-course bindings and refresh the reverse lookup.
	 *
	 * @param int   $level_id   Level ID.
	 * @param int[] $course_ids Course post IDs.
	 * @return bool
	 */
	public static function set_level_course_ids( int $level_id, array $course_ids ): bool {
		if ( $level_id < 1 || ! function_exists( 'update_pmpro_membership_level_meta' ) ) {
			return false;
		}

		$clean = array_values(
			array_filter(
				SLMS_Relationships::normalize_ids( $course_ids ),
				static fn( int $id ): bool => SLMS_Post_Types::COURSE === get_post_type( $id )
			)
		);
		$previous = self::level_course_ids( $level_id );
		update_pmpro_membership_level_meta( $level_id, self::course_meta_key(), $clean );
		self::sync_course_level_reverse_lookup( array_values( array_unique( array_merge( $previous, $clean ) ) ) );
		SLMS_Access::flush_cache();
		return true;
	}

	/**
	 * Level IDs bound to a course via the O(1) reverse lookup meta.
	 *
	 * @param int $course_id Course post ID.
	 * @return int[]
	 */
	public static function course_level_ids( int $course_id ): array {
		return SLMS_Relationships::normalize_ids( get_post_meta( $course_id, self::COURSE_LEVEL_META, true ) );
	}

	/**
	 * Rebuild the course-side reverse lookup from authoritative level meta.
	 *
	 * Pass specific course IDs after a level save; pass nothing for a full
	 * rebuild (level deletion, migrator imports).
	 *
	 * @param int[] $course_ids Courses to refresh. Empty refreshes everything.
	 * @return void
	 */
	public static function sync_course_level_reverse_lookup( array $course_ids = array() ): void {
		if ( ! self::is_active() ) {
			return;
		}

		$map = array();
		foreach ( self::all_levels() as $level_id => $level ) {
			foreach ( self::level_course_ids( (int) $level_id ) as $course_id ) {
				$map[ $course_id ][] = (int) $level_id;
			}
		}

		if ( empty( $course_ids ) ) {
			$existing = get_posts(
				array(
					'post_type'      => SLMS_Post_Types::COURSE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array( array( 'key' => self::COURSE_LEVEL_META, 'compare' => 'EXISTS' ) ),
				)
			);
			$course_ids = array_values( array_unique( array_merge( array_map( 'absint', $existing ), array_keys( $map ) ) ) );
		}

		foreach ( SLMS_Relationships::normalize_ids( $course_ids ) as $course_id ) {
			$level_ids = array_values( array_unique( $map[ $course_id ] ?? array() ) );
			if ( empty( $level_ids ) ) {
				delete_post_meta( $course_id, self::COURSE_LEVEL_META );
			} else {
				update_post_meta( $course_id, self::COURSE_LEVEL_META, $level_ids );
			}
		}
		SLMS_Access::flush_cache();
	}

	/**
	 * All PMPro levels keyed by ID, including hidden levels.
	 *
	 * @return array<int, object>
	 */
	public static function all_levels(): array {
		if ( ! self::is_active() ) {
			return array();
		}
		$levels = array();
		foreach ( (array) pmpro_getAllLevels( true ) as $key => $level ) {
			$level_id = self::level_id( $level );
			if ( $level_id > 0 ) {
				$levels[ $level_id ] = is_object( $level ) ? $level : (object) array( 'id' => (int) $key );
			}
		}
		return $levels;
	}

	/**
	 * Levels that grant access to a course, verified against live level meta.
	 *
	 * @param int $course_id Course post ID.
	 * @return array<int, object>
	 */
	public static function levels_for_course( int $course_id ): array {
		$levels = self::all_levels();
		$bound  = array();
		foreach ( self::course_level_ids( $course_id ) as $level_id ) {
			if ( isset( $levels[ $level_id ] ) && in_array( $course_id, self::level_course_ids( $level_id ), true ) ) {
				$bound[ $level_id ] = $levels[ $level_id ];
			}
		}
		return $bound;
	}

	/**
	 * Direct checkout URL for a course: exact level checkout when one level
	 * grants access, the Levels page when several tiers do.
	 *
	 * @param int $course_id Course post ID.
	 * @return string Empty when no level grants access or PMPro is absent.
	 */
	public static function checkout_url( int $course_id ): string {
		if ( ! self::is_active() || ! function_exists( 'pmpro_url' ) ) {
			return '';
		}
		$level_ids = array_keys( self::levels_for_course( $course_id ) );
		if ( 1 === count( $level_ids ) ) {
			return (string) pmpro_url( 'checkout', '?pmpro_level=' . $level_ids[0] );
		}
		if ( count( $level_ids ) > 1 ) {
			return (string) pmpro_url( 'levels' );
		}
		return '';
	}

	/**
	 * The configured checkout CTA label.
	 *
	 * @return string
	 */
	public static function checkout_cta_label(): string {
		$label = (string) SLMS_Settings::get( 'pmpro_default_checkout_cta_label', 'Enroll Now' );
		return '' !== $label ? $label : __( 'Enroll Now', 'simple-lms' );
	}

	/**
	 * Active level IDs held by a user (PMPro 3.x multi-level safe).
	 *
	 * PMPro's API filters only status = 'active' and relies on its daily cron
	 * to expire rows, so levels whose enddate has passed are excluded here.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function user_level_ids( int $user_id ): array {
		if ( $user_id < 1 || ! function_exists( 'pmpro_getMembershipLevelsForUser' ) ) {
			return array();
		}
		$ids = array();
		foreach ( (array) pmpro_getMembershipLevelsForUser( $user_id ) as $level ) {
			if ( self::level_is_expired( $level ) ) {
				continue;
			}
			$level_id = self::level_id( $level );
			if ( $level_id > 0 ) {
				$ids[] = $level_id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Whether a membership row's enddate has passed.
	 *
	 * PMPro returns enddate as a UNIX timestamp derived from the stored
	 * site-local wall clock, so the comparison stays in the same frame via
	 * strtotime( current_time( 'mysql' ) ). Empty/zero enddates never expire.
	 *
	 * @param mixed $level Level object, array, or scalar.
	 * @return bool
	 */
	public static function level_is_expired( mixed $level ): bool {
		if ( ! is_object( $level ) && ! is_array( $level ) ) {
			return false;
		}
		$enddate = is_object( $level ) ? ( $level->enddate ?? null ) : ( $level['enddate'] ?? null );
		if ( null === $enddate || '' === $enddate || '0000-00-00 00:00:00' === $enddate ) {
			return false;
		}
		$timestamp = is_numeric( $enddate ) ? (int) $enddate : strtotime( (string) $enddate );
		if ( ! $timestamp ) {
			return false;
		}
		return $timestamp < strtotime( current_time( 'mysql' ) );
	}

	/**
	 * Historical PMPro orders for one student, with coupon and expiration data.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function order_history( int $user_id ): array {
		$wpdb = $GLOBALS['wpdb'] ?? null;
		if ( $user_id < 1 || ! self::is_active() || ! is_object( $wpdb ) || ! isset( $wpdb->pmpro_membership_orders ) ) {
			return array();
		}
		$orders = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, code, membership_id, subtotal, total, status, timestamp, payment_transaction_id FROM {$wpdb->pmpro_membership_orders} WHERE user_id = %d AND status IN ('success','refunded') ORDER BY timestamp DESC, id DESC",
				$user_id
			),
			ARRAY_A
		);
		if ( empty( $orders ) || ! is_array( $orders ) ) {
			return array();
		}

		$levels = self::all_levels();
		$now    = strtotime( current_time( 'mysql' ) );
		$rows   = array();
		foreach ( $orders as $order ) {
			$order_id   = (int) $order['id'];
			$level_id   = (int) $order['membership_id'];
			$course_ids = self::level_course_ids( $level_id );
			$titles     = array_map( static fn( int $id ): string => get_the_title( $id ), $course_ids );
			$coupon     = '';
			if ( isset( $wpdb->pmpro_discount_codes_uses, $wpdb->pmpro_discount_codes ) ) {
				$coupon = (string) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT c.code FROM {$wpdb->pmpro_discount_codes_uses} u JOIN {$wpdb->pmpro_discount_codes} c ON c.id = u.code_id WHERE u.order_id = %d LIMIT 1",
						$order_id
					)
				);
			}
			$purchased = strtotime( (string) $order['timestamp'] );
			$expires   = $purchased ? strtotime( '+90 days', $purchased ) : false;
			$rows[]    = array(
				'order_id'     => $order_id,
				'code'         => (string) $order['code'],
				'timestamp'    => (string) $order['timestamp'],
				'level_id'     => $level_id,
				'level_name'   => (string) ( $levels[ $level_id ]->name ?? '' ),
				'course_ids'   => $course_ids,
				'course_titles' => $titles,
				'subtotal'     => (float) $order['subtotal'],
				'total'        => (float) $order['total'],
				'status'       => (string) $order['status'],
				'coupon'       => $coupon,
				'expires'      => $expires ? gmdate( 'Y-m-d H:i:s', $expires ) : '',
				'access_status' => ( $expires && $expires > $now && 'success' === $order['status'] ) ? 'active' : 'expired',
			);
		}
		return $rows;
	}

	/**
	 * Union of course IDs bound to a set of levels.
	 *
	 * @param int[] $level_ids Level IDs.
	 * @return int[]
	 */
	public static function courses_from_levels( array $level_ids ): array {
		$course_ids = array();
		foreach ( SLMS_Relationships::normalize_ids( $level_ids ) as $level_id ) {
			$course_ids = array_merge( $course_ids, self::level_course_ids( $level_id ) );
		}
		return array_values( array_unique( $course_ids ) );
	}

	/**
	 * Diff old vs. new levels after any PMPro membership change and notify
	 * SimpleLMS about granted and revoked courses.
	 *
	 * @param array<int, mixed> $old_user_levels user_id => previous levels.
	 * @return void
	 */
	public static function handle_level_changes( $old_user_levels ): void {
		if ( ! is_array( $old_user_levels ) ) {
			return;
		}

		$mirror = (bool) SLMS_Settings::get( 'pmpro_sync_native_enrollment', false );
		foreach ( $old_user_levels as $user_id => $old_levels ) {
			$user_id = absint( $user_id );
			if ( $user_id < 1 ) {
				continue;
			}

			$old_ids = array();
			foreach ( (array) $old_levels as $level ) {
				$level_id = self::level_id( $level );
				if ( $level_id > 0 ) {
					$old_ids[] = $level_id;
				}
			}
			$new_ids = self::user_level_ids( $user_id );
			$before  = self::courses_from_levels( $old_ids );
			$after   = self::courses_from_levels( $new_ids );
			$added   = array_values( array_diff( $after, $before ) );
			$removed = array_values( array_diff( $before, $after ) );
			$context = array(
				'source'    => 'pmpro',
				'level_ids' => $new_ids,
			);

			foreach ( $added as $course_id ) {
				do_action( 'simple_lms_user_enrolled', $user_id, $course_id, $context );
			}
			foreach ( $removed as $course_id ) {
				do_action( 'simple_lms_user_unenrolled', $user_id, $course_id, array( 'source' => 'pmpro' ) );
			}

			if ( $mirror ) {
				if ( ! empty( $added ) ) {
					SLMS_Access::enroll_user( $user_id, $added, $context, false );
				}
				if ( ! empty( $removed ) ) {
					SLMS_Access::unenroll_user( $user_id, $removed, array( 'source' => 'pmpro' ), false );
				}
			}
		}
		SLMS_Access::flush_cache();
	}

	/**
	 * Render the course binding checklist on the PMPro level edit screen.
	 *
	 * @param mixed $level Level object being edited (id may be empty).
	 * @return void
	 */
	public static function render_level_settings( $level ): void {
		$level_id = self::level_id( $level );
		$selected = $level_id > 0 ? self::level_course_ids( $level_id ) : array();
		$courses  = get_posts(
			array(
				'post_type'      => SLMS_Post_Types::COURSE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => array( 'title' => 'ASC' ),
			)
		);
		?>
		<div class="slms-pmpro-level-courses">
			<h3><?php esc_html_e( 'SimpleLMS Courses', 'simple-lms' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Learners with this membership level can access the selected courses.', 'simple-lms' ); ?></p>
			<?php wp_nonce_field( 'slms_pmpro_save_level', 'slms_pmpro_level_nonce' ); ?>
			<input type="hidden" name="slms_pmpro_course_ids_present" value="1" />
			<input type="search" id="slms-pmpro-course-search" placeholder="<?php esc_attr_e( 'Search courses…', 'simple-lms' ); ?>" autocomplete="off" />
			<div id="slms-pmpro-course-list" style="max-height:220px;overflow:auto;border:1px solid #dcdcde;padding:8px;margin-top:6px;">
				<?php if ( empty( $courses ) ) : ?>
					<p><?php esc_html_e( 'No published courses yet.', 'simple-lms' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $courses as $course ) : ?>
					<label class="slms-pmpro-course-option" style="display:block;margin:2px 0;">
						<input type="checkbox" name="slms_pmpro_course_ids[]" value="<?php echo absint( $course->ID ); ?>" <?php checked( in_array( $course->ID, $selected, true ) ); ?> />
						<?php echo esc_html( get_the_title( $course ) ); ?> <span style="color:#787c82;">#<?php echo absint( $course->ID ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<script>
			(function () {
				var search = document.getElementById('slms-pmpro-course-search');
				if (!search) { return; }
				search.addEventListener('input', function () {
					var query = search.value.trim().toLowerCase();
					document.querySelectorAll('#slms-pmpro-course-list .slms-pmpro-course-option').forEach(function (option) {
						option.style.display = option.textContent.toLowerCase().indexOf(query) > -1 ? '' : 'none';
					});
				});
			})();
			</script>
		</div>
		<?php
	}

	/**
	 * Save the submitted course bindings with a PMPro level.
	 *
	 * @param int $level_id Saved level ID.
	 * @return void
	 */
	public static function save_level_settings( $level_id ): void {
		$level_id = absint( $level_id );
		if ( $level_id < 1 || ! isset( $_POST['slms_pmpro_course_ids_present'] ) ) {
			return;
		}
		if ( ! isset( $_POST['slms_pmpro_level_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['slms_pmpro_level_nonce'] ) ), 'slms_pmpro_save_level' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'pmpro_membershiplevels' ) ) {
			return;
		}

		$course_ids = isset( $_POST['slms_pmpro_course_ids'] ) && is_array( $_POST['slms_pmpro_course_ids'] )
			? array_map( 'absint', wp_unslash( $_POST['slms_pmpro_course_ids'] ) )
			: array();
		self::set_level_course_ids( $level_id, $course_ids );
	}

	/**
	 * Clean the reverse lookup after a level is deleted.
	 *
	 * @param int $level_id Deleted level ID.
	 * @return void
	 */
	public static function delete_level( $level_id ): void {
		self::sync_course_level_reverse_lookup();
	}

	/**
	 * Add the linked-courses column header to the PMPro levels table.
	 *
	 * @return void
	 */
	public static function levels_table_header(): void {
		echo '<th>' . esc_html__( 'SimpleLMS Courses', 'simple-lms' ) . '</th>';
	}

	/**
	 * Render linked course count and titles for one levels-table row.
	 *
	 * @param int $level_id Level ID.
	 * @return void
	 */
	public static function levels_table_body( $level_id ): void {
		$course_ids = self::level_course_ids( absint( $level_id ) );
		if ( empty( $course_ids ) ) {
			echo '<td><span style="color:#787c82;">' . esc_html__( 'None', 'simple-lms' ) . '</span></td>';
			return;
		}
		$titles = array_map( static fn( int $id ): string => get_the_title( $id ), $course_ids );
		echo '<td>' . esc_html( (string) count( $course_ids ) ) . ' — ' . esc_html( implode( ', ', $titles ) ) . '</td>';
	}

	/**
	 * Append "Start Your Course" buttons to the PMPro confirmation message.
	 *
	 * @param string $content Confirmation HTML.
	 * @param mixed  $invoice PMPro order object.
	 * @return string
	 */
	public static function confirmation_courses( $content, $invoice = null ): string {
		if ( ! SLMS_Settings::get( 'pmpro_show_course_links_on_confirmation', true ) ) {
			return (string) $content;
		}

		$level_id = 0;
		if ( is_object( $invoice ) ) {
			$level_id = absint( $invoice->membership_level_id ?? ( $invoice->membership_level->id ?? 0 ) );
		}
		$course_ids = $level_id > 0 ? self::level_course_ids( $level_id ) : self::courses_from_levels( self::user_level_ids( get_current_user_id() ) );
		if ( empty( $course_ids ) ) {
			return (string) $content;
		}

		$buttons = '<div class="slms-pmpro-confirmation-courses"><h3>' . esc_html__( 'Your courses are ready', 'simple-lms' ) . '</h3><ul>';
		foreach ( $course_ids as $course_id ) {
			if ( SLMS_Post_Types::COURSE !== get_post_type( $course_id ) || 'publish' !== get_post_status( $course_id ) ) {
				continue;
			}
			$buttons .= '<li><a class="pmpro_btn" href="' . esc_url( (string) get_permalink( $course_id ) ) . '">' . esc_html__( 'Start Your Course', 'simple-lms' ) . ': ' . esc_html( get_the_title( $course_id ) ) . '</a></li>';
		}
		$buttons .= '</ul></div>';

		return (string) $content . $buttons;
	}

	/**
	 * Surface PMPro billing inside the PMPro account bullets.
	 *
	 * @return void
	 */
	public static function account_billing_link(): void {
		if ( 'pmpro' !== (string) SLMS_Settings::get( 'access_method', 'native' ) || ! function_exists( 'pmpro_url' ) ) {
			return;
		}
		$billing = (string) pmpro_url( 'billing' );
		if ( '' !== $billing ) {
			echo '<li><a href="' . esc_url( $billing ) . '">' . esc_html__( 'Manage billing and orders', 'simple-lms' ) . '</a></li>';
		}
	}

	/**
	 * Level groups from the PMPro groups table.
	 *
	 * @return array<int, array{id:int,name:string,allow_multiple_selections:int}>
	 */
	public static function groups(): array {
		$wpdb = $GLOBALS['wpdb'] ?? null;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->pmpro_groups ) ) {
			return array();
		}
		$groups = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, name, allow_multiple_selections FROM {$wpdb->pmpro_groups}", ARRAY_A ) as $row ) {
			$groups[ (int) $row['id'] ] = array(
				'id'                        => (int) $row['id'],
				'name'                      => (string) $row['name'],
				'allow_multiple_selections' => (int) $row['allow_multiple_selections'],
			);
		}
		return $groups;
	}

	/**
	 * The group a level belongs to, or null when ungrouped.
	 *
	 * @param int $level_id Level ID.
	 * @return array{id:int,name:string,allow_multiple_selections:int}|null
	 */
	public static function group_for_level( int $level_id ): ?array {
		$wpdb = $GLOBALS['wpdb'] ?? null;
		if ( $level_id < 1 || ! is_object( $wpdb ) || ! isset( $wpdb->pmpro_membership_levels_groups ) ) {
			return null;
		}
		// PMPro names these columns `level` and `group`; both are reserved words.
		$group_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT `group` FROM {$wpdb->pmpro_membership_levels_groups} WHERE `level` = %d LIMIT 1", $level_id ) );
		$groups   = self::groups();
		return $groups[ $group_id ] ?? null;
	}

	/**
	 * Whether any level group allows holding multiple levels at once.
	 *
	 * @return bool
	 */
	public static function multi_select_group_ready(): bool {
		foreach ( self::groups() as $group ) {
			if ( 1 === $group['allow_multiple_selections'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Structured level summary for REST and the admin Integrations card.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function levels_summary(): array {
		$summary = array();
		foreach ( self::all_levels() as $level_id => $level ) {
			$summary[] = array(
				'id'                => $level_id,
				'name'              => (string) ( $level->name ?? '' ),
				'initial_payment'   => (float) ( $level->initial_payment ?? 0 ),
				'billing_amount'    => (float) ( $level->billing_amount ?? 0 ),
				'cycle_number'      => (int) ( $level->cycle_number ?? 0 ),
				'cycle_period'      => (string) ( $level->cycle_period ?? '' ),
				'billing_limit'     => (int) ( $level->billing_limit ?? 0 ),
				'expiration_number' => (int) ( $level->expiration_number ?? 0 ),
				'expiration_period' => (string) ( $level->expiration_period ?? '' ),
				'allow_signups'     => (int) ( $level->allow_signups ?? 0 ),
				'course_ids'        => self::level_course_ids( $level_id ),
				'group'             => self::group_for_level( $level_id ),
				'edit_url'          => self::level_edit_url( $level_id ),
			);
		}
		return $summary;
	}

	/**
	 * Admin edit URL for a PMPro level.
	 *
	 * @param int $level_id Level ID.
	 * @return string
	 */
	public static function level_edit_url( int $level_id ): string {
		return admin_url( 'admin.php?page=pmpro-membershiplevels&edit_level=' . absint( $level_id ) );
	}

	/**
	 * Human-readable price summary for a level.
	 *
	 * @param object $level Level object.
	 * @return string
	 */
	public static function price_summary( object $level ): string {
		$initial = (float) ( $level->initial_payment ?? 0 );
		$billing = (float) ( $level->billing_amount ?? 0 );
		$format  = static fn( float $amount ): string => function_exists( 'pmpro_formatPrice' ) ? (string) pmpro_formatPrice( $amount ) : '$' . number_format( $amount, 2 );

		$summary = $format( $initial );
		if ( $billing > 0 && (int) ( $level->cycle_number ?? 0 ) > 0 ) {
			$summary .= sprintf( ' + %s / %d %s', $format( $billing ), (int) $level->cycle_number, strtolower( (string) ( $level->cycle_period ?? '' ) ) );
		}
		if ( (int) ( $level->expiration_number ?? 0 ) > 0 ) {
			$summary .= sprintf( ' (expires after %d %s)', (int) $level->expiration_number, strtolower( (string) ( $level->expiration_period ?? '' ) ) );
		}
		return $summary;
	}

	/**
	 * Normalize a level object or scalar to its integer ID.
	 *
	 * @param mixed $level Level object, array, or scalar ID.
	 * @return int
	 */
	private static function level_id( mixed $level ): int {
		if ( is_object( $level ) ) {
			return absint( $level->id ?? $level->ID ?? 0 );
		}
		if ( is_array( $level ) ) {
			return absint( $level['id'] ?? $level['ID'] ?? 0 );
		}
		return absint( $level );
	}
}