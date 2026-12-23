<?php
/**
 * Content checks: where a page's focus keyword appears, and whether its
 * text is still placeholder copy (lorem ipsum).
 *
 * Pure PHP (no WordPress calls) so tests/checks-test.php runs with plain
 * `php`. Seoward_Items gathers the page facts and labels the results.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Checks {

	/** Words of the page text that count as its introduction. */
	const INTRO_WORDS = 120;

	/** Phrases only placeholder text contains. */
	const PLACEHOLDER = '/\b(lorem ipsum|dolor sit amet|consectetur adipiscing|sed do eiusmod|tempor incididunt|ut labore et dolore|ullamco laboris|duis aute irure)\b/i';

	/** Keyword checks, in the order they are shown. */
	const KEYWORD_CHECKS = array( 'title', 'title_start', 'description', 'heading', 'slug', 'intro' );

	/**
	 * Whether a text still holds placeholder copy.
	 *
	 * @param string $text Page text.
	 * @return bool
	 */
	public static function placeholder( $text ) {
		return (bool) preg_match( self::PLACEHOLDER, (string) $text );
	}

	/**
	 * Where a keyword appears on a page.
	 *
	 * @param string $keyword Focus keyword or phrase.
	 * @param array  $page    title, description, headings (string[]), slug, text.
	 * @return array<string,bool> Check id => passed. Empty when there is no keyword.
	 */
	public static function keyword( $keyword, array $page ) {
		$keyword = self::normal( $keyword );
		if ( '' === $keyword ) {
			return array();
		}
		$title = self::normal( $page['title'] ?? '' );
		$words = preg_split( '/\s+/u', self::normal( $page['text'] ?? '' ), self::INTRO_WORDS + 1 );
		$intro = implode( ' ', array_slice( $words, 0, self::INTRO_WORDS ) );

		$heading = false;
		foreach ( (array) ( $page['headings'] ?? array() ) as $text ) {
			if ( self::has( self::normal( $text ), $keyword ) ) {
				$heading = true;
				break;
			}
		}

		return array(
			'title'       => self::has( $title, $keyword ),
			// The first half of a title is what search results never cut off.
			'title_start' => self::position( $title, $keyword ) <= mb_strlen( $title ) / 2,
			'description' => self::has( self::normal( $page['description'] ?? '' ), $keyword ),
			'heading'     => $heading,
			'slug'        => self::has( self::normal( str_replace( array( '-', '_', '/' ), ' ', rawurldecode( (string) ( $page['slug'] ?? '' ) ) ) ), $keyword ),
			'intro'       => self::has( $intro, $keyword ),
		);
	}

	/**
	 * Headings in HTML: h1 to h6 text, tags removed.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function headings( $html ) {
		preg_match_all( '#<h[1-6][^>]*>(.*?)</h[1-6]>#is', (string) $html, $found );
		$out = array();
		foreach ( $found[1] as $text ) {
			$text = trim( html_entity_decode( preg_replace( '/<[^>]+>/', ' ', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( '' !== $text ) {
				$out[] = preg_replace( '/\s+/u', ' ', $text );
			}
		}
		return $out;
	}

	/** Lower case, punctuation and hyphens as spaces, single spaces. */
	private static function normal( $text ) {
		$text = mb_strtolower( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$text = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Where a whole-word phrase starts in normalised text, in characters
	 * (PHP_INT_MAX when absent). Each word also matches its plural or
	 * singular: "transit map" finds "Transit Maps", "buses" finds "bus".
	 */
	private static function position( $haystack, $needle ) {
		if ( '' === $needle || ! preg_match( self::pattern( $needle ), ' ' . $haystack . ' ', $m, PREG_OFFSET_CAPTURE ) ) {
			return PHP_INT_MAX;
		}
		return mb_strlen( substr( ' ' . $haystack . ' ', 0, $m[0][1] ), 'UTF-8' );
	}

	/** Whole-word phrase match on normalised text, plurals included. */
	private static function has( $haystack, $needle ) {
		return PHP_INT_MAX !== self::position( $haystack, $needle );
	}

	/** A normalised phrase as a regex: each word with an optional plural ending. */
	private static function pattern( $needle ) {
		$words = array();
		foreach ( explode( ' ', $needle ) as $word ) {
			if ( mb_strlen( $word, 'UTF-8' ) > 3 && preg_match( '/[^s]es$/u', $word ) && ! preg_match( '/(ss|[aeiou]s)es$/u', $word ) ) {
				$word = mb_substr( $word, 0, -2, 'UTF-8' ); // "boxes" -> "box".
			} elseif ( mb_strlen( $word, 'UTF-8' ) > 3 && preg_match( '/[^s]s$/u', $word ) ) {
				$word = mb_substr( $word, 0, -1, 'UTF-8' ); // "maps" -> "map".
			}
			$words[] = preg_quote( $word, '/' ) . '(?:s|es)?';
		}
		return '/ ' . implode( ' ', $words ) . '(?= )/u';
	}
}
