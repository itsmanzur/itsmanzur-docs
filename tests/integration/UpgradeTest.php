<?php
/**
 * Database upgrade integration tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Core\Migrations\Migration_1_1_0;
use ItsDZ\Doczur\Core\Migrations\Migrator;
use ItsDZ\Doczur\Search\Indexer;

/**
 * Proves every earlier database version ends in the same state.
 */
final class UpgradeTest extends \WP_UnitTestCase {
	/**
	 * Work on real tables, because SHOW TABLES does not list temporary ones.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	/**
	 * Restore the finished state; table changes end the test transaction.
	 *
	 * @return void
	 */
	public function tear_down() {
		( new Migration_1_1_0() )->up();
		update_option( Migrator::VERSION_OPTION, ITSDZ_DB_VERSION, false );
		delete_transient( Migrator::CHECK_TRANSIENT );
		wp_unschedule_hook( Indexer::REBUILD_HOOK );

		parent::tear_down();
	}

	/**
	 * Earlier versions, whether each had the product table, and its check value.
	 *
	 * @return array<string, array{string, bool, string}>
	 */
	public function earlier_versions() {
		return array(
			'1.1.1'                     => array( '1.0.0', false, '1' ),
			'1.2.0 without WooCommerce' => array( '1.1.0', false, '1.1.0' ),
			'1.2.0 with WooCommerce'    => array( '1.2.0', true, '1' ),
		);
	}

	/**
	 * The first admin visit after an update completes the upgrade.
	 *
	 * @dataProvider earlier_versions
	 *
	 * @param string $version   Stored database version.
	 * @param bool   $has_table Whether the product table exists.
	 * @param string $check     Stored daily check value.
	 * @return void
	 */
	public function test_upgrade_completes( $version, $has_table, $check ) {
		global $wpdb;

		$table = Migration_1_1_0::table_name();

		if ( $has_table ) {
			$wpdb->insert(
				$table,
				array(
					'article_id'    => 900001,
					'wc_product_id' => 900002,
					'created_at'    => '2026-01-01 00:00:00',
				)
			);
		} else {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $table ) );
		}

		$this->assertSame( $has_table, Migration_1_1_0::is_complete() );
		update_option( Migrator::VERSION_OPTION, $version, false );
		set_transient( Migrator::CHECK_TRANSIENT, $check, DAY_IN_SECONDS );
		wp_unschedule_hook( Indexer::REBUILD_HOOK );

		( new Migrator() )->maybe_migrate();

		$links = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE article_id = 900001', $table ) );
		$wpdb->delete( $table, array( 'article_id' => 900001 ) );

		$this->assertTrue( Migration_1_1_0::is_complete() );
		$this->assertSame( $has_table ? '1' : '0', $links );
		$this->assertSame( ITSDZ_DB_VERSION, get_option( Migrator::VERSION_OPTION ) );
		$this->assertNotFalse( wp_next_scheduled( Indexer::REBUILD_HOOK, array( 0 ) ) );
	}
}
