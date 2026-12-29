<?php
/**
 * Section ordering endpoint.
 *
 * @package ItsDZ\Doczur\REST
 */

namespace ItsDZ\Doczur\REST;

use ItsDZ\Doczur\Taxonomies\Section_Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the order in which sections appear.
 */
final class Section_Controller extends REST_Controller {
	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/sections/reorder',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reorder' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'ids' => array(
						'required' => true,
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'maxItems' => 1000,
					),
				),
			)
		);
	}

	/**
	 * Store each section's position.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reorder( $request ) {
		$ids = array_values( array_unique( array_map( 'absint', $request->get_param( 'ids' ) ) ) );

		foreach ( $ids as $id ) {
			if ( ! get_term( $id, Section_Taxonomy::TAXONOMY ) instanceof \WP_Term ) {
				return new \WP_Error( 'itsdz_invalid_section', __( 'One or more sections are invalid.', 'itsmanzur-docs' ), array( 'status' => 400 ) );
			}
		}

		foreach ( $ids as $position => $id ) {
			update_term_meta( $id, Section_Taxonomy::ORDER_META, $position + 1 );
		}

		return rest_ensure_response( array( 'updated' => count( $ids ) ) );
	}
}
