<?php
/**
 * Nirdeshio uninstall handler.
 *
 * Data is preserved unless the site owner opted in to deletion in Settings.
 *
 * @package ItsDZ\Doczur
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete everything Nirdeshio stored on the current site.
 *
 * @return void
 */
function itsdz_uninstall_site() {
	global $wpdb;

	if ( ! get_option( 'itsdz_delete_data_on_uninstall', false ) ) {
		return;
	}

	// The plugin is not loaded here, so WordPress must be told about its
	// taxonomies before it can clean up terms and their relationships.
	$taxonomies = array( 'itsdz_section', 'itsdz_tag', 'itsdz_version', 'itsdz_glossary' );

	foreach ( $taxonomies as $taxonomy ) {
		register_taxonomy( $taxonomy, 'itsdz_doc' );
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$post_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type IN (%s, %s)', $wpdb->posts, 'itsdz_doc', 'itsdz_kb' ) );

	foreach ( $post_ids as $post_id ) {
		wp_delete_post( (int) $post_id, true );
	}

	foreach ( $taxonomies as $taxonomy ) {
		$term_ids = get_terms(
			array(
				'fields'     => 'ids',
				'hide_empty' => false,
				'taxonomy'   => $taxonomy,
			)
		);

		foreach ( is_array( $term_ids ) ? $term_ids : array() as $term_id ) {
			wp_delete_term( $term_id, $taxonomy );
		}
	}

	foreach ( array( 'search_index', 'search_log', 'feedback', 'views', 'product_links' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'itsdz_' . $table ) );
	}

	$options = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( 'itsdz_' ) . '%',
			$wpdb->esc_like( '_transient_itsdz_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_itsdz_' ) . '%'
		)
	);
	// phpcs:enable

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	delete_metadata( 'user', 0, 'itsdz_onboarding_notice_dismisses', '', true );

	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( 'itsdz_manage_docs' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $itsdz_site_id ) {
		switch_to_blog( $itsdz_site_id );
		itsdz_uninstall_site();
		restore_current_blog();
	}
} else {
	itsdz_uninstall_site();
}
