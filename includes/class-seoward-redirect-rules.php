<?php
/**
 * Redirect rules without WordPress: how sources are written down, how a
 * request matches them, and how other plugins' rule shapes translate.
 *
 * Pure PHP (no WordPress calls) so tests/redirects-test.php runs with plain
 * `php`. Seoward_Redirects stores and serves the rules.
 *
 * A source is a path relative to the site's home (leading slash, no
 * trailing slash, lower case, percent-decoded), optionally with a query
 * string ("/old?id=4"). A source without a query matches the path with any
 * query string, which is passed on to the target. Regex sources are
 * patterns matched, case-insensitively, against the same path (plus
 * "?query" when there is one); $1... in the target take the groups.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Redirect_Rules {

	/** Status codes a rule can send: moved for good, moved for now, moved for now keeping the method, gone, gone for legal reasons. */
	const CODES = array( 301, 302, 307, 410, 451 );

	/** Codes that send the visitor somewhere (the others end the page). */
	const MOVES = array( 301, 302, 307 );

	/**
	 * Write a source or request down the one way rules are compared.
	 *
	 * @param string $raw       Path, or a full address on this site.
	 * @param string $home_path The home URL's path ('' or '/blog' for a site in a folder).
	 * @param string $home_host The home URL's host, to strip from full addresses ('' to keep any).
	 * @return string '' when it is not a path on this site.
	 */
	public static function normalise( $raw, $home_path = '', $home_host = '' ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '#^(https?:)?//#i', $raw ) ) {
			$host = strtolower( (string) parse_url( ( 0 === strpos( $raw, '//' ) ? 'http:' : '' ) . $raw, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure PHP class, tested without WordPress; PHP 7.4+ parses this consistently.
			if ( '' !== $home_host && preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', strtolower( $home_host ) ) ) {
				return '';
			}
			$raw = preg_replace( '#^(https?:)?//[^/?\#]*#i', '', $raw );
		}
		$raw   = preg_replace( '/#.*$/', '', $raw );
		$parts = explode( '?', $raw, 2 );
		$path  = '/' . ltrim( rawurldecode( $parts[0] ), '/' );
		$home  = '/' . trim( (string) $home_path, '/' );
		if ( '/' !== $home && ( 0 === stripos( $path . '/', $home . '/' ) ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $home ) ), '/' );
		}
		$path  = preg_replace( '#/+#', '/', $path );
		$path  = '/' === $path ? '/' : rtrim( $path, '/' );
		$path  = mb_strtolower( self::plain( $path ), 'UTF-8' );
		$query = isset( $parts[1] ) ? self::sort_query( self::plain( $parts[1] ) ) : '';
		return '' === $query ? $path : $path . '?' . $query;
	}

	/**
	 * What may be stored of an address once it is percent-decoded: no control
	 * characters (%00 to %1F decode into them), no markup characters (< > " ` and
	 * backslash, which no real path needs) and valid UTF-8 only.
	 *
	 * @param string $text Decoded path or query.
	 * @return string
	 */
	public static function plain( $text ) {
		$text = (string) preg_replace( '/[\x00-\x1F\x7F<>"`\\\\]/', '', (string) $text );
		// Not valid UTF-8 (a stray %FF): keep only its plain ASCII.
		if ( ! preg_match( '//u', $text ) ) {
			return (string) preg_replace( '/[\x80-\xFF]/', '', $text );
		}
		// Unicode control and format characters too (%C2%85, %E2%80%AE, %E2%80%A8, a BOM...).
		return (string) preg_replace( '/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', '', $text );
	}

	/**
	 * A pattern without control characters (ASCII and Unicode) or invalid UTF-8.
	 *
	 * @param string $pattern Pattern as typed.
	 * @return string
	 */
	public static function clean_pattern( $pattern ) {
		$pattern = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $pattern ) );
		if ( ! preg_match( '//u', $pattern ) ) {
			return '';
		}
		return (string) preg_replace( '/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', '', $pattern );
	}

	/**
	 * Whether a pattern is free of markup: < and > only in lookbehinds (?<= (?<!
	 * and atomic groups (?>, never as tags or named groups (targets use $1, $2),
	 * no double quotes or backticks, and nothing clean_pattern() would remove.
	 *
	 * @param string $pattern Pattern as typed.
	 * @return bool
	 */
	public static function plain_pattern( $pattern ) {
		$pattern = (string) $pattern;
		if ( '' === $pattern || self::clean_pattern( $pattern ) !== $pattern || false !== strpos( $pattern, '<!--' ) ) {
			return false;
		}
		$rest = (string) preg_replace( '/\(\?<[=!]|\(\?>/', '', $pattern );
		return ! preg_match( '/[<>"`]/', $rest );
	}

	/**
	 * A request as pattern rules see it: relative to home, percent-decoded,
	 * but with its own case and trailing slash, so $1 keeps them.
	 *
	 * @param string $uri       Request URI (path and query).
	 * @param string $home_path Home path.
	 * @return string
	 */
	public static function raw_path( $uri, $home_path = '' ) {
		$parts = explode( '?', preg_replace( '/#.*$/', '', (string) $uri ), 2 );
		$path  = '/' . ltrim( self::plain( rawurldecode( $parts[0] ) ), '/' );
		$home  = '/' . trim( (string) $home_path, '/' );
		if ( '/' !== $home && 0 === stripos( $path . '/', $home . '/' ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $home ) ), '/' );
		}
		return isset( $parts[1] ) && '' !== $parts[1] ? $path . '?' . $parts[1] : $path;
	}

	/** A query string with its parameters in a stable order. */
	public static function sort_query( $query ) {
		$pairs = array_filter( explode( '&', (string) $query ), 'strlen' );
		sort( $pairs );
		return implode( '&', $pairs );
	}

	/**
	 * Whether a regex is usable: it compiles and is not empty.
	 *
	 * @param string $pattern Pattern without delimiters.
	 * @return bool
	 */
	public static function valid_regex( $pattern ) {
		$pattern = (string) $pattern;
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad pattern is reported to the user, not as a PHP warning.
		return '' !== trim( $pattern ) && false !== @preg_match( self::delimit( $pattern ), '' );
	}

	/** A stored pattern as a PHP regex. */
	public static function delimit( $pattern ) {
		return '@' . str_replace( '@', '\\@', (string) $pattern ) . '@iu';
	}

	/**
	 * Match a request against one regex rule.
	 *
	 * @param string $pattern Pattern.
	 * @param string $target  Target with $1... placeholders.
	 * @param string $request normalise()d request (path, plus ?query).
	 * @return string|null The target with groups filled in, or null.
	 */
	public static function regex_target( $pattern, $target, $request ) {
		$path = explode( '?', $request, 2 )[0];
		foreach ( array_unique( array( $request, $path ) ) as $subject ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- patterns are checked on save; a broken one just never matches.
			if ( @preg_match( self::delimit( $pattern ), $subject, $groups ) ) {
				return self::safe_filled( (string) $target, (string) preg_replace_callback(
					'/\$(\d+)/',
					static function ( $m ) use ( $groups ) {
						return isset( $groups[ (int) $m[1] ] ) ? $groups[ (int) $m[1] ] : '';
					},
					(string) $target
				), $groups );
			}
		}
		return null;
	}

	/**
	 * A target after its groups were filled in from the request. Groups come
	 * from the visitor: they must not turn a path on this site into another
	 * host ("/$1" with "//evil.example"), change a full URL's host, or carry
	 * control characters.
	 *
	 * @param string $target Target as written in the rule.
	 * @param string $filled Target with the groups filled in.
	 * @param array  $groups The groups the request matched.
	 * @return string
	 */
	public static function safe_filled( $target, $filled, array $groups = array() ) {
		$filled = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $filled );
		$target = trim( (string) $target );
		if ( '' !== $target && '/' === $target[0] && ( ! isset( $target[1] ) || '/' !== $target[1] ) ) {
			return '/' . ltrim( $filled, '/\\' );
		}
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://([^/?\#]*)#i', $target, $written ) ) {
			if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://([^/?\#]*)#i', $filled, $now ) ) {
				return '';
			}
			// The rule fixed the host: keep it, whatever the groups held. A group written
			// right after a fixed host ("https://new.example$1") may add a path, never more host.
			$fixed = '$' === substr( $written[1], 0, 1 ) ? '' : (string) preg_replace( '/\$\d+/', '', $written[1] );
			if ( '' !== $fixed && strtolower( $now[1] ) !== strtolower( $fixed ) ) {
				return '';
			}
			// A group written inside the host ("https://$1.example.com") may only add host
			// characters: a "/", "?", "#" or ":" would end the host early and send visitors elsewhere.
			// A group at the very end ("https://new.example$1") may start the path instead.
			if ( preg_match_all( '/\$(\d+)(?!$)/', $written[1], $in_host ) ) {
				foreach ( $in_host[1] as $n ) {
					if ( ! preg_match( '/^[a-z0-9.-]*$/i', (string) ( $groups[ (int) $n ] ?? '' ) ) ) {
						return '';
					}
				}
			}
			// A group must not slip in a user name ("new.example@evil.example") or a backslash.
			if ( preg_match( '/[@\\\\]/', $now[1] ) && ! preg_match( '/[@\\\\]/', $written[1] ) ) {
				return '';
			}
		}
		return $filled;
	}

	/**
	 * The query string to pass on: the request's, unless the rule names its own
	 * query or the target already has one.
	 *
	 * @param string $target  Resolved target URL.
	 * @param string $source  Rule source.
	 * @param string $query   The request's raw query string.
	 * @return string Target with the query added.
	 */
	public static function pass_query( $target, $source, $query ) {
		if ( '' === (string) $query || false !== strpos( (string) $source, '?' ) || false !== strpos( (string) $target, '?' ) ) {
			return $target;
		}
		$hash = '';
		if ( false !== strpos( $target, '#' ) ) {
			list( $target, $hash ) = explode( '#', $target, 2 );
			$hash                  = '#' . $hash;
		}
		return $target . '?' . $query . $hash;
	}

	/**
	 * A Rank Math source ({ pattern, comparison }) as a Seoward source.
	 *
	 * @param string $pattern    Pattern (Rank Math stores paths without the leading slash).
	 * @param string $comparison exact, contains, start, end or regex.
	 * @return array{0:string,1:bool}|null array( source, is_regex ), or null when it cannot be expressed.
	 */
	public static function from_rankmath( $pattern, $comparison ) {
		$pattern = trim( (string) $pattern );
		if ( '' === $pattern ) {
			return null;
		}
		switch ( $comparison ) {
			case 'exact':
				return array( self::normalise( $pattern ), false );
			case 'regex':
				return self::valid_regex( $pattern ) ? array( $pattern, true ) : null;
			case 'start':
				// No delimiter for preg_quote(): delimit() escapes "@" itself.
				return array( '^/?' . preg_quote( ltrim( $pattern, '/' ) ), true );
			case 'end':
				return array( preg_quote( $pattern ) . '/?$', true );
			case 'contains':
				return array( preg_quote( $pattern ), true );
		}
		return null;
	}

	/**
	 * A pattern written for paths without the leading slash, made to fit
	 * Seoward's paths, which have one: "^old/(.*)" becomes "^/?old/(.*)".
	 *
	 * @param string $pattern Pattern.
	 * @return string
	 */
	public static function slash_regex( $pattern ) {
		$pattern = (string) $pattern;
		if ( 0 === strpos( $pattern, '^' ) && 0 !== strpos( $pattern, '^/' ) && 0 !== strpos( $pattern, '^\\/' ) ) {
			return '^/?' . substr( $pattern, 1 );
		}
		return $pattern;
	}

	/**
	 * Whether a request that resolves to $target would just come back here.
	 *
	 * @param string $request   normalise()d request.
	 * @param string $target    Absolute target URL.
	 * @param string $home_path Home path.
	 * @param string $home_host Home host.
	 * @return bool
	 */
	public static function loops( $request, $target, $home_path, $home_host ) {
		$back = self::normalise( $target, $home_path, $home_host );
		return '' !== $back && explode( '?', $back, 2 )[0] === explode( '?', $request, 2 )[0];
	}
}
