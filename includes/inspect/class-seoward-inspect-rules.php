<?php
/**
 * What an inspected page says to search engines, judged against what SEOWard
 * meant it to say. Pure PHP (no WordPress calls) so tests/inspect-test.php runs
 * with plain `php` (it stubs __() and _n()). There is no score: a finding is either there or not.
 *
 * Facts (from Seoward_Inspect::extract() plus the fetch):
 *   status, chain [[url, status]...], final_url, https,
 *   titles [], descriptions [], canonicals [] (tags and Link headers), robots [] (meta and X-Robots-Tag),
 *   lang, h1 [], images { count, no_alt }, jsonld [ { ok, ours, types[] } ],
 *   og { title, description, image, url }, insecure [], http_links, links { internal, external }.
 *
 * Expected (from the resolver, empty for pages that are not an item):
 *   title, description, noindex, canonical.
 *
 * Context: standby, discouraged, schema, social, lang, home_host.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Inspect_Rules {

	/** Structured data types a page should carry once (SEOWard's own graph aside). */
	const SINGLE_TYPES = array( 'Organization', 'LocalBusiness', 'Person', 'WebSite', 'WebPage', 'BreadcrumbList', 'Article', 'BlogPosting', 'NewsArticle', 'Product', 'FAQPage' );

	/**
	 * @param array $facts    What the page sent.
	 * @param array $expected What SEOWard prints for it ([] when unknown).
	 * @param array $ctx      Site context.
	 * @return array[] { id, status: issue|notice, title, detail }.
	 */
	public static function judge( array $facts, array $expected = array(), array $ctx = array() ) {
		$out = array();
		$add = static function ( $id, $status, $title, $detail = '' ) use ( &$out ) {
			$out[] = array(
				'id'     => $id,
				'status' => $status,
				'title'  => $title,
				'detail' => $detail,
			);
		};

		$status = (int) ( $facts['status'] ?? 0 );
		if ( 200 !== $status ) {
			$add( 'status', 'issue', /* translators: %d: HTTP status code. */
			sprintf( __( 'The page answers %d', 'seoward' ), $status ), 404 === $status ? __( 'Search engines drop pages that are not found.', 'seoward' ) : __( 'Search engines only list pages that answer 200 (OK).', 'seoward' ) );
			return $out; // The rest is about a page that loaded.
		}
		$hops = count( (array) ( $facts['chain'] ?? array() ) ) - 1;
		if ( $hops > 0 ) {
			$add( 'redirects', 'notice', /* translators: %d: number of redirects. */
			sprintf( _n( 'Reached through %d redirect', 'Reached through %d redirects', $hops, 'seoward' ), $hops ), __( 'Links and the sitemap should point at the final address:', 'seoward' ) . ' ' . (string) ( $facts['final_url'] ?? '' ) );
		}

		$standby     = ! empty( $ctx['standby'] );
		$discouraged = ! empty( $ctx['discouraged'] );
		if ( $standby ) {
			$add( 'standby', 'notice', __( 'Another SEO plugin prints this page\'s tags', 'seoward' ), __( 'SEOWard stands by while it is active, so its own values are not compared.', 'seoward' ) );
			$expected = array();
		}

		// Title.
		$titles = self::clean_list( $facts['titles'] ?? array() );
		if ( 1 !== count( $titles ) ) {
			$add( 'title_count', 'issue', /* translators: %d: number of title tags. */
			0 === count( $titles ) ? __( 'The page has no title tag', 'seoward' ) : sprintf( __( 'The page has %d title tags', 'seoward' ), count( $titles ) ), count( $titles ) > 1 ? __( 'Search engines pick one. The theme probably writes its own title tag as well as WordPress\'s, or another plugin adds one.', 'seoward' ) : __( 'The theme may not declare title-tag support.', 'seoward' ) );
		} elseif ( isset( $expected['title'] ) && '' !== $expected['title'] && self::norm( $titles[0] ) !== self::norm( $expected['title'] ) ) {
			$add( 'title_differs', 'issue', __( 'The title search engines get is not SEOWard\'s', 'seoward' ), sprintf( /* translators: 1: title received, 2: title SEOWard prints. */ __( 'Received "%1$s", SEOWard prints "%2$s". A page cache may hold an older copy: inspect again past the cache. If it still differs, the theme or another plugin writes its own.', 'seoward' ), $titles[0], $expected['title'] ) );
		}

		// Description.
		$descriptions = self::clean_list( $facts['descriptions'] ?? array() );
		if ( count( $descriptions ) > 1 ) {
			$add( 'description_count', 'issue', /* translators: %d: number of meta descriptions. */
			sprintf( __( 'The page has %d meta descriptions', 'seoward' ), count( $descriptions ) ), __( 'Usually the theme or another plugin prints one too. Search engines may use either.', 'seoward' ) );
		} elseif ( isset( $expected['description'] ) && '' !== $expected['description'] ) {
			if ( ! $descriptions ) {
				$add( 'description_missing', 'issue', __( 'No meta description reached the page', 'seoward' ), __( 'SEOWard has one for it. A page cache may hold an older copy, or the theme leaves out wp_head().', 'seoward' ) );
			} elseif ( self::norm( $descriptions[0] ) !== self::norm( $expected['description'] ) ) {
				$add( 'description_differs', 'issue', __( 'The description search engines get is not SEOWard\'s', 'seoward' ), sprintf( /* translators: %s: description received. */ __( 'Received "%s". A page cache may hold an older copy: inspect again past the cache.', 'seoward' ), $descriptions[0] ) );
			}
		}

		// Canonical.
		$canonicals = array_values( array_unique( array_map( 'strval', self::clean_list( $facts['canonicals'] ?? array() ) ) ) );
		$home_host  = self::host( (string) ( $ctx['home_host'] ?? '' ) );
		if ( count( $canonicals ) > 1 ) {
			$add( 'canonical_count', 'issue', __( 'More than one canonical address', 'seoward' ), implode( ', ', $canonicals ) );
		} elseif ( 1 === count( $canonicals ) ) {
			$host = self::host( (string) parse_url( $canonicals[0], PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure PHP, tested without WordPress.
			if ( '' !== $home_host && '' !== $host && $host !== $home_host ) {
				$add( 'canonical_offsite', 'issue', __( 'The canonical address is on another site', 'seoward' ), sprintf( /* translators: %s: canonical address. */ __( '%s: search engines will list that site instead of this page.', 'seoward' ), $canonicals[0] ) );
			} elseif ( ! empty( $expected['canonical'] ) && self::url_norm( $canonicals[0] ) !== self::url_norm( $expected['canonical'] ) ) {
				$add( 'canonical_differs', 'issue', __( 'The canonical address is not SEOWard\'s', 'seoward' ), sprintf( /* translators: 1: canonical received, 2: canonical SEOWard prints. */ __( 'Received %1$s, SEOWard prints %2$s.', 'seoward' ), $canonicals[0], $expected['canonical'] ) );
			}
		}

		// Robots.
		$robots  = strtolower( implode( ',', self::clean_list( $facts['robots'] ?? array() ) ) );
		$noindex = false !== strpos( $robots, 'noindex' ) || false !== strpos( $robots, 'none' );
		if ( $discouraged ) {
			$add( 'discouraged', 'notice', __( 'Search engines are discouraged on this site', 'seoward' ), __( 'WordPress adds noindex to every page until "Discourage search engines" is unticked (Settings, Reading).', 'seoward' ) );
		} elseif ( $noindex && isset( $expected['noindex'] ) && ! $expected['noindex'] ) {
			$add( 'noindex_unexpected', 'issue', __( 'Kept out of search by something other than SEOWard', 'seoward' ), sprintf( /* translators: %s: robots rules received. */ __( 'The page says noindex (%s) although SEOWard lists it. Look for a robots header from the server or another plugin.', 'seoward' ), $robots ) );
		}

		// Headings.
		$h1 = self::clean_list( $facts['h1'] ?? array() );
		if ( ! $h1 ) {
			$add( 'h1_missing', 'notice', __( 'No main heading (H1)', 'seoward' ), __( 'A visible main heading tells readers and search engines what the page is about.', 'seoward' ) );
		}

		// Images.
		$no_alt = (int) ( $facts['images']['no_alt'] ?? 0 );
		if ( $no_alt > 0 ) {
			$add( 'images_no_alt', 'notice', /* translators: %d: number of images. */
			sprintf( _n( '%d image without alt text', '%d images without alt text', $no_alt, 'seoward' ), $no_alt ), __( 'Add alt text in the media library (SEOWard > Image alt), or mark decorative images as decorative.', 'seoward' ) );
		}

		// Structured data.
		$ours   = false;
		$others = array();
		foreach ( (array) ( $facts['jsonld'] ?? array() ) as $block ) {
			if ( empty( $block['ok'] ) ) {
				$add( 'schema_parse', 'issue', __( 'Structured data that does not parse', 'seoward' ), __( 'A JSON-LD block on the page is not valid JSON, so search engines ignore all of it.', 'seoward' ) );
				continue;
			}
			if ( ! empty( $block['ours'] ) ) {
				$ours = true;
				continue;
			}
			foreach ( (array) ( $block['types'] ?? array() ) as $type ) {
				if ( in_array( $type, self::SINGLE_TYPES, true ) ) {
					$others[] = $type;
				}
			}
		}
		if ( $others && $ours ) {
			$others = array_values( array_unique( $others ) );
			$add( 'schema_duplicate', 'issue', __( 'Structured data printed twice', 'seoward' ), sprintf( /* translators: %s: schema types. */ __( '%s also come from the theme or another plugin, next to SEOWard\'s.', 'seoward' ), implode( ', ', $others ) ) );
		}
		if ( ! $standby && ! empty( $ctx['schema'] ) && ! $ours ) {
			$add( 'schema_missing', 'notice', __( 'SEOWard\'s structured data is not on the page', 'seoward' ), __( 'A page cache may hold an older copy, or the theme leaves out wp_head().', 'seoward' ) );
		}

		// Sharing.
		if ( ! $standby && ! empty( $ctx['social'] ) ) {
			$missing = array();
			// og:description follows the meta description: a page without one is not reported twice.
			$keys = $descriptions ? array( 'title', 'description', 'image', 'url' ) : array( 'title', 'image', 'url' );
			foreach ( $keys as $key ) {
				if ( empty( $facts['og'][ $key ] ) ) {
					$missing[] = 'og:' . $key;
				}
			}
			if ( $missing ) {
				$add( 'og_incomplete', 'notice', __( 'Sharing tags incomplete', 'seoward' ), sprintf( /* translators: %s: missing tags. */ __( 'Missing: %s. Shares on Facebook, LinkedIn and chat apps may look bare.', 'seoward' ), implode( ', ', $missing ) ) );
			}
		}

		// Security and links.
		if ( ! empty( $facts['https'] ) ) {
			$insecure = self::clean_list( $facts['insecure'] ?? array() );
			if ( $insecure ) {
				$add( 'mixed_content', 'issue', __( 'Insecure files on a secure page', 'seoward' ), sprintf( /* translators: 1: number of files, 2: addresses. */ _n( '%1$d file loads over http://, which browsers block or warn about: %2$s', '%1$d files load over http://, which browsers block or warn about: %2$s', count( $insecure ), 'seoward' ), count( $insecure ), implode( ', ', array_slice( $insecure, 0, 3 ) ) ) );
			}
			$http = (int) ( $facts['http_links'] ?? 0 );
			if ( $http > 0 ) {
				$add( 'http_links', 'notice', /* translators: %d: number of links. */
				sprintf( _n( '%d link to this site uses http://', '%d links to this site use http://', $http, 'seoward' ), $http ), __( 'Each one goes through a redirect. Change them to https://.', 'seoward' ) );
			}
		}

		$lang = strtolower( substr( (string) ( $facts['lang'] ?? '' ), 0, 2 ) );
		$want = strtolower( substr( (string) ( $ctx['lang'] ?? '' ), 0, 2 ) );
		if ( '' === $lang ) {
			$add( 'lang_missing', 'notice', __( 'The page does not say its language', 'seoward' ), __( 'The theme\'s <html> tag has no lang attribute (language_attributes()).', 'seoward' ) );
		} elseif ( '' !== $want && $lang !== $want ) {
			$add( 'lang_differs', 'notice', __( 'The page language is not the site language', 'seoward' ), sprintf( /* translators: 1: page language, 2: site language. */ __( 'The page says "%1$s", the site is set to "%2$s".', 'seoward' ), (string) $facts['lang'], (string) $ctx['lang'] ) );
		}

		return $out;
	}

	/** Text as search engines compare it: entities decoded, spaces collapsed. */
	public static function norm( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** An address without its scheme or trailing slash, for comparing. */
	public static function url_norm( $url ) {
		return strtolower( rtrim( (string) preg_replace( '#^https?://(www\.)?#i', '', (string) $url ), '/' ) );
	}

	/** A host without www. */
	public static function host( $host ) {
		return (string) preg_replace( '/^www\./', '', strtolower( (string) $host ) );
	}

	/** @param mixed $list Strings; empty ones dropped. */
	private static function clean_list( $list ) {
		$out = array();
		foreach ( (array) $list as $item ) {
			if ( is_string( $item ) && '' !== trim( $item ) ) {
				$out[] = trim( $item );
			}
		}
		return $out;
	}
}
