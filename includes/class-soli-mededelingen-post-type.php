<?php

namespace Soli\Mededelingen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the soli_mededeling post type and the editor script that adds
 * the "Mededelingen" Query Loop variation.
 */
class Post_Type {

	const POST_TYPE = 'soli_mededeling';
	const REST_BASE = 'mededelingen';

	public function init() {
		add_action( 'init', array( $this, 'register_post_type' ), 0 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	public function register_post_type() {
		$labels = array(
			'name'               => __( 'Mededelingen', 'soli-mededelingen' ),
			'singular_name'      => __( 'Mededeling', 'soli-mededelingen' ),
			'add_new'            => __( 'Add Mededeling', 'soli-mededelingen' ),
			'add_new_item'       => __( 'Add New Mededeling', 'soli-mededelingen' ),
			'view_item'          => __( 'View Mededeling', 'soli-mededelingen' ),
			'edit_item'          => __( 'Edit Mededeling', 'soli-mededelingen' ),
			'insert_into_item'   => __( 'Insert into Mededeling', 'soli-mededelingen' ),
			'search_items'       => __( 'Search Mededelingen', 'soli-mededelingen' ),
			'not_found'          => __( 'No Mededelingen Found', 'soli-mededelingen' ),
		);

		$supports = array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' );

		$args = array(
			'labels'              => $labels,
			'description'         => __( 'Members-only announcements', 'soli-mededelingen' ),
			'supports'            => $supports,
			'hierarchical'        => false,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_nav_menus'   => true,
			'show_in_admin_bar'   => true,
			'menu_position'       => 5,
			'menu_icon'           => 'dashicons-megaphone',
			'can_export'          => true,
			'has_archive'         => true,
			// Evaluated per request, so members still find mededelingen in site search.
			'exclude_from_search' => ! Capabilities::current_user_can_read(),
			'publicly_queryable'  => true,
			'embeddable'          => false,
			'capability_type'     => array( 'soli_mededeling', 'soli_mededelingen' ),
			'capabilities'        => array( 'read' => Capabilities::READ ),
			'map_meta_cap'        => true,
			'rewrite'             => array( 'slug' => 'mededelingen' ),
			'show_in_rest'        => true,
			'rest_base'           => self::REST_BASE,
		);

		register_post_type( self::POST_TYPE, $args );
	}

	public function enqueue_editor_assets() {
		$asset_file = SOLI_MEDEDELINGEN__PLUGIN_DIR_PATH . 'build/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;

		wp_enqueue_script(
			'soli-mededelingen-editor',
			SOLI_MEDEDELINGEN__PLUGIN_DIR_URL . 'build/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations(
			'soli-mededelingen-editor',
			'soli-mededelingen',
			SOLI_MEDEDELINGEN__PLUGIN_DIR_PATH . 'languages'
		);
	}
}
