<?php
/**
 * Site-wide Nirdeshio settings REST endpoints.
 *
 * @package ItsDZ\Doczur\REST
 */

namespace ItsDZ\Doczur\REST;

use ItsDZ\Doczur\AI\Answers;
use ItsDZ\Doczur\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Manages settings that apply to the whole install, not a single project.
 *
 * Each setting is saved independently (the Settings screen sends one field
 * at a time), so update_settings() only writes whichever params were
 * actually present on the request rather than requiring the full set.
 */
final class Settings_Controller extends REST_Controller {
	/**
	 * Option name backing the uninstall opt-in.
	 */
	const DELETE_DATA_OPTION = 'itsdz_delete_data_on_uninstall';

	/**
	 * Option name backing the "Powered by Nirdeshio" footer credit opt-in.
	 */
	const SHOW_POWERED_BY_OPTION = 'itsdz_show_powered_by';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'delete_data_on_uninstall' => array(
							'type' => 'boolean',
						),
						'show_powered_by'          => array(
							'type' => 'boolean',
						),
						'manager_roles'            => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'ai_projects'              => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
						'ai_daily_limit'           => array(
							'maximum' => 100000,
							'minimum' => 0,
							'type'    => 'integer',
						),
						'ai_model'                 => array(
							'maxLength' => 100,
							'type'      => 'string',
						),
					),
				),
			)
		);
	}

	/**
	 * Get the current settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		$can_manage_site = current_user_can( 'manage_options' );

		return rest_ensure_response(
			array(
				'delete_data_on_uninstall' => (bool) get_option( self::DELETE_DATA_OPTION, false ),
				'show_powered_by'          => (bool) get_option( self::SHOW_POWERED_BY_OPTION, false ),
				'can_manage_site'          => $can_manage_site,
				'manager_roles'            => Capabilities::manager_roles(),
				'reader_roles'             => array_map( 'translate_user_role', wp_roles()->role_names ),
				'ai'                       => array(
					'supported'      => Answers::is_supported(),
					// Checking the provider can take a request, so only for those who can act on it.
					'ready'          => $can_manage_site && Answers::is_ready(),
					'connectors_url' => admin_url( 'options-connectors.php' ),
					'projects'       => Answers::get_projects(),
					'daily_limit'    => Answers::get_daily_limit(),
					'used_today'     => Answers::get_used_today(),
					'model'          => (string) get_option( Answers::MODEL_OPTION, '' ),
					'last_error'     => $can_manage_site ? (string) ( get_option( Answers::ERROR_OPTION, array() )['message'] ?? '' ) : '',
				),
			)
		);
	}

	/**
	 * Update the settings.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_settings( $request ) {
		$roles = $request->get_param( 'manager_roles' );

		// Editors may manage documentation, but not who else can, whether
		// everything is erased with the plugin, or what is sent to a paid service.
		$site_wide = array_filter(
			array( 'manager_roles', 'delete_data_on_uninstall', 'ai_projects', 'ai_daily_limit', 'ai_model' ),
			static function ( $name ) use ( $request ) {
				return null !== $request->get_param( $name );
			}
		);

		if ( $site_wide && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'itsdz_rest_forbidden', __( 'Only a site administrator can change this setting.', 'itsmanzur-docs' ), array( 'status' => 403 ) );
		}

		if ( null !== $roles ) {
			Capabilities::set_manager_roles( $roles );
		}

		if ( null !== $request->get_param( 'delete_data_on_uninstall' ) ) {
			update_option( self::DELETE_DATA_OPTION, (bool) $request->get_param( 'delete_data_on_uninstall' ), false );
		}

		if ( null !== $request->get_param( 'show_powered_by' ) ) {
			update_option( self::SHOW_POWERED_BY_OPTION, (bool) $request->get_param( 'show_powered_by' ), false );
		}

		if ( null !== $request->get_param( 'ai_projects' ) ) {
			update_option( Answers::PROJECTS_OPTION, array_values( array_unique( array_filter( array_map( 'absint', $request->get_param( 'ai_projects' ) ) ) ) ) );
		}

		if ( null !== $request->get_param( 'ai_daily_limit' ) ) {
			update_option( Answers::LIMIT_OPTION, absint( $request->get_param( 'ai_daily_limit' ) ), false );
		}

		if ( null !== $request->get_param( 'ai_model' ) ) {
			update_option( Answers::MODEL_OPTION, sanitize_text_field( $request->get_param( 'ai_model' ) ), false );
		}

		return $this->get_settings();
	}
}
