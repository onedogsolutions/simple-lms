$audit = array();

$audit['simple_lms_settings'] = get_option( 'simple_lms_settings', null );
$audit['simple_lms_version']  = defined( 'SIMPLE_LMS_VERSION' ) ? SIMPLE_LMS_VERSION : null;

foreach ( array( 322, 465 ) as $page_id ) {
	$page = get_post( $page_id );
	$audit['pages'][ $page_id ] = $page ? array( 'title' => $page->post_title, 'type' => $page->post_type, 'status' => $page->post_status ) : null;
}

$audit['gravity_forms_active'] = class_exists( 'GFAPI' );
if ( class_exists( 'GFAPI' ) ) {
	$form = GFAPI::get_form( 5 );
	if ( is_array( $form ) ) {
		$audit['form_5'] = array( 'title' => $form['title'] ?? '', 'is_active' => $form['is_active'] ?? null );
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			if ( 18 === (int) ( $field->id ?? 0 ) ) {
				$choices = (array) ( $field->choices ?? array() );
				$audit['form_5_field_18'] = array(
					'label'         => $field->label ?? '',
					'type'          => $field->type ?? '',
					'choices_count' => count( $choices ),
					'first_choices' => array_slice( array_map( static fn( $c ) => is_array( $c ) ? ( $c['value'] ?? '' ) : '', $choices ), 0, 3 ),
				);
			}
		}
		$pdf_configs = array();
		foreach ( (array) ( $form['gfpdf_form_settings'] ?? array() ) as $config ) {
			$pdf_configs[] = array(
				'id'          => $config['id'] ?? '',
				'name'        => $config['name'] ?? '',
				'template'    => $config['template'] ?? '',
				'active'      => $config['active'] ?? false,
				'conditional' => $config['conditional'] ?? false,
			);
		}
		$audit['form_5_pdf_configs'] = $pdf_configs;
	} else {
		$audit['form_5'] = null;
	}
}

$audit['gravity_pdf_active'] = defined( 'GFPDF_VERSION' );
if ( class_exists( 'GPDFAPI' ) && method_exists( 'GPDFAPI', 'get_templates' ) ) {
	$templates = GPDFAPI::get_templates();
	$audit['pdf_templates'] = is_array( $templates ) ? array_keys( $templates ) : null;
}
foreach ( array( 324, 334 ) as $template_post_id ) {
	$post = get_post( $template_post_id );
	$audit['template_posts'][ $template_post_id ] = $post ? array( 'title' => $post->post_title, 'type' => $post->post_type, 'status' => $post->post_status, 'slug' => $post->post_name ) : null;
}

$audit['presto_player_version'] = defined( 'PRESTO_PLAYER_VERSION' ) ? PRESTO_PLAYER_VERSION : null;
$audit['pp_video_block_exists'] = post_type_exists( 'pp_video_block' );
if ( post_type_exists( 'pp_video_block' ) ) {
	$counts = wp_count_posts( 'pp_video_block' );
	$audit['pp_video_counts'] = $counts ? (array) $counts : null;
	$videos = get_posts( array( 'post_type' => 'pp_video_block', 'post_status' => 'any', 'posts_per_page' => 5, 'orderby' => 'ID', 'order' => 'DESC' ) );
	$audit['pp_video_samples'] = array_map( static fn( $p ) => array( 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status ), $videos );
}

$lessons    = get_posts( array( 'post_type' => 'slms_lesson', 'post_status' => 'any', 'posts_per_page' => 40, 'orderby' => 'ID', 'order' => 'ASC' ) );
$with_meta  = 0;
$with_embed = 0;
$samples    = array();
foreach ( $lessons as $lesson ) {
	$meta_id = (int) get_post_meta( $lesson->ID, '_lms_presto_video_id', true );
	$content = (string) $lesson->post_content;
	$inline  = (bool) preg_match( '/\[presto_player\b[^\]]*\bid\s*=\s*["\']?(\d+)/i', $content, $m );
	$block   = str_contains( $content, 'wp:presto-player' );
	if ( $meta_id > 0 ) { ++$with_meta; }
	if ( $inline || $block ) { ++$with_embed; }
	if ( count( $samples ) < 3 ) {
		$samples[] = array(
			'id'            => $lesson->ID,
			'title'         => $lesson->post_title,
			'meta_video_id' => $meta_id,
			'inline_id'     => $inline ? (int) $m[1] : 0,
			'has_block'     => $block,
			'content_head'  => substr( $content, 0, 160 ),
		);
	}
}
$audit['lessons'] = array( 'total' => count( $lessons ), 'with_meta' => $with_meta, 'with_embed' => $with_embed, 'samples' => $samples );

global $wpdb;
$audit['enrolled_users_count']  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = '_slms_enrolled_courses' AND meta_value <> '' AND meta_value <> 'a:0:{}'" );
$audit['woocommerce_active']    = class_exists( 'WooCommerce' );
$audit['pmpro_active']          = function_exists( 'pmpro_getMembershipLevelsForUser' );
$audit['woo_product_map_count'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_slms_course_id'" );
$audit['pmpro_level_map_count'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_slms_course_ids'" );

return $audit;