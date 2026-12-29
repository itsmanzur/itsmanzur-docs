<?php
/**
 * AI answer tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\AI\Answers;
use ItsDZ\Doczur\Core\Migrations\Migration_1_0_0;
use ItsDZ\Doczur\Security\KB_Access;
use ItsDZ\Doczur\Tests\Stubs\Local_AI_Provider;
use WordPress\AiClient\AiClient;

/**
 * Proves answers use only readable articles, name their sources, and stay bounded.
 */
final class AiAnswersTest extends \WP_UnitTestCase {
	/**
	 * Project ID.
	 *
	 * @var int
	 */
	private $kb_id;

	/**
	 * Article about brand colors.
	 *
	 * @var int
	 */
	private $color_id;

	/**
	 * Create a project with AI answers on, through the real AI client.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			$this->markTestSkipped( 'This WordPress version has no AI client.' );
		}

		require_once dirname( __DIR__ ) . '/stubs/ai-provider.php';

		if ( ! AiClient::defaultRegistry()->hasProvider( 'itsdz-local' ) ) {
			AiClient::defaultRegistry()->registerProvider( Local_AI_Provider::class );
		}

		Local_AI_Provider::$prompts = array();
		Local_AI_Provider::$reply   = 'Open Settings and pick a color [1].';

		$this->kb_id    = self::factory()->post->create(
			array(
				'post_type'  => 'itsdz_kb',
				'post_title' => 'Handbook',
			)
		);
		$this->color_id = $this->article( 'Change the brand color', '<p>Open Settings, then Branding.</p>' );
		$this->article( 'Install the plugin', '<p>Upload the zip file.</p>' );
		update_option( Answers::PROJECTS_OPTION, array( $this->kb_id ) );
	}

	/**
	 * Create an article in the project.
	 *
	 * @param string               $title   Title.
	 * @param string               $content Content.
	 * @param array<string, mixed> $post    Other post fields.
	 * @return int
	 */
	private function article( $title, $content, $post = array() ) {
		return self::factory()->post->create(
			$post + array(
				'post_type'    => 'itsdz_doc',
				'post_title'   => $title,
				'post_content' => $content,
				'meta_input'   => array( '_itsdz_kb_id' => $this->kb_id ),
			)
		);
	}

	/**
	 * Ask over REST.
	 *
	 * @param string $question Question.
	 * @return \WP_REST_Response
	 */
	private function ask( $question = 'How do I change my brand colors?' ) {
		$request = new \WP_REST_Request( 'POST', '/itsdz/v1/answer' );
		$request->set_param( 'kb_id', $this->kb_id );
		$request->set_param( 'question', $question );

		return rest_do_request( $request );
	}

	/**
	 * A question is answered from the best article, with a link to it.
	 *
	 * @return void
	 */
	public function test_answers_with_sources() {
		global $wpdb;

		$response = $this->ask();
		$data     = $response->get_data();

		$this->assertSame( '', $wpdb->last_error );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Open Settings and pick a color [1].', $data['answer'] );
		$this->assertCount( 1, $data['sources'] );
		$this->assertSame( get_permalink( $this->color_id ), $data['sources'][0]['url'] );
		$this->assertSame( 'private, no-store', $response->get_headers()['Cache-Control'] );
		$this->assertStringContainsString( 'Open Settings, then Branding.', Local_AI_Provider::$prompts[0] );
		$this->assertStringNotContainsString( 'Upload the zip', Local_AI_Provider::$prompts[0] );
		$this->assertStringContainsString( 'Handbook', Local_AI_Provider::$instructions );
	}

	/**
	 * Drafts, password-protected articles, and other projects are never sent.
	 *
	 * @return void
	 */
	public function test_unreadable_articles_are_never_sent() {
		$this->article( 'Brand color draft', 'secret-draft', array( 'post_status' => 'draft' ) );
		$this->article( 'Brand color locked', 'secret-locked', array( 'post_password' => 'x' ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'itsdz_doc',
				'post_title'   => 'Brand color elsewhere',
				'post_content' => 'secret-elsewhere',
				'meta_input'   => array( '_itsdz_kb_id' => self::factory()->post->create( array( 'post_type' => 'itsdz_kb' ) ) ),
			)
		);

		$this->ask();

		$this->assertCount( 1, Local_AI_Provider::$prompts );
		$this->assertStringNotContainsString( 'secret-', Local_AI_Provider::$prompts[0] );
	}

	/**
	 * A restricted project answers its audience only, cached answers included.
	 *
	 * @return void
	 */
	public function test_restricted_project() {
		update_post_meta( $this->kb_id, KB_Access::META_KEY, 'members' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 200, $this->ask()->get_status() );

		wp_set_current_user( 0 );
		$this->assertContains( $this->ask()->get_status(), array( 401, 403, 404 ) );
		$this->assertCount( 1, Local_AI_Provider::$prompts );
	}

	/**
	 * Off by default: nothing is sent unless the project was turned on.
	 *
	 * @return void
	 */
	public function test_off_by_default() {
		delete_option( Answers::PROJECTS_OPTION );

		$this->assertSame( 404, $this->ask()->get_status() );
		$this->assertSame( array(), Local_AI_Provider::$prompts );
	}

	/**
	 * The same question reuses the saved answer until an article changes.
	 *
	 * @return void
	 */
	public function test_answers_are_reused_until_content_changes() {
		$this->ask();
		$this->ask( 'how do I change my  brand colors?' );
		$this->assertCount( 1, Local_AI_Provider::$prompts );
		$this->assertSame( 1, Answers::get_used_today() );

		wp_update_post(
			array(
				'ID'           => $this->color_id,
				'post_content' => 'Now under Appearance.',
			)
		);
		$this->ask();
		$this->assertCount( 2, Local_AI_Provider::$prompts );
		$this->assertStringContainsString( 'Now under Appearance.', Local_AI_Provider::$prompts[1] );
	}

	/**
	 * The daily limit and the visitor limit both stop new requests.
	 *
	 * @return void
	 */
	public function test_limits() {
		update_option( Answers::LIMIT_OPTION, 1 );
		$this->assertSame( 200, $this->ask()->get_status() );
		$this->assertSame( 429, $this->ask( 'Which brand color is best?' )->get_status() );
		$this->assertCount( 1, Local_AI_Provider::$prompts );

		$this->ask();
		$this->ask();
		$this->ask();
		$this->assertSame( 'itsdz_rate_limited', $this->ask()->get_data()['code'] );
	}

	/**
	 * Replies without a real source are not shown, and the question is reported.
	 *
	 * @return void
	 */
	public function test_unsupported_replies_are_dropped() {
		global $wpdb;

		foreach ( array( 'NOT_FOUND', 'Trust me.', 'See [9].' ) as $index => $reply ) {
			Local_AI_Provider::$reply = $reply;
			$data                     = $this->ask( "Brand color question {$index}" )->get_data();
			$this->assertSame( '', $data['answer'] );
			$this->assertSame( array(), $data['sources'] );
		}

		// A question no article matches costs nothing.
		$this->ask( 'zebra xylophone' );
		$this->assertCount( 3, Local_AI_Provider::$prompts );
		$this->assertSame( '4', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kb_id = %d AND results_count = 0', Migration_1_0_0::table_names()['search_log'], $this->kb_id ) ) );
	}

	/**
	 * Readers get a general message; the administrator sees the reason.
	 *
	 * @return void
	 */
	public function test_provider_errors_stay_private() {
		Local_AI_Provider::$reply = new \RuntimeException( 'Key sk-123 has no credit' );
		$response                 = $this->ask();

		$this->assertSame( 503, $response->get_status() );
		$this->assertStringNotContainsString( 'sk-123', (string) wp_json_encode( $response->get_data() ) );
		$this->assertStringContainsString( 'no credit', get_option( Answers::ERROR_OPTION )['message'] );

		Local_AI_Provider::$reply = 'Works [1].';
		$this->ask();
		$this->assertFalse( get_option( Answers::ERROR_OPTION ) );
	}

	/**
	 * Combined citations are split, unknown ones removed, and code untouched.
	 *
	 * @return void
	 */
	public function test_citations() {
		$articles = array(
			array(
				'title' => 'A',
				'url'   => '/a',
			),
			array(
				'title' => 'B',
				'url'   => '/b',
			),
		);
		$result   = Answers::with_sources( "Do it [2, 1, 7]. Use `list[0]`.\n```\nrow[5]\n```", $articles );

		$this->assertSame( "Do it [2][1]. Use `list[0]`.\n```\nrow[5]\n```", $result['answer'] );
		$this->assertSame( array( 1, 2 ), wp_list_pluck( $result['sources'], 'number' ) );
	}

	/**
	 * Long articles are cut to the part that matters.
	 *
	 * @return void
	 */
	public function test_long_articles_keep_the_relevant_part() {
		$filler = str_repeat( "<p>Unrelated text about gardens and rivers.</p>\n", 400 );
		$text   = Answers::to_text( $filler . '<h2>Color</h2><ul><li>Pick a brand color</li></ul>' . $filler );
		$parts  = Answers::relevant_parts( $text, array( 'brand', 'color' ) );

		$this->assertLessThanOrEqual( Answers::MAX_ARTICLE_LENGTH + 100, mb_strlen( $parts ) );
		$this->assertStringContainsString( "## Color\n", $parts );
		$this->assertStringContainsString( '- Pick a brand color', $parts );
	}

	/**
	 * Only administrators can turn on or change a paid service.
	 *
	 * @return void
	 */
	public function test_only_administrators_change_settings() {
		get_role( 'editor' )->add_cap( 'itsdz_manage_docs' );
		$request = new \WP_REST_Request( 'PUT', '/itsdz/v1/settings' );
		$request->set_param( 'ai_projects', array( $this->kb_id, 77 ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->assertSame( array( $this->kb_id ), Answers::get_projects() );

		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'itsdz_manage_docs' );
		wp_set_current_user( $admin->ID );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( array( $this->kb_id, 77 ), $data['ai']['projects'] );
		$this->assertTrue( $data['ai']['ready'] );
		get_role( 'editor' )->remove_cap( 'itsdz_manage_docs' );
	}
}
