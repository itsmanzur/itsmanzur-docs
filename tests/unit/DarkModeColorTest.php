<?php
/**
 * Dark mode brand color tests.
 *
 * @package ItsDZ\Doczur\Tests\Unit
 */

namespace ItsDZ\Doczur\Tests\Unit;

use ItsDZ\Doczur\Frontend\Assets;
use PHPUnit\Framework\TestCase;

/**
 * Verifies brand colors stay readable on dark surfaces.
 */
final class DarkModeColorTest extends TestCase {
	/**
	 * Dark colors are lightened, already readable ones are kept.
	 *
	 * @return void
	 */
	public function test_color_is_lightened_only_as_needed() {
		$this->assertSame( '#889bf2', Assets::dark_mode_color( '#3858e9' ) );
		$this->assertSame( '#fff000', Assets::dark_mode_color( '#fff000' ) );
		$this->assertSame( Assets::dark_mode_color( '#aa0000' ), Assets::dark_mode_color( '#a00' ) );
	}

	/**
	 * The stylesheet default matches the calculated default.
	 *
	 * @return void
	 */
	public function test_stylesheet_uses_the_same_default() {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend-src/style.css' );

		$this->assertStringContainsString( '--itsdz-brand: ' . Assets::dark_mode_color( '#3858e9' ) . ';', $css );
	}
}
