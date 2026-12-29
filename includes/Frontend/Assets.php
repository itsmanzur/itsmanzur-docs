<?php
/**
 * Conditional public documentation assets.
 *
 * @package ItsDZ\Doczur\Frontend
 */

namespace ItsDZ\Doczur\Frontend;

use ItsDZ\Doczur\Core\Service;
use ItsDZ\Doczur\PostTypes\Article_Post_Type;
use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use ItsDZ\Doczur\Taxonomies\Section_Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the small frontend bundle only on Nirdeshio pages.
 */
final class Assets implements Service {
	/**
	 * Asset handle.
	 */
	const HANDLE = 'itsdz-frontend';

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue compiled assets on documentation requests only.
	 *
	 * @return void
	 */
	public function enqueue() {
		$is_docs_singular = is_singular( array( KB_Post_Type::POST_TYPE, Article_Post_Type::POST_TYPE ) );
		$is_section       = is_tax( Section_Taxonomy::TAXONOMY );

		if ( ! $is_docs_singular && ! $is_section ) {
			return;
		}

		$asset_file  = ITSDZ_PLUGIN_DIR . 'build/frontend.asset.php';
		$script_file = ITSDZ_PLUGIN_DIR . 'build/frontend.js';
		$style_file  = ITSDZ_PLUGIN_DIR . 'build/style-frontend.css';

		if ( ! is_readable( $asset_file ) || ! is_readable( $script_file ) || ! is_readable( $style_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			self::HANDLE,
			ITSDZ_PLUGIN_URL . 'build/frontend.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_enqueue_style(
			self::HANDLE,
			ITSDZ_PLUGIN_URL . 'build/style-frontend.css',
			array(),
			(string) filemtime( $style_file )
		);

		if ( is_singular( KB_Post_Type::POST_TYPE ) ) {
			$kb_id = get_queried_object_id();

			// Section cards print Dashicons, which WordPress only loads for
			// logged-in users on the front end.
			if ( self::uses_section_icons( $kb_id ) ) {
				wp_enqueue_style( 'dashicons' );
			}
		} elseif ( $is_section ) {
			$kb    = Documentation::get_section_kb( get_queried_object_id() );
			$kb_id = $kb ? $kb->ID : 0;
		} else {
			$kb_id = absint( get_post_meta( get_queried_object_id(), '_itsdz_kb_id', true ) );
		}

		$color = sanitize_hex_color( get_post_meta( $kb_id, '_itsdz_kb_brand_color', true ) );

		if ( $color ) {
			wp_add_inline_style(
				self::HANDLE,
				'.itsdz-docs{--itsdz-brand:' . $color . ';--itsdz-brand-strong:color-mix(in srgb,' . $color . ' 78%,#000);}'
				. '.itsdz-docs[data-color-mode="dark"]{--itsdz-brand:' . self::dark_mode_color( $color ) . ';--itsdz-brand-strong:' . self::dark_mode_color( $color ) . ';}'
			);
		}

		$custom_css = (string) get_post_meta( $kb_id, '_itsdz_kb_custom_css', true );

		if ( $custom_css ) {
			wp_add_inline_style( self::HANDLE, $custom_css );
		}

		wp_set_script_translations( self::HANDLE, 'itsmanzur-docs', ITSDZ_PLUGIN_DIR . 'languages' );
	}

	/**
	 * Lighten a brand color until it is readable on the dark surfaces.
	 *
	 * Targets 5.5:1 against the raised dark surface, which leaves the WCAG AA
	 * minimum of 4.5:1 intact on brand-tinted backgrounds too.
	 *
	 * @param string $color Hex color, three or six digits.
	 * @return string Six-digit hex color.
	 */
	public static function dark_mode_color( $color ) {
		$hex = ltrim( $color, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$rgb     = array_map( 'hexdec', str_split( $hex, 2 ) );
		$surface = self::luminance( array( 0x1d, 0x23, 0x2e ) );
		$mixed   = $rgb;

		for ( $white = 0; $white <= 100; $white += 5 ) {
			foreach ( $rgb as $index => $channel ) {
				$mixed[ $index ] = (int) round( $channel + ( 255 - $channel ) * $white / 100 );
			}

			if ( ( self::luminance( $mixed ) + 0.05 ) / ( $surface + 0.05 ) >= 5.5 ) {
				break;
			}
		}

		return sprintf( '#%02x%02x%02x', $mixed[0], $mixed[1], $mixed[2] );
	}

	/**
	 * WCAG relative luminance.
	 *
	 * @param int[] $rgb Red, green, and blue channels, 0 to 255.
	 * @return float
	 */
	private static function luminance( $rgb ) {
		$linear = array_map(
			static function ( $channel ) {
				$channel /= 255;

				return $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
			},
			$rgb
		);

		return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
	}

	/**
	 * Whether any section shown on a project landing page has an icon.
	 *
	 * @param int $kb_id Project ID.
	 * @return bool
	 */
	private static function uses_section_icons( $kb_id ) {
		foreach ( Documentation::get_groups( $kb_id ) as $group ) {
			if ( $group['term'] && get_term_meta( $group['term']->term_id, '_itsdz_section_icon', true ) ) {
				return true;
			}
		}

		return false;
	}
}
