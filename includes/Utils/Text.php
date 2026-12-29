<?php
/**
 * Unicode-aware text helpers.
 *
 * @package ItsDZ\Doczur\Utils
 */

namespace ItsDZ\Doczur\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Splits and compares text in any script.
 */
final class Text {
	/**
	 * Average reading speed in words per minute.
	 */
	const WORDS_PER_MINUTE = 200;

	/**
	 * Split text into words, keeping combining marks attached.
	 *
	 * @param string $text Plain text.
	 * @return string[]
	 */
	public static function words( $text ) {
		preg_match_all( '/[\p{L}\p{N}][\p{L}\p{M}\p{N}\x{200C}\x{200D}]*/u', (string) $text, $matches );

		return $matches[0];
	}

	/**
	 * Words that carry a question's meaning, shortened so that "installing"
	 * also finds "install".
	 *
	 * @param string $question Question.
	 * @return string[] At most twelve lowercase words.
	 */
	public static function question_words( $question ) {
		$common = array( 'a', 'about', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'by', 'can', 'could', 'do', 'does', 'for', 'from', 'get', 'how', 'i', 'if', 'in', 'is', 'it', 'its', 'me', 'my', 'need', 'not', 'of', 'on', 'or', 'our', 'should', 'so', 'that', 'the', 'their', 'there', 'this', 'to', 'use', 'want', 'was', 'we', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'would', 'you', 'your' );
		$words  = array();

		foreach ( self::words( mb_strtolower( $question ) ) as $word ) {
			if ( in_array( $word, $common, true ) ) {
				continue;
			}

			$words[] = preg_match( '/^[a-z]{6,}$/', $word ) ? (string) preg_replace( '/(?:ing|ed|es|s|e)$/', '', $word ) : $word;
		}

		return array_slice( array_values( array_unique( $words ) ), 0, 12 );
	}

	/**
	 * Estimate reading time in whole minutes, at least one.
	 *
	 * Chinese and Japanese do not separate words with spaces, so two of their
	 * characters are counted as one word.
	 *
	 * @param string $text Plain text.
	 * @return int
	 */
	public static function reading_time( $text ) {
		$unspaced   = '/[\p{Han}\p{Hiragana}\p{Katakana}]/u';
		$characters = (int) preg_match_all( $unspaced, (string) $text );
		$words      = count( self::words( (string) preg_replace( $unspaced, ' ', (string) $text ) ) ) + $characters / 2;

		return max( 1, (int) ceil( $words / self::WORDS_PER_MINUTE ) );
	}

	/**
	 * Edit distance counted in characters rather than bytes.
	 *
	 * @param string $left  First word.
	 * @param string $right Second word.
	 * @return int
	 */
	public static function distance( $left, $right ) {
		$left     = mb_str_split( $left );
		$right    = mb_str_split( $right );
		$previous = range( 0, count( $right ) );

		foreach ( $left as $row => $left_char ) {
			$current = array( $row + 1 );

			foreach ( $right as $column => $right_char ) {
				$current[] = min(
					$previous[ $column + 1 ] + 1,
					$current[ $column ] + 1,
					$previous[ $column ] + ( $left_char === $right_char ? 0 : 1 )
				);
			}

			$previous = $current;
		}

		return (int) end( $previous );
	}
}
