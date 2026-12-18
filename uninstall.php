<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'rdmr_settings' );
$rdmr_ids = get_posts(
	array(
		'post_type'      => 'rdmr_request',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $rdmr_ids as $rdmr_id ) {
	wp_delete_post( $rdmr_id, true );
}
