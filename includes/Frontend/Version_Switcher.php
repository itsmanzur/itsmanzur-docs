<?php
/**
 * Documentation version switcher.
 *
 * @package ItsDZ\Doczur\Frontend
 */

namespace ItsDZ\Doczur\Frontend;

use ItsDZ\Doczur\Core\Service;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use ItsDZ\Doczur\Taxonomies\Section_Taxonomy;
use ItsDZ\Doczur\Taxonomies\Version_Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Shows one version of a project at a time.
 *
 * An article without a version belongs to all of them. The chosen version is
 * part of the address, never a cookie, so page caches keep working.
 */
final class Version_Switcher implements Service {
	/**
	 * Query argument with the version slug.
	 */
	const QUERY_ARG = 'itsdz_v';

	/**
	 * Project meta with the default version, or 0 for the newest.
	 */
	const DEFAULT_META = '_itsdz_kb_active_version';

	/**
	 * Versions of the current project, newest first.
	 *
	 * @var \WP_Term[]
	 */
	private static $versions = array();

	/**
	 * Version being read.
	 *
	 * @var \WP_Term|null
	 */
	private static $current = null;

	/**
	 * Version shown when none was chosen.
	 *
	 * @var \WP_Term|null
	 */
	private static $default = null;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		// After Template_Loader has turned away visitors without access.
		add_action( 'template_redirect', array( $this, 'detect' ), 2 );
	}

	/**
	 * Work out the version of the current documentation page.
	 *
	 * @return void
	 */
	public function detect() {
		self::$versions = array();
		self::$current  = null;
		self::$default  = null;
		Documentation::use_version( 0 );

		$object = get_queried_object();
		$kb     = null;

		if ( is_singular( KB_Post_Type::POST_TYPE ) ) {
			$kb = $object;
		} elseif ( is_singular( Article_Post_Type::POST_TYPE ) ) {
			$kb = Documentation::get_article_kb( $object->ID );
		} elseif ( is_tax( Section_Taxonomy::TAXONOMY ) ) {
			$kb = Documentation::get_section_kb( $object->term_id );
		}

		if ( ! $kb ) {
			return;
		}

		$versions = self::get_versions( $kb->ID );

		if ( count( $versions ) < 2 ) {
			return;
		}

		$default_id = absint( get_post_meta( $kb->ID, self::DEFAULT_META, true ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selects what to display.
		$slug  = isset( $_GET[ self::QUERY_ARG ] ) ? sanitize_title( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : '';
		$slugs = array_column( $versions, null, 'slug' );

		self::$versions = array_values( $versions );
		self::$default  = $versions[ $default_id ] ?? self::$versions[0];
		self::$current  = ( $object instanceof \WP_Post ? self::article_version( $object->ID ) : null ) ?? $slugs[ $slug ] ?? self::$default;

		Documentation::use_version( self::$current->term_id );
	}

	/**
	 * Versions used by published articles of a project, newest first.
	 *
	 * @param int $kb_id Project ID.
	 * @return array<int, \WP_Term> Keyed by term ID.
	 */
	public static function get_versions( $kb_id ) {
		$versions = array();

		foreach ( Documentation::get_articles( $kb_id ) as $article ) {
			$version = self::article_version( $article->ID );

			if ( $version ) {
				$versions[ $version->term_id ] = $version;
			}
		}

		uasort(
			$versions,
			static function ( $left, $right ) {
				return strnatcasecmp( $right->name, $left->name );
			}
		);

		return $versions;
	}

	/**
	 * Version an article is limited to.
	 *
	 * @param int $article_id Article ID.
	 * @return \WP_Term|null
	 */
	public static function article_version( $article_id ) {
		$terms = get_the_terms( $article_id, Version_Taxonomy::TAXONOMY );

		return is_array( $terms ) ? reset( $terms ) : null;
	}

	/**
	 * ID of the version being read, or 0 when the project has no versions.
	 *
	 * @return int
	 */
	public static function current_id() {
		return self::$current ? self::$current->term_id : 0;
	}

	/**
	 * Default version when an older or newer one is being read.
	 *
	 * @return \WP_Term|null
	 */
	public static function other_default() {
		return self::$current && self::$current->term_id !== self::$default->term_id ? self::$default : null;
	}

	/**
	 * Entries for the switcher menu.
	 *
	 * @param \WP_Post $kb Current project.
	 * @return array<int, array{id: int, name: string, url: string, current: bool}>
	 */
	public static function menu( $kb ) {
		$items = array();

		foreach ( self::$versions as $version ) {
			$items[] = array(
				'id'      => $version->term_id,
				'name'    => $version->name,
				'url'     => self::url( $kb, $version ),
				'current' => self::current_id() === $version->term_id,
			);
		}

		return $items;
	}

	/**
	 * Address of the current page in another version.
	 *
	 * An article leads to the article with the same title there, and to the
	 * project page when the other version has none.
	 *
	 * @param \WP_Post $kb      Current project.
	 * @param \WP_Term $version Target version.
	 * @return string
	 */
	public static function url( $kb, $version ) {
		$object = get_queried_object();
		$url    = (string) get_permalink( $kb );

		if ( $object instanceof \WP_Term ) {
			$url = (string) get_term_link( $object );
		} elseif ( is_singular( Article_Post_Type::POST_TYPE ) ) {
			if ( ! self::article_version( $object->ID ) ) {
				$url = (string) get_permalink( $object );
			} else {
				foreach ( Documentation::get_all_articles( $kb->ID ) as $article ) {
					$candidate = self::article_version( $article->ID );

					if ( $candidate && $candidate->term_id === $version->term_id && 0 === strcasecmp( $article->post_title, $object->post_title ) ) {
						return self::clean( (string) get_permalink( $article ) );
					}
				}
			}
		}

		$url = self::clean( $url );

		return $version->term_id === self::$default->term_id ? $url : add_query_arg( self::QUERY_ARG, $version->slug, $url );
	}

	/**
	 * Keep the chosen version while the visitor follows links on the page.
	 *
	 * Called after the document head was printed, so canonical addresses and
	 * structured data stay free of the argument.
	 *
	 * @return void
	 */
	public static function keep_in_links() {
		if ( ! self::other_default() ) {
			return;
		}

		add_filter(
			'post_type_link',
			static function ( $url, $post ) {
				$is_shared = KB_Post_Type::POST_TYPE === $post->post_type || ( Article_Post_Type::POST_TYPE === $post->post_type && ! self::article_version( $post->ID ) );

				return $is_shared ? add_query_arg( self::QUERY_ARG, self::$current->slug, $url ) : $url;
			},
			10,
			2
		);
		add_filter(
			'term_link',
			static function ( $url, $term, $taxonomy ) {
				return Section_Taxonomy::TAXONOMY === $taxonomy ? add_query_arg( self::QUERY_ARG, self::$current->slug, $url ) : $url;
			},
			10,
			3
		);
	}

	/**
	 * Remove the version argument from an address.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function clean( $url ) {
		return remove_query_arg( self::QUERY_ARG, $url );
	}
}
