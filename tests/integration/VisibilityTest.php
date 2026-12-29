<?php
/**
 * Public visibility boundary tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Frontend\Llms_Txt;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use ItsDZ\Doczur\Search\Indexer;
use ItsDZ\Doczur\Search\Search_Service;
use WP_Query;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Proves core surfaces respect the project status and article passwords.
 */
final class VisibilityTest extends WP_UnitTestCase {

	/**
	 * Published project.
	 *
	 * @var int
	 */
	private $public_kb = 0;

	/**
	 * Article in the published project.
	 *
	 * @var int
	 */
	private $public_article = 0;

	/**
	 * Published article in a draft project.
	 *
	 * @var int
	 */
	private $hidden_article = 0;

	/**
	 * Create one public and one hidden article.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( 0 );

		$this->public_kb      = $this->create_kb( 'publish' );
		$this->public_article = $this->create_article( $this->public_kb );
		$this->hidden_article = $this->create_article( $this->create_kb( 'draft' ) );

		do_action( 'rest_api_init' );
	}

	/**
	 * Core REST lists and returns only articles of published projects.
	 *
	 * @return void
	 */
	public function test_core_rest_hides_articles_of_draft_projects() {
		$list = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/itsdz_doc' ) );

		$this->assertSame( array( $this->public_article ), wp_list_pluck( $list->get_data(), 'id' ) );
		$this->assertSame( 200, $this->get_item_status( $this->public_article ) );
		$this->assertSame( 404, $this->get_item_status( $this->hidden_article ) );
	}

	/**
	 * Documentation managers keep access, so the block editor still works.
	 *
	 * @return void
	 */
	public function test_managers_still_reach_articles_of_draft_projects() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$list = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/itsdz_doc' ) );

		$this->assertContains( $this->hidden_article, wp_list_pluck( $list->get_data(), 'id' ) );
		$this->assertSame( 200, $this->get_item_status( $this->hidden_article ) );
	}

	/**
	 * Site search and feeds run plain queries that must not find hidden articles.
	 *
	 * @return void
	 */
	public function test_site_search_and_feed_queries_hide_articles() {
		$search = new WP_Query( array( 's' => 'zephyr' ) );
		$feed   = new WP_Query( 'post_type=itsdz_doc&feed=rss2' );

		$this->assertSame( array( $this->public_article ), wp_list_pluck( $search->posts, 'ID' ) );
		$this->assertSame( array( $this->public_article ), wp_list_pluck( $feed->posts, 'ID' ) );
	}

	/**
	 * Queries for other content are untouched.
	 *
	 * @return void
	 */
	public function test_other_post_types_are_not_filtered() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Zephyr news' ) );
		$search  = new WP_Query( array( 's' => 'zephyr' ) );

		$this->assertContains( $post_id, wp_list_pluck( $search->posts, 'ID' ) );
	}

	/**
	 * The sitemap and oEmbed do not reveal hidden articles.
	 *
	 * @return void
	 */
	public function test_sitemap_and_oembed_hide_articles() {
		$urls = wp_list_pluck( ( new \WP_Sitemaps_Posts() )->get_url_list( 1, 'itsdz_doc' ), 'loc' );

		$this->assertSame( array( get_permalink( $this->public_article ) ), $urls );
		$this->assertSame( $this->public_article, apply_filters( 'oembed_request_post_id', $this->public_article, '' ) );
		$this->assertSame( 0, apply_filters( 'oembed_request_post_id', $this->hidden_article, '' ) );
	}

	/**
	 * Password-protected text never reaches documentation search.
	 *
	 * @return void
	 */
	public function test_search_excludes_password_protected_articles() {
		$locked  = $this->create_article( $this->public_kb, 'secret' );
		$service = new Search_Service();

		$this->assertFalse( ( new Indexer() )->index_article( $locked ) );

		// A row left behind by an older release is filtered as well.
		$rows = array(
			(object) array(
				'article_id' => $locked,
				'relevance'  => 1,
			),
			(object) array(
				'article_id' => $this->public_article,
				'relevance'  => 1,
			),
		);

		$this->assertSame( array( $this->public_article ), wp_list_pluck( $service->hydrate_public_results( $rows, $this->public_kb ), 'id' ) );
	}

	/**
	 * Password-protected text never reaches the llms documents.
	 *
	 * @return void
	 */
	public function test_llms_documents_exclude_password_protected_articles() {
		$this->create_article( $this->public_kb, 'secret', 'Locked quasar text' );

		$document = ( new Llms_Txt() )->get_document( 'full' );

		$this->assertStringContainsString( 'zephyr', $document );
		$this->assertStringNotContainsString( 'quasar', $document );
	}

	/**
	 * Create a project.
	 *
	 * @param string $status Post status.
	 * @return int
	 */
	private function create_kb( $status ) {
		return self::factory()->post->create(
			array(
				'post_status' => $status,
				'post_type'   => KB_Post_Type::POST_TYPE,
			)
		);
	}

	/**
	 * Create a published article.
	 *
	 * @param int    $kb_id    Project ID.
	 * @param string $password Article password.
	 * @param string $content  Article text.
	 * @return int
	 */
	private function create_article( $kb_id, $password = '', $content = 'Configuring the zephyr widget.' ) {
		$article_id = self::factory()->post->create(
			array(
				'post_content'  => $content,
				'post_password' => $password,
				'post_status'   => 'publish',
				'post_type'     => Article_Post_Type::POST_TYPE,
			)
		);

		update_post_meta( $article_id, '_itsdz_kb_id', $kb_id );

		return $article_id;
	}

	/**
	 * Request one article over core REST.
	 *
	 * @param int $article_id Article ID.
	 * @return int HTTP status.
	 */
	private function get_item_status( $article_id ) {
		return rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/itsdz_doc/' . $article_id ) )->get_status();
	}
}
