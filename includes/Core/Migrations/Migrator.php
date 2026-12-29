<?php
/**
 * Nirdeshio database migration coordinator.
 *
 * @package ItsDZ\Doczur\Core\Migrations
 */

namespace ItsDZ\Doczur\Core\Migrations;

use ItsDZ\Doczur\Core\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Runs versioned migrations only when required.
 */
final class Migrator implements Service {
	/**
	 * Database version option.
	 */
	const VERSION_OPTION = 'itsdz_db_version';

	/**
	 * Daily migration-check throttle.
	 */
	const CHECK_TRANSIENT = 'itsdz_migration_check';

	/**
	 * Register the admin-only migration check.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'maybe_migrate' ) );
	}

	/**
	 * Run a throttled version check in wp-admin.
	 *
	 * @return void
	 */
	public function maybe_migrate() {
		// The stored version lets an update run its migration immediately.
		if ( ITSDZ_DB_VERSION === get_transient( self::CHECK_TRANSIENT ) ) {
			return;
		}

		$this->run();

		if ( $this->is_current() ) {
			set_transient( self::CHECK_TRANSIENT, ITSDZ_DB_VERSION, DAY_IN_SECONDS );
		}
	}

	/**
	 * Run all outstanding migrations.
	 *
	 * @return array<int, string>
	 */
	public function run() {
		$installed_version = (string) get_option( self::VERSION_OPTION, '0.0.0' );
		$changes           = array();

		if ( version_compare( $installed_version, Migration_1_0_0::VERSION, '<' ) || ! Migration_1_0_0::is_complete() ) {
			$migration = new Migration_1_0_0();
			$changes   = $migration->up();
		}

		// Two earlier releases used version 1.1.0 for different changes, so the
		// stored version alone does not prove that this table exists.
		if ( version_compare( $installed_version, Migration_1_1_0::VERSION, '<' ) || ! Migration_1_1_0::is_complete() ) {
			$changes = array_merge( $changes, ( new Migration_1_1_0() )->up() );
		}

		$schema_complete = Migration_1_0_0::is_complete() && Migration_1_1_0::is_complete();

		if ( $schema_complete && version_compare( $installed_version, Migration_1_3_0::VERSION, '<' ) ) {
			( new Migration_1_3_0() )->up();
		}

		if ( $schema_complete && version_compare( $installed_version, ITSDZ_DB_VERSION, '<' ) ) {
			update_option( self::VERSION_OPTION, ITSDZ_DB_VERSION, false );
		}

		return $changes;
	}

	/**
	 * Determine whether code and database schema versions match.
	 *
	 * @return bool
	 */
	private function is_current() {
		$installed_version = (string) get_option( self::VERSION_OPTION, '0.0.0' );

		return ! version_compare( $installed_version, ITSDZ_DB_VERSION, '<' ) && Migration_1_0_0::is_complete() && Migration_1_1_0::is_complete();
	}
}
