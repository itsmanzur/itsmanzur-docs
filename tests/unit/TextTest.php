<?php
/**
 * Unicode text helper tests.
 *
 * @package ItsDZ\Doczur\Tests\Unit
 */

namespace ItsDZ\Doczur\Tests\Unit;

use ItsDZ\Doczur\Utils\Text;
use PHPUnit\Framework\TestCase;

/**
 * Proves words are counted and compared in any script.
 */
final class TextTest extends TestCase {
	/**
	 * Combining marks stay inside their word.
	 *
	 * @return void
	 */
	public function test_words_keep_combining_marks() {
		$this->assertSame( array( 'প্লাগইন', 'ইনস্টল', 'করুন' ), Text::words( 'প্লাগইন ইনস্টল করুন।' ) );
	}

	/**
	 * Reading time covers spaced and unspaced scripts and is at least a minute.
	 *
	 * @return void
	 */
	public function test_reading_time() {
		$this->assertSame( 1, Text::reading_time( '' ) );
		$this->assertSame( 2, Text::reading_time( str_repeat( 'word ', 201 ) ) );
		$this->assertSame( 2, Text::reading_time( str_repeat( 'শব্দ ', 400 ) ) );
		$this->assertSame( 2, Text::reading_time( str_repeat( '安', 800 ) ) );
	}

	/**
	 * Distance counts characters, not bytes.
	 *
	 * @return void
	 */
	public function test_distance() {
		$this->assertSame( 0, Text::distance( 'same', 'same' ) );
		$this->assertSame( 1, Text::distance( 'instal', 'install' ) );
		$this->assertSame( 1, Text::distance( 'কলম', 'কলস' ) );
		$this->assertSame( 3, Text::distance( '', 'abc' ) );
	}
}
