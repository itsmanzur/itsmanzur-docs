<?php
/**
 * View, search, and feedback report integration tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Analytics\Search_Log;
use ItsDZ\Doczur\Analytics\View_Tracker;
use ItsDZ\Doczur\Core\Migrations\Migration_1_0_0;

/**
 * Proves visitor activity is stored and reported correctly.
 */
final class ReportsTest extends \WP_UnitTestCase {
	/**
	 * Project ID.
	 *
	 * @var int
	 */
	private $kb_id;

	/**
	 * Published article ID.
	 *
	 * @var int
	 */
	private $article_id;

	/**
	 * Create a project with one article.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->kb_id      = self::factory()->post->create( array( 'post_type' => 'itsdz_kb' ) );
		$this->article_id = $this->make_article( 'Install the plugin' );
	}

	/**
	 * Create an article in the project.
	 *
	 * @param string $title  Title.
	 * @param string $status Status.
	 * @return int
	 */
	private function make_article( $title, $status = 'publish' ) {
		return self::factory()->post->create(
			array(
				'post_type'   => 'itsdz_doc',
				'post_title'  => $title,
				'post_status' => $status,
				'meta_input'  => array( '_itsdz_kb_id' => $this->kb_id ),
			)
		);
	}

	/**
	 * Send a REST request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route after the namespace.
	 * @param array<string, mixed> $params Parameters.
	 * @return \WP_REST_Response
	 */
	private function request( $method, $route, $params = array() ) {
		$request = new \WP_REST_Request( $method, '/itsdz/v1/' . $route );

		if ( 'POST' === $method ) {
			$request->set_body_params( $params );
		} else {
			$request->set_query_params( $params );
		}

		return rest_do_request( $request );
	}

	/**
	 * Fetch the report as a documentation manager.
	 *
	 * @return array<string, mixed>
	 */
	private function report() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$response = $this->request( 'GET', 'analytics/report', array( 'kb_id' => $this->kb_id ) );
		wp_set_current_user( 0 );

		$this->assertSame( 200, $response->get_status() );

		return $response->get_data();
	}

	/**
	 * Visitors' views are counted at once and only for public articles.
	 *
	 * @return void
	 */
	public function test_views_are_counted_for_public_articles_only() {
		$draft = $this->make_article( 'Secret', 'draft' );

		$this->request( 'POST', 'track/view', array( 'article_id' => $this->article_id ) );
		$this->request( 'POST', 'track/view', array( 'article_id' => $this->article_id ) );

		$this->assertSame( 2, View_Tracker::get_total( $this->article_id ) );
		$this->assertSame( 404, $this->request( 'POST', 'track/view', array( 'article_id' => $draft ) )->get_status() );
		$this->assertSame( 0, View_Tracker::get_total( $draft ) );

		$report = $this->report();
		$this->assertCount( 30, $report['daily_views'] );
		$this->assertSame( 2, end( $report['daily_views'] )['views'] );
		$this->assertSame( 'Install the plugin', $report['top_articles'][0]['title'] );
	}

	/**
	 * Crawlers are answered but not counted.
	 *
	 * @return void
	 */
	public function test_crawlers_are_not_counted() {
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1)';
		$response                   = $this->request( 'POST', 'track/view', array( 'article_id' => $this->article_id ) );
		unset( $_SERVER['HTTP_USER_AGENT'] );

		$this->assertFalse( $response->get_data()['counted'] );
		$this->assertSame( 0, View_Tracker::get_total( $this->article_id ) );
	}

	/**
	 * Searches are logged with a server-side count and no visitor data.
	 *
	 * @return void
	 */
	public function test_searches_are_reported_without_visitor_data() {
		global $wpdb;

		$this->request(
			'POST',
			'track/search',
			array(
				'kb_id'      => $this->kb_id,
				'q'          => 'Install',
				'article_id' => $this->article_id,
			)
		);
		$this->request(
			'POST',
			'track/search',
			array(
				'kb_id'      => $this->kb_id,
				'q'          => 'Refund',
				'article_id' => $this->article_id,
			)
		);

		$searches = $this->report()['searches'];

		$this->assertSame( 2, $searches['total'] );
		$this->assertSame( 1, $searches['empty_total'] );
		$this->assertSame( array( 'refund' ), wp_list_pluck( $searches['no_results'], 'query' ) );
		$this->assertSame(
			array(
				'refund'  => 0,
				'install' => 1,
			),
			wp_list_pluck( $searches['popular'], 'clicks', 'query' )
		);

		$hashes = $wpdb->get_col( $wpdb->prepare( 'SELECT ip_hash FROM %i WHERE kb_id = %d', Migration_1_0_0::table_names()['search_log'], $this->kb_id ) );
		$this->assertSame( array(), array_filter( $hashes ) );
	}

	/**
	 * Old searches are removed while setup events stay.
	 *
	 * @return void
	 */
	public function test_old_searches_are_pruned() {
		global $wpdb;

		$table = Migration_1_0_0::table_names()['search_log'];
		Search_Log::record( $this->kb_id, 'old', 1 );
		Search_Log::record( 0, 'onboarding', 0 );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_at = %s', $table, '2020-01-01 00:00:00' ) );
		Search_Log::record( $this->kb_id, 'new', 1 );

		( new Search_Log() )->prune();

		$this->assertSame( array( 'new', 'onboarding' ), $wpdb->get_col( $wpdb->prepare( 'SELECT query FROM %i ORDER BY query', $table ) ) );
	}

	/**
	 * A visitor can explain a vote once, and only their own.
	 *
	 * @return void
	 */
	public function test_feedback_comment_needs_the_vote_token() {
		$vote = $this->request(
			'POST',
			'feedback',
			array(
				'article_id' => $this->article_id,
				'helpful'    => false,
			)
		)->get_data();

		$forged = $this->request(
			'POST',
			'feedback/comment',
			array(
				'id'      => $vote['id'],
				'token'   => 'x',
				'comment' => 'spam',
			)
		);
		$this->assertSame( 400, $forged->get_status() );

		$real = array(
			'id'      => $vote['id'],
			'token'   => $vote['token'],
			'comment' => "It's <b>unclear</b>",
		);
		$this->assertSame( 200, $this->request( 'POST', 'feedback/comment', $real )->get_status() );
		$this->assertSame( 409, $this->request( 'POST', 'feedback/comment', $real )->get_status() );

		$feedback = $this->report()['feedback'];
		$this->assertSame( 1, $feedback['not_helpful'] );
		$this->assertSame( "It's unclear", $feedback['comments'][0]['comment'] );
		$this->assertSame( $this->article_id, $feedback['articles'][0]['id'] );
	}

	/**
	 * Visitors cannot read reports or delete feedback.
	 *
	 * @return void
	 */
	public function test_reports_are_private() {
		$this->assertSame( 401, $this->request( 'GET', 'analytics/report', array( 'kb_id' => $this->kb_id ) )->get_status() );
		$this->assertSame( 401, $this->request( 'DELETE', 'analytics/feedback/1' )->get_status() );
	}

	/**
	 * Proxied visitors can be told apart through a filter.
	 *
	 * @return void
	 */
	public function test_client_ip_is_filterable() {
		$limiter = new \ItsDZ\Doczur\Security\Rate_Limiter();
		$before  = $limiter->get_ip_hash();

		add_filter(
			'itsdz_client_ip',
			static function () {
				return '203.0.113.9';
			}
		);

		$this->assertNotSame( $before, $limiter->get_ip_hash() );
	}
}
