<?php
/**
 * Article view tracker.
 *
 * Views are reported by a small script on the page, so they are counted even
 * when a page cache serves the HTML and PHP never runs. Each view is a single
 * atomic UPSERT, so simultaneous visits cannot overwrite each other.
 *
 * @package ItsDZ\Doczur\Analytics
 */

namespace ItsDZ\Doczur\Analytics;

use ItsDZ\Doczur\Core\Migrations\Migration_1_0_0;

defined( 'ABSPATH' ) || exit;

/**
 * Records and totals article page views.
 */
final class View_Tracker {

	/**
	 * WP-Cron hook used by releases before 1.2 to flush buffered views.
	 */
	const CRON_HOOK = 'itsdz_flush_views';

	/**
	 * Action Scheduler hook used by the same releases.
	 */
	const AS_HOOK = 'itsdz_flush_views_as';

	/**
	 * Transient that held the buffered views.
	 */
	const BUFFER_TRANSIENT = 'itsdz_view_buffer';

	/**
	 * Remove the recurring jobs and buffer of earlier releases.
	 *
	 * @return void
	 */
	public static function clear_legacy_schedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::AS_HOOK, array(), 'itsdz' );
		}

		delete_transient( self::BUFFER_TRANSIENT );
	}

	/**
	 * Count one view of an article today.
	 *
	 * @param int $article_id Article post ID.
	 * @param int $kb_id      KB post ID.
	 * @return bool
	 */
	public static function record( $article_id, $kb_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (article_id, kb_id, view_date, view_count)
				VALUES (%d, %d, %s, 1)
				ON DUPLICATE KEY UPDATE view_count = view_count + 1',
				Migration_1_0_0::table_names()['views'],
				absint( $article_id ),
				absint( $kb_id ),
				gmdate( 'Y-m-d' )
			)
		);
	}

	/**
	 * Return the total recorded views for a single article.
	 *
	 * @param int $article_id Article post ID.
	 * @return int
	 */
	public static function get_total( $article_id ) {
		global $wpdb;

		$table = Migration_1_0_0::table_names()['views'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(view_count) FROM %i WHERE article_id = %d',
				$table,
				absint( $article_id )
			)
		);

		return absint( $total );
	}

	/**
	 * Return total views for all articles in a KB, grouped by article.
	 *
	 * Returns an array keyed by article_id with integer view counts.
	 * Result is object-cache backed with a 5-minute TTL.
	 *
	 * @param int $kb_id KB post ID.
	 * @return array<int, int>
	 */
	public static function get_kb_totals( $kb_id ) {
		$kb_id     = absint( $kb_id );
		$cache_key = 'view_totals_kb_' . $kb_id;
		$cached    = wp_cache_get( $cache_key, 'doczur' );

		if ( false !== $cached ) {
			return (array) $cached;
		}

		global $wpdb;
		$table = Migration_1_0_0::table_names()['views'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT article_id, SUM(view_count) AS total FROM %i WHERE kb_id = %d GROUP BY article_id',
				$table,
				$kb_id
			),
			ARRAY_A
		);

		$totals = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$totals[ (int) $row['article_id'] ] = (int) $row['total'];
			}
		}

		wp_cache_set( $cache_key, $totals, 'doczur', 5 * MINUTE_IN_SECONDS );

		return $totals;
	}
}
