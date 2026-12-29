<?php
/**
 * Uninstall integration tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

/**
 * Proves uninstalling removes data only when asked to.
 */
final class UninstallTest extends \WP_UnitTestCase {
	/**
	 * Content stays without the opt-in and disappears with it.
	 *
	 * @return void
	 */
	public function test_data_is_deleted_only_when_opted_in() {
		global $wpdb;

		$kb_id   = self::factory()->post->create( array( 'post_type' => 'itsdz_kb' ) );
		$article = self::factory()->post->create(
			array(
				'post_type'  => 'itsdz_doc',
				'meta_input' => array( '_itsdz_kb_id' => $kb_id ),
			)
		);
		$other   = self::factory()->post->create();
		$section = self::factory()->term->create( array( 'taxonomy' => 'itsdz_section' ) );
		wp_set_object_terms( $article, array( $section ), 'itsdz_section' );
		update_option( 'itsdz_show_powered_by', 1 );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'itsmanzur-docs/itsmanzur-docs.php' );
		}

		delete_option( 'itsdz_delete_data_on_uninstall' );
		require dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertNotNull( get_post( $article ) );

		// Table drops would end the test transaction, so they are only recorded.
		$dropped = array();
		add_filter(
			'query',
			static function ( $sql ) use ( &$dropped ) {
				if ( 0 !== strpos( $sql, 'DROP' ) ) {
					return $sql;
				}
				$dropped[] = $sql;
				return 'SELECT 1';
			},
			1
		);

		update_option( 'itsdz_delete_data_on_uninstall', true );
		$taxonomies = $GLOBALS['wp_taxonomies'];
		itsdz_uninstall_site();
		$GLOBALS['wp_taxonomies'] = $taxonomies;

		$this->assertCount( 5, $dropped );
		$this->assertNull( get_post( $article ) );
		$this->assertNull( get_post( $kb_id ) );
		$this->assertNotNull( get_post( $other ) );
		$this->assertNull( get_term( $section ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'itsdz\\_%'" ) );
		$this->assertFalse( get_role( 'administrator' )->has_cap( 'itsdz_manage_docs' ) );

		get_role( 'administrator' )->add_cap( 'itsdz_manage_docs' );
	}
}
