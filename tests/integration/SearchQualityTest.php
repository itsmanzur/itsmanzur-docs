<?php
/**
 * Search quality integration tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Search\Search_Service;

/**
 * Proves visitors find articles from partial and misspelled words.
 */
final class SearchQualityTest extends \WP_UnitTestCase {
	/**
	 * Shared project ID.
	 *
	 * @var int
	 */
	private static $kb_id;

	/**
	 * Article IDs by short name.
	 *
	 * @var array<string, int>
	 */
	private static $articles = array();

	/**
	 * Create committed content, because FULLTEXT ignores open transactions.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 * @return void
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$kb_id = $factory->post->create( array( 'post_type' => 'itsdz_kb' ) );

		foreach ( array(
			'title'   => array( 'Troubleshooting guide', 'Steps to try first.' ),
			'body'    => array( 'Release notes', 'Includes a troubleshooting section and more.' ),
			'bengali' => array( 'প্লাগইন ইনস্টল করা', 'প্রথমে ফাইলটি আপলোড করুন।' ),
			'short'   => array( 'The UI and its colors', 'Change the look of the page.' ),
			'chinese' => array( '安装指南', '请先下载安装包然后上传。' ),
		) as $name => $texts ) {
			self::$articles[ $name ] = $factory->post->create(
				array(
					'post_type'    => 'itsdz_doc',
					'post_title'   => $texts[0],
					'post_content' => $texts[1],
					'meta_input'   => array( '_itsdz_kb_id' => self::$kb_id ),
				)
			);
		}
	}

	/**
	 * Remove the committed content.
	 *
	 * @return void
	 */
	public static function wpTearDownAfterClass() {
		foreach ( self::$articles as $article_id ) {
			wp_delete_post( $article_id, true );
		}
		wp_delete_post( self::$kb_id, true );
	}

	/**
	 * Search and return article names.
	 *
	 * @param string              $query   Query.
	 * @param Search_Service|null $service Service to use.
	 * @return string[]
	 */
	private function find( $query, $service = null ) {
		$service = $service ? $service : new Search_Service();
		$results = $service->search( self::$kb_id, $query );

		$this->assertSame( '', $GLOBALS['wpdb']->last_error );

		return array_map(
			static function ( $result ) {
				return array_search( $result['id'], self::$articles, true );
			},
			$results
		);
	}

	/**
	 * The start of a word is enough, and a title match comes first.
	 *
	 * @return void
	 */
	public function test_word_beginnings_match_and_titles_rank_first() {
		$this->assertSame( array( 'title', 'body' ), $this->find( 'troubl' ) );
	}

	/**
	 * Bengali words match from their beginning.
	 *
	 * @return void
	 */
	public function test_bengali_word_beginnings_match() {
		$this->assertSame( array( 'bengali' ), $this->find( 'ইনস্ট' ) );
		$this->assertSame( array( 'bengali' ), $this->find( 'প্লাগ' ) );
	}

	/**
	 * Short words and stopwords do not hide results.
	 *
	 * @return void
	 */
	public function test_short_words_and_stopwords_still_match() {
		$this->assertSame( 'short', $this->find( 'UI' )[0] );
		$this->assertSame( array( 'short' ), $this->find( 'the colors' ) );
	}

	/**
	 * Text without spaces matches anywhere.
	 *
	 * @return void
	 */
	public function test_languages_without_spaces_match() {
		$this->assertSame( array( 'chinese' ), $this->find( '上传' ) );
	}

	/**
	 * A typo finds the intended word and reports the spelling used.
	 *
	 * @return void
	 */
	public function test_typos_are_corrected() {
		$service = new Search_Service();

		$this->assertSame( array( 'title', 'body' ), $this->find( 'trubleshoting', $service ) );
		$this->assertSame( 'troubleshooting', $service->get_corrected_query() );

		// The second call is served from cache and must report the same.
		$this->find( 'trubleshoting', $service );
		$this->assertSame( 'troubleshooting', $service->get_corrected_query() );

		$this->find( 'troubleshooting', $service );
		$this->assertSame( '', $service->get_corrected_query() );
	}

	/**
	 * Titles and excerpts are plain text without HTML entities.
	 *
	 * @return void
	 */
	public function test_results_are_plain_text() {
		wp_update_post(
			array(
				'ID'           => self::$articles['title'],
				'post_title'   => "Troubleshooting & what's next",
				'post_content' => str_repeat( 'word ', 40 ),
			)
		);

		$result = ( new Search_Service() )->search( self::$kb_id, 'next' )[0];

		$this->assertSame( 'Troubleshooting & what’s next', $result['title'] );
		$this->assertStringEndsWith( 'word…', $result['excerpt'] );
	}

	/**
	 * Unrelated words find nothing, and operators are not executed.
	 *
	 * @return void
	 */
	public function test_unrelated_and_operator_queries_are_safe() {
		$this->assertSame( array(), $this->find( 'zebra' ) );
		$this->assertSame( array(), $this->find( '+-*()~"@' ) );
		$this->assertSame( array(), $this->find( '%%' ) );
		$this->assertSame( array( 'title', 'body' ), $this->find( '-troubleshooting* (' ) );
	}

	/**
	 * Saved reading time counts Bengali words.
	 *
	 * @return void
	 */
	public function test_bengali_reading_time() {
		wp_update_post(
			array(
				'ID'           => self::$articles['bengali'],
				'post_content' => str_repeat( 'বাংলা লেখা ', 500 ),
			)
		);

		$this->assertSame( 5, (int) get_post_meta( self::$articles['bengali'], '_itsdz_reading_time', true ) );
	}
}
