<?php
/**
 * E2E only: runs a secondary mededelingen query through admin-ajax.php, where
 * is_admin() is true even for visitors who are not logged in.
 */

function soli_mededelingen_test_probe() {
	$query = new WP_Query(
		array(
			'post_type'      => 'soli_mededeling',
			'posts_per_page' => 5,
		)
	);
	wp_send_json( wp_list_pluck( $query->posts, 'post_title' ) );
}
add_action( 'wp_ajax_soli_mededelingen_probe', 'soli_mededelingen_test_probe' );
add_action( 'wp_ajax_nopriv_soli_mededelingen_probe', 'soli_mededelingen_test_probe' );
