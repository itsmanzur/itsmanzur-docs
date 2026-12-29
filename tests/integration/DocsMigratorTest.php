<?php
/**
 * Migration tests for other documentation plugins.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\Import\Docs_Migrator;

/**
 * Proves content from both storage layouts is copied completely and once.
 */
final class DocsMigratorTest extends \WP_UnitTestCase {
	/**
	 * Create a source post.
	 *
	 * @param string $title  Title.
	 * @param int    $parent Parent ID.
	 * @param array  $args   Extra fields.
	 * @return int
	 */
	private function doc( $title, $parent = 0, $args = array() ) {
		return self::factory()->post->create(
			$args + array(
				'post_type'    => 'docs',
				'post_title'   => $title,
				'post_parent'  => $parent,
				'post_content' => "Text of {$title}",
			)
		);
	}

	/**
	 * Titles by section for a copied project.
	 *
	 * @param string $title Project title.
	 * @return array<string, string[]>
	 */
	private function outline( $title ) {
		$kb     = current(
			get_posts(
				array(
					'post_type'   => 'itsdz_kb',
					'title'       => $title,
					'post_status' => 'any',
				)
			)
		);
		$result = array();

		foreach ( Documentation::get_groups( $kb->ID ) as $group ) {
			$result[ $group['term'] ? $group['term']->name : '' ] = wp_list_pluck( $group['articles'], 'post_title' );
		}

		return $result;
	}

	/**
	 * Nested weDocs and EazyDocs content keeps its projects and sections.
	 *
	 * @return void
	 */
	public function test_nested_docs_are_copied() {
		register_post_type(
			'docs',
			array(
				'public'       => true,
				'hierarchical' => true,
				'rewrite'      => array( 'slug' => 'docs' ),
			)
		);
		$guide = $this->doc( 'User guide' );
		$setup = $this->doc( 'Setup', $guide, array( 'post_content' => '' ) );
		$this->doc( 'Second', $setup, array( 'menu_order' => 2 ) );
		$first = $this->doc(
			'First \\d "quoted"',
			$setup,
			array(
				'menu_order'   => 1,
				'post_content' => wp_slash( 'Path C:\\new' ),
				'post_title'   => wp_slash( 'First \\d "quoted"' ),
			)
		);
		$this->doc(
			'Unfinished',
			$setup,
			array(
				'menu_order'  => 3,
				'post_status' => 'pending',
			)
		);
		$this->doc( 'Loose page', $guide );
		$this->doc( 'Empty section', $guide, array( 'post_content' => ' ' ) );
		$advanced = $this->doc( 'Advanced', $guide, array( 'menu_order' => 9 ) );
		$this->doc( 'Hooks', $advanced );

		$migrator = new Docs_Migrator();
		$this->assertSame(
			array(
				'source'    => 'weDocs / EazyDocs',
				'total'     => 6,
				'remaining' => 6,
			),
			$migrator->status()
		);

		$this->assertSame( 4, $migrator->run( 4 ) );
		$this->assertSame( 2, ( new Docs_Migrator() )->status()['remaining'] );
		( new Docs_Migrator() )->run( 25 );
		( new Docs_Migrator() )->run( 25 );

		$this->assertSame(
			array(
				'Setup'    => array( 'First \\d "quoted"', 'Second' ),
				'Advanced' => array( 'Advanced', 'Hooks' ),
				''         => array( 'Loose page' ),
			),
			$this->outline( 'User guide' )
		);

		$copies = get_posts(
			array(
				'post_type'   => 'itsdz_doc',
				'post_status' => 'any',
				'numberposts' => -1,
			)
		);
		$this->assertCount( 6, $copies );
		$this->assertSame( array( 'draft' ), array_values( wp_list_pluck( wp_list_filter( $copies, array( 'post_title' => 'Unfinished' ) ), 'post_status' ) ) );

		// Projects wait for review, and the source is untouched.
		$this->assertCount(
			1,
			get_posts(
				array(
					'post_type'   => 'itsdz_kb',
					'post_status' => 'draft',
				)
			)
		);
		$this->assertSame( 'publish', get_post_status( $first ) );

		$copy = current( wp_list_filter( $copies, array( 'post_title' => 'First \\d "quoted"' ) ) );
		$this->assertSame( 'Path C:\\new', $copy->post_content );

		unregister_post_type( 'docs' );
	}

	/**
	 * BetterDocs content keeps knowledge bases, categories, and manual order.
	 *
	 * Runs with the other plugin inactive, so nothing is registered.
	 *
	 * @return void
	 */
	public function test_categorized_docs_are_copied() {
		foreach ( array( 'doc_category', 'doc_tag', 'knowledge_base' ) as $taxonomy ) {
			register_taxonomy( $taxonomy, 'docs', array( 'hierarchical' => 'doc_tag' !== $taxonomy ) );
		}

		$kb     = self::factory()->term->create(
			array(
				'taxonomy'    => 'knowledge_base',
				'name'        => 'Store help',
				'description' => 'All about the store',
			)
		);
		$parent = self::factory()->term->create(
			array(
				'taxonomy' => 'doc_category',
				'name'     => 'Orders',
			)
		);
		$child  = self::factory()->term->create(
			array(
				'taxonomy' => 'doc_category',
				'name'     => 'Refunds',
				'parent'   => $parent,
			)
		);
		$a      = $this->doc( 'A' );
		$b      = $this->doc( 'B' );
		$c      = $this->doc( 'C' );
		$d      = $this->doc( 'No category' );

		foreach ( array( $a, $b, $c ) as $post_id ) {
			wp_set_object_terms( $post_id, $kb, 'knowledge_base' );
		}
		wp_set_object_terms( $a, $parent, 'doc_category' );
		wp_set_object_terms( $b, $parent, 'doc_category' );
		wp_set_object_terms( $c, $child, 'doc_category' );
		wp_set_object_terms( $a, 'billing', 'doc_tag' );
		update_term_meta( $parent, '_docs_order', "{$b},{$a}" );

		foreach ( array( 'doc_category', 'doc_tag', 'knowledge_base' ) as $taxonomy ) {
			unregister_taxonomy( $taxonomy );
		}

		$migrator = new Docs_Migrator();
		$this->assertSame( 'BetterDocs', $migrator->status()['source'] );
		$migrator->run( 25 );

		$this->assertSame(
			array(
				'Orders'  => array( 'B', 'A' ),
				'Refunds' => array( 'C' ),
			),
			$this->outline( 'Store help' )
		);
		$this->assertSame( array( '' => array( 'No category' ) ), $this->outline( 'Documentation' ) );
		$this->assertSame( 'Orders', get_term( get_term_by( 'name', 'Refunds', 'itsdz_section' )->parent )->name );

		$copy = current(
			get_posts(
				array(
					'post_type' => 'itsdz_doc',
					'title'     => 'A',
				)
			)
		);
		$this->assertSame( array( 'billing' ), wp_get_object_terms( $copy->ID, 'itsdz_tag', array( 'fields' => 'names' ) ) );
		unset( $d );
	}

	/**
	 * Old addresses lead to the copy.
	 *
	 * @return void
	 */
	public function test_old_paths_are_remembered() {
		$this->set_permalink_structure( '/%postname%/' );
		register_post_type(
			'docs',
			array(
				'public'       => true,
				'hierarchical' => true,
				'rewrite'      => array( 'slug' => 'help' ),
			)
		);
		$guide = $this->doc( 'Guide', 0, array( 'post_name' => 'guide' ) );
		$page  = $this->doc( 'Page', $guide, array( 'post_name' => 'page' ) );
		$url   = get_permalink( $page );
		( new Docs_Migrator() )->run( 25 );
		unregister_post_type( 'docs' );

		$this->assertSame( 'Page', get_the_title( Docs_Migrator::find_by_path( $url . '?utm=1' ) ) );
		$this->assertSame( 0, Docs_Migrator::find_by_path( '/help/other/' ) );
		$this->assertSame( 0, Docs_Migrator::find_by_path( '/' ) );
	}
}
