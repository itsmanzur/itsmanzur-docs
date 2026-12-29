<?php
/**
 * Documentation report.
 *
 * @package ItsDZ\Doczur\Analytics
 */

namespace ItsDZ\Doczur\Analytics;

use ItsDZ\Doczur\Core\Migrations\Migration_1_0_0;

defined( 'ABSPATH' ) || exit;

/**
 * Summarizes views, feedback, and searches of one project.
 */
final class Report {
	/**
	 * Build the report.
	 *
	 * @param int $kb_id Project ID.
	 * @param int $days  Number of days to cover, including today.
	 * @return array<string, mixed>
	 */
	public static function build( $kb_id, $days ) {
		global $wpdb;

		$kb_id  = absint( $kb_id );
		$tables = Migration_1_0_0::table_names();
		$from   = gmdate( 'Y-m-d', time() - ( max( 1, absint( $days ) ) - 1 ) * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live admin report over custom tables.
		$daily = $wpdb->get_results(
			$wpdb->prepare( 'SELECT view_date AS day, SUM(view_count) AS views FROM %i WHERE kb_id = %d AND view_date >= %s GROUP BY view_date ORDER BY view_date', $tables['views'], $kb_id, $from )
		);
		$views = $wpdb->get_results(
			$wpdb->prepare( 'SELECT article_id, SUM(view_count) AS views FROM %i WHERE kb_id = %d AND view_date >= %s GROUP BY article_id ORDER BY views DESC LIMIT 10', $tables['views'], $kb_id, $from )
		);
		$votes = $wpdb->get_row(
			$wpdb->prepare( 'SELECT COALESCE(SUM(helpful = 1), 0) AS yes, COALESCE(SUM(helpful = 0), 0) AS no FROM %i WHERE kb_id = %d AND created_at >= %s', $tables['feedback'], $kb_id, $from )
		);
		$worst = $wpdb->get_results(
			$wpdb->prepare( 'SELECT article_id, SUM(helpful = 1) AS yes, SUM(helpful = 0) AS no FROM %i WHERE kb_id = %d AND created_at >= %s GROUP BY article_id HAVING no > 0 ORDER BY no DESC, yes ASC LIMIT 10', $tables['feedback'], $kb_id, $from )
		);
		$notes = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, article_id, helpful, comment, created_at FROM %i WHERE kb_id = %d AND created_at >= %s AND comment <> '' ORDER BY id DESC LIMIT 50", $tables['feedback'], $kb_id, $from )
		);
		$found = $wpdb->get_row(
			$wpdb->prepare( 'SELECT COUNT(*) AS total, COALESCE(SUM(results_count = 0), 0) AS empty_total FROM %i WHERE kb_id = %d AND created_at >= %s', $tables['search_log'], $kb_id, $from )
		);

		$searches = array();

		foreach ( array(
			'popular'    => '>= 0',
			'no_results' => '= 0',
		) as $name => $condition ) {
			$searches[ $name ] = array_map(
				static function ( $row ) {
					return array(
						'query'   => $row->query,
						'count'   => (int) $row->total,
						'results' => (int) $row->results,
						'clicks'  => (int) $row->clicks,
					);
				},
				$wpdb->get_results(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed comparison from the list above.
					$wpdb->prepare( "SELECT query, COUNT(*) AS total, MIN(results_count) AS results, COUNT(clicked_article_id) AS clicks FROM %i WHERE kb_id = %d AND created_at >= %s AND results_count {$condition} GROUP BY query ORDER BY total DESC, MAX(id) DESC LIMIT 20", $tables['search_log'], $kb_id, $from )
				)
			);
		}
		// phpcs:enable

		return array(
			'from'         => $from,
			'daily_views'  => self::fill_days( $daily, $from ),
			'top_articles' => array_map(
				static function ( $row ) {
					return self::article( $row->article_id ) + array( 'views' => (int) $row->views );
				},
				$views
			),
			'feedback'     => array(
				'helpful'     => (int) $votes->yes,
				'not_helpful' => (int) $votes->no,
				'articles'    => array_map(
					static function ( $row ) {
						return self::article( $row->article_id ) + array(
							'helpful'     => (int) $row->yes,
							'not_helpful' => (int) $row->no,
						);
					},
					$worst
				),
				'comments'    => array_map(
					static function ( $row ) {
						return self::article( $row->article_id ) + array(
							'feedback_id' => (int) $row->id,
							'helpful'     => (bool) $row->helpful,
							'comment'     => $row->comment,
							'created_at'  => mysql_to_rfc3339( $row->created_at ) . 'Z',
						);
					},
					$notes
				),
			),
			'searches'     => array(
				'total'       => (int) $found->total,
				'empty_total' => (int) $found->empty_total,
			) + $searches,
		);
	}

	/**
	 * Delete one feedback entry.
	 *
	 * @param int $feedback_id Feedback row ID.
	 * @return bool
	 */
	public static function delete_feedback( $feedback_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->delete( Migration_1_0_0::table_names()['feedback'], array( 'id' => absint( $feedback_id ) ), array( '%d' ) );
	}

	/**
	 * Return one value per day, using zero for days without views.
	 *
	 * @param array<int, object> $rows Stored days.
	 * @param string             $from First day, Y-m-d.
	 * @return array<int, array{day: string, views: int}>
	 */
	private static function fill_days( $rows, $from ) {
		$known = wp_list_pluck( $rows, 'views', 'day' );
		$days  = array();
		$today = gmdate( 'Y-m-d' );

		for ( $day = $from; $day <= $today; $day = gmdate( 'Y-m-d', strtotime( $day . ' +1 day UTC' ) ) ) {
			$days[] = array(
				'day'   => $day,
				'views' => isset( $known[ $day ] ) ? (int) $known[ $day ] : 0,
			);
		}

		return $days;
	}

	/**
	 * Describe an article, which may have been deleted since.
	 *
	 * @param int|string $article_id Article ID.
	 * @return array{id: int, title: string, edit_url: string}
	 */
	private static function article( $article_id ) {
		$article = get_post( (int) $article_id );

		return array(
			'id'       => (int) $article_id,
			'title'    => $article ? $article->post_title : __( 'Deleted article', 'itsmanzur-docs' ),
			'edit_url' => $article ? "post.php?post={$article->ID}&action=edit" : '',
		);
	}
}
