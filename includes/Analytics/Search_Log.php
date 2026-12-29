<?php
/**
 * Visitor search history.
 *
 * @package ItsDZ\Doczur\Analytics
 */

namespace ItsDZ\Doczur\Analytics;

use ItsDZ\Doczur\Core\Migrations\Migration_1_0_0;
use ItsDZ\Doczur\Core\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Stores what visitors searched for, without anything that identifies them.
 */
final class Search_Log implements Service {
	/**
	 * Daily clean-up hook.
	 */
	const PRUNE_HOOK = 'itsdz_prune_search_log';

	/**
	 * Days a search is kept.
	 */
	const KEEP_DAYS = 180;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::PRUNE_HOOK, array( $this, 'prune' ) );
		add_action( 'admin_init', array( $this, 'schedule' ) );
	}

	/**
	 * Schedule the daily clean-up.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
		}
	}

	/**
	 * Store one search.
	 *
	 * @param int    $kb_id      Project ID.
	 * @param string $query      Normalized query.
	 * @param int    $results    Number of results.
	 * @param int    $article_id Opened article, or 0.
	 * @return bool
	 */
	public static function record( $kb_id, $query, $results, $article_id = 0 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return false !== $wpdb->insert(
			Migration_1_0_0::table_names()['search_log'],
			array(
				'kb_id'              => absint( $kb_id ),
				'query'              => mb_strtolower( $query ),
				'results_count'      => absint( $results ),
				'clicked_article_id' => $article_id ? absint( $article_id ) : null,
				'created_at'         => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Delete searches older than the retention period.
	 *
	 * Setup events share the table with project 0 and are left alone.
	 *
	 * @return void
	 */
	public function prune() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE kb_id > 0 AND created_at < %s',
				Migration_1_0_0::table_names()['search_log'],
				gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS )
			)
		);
	}
}
