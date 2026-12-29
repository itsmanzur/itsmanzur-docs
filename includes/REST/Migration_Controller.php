<?php
/**
 * Endpoint for migrating from other documentation plugins.
 *
 * @package ItsDZ\Doczur\REST
 */

namespace ItsDZ\Doczur\REST;

use ItsDZ\Doczur\Import\Docs_Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Reports and runs the migration in small steps.
 */
final class Migration_Controller extends REST_Controller {
	/**
	 * Articles copied per request.
	 */
	const BATCH = 25;

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/migrate',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_status' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'run' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Report what was found.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_status() {
		return rest_ensure_response( ( new Docs_Migrator() )->status() );
	}

	/**
	 * Copy the next batch.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run() {
		$migrator = new Docs_Migrator();

		if ( $migrator->status()['remaining'] && ! $migrator->run( self::BATCH ) ) {
			return new \WP_Error( 'itsdz_migration_failed', __( 'Some articles could not be copied.', 'itsmanzur-docs' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response( $migrator->status() );
	}
}
