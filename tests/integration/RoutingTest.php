<?php
/**
 * Documentation URL tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Frontend\Assets;
use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\Frontend\Rewrite_Manager;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Proves section, tag, and moved URLs resolve.
 */
final class RoutingTest extends WP_UnitTestCase {

	/**
	 * Published project.
	 *
	 * @var int
	 */
	private $kb_id = 0;

	/**
	 * Section term.
	 *
	 * @var int
	 */
	private $section_id = 0;

	/**
	 * Create one article with a section and a tag.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		update_option( KB_Post_Type::SLUG_OPTION, 'docs' );
		delete_option( Rewrite_Manager::OLD_BASES_OPTION );
		$this->set_permalink_structure( '/%postname%/' );
		$this->register_content();

		$this->kb_id      = $this->create_kb( '2026-01-01 00:00:00' );
		$this->section_id = self::factory()->term->create(
			array(
				'name'     => 'Getting started',
				'taxonomy' => 'itsdz_section',
			)
		);

		$article_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => Article_Post_Type::POST_TYPE,
			)
		);
		update_post_meta( $article_id, '_itsdz_kb_id', $this->kb_id );
		wp_set_object_terms( $article_id, array( $this->section_id ), 'itsdz_section' );
		wp_set_object_terms( $article_id, 'faq', 'itsdz_tag' );
	}

	/**
	 * Section and tag links open their archives, not a 404.
	 *
	 * @return void
	 */
	public function test_section_and_tag_urls_resolve() {
		$this->go_to( get_term_link( $this->section_id, 'itsdz_section' ) );
		$this->assertTrue( is_tax( 'itsdz_section', 'getting-started' ) );
		$this->assertFalse( is_404() );

		$this->go_to( home_url( '/docs/section/getting-started/feed/' ) );
		$this->assertTrue( is_feed() && is_tax( 'itsdz_section' ) );

		$this->go_to( get_term_link( 'faq', 'itsdz_tag' ) );
		$this->assertTrue( is_tax( 'itsdz_tag', 'faq' ) );
		$this->assertFalse( is_404() );
	}

	/**
	 * A section page belongs to the project that has articles in it.
	 *
	 * @return void
	 */
	public function test_section_uses_the_project_that_has_its_articles() {
		$this->create_kb( '2026-06-01 00:00:00' );

		$this->assertSame( $this->kb_id, Documentation::get_section_kb( $this->section_id )->ID );
	}

	/**
	 * Settings sends back the reported base, so an untouched save keeps URLs.
	 *
	 * @return void
	 */
	public function test_saving_the_reported_slug_base_keeps_urls() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		do_action( 'rest_api_init' );

		$route   = '/itsdz/v1/kb/' . $this->kb_id;
		$project = rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route ) )->get_data();
		$request = new WP_REST_Request( 'PUT', $route );
		$request->set_param( 'meta', array( '_itsdz_kb_slug_base' => $project['meta']['_itsdz_kb_slug_base'] ) );
		rest_get_server()->dispatch( $request );

		$this->assertSame( 'docs', $project['meta']['_itsdz_kb_slug_base'] );
		$this->assertSame( 'docs', KB_Post_Type::rewrite_slug() );
	}

	/**
	 * Creating another project never moves the existing documentation.
	 *
	 * @return void
	 */
	public function test_second_project_does_not_change_the_shared_base() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		do_action( 'rest_api_init' );
		update_option( KB_Post_Type::SLUG_OPTION, 'help' );

		foreach ( array( '', 'second-product' ) as $slug ) {
			$request = new WP_REST_Request( 'POST', '/itsdz/v1/kb' );
			$request->set_param( 'title', 'Second' );
			$request->set_param( 'status', 'publish' );
			$request->set_param( 'meta', array( '_itsdz_kb_slug_base' => $slug ) );
			$created = rest_get_server()->dispatch( $request )->get_data();

			$this->assertSame( 'help', KB_Post_Type::rewrite_slug() );
		}

		$this->assertSame( 'second-product', $created['slug'] );
	}

	/**
	 * Links under every earlier base lead to the current one.
	 *
	 * @return void
	 */
	public function test_old_bases_map_to_the_current_base() {
		KB_Post_Type::persist_rewrite_slug( 'help' );
		KB_Post_Type::persist_rewrite_slug( 'guides' );

		$this->assertSame( 'guides/article/setup', Rewrite_Manager::current_path( 'docs/article/setup' ) );
		$this->assertSame( 'guides/article/setup', Rewrite_Manager::current_path( 'help/article/setup/' ) );
		$this->assertSame( '', Rewrite_Manager::current_path( 'guides/article/setup' ) );
		$this->assertSame( '', Rewrite_Manager::current_path( 'blog/article/setup' ) );

		KB_Post_Type::persist_rewrite_slug( 'docs' );
		$this->assertSame( '', Rewrite_Manager::current_path( 'docs/article/setup' ) );
		$this->assertSame( 'docs/article/setup', Rewrite_Manager::current_path( 'guides/article/setup' ) );
	}

	/**
	 * Visitors get the icon font only when a section uses an icon.
	 *
	 * @return void
	 */
	public function test_dashicons_load_when_a_section_has_an_icon() {
		if ( ! is_readable( ITSDZ_PLUGIN_DIR . 'build/frontend.asset.php' ) ) {
			$this->markTestSkipped( 'Run npm run build first.' );
		}

		wp_dequeue_style( 'dashicons' );
		$this->go_to( get_permalink( $this->kb_id ) );
		( new Assets() )->enqueue();
		$this->assertFalse( wp_style_is( 'dashicons' ) );

		update_term_meta( $this->section_id, '_itsdz_section_icon', 'dashicons-book' );
		( new Assets() )->enqueue();
		$this->assertTrue( wp_style_is( 'dashicons' ) );
	}

	/**
	 * Register the content types against a fresh rewrite table.
	 *
	 * @return void
	 */
	private function register_content() {
		( new KB_Post_Type() )->register_post_type();
		( new Article_Post_Type() )->register_post_type();
		( new \ItsDZ\Doczur\Taxonomies\Section_Taxonomy() )->register_taxonomy();
		( new \ItsDZ\Doczur\Taxonomies\Tag_Taxonomy() )->register_taxonomy();
		flush_rewrite_rules( false );
	}

	/**
	 * Create a published project.
	 *
	 * @param string $date Publication date.
	 * @return int
	 */
	private function create_kb( $date ) {
		return self::factory()->post->create(
			array(
				'post_date'   => $date,
				'post_status' => 'publish',
				'post_type'   => KB_Post_Type::POST_TYPE,
			)
		);
	}
}
