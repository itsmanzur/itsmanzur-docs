<?php
/**
 * Visibility boundary for documentation projects and articles.
 *
 * WordPress only looks at an article's own status, so a published article
 * inside a draft project would otherwise be readable through core surfaces the
 * plugin does not render itself: the core REST API, site search, feeds,
 * sitemaps, and oEmbed.
 *
 * @package ItsDZ\Doczur\Security
 */

namespace ItsDZ\Doczur\Security;

use ItsDZ\Doczur\Core\Service;
use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Hides content the visitor may not read from every core surface.
 *
 * Articles need a published project, and restricted projects are only shown to
 * their audience. Documentation managers always see everything.
 */
final class Article_Visibility implements Service {
	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'posts_where', array( $this, 'filter_query' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'guard_rest_item' ), 10, 3 );
		add_filter( 'oembed_request_post_id', array( $this, 'guard_oembed' ) );
	}

	/**
	 * Whether the current visitor may see this article or project.
	 *
	 * @param int $post_id Article or project ID.
	 * @return bool
	 */
	public static function can_view( $post_id ) {
		if ( self::is_manager() ) {
			return true;
		}

		return null !== ( KB_Post_Type::POST_TYPE === get_post_type( $post_id ) ? Documentation::get_kb( $post_id ) : Documentation::get_article_kb( $post_id ) );
	}

	/**
	 * Exclude unpublished and restricted projects and their articles from queries.
	 *
	 * Runs on the finished WHERE clause, so it covers every WP_Query that can
	 * return articles, whether by explicit type, `any`, or a taxonomy archive.
	 *
	 * @param string         $where SQL WHERE clause.
	 * @param \WP_Query|null $query Query being built.
	 * @return string
	 */
	public function filter_query( $where, $query = null ) {
		global $wpdb;

		$has_articles = str_contains( $where, Article_Post_Type::POST_TYPE );

		if ( ( ! $has_articles && ! str_contains( $where, KB_Post_Type::POST_TYPE ) ) || self::is_manager() ) {
			return $where;
		}

		// A page opened directly is handled by Template_Loader, which can offer
		// the login form instead of a plain 404.
		$hidden = $query instanceof \WP_Query && $query->is_main_query() && $query->is_singular() ? array() : KB_Access::hidden_ids();
		$hidden = implode( ',', array_map( 'absint', $hidden ) );

		if ( $hidden ) {
			$where .= " AND {$wpdb->posts}.ID NOT IN ({$hidden})";
		}

		if ( ! $has_articles ) {
			return $where;
		}

		$hidden = $hidden ? " AND itsdz_kb.ID NOT IN ({$hidden})" : '';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A list of integers.
		$where .= $wpdb->prepare(
			" AND ( %i.post_type <> %s OR EXISTS (
				SELECT 1 FROM %i AS itsdz_pm
				INNER JOIN %i AS itsdz_kb ON itsdz_kb.ID = CAST( itsdz_pm.meta_value AS UNSIGNED )
				WHERE itsdz_pm.post_id = %i.ID
					AND itsdz_pm.meta_key = %s
					AND itsdz_kb.post_type = %s
					AND itsdz_kb.post_status = %s{$hidden}
			) )",
			$wpdb->posts,
			Article_Post_Type::POST_TYPE,
			$wpdb->postmeta,
			$wpdb->posts,
			$wpdb->posts,
			'_itsdz_kb_id',
			KB_Post_Type::POST_TYPE,
			'publish'
		);
		// phpcs:enable

		return $where;
	}

	/**
	 * Answer 404 when a hidden article or project is requested by ID over core REST.
	 *
	 * @param mixed            $response Result to send, or null to continue.
	 * @param array            $handler  Matched route handler.
	 * @param \WP_REST_Request $request  Request object.
	 * @return mixed
	 */
	public function guard_rest_item( $response, $handler, $request ) {
		unset( $handler );

		if ( is_wp_error( $response ) || ! preg_match( '#^/wp/v2/(?:' . Article_Post_Type::POST_TYPE . '|' . KB_Post_Type::POST_TYPE . ')/(\d+)#', $request->get_route(), $matches ) ) {
			return $response;
		}

		if ( self::can_view( (int) $matches[1] ) ) {
			return $response;
		}

		return new \WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'itsmanzur-docs' ), array( 'status' => 404 ) );
	}

	/**
	 * Refuse oEmbed data for hidden articles and projects.
	 *
	 * @param int $post_id Resolved post ID.
	 * @return int
	 */
	public function guard_oembed( $post_id ) {
		return in_array( get_post_type( $post_id ), array( Article_Post_Type::POST_TYPE, KB_Post_Type::POST_TYPE ), true ) && ! self::can_view( $post_id ) ? 0 : $post_id;
	}

	/**
	 * Whether the request runs with documentation management rights.
	 *
	 * WP-CLI has no visitor, and hiding rows there would break exports.
	 *
	 * @return bool
	 */
	private static function is_manager() {
		return ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( Capabilities::MANAGE_DOCS );
	}
}
