<?php
/**
 * Project audience rules.
 *
 * @package ItsDZ\Doczur\Security
 */

namespace ItsDZ\Doczur\Security;

use ItsDZ\Doczur\PostTypes\KB_Post_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Decides who may read a published documentation project.
 *
 * The rule is one string: `public`, `members` for any signed-in user, or
 * `roles:editor,author`. An empty role list leaves documentation managers only.
 */
final class KB_Access {
	/**
	 * Project meta key holding the rule.
	 */
	const META_KEY = '_itsdz_kb_access';

	/**
	 * Default rule.
	 */
	const EVERYONE = 'public';

	/**
	 * Rule for any signed-in user.
	 */
	const MEMBERS = 'members';

	/**
	 * Prefix of a role list rule.
	 */
	const ROLES = 'roles:';

	/**
	 * Sanitize a rule.
	 *
	 * @param mixed $value Raw rule.
	 * @return string
	 */
	public static function sanitize( $value ) {
		$value = is_string( $value ) ? $value : '';

		if ( str_starts_with( $value, self::ROLES ) ) {
			$roles = array_map( 'sanitize_key', explode( ',', substr( $value, strlen( self::ROLES ) ) ) );

			return self::ROLES . implode( ',', array_intersect( array_unique( $roles ), array_keys( wp_roles()->roles ) ) );
		}

		return self::MEMBERS === $value ? $value : self::EVERYONE;
	}

	/**
	 * Whether everyone, including search engines, may read the project.
	 *
	 * @param int $kb_id Project ID.
	 * @return bool
	 */
	public static function is_public( $kb_id ) {
		return ! isset( self::restricted()[ absint( $kb_id ) ] );
	}

	/**
	 * Whether the current user is in the project's audience.
	 *
	 * Publication status is checked separately.
	 *
	 * @param int $kb_id Project ID.
	 * @return bool
	 */
	public static function can_view( $kb_id ) {
		return ! in_array( absint( $kb_id ), self::hidden_ids(), true );
	}

	/**
	 * Projects the current user is not allowed to read.
	 *
	 * @return int[]
	 */
	public static function hidden_ids() {
		$restricted = self::restricted();

		if ( ! $restricted || current_user_can( Capabilities::MANAGE_DOCS ) ) {
			return array();
		}

		$user = wp_get_current_user();

		return array_keys(
			array_filter(
				$restricted,
				static function ( $rule ) use ( $user ) {
					if ( self::MEMBERS === $rule ) {
						return ! $user->exists();
					}

					return ! array_intersect( explode( ',', substr( $rule, strlen( self::ROLES ) ) ), $user->roles );
				}
			)
		);
	}

	/**
	 * Rules of all projects that are not public.
	 *
	 * @return array<int, string>
	 */
	private static function restricted() {
		global $wpdb;

		// WordPress changes this value on every post or post meta write.
		$key    = 'itsdz_restricted_kbs:' . wp_cache_get_last_changed( 'posts' );
		$cached = wp_cache_get( $key, 'itsdz' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Runs inside query filters, where WP_Query would recurse.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT pm.post_id, pm.meta_value FROM %i AS pm INNER JOIN %i AS p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> %s AND p.post_type = %s',
				$wpdb->postmeta,
				$wpdb->posts,
				self::META_KEY,
				self::EVERYONE,
				KB_Post_Type::POST_TYPE
			)
		);

		$rules = array();

		foreach ( $rows as $row ) {
			$rule = self::sanitize( $row->meta_value );

			if ( self::EVERYONE !== $rule ) {
				$rules[ (int) $row->post_id ] = $rule;
			}
		}

		wp_cache_set( $key, $rules, 'itsdz', HOUR_IN_SECONDS );

		return $rules;
	}
}
