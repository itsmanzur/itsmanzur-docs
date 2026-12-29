<?php
/**
 * Analytics REST controller.
 *
 *   GET    /itsdz/v1/analytics/views?article_id=N    — total views for one article
 *   GET    /itsdz/v1/analytics/views?kb_id=N         — view totals for all articles in a KB
 *   GET    /itsdz/v1/analytics/report?kb_id=N&days=N — views, feedback, and searches
 *   DELETE /itsdz/v1/analytics/feedback/N            — remove one feedback entry
 *
 * @package ItsDZ\Doczur\REST
 */

namespace ItsDZ\Doczur\REST;

use ItsDZ\Doczur\Analytics\Report;
use ItsDZ\Doczur\Analytics\View_Tracker;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Provides read-only view count data to authenticated admin consumers.
 */
final class Analytics_Controller extends REST_Controller {

	/**
	 * REST resource base.
	 *
	 * @var string
	 */
	protected $rest_base = 'analytics';

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// GET /itsdz/v1/analytics/views.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/views',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_views' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->get_views_args(),
				),
				'schema' => array( $this, 'get_views_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/report',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_report' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'kb_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
					'days'  => array(
						'default' => 30,
						'maximum' => 365,
						'minimum' => 1,
						'type'    => 'integer',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/feedback/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_feedback' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Return the project report.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_report( $request ) {
		$kb = $this->get_post( $request->get_param( 'kb_id' ), KB_Post_Type::POST_TYPE );

		return is_wp_error( $kb ) ? $kb : rest_ensure_response( Report::build( $kb->ID, $request->get_param( 'days' ) ) );
	}

	/**
	 * Delete one feedback entry, for example spam.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_feedback( $request ) {
		if ( ! Report::delete_feedback( $request['id'] ) ) {
			return new \WP_Error( 'itsdz_rest_not_found', __( 'The requested documentation item was not found.', 'itsmanzur-docs' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'deleted' => true ) );
	}

	// -------------------------------------------------------------------------
	// Endpoint: GET /analytics/views
	// -------------------------------------------------------------------------

	/**
	 * Return view count data for an article or a whole KB.
	 *
	 * Exactly one of `article_id` or `kb_id` must be supplied.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_views( \WP_REST_Request $request ) {
		$article_id = absint( $request->get_param( 'article_id' ) );
		$kb_id      = absint( $request->get_param( 'kb_id' ) );

		if ( ! $article_id && ! $kb_id ) {
			return new \WP_Error(
				'itsdz_analytics_missing_param',
				__( 'Provide either article_id or kb_id.', 'itsmanzur-docs' ),
				array( 'status' => 400 )
			);
		}

		// Single-article view count.
		if ( $article_id ) {
			$article = $this->get_post( $article_id, Article_Post_Type::POST_TYPE );

			if ( is_wp_error( $article ) ) {
				return $article;
			}

			$total = View_Tracker::get_total( $article_id );

			return rest_ensure_response(
				array(
					'article_id' => $article_id,
					'total'      => $total,
				)
			);
		}

		// KB-wide view totals.
		$kb = $this->get_post( $kb_id, KB_Post_Type::POST_TYPE );

		if ( is_wp_error( $kb ) ) {
			return $kb;
		}

		$totals = View_Tracker::get_kb_totals( $kb_id );

		return rest_ensure_response(
			array(
				'kb_id'    => $kb_id,
				'articles' => $totals,
			)
		);
	}

	// -------------------------------------------------------------------------
	// Args & Schema
	// -------------------------------------------------------------------------

	/**
	 * Declare accepted query parameters.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_views_args() {
		return array(
			'article_id' => array(
				'description'       => __( 'Article post ID to fetch views for.', 'itsmanzur-docs' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'kb_id'      => array(
				'description'       => __( 'Knowledge base ID to fetch aggregated views for.', 'itsmanzur-docs' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * JSON Schema for the view count response.
	 *
	 * @return array<string, mixed>
	 */
	public function get_views_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'itsdz-analytics-views',
			'type'       => 'object',
			'properties' => array(
				'article_id' => array(
					'description' => __( 'Article post ID (single-article response only).', 'itsmanzur-docs' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'total'      => array(
					'description' => __( 'Total recorded views for the article.', 'itsmanzur-docs' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'kb_id'      => array(
					'description' => __( 'Knowledge base ID (KB response only).', 'itsmanzur-docs' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'articles'   => array(
					'description'          => __( 'Map of article_id to total view count.', 'itsmanzur-docs' ),
					'type'                 => 'object',
					'context'              => array( 'view' ),
					'additionalProperties' => array( 'type' => 'integer' ),
					'readonly'             => true,
				),
			),
		);
	}
}
