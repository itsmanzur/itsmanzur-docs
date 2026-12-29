<?php
/**
 * Backslash and non-Latin text round-trip tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Proves REST writes store text exactly as it was sent.
 */
final class SlashedDataTest extends WP_UnitTestCase {

	const TEXT = 'Use ItsDZ\Doczur in C:\new and \u003c "quoted".';

	/**
	 * Documentation project.
	 *
	 * @var int
	 */
	private $kb_id = 0;

	/**
	 * Sign in as a documentation manager.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		do_action( 'rest_api_init' );

		$this->kb_id = $this->send(
			'POST',
			'/itsdz/v1/kb',
			array(
				'title'   => "Bob's A\\B docs",
				'content' => self::TEXT,
				'status'  => 'publish',
			)
		)['id'];
	}

	/**
	 * Article text survives creation and a later status-only update.
	 *
	 * @return void
	 */
	public function test_article_text_survives_create_and_status_change() {
		$article = $this->send(
			'POST',
			'/itsdz/v1/articles',
			array(
				'kb_id'   => $this->kb_id,
				'title'   => 'Path C:\temp',
				'content' => self::TEXT,
			)
		);

		$this->send( 'PUT', '/itsdz/v1/articles/' . $article['id'], array( 'status' => 'publish' ) );

		$this->assertSame( self::TEXT, get_post( $article['id'] )->post_content );
		$this->assertSame( 'Path C:\temp', get_post( $article['id'] )->post_title );
	}

	/**
	 * Saving a project with the values it reported changes nothing.
	 *
	 * @return void
	 */
	public function test_project_round_trip_is_lossless() {
		$project = $this->send( 'GET', '/itsdz/v1/kb/' . $this->kb_id );

		$this->send(
			'PUT',
			'/itsdz/v1/kb/' . $this->kb_id,
			array(
				'title'   => $project['title'],
				'content' => $project['content'],
			)
		);

		$this->assertSame( self::TEXT, get_post( $this->kb_id )->post_content );
		$this->assertSame( "Bob's A\\B docs", get_post( $this->kb_id )->post_title );
	}

	/**
	 * Header labels keep Bengali text and quotes, custom CSS keeps escapes.
	 *
	 * @return void
	 */
	public function test_project_meta_keeps_labels_and_css_escapes() {
		$links = array(
			array(
				'label' => 'সাপোর্ট',
				'url'   => 'https://example.com/a',
			),
			array(
				'label' => 'The "best" help',
				'url'   => 'https://example.com/b',
			),
		);

		$this->send(
			'PUT',
			'/itsdz/v1/kb/' . $this->kb_id,
			array(
				'meta' => array(
					'_itsdz_kb_header_links' => wp_json_encode( $links ),
					'_itsdz_kb_custom_css'   => 'q::before{content:"\201C"}',
				),
			)
		);

		$this->assertSame( $links, Documentation::header_links( $this->kb_id ) );
		$this->assertSame( 'q::before{content:"\201C"}', get_post_meta( $this->kb_id, '_itsdz_kb_custom_css', true ) );
	}

	/**
	 * Imported articles, sections, and tags keep their backslashes.
	 *
	 * @return void
	 */
	public function test_import_keeps_backslashes() {
		$result = $this->send(
			'POST',
			'/itsdz/v1/import',
			array(
				'kb_id'    => $this->kb_id,
				'articles' => array(
					array(
						'title'    => 'A\B',
						'content'  => self::TEXT,
						'sections' => array( 'Ns\Section' ),
						'tags'     => array( 'Ns\Tag' ),
					),
				),
			)
		);
		$id     = $result['article_ids'][0];

		$this->assertSame( 'A\B', get_post( $id )->post_title );
		$this->assertSame( self::TEXT, get_post( $id )->post_content );
		$this->assertSame( array( 'Ns\Section' ), wp_get_object_terms( $id, 'itsdz_section', array( 'fields' => 'names' ) ) );
		$this->assertSame( array( 'Ns\Tag' ), wp_get_object_terms( $id, 'itsdz_tag', array( 'fields' => 'names' ) ) );
	}

	/**
	 * Dispatch a request and return its data.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  REST route.
	 * @param array  $params Parameters.
	 * @return array
	 */
	private function send( $method, $route, $params = array() ) {
		$request = new WP_REST_Request( $method, $route );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$response = rest_get_server()->dispatch( $request );

		$this->assertLessThan( 300, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		return $response->get_data();
	}
}
