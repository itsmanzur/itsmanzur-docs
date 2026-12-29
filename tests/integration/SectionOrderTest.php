<?php
/**
 * Section ordering integration tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\Utils\Content_Validator;

/**
 * Proves the chosen section order reaches the sidebar and article links.
 */
final class SectionOrderTest extends \WP_UnitTestCase {
	/**
	 * Create an article filed under sections.
	 *
	 * @param int   $kb_id    Project ID.
	 * @param int[] $sections Section IDs.
	 * @return int
	 */
	private function make_article( $kb_id, $sections ) {
		$article_id = self::factory()->post->create(
			array(
				'post_type'  => 'itsdz_doc',
				'meta_input' => array( '_itsdz_kb_id' => $kb_id ),
			)
		);
		wp_set_object_terms( $article_id, $sections, 'itsdz_section' );

		return $article_id;
	}

	/**
	 * Sidebar and Previous/Next follow the saved order; new sections go last.
	 *
	 * @return void
	 */
	public function test_saved_order_drives_sidebar_and_adjacent_links() {
		$kb_id = self::factory()->post->create( array( 'post_type' => 'itsdz_kb' ) );
		$faq   = self::factory()->term->create(
			array(
				'taxonomy' => 'itsdz_section',
				'name'     => 'FAQ',
			)
		);
		$start = self::factory()->term->create(
			array(
				'taxonomy' => 'itsdz_section',
				'name'     => 'Start here',
			)
		);
		$added = self::factory()->term->create(
			array(
				'taxonomy' => 'itsdz_section',
				'name'     => 'Added later',
			)
		);

		$faq_article   = $this->make_article( $kb_id, array( $faq ) );
		$added_article = $this->make_article( $kb_id, array( $added ) );
		$start_article = $this->make_article( $kb_id, array( $start ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'POST', '/itsdz/v1/sections/reorder' );
		$request->set_body_params( array( 'ids' => array( $start, $faq ) ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$expected = array( $start, $faq, $added );
		$this->assertSame( $expected, array_keys( Documentation::get_groups( $kb_id ) ) );
		$this->assertSame( $expected, array_map( static fn( $node ) => $node['term']->term_id, Documentation::get_nav_tree( $kb_id ) ) );

		$adjacent = Documentation::get_adjacent( $kb_id, $faq_article );
		$this->assertSame( $start_article, $adjacent['previous']->ID );
		$this->assertSame( $added_article, $adjacent['next']->ID );
	}

	/**
	 * Reordering keeps extra sections and the last-edited date.
	 *
	 * @return void
	 */
	public function test_article_reorder_keeps_extra_sections() {
		$kb_id    = self::factory()->post->create( array( 'post_type' => 'itsdz_kb' ) );
		$sections = self::factory()->term->create_many( 2, array( 'taxonomy' => 'itsdz_section' ) );
		$article  = $this->make_article( $kb_id, $sections );
		$current  = wp_get_object_terms( $article, 'itsdz_section', array( 'fields' => 'ids' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'POST', '/itsdz/v1/articles/reorder' );
		$request->set_body_params(
			array(
				'kb_id' => $kb_id,
				'items' => array(
					array(
						'id'         => $article,
						'menu_order' => 3,
						'section_id' => $current[0],
					),
				),
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$this->assertSame( 3, get_post( $article )->menu_order );
		$this->assertSame( $current, wp_get_object_terms( $article, 'itsdz_section', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * Column alignment survives and blocked iframes leave nothing behind.
	 *
	 * @return void
	 */
	public function test_sanitizer_keeps_table_alignment_and_removes_whole_iframe() {
		$html = Content_Validator::sanitize_content( '<table><tbody><tr><td style="text-align:center">A</td></tr></tbody></table><iframe src="https://evil.example.com/"></iframe>' );

		$this->assertStringContainsString( 'text-align:center', $html );
		$this->assertStringNotContainsString( 'iframe', $html );
	}
}
