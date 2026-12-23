<?php
/**
 * Front-end output: the only thing Seoward adds to a page.
 *
 * Works through WordPress's own filters wherever one exists, so themes and
 * other plugins (Eventward's crawl rules, for one) keep their say:
 * - title: `pre_get_document_title` (themes declaring `title-tag` support)
 * - robots: `wp_robots` (only ever adds noindex/nofollow/nosnippet, never removes)
 * - canonical on single items: `get_canonical_url`
 * The meta description, every canonical (core's rel_canonical is replaced so
 * singles and listings print alike), social tags and schema are printed here. No scripts, no styles, no credit comment.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Head {

	/**
	 * Whether the theme prints WordPress's document title, which SEOWard
	 * filters: classic themes that declare "title-tag" support, and every
	 * block theme (core prints the title for them).
	 *
	 * @return bool
	 */
	public static function theme_prints_title() {
		return current_theme_supports( 'title-tag' ) || ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() );
	}

	public static function hooks() {
		// After the main query, so conditionals work; before any head output.
		add_action( 'wp', array( __CLASS__, 'setup' ) );
	}

	public static function setup() {
		if ( is_admin() || Seoward_Compat::standby() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 15 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 20, 2 );
		add_action( 'wp_head', array( __CLASS__, 'output' ), 1 );
		// Every canonical comes from output(), singles and listings alike, so
		// they all look the same and sit in the same place.
		remove_action( 'wp_head', 'rel_canonical' );
	}

	/**
	 * Document title. A short-circuited title is printed as returned, so it
	 * is escaped here (WordPress escapes only the titles it builds itself).
	 *
	 * @param string $title Title so far ('' unless another filter set one).
	 * @return string
	 */
	public static function title( $title ) {
		$resolved = Seoward_Resolver::current();
		return $resolved ? esc_html( $resolved['title'] ) : $title;
	}

	/**
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		$resolved = Seoward_Resolver::current();
		if ( ! $resolved ) {
			return $robots;
		}
		if ( $resolved['noindex'] ) {
			$robots['noindex'] = true;
			if ( empty( $robots['nofollow'] ) && ! $resolved['nofollow'] ) {
				$robots['follow'] = true; // Keep link discovery through pages kept out of the index.
			}
		}
		if ( $resolved['nofollow'] ) {
			$robots['nofollow'] = true;
			unset( $robots['follow'] );
		}
		if ( ! empty( $resolved['nosnippet'] ) ) {
			// Also covers Google's AI Overviews and AI Mode; a snippet limit would contradict it.
			$robots['nosnippet'] = true;
			unset( $robots['max-snippet'] );
		}
		foreach ( Seoward_Meta::robots_extra( $resolved['robots_extra'] ?? '' ) as $rule => $value ) {
			if ( 'max-snippet' !== $rule || empty( $robots['nosnippet'] ) ) {
				$robots[ $rule ] = $value; // The page's own limit replaces core's max-image-preview:large.
			}
		}
		return $robots;
	}

	/**
	 * A custom canonical on the item being viewed.
	 *
	 * @param string  $url  Canonical WordPress chose.
	 * @param WP_Post $post Post it is for.
	 * @return string
	 */
	public static function canonical( $url, $post ) {
		if ( ! $post instanceof WP_Post || get_queried_object_id() !== $post->ID ) {
			return $url;
		}
		$resolved = Seoward_Resolver::current();
		return $resolved && '' !== $resolved['canonical'] ? $resolved['canonical'] : $url;
	}

	public static function output() {
		$resolved = Seoward_Resolver::current();
		if ( ! $resolved ) {
			return;
		}

		if ( '' !== $resolved['description'] ) {
			printf( '<meta name="description" content="%s">' . "\n", esc_attr( $resolved['description'] ) );
		}

		// A page kept out of search gets no canonical: the two signals contradict each other.
		if ( ! self::final_noindex() ) {
			// Singles: WordPress's own URL (pagination included, our override via
			// get_canonical_url). Listings, which WordPress leaves out: the resolver's.
			$canonical = is_singular() ? (string) wp_get_canonical_url( get_queried_object_id() ) : $resolved['canonical'];
			if ( '' !== $canonical ) {
				printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $canonical ) );
			}
		}

		if ( is_front_page() ) {
			self::verification_output();
		}

		Seoward_Social::output( $resolved );

		$schema = Seoward_Schema::current();
		if ( $schema ) {
			// JSON with < and > hex-escaped, so it cannot close the script tag.
			wp_print_inline_script_tag( (string) wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Webmaster tools that verify a site with a meta tag: key => label, tag name.
	 *
	 * @return array<string,array{label:string,meta:string}>
	 */
	public static function verification_services() {
		return array(
			'google'    => array( 'label' => __( 'Google Search Console', 'seoward' ), 'meta' => 'google-site-verification' ),
			'bing'      => array( 'label' => __( 'Bing Webmaster Tools', 'seoward' ), 'meta' => 'msvalidate.01' ),
			'yandex'    => array( 'label' => __( 'Yandex Webmaster', 'seoward' ), 'meta' => 'yandex-verification' ),
			'baidu'     => array( 'label' => __( 'Baidu Webmaster Tools', 'seoward' ), 'meta' => 'baidu-site-verification' ),
			'pinterest' => array( 'label' => __( 'Pinterest', 'seoward' ), 'meta' => 'p:domain_verify' ),
		);
	}

	/** Stored verification codes, one per service ('' when none). */
	public static function verification_settings() {
		$stored = Seoward_Settings::get( 'verification' );
		$out    = array();
		foreach ( array_keys( self::verification_services() ) as $key ) {
			$out[ $key ] = is_array( $stored ) && isset( $stored[ $key ] ) ? (string) $stored[ $key ] : '';
		}
		return $out;
	}

	/**
	 * Clean verification input. Takes the code itself or the whole meta tag
	 * the service shows, and keeps only the code.
	 *
	 * @param array $raw Input.
	 * @return array
	 */
	public static function sanitize_verification( array $raw ) {
		$clean = array();
		foreach ( array_keys( self::verification_services() ) as $key ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';
			if ( preg_match( '/content\s*=\s*["\']([^"\']*)["\']/i', $value, $m ) ) {
				$value = $m[1];
			}
			$value = preg_replace( '/[^A-Za-z0-9_\-.=+\/]/', '', $value );
			if ( '' !== $value ) {
				$clean[ $key ] = substr( $value, 0, 200 );
			}
		}
		return $clean;
	}

	/** The verification meta tags (home page only). */
	private static function verification_output() {
		$codes = self::verification_settings();
		foreach ( self::verification_services() as $key => $service ) {
			if ( '' !== $codes[ $key ] ) {
				printf( '<meta name="%s" content="%s">' . "\n", esc_attr( $service['meta'] ), esc_attr( $codes[ $key ] ) );
			}
		}
	}

	/**
	 * Whether this page is kept out of search, counting every plugin's
	 * `wp_robots` filters (Eventward's dated calendar pages, for one) but not
	 * "Discourage search engines": that blankets a whole staging site, which
	 * should still print what the live site will.
	 *
	 * @return bool
	 */
	public static function final_noindex() {
		$priority = has_filter( 'wp_robots', 'wp_robots_noindex' );
		if ( false !== $priority ) {
			remove_filter( 'wp_robots', 'wp_robots_noindex', $priority );
		}
		$robots = apply_filters( 'wp_robots', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter, run to read the page's final robots rules.
		if ( false !== $priority ) {
			add_filter( 'wp_robots', 'wp_robots_noindex', $priority );
		}
		return ! empty( $robots['noindex'] );
	}
}
