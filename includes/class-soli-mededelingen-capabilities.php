<?php

namespace Soli\Mededelingen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the read capability that makes a user a member, and the editing
 * capabilities of the post type. Grants them through a version-checked
 * upgrade routine and removes them on uninstall.
 */
class Capabilities {

	const READ = 'read_soli_mededelingen';

	const VERSION_OPTION = 'soli_mededelingen_db_version';
	const ROLES_OPTION   = 'soli_mededelingen_reader_roles';

	const DEFAULT_READER_ROLES = array( 'subscriber', 'contributor', 'author', 'editor', 'administrator' );
	const EDITOR_ROLES         = array( 'editor', 'administrator' );

	const EDIT_CAPS = array(
		'edit_soli_mededelingen',
		'edit_others_soli_mededelingen',
		'edit_private_soli_mededelingen',
		'edit_published_soli_mededelingen',
		'publish_soli_mededelingen',
		'read_private_soli_mededelingen',
		'delete_soli_mededelingen',
		'delete_others_soli_mededelingen',
		'delete_private_soli_mededelingen',
		'delete_published_soli_mededelingen',
	);

	public function init() {
		add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );
	}

	/**
	 * Editors keep access even when a filter drops their role from the reader list.
	 */
	public static function current_user_can_read() {
		return current_user_can( self::READ ) || current_user_can( 'edit_soli_mededelingen' );
	}

	/**
	 * Roles that get the read capability. Narrowing the list takes the
	 * capability away from the dropped roles on the next admin page load.
	 */
	public static function reader_roles() {
		$roles = apply_filters( 'soli_mededelingen_reader_roles', self::DEFAULT_READER_ROLES );
		return array_values( array_unique( array_filter( array_map( 'strval', (array) $roles ) ) ) );
	}

	public function maybe_upgrade() {
		$installed = get_option( self::VERSION_OPTION, '0' );
		$outdated  = version_compare( $installed, SOLI_MEDEDELINGEN__PLUGIN_VERSION, '<' );

		if ( $outdated || get_option( self::ROLES_OPTION ) !== self::reader_roles() ) {
			self::sync();
		}
	}

	public static function sync() {
		$previous = (array) get_option( self::ROLES_OPTION, array() );
		$readers  = self::reader_roles();

		foreach ( array_diff( $previous, $readers ) as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				$role->remove_cap( self::READ );
			}
		}

		foreach ( $readers as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				$role->add_cap( self::READ );
			}
		}

		foreach ( self::EDITOR_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::EDIT_CAPS as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}

		update_option( self::ROLES_OPTION, $readers );
		update_option( self::VERSION_OPTION, SOLI_MEDEDELINGEN__PLUGIN_VERSION );
	}

	public static function remove_all() {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array_merge( array( self::READ ), self::EDIT_CAPS ) as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}

		delete_option( self::ROLES_OPTION );
		delete_option( self::VERSION_OPTION );
	}
}
