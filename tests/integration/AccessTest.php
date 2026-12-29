<?php
/**
 * Restricted project and manager role tests.
 *
 * @package ItsDZ\Doczur\Tests\Integration
 */

namespace ItsDZ\Doczur\Tests\Integration;

use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\Frontend\Llms_Txt;
use ItsDZ\Doczur\Search\Search_Service;
use ItsDZ\Doczur\Security\Capabilities;
use ItsDZ\Doczur\Security\KB_Access;

/**
 * Proves restricted projects reach their audience and nobody else.
 */
final class AccessTest extends \WP_UnitTestCase {
	/**
	 * Restricted project ID.
	 *
	 * @var int
	 */
	private $kb_id;

	/**
	 * Article ID in the restricted project.
	 *
	 * @var int
	 */
	private $article_id;

	/**
	 * Create a project for editors with one article.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->kb_id = self::factory()->post->create(
			array(
				'post_type'  => 'itsdz_kb',
				'post_title' => 'Staff handbook',
			)
		);
		update_post_meta( $this->kb_id, KB_Access::META_KEY, 'roles:editor' );
		$this->article_id = self::factory()->post->create(
			array(
				'post_type'  => 'itsdz_doc',
				'post_title' => 'Payroll steps',
				'meta_input' => array( '_itsdz_kb_id' => $this->kb_id ),
			)
		);
	}

	/**
	 * Sign in as a new user with a role, or sign out.
	 *
	 * @param string $role Role slug, or an empty string.
	 * @return void
	 */
	private function become( $role ) {
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
	}

	/**
	 * What the current user can reach on each surface.
	 *
	 * @return array<string, bool>
	 */
	private function surfaces() {
		$rest  = static function ( $route, $params = array() ) {
			$request = new \WP_REST_Request( 'GET', $route );
			$request->set_query_params( $params );
			return rest_do_request( $request );
		};
		$query = static function ( $args ) {
			return ( new \WP_Query(
				$args + array(
					'post_status' => 'publish',
					'fields'      => 'ids',
				)
			) )->posts;
		};

		return array(
			'project'       => null !== Documentation::get_kb( $this->kb_id ),
			'default'       => in_array( $this->kb_id, wp_list_pluck( Documentation::get_published_kbs(), 'ID' ), true ),
			'search'        => is_array( ( new Search_Service() )->search( $this->kb_id, 'payroll' ) ),
			'rest_project'  => 200 === $rest( '/wp/v2/itsdz_kb/' . $this->kb_id )->get_status(),
			'rest_article'  => 200 === $rest( '/wp/v2/itsdz_doc/' . $this->article_id )->get_status(),
			'rest_projects' => array() !== $rest( '/wp/v2/itsdz_kb', array( 'include' => array( $this->kb_id ) ) )->get_data(),
			'rest_articles' => array() !== $rest( '/wp/v2/itsdz_doc', array( 'include' => array( $this->article_id ) ) )->get_data(),
			'site_search'   => in_array(
				$this->article_id,
				$query(
					array(
						's'         => 'Payroll',
						'post_type' => 'any',
					)
				),
				true
			),
			'site_search_2' => in_array(
				$this->kb_id,
				$query(
					array(
						's'         => 'Staff',
						'post_type' => 'any',
					)
				),
				true
			),
			'oembed'        => 0 !== apply_filters( 'oembed_request_post_id', $this->article_id, '' ) && 0 !== apply_filters( 'oembed_request_post_id', $this->kb_id, '' ),
			'shortcode'     => str_contains( do_shortcode( "[nirdeshio_docs_list kb_id={$this->kb_id}][nirdeshio_popular_docs kb_id={$this->kb_id}][nirdeshio_docs kb_id={$this->kb_id}]" ), 'Payroll' ),
		);
	}

	/**
	 * Every surface agrees on who the audience is.
	 *
	 * @return void
	 */
	public function test_role_restricted_project_reaches_only_its_audience() {
		foreach ( array(
			''              => false,
			'subscriber'    => false,
			'author'        => false,
			'editor'        => true,
			'administrator' => true,
		) as $role => $allowed ) {
			$this->become( $role );

			foreach ( $this->surfaces() as $surface => $visible ) {
				$this->assertSame( $allowed, $visible, "{$surface} as '{$role}'" );
			}
		}
	}

	/**
	 * Any signed-in user reads a members project.
	 *
	 * @return void
	 */
	public function test_members_project_needs_a_login() {
		update_post_meta( $this->kb_id, KB_Access::META_KEY, 'members' );

		$this->become( '' );
		$this->assertNotContains( true, $this->surfaces() );

		$this->become( 'subscriber' );
		$this->assertNotContains( false, $this->surfaces() );
	}

	/**
	 * The public llms.txt never lists a restricted project, whoever builds it.
	 *
	 * @return void
	 */
	public function test_llms_txt_lists_public_projects_only() {
		$this->become( 'administrator' );
		$this->assertStringNotContainsString( 'Staff handbook', ( new Llms_Txt() )->get_document( 'full' ) );

		update_post_meta( $this->kb_id, KB_Access::META_KEY, 'public' );
		$this->assertStringContainsString( 'Payroll steps', ( new Llms_Txt() )->get_document( 'full' ) );

		update_post_meta( $this->kb_id, KB_Access::META_KEY, 'members' );
		$this->assertStringNotContainsString( 'Payroll steps', ( new Llms_Txt() )->get_document( 'full' ) );
	}

	/**
	 * Guests are sent to the login page and back.
	 *
	 * @return void
	 */
	public function test_guests_are_offered_the_login_page() {
		$this->become( '' );

		foreach ( array( $this->kb_id, $this->article_id ) as $post_id ) {
			$target   = '';
			$redirect = static function ( $location ) use ( &$target ) {
				$target = $location;
				throw new \RuntimeException( 'redirected' );
			};
			add_filter( 'wp_redirect', $redirect );

			try {
				$this->go_to( get_permalink( $post_id ) );
				( new \ItsDZ\Doczur\Frontend\Template_Loader() )->guard_content();
			} catch ( \RuntimeException $caught ) {
				$this->assertSame( wp_login_url( get_permalink( $post_id ) ), $target );
			}

			remove_filter( 'wp_redirect', $redirect );
			$this->assertNotSame( '', $target );
		}

		// Signed in but not in the audience: nothing to log in to, so a 404.
		$this->become( 'author' );
		$this->go_to( get_permalink( $this->article_id ) );
		( new \ItsDZ\Doczur\Frontend\Template_Loader() )->guard_content();
		$this->assertTrue( is_404() );
		$this->assertNull( $GLOBALS['wp_query']->post );
	}

	/**
	 * Unknown rules and roles are cleaned; an empty list stays closed.
	 *
	 * @return void
	 */
	public function test_rules_are_sanitized() {
		$this->assertSame( 'roles:editor', KB_Access::sanitize( 'roles:editor,nobody,<b>' ) );
		$this->assertSame( 'roles:', KB_Access::sanitize( 'roles:nobody' ) );
		$this->assertSame( 'public', KB_Access::sanitize( array( 'x' ) ) );

		update_post_meta( $this->kb_id, KB_Access::META_KEY, 'roles:' );
		$this->become( 'editor' );
		$this->assertFalse( KB_Access::can_view( $this->kb_id ) );
	}

	/**
	 * Only site administrators decide who manages documentation.
	 *
	 * @return void
	 */
	public function test_manager_roles_are_set_by_site_administrators() {
		$save = static function ( $params ) {
			$request = new \WP_REST_Request( 'PUT', '/itsdz/v1/settings' );
			$request->set_body_params( $params );
			return rest_do_request( $request )->get_status();
		};

		$this->become( 'editor' );
		$this->assertSame( 403, $save( array( 'show_powered_by' => false ) ) );

		$this->become( 'administrator' );
		$this->assertSame( 200, $save( array( 'manager_roles' => array( 'editor', 'subscriber' ) ) ) );
		$this->assertTrue( get_role( 'editor' )->has_cap( Capabilities::MANAGE_DOCS ) );
		$this->assertTrue( get_role( 'administrator' )->has_cap( Capabilities::MANAGE_DOCS ) );
		$this->assertFalse( get_role( 'subscriber' )->has_cap( Capabilities::MANAGE_DOCS ) );

		$this->become( 'editor' );
		$this->assertSame( 200, $save( array( 'show_powered_by' => false ) ) );
		$this->assertSame( 403, $save( array( 'manager_roles' => array( 'editor', 'author' ) ) ) );
		$this->assertSame( 403, $save( array( 'delete_data_on_uninstall' => true ) ) );

		Capabilities::set_manager_roles( array() );
		$this->assertFalse( get_role( 'editor' )->has_cap( Capabilities::MANAGE_DOCS ) );
	}
}
