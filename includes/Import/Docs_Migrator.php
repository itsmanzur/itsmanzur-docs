<?php
/**
 * Migration from other documentation plugins.
 *
 * @package ItsDZ\Doczur\Import
 */

namespace ItsDZ\Doczur\Import;

use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use ItsDZ\Doczur\Taxonomies\Section_Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Copies content from BetterDocs, weDocs, and EazyDocs.
 *
 * All three store posts of type `docs`. BetterDocs files them under the
 * `doc_category` taxonomy; weDocs and EazyDocs nest them as project, section,
 * and article. Everything is read straight from the database, so it works
 * whether or not the other plugin is active, and the originals are not touched.
 */
final class Docs_Migrator {
	/**
	 * Meta key linking a copy to its original.
	 */
	const SOURCE_META = '_itsdz_source';

	/**
	 * Meta key with the original's URL path, used for redirects.
	 */
	const PATH_META = '_itsdz_old_path';

	/**
	 * Post type shared by the supported plugins.
	 */
	const POST_TYPE = 'docs';

	/**
	 * Source posts by ID.
	 *
	 * @var array<int, object>
	 */
	private $posts = array();

	/**
	 * Source terms by taxonomy and ID.
	 *
	 * @var array<string, array<int, object>>
	 */
	private $terms = array();

	/**
	 * Term IDs by taxonomy and post ID.
	 *
	 * @var array<string, array<int, int[]>>
	 */
	private $post_terms = array();

	/**
	 * Articles to create, in reading order.
	 *
	 * @var array<int, array{project: string, title: string, paths: array<int, string[]>}>
	 */
	private $plan = array();

	/**
	 * Read the source content and plan the copies.
	 */
	public function __construct() {
		$this->load();

		if ( ! $this->posts ) {
			return;
		}

		if ( $this->uses_categories() ) {
			$this->plan_categories();
		} else {
			$this->plan_tree();
		}
	}

	/**
	 * Describe what can be migrated.
	 *
	 * @return array{source: string, total: int, remaining: int}
	 */
	public function status() {
		$source = $this->uses_categories() ? 'BetterDocs' : 'weDocs / EazyDocs';

		return array(
			'source'    => $this->plan ? $source : '',
			'total'     => count( $this->plan ),
			'remaining' => count( $this->pending() ),
		);
	}

	/**
	 * Copy the next articles. Safe to repeat: finished ones are skipped.
	 *
	 * @param int $limit Maximum articles to copy.
	 * @return int Number of copied articles.
	 */
	public function run( $limit ) {
		$copied     = 0;
		$term_cache = array();
		$positions  = array_flip( array_keys( $this->plan ) );

		foreach ( array_slice( $this->pending(), 0, $limit, true ) as $source_id => $item ) {
			$kb_id = $this->ensure_project( $item['project'], $item['title'] );

			if ( ! $kb_id ) {
				continue;
			}

			$section_ids = array();

			foreach ( $item['paths'] as $path ) {
				$section_id = 0;

				// Sections without a position follow the source's order, after
				// the ones already arranged here.
				foreach ( array_keys( $path ) as $depth ) {
					$section_id = Section_Taxonomy::ensure_path( array_slice( $path, 0, $depth + 1 ), $term_cache );

					if ( ! is_wp_error( $section_id ) && ! get_term_meta( $section_id, Section_Taxonomy::ORDER_META, true ) ) {
						update_term_meta( $section_id, Section_Taxonomy::ORDER_META, 1000 + $positions[ $source_id ] );
					}
				}

				if ( $section_id && ! is_wp_error( $section_id ) ) {
					$section_ids[] = $section_id;
				}
			}

			if ( $this->copy_article( $source_id, $kb_id, $positions[ $source_id ], $section_ids ) ) {
				++$copied;
			}
		}

		return $copied;
	}

	/**
	 * Load source posts, terms, and their relations.
	 *
	 * @return void
	 */
	private function load() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The source post type and taxonomies may not be registered.
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_parent, post_title, TRIM(post_content) = '' AS is_empty FROM %i
				WHERE post_type = %s AND post_status IN ('publish', 'draft', 'pending', 'private', 'future')
				ORDER BY menu_order, post_title, ID",
				$wpdb->posts,
				self::POST_TYPE
			)
		);

		foreach ( $posts as $post ) {
			$this->posts[ (int) $post->ID ] = $post;
		}

		if ( ! $this->posts ) {
			return;
		}

		$terms = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, tt.parent, tt.taxonomy, tt.description, CAST( COALESCE( m.meta_value, '999999' ) AS UNSIGNED ) AS position
				FROM %i AS t INNER JOIN %i AS tt ON tt.term_id = t.term_id
				LEFT JOIN %i AS m ON m.term_id = t.term_id AND m.meta_key = 'doc_category_order'
				WHERE tt.taxonomy IN ('doc_category', 'doc_tag', 'knowledge_base')
				ORDER BY position, t.name",
				$wpdb->terms,
				$wpdb->term_taxonomy,
				$wpdb->termmeta
			)
		);

		foreach ( $terms as $term ) {
			$this->terms[ $term->taxonomy ][ (int) $term->term_id ] = $term;
		}

		$relations = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tr.object_id, tt.term_id, tt.taxonomy
				FROM %i AS tr INNER JOIN %i AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE tt.taxonomy IN ('doc_category', 'doc_tag', 'knowledge_base')",
				$wpdb->term_relationships,
				$wpdb->term_taxonomy
			)
		);
		// phpcs:enable

		foreach ( $relations as $relation ) {
			$this->post_terms[ $relation->taxonomy ][ (int) $relation->object_id ][] = (int) $relation->term_id;
		}
	}

	/**
	 * Whether the content is organized by categories, as BetterDocs does.
	 *
	 * @return bool
	 */
	private function uses_categories() {
		return (bool) array_intersect_key( $this->post_terms['doc_category'] ?? array(), $this->posts );
	}

	/**
	 * Plan categorized content: one project per knowledge base.
	 *
	 * @return void
	 */
	private function plan_categories() {
		$categories = $this->terms['doc_category'] ?? array();
		$ordered    = array();

		foreach ( $this->sorted_categories( 0 ) as $category_id ) {
			$members = array();

			foreach ( $this->post_terms['doc_category'] as $post_id => $term_ids ) {
				if ( in_array( $category_id, $term_ids, true ) ) {
					$members[] = $post_id;
				}
			}

			// BetterDocs stores a manual order as a list of post IDs.
			preg_match_all( '/\d+/', maybe_serialize( get_term_meta( $category_id, '_docs_order', true ) ), $matches );
			$manual  = array_intersect( array_map( 'intval', $matches[0] ), $members );
			$members = array_intersect( array_keys( $this->posts ), $members );
			$ordered = array_merge( $ordered, $manual, $members );
		}

		foreach ( array_unique( array_merge( $ordered, array_keys( $this->posts ) ) ) as $post_id ) {
			$kb_id = $this->post_terms['knowledge_base'][ $post_id ][0] ?? 0;
			$kb    = $this->terms['knowledge_base'][ $kb_id ] ?? null;
			$paths = array();

			foreach ( $this->post_terms['doc_category'][ $post_id ] ?? array() as $category_id ) {
				$path  = array();
				$id    = $category_id;
				$depth = 0;

				// The depth check stops at a broken parent loop.
				while ( isset( $categories[ $id ] ) && $depth < 20 ) {
					array_unshift( $path, $categories[ $id ]->name );
					$id = (int) $categories[ $id ]->parent;
					++$depth;
				}

				if ( $path ) {
					$paths[] = array_slice( $path, 0, 3 );
				}
			}

			$this->plan[ $post_id ] = array(
				'project' => $kb ? 'term:' . $kb_id : 'default',
				'title'   => $kb ? $kb->name : '',
				'paths'   => $paths,
			);
		}
	}

	/**
	 * Category IDs from top to bottom, each followed by its children.
	 *
	 * @param int $parent_id Parent category ID.
	 * @param int $depth     Current depth, which stops a broken parent loop.
	 * @return int[]
	 */
	private function sorted_categories( $parent_id, $depth = 0 ) {
		$ids = array();

		foreach ( $this->terms['doc_category'] ?? array() as $term_id => $term ) {
			if ( (int) $term->parent === $parent_id && $depth < 20 ) {
				$ids = array_merge( $ids, array( $term_id ), $this->sorted_categories( $term_id, $depth + 1 ) );
			}
		}

		return $ids;
	}

	/**
	 * Plan nested content: top posts are projects, posts with children sections.
	 *
	 * @return void
	 */
	private function plan_tree() {
		$children = array();

		foreach ( $this->posts as $post_id => $post ) {
			$parent                = (int) $post->post_parent;
			$children[ $parent ][] = $post_id;
		}

		foreach ( $this->posts as $post_id => $post ) {
			if ( isset( $this->posts[ (int) $post->post_parent ] ) ) {
				continue;
			}

			if ( empty( $children[ $post_id ] ) ) {
				$this->plan_node( $post_id, array(), $children, 'default', '' );
				continue;
			}

			foreach ( $children[ $post_id ] as $child_id ) {
				$this->plan_node( $child_id, array(), $children, 'post:' . $post_id, $post->post_title );
			}
		}
	}

	/**
	 * Plan one nested post and everything below it.
	 *
	 * A post with children becomes a section. Its own text, if any, becomes the
	 * first article there, so nothing written is lost.
	 *
	 * @param int               $post_id  Source post ID.
	 * @param string[]          $path     Section path of the parent.
	 * @param array<int, int[]> $children Child IDs by parent.
	 * @param string            $project  Project key.
	 * @param string            $title    Project title.
	 * @return void
	 */
	private function plan_node( $post_id, $path, $children, $project, $title ) {
		$post = $this->posts[ $post_id ];

		if ( ! empty( $children[ $post_id ] ) && count( $path ) < 3 ) {
			$path[] = $post->post_title;
		}

		if ( ! $post->is_empty ) {
			$this->plan[ $post_id ] = array(
				'project' => $project,
				'title'   => $title,
				'paths'   => $path ? array( $path ) : array(),
			);
		}

		foreach ( $children[ $post_id ] ?? array() as $child_id ) {
			$this->plan_node( $child_id, $path, $children, $project, $title );
		}
	}

	/**
	 * Planned articles that have not been copied yet.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function pending() {
		return array_diff_key( $this->plan, $this->copies( Article_Post_Type::POST_TYPE ) );
	}

	/**
	 * Existing copies: source reference to post ID.
	 *
	 * @param string $post_type Post type of the copies.
	 * @return array<int|string, int>
	 */
	private function copies( $post_type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value, p.ID FROM %i AS pm INNER JOIN %i AS p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status <> 'trash'",
				$wpdb->postmeta,
				$wpdb->posts,
				self::SOURCE_META,
				$post_type
			)
		);

		return array_map( 'intval', wp_list_pluck( $rows, 'ID', 'meta_value' ) );
	}

	/**
	 * Find or create the project for a source key.
	 *
	 * Projects start as drafts, so nothing is public before it was reviewed.
	 *
	 * @param string $key   Source key.
	 * @param string $title Title, or an empty string for the default project.
	 * @return int Project ID, or 0 on failure.
	 */
	private function ensure_project( $key, $title ) {
		$existing = $this->copies( KB_Post_Type::POST_TYPE );

		if ( isset( $existing[ $key ] ) ) {
			return $existing[ $key ];
		}

		$source  = str_starts_with( $key, 'post:' ) ? get_post( (int) substr( $key, 5 ) ) : null;
		$content = $source ? $source->post_content : '';

		if ( str_starts_with( $key, 'term:' ) ) {
			$content = $this->terms['knowledge_base'][ (int) substr( $key, 5 ) ]->description;
		}

		$kb_id = wp_insert_post(
			wp_slash(
				array(
					'meta_input'   => array( self::SOURCE_META => $key ),
					'post_content' => wp_kses_post( $content ),
					'post_status'  => 'draft',
					'post_title'   => '' !== $title ? $title : __( 'Documentation', 'itsmanzur-docs' ),
					'post_type'    => KB_Post_Type::POST_TYPE,
				)
			)
		);

		if ( $kb_id && $source ) {
			$this->remember_path( $source, $kb_id );
		}

		return $kb_id;
	}

	/**
	 * Copy one article.
	 *
	 * @param int   $source_id   Source post ID.
	 * @param int   $kb_id       Target project ID.
	 * @param int   $position    Position in the project.
	 * @param int[] $section_ids Target sections.
	 * @return bool
	 */
	private function copy_article( $source_id, $kb_id, $position, $section_ids ) {
		$source  = get_post( $source_id );
		$copy    = array(
			'menu_order'    => $position,
			'meta_input'    => array(
				'_itsdz_kb_id'    => $kb_id,
				self::SOURCE_META => (string) $source_id,
			),
			'post_author'   => $source->post_author,
			'post_content'  => $source->post_content,
			'post_date'     => $source->post_date,
			'post_excerpt'  => $source->post_excerpt,
			'post_name'     => $source->post_name,
			'post_password' => $source->post_password,
			'post_status'   => 'publish' === $source->post_status ? 'publish' : 'draft',
			'post_title'    => $source->post_title,
			'post_type'     => Article_Post_Type::POST_TYPE,
		);
		$post_id = wp_insert_post( wp_slash( $copy ) );

		if ( ! $post_id ) {
			return false;
		}

		wp_set_object_terms( $post_id, $section_ids, Section_Taxonomy::TAXONOMY );

		$tags = array();

		foreach ( $this->post_terms['doc_tag'][ $source_id ] ?? array() as $tag_id ) {
			$tags[] = $this->terms['doc_tag'][ $tag_id ]->name;
		}

		wp_set_object_terms( $post_id, wp_slash( $tags ), 'itsdz_tag' );

		if ( has_post_thumbnail( $source ) ) {
			set_post_thumbnail( $post_id, get_post_thumbnail_id( $source ) );
		}

		$this->remember_path( $source, $post_id );

		return true;
	}

	/**
	 * Store the original's address so its links keep working later.
	 *
	 * Only known while the other plugin is active and its URLs are registered.
	 *
	 * @param \WP_Post $source  Original post.
	 * @param int      $copy_id Copied post ID.
	 * @return void
	 */
	private function remember_path( $source, $copy_id ) {
		if ( ! post_type_exists( self::POST_TYPE ) || 'publish' !== $source->post_status ) {
			return;
		}

		$path = self::normalize_path( (string) get_permalink( $source ) );

		if ( '' !== $path ) {
			update_post_meta( $copy_id, self::PATH_META, wp_slash( $path ) );
		}
	}

	/**
	 * Find the copy that replaced an old address.
	 *
	 * @param string $url Requested URL or path.
	 * @return int Post ID, or 0.
	 */
	public static function find_by_path( $url ) {
		global $wpdb;

		$path = self::normalize_path( $url );

		if ( '' === $path ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs only for requests that would be a 404.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key = %s AND meta_value = %s LIMIT 1', $wpdb->postmeta, self::PATH_META, $path ) );
	}

	/**
	 * Reduce a URL to a comparable path.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	private static function normalize_path( $url ) {
		return trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' );
	}
}
