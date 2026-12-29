<?php
/**
 * Public view and search tracking endpoints.
 *
 * @package ItsDZ\Doczur\REST
 */

namespace ItsDZ\Doczur\REST;

use ItsDZ\Doczur\Analytics\Search_Log;
use ItsDZ\Doczur\Analytics\View_Tracker;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\Search\Search_Service;
use ItsDZ\Doczur\Security\Rate_Limiter;
use ItsDZ\Doczur\Utils\Content_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Receives small background reports from documentation pages.
 *
 * Nothing that identifies a visitor is stored.
 */
final class Tracking_Controller extends REST_Controller {
	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/track/view',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'track_view' ),
				'permission_callback' => array( $this, 'allow_public' ),
				'args'                => array(
					'article_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/track/search',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'track_search' ),
				'permission_callback' => array( $this, 'allow_public' ),
				'args'                => array(
					'kb_id'      => array(
						'required' => true,
						'type'     => 'integer',
					),
					'q'          => array(
						'required' => true,
						'type'     => 'string',
					),
					'version'    => array(
						'default' => 0,
						'type'    => 'integer',
					),
					'article_id' => array(
						'default' => 0,
						'type'    => 'integer',
					),
				),
			)
		);
	}

	/**
	 * Count one article view.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function track_view( $request ) {
		$rate_limit = ( new Rate_Limiter() )->consume( 'view', 60, MINUTE_IN_SECONDS );

		if ( is_wp_error( $rate_limit ) ) {
			return $rate_limit;
		}

		$article_id = absint( $request->get_param( 'article_id' ) );
		$article    = get_post( $article_id );
		$kb_id      = absint( get_post_meta( $article_id, '_itsdz_kb_id', true ) );

		if ( ! $article || Article_Post_Type::POST_TYPE !== $article->post_type || 'publish' !== $article->post_status || is_wp_error( Content_Validator::get_kb( $kb_id, true ) ) ) {
			return new \WP_Error( 'itsdz_article_not_found', __( 'The article is not publicly available.', 'itsmanzur-docs' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'counted' => ! $this->is_bot() && View_Tracker::record( $article_id, $kb_id ) ) );
	}

	/**
	 * Store one finished search.
	 *
	 * The result count is recalculated here rather than trusted from the page.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function track_search( $request ) {
		$rate_limit = ( new Rate_Limiter() )->consume( 'search-log', 20, MINUTE_IN_SECONDS );

		if ( is_wp_error( $rate_limit ) ) {
			return $rate_limit;
		}

		$kb_id   = absint( $request->get_param( 'kb_id' ) );
		$query   = Search_Service::normalize_query( $request->get_param( 'q' ) );
		$results = ( new Search_Service() )->search( $kb_id, $query, 20, $request->get_param( 'version' ) );

		if ( is_wp_error( $results ) ) {
			return $results;
		}

		$clicked = absint( $request->get_param( 'article_id' ) );
		$clicked = in_array( $clicked, wp_list_pluck( $results, 'id' ), true ) ? $clicked : 0;

		return rest_ensure_response( array( 'logged' => ! $this->is_bot() && Search_Log::record( $kb_id, $query, count( $results ), $clicked ) ) );
	}

	/**
	 * Whether the request identifies itself as a crawler.
	 *
	 * @return bool
	 */
	private function is_bot() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return (bool) preg_match( '/bot|crawl|spider|slurp|preview|lighthouse/i', $agent );
	}
}
