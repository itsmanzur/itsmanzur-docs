<?php
/**
 * Documentation search.
 *
 * @package ItsDZ\Doczur\Search
 */

namespace ItsDZ\Doczur\Search;

use ItsDZ\Doczur\Core\Migrations\Migration_1_0_0;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\Taxonomies\Version_Taxonomy;
use ItsDZ\Doczur\Utils\Cache;
use ItsDZ\Doczur\Utils\Content_Validator;
use ItsDZ\Doczur\Utils\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Executes cached, publication-safe searches.
 *
 * A query runs through up to three passes and stops at the first with results:
 * indexed word beginnings, any part of a word, then the closest known spelling.
 */
final class Search_Service {
	/**
	 * Words InnoDB never indexes. Requiring one would hide every result.
	 */
	const STOPWORDS = array( 'about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'und', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'www' );

	/**
	 * Spelling used when the original query found nothing.
	 *
	 * @var string
	 */
	private $corrected_query = '';

	/**
	 * Articles left out because they belong to another version.
	 *
	 * @var int[]
	 */
	private $excluded_ids = array();

	/**
	 * Search one public documentation project.
	 *
	 * @param int    $kb_id   Project ID.
	 * @param string $query   Raw search query.
	 * @param int    $limit   Result limit.
	 * @param int    $version Version term ID, or 0 for all versions.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function search( $kb_id, $query, $limit = 10, $version = 0 ) {
		$this->corrected_query = '';
		$this->excluded_ids    = $this->other_version_ids( absint( $version ) );

		$kb_id = absint( $kb_id );
		$kb    = Content_Validator::get_kb( $kb_id, true );

		if ( is_wp_error( $kb ) ) {
			return $kb;
		}

		$query = self::normalize_query( $query );

		if ( mb_strlen( $query ) < 2 ) {
			return new \WP_Error(
				'itsdz_search_query_too_short',
				__( 'Enter at least two characters to search.', 'itsmanzur-docs' ),
				array( 'status' => 400 )
			);
		}

		$limit      = min( 20, max( 1, absint( $limit ) ) );
		$generation = Cache::generation( 'search', $kb_id );
		$cache_key  = 'search:' . ITSDZ_VERSION . ':' . $kb_id . ':' . $generation . ':' . md5( mb_strtolower( $query ) . '|' . $limit . '|' . absint( $version ) );
		$cached     = Cache::get( $cache_key );

		if ( ! is_array( $cached ) || ! isset( $cached['rows'] ) ) {
			$cached = $this->find_rows( $kb_id, $query, $limit );

			Cache::set( $cache_key, $cached, 5 * MINUTE_IN_SECONDS );
		}

		$this->corrected_query = $cached['corrected'];

		// Visibility is checked on every request so neither a stale index nor a
		// cached result can ever leak.
		return $this->hydrate_public_results( $cached['rows'], $kb_id );
	}

	/**
	 * Find the articles most likely to answer a question.
	 *
	 * Unlike a search, not every word has to appear. Words found in few articles
	 * count for more, so "brand color" outweighs a word used everywhere.
	 *
	 * @param int    $kb_id    Readable project ID.
	 * @param string $question Normalized question.
	 * @param int    $limit    Result limit.
	 * @param int    $version  Version term ID, or 0 for all versions.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_for_question( $kb_id, $question, $limit, $version = 0 ) {
		global $wpdb;

		$words = Text::question_words( $question );

		if ( ! $words ) {
			return array();
		}

		$this->excluded_ids = $this->other_version_ids( absint( $version ) );

		$columns = '';
		$values  = array();

		foreach ( array_keys( $words ) as $index ) {
			$like     = '%' . $wpdb->esc_like( $words[ $index ] ) . '%';
			$columns .= ", ( ( title LIKE %s OR keywords LIKE %s ) * 2 + ( content_plain LIKE %s ) ) AS w{$index}";
			array_push( $values, $like, $like, $like );
		}

		// Only literal placeholders are concatenated, never values.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT article_id{$columns} FROM %i WHERE kb_id = %d{$this->exclusion()}",
				array_merge( $values, array( Migration_1_0_0::table_names()['search_index'], absint( $kb_id ) ) )
			)
		);
		// phpcs:enable

		$rows   = is_array( $rows ) ? $rows : array();
		$weight = array();

		foreach ( array_keys( $words ) as $index ) {
			$found            = count( array_filter( wp_list_pluck( $rows, "w{$index}" ) ) );
			$weight[ $index ] = log( 1 + count( $rows ) / max( 1, $found ) );
		}

		foreach ( $rows as $row ) {
			$row->relevance = 0;

			foreach ( $weight as $index => $value ) {
				$row->relevance += $value * (int) $row->{"w{$index}"};
			}
		}

		$rows = array_filter(
			$rows,
			static function ( $row ) {
				return $row->relevance > 0;
			}
		);

		usort(
			$rows,
			static function ( $left, $right ) {
				return array( $right->relevance, (int) $right->article_id ) <=> array( $left->relevance, (int) $left->article_id );
			}
		);

		// A few spare rows make up for articles that are no longer readable.
		return array_slice( $this->hydrate_public_results( array_slice( $rows, 0, $limit * 2 ), absint( $kb_id ) ), 0, $limit );
	}

	/**
	 * Spelling the last search fell back to, or an empty string.
	 *
	 * @return string
	 */
	public function get_corrected_query() {
		return $this->corrected_query;
	}

	/**
	 * Hydrate rows while enforcing the final public-content boundary.
	 *
	 * This check is intentionally independent of index state so a stale or
	 * manually corrupted index can never expose draft, private, or password-protected content.
	 *
	 * @param array<int, object> $rows  Search index rows.
	 * @param int                $kb_id Public project ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function hydrate_public_results( $rows, $kb_id ) {
		$results = array();

		foreach ( $rows as $row ) {
			$article = get_post( (int) $row->article_id );

			if ( ! $article || Article_Post_Type::POST_TYPE !== $article->post_type || 'publish' !== $article->post_status || '' !== $article->post_password || absint( get_post_meta( $article->ID, '_itsdz_kb_id', true ) ) !== $kb_id ) {
				continue;
			}

			$results[] = array(
				'id'        => $article->ID,
				// Plain text: the search box and API clients do not parse HTML.
				'title'     => $this->plain_text( get_the_title( $article ) ),
				'url'       => get_permalink( $article ),
				'excerpt'   => $this->plain_text( wp_trim_words( $article->post_content, 30 ) ),
				'relevance' => round( (float) $row->relevance, 4 ),
			);
		}

		return $results;
	}

	/**
	 * Remove markup and decode entities.
	 *
	 * @param string $html HTML text.
	 * @return string
	 */
	private function plain_text( $html ) {
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Normalize and bound a public search query.
	 *
	 * @param mixed $query Raw query.
	 * @return string
	 */
	public static function normalize_query( $query ) {
		if ( ! is_scalar( $query ) ) {
			return '';
		}

		$query = preg_replace( '/\s+/u', ' ', sanitize_text_field( $query ) );

		return mb_substr( trim( (string) $query ), 0, 100 );
	}

	/**
	 * Run the search passes in order.
	 *
	 * @param int    $kb_id Project ID.
	 * @param string $query Normalized query.
	 * @param int    $limit Result limit.
	 * @return array{rows: array<int, object>, corrected: string}
	 */
	private function find_rows( $kb_id, $query, $limit ) {
		$words = array_slice( array_values( array_unique( Text::words( mb_strtolower( $query ) ) ) ), 0, 8 );
		$rows  = $this->match_words( $kb_id, $words, $limit );

		if ( $rows ) {
			return array(
				'rows'      => $rows,
				'corrected' => '',
			);
		}

		$corrected = $this->correct_spelling( $kb_id, $words );

		return array(
			'rows'      => $corrected ? $this->match_words( $kb_id, $corrected, $limit ) : array(),
			'corrected' => implode( ' ', $corrected ),
		);
	}

	/**
	 * Match word beginnings through the index, then any part of a word.
	 *
	 * @param int      $kb_id Project ID.
	 * @param string[] $words Lowercase words.
	 * @param int      $limit Result limit.
	 * @return array<int, object>
	 */
	private function match_words( $kb_id, $words, $limit ) {
		if ( ! $words ) {
			return array();
		}

		$rows = $this->match_prefixes( $kb_id, $words, $limit );

		return $rows ? $rows : $this->match_parts( $kb_id, $words, $limit );
	}

	/**
	 * Match articles containing words that begin with every query word.
	 *
	 * @param int      $kb_id Project ID.
	 * @param string[] $words Lowercase words.
	 * @param int      $limit Result limit.
	 * @return array<int, object>
	 */
	private function match_prefixes( $kb_id, $words, $limit ) {
		global $wpdb;

		$required = array_filter(
			$words,
			static function ( $word ) {
				return mb_strlen( $word ) >= 3 && ! in_array( $word, self::STOPWORDS, true );
			}
		);

		if ( ! $required ) {
			return array();
		}

		$expression             = '+' . implode( '* +', $required ) . '*';
		list( $score, $title ) = $this->title_score( $required );

		// The MATCH score is only sorted by, never calculated with: InnoDB returns
		// an infinite score while a small table has no statistics yet.
		// Only literal placeholders are concatenated, never values.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT article_id, {$score} AS relevance
				FROM %i
				WHERE kb_id = %d{$this->exclusion()} AND MATCH(title, content_plain, keywords) AGAINST (%s IN BOOLEAN MODE)
				ORDER BY relevance DESC, weight DESC, MATCH(title, content_plain, keywords) AGAINST (%s IN BOOLEAN MODE) DESC, article_id DESC
				LIMIT %d",
				array_merge( $title, array( Migration_1_0_0::table_names()['search_index'], $kb_id, $expression, $expression, $limit ) )
			)
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Match articles containing every query word anywhere, even inside a word.
	 *
	 * Covers what the index cannot: very short words such as "UI", stopwords,
	 * and languages written without spaces.
	 *
	 * @param int      $kb_id Project ID.
	 * @param string[] $words Lowercase words.
	 * @param int      $limit Result limit.
	 * @return array<int, object>
	 */
	private function match_parts( $kb_id, $words, $limit ) {
		global $wpdb;

		$where = '';
		$found = array();

		list( $score, $title ) = $this->title_score( $words );

		foreach ( $words as $word ) {
			$like   = '%' . $wpdb->esc_like( $word ) . '%';
			$where .= ' AND ( title LIKE %s OR content_plain LIKE %s OR keywords LIKE %s )';
			array_push( $found, $like, $like, $like );
		}

		// Only literal placeholders are concatenated, never values.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT article_id, ( {$score} ) AS relevance FROM %i WHERE kb_id = %d{$this->exclusion()}{$where} ORDER BY relevance DESC, article_id DESC LIMIT %d",
				array_merge( $title, array( Migration_1_0_0::table_names()['search_index'], $kb_id ), $found, array( $limit ) )
			)
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Articles that belong to a different version only.
	 *
	 * @param int $version Version term ID, or 0 for all versions.
	 * @return int[]
	 */
	private function other_version_ids( $version ) {
		if ( ! $version ) {
			return array();
		}

		$others = get_terms(
			array(
				'exclude'  => array( $version ),
				'fields'   => 'ids',
				'taxonomy' => Version_Taxonomy::TAXONOMY,
			)
		);

		return $others && ! is_wp_error( $others ) ? array_map( 'absint', get_objects_in_term( $others, Version_Taxonomy::TAXONOMY ) ) : array();
	}

	/**
	 * SQL condition that leaves out articles of other versions.
	 *
	 * @return string
	 */
	private function exclusion() {
		return $this->excluded_ids ? ' AND article_id NOT IN (' . implode( ',', $this->excluded_ids ) . ')' : '';
	}

	/**
	 * Build a score for words found in the title, higher at a word's start.
	 *
	 * @param string[] $words Lowercase words.
	 * @return array{0: string, 1: string[]} SQL with placeholders, and its values.
	 */
	private function title_score( $words ) {
		global $wpdb;

		$values = array();

		foreach ( $words as $word ) {
			$word = $wpdb->esc_like( $word );
			array_push( $values, "%{$word}%", "% {$word}%" );
		}

		return array( implode( ' + ', array_fill( 0, count( $words ), "( title LIKE %s ) + ( CONCAT( ' ', title ) LIKE %s )" ) ), $values );
	}

	/**
	 * Replace unknown words with the closest title, section, or tag word.
	 *
	 * @param int      $kb_id Project ID.
	 * @param string[] $words Lowercase words.
	 * @return string[] Corrected words, or an empty array when nothing is close.
	 */
	private function correct_spelling( $kb_id, $words ) {
		$vocabulary = $this->get_vocabulary( $kb_id );
		$corrected  = array();
		$changed    = false;

		foreach ( $words as $word ) {
			$length  = mb_strlen( $word );
			$allowed = $length >= 8 ? 2 : ( $length >= 4 ? 1 : 0 );
			$best    = $word;
			$nearest = $allowed + 1;

			foreach ( $vocabulary as $candidate ) {
				if ( $candidate === $word ) {
					$best = $word;
					break;
				}

				if ( abs( mb_strlen( $candidate ) - $length ) > $allowed ) {
					continue;
				}

				$distance = Text::distance( $word, $candidate );

				if ( $distance < $nearest ) {
					$nearest = $distance;
					$best    = $candidate;
				}
			}

			$changed     = $changed || $best !== $word;
			$corrected[] = $best;
		}

		return $changed ? $corrected : array();
	}

	/**
	 * Distinct words used in titles, sections, and tags of a project.
	 *
	 * @param int $kb_id Project ID.
	 * @return string[]
	 */
	private function get_vocabulary( $kb_id ) {
		global $wpdb;

		$key    = 'search-words:' . $kb_id . ':' . Cache::generation( 'search', $kb_id );
		$cached = Cache::get( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached below.
		$texts = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT(title, ' ', COALESCE(keywords, '')) FROM %i WHERE kb_id = %d LIMIT 5000", Migration_1_0_0::table_names()['search_index'], $kb_id ) );
		$words = array_values( array_unique( Text::words( mb_strtolower( implode( ' ', $texts ) ) ) ) );

		Cache::set( $key, $words, HOUR_IN_SECONDS );

		return $words;
	}
}
