<?php
/**
 * Versioned documentation rewrite refresh.
 *
 * @package ItsDZ\Doczur\Frontend
 */

namespace ItsDZ\Doczur\Frontend;

use ItsDZ\Doczur\Core\Service;
use ItsDZ\Doczur\Import\Docs_Migrator;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use ItsDZ\Doczur\Security\Article_Visibility;

defined( 'ABSPATH' ) || exit;

/**
 * Flushes rewrite rules once after a route schema update.
 */
final class Rewrite_Manager implements Service {
	/**
	 * Stored rewrite schema option.
	 */
	const VERSION_OPTION = 'itsdz_rewrite_version';

	/**
	 * Flag requesting a flush on the next `init`.
	 *
	 * Set when the public slug base changes. Flushing in the same request
	 * would persist the old CPT slug because register_post_type() already ran.
	 */
	const FLUSH_OPTION = 'itsdz_rewrite_flush';

	/**
	 * Current rewrite schema version.
	 *
	 * Bump this whenever a rewrite rule is added or changed so existing
	 * installs flush their rules once on the next request.
	 *
	 * 1.1.0 — added the /llms.txt and /llms-full.txt routes.
	 * 1.2.0 — slug base is read from settings; flush runs on init so the
	 *         first request after a slug change picks up the new rules.
	 * 1.3.0 — section archives follow the configured slug base.
	 * 1.4.0 — section and tag archives take priority over the project
	 *         attachment rules that answered them with a 404.
	 */
	const VERSION = '1.4.0';

	/**
	 * Option listing earlier slug bases, newest first.
	 */
	const OLD_BASES_OPTION = 'itsdz_kb_old_slug_bases';

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'maybe_flush' ), 20 );
		add_action( 'template_redirect', array( $this, 'redirect_old_base' ), 5 );
	}

	/**
	 * Register the routes of one taxonomy ahead of the project rules.
	 *
	 * WordPress generates `docs/[^/]+/([^/]+)` for project attachments before
	 * the taxonomy rules, so `docs/section/setup` would match that instead.
	 *
	 * @param string $slug     Archive prefix, for example `docs/section`.
	 * @param string $taxonomy Taxonomy key, also its query variable.
	 * @return void
	 */
	public static function add_archive_rules( $slug, $taxonomy ) {
		$prefix = '^' . $slug . '/([^/]+)';
		$query  = 'index.php?' . $taxonomy . '=$matches[1]';

		add_rewrite_rule( $prefix . '/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$', $query . '&feed=$matches[2]', 'top' );
		add_rewrite_rule( $prefix . '/page/?([0-9]{1,})/?$', $query . '&paged=$matches[2]', 'top' );
		add_rewrite_rule( $prefix . '/?$', $query, 'top' );
	}

	/**
	 * Remember a replaced slug base so its links keep working.
	 *
	 * @param string $old_base Base being replaced.
	 * @param string $new_base Base now in use.
	 * @return void
	 */
	public static function remember_base( $old_base, $new_base ) {
		$bases = array_merge( array( $old_base ), (array) get_option( self::OLD_BASES_OPTION, array() ) );
		$bases = array_values( array_diff( array_unique( $bases ), array( $new_base ) ) );

		update_option( self::OLD_BASES_OPTION, array_slice( $bases, 0, 10 ), false );
	}

	/**
	 * Translate a request path under an earlier slug base to the current one.
	 *
	 * The default base always counts as earlier, because releases before 1.1.2
	 * changed the base without recording it.
	 *
	 * @param string $path Request path relative to the site root.
	 * @return string Path under the current base, or an empty string.
	 */
	public static function current_path( $path ) {
		$current = KB_Post_Type::rewrite_slug();
		$parts   = explode( '/', trim( $path, '/' ), 2 );
		$bases   = array_merge( (array) get_option( self::OLD_BASES_OPTION, array() ), array( KB_Post_Type::DEFAULT_SLUG ) );

		if ( empty( $parts[1] ) || $parts[0] === $current || ! in_array( $parts[0], $bases, true ) ) {
			return '';
		}

		return $current . '/' . $parts[1];
	}

	/**
	 * Permanently redirect links from an earlier slug base or a migrated plugin.
	 *
	 * Only requests WordPress could not resolve are considered, so a page that
	 * now lives at the old address always wins.
	 *
	 * @return void
	 */
	public function redirect_old_base() {
		if ( ! is_404() ) {
			return;
		}

		global $wp;

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$migrated    = Docs_Migrator::find_by_path( $request_uri );

		if ( $migrated && 'publish' === get_post_status( $migrated ) && Article_Visibility::can_view( $migrated ) ) {
			wp_safe_redirect( (string) get_permalink( $migrated ), 301 );
			exit;
		}

		$path = self::current_path( (string) $wp->request );

		if ( '' === $path ) {
			return;
		}

		wp_safe_redirect( home_url( user_trailingslashit( $path ) ), 301 );
		exit;
	}

	/**
	 * Refresh the rules only when their schema or slug base changes.
	 *
	 * Runs after post types register (priority 5) so flushed rules match
	 * the slug that is actually live for this request.
	 *
	 * @return void
	 */
	public function maybe_flush() {
		$version_stale = self::VERSION !== get_option( self::VERSION_OPTION, '' );
		$slug_stale    = '1' === (string) get_option( self::FLUSH_OPTION, '' );

		if ( ! $version_stale && ! $slug_stale ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::VERSION_OPTION, self::VERSION, false );
		delete_option( self::FLUSH_OPTION );
	}
}
