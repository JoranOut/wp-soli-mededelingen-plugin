<?php

namespace Soli\Mededelingen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hides mededelingen from visitors without read_soli_mededelingen on every
 * surface: queries, single page, archive and other listings, REST (including
 * revisions, autosaves and attached media), oEmbed and canonical redirects.
 */
class Visibility {

	/** Set while this class runs its own lookups, which must see everything. */
	private $unrestricted = false;

	public function init() {
		add_action( 'pre_get_posts', array( $this, 'hide_from_queries' ) );
		// Before redirect_canonical (10), so a denied URL never redirects first.
		add_action( 'template_redirect', array( $this, 'guard_front_end' ), 9 );
		add_filter( 'redirect_canonical', array( $this, 'block_canonical_redirect' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'guard_rest' ), 10, 3 );
		add_filter( 'rest_attachment_query', array( $this, 'hide_attachments' ) );
		add_filter( 'oembed_response_data', array( $this, 'hide_oembed' ), 10, 2 );
	}

	/**
	 * Secondary queries come back empty, or lose the post type when they mix
	 * types. The main query is emptied too; guard_front_end() turns that into
	 * a 403 instead of a 404.
	 */
	public function hide_from_queries( $query ) {
		if ( $this->unrestricted || Capabilities::current_user_can_read() ) {
			return;
		}

		$post_types = (array) $query->get( 'post_type' );
		if ( ! in_array( Post_Type::POST_TYPE, $post_types, true ) ) {
			return;
		}

		$remaining = array_values( array_diff( $post_types, array( Post_Type::POST_TYPE ) ) );
		if ( $query->is_main_query() || empty( $remaining ) ) {
			$query->set( 'post__in', array( 0 ) );
		} else {
			$query->set( 'post_type', $remaining );
		}
	}

	/**
	 * 403 for any front-end request that names the post type, as a string or
	 * as post_type[] (which core does not treat as a post type archive).
	 */
	public function guard_front_end() {
		if ( Capabilities::current_user_can_read() ) {
			return;
		}

		$requested = in_array( Post_Type::POST_TYPE, (array) get_query_var( 'post_type' ), true );
		if ( ! $requested && ! is_singular( Post_Type::POST_TYPE ) && ! is_post_type_archive( Post_Type::POST_TYPE ) ) {
			return;
		}

		wp_die(
			esc_html__( 'Mededelingen are only visible to members. Please log in to view them.', 'soli-mededelingen' ),
			esc_html__( 'Forbidden', 'soli-mededelingen' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * A 404 on /?p=<id> or a guessed slug would otherwise redirect to the
	 * mededeling's permalink and reveal its slug.
	 */
	public function block_canonical_redirect( $redirect_url ) {
		if ( ! $redirect_url || Capabilities::current_user_can_read() ) {
			return $redirect_url;
		}

		$this->unrestricted = true;
		$post_id            = url_to_postid( $redirect_url );
		$this->unrestricted = false;

		return Post_Type::POST_TYPE === get_post_type( $post_id ) ? false : $redirect_url;
	}

	/**
	 * Denies by handler rather than by route, so no spelling of the route
	 * (core matches routes case-insensitively) gets past.
	 *
	 * @param mixed            $response Current response, null when nothing intervened yet.
	 * @param array            $handler  Matched route handler.
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public function guard_rest( $response, $handler, $request ) {
		if ( null !== $response || Capabilities::current_user_can_read() ) {
			return $response;
		}

		$callback   = $handler['callback'] ?? null;
		$controller = is_array( $callback ) && is_object( $callback[0] ?? null ) ? $callback[0] : null;
		if ( ! $controller ) {
			return $response;
		}

		$denied = in_array( $controller, $this->rest_controllers(), true )
			|| ( $controller instanceof \WP_REST_Attachments_Controller && $this->is_mededeling_attachment( $request['id'] ) );

		if ( ! $denied ) {
			return $response;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Mededelingen are only visible to members.', 'soli-mededelingen' ),
			array( 'status' => 403 )
		);
	}

	public function hide_attachments( $args ) {
		if ( Capabilities::current_user_can_read() ) {
			return $args;
		}

		$ids = $this->mededeling_ids();
		if ( ! $ids ) {
			return $args;
		}

		// WP_Query ignores post_parent__not_in whenever post_parent__in is set.
		if ( ! empty( $args['post_parent__in'] ) ) {
			$parents                 = array_diff( array_map( 'intval', (array) $args['post_parent__in'] ), $ids );
			$args['post_parent__in'] = $parents ? array_values( $parents ) : array( -1 );
		} else {
			$args['post_parent__not_in'] = array_merge( (array) ( $args['post_parent__not_in'] ?? array() ), $ids );
		}
		return $args;
	}

	public function hide_oembed( $data, $post ) {
		if ( Post_Type::POST_TYPE === get_post_type( $post ) && ! Capabilities::current_user_can_read() ) {
			return false;
		}
		return $data;
	}

	/** The post type's own controllers plus its revisions and autosaves controllers. */
	private function rest_controllers() {
		$post_type = get_post_type_object( Post_Type::POST_TYPE );
		if ( ! $post_type ) {
			return array();
		}

		return array_filter(
			array(
				$post_type->get_rest_controller(),
				$post_type->get_revisions_rest_controller(),
				$post_type->get_autosave_rest_controller(),
			)
		);
	}

	private function is_mededeling_attachment( $id ) {
		$post = $id ? get_post( (int) $id ) : null;
		return $post && 'attachment' === $post->post_type && $post->post_parent
			&& Post_Type::POST_TYPE === get_post_type( $post->post_parent );
	}

	private function mededeling_ids() {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", Post_Type::POST_TYPE ) )
		);
	}
}
