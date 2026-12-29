<?php
/**
 * Documentation version menu.
 *
 * @package ItsDZ\Doczur
 *
 * @var WP_Post $itsdz_kb Documentation project.
 */

use ItsDZ\Doczur\Frontend\Version_Switcher;

defined( 'ABSPATH' ) || exit;

$itsdz_versions = Version_Switcher::menu( $itsdz_kb );

if ( ! $itsdz_versions ) {
	return;
}

$itsdz_version_names = wp_list_pluck( wp_list_filter( $itsdz_versions, array( 'current' => true ) ), 'name' );
?>
<details class="itsdz-version-switcher">
	<summary>
		<span class="screen-reader-text"><?php esc_html_e( 'Documentation version:', 'itsmanzur-docs' ); ?></span>
		<?php echo esc_html( (string) reset( $itsdz_version_names ) ); ?>
	</summary>
	<ul>
		<?php foreach ( $itsdz_versions as $itsdz_version_item ) : ?>
			<li>
				<a href="<?php echo esc_url( $itsdz_version_item['url'] ); ?>" <?php echo $itsdz_version_item['current'] ? 'aria-current="true"' : ''; ?>><?php echo esc_html( $itsdz_version_item['name'] ); ?></a>
			</li>
		<?php endforeach; ?>
	</ul>
</details>
