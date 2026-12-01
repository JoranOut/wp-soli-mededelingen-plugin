<?php
/**
 * Seeds fixture content for the e2e tests. Run via `wp eval-file`.
 * Idempotent: existing fixture posts and users are reused. Prints JSON with
 * the created ids and urls.
 */

$mededeling_title = 'Geheime mededeling voor leden';

$existing = get_posts(
	array(
		'post_type'   => 'soli_mededeling',
		'post_status' => 'publish',
		'title'       => $mededeling_title,
		'numberposts' => 1,
	)
);

if ( $existing ) {
	$mededeling_id = $existing[0]->ID;
} else {
	$mededeling_id = wp_insert_post(
		array(
			'post_type'    => 'soli_mededeling',
			'post_status'  => 'publish',
			'post_title'   => $mededeling_title,
			'post_content' => 'Alleen voor ingelogde leden bedoeld.',
		)
	);
}

$page_title = 'Mededelingen overzicht';

$existing_page = get_posts(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'title'       => $page_title,
		'numberposts' => 1,
	)
);

if ( $existing_page ) {
	$page_id = $existing_page[0]->ID;
} else {
	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $page_title,
			'post_content' => file_get_contents( __DIR__ . '/query-loop-page.html' ),
		)
	);
}

// An image attached to the mededeling, also set as its featured image.
$attachment_title = 'Geheime bijlage';

$existing_attachment = get_posts(
	array(
		'post_type'   => 'attachment',
		'post_status' => 'inherit',
		'post_parent' => $mededeling_id,
		'numberposts' => 1,
	)
);

if ( $existing_attachment ) {
	$attachment_id = $existing_attachment[0]->ID;
} else {
	$upload        = wp_upload_bits(
		'geheime-bijlage.png',
		null,
		base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' )
	);
	$attachment_id = wp_insert_attachment(
		array(
			'post_title'     => $attachment_title,
			'post_mime_type' => 'image/png',
			'post_status'    => 'inherit',
		),
		$upload['file'],
		$mededeling_id
	);
	set_post_thumbnail( $mededeling_id, $attachment_id );
}

// A role that may log in but is not a member.
if ( ! get_role( 'soli_test_outsider' ) ) {
	add_role( 'soli_test_outsider', 'Outsider', array( 'read' => true ) );
}

$users = array(
	'lid'            => 'subscriber',
	'auteur'         => 'author',
	'buitenstaander' => 'soli_test_outsider',
);

foreach ( $users as $login => $role ) {
	if ( ! get_user_by( 'login', $login ) ) {
		wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'password',
				'user_email' => $login . '@example.org',
				'role'       => $role,
			)
		);
	}
}

echo wp_json_encode(
	array(
		'mededelingId'   => $mededeling_id,
		'mededelingUrl'  => get_permalink( $mededeling_id ),
		'mededelingSlug' => get_post_field( 'post_name', $mededeling_id ),
		'pageUrl'        => get_permalink( $page_id ),
		'attachmentId'   => $attachment_id,
		'year'           => get_the_date( 'Y', $mededeling_id ),
	)
);
