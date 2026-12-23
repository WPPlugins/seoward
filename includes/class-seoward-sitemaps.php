<?php
/**
 * Sitemaps: extends WordPress's own (wp-sitemap.xml) instead of replacing it.
 *
 * - Leaves out whole post types, taxonomies and the author sitemap whose
 *   template is noindex (attachments, post formats, or a type the owner keeps
 *   out of search, such as one that only feeds cards on other pages), and the
 *   ones ticked off on the Sitemaps screen.
 * - Leaves out single items set to noindex, and page builders' templates
 *   (Bricks templates...) unless ticked on the Sitemaps screen.
 * - Author archives are out by default (`exclude` defaults to `author`).
 * - Adds lastmod to posts.
 * - Addresses: with the `index` style (default) the sitemap answers at
 *   /sitemap_index.xml and lists its parts as post-sitemap.xml,
 *   category-sitemap2.xml, author-sitemap.xml: the names Yoast, Rank Math,
 *   AIOSEO and SEOPress use, so a sitemap already submitted to Search Console
 *   keeps working after a switch. /sitemap.xml and /sitemaps.xml redirect to
 *   it. With the `core` style those addresses redirect to WordPress's own.
 *   wp-sitemap.xml always works. Content is always WordPress's: these are
 *   other addresses for the same providers, routed on parse_request (no
 *   rewrite rules to flush).
 *
 * WordPress turns sitemaps off while "Discourage search engines" is ticked,
 * so on a staging site every sitemap address is a 404 until launch.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Sitemaps {

	const STYLES = array( 'index', 'core' );

	/** Index addresses other SEO plugins use: sitemap_index.xml (Yoast, Rank Math), sitemap.xml (AIOSEO), sitemaps.xml (SEOPress). */
	const INDEX_ALIASES = array( 'sitemap_index.xml', 'sitemap.xml', 'sitemaps.xml' );

	const MAX_URLS_MIN = 100;
	const MAX_URLS_MAX = 2000; // WordPress's own default and ceiling for one sitemap page.

	/** @var bool Whether this request was routed here (keeps redirect_canonical off it). */
	private static $routed = false;

	/** @var array|null Request cache of names(). */
	private static $names = null;

	public static function hooks() {
		// Before WordPress registers its providers (init 10), or wp_sitemaps_add_provider comes too late.
		add_action( 'init', array( __CLASS__, 'setup' ), 9 );
	}

	public static function setup() {
		if ( Seoward_Compat::standby() ) {
			return; // The other SEO plugin decides.
		}
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'enabled' ) );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'post_types' ), 20 ); // After Bricks, which takes its templates out.
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'taxonomies' ) );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'skip_noindex' ) );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( __CLASS__, 'skip_noindex' ) );
		add_filter( 'wp_sitemaps_posts_entry', array( __CLASS__, 'lastmod' ), 10, 2 );
		add_filter( 'wp_sitemaps_max_urls', array( __CLASS__, 'max_urls' ) );
		add_filter( 'wp_sitemaps_index_entry', array( __CLASS__, 'index_entry' ), 10, 4 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 1, 2 );
		add_action( 'parse_request', array( __CLASS__, 'route' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'keep_address' ) );
	}

	/* ---------------------------------------------------------------------
	 * Settings (under `sitemaps` in seoward_settings)
	 * ------------------------------------------------------------------ */

	public static function defaults() {
		return array(
			'enabled'  => 1,
			'style'    => 'index',
			'exclude'  => array( 'author' ), // Template-style keys: pt_{type}, tax_{taxonomy}, author. Author archives rarely earn a place.
			'builders' => array(), // Page builder template types let in on purpose (pt_bricks_template...): off unless ticked.
			'max_urls' => self::MAX_URLS_MAX,
		);
	}

	public static function settings() {
		$stored = Seoward_Settings::get( 'sitemaps' );
		return array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::defaults() ) : array() );
	}

	/**
	 * @param array $raw Unslashed input.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$current = self::settings();
		$clean   = array(
			'enabled'  => array_key_exists( 'enabled', $raw ) ? ( empty( $raw['enabled'] ) ? 0 : 1 ) : $current['enabled'],
			'style'    => isset( $raw['style'] ) && in_array( $raw['style'], self::STYLES, true ) ? $raw['style'] : $current['style'],
			'exclude'  => $current['exclude'],
			'builders' => $current['builders'],
			'max_urls' => isset( $raw['max_urls'] ) ? min( self::MAX_URLS_MAX, max( self::MAX_URLS_MIN, (int) $raw['max_urls'] ) ) : $current['max_urls'],
		);
		if ( isset( $raw['parts'] ) ) {
			// The screen sends the parts it showed and the ticked ones; parts it did not
			// show (a post type whose plugin is off for now) keep their setting.
			$shown    = (array) $raw['parts'];
			$include  = isset( $raw['include'] ) ? (array) $raw['include'] : array();
			$builders = array_intersect( $shown, self::builder_keys() );
			$shown    = array_diff( $shown, $builders );

			$raw['exclude']  = array_merge( array_diff( $current['exclude'], $shown ), array_diff( $shown, $include ) );
			$raw['builders'] = array_merge( array_diff( $current['builders'], $builders ), array_intersect( $builders, $include ) );
		}
		if ( isset( $raw['builders'] ) ) {
			$clean['builders'] = array_values( array_intersect( array_unique( array_filter( (array) $raw['builders'], 'is_string' ) ), self::builder_keys() ) );
		}
		if ( isset( $raw['exclude'] ) ) {
			$clean['exclude'] = array();
			foreach ( (array) $raw['exclude'] as $key ) {
				if ( is_string( $key ) && preg_match( '/^(author|(pt|tax)_[a-z0-9_\-]+)$/', $key ) ) {
					$clean['exclude'][] = $key;
				}
			}
			$clean['exclude'] = array_values( array_unique( $clean['exclude'] ) );
		}
		return $clean;
	}

	/**
	 * What can go in the sitemap, for the screen and the abilities.
	 *
	 * @return array<string,array{label:string,noindex:bool,included:bool}> Keyed pt_{type}, tax_{taxonomy}, author.
	 */
	public static function parts() {
		$settings = self::settings();
		$parts    = array();
		$add      = function ( $key, $label ) use ( &$parts, $settings ) {
			$noindex       = (bool) Seoward_Settings::template( $key )['noindex'];
			$parts[ $key ] = array(
				'label'    => $label,
				'noindex'  => $noindex,
				'included' => ! $noindex && ! in_array( $key, $settings['exclude'], true ),
				'builder'  => false,
			);
		};
		foreach ( Seoward_Meta::post_types() as $type ) {
			$object = get_post_type_object( $type );
			if ( $object && is_post_type_viewable( $object ) ) {
				$add( 'pt_' . $type, $object->labels->name );
			}
		}
		foreach ( Seoward_Meta::content_taxonomies() as $tax ) {
			$add( 'tax_' . $tax, get_taxonomy( $tax )->labels->name );
		}
		$add( 'author', __( 'Author archives', 'seoward' ) );
		foreach ( self::builder_keys() as $key ) {
			$parts[ $key ] = array(
				/* translators: %s: post type name, e.g. Templates. */
				'label'    => sprintf( __( '%s (page builder)', 'seoward' ), get_post_type_object( substr( $key, 3 ) )->labels->name ),
				'noindex'  => false,
				'included' => in_array( $key, $settings['builders'], true ),
				'builder'  => true,
			);
		}
		return $parts;
	}

	/**
	 * Page builder template types registered here and viewable (Bricks templates...): pt_{type} keys.
	 *
	 * @return string[]
	 */
	public static function builder_keys() {
		$keys = array();
		foreach ( Seoward_Meta::BUILDER_TYPES as $type ) {
			$object = get_post_type_object( $type );
			if ( $object && $object->public && is_post_type_viewable( $object ) ) {
				$keys[] = 'pt_' . $type;
			}
		}
		return $keys;
	}

	/** Whether WordPress serves sitemaps right now (on, search engines allowed, no other SEO plugin in charge). */
	public static function live() {
		return function_exists( 'wp_sitemaps_get_server' ) && wp_sitemaps_get_server()->sitemaps_enabled();
	}

	/** Whether the Yoast-style addresses are the ones listed (they need pretty permalinks). */
	private static function pretty() {
		global $wp_rewrite;
		return 'index' === self::settings()['style'] && $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks();
	}

	/** The address to submit to search engines. */
	public static function index_url() {
		if ( Seoward_Compat::standby() || ! self::pretty() ) {
			// Core's own address: /wp-sitemap.xml, or ?sitemap=index on plain permalinks.
			return function_exists( 'get_sitemap_url' ) && get_sitemap_url( 'index' ) ? (string) get_sitemap_url( 'index' ) : home_url( '/wp-sitemap.xml' );
		}
		return home_url( '/sitemap_index.xml' );
	}

	/* ---------------------------------------------------------------------
	 * Core filters
	 * ------------------------------------------------------------------ */

	/**
	 * @param bool $enabled WordPress's decision (false while search engines are discouraged).
	 * @return bool
	 */
	public static function enabled( $enabled ) {
		return $enabled && self::settings()['enabled'];
	}

	/**
	 * Post types in the sitemap: the ones Seoward covers whose template is indexable.
	 *
	 * @param WP_Post_Type[] $types Post types keyed by name.
	 * @return WP_Post_Type[]
	 */
	public static function post_types( $types ) {
		$covered = Seoward_Meta::post_types();
		$exclude = self::settings()['exclude'];
		$extra   = self::settings()['builders'];
		foreach ( $extra as $key ) {
			$object = get_post_type_object( substr( $key, 3 ) );
			if ( $object && in_array( $key, self::builder_keys(), true ) ) {
				$types[ $object->name ] = $object;
			}
		}
		foreach ( array_keys( $types ) as $name ) {
			if ( in_array( 'pt_' . $name, $extra, true ) ) {
				continue; // A page builder's templates, let in on purpose.
			}
			if ( ! in_array( $name, $covered, true ) || in_array( 'pt_' . $name, $exclude, true ) || Seoward_Settings::template( 'pt_' . $name )['noindex'] ) {
				unset( $types[ $name ] );
			}
		}
		return $types;
	}

	/**
	 * @param WP_Taxonomy[] $taxes Taxonomies keyed by name.
	 * @return WP_Taxonomy[]
	 */
	public static function taxonomies( $taxes ) {
		$covered = Seoward_Meta::taxonomies();
		$exclude = self::settings()['exclude'];
		foreach ( array_keys( $taxes ) as $name ) {
			if ( ! in_array( $name, $covered, true ) || in_array( 'tax_' . $name, $exclude, true ) || Seoward_Settings::template( 'tax_' . $name )['noindex'] ) {
				unset( $taxes[ $name ] );
			}
		}
		return $taxes;
	}

	/**
	 * Drop the author sitemap when author archives are noindex or ticked off.
	 *
	 * @param WP_Sitemaps_Provider|false $provider Provider.
	 * @param string                     $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public static function provider( $provider, $name ) {
		if ( 'users' !== $name ) {
			return $provider;
		}
		return Seoward_Settings::template( 'author' )['noindex'] || in_array( 'author', self::settings()['exclude'], true ) ? false : $provider;
	}

	/**
	 * Leave out items set to noindex on their own.
	 *
	 * @param array $args WP_Query or WP_Term_Query arguments.
	 * @return array
	 */
	public static function skip_noindex( $args ) {
		$skip = array(
			'relation' => 'OR',
			array(
				'key'     => Seoward_Meta::PREFIX . 'robots',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => Seoward_Meta::PREFIX . 'robots',
				'value'   => 'noindex',
				'compare' => '!=',
			),
		);
		$args['meta_query'] = empty( $args['meta_query'] ) ? $skip : array( 'relation' => 'AND', $args['meta_query'], $skip ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- sitemap pages are cached by crawlers and generated rarely.
		/**
		 * Filter pages that never belong in the sitemap (WooCommerce's cart, checkout and account pages).
		 *
		 * @param int[] $ids Post IDs.
		 */
		$never = array_filter( array_map( 'intval', (array) apply_filters( 'seoward_sitemap_exclude_ids', array() ) ) );
		if ( $never && isset( $args['post_type'] ) ) {
			$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), $never ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a handful of IDs, sitemap pages only.
		}
		return $args;
	}

	/**
	 * @param array   $entry Sitemap entry.
	 * @param WP_Post $post  Post.
	 * @return array
	 */
	public static function lastmod( $entry, $post ) {
		$modified = (int) get_post_modified_time( 'U', true, $post );
		$bricks   = (int) get_post_meta( $post->ID, Seoward_Compat::BRICKS_MODIFIED, true );
		$entry['lastmod'] = gmdate( 'c', max( $modified, $bricks ) );
		return $entry;
	}

	/** Addresses per sitemap page. */
	public static function max_urls() {
		return (int) self::settings()['max_urls'];
	}

	/**
	 * List the parts of the index under their Yoast-style names.
	 *
	 * @param array  $entry       Index entry ('loc').
	 * @param string $object_type post, term or user (the provider's object type, not its name).
	 * @param string $subtype     Post type or taxonomy ('' for users).
	 * @param int    $page        Page number.
	 * @return array
	 */
	public static function index_entry( $entry, $object_type, $subtype, $page ) {
		$providers = array(
			'post' => 'posts',
			'term' => 'taxonomies',
			'user' => 'users',
		);
		$url       = self::pretty() && isset( $providers[ $object_type ] ) ? self::part_url( $providers[ $object_type ], $subtype, $page ) : '';
		if ( '' !== $url ) {
			$entry['loc'] = $url;
		}
		return $entry;
	}

	/**
	 * Point robots.txt at the address in use (WordPress adds its own at priority 0).
	 *
	 * @param string $output Robots.txt so far.
	 * @return string
	 */
	public static function robots_txt( $output ) {
		return str_replace( esc_url( home_url( '/wp-sitemap.xml' ) ), esc_url( self::index_url() ), (string) $output );
	}

	/* ---------------------------------------------------------------------
	 * Addresses
	 * ------------------------------------------------------------------ */

	/**
	 * Name => provider and subtype for every sitemap part there is now: post
	 * types, then taxonomies, then `author`. A name taken twice keeps its first
	 * owner; the later one is listed under WordPress's address.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function names() {
		if ( null !== self::$names ) {
			return self::$names;
		}
		$server = wp_sitemaps_get_server();
		$names  = array();
		foreach ( array( 'posts', 'taxonomies' ) as $name ) {
			$provider = $server->registry->get_provider( $name );
			if ( $provider ) {
				foreach ( array_keys( $provider->get_object_subtypes() ) as $subtype ) {
					if ( ! isset( $names[ $subtype ] ) ) {
						$names[ $subtype ] = array( $name, $subtype );
					}
				}
			}
		}
		if ( $server->registry->get_provider( 'users' ) && ! isset( $names['author'] ) ) {
			$names['author'] = array( 'users', '' );
		}
		self::$names = $names;
		return $names;
	}

	/**
	 * Yoast-style address of one sitemap page, or '' when the name belongs to another part.
	 *
	 * @param string $provider posts, taxonomies or users.
	 * @param string $subtype  Post type or taxonomy.
	 * @param int    $page     Page number.
	 * @return string
	 */
	public static function part_url( $provider, $subtype, $page = 1 ) {
		$name  = 'users' === $provider ? 'author' : $subtype;
		$names = self::names();
		if ( ! isset( $names[ $name ] ) || array( $provider, (string) $subtype ) !== $names[ $name ] ) {
			return '';
		}
		return home_url( '/' . $name . '-sitemap' . ( $page > 1 ? (int) $page : '' ) . '.xml' );
	}

	/**
	 * Serve or redirect the other plugins' sitemap addresses.
	 *
	 * @param WP $wp Request.
	 */
	public static function route( $wp ) {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . '/';
		if ( 0 !== strpos( $path, $home ) || '.xml' !== substr( $path, -4 ) ) {
			return;
		}
		$file = substr( $path, strlen( $home ) );
		if ( in_array( $file, self::INDEX_ALIASES, true ) ) {
			$part = array( 'index', '', 1 );
		} elseif ( preg_match( '/^([a-z0-9_\-]+)-sitemap(\d*)\.xml$/', $file, $m ) ) {
			$names = self::names();
			if ( ! isset( $names[ $m[1] ] ) ) {
				return; // Not a sitemap here: WordPress answers (usually a 404).
			}
			$part = array( $names[ $m[1] ][0], $names[ $m[1] ][1], max( 1, (int) $m[2] ) );
		} else {
			return;
		}
		if ( ! self::live() ) {
			return;
		}

		$pretty = self::pretty();
		if ( 'index' === $part[0] && $pretty && 'sitemap_index.xml' !== $file ) {
			wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301, 'SEOWard' );
			exit;
		}
		if ( ! $pretty ) {
			$target = get_sitemap_url( $part[0], $part[1], $part[2] );
			if ( $target ) {
				wp_safe_redirect( $target, 301, 'SEOWard' );
				exit;
			}
			return;
		}

		// Hand the request to WordPress's sitemap, as its own rewrite rules would.
		self::$routed     = true;
		$wp->query_vars   = array_filter(
			array(
				'sitemap'         => $part[0],
				'sitemap-subtype' => $part[1],
				'paged'           => 'index' === $part[0] ? 0 : $part[2],
			)
		);
		$wp->matched_rule = '';
	}

	/**
	 * Keep a routed request on its own address (WordPress would send it to wp-sitemap-*.xml).
	 *
	 * @param string|false $redirect Redirect address.
	 * @return string|false
	 */
	public static function keep_address( $redirect ) {
		return self::$routed ? false : $redirect;
	}
}
