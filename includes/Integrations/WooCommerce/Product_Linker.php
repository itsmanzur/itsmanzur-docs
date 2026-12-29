<?php
/**
 * Article ↔ WooCommerce product link storage.
 *
 * @package ItsDZ\Doczur\Integrations\WooCommerce
 */

namespace ItsDZ\Doczur\Integrations\WooCommerce;

use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\Core\Migrations\Migration_1_1_0;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the itsdz_product_links table.
 *
 * The table exists whether or not WooCommerce is active; only the callers
 * check for WooCommerce.
 */
final class Product_Linker {
	/**
	 * Get the WooCommerce product IDs linked to an article.
	 *
	 * @param int $article_id Article post ID.
	 * @return int[]
	 */
	public function get_links_for_article( $article_id ) {
		global $wpdb;

		$table = Migration_1_1_0::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT wc_product_id FROM %i WHERE article_id = %d ORDER BY display_order',
				$table,
				absint( $article_id )
			)
		);

		return array_map( 'absint', $ids );
	}

	/**
	 * Replace the full set of products linked to an article.
	 *
	 * A simple replace (delete then insert) rather than incremental
	 * add/remove — the picker UI always submits the complete desired set,
	 * so there is no partial-update case to support.
	 *
	 * @param int   $article_id     Article post ID.
	 * @param int[] $wc_product_ids Product IDs, in display order.
	 * @return true|\WP_Error True on success, WP_Error when the table could not be written.
	 */
	public function set_links( $article_id, array $wc_product_ids ) {
		global $wpdb;

		$table      = Migration_1_1_0::table_name();
		$article_id = absint( $article_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( $table, array( 'article_id' => $article_id ), array( '%d' ) );

		if ( false === $deleted ) {
			return $this->write_error();
		}

		foreach ( array_values( array_unique( array_map( 'absint', $wc_product_ids ) ) ) as $order => $wc_product_id ) {
			if ( ! $wc_product_id ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$inserted = $wpdb->insert(
				$table,
				array(
					'article_id'    => $article_id,
					'wc_product_id' => $wc_product_id,
					'display_order' => $order,
					'created_at'    => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%d', '%s' )
			);

			if ( false === $inserted ) {
				return $this->write_error();
			}
		}

		return true;
	}

	/**
	 * Build the error returned when a write to the link table fails.
	 *
	 * @return \WP_Error
	 */
	private function write_error() {
		return new \WP_Error(
			'itsdz_product_links_failed',
			__( 'The product links could not be saved.', 'itsmanzur-docs' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Get the linked articles that the current visitor may read.
	 *
	 * The link table is never trusted alone: an article or its project can be
	 * unpublished or restricted after the link was made. The result depends on
	 * the visitor, so it must not be stored in a shared cache.
	 *
	 * @param int $wc_product_id WooCommerce product ID.
	 * @return \WP_Post[]
	 */
	public function get_articles_for_product( $wc_product_id ) {
		global $wpdb;

		$table = Migration_1_1_0::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$article_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT article_id FROM %i WHERE wc_product_id = %d ORDER BY display_order, id',
				$table,
				absint( $wc_product_id )
			)
		);

		$articles = array();

		_prime_post_caches( array_map( 'absint', $article_ids ) );

		foreach ( $article_ids as $article_id ) {
			$article = get_post( $article_id );
			$kb      = $article ? Documentation::get_article_kb( $article->ID ) : null;

			if ( self::is_article_publicly_visible( $article, $kb ) ) {
				$articles[] = $article;
			}
		}

		return $articles;
	}

	/**
	 * Whether an article and its project are published and open.
	 *
	 * Kept as a standalone, dependency-free method so it can be unit
	 * tested against plain stub objects without touching the database.
	 *
	 * @param \WP_Post|null $article Candidate article, or null if it no longer exists.
	 * @param \WP_Post|null $kb      The article's parent project, or null if orphaned/unpublished.
	 * @return bool
	 */
	public static function is_article_publicly_visible( $article, $kb ) {
		if ( ! $article || 'publish' !== $article->post_status || ! empty( $article->post_password ) ) {
			return false;
		}

		return $kb && 'publish' === $kb->post_status;
	}

	/**
	 * Remove every link row for a product, e.g. once it has been deleted.
	 *
	 * @param int $wc_product_id WooCommerce product ID.
	 * @return void
	 */
	public function delete_for_product( $wc_product_id ) {
		global $wpdb;

		$table = Migration_1_1_0::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'wc_product_id' => absint( $wc_product_id ) ), array( '%d' ) );
	}

	/**
	 * Remove every link row for an article, e.g. once it has been deleted.
	 *
	 * @param int $article_id Article post ID.
	 * @return void
	 */
	public function delete_for_article( $article_id ) {
		global $wpdb;

		$table = Migration_1_1_0::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'article_id' => absint( $article_id ) ), array( '%d' ) );
	}
}
