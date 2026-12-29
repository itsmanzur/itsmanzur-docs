<?php
/**
 * Version switcher, structured data, and third-party integration tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\Frontend\Template_Loader;
use ItsDZ\Doczur\Frontend\Version_Switcher;
use ItsDZ\Doczur\Integrations\Elementor;
use ItsDZ\Doczur\Search\Search_Service;

/**
 * Proves readers stay in one version and integrations receive correct data.
 */
final class VersionsAndIntegrationsTest extends \WP_UnitTestCase {
	/**
	 * Project ID.
	 *
	 * @var int
	 */
	private $kb_id;

	/**
	 * Version term IDs by name.
	 *
	 * @var array<string, int>
	 */
	private $versions = array();

	/**
	 * Create a project with two versions.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->kb_id = self::factory()->post->create(
			array(
				'post_type'  => 'itsdz_kb',
				'post_title' => 'Guide & more',
			)
		);

		foreach ( array( 'v9', 'v10' ) as $name ) {
			$this->versions[ $name ] = self::factory()->term->create(
				array(
					'taxonomy' => 'itsdz_version',
					'name'     => $name,
				)
			);
		}
	}

	/**
	 * Forget the detected version.
	 *
	 * @return void
	 */
	public function tear_down() {
		Documentation::use_version( 0 );
		parent::tear_down();
	}

	/**
	 * Create an article.
	 *
	 * @param string $title   Title.
	 * @param string $version Version name, or an empty string.
	 * @return int
	 */
	private function make_article( $title, $version = '' ) {
		$article_id = self::factory()->post->create(
			array(
				'post_type'  => 'itsdz_doc',
				'post_title' => $title,
				'meta_input' => array( '_itsdz_kb_id' => $this->kb_id ),
			)
		);

		if ( $version ) {
			wp_set_object_terms( $article_id, array( $this->versions[ $version ] ), 'itsdz_version' );
		}

		return $article_id;
	}

	/**
	 * Open a page and detect its version.
	 *
	 * @param string $url Address.
	 * @return string[] Titles in the navigation.
	 */
	private function open( $url ) {
		$this->go_to( $url );
		( new Version_Switcher() )->detect();

		return wp_list_pluck( Documentation::get_articles( $this->kb_id ), 'post_title' );
	}

	/**
	 * Readers see one version plus shared articles, newest first by default.
	 *
	 * @return void
	 */
	public function test_one_version_is_shown_at_a_time() {
		$old = $this->make_article( 'Install', 'v9' );
		$new = $this->make_article( 'Install', 'v10' );
		$this->make_article( 'Legacy', 'v9' );
		$shared = $this->make_article( 'License' );
		$kb     = get_post( $this->kb_id );
		$url    = get_permalink( $kb );

		$this->assertSame( array( 'Install', 'License' ), $this->open( $url ) );
		$this->assertSame( array( 'v10', 'v9' ), wp_list_pluck( Version_Switcher::menu( $kb ), 'name' ) );
		$this->assertNull( Version_Switcher::other_default() );

		$old_url = add_query_arg( 'itsdz_v', 'v9', $url );
		$this->assertSame( $old_url, Version_Switcher::menu( $kb )[1]['url'] );
		$this->assertSame( array( 'Install', 'Legacy', 'License' ), $this->open( $old_url ) );
		$this->assertSame( 'v10', Version_Switcher::other_default()->name );

		// An article decides its own version and links to its counterpart.
		$this->open( get_permalink( $old ) );
		$this->assertSame( $this->versions['v9'], Version_Switcher::current_id() );
		$this->assertSame( get_permalink( $new ), Version_Switcher::menu( $kb )[0]['url'] );
		$this->assertStringNotContainsString( 'itsdz_v', (string) wp_get_canonical_url( $shared ) );

		update_post_meta( $this->kb_id, Version_Switcher::DEFAULT_META, $this->versions['v9'] );
		$this->assertSame( array( 'Install', 'Legacy', 'License' ), $this->open( $url ) );
	}

	/**
	 * Search leaves out other versions but keeps shared articles.
	 *
	 * @return void
	 */
	public function test_search_is_limited_to_the_version() {
		$this->make_article( 'Export old way', 'v9' );
		$this->make_article( 'Export new way', 'v10' );
		$this->make_article( 'Export limits' );
		$find = function ( $version ) {
			$titles = wp_list_pluck( ( new Search_Service() )->search( $this->kb_id, 'export', 10, $version ), 'title' );
			sort( $titles );
			return $titles;
		};

		$this->assertCount( 3, $find( 0 ) );
		$this->assertSame( array( 'Export limits', 'Export old way' ), $find( $this->versions['v9'] ) );
	}

	/**
	 * A project with fewer than two versions has no switcher.
	 *
	 * @return void
	 */
	public function test_single_version_has_no_switcher() {
		$this->make_article( 'Only', 'v9' );
		$this->make_article( 'Shared' );

		$this->assertCount( 2, $this->open( get_permalink( $this->kb_id ) ) );
		$this->assertSame( array(), Version_Switcher::menu( get_post( $this->kb_id ) ) );
	}

	/**
	 * Structured data lists the breadcrumb trail with plain names.
	 *
	 * @return void
	 */
	public function test_breadcrumb_schema() {
		$parent  = self::factory()->term->create(
			array(
				'taxonomy' => 'itsdz_section',
				'name'     => 'Setup',
			)
		);
		$child   = self::factory()->term->create(
			array(
				'taxonomy' => 'itsdz_section',
				'name'     => 'Linux',
				'parent'   => $parent,
			)
		);
		$article = $this->make_article( "It's </script> here" );
		wp_set_object_terms( $article, array( $child ), 'itsdz_section' );
		$this->go_to( get_permalink( $article ) );

		ob_start();
		( new Template_Loader() )->inject_schema_org_jsonld();
		$html = ob_get_clean();

		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$graph = json_decode( wp_strip_all_tags( str_replace( array( '<script type="application/ld+json">', '</script>' ), '', $html ) ), true )['@graph'];
		$this->assertSame( array( 'Guide & more', 'Setup', 'Linux' ), array_slice( wp_list_pluck( $graph[1]['itemListElement'], 'name' ), 0, 3 ) );
		$this->assertSame( get_permalink( $article ), $graph[1]['itemListElement'][3]['item'] );
	}

	/**
	 * A translated article moves to the translated project.
	 *
	 * @return void
	 */
	public function test_translated_article_joins_translated_project() {
		$translated_kb = self::factory()->post->create( array( 'post_type' => 'itsdz_kb' ) );
		$article       = $this->make_article( 'Bonjour' );
		$other         = $this->make_article( 'Hello' );

		add_filter(
			'wpml_element_language_code',
			static function ( $code, $args ) use ( $article ) {
				return $article === $args['element_id'] ? 'fr' : 'en';
			},
			10,
			2
		);
		add_filter(
			'wpml_object_id',
			function ( $id, $type, $fallback, $language ) use ( $translated_kb ) {
				return 'fr' === $language && $id === $this->kb_id ? $translated_kb : $id;
			},
			10,
			4
		);

		wp_update_post( array( 'ID' => $article ) );
		wp_update_post( array( 'ID' => $other ) );

		$this->assertSame( $translated_kb, (int) get_post_meta( $article, '_itsdz_kb_id', true ) );
		$this->assertSame( $this->kb_id, (int) get_post_meta( $other, '_itsdz_kb_id', true ) );
	}

	/**
	 * The language configuration is valid and names existing fields.
	 *
	 * @return void
	 */
	public function test_language_configuration_names_registered_fields() {
		$xml = simplexml_load_file( ITSDZ_PLUGIN_DIR . 'wpml-config.xml' );

		foreach ( $xml->{'custom-types'}->{'custom-type'} as $type ) {
			$this->assertTrue( post_type_exists( (string) $type ) );
		}
		foreach ( $xml->taxonomies->taxonomy as $taxonomy ) {
			$this->assertTrue( taxonomy_exists( (string) $taxonomy ) );
		}

		// The test case forgets registered meta between tests.
		( new \ItsDZ\Doczur\PostTypes\Meta_Fields() )->register_meta();
		$registered = array_merge( array_keys( get_registered_meta_keys( 'post', 'itsdz_kb' ) ), array_keys( get_registered_meta_keys( 'post', 'itsdz_doc' ) ) );
		foreach ( $xml->{'custom-fields'}->{'custom-field'} as $field ) {
			$this->assertContains( (string) $field, $registered );
		}
	}

	/**
	 * The Elementor widget registers and prints the chosen shortcode.
	 *
	 * @return void
	 */
	public function test_elementor_widget_renders_documentation() {
		require_once dirname( __DIR__ ) . '/stubs/elementor.php';
		$this->make_article( 'Elementor article' );

		$manager = new \Elementor\Widgets_Manager();
		( new Elementor() )->register_widget( $manager );
		$widget = $manager->widgets['itsdz-documentation'];

		$this->assertSame( array( 'display', 'kb_id', 'limit' ), array_keys( $widget->controls() ) );
		$this->assertStringContainsString(
			'Elementor article',
			$widget->output(
				array(
					'display' => 'list',
					'kb_id'   => (string) $this->kb_id,
					'limit'   => 5,
				)
			)
		);
		$this->assertStringContainsString(
			'<form',
			$widget->output(
				array(
					'display' => 'unknown',
					'kb_id'   => (string) $this->kb_id,
				)
			)
		);
	}
}
