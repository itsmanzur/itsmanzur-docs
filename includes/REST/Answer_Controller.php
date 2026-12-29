<?php
/**
 * Public AI answer REST controller.
 *
 * @package ItsDZ\Doczur\REST
 */

namespace ItsDZ\Doczur\REST;

use ItsDZ\Doczur\AI\Answers;
use ItsDZ\Doczur\Analytics\Search_Log;
use ItsDZ\Doczur\Search\Search_Service;
use ItsDZ\Doczur\Security\Rate_Limiter;

defined( 'ABSPATH' ) || exit;

/**
 * Answers questions for projects where an administrator turned this on.
 */
final class Answer_Controller extends REST_Controller {
	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/answer',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'answer' ),
				'permission_callback' => array( $this, 'allow_public' ),
				'args'                => array(
					'kb_id'    => array(
						'required' => true,
						'type'     => 'integer',
					),
					'question' => array(
						'required' => true,
						'type'     => 'string',
					),
					'version'  => array(
						'default' => 0,
						'type'    => 'integer',
					),
				),
			)
		);
	}

	/**
	 * Answer one question.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function answer( $request ) {
		$rate_limit = ( new Rate_Limiter() )->consume( 'answer', 5, MINUTE_IN_SECONDS );

		if ( is_wp_error( $rate_limit ) ) {
			return $rate_limit;
		}

		$kb_id    = absint( $request->get_param( 'kb_id' ) );
		$question = $request->get_param( 'question' );
		$result   = ( new Answers() )->answer( $kb_id, $question, absint( $request->get_param( 'version' ) ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Unanswered questions show up in the report as searches without results.
		Search_Log::record( $kb_id, Search_Service::normalize_query( $question ), count( $result['sources'] ) );

		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'private, no-store' );

		return $response;
	}
}
