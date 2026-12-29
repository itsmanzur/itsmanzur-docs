<?php
/**
 * Search and view-tracking upgrade.
 *
 * @package ItsDZ\Doczur\Core\Migrations
 */

namespace ItsDZ\Doczur\Core\Migrations;

use ItsDZ\Doczur\Analytics\View_Tracker;
use ItsDZ\Doczur\Search\Indexer;

defined( 'ABSPATH' ) || exit;

/**
 * Refreshes stored search data and stops the old view flush.
 */
final class Migration_1_1_0 {
	/**
	 * Migration version.
	 */
	const VERSION = '1.1.0';

	/**
	 * Run the migration.
	 *
	 * @return void
	 */
	public function up() {
		View_Tracker::clear_legacy_schedule();

		// Reading times and keywords are recalculated in the background.
		Indexer::schedule_rebuild();
	}
}
