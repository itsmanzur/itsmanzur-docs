<?php
/**
 * Plugin deactivation.
 *
 * @package ItsDZ\Doczur\Core
 */

namespace ItsDZ\Doczur\Core;

use ItsDZ\Doczur\Analytics\Search_Log;
use ItsDZ\Doczur\Analytics\View_Tracker;
use ItsDZ\Doczur\Core\Migrations\Migrator;
use ItsDZ\Doczur\Search\Indexer;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans up scheduled runtime state without deleting user content.
 */
final class Deactivator {
	/**
	 * Deactivate Nirdeshio.
	 *
	 * @return void
	 */
	public static function deactivate() {
		View_Tracker::clear_legacy_schedule();
		wp_unschedule_hook( Search_Log::PRUNE_HOOK );
		wp_unschedule_hook( Indexer::REBUILD_HOOK );

		// Allow the migration check to re-run on next activation.
		delete_transient( Migrator::CHECK_TRANSIENT );

		flush_rewrite_rules();
	}
}
