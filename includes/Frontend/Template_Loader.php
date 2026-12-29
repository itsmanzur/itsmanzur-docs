<?php
/**
 * Public documentation template loader.
 *
 * @package ItsDZ\Doczur\Frontend
 */

namespace ItsDZ\Doczur\Frontend;

use ItsDZ\Doczur\Core\Service;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use ItsDZ\Doczur\Security\KB_Access;
use ItsDZ\Doczur\Taxonomies\Section_Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Routes public documentation requests to theme-independent templates.
 */
final class Template_Loader implements Service {
	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'guard_content' ), 1 );
		add_filter( 'template_include', array( $this, 'select_template' ), 99 );
		add_filter( 'document_title_parts', array( $this, 'document_title' ) );
		add_filter( 'the_content', array( $this, 'inject_lazy_images' ) );
		add_action( 'wp_head', array( $this, 'inject_schema_org_jsonld' ) );
	}

	/**
	 * Print Schema.org data for articles and sections.
	 *
	 * @return void
	 */
	public function inject_schema_org_jsonld() {
		$object = get_queried_object();
		$graph  = array();

		if ( is_singular( Article_Post_Type::POST_TYPE ) && $object instanceof \WP_Post ) {
			$author_name = get_the_author_meta( 'display_name', (int) $object->post_author );
			$site_name   = $this->plain_text( get_bloginfo( 'name' ) );
			$sections    = get_the_terms( $object, Section_Taxonomy::TAXONOMY );
			$graph[]     = array(
				'@type'            => 'TechArticle',
				'headline'         => $this->plain_text( get_the_title( $object ) ),
				'description'      => $this->plain_text( get_the_excerpt( $object ) ),
				'datePublished'    => get_the_date( 'c', $object ),
				'dateModified'     => get_the_modified_date( 'c', $object ),
				'mainEntityOfPage' => get_permalink( $object ),
				'author'           => array(
					'@type' => 'Person',
					'name'  => $author_name ? $author_name : $site_name,
				),
				'publisher'        => array(
					'@type' => 'Organization',
					'name'  => $site_name,
				),
			);
			$graph[]     = $this->breadcrumbs( Documentation::get_article_kb( $object->ID ), is_array( $sections ) ? reset( $sections ) : null, $object );
		} elseif ( is_tax( Section_Taxonomy::TAXONOMY ) ) {
			$graph[] = $this->breadcrumbs( Documentation::get_section_kb( $object->term_id ), $object );
		}

		/**
		 * Filter the structured data printed on documentation pages.
		 *
		 * Return an empty array when an SEO plugin already covers them.
		 *
		 * @param array<int, array<string, mixed>> $graph Schema.org items.
		 */
		$graph = array_values( array_filter( (array) apply_filters( 'itsdz_schema', $graph ) ) );

		if ( ! $graph ) {
			return;
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Slashes and angle brackets are escaped by the encoder.
		echo '<script type="application/ld+json">' . (string) wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
	}

	/**
	 * Build the breadcrumb trail shown on the page.
	 *
	 * @param \WP_Post|null $kb      Project.
	 * @param \WP_Term|null $section Innermost section.
	 * @param \WP_Post|null $article Article.
	 * @return array<string, mixed>
	 */
	private function breadcrumbs( $kb, $section = null, $article = null ) {
		if ( ! $kb ) {
			return array();
		}

		$trail = array( array( get_the_title( $kb ), get_permalink( $kb ) ) );

		if ( $section ) {
			foreach ( array_reverse( get_ancestors( $section->term_id, Section_Taxonomy::TAXONOMY, 'taxonomy' ) ) as $ancestor_id ) {
				$trail[] = array( get_term( $ancestor_id )->name, get_term_link( $ancestor_id ) );
			}

			$trail[] = array( $section->name, get_term_link( $section ) );
		}

		if ( $article ) {
			$trail[] = array( get_the_title( $article ), get_permalink( $article ) );
		}

		$items = array();

		foreach ( $trail as $index => $entry ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => $this->plain_text( $entry[0] ),
				'item'     => $entry[1],
			);
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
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
	 * Stop visitors from opening content whose project they may not read.
	 *
	 * @return void
	 */
	public function guard_content() {
		$post_id = get_queried_object_id();

		if ( is_tax( Section_Taxonomy::TAXONOMY ) ) {
			$kb    = Documentation::get_section_kb( $post_id );
			$kb_id = $kb ? $kb->ID : 0;
		} elseif ( is_singular( KB_Post_Type::POST_TYPE ) ) {
			$kb_id = $post_id;
		} elseif ( is_singular( Article_Post_Type::POST_TYPE ) ) {
			$kb_id = absint( get_post_meta( $post_id, '_itsdz_kb_id', true ) );
		} else {
			return;
		}

		if ( ! KB_Access::is_public( $kb_id ) ) {
			// Page caches must never store a restricted page.
			nocache_headers();
			defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		}

		if ( is_tax() ) {
			return;
		}

		if ( KB_Access::can_view( $kb_id ) && ( is_singular( KB_Post_Type::POST_TYPE ) || Documentation::get_kb( $kb_id ) ) ) {
			return;
		}

		if ( ! is_user_logged_in() && 'publish' === get_post_status( $kb_id ) && 'publish' === get_post_status( $post_id ) ) {
			wp_safe_redirect( wp_login_url( (string) get_permalink( $post_id ) ) );
			exit;
		}

		global $wp_query;

		// Drop the article itself so no 404 template or feed can print it.
		$wp_query->posts      = array();
		$wp_query->post       = null;
		$wp_query->post_count = 0;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Select a plugin template for documentation content.
	 *
	 * @param string $template Theme template path.
	 * @return string
	 */
	public function select_template( $template ) {
		if ( is_singular( KB_Post_Type::POST_TYPE ) ) {
			return ITSDZ_PLUGIN_DIR . 'templates/kb.php';
		}

		if ( is_tax( Section_Taxonomy::TAXONOMY ) && Documentation::get_published_kb() ) {
			return ITSDZ_PLUGIN_DIR . 'templates/section.php';
		}

		if ( is_singular( Article_Post_Type::POST_TYPE ) && Documentation::get_article_kb( get_queried_object_id() ) ) {
			return ITSDZ_PLUGIN_DIR . 'templates/article.php';
		}

		return $template;
	}

	/**
	 * Give article titles useful KB context.
	 *
	 * @param array<string, string> $parts Document title parts.
	 * @return array<string, string>
	 */
	public function document_title( $parts ) {
		if ( is_singular( Article_Post_Type::POST_TYPE ) ) {
			$kb = Documentation::get_article_kb( get_queried_object_id() );

			if ( $kb ) {
				$parts['site'] = get_the_title( $kb );
			}
		}

		if ( is_tax( Section_Taxonomy::TAXONOMY ) ) {
			$kb = Documentation::get_section_kb( get_queried_object_id() );

			if ( $kb ) {
				$parts['title'] = single_term_title( '', false );
				$parts['site']  = get_the_title( $kb );
			}
		}

		return $parts;
	}

	/**
	 * Inject loading="lazy" on images inside article content.
	 *
	 * Runs only on Nirdeshio article singles so no other post types are affected.
	 * Images that already carry a loading attribute are left untouched.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function inject_lazy_images( $content ) {
		if ( ! is_singular( Article_Post_Type::POST_TYPE ) ) {
			return $content;
		}

		if ( ! str_contains( $content, '<img' ) ) {
			return $content;
		}

		return (string) preg_replace_callback(
			'/<img(?![^>]*\bloading=)[^>]*>/i',
			static function ( $matches ) {
				// Insert loading="lazy" just before the closing >.
				return substr_replace( $matches[0], ' loading="lazy"', -1, 0 );
			},
			$content
		);
	}
}
