<?php
/**
 * The {token} engine for title and description templates.
 *
 * Pure PHP with no WordPress calls, so tests/tokens-test.php runs with plain
 * `php`. What each token means is decided by the caller's lookup function
 * (Seoward_Resolver supplies it); this class only substitutes and tidies.
 *
 * Tokens look like `{title}` or `{field:my_meta_key}`. Unknown tokens become
 * empty text rather than showing braces to visitors. After substitution,
 * separators left dangling by empty tokens are removed, so
 * "{title} {sep} {category} {sep} {site}" with no category reads
 * "Title – Site", not "Title – – Site".
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Tokens {

	const PATTERN = '/\{([a-z_]+)(?::([A-Za-z0-9_\-]+))?\}/';

	/**
	 * Replace tokens and tidy the result.
	 *
	 * @param string   $template Template text.
	 * @param callable $lookup   function( string $name, string $arg ): string|null.
	 * @param string   $sep      The separator in use, for tidying.
	 * @return string
	 */
	public static function render( $template, callable $lookup, $sep = '' ) {
		$out = preg_replace_callback(
			self::PATTERN,
			static function ( $m ) use ( $lookup ) {
				$value = $lookup( $m[1], isset( $m[2] ) ? $m[2] : '' );
				return is_scalar( $value ) ? (string) $value : '';
			},
			(string) $template
		);
		return self::tidy( $out, $sep );
	}

	/**
	 * Names of the tokens a template uses, e.g. array( 'title', 'field' ).
	 *
	 * @param string $template Template text.
	 * @return string[]
	 */
	public static function used( $template ) {
		preg_match_all( self::PATTERN, (string) $template, $m );
		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * Collapse whitespace and drop separators that no longer separate anything.
	 * A separator only counts when it stands alone between spaces, so
	 * hyphenated words survive a "-" separator.
	 *
	 * @param string $text Rendered text.
	 * @param string $sep  Separator.
	 * @return string
	 */
	public static function tidy( $text, $sep = '' ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( '' === $sep || '' === $text ) {
			return $text;
		}
		$q    = preg_quote( $sep, '/' );
		$text = ' ' . $text . ' ';
		$text = preg_replace( '/ ' . $q . '(?: ' . $q . ')+ /u', ' ' . $sep . ' ', $text );
		$text = preg_replace( '/^ ' . $q . ' /u', ' ', $text );
		$text = preg_replace( '/ ' . $q . ' $/u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Shorten plain text to at most $max characters on a word boundary,
	 * ending with an ellipsis when cut.
	 *
	 * @param string $text Plain text.
	 * @param int    $max  Character limit.
	 * @return string
	 */
	public static function shorten( $text, $max = 155 ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( self::length( $text ) <= $max ) {
			return $text;
		}
		$cut   = self::substr( $text, 0, $max );
		$space = strrpos( $cut, ' ' );
		if ( false !== $space && $space > 0 ) {
			$cut = substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t,.;:!?-–" ) . '…';
	}

	/**
	 * Width of text in Arial (Google's result font), in pixels: Arial's
	 * advance widths per 1000 units; unknown characters count as an "n".
	 *
	 * @param string $text Text.
	 * @param int    $size Font size in pixels (20 titles, 14 descriptions).
	 * @return int
	 */
	public static function width( $text, $size = 14 ) {
		static $w = null;
		if ( null === $w ) {
			$w = array( ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, "'" => 191, '(' => 333, ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278, ':' => 278, ';' => 278, '<' => 584, '=' => 584, '>' => 584, '?' => 556, '@' => 1015, '[' => 278, ']' => 278, '_' => 556, '|' => 260, '…' => 1000, '’' => 222, '‘' => 222, '–' => 556, '—' => 1000, '·' => 278, '•' => 350, '»' => 556 );
			foreach ( str_split( '0123456789' ) as $c ) {
				$w[ $c ] = 556;
			}
			$upper = array( 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611 );
			$lower = array( 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500 );
			foreach ( range( 0, 25 ) as $i ) {
				$w[ chr( 65 + $i ) ] = $upper[ $i ];
				$w[ chr( 97 + $i ) ] = $lower[ $i ];
			}
		}
		$units = 0;
		foreach ( preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
			$units += $w[ $c ] ?? 556;
		}
		return (int) round( $units * $size / 1000 );
	}

	/**
	 * shorten(), but also by width: whole words that fit in $px pixels at
	 * $size (with the ellipsis), so an automatic description is not cut
	 * again by the search engine.
	 *
	 * @param string $text Text.
	 * @param int    $max  Most characters.
	 * @param int    $px   Most pixels.
	 * @param int    $size Font size.
	 * @return string
	 */
	public static function shorten_px( $text, $max = 155, $px = 900, $size = 14 ) {
		$text = self::shorten( $text, $max );
		if ( self::width( $text, $size ) <= $px ) {
			return $text;
		}
		$words = explode( ' ', rtrim( $text, '…' ) );
		while ( count( $words ) > 1 && self::width( rtrim( implode( ' ', $words ), " \t,.;:!?-–" ) . '…', $size ) > $px ) {
			array_pop( $words );
		}
		return rtrim( implode( ' ', $words ), " \t,.;:!?-–" ) . '…';
	}

	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	private static function substr( $text, $start, $length ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, $start, $length, 'UTF-8' ) : substr( $text, $start, $length );
	}
}
