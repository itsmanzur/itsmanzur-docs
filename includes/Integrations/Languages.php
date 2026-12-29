<?php
/**
 * WPML and Polylang support.
 *
 * @package ItsDZ\Doczur\Integrations
 */

namespace ItsDZ\Doczur\Integrations;

use ItsDZ\Doczur\Core\Service;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps each translated article in the translation of its project.
 *
 * Both plugins read `wpml-config.xml`, which declares what can be translated,
 * and both answer the `wpml_object_id` filter. A translated article starts with
 * the project ID of the original, so it is moved to the project's translation.
 * Navigation, search, and reports then work per language on their own.
 */
final class Languages implements Service {
	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'added_post_meta', array( $this, 'match_after_meta' ), 5, 3 );
		add_action( 'updated_post_meta', array( $this, 'match_after_meta' ), 5, 3 );
		add_action( 'save_post_' . Article_Post_Type::POST_TYPE, array( $this, 'match_project' ), 200 );
		add_action( 'pll_save_post', array( $this, 'match_project' ), 200 );
	}

	/**
	 * Recheck an article when its project was set.
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @return void
	 */
	public function match_after_meta( $meta_id, $post_id, $meta_key ) {
		if ( '_itsdz_kb_id' === $meta_key ) {
			$this->match_project( $post_id );
		}
	}

	/**
	 * Move an article to its project's translation in the article's language.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function match_project( $post_id ) {
		if ( Article_Post_Type::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		$language = self::of_post( $post_id );
		$kb_id    = absint( get_post_meta( $post_id, '_itsdz_kb_id', true ) );

		if ( ! $language || ! $kb_id ) {
			return;
		}

		$translated = self::translate_kb( $kb_id, $language );

		// Updating the meta runs this again, which then finds nothing to change.
		if ( $translated !== $kb_id ) {
			update_post_meta( $post_id, '_itsdz_kb_id', $translated );
		}
	}

	/**
	 * Translation of a project, or the project itself.
	 *
	 * @param int         $kb_id    Project ID.
	 * @param string|null $language Language code, or null for the current one.
	 * @return int
	 */
	public static function translate_kb( $kb_id, $language = null ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared by WPML and Polylang.
		$translated = absint( apply_filters( 'wpml_object_id', $kb_id, KB_Post_Type::POST_TYPE, true, $language ) );

		return $translated ? $translated : $kb_id;
	}

	/**
	 * Language of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string Empty without a language plugin.
	 */
	public static function of_post( $post_id ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			return (string) pll_get_post_language( $post_id );
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Provided by WPML.
		return (string) apply_filters(
			'wpml_element_language_code',
			null,
			array(
				'element_id'   => $post_id,
				'element_type' => get_post_type( $post_id ),
			)
		);
	}

	/**
	 * Language of the current request.
	 *
	 * @return string Empty without a language plugin.
	 */
	public static function current() {
		if ( function_exists( 'pll_current_language' ) ) {
			return (string) pll_current_language();
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Provided by WPML.
		return (string) apply_filters( 'wpml_current_language', null );
	}
}
