<?php
/**
 * Alt text from a file name: pure PHP (no WordPress calls), tested by
 * tests/alt-test.php.
 *
 * A file name only makes usable alt text when someone named the file in
 * words ("red-kayak-on-lake-taupo.jpg"). Camera and phone names
 * (IMG_2034, PXL_20260101), screenshots, hashes and one-word names
 * ("hero", "banner-2") say nothing to a screen reader user, and reading
 * them out is worse than an empty alt, so those give ''.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Alt_Rules {

	/** Longest alt text suggested, in characters. */
	const MAX = 125;

	/** Names cameras, phones and tools give files: never a description. */
	const MACHINE = '/^(img|image|dsc|dscn|dscf|dcim|pxl|mvimg|vid|photo|pic|picture|scan|screenshot|screen shot|capture|untitled|whatsapp image|signal|gopr|p|sam|wp|file|download|unnamed|placeholder|default)(\s|\d|$)/i';

	/** Words that only describe the file, dropped from the end. */
	const NOISE = array( 'scaled', 'rotated', 'copy', 'final', 'edited', 'edit', 'min', 'compressed', 'optimized', 'optimised', 'web', 'large', 'small', 'thumb', 'thumbnail', 'hd', 'hq', 'hires', 'lowres', 'new', 'v', 'version', 'jpg', 'jpeg', 'png', 'webp', 'avif' );

	/** Words that alone say nothing about what the picture shows. */
	const VAGUE = array( 'hero', 'banner', 'background', 'bg', 'header', 'footer', 'image', 'photo', 'picture', 'logo', 'icon', 'slide', 'slider', 'section', 'graphic', 'img', 'pic', 'feature', 'featured', 'cover', 'thumbnail', 'team', 'gallery', 'home', 'about', 'test', 'sample', 'mockup', 'pattern', 'texture', 'shape', 'overlay', 'divider', 'separator', 'blob', 'wave', 'circle', 'dots', 'lines', 'visual', 'visuals', 'layer', 'asset', 'assets', 'element', 'illustration', 'graphics', 'artwork', 'decoration' );

	/**
	 * Alt text from a file name, or '' when the name does not describe the picture.
	 *
	 * @param string $filename File name or path, e.g. "red-kayak-1024x768.jpg".
	 * @return string
	 */
	public static function from_filename( $filename ) {
		$name = basename( str_replace( '\\', '/', (string) $filename ) );
		$name = preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $name );                 // Extension.
		$name = preg_replace( '/@\dx$/i', '', $name );                            // Retina suffix.
		$name = preg_replace( '/-e\d{10,}$/', '', $name );                        // WordPress's edited-image suffix.
		$name = preg_replace( '/[-_ ](scaled|rotated)$/i', '', $name );
		$name = preg_replace( '/[-_ ]\d{2,5}x\d{2,5}$/', '', $name );             // Size suffix.
		$name = rawurldecode( $name );
		$name = preg_replace( '/(\p{L}{3,})\d{1,4}$/u', '$1', $name );           // A number stuck to the last word ("partners291").

		// Machine names, before separators are turned into spaces.
		if ( preg_match( self::MACHINE, str_replace( array( '_', '-' ), ' ', $name ) ) || preg_match( '/^[a-f0-9]{8}-?[a-f0-9]{4}-?[a-f0-9]{4}-?[a-f0-9]{4}-?[a-f0-9]{12}$/i', $name ) ) {
			return '';
		}

		if ( ! preg_match( '/[\s_\-+.]/', $name ) ) {
			$name = preg_replace( '/([a-z])([A-Z])/', '$1 $2', $name ); // camelCase, only when nothing else separates the words ("iPhone" stays).
		}
		$name  = preg_replace( '/[\s_\-+.~,]+/u', ' ', $name );
		$words = array_values( array_filter( explode( ' ', trim( $name ) ), 'strlen' ) );

		// File-only words and copy numbers at the end ("kayak-final-2").
		while ( $words && ( in_array( strtolower( end( $words ) ), self::NOISE, true ) || preg_match( '/^([a-z]{0,2}\d+|\d{8,})$/i', end( $words ) ) ) ) {
			array_pop( $words );
		}

		$real = array();
		foreach ( $words as $word ) {
			if ( preg_match( '/\d/', $word ) && preg_match( '/\p{L}/u', $word ) && strlen( $word ) >= 8 ) {
				return ''; // A hash or code ("a7f3k29xq1"), not a word.
			}
			if ( self::real_word( $word ) ) {
				$real[] = $word;
			}
		}
		// Two describing words at least: "kayak" alone, or "hero banner", tells nobody anything.
		if ( count( $real ) < 2 ) {
			return '';
		}

		$text = implode( ' ', $words );
		if ( strtoupper( $text ) === $text || strtolower( $text ) === $text ) {
			$text = strtolower( $text );
		}
		$text = self::upper_first( $text );
		return self::trim( $text );
	}

	/**
	 * Clean alt text typed by a person or an assistant: one line, no tags, no
	 * "image of" opening (screen readers already say it is an image).
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = (string) $text;
		// Invalid UTF-8 is dropped; control and format characters go (sanitize_text_field() keeps \x01).
		$text = preg_match( '//u', $text ) ? (string) preg_replace( '/[\p{Cc}\p{Cf}](?<![\t\n\r])/u', ' ', $text ) : '';
		$text = trim( preg_replace( '/\s+/u', ' ', strip_tags( $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure PHP class, tested without WordPress; the input is a short alt text.
		$text = preg_replace( '/^(an? )?(image|picture|photo|photograph|graphic) (of|showing) /i', '', $text );
		return self::trim( self::upper_first( $text ), 250 );
	}

	/**
	 * A word that says something: three letters or more, with a vowel when it is plain
	 * ASCII (so abbreviations such as "rg" or "rspp" do not count), and not a vague one.
	 *
	 * @param string $word Word.
	 * @return bool
	 */
	private static function real_word( $word ) {
		if ( ! preg_match( '/^\p{L}{3,}$/u', $word ) || in_array( strtolower( $word ), self::VAGUE, true ) ) {
			return false;
		}
		return ! preg_match( '/^[a-z]+$/i', $word ) || (bool) preg_match( '/[aeiouy]/i', $word );
	}

	private static function upper_first( $text ) {
		return '' === $text ? '' : mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	/** Cut at a word boundary. */
	private static function trim( $text, $max = self::MAX ) {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max );
		$at  = mb_strrpos( $cut, ' ' );
		return rtrim( false === $at ? $cut : mb_substr( $cut, 0, $at ), ' ,;:-' );
	}
}
