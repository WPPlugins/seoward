<?php
/**
 * How each SEO plugin's stored data maps onto Seoward's: per post, per term
 * and site-wide. Pure PHP with no WordPress calls: Seoward_Import reads the
 * raw data and hands it here, so tests/import-test.php can check every
 * mapping with plain `php` and fixtures shaped like the real storage
 * (taken from Yoast 28, Rank Math 1.0 and AIOSEO 5 on a test site).
 * Rank Math's schema builder blocks go through Seoward_Import_Rm_Schema.
 *
 * Item results: array(
 *   'fields'  => Seoward field => value (only what the source really sets),
 *   'schema'  => Seoward schema type key or '',
 *   'unknown' => variables with no Seoward token (as written in the source),
 *   'skipped' => features Seoward has no place for (see SKIPPED),
 * )
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Import_Map {

	/** Features the importer leaves behind, by key (labels live in Seoward_Import). */
	const SKIPPED = array( 'robots_advanced', 'schema', 'share_image_source' );

	/** Seoward's page and entity schema types an imported type can become. */
	const SCHEMA_TYPES = array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'FAQPage', 'Article', 'BlogPosting', 'NewsArticle', 'Service', 'Product', 'Event', 'Person', 'LocalBusiness' );

	/* ---------------------------------------------------------------------
	 * Yoast SEO
	 * ------------------------------------------------------------------ */

	/**
	 * One post's Yoast meta (`_yoast_wpseo_*`, prefix removed).
	 *
	 * @param array $meta Key => value.
	 * @param array $ctx  noindex (Yoast's template for this type is noindex), article_default (Yoast's default article type for it).
	 * @return array
	 */
	public static function yoast_post( array $meta, array $ctx = array() ) {
		$out = self::result();
		self::text( $out, 'title', $meta['title'] ?? '', 'yoast' );
		self::text( $out, 'description', $meta['metadesc'] ?? '', 'yoast' );

		$noindex = (string) ( $meta['meta-robots-noindex'] ?? '' );
		if ( '1' === $noindex ) {
			$out['fields']['robots'] = 'noindex';
		} elseif ( '2' === $noindex && ! empty( $ctx['noindex'] ) ) {
			$out['fields']['robots'] = 'index'; // Only meaningful where the template keeps the type out.
		}
		if ( '1' === (string) ( $meta['meta-robots-nofollow'] ?? '' ) ) {
			$out['fields']['nofollow'] = true;
		}
		self::url( $out, 'canonical', $meta['canonical'] ?? '' );

		self::text( $out, 'share_title', self::first( $meta['opengraph-title'] ?? '', $meta['twitter-title'] ?? '' ), 'yoast' );
		self::text( $out, 'share_description', self::first( $meta['opengraph-description'] ?? '', $meta['twitter-description'] ?? '' ), 'yoast' );
		self::url( $out, 'share_image', self::first( $meta['opengraph-image'] ?? '', $meta['twitter-image'] ?? '' ) );

		self::keyword( $out, $meta['focuskw'] ?? '' );
		$adv = array_diff( array_filter( array_map( 'trim', explode( ',', (string) ( $meta['meta-robots-adv'] ?? '' ) ) ) ), array( '-', 'none' ) );
		if ( in_array( 'nosnippet', $adv, true ) ) {
			$out['fields']['nosnippet'] = true;
		}
		self::robots_extra( $out, array_diff( $adv, array( 'nosnippet' ) ) );
		self::line( $out, 'breadcrumb_title', $meta['bctitle'] ?? '' );
		foreach ( $meta as $key => $value ) {
			if ( 0 === strpos( (string) $key, 'primary_' ) ) {
				self::primary( $out, substr( (string) $key, 8 ), $value );
			}
		}

		// Yoast keeps a page type (FAQPage...) and an article type (NewsArticle...) per post; Seoward one type.
		$page    = (string) ( $meta['schema_page_type'] ?? '' );
		$article = (string) ( $meta['schema_article_type'] ?? '' );
		if ( '' !== $page && 'WebPage' !== $page ) {
			self::schema( $out, $page );
		} elseif ( '' !== $article && 'None' !== $article && $article !== ( $ctx['article_default'] ?? '' ) ) {
			self::schema( $out, $article );
		}
		return $out;
	}

	/**
	 * One term's Yoast values (from the `wpseo_taxonomy_meta` option).
	 *
	 * @param array $meta wpseo_* => value.
	 * @param array $ctx  noindex (Yoast's template for this taxonomy is noindex).
	 * @return array
	 */
	public static function yoast_term( array $meta, array $ctx = array() ) {
		$out = self::result();
		self::text( $out, 'title', $meta['wpseo_title'] ?? '', 'yoast' );
		self::text( $out, 'description', $meta['wpseo_desc'] ?? '', 'yoast' );
		$noindex = (string) ( $meta['wpseo_noindex'] ?? '' );
		if ( 'noindex' === $noindex ) {
			$out['fields']['robots'] = 'noindex';
		} elseif ( 'index' === $noindex && ! empty( $ctx['noindex'] ) ) {
			$out['fields']['robots'] = 'index';
		}
		self::url( $out, 'canonical', $meta['wpseo_canonical'] ?? '' );
		self::text( $out, 'share_title', self::first( $meta['wpseo_opengraph-title'] ?? '', $meta['wpseo_twitter-title'] ?? '' ), 'yoast' );
		self::text( $out, 'share_description', self::first( $meta['wpseo_opengraph-description'] ?? '', $meta['wpseo_twitter-description'] ?? '' ), 'yoast' );
		self::url( $out, 'share_image', self::first( $meta['wpseo_opengraph-image'] ?? '', $meta['wpseo_twitter-image'] ?? '' ) );
		self::keyword( $out, $meta['wpseo_focuskw'] ?? '' );
		self::line( $out, 'breadcrumb_title', $meta['wpseo_bctitle'] ?? '' );
		return $out;
	}

	/**
	 * Yoast's site-wide settings.
	 *
	 * @param array $titles   The `wpseo_titles` option.
	 * @param array $social   The `wpseo_social` option.
	 * @param array $ctx      post_types, taxonomies (names Seoward covers), archives (post types with an archive), person_name, business_types.
	 * @return array See site_result().
	 */
	public static function yoast_site( array $titles, array $social, array $ctx ) {
		$out = self::site_result();

		$sep = (string) ( $titles['separator'] ?? '' );
		self::separator( $out, Seoward_Import_Vars::YOAST_SEPARATORS[ $sep ] ?? '' );

		$map = array(
			'home'      => array( 'title-home-wpseo', 'metadesc-home-wpseo', '' ),
			'author'    => array( 'title-author-wpseo', 'metadesc-author-wpseo', 'noindex-author-wpseo' ),
			'date'      => array( 'title-archive-wpseo', 'metadesc-archive-wpseo', 'noindex-archive-wpseo' ),
			'search'    => array( 'title-search-wpseo', '', '' ),
			'not_found' => array( 'title-404-wpseo', '', '' ),
		);
		foreach ( (array) ( $ctx['post_types'] ?? array() ) as $type ) {
			$map[ 'pt_' . $type ] = array( 'title-' . $type, 'metadesc-' . $type, 'noindex-' . $type );
		}
		foreach ( (array) ( $ctx['archives'] ?? array() ) as $type ) {
			$map[ 'archive_' . $type ] = array( 'title-ptarchive-' . $type, 'metadesc-ptarchive-' . $type, 'noindex-ptarchive-' . $type );
		}
		foreach ( (array) ( $ctx['taxonomies'] ?? array() ) as $tax ) {
			$map[ 'tax_' . $tax ] = array( 'title-tax-' . $tax, 'metadesc-tax-' . $tax, 'noindex-tax-' . $tax );
		}
		foreach ( $map as $key => $keys ) {
			self::template(
				$out,
				$key,
				'' !== $keys[0] && isset( $titles[ $keys[0] ] ) ? (string) $titles[ $keys[0] ] : null,
				'' !== $keys[1] && isset( $titles[ $keys[1] ] ) ? (string) $titles[ $keys[1] ] : null,
				'' !== $keys[2] && array_key_exists( $keys[2], $titles ) ? ! empty( $titles[ $keys[2] ] ) : null,
				'yoast'
			);
		}
		// Pages Yoast redirects away (attachment pages, author or date archives) stay out of search.
		foreach ( array(
			'pt_attachment' => 'disable-attachment',
			'author'        => 'disable-author',
			'date'          => 'disable-date',
		) as $key => $flag ) {
			if ( ! empty( $titles[ $flag ] ) ) {
				$out['templates'][ $key ]['noindex'] = 1;
			}
		}

		if ( 'person' === ( $titles['company_or_person'] ?? '' ) ) {
			$out['schema']['type'] = 'Person';
			self::schema_text( $out, 'name', $ctx['person_name'] ?? '' );
			self::schema_url( $out, 'logo', $titles['person_logo'] ?? '' );
		} elseif ( 'company' === ( $titles['company_or_person'] ?? '' ) ) {
			$out['schema']['type'] = 'Organization';
			self::schema_text( $out, 'name', $titles['company_name'] ?? '' );
			self::schema_url( $out, 'logo', $titles['company_logo'] ?? '' );
		}
		$profiles = array( $social['facebook_site'] ?? '' );
		if ( ! empty( $social['twitter_site'] ) ) {
			$profiles[] = self::x_profile( $social['twitter_site'] );
		}
		$profiles = array_merge( $profiles, (array) ( $social['other_social_urls'] ?? array() ) );
		self::same_as( $out, $profiles );
		self::schema_url( $out, 'default_image', $social['og_default_image'] ?? '', 'social' );
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Rank Math
	 * ------------------------------------------------------------------ */

	/**
	 * One post's or term's Rank Math meta (`rank_math_*`, prefix removed, values unserialised).
	 *
	 * @param array $meta Key => value.
	 * @param array $ctx  noindex (Rank Math's template for this type or taxonomy is noindex).
	 * @return array
	 */
	public static function rankmath_item( array $meta, array $ctx = array() ) {
		$out = self::result();
		self::text( $out, 'title', $meta['title'] ?? '', 'rankmath' );
		self::text( $out, 'description', $meta['description'] ?? '', 'rankmath' );

		$robots = array_map( 'strval', (array) ( $meta['robots'] ?? array() ) );
		if ( in_array( 'noindex', $robots, true ) ) {
			$out['fields']['robots'] = 'noindex';
		} elseif ( in_array( 'index', $robots, true ) && ! empty( $ctx['noindex'] ) ) {
			$out['fields']['robots'] = 'index';
		}
		if ( in_array( 'nofollow', $robots, true ) ) {
			$out['fields']['nofollow'] = true;
		}
		if ( in_array( 'nosnippet', $robots, true ) ) {
			$out['fields']['nosnippet'] = true;
		}
		// noarchive and noimageindex are switches in the robots list; the max-* limits sit apart (-1 and "large" are no limit).
		$extra = array_diff( $robots, array( 'index', 'noindex', 'nofollow', 'follow', 'nosnippet' ) );
		foreach ( array_filter( (array) ( $meta['advanced_robots'] ?? array() ), array( __CLASS__, 'advanced_robot' ), ARRAY_FILTER_USE_BOTH ) as $rule => $limit ) {
			$extra[] = $rule . ':' . ( is_scalar( $limit ) ? $limit : '' );
		}
		self::robots_extra( $out, $extra );
		self::url( $out, 'canonical', $meta['canonical_url'] ?? '' );

		$x_own = 'off' === ( $meta['twitter_use_facebook'] ?? 'on' );
		self::text( $out, 'share_title', self::first( $meta['facebook_title'] ?? '', $x_own ? ( $meta['twitter_title'] ?? '' ) : '' ), 'rankmath' );
		self::text( $out, 'share_description', self::first( $meta['facebook_description'] ?? '', $x_own ? ( $meta['twitter_description'] ?? '' ) : '' ), 'rankmath' );
		self::url( $out, 'share_image', self::first( $meta['facebook_image'] ?? '', $x_own ? ( $meta['twitter_image'] ?? '' ) : '' ) );

		self::keyword( $out, $meta['focus_keyword'] ?? '' ); // Rank Math keeps several, comma-separated: the first is the main one.
		self::line( $out, 'breadcrumb_title', $meta['breadcrumb_title'] ?? '' );
		foreach ( $meta as $key => $value ) {
			$key = (string) $key;
			if ( 0 === strpos( $key, 'primary_' ) ) {
				self::primary( $out, substr( $key, 8 ), $value );
			}
			// Rank Math's schema builder (rank_math_schema_Article...) has its own format.
			// Posts: Seoward_Import hands the blocks to Seoward_Import_Rm_Schema (ctx schema_import).
			if ( 0 === strpos( $key, 'schema_' ) && ! empty( $value ) && empty( $ctx['schema_import'] ) ) {
				self::skip_if( $out, 'schema', 'yes' );
			}
		}
		return $out;
	}

	/** Max-snippet style limits are numbers (-1 = none); the rest are switches. */
	private static function advanced_robot( $value, $key ) {
		return in_array( $key, array( 'max-snippet', 'max-video-preview' ), true ) ? -1 !== (int) $value : ( 'max-image-preview' === $key ? 'large' !== $value : ! empty( $value ) );
	}

	/**
	 * Rank Math's site-wide settings.
	 *
	 * @param array $titles The `rank-math-options-titles` option.
	 * @param array $ctx    post_types, taxonomies, archives, business_types.
	 * @return array See site_result().
	 */
	public static function rankmath_site( array $titles, array $ctx ) {
		$out = self::site_result();
		self::separator( $out, html_entity_decode( (string) ( $titles['title_separator'] ?? '' ), ENT_QUOTES, 'UTF-8' ) );

		$global  = in_array( 'noindex', (array) ( $titles['robots_global'] ?? array() ), true );
		$noindex = static function ( $prefix ) use ( $titles, $global ) {
			if ( 'on' === ( $titles[ $prefix . '_custom_robots' ] ?? '' ) ) {
				return in_array( 'noindex', (array) ( $titles[ $prefix . '_robots' ] ?? array() ), true );
			}
			return $global;
		};

		$map = array(
			'home'      => array( 'homepage_title', 'homepage_description', 'homepage' ),
			'author'    => array( 'author_archive_title', 'author_archive_description', 'author' ),
			'date'      => array( 'date_archive_title', 'date_archive_description', 'date_archive' ),
			'search'    => array( 'search_title', '', '' ),
			'not_found' => array( '404_title', '', '' ),
		);
		foreach ( (array) ( $ctx['post_types'] ?? array() ) as $type ) {
			$map[ 'pt_' . $type ] = array( "pt_{$type}_title", "pt_{$type}_description", "pt_{$type}" );
		}
		foreach ( (array) ( $ctx['archives'] ?? array() ) as $type ) {
			$map[ 'archive_' . $type ] = array( "pt_{$type}_archive_title", "pt_{$type}_archive_description", '' );
		}
		foreach ( (array) ( $ctx['taxonomies'] ?? array() ) as $tax ) {
			$map[ 'tax_' . $tax ] = array( "tax_{$tax}_title", "tax_{$tax}_description", "tax_{$tax}" );
		}
		foreach ( $map as $key => $keys ) {
			// Rank Math stores robots for a type even when it follows the global setting.
			$robots = '' === $keys[2] ? null : ( 'home' === $key && ! isset( $titles['homepage_custom_robots'] ) ? null : $noindex( $keys[2] ) );
			if ( ( 'author' === $key && 'on' === ( $titles['disable_author_archives'] ?? '' ) ) || ( 'date' === $key && 'on' === ( $titles['disable_date_archives'] ?? '' ) ) ) {
				$robots = true; // Rank Math redirects these archives away.
			}
			self::template(
				$out,
				$key,
				'' !== $keys[0] && isset( $titles[ $keys[0] ] ) ? (string) $titles[ $keys[0] ] : null,
				'' !== $keys[1] && isset( $titles[ $keys[1] ] ) ? (string) $titles[ $keys[1] ] : null,
				$robots,
				'rankmath'
			);
		}

		$type = (string) ( $titles['knowledgegraph_type'] ?? '' );
		if ( 'person' === $type ) {
			$out['schema']['type'] = 'Person';
		} elseif ( 'company' === $type ) {
			$business = (string) ( $titles['local_business_type'] ?? '' );
			if ( in_array( $business, (array) ( $ctx['business_types'] ?? array() ), true ) ) {
				$out['schema']['type']          = 'LocalBusiness';
				$out['schema']['business_type'] = $business;
				// Only a real local business has opening hours and an address worth taking (Rank Math pre-fills hours).
				self::schema_text( $out, 'hours', self::rankmath_hours( (array) ( $titles['opening_hours'] ?? array() ) ) );
				$address = (array) ( $titles['local_address'] ?? array() );
				self::schema_text( $out, 'street', $address['streetAddress'] ?? '' );
				self::schema_text( $out, 'locality', $address['addressLocality'] ?? '' );
				self::schema_text( $out, 'region', $address['addressRegion'] ?? '' );
				self::schema_text( $out, 'postcode', $address['postalCode'] ?? '' );
				self::schema_text( $out, 'country', $address['addressCountry'] ?? '' );
				self::schema_text( $out, 'price', $titles['price_range'] ?? '' );
			} else {
				$out['schema']['type'] = 'Organization';
			}
		}
		if ( '' !== $type ) {
			self::schema_text( $out, 'name', $titles['knowledgegraph_name'] ?? '' );
			self::schema_url( $out, 'logo', $titles['knowledgegraph_logo'] ?? '' );
			self::schema_text( $out, 'email', $titles['email'] ?? '' );
			self::schema_text( $out, 'phone', $titles['phone'] ?? '' );
		}
		$profiles = array( $titles['social_url_facebook'] ?? '' );
		if ( ! empty( $titles['twitter_author_names'] ) ) {
			$profiles[] = self::x_profile( $titles['twitter_author_names'] );
		}
		$profiles = array_merge( $profiles, preg_split( '/[\r\n]+/', (string) ( $titles['social_additional_profiles'] ?? '' ) ) );
		self::same_as( $out, $profiles );
		self::schema_url( $out, 'default_image', $titles['open_graph_image'] ?? '', 'social' );
		return $out;
	}

	/**
	 * Rank Math's opening hours ({ day: Monday, time: 09:00-17:00 }) as schema.org lines.
	 *
	 * @param array $hours Rows.
	 * @return string
	 */
	private static function rankmath_hours( array $hours ) {
		$days  = array(
			'monday'    => 'Mo',
			'tuesday'   => 'Tu',
			'wednesday' => 'We',
			'thursday'  => 'Th',
			'friday'    => 'Fr',
			'saturday'  => 'Sa',
			'sunday'    => 'Su',
		);
		$lines = array();
		foreach ( $hours as $row ) {
			$day  = $days[ strtolower( (string) ( $row['day'] ?? '' ) ) ] ?? '';
			$time = preg_replace( '/\s+/', '', (string) ( $row['time'] ?? '' ) );
			if ( '' !== $day && preg_match( '/^\d{1,2}:\d{2}-\d{1,2}:\d{2}$/', $time ) ) {
				$lines[] = $day . ' ' . $time;
			}
		}
		return implode( "\n", $lines );
	}

	/* ---------------------------------------------------------------------
	 * All in One SEO
	 * ------------------------------------------------------------------ */

	/**
	 * One row of AIOSEO's `aioseo_posts` (or Pro's `aioseo_terms`) table.
	 *
	 * @param array $row Column => value.
	 * @param array $ctx noindex (AIOSEO's template for this type is noindex).
	 * @return array
	 */
	public static function aioseo_item( array $row, array $ctx = array() ) {
		$out = self::result();
		self::text( $out, 'title', $row['title'] ?? '', 'aioseo' );
		self::text( $out, 'description', $row['description'] ?? '', 'aioseo' );

		if ( isset( $row['robots_default'] ) && ! (int) $row['robots_default'] ) {
			if ( (int) ( $row['robots_noindex'] ?? 0 ) ) {
				$out['fields']['robots'] = 'noindex';
			} elseif ( ! empty( $ctx['noindex'] ) ) {
				$out['fields']['robots'] = 'index';
			}
			if ( (int) ( $row['robots_nofollow'] ?? 0 ) ) {
				$out['fields']['nofollow'] = true;
			}
			if ( (int) ( $row['robots_nosnippet'] ?? 0 ) ) {
				$out['fields']['nosnippet'] = true;
			}
			$extra = array();
			foreach ( array( 'noarchive', 'noimageindex', 'notranslate' ) as $rule ) {
				if ( (int) ( $row[ 'robots_' . $rule ] ?? 0 ) ) {
					$extra[] = $rule;
				}
			}
			if ( isset( $row['robots_max_snippet'] ) && -1 !== (int) $row['robots_max_snippet'] ) {
				$extra[] = 'max-snippet:' . (int) $row['robots_max_snippet'];
			}
			if ( isset( $row['robots_max_videopreview'] ) && -1 !== (int) $row['robots_max_videopreview'] ) {
				$extra[] = 'max-video-preview:' . (int) $row['robots_max_videopreview'];
			}
			if ( ! in_array( (string) ( $row['robots_max_imagepreview'] ?? '' ), array( '', 'large' ), true ) ) {
				$extra[] = 'max-image-preview:' . $row['robots_max_imagepreview'];
			}
			self::robots_extra( $out, $extra );
		}
		self::url( $out, 'canonical', $row['canonical_url'] ?? '' );

		$x_own = isset( $row['twitter_use_og'] ) && ! (int) $row['twitter_use_og'];
		self::text( $out, 'share_title', self::first( $row['og_title'] ?? '', $x_own ? ( $row['twitter_title'] ?? '' ) : '' ), 'aioseo' );
		self::text( $out, 'share_description', self::first( $row['og_description'] ?? '', $x_own ? ( $row['twitter_description'] ?? '' ) : '' ), 'aioseo' );
		$image_type = (string) ( $row['og_image_type'] ?? '' );
		if ( 'custom_image' === $image_type ) {
			self::url( $out, 'share_image', $row['og_image_custom_url'] ?? '' );
		} elseif ( ! in_array( $image_type, array( '', 'default', 'featured' ), true ) ) {
			self::skip_if( $out, 'share_image_source', $image_type ); // "First image in content", a custom field...
		}

		$phrases = json_decode( (string) ( $row['keyphrases'] ?? '' ), true );
		self::keyword( $out, is_array( $phrases ) ? ( $phrases['focus']['keyphrase'] ?? '' ) : '' );
		$primary = json_decode( (string) ( $row['primary_term'] ?? '' ), true );
		foreach ( is_array( $primary ) ? $primary : array() as $taxonomy => $term_id ) {
			self::primary( $out, (string) $taxonomy, $term_id );
		}
		$schema = json_decode( (string) ( $row['schema'] ?? '' ), true );
		$custom = is_array( $schema ) && ( ! empty( $schema['graphs'] ) || ! empty( $schema['customGraphs'] ) || ! empty( $schema['blockGraphs'] ) );
		self::skip_if( $out, 'schema', $custom || ! in_array( (string) ( $row['schema_type'] ?? '' ), array( '', 'default' ), true ) ? 'yes' : '' );
		return $out;
	}

	/**
	 * AIOSEO's site-wide settings.
	 *
	 * @param array $options The `aioseo_options` option (decoded JSON).
	 * @param array $dynamic The `aioseo_options_dynamic` option (decoded JSON): post types, taxonomies, archives.
	 * @param array $ctx     post_types, taxonomies, archives.
	 * @return array See site_result().
	 */
	public static function aioseo_site( array $options, array $dynamic, array $ctx ) {
		$out    = self::site_result();
		$search = (array) ( $options['searchAppearance'] ?? array() );
		$global = (array) ( $search['global'] ?? array() );
		self::separator( $out, html_entity_decode( (string) ( $global['separator'] ?? '' ), ENT_QUOTES, 'UTF-8' ) );

		$noindex = static function ( $section ) {
			if ( ! is_array( $section ) ) {
				return null;
			}
			if ( isset( $section['show'] ) && ! $section['show'] ) {
				return true; // "Show in search results" switched off.
			}
			$robots = (array) ( $section['advanced']['robotsMeta'] ?? array() );
			return ! empty( $robots ) && empty( $robots['default'] ) ? ! empty( $robots['noindex'] ) : null;
		};
		$add = static function ( $key, $section ) use ( &$out, $noindex ) {
			if ( is_array( $section ) ) {
				self::template( $out, $key, isset( $section['title'] ) ? (string) $section['title'] : null, isset( $section['metaDescription'] ) ? (string) $section['metaDescription'] : null, $noindex( $section ), 'aioseo' );
			}
		};

		self::template( $out, 'home', isset( $global['siteTitle'] ) ? (string) $global['siteTitle'] : null, isset( $global['metaDescription'] ) ? (string) $global['metaDescription'] : null, null, 'aioseo' );
		$archives = (array) ( $search['archives'] ?? array() );
		$add( 'author', $archives['author'] ?? null );
		$add( 'date', $archives['date'] ?? null );
		$add( 'search', $archives['search'] ?? null );

		$dyn = (array) ( $dynamic['searchAppearance'] ?? array() );
		foreach ( (array) ( $ctx['post_types'] ?? array() ) as $type ) {
			$add( 'pt_' . $type, $dyn['postTypes'][ $type ] ?? null );
		}
		foreach ( (array) ( $ctx['archives'] ?? array() ) as $type ) {
			$add( 'archive_' . $type, $dyn['archives'][ $type ] ?? null );
		}
		foreach ( (array) ( $ctx['taxonomies'] ?? array() ) as $tax ) {
			$add( 'tax_' . $tax, $dyn['taxonomies'][ $tax ] ?? null );
		}

		$schema = (array) ( $global['schema'] ?? array() );
		if ( 'person' === ( $schema['siteRepresents'] ?? '' ) ) {
			$out['schema']['type'] = 'Person';
			self::schema_text( $out, 'name', self::aioseo_plain( $schema['personName'] ?? '' ) );
			self::schema_url( $out, 'logo', $schema['personLogo'] ?? '' );
		} elseif ( 'organization' === ( $schema['siteRepresents'] ?? '' ) ) {
			$out['schema']['type'] = 'Organization';
			self::schema_text( $out, 'name', self::aioseo_plain( $schema['organizationName'] ?? '' ) );
			self::schema_url( $out, 'logo', $schema['organizationLogo'] ?? '' );
			self::schema_text( $out, 'email', $schema['email'] ?? '' );
			self::schema_text( $out, 'phone', $schema['phone'] ?? '' );
		}
		$profiles = (array) ( $options['social']['profiles'] ?? array() );
		$urls     = array_values( array_filter( (array) ( $profiles['urls'] ?? array() ), 'is_string' ) );
		$urls     = array_merge( $urls, preg_split( '/[\r\n]+/', (string) ( $profiles['additionalUrls'] ?? '' ) ) );
		self::same_as( $out, $urls );
		self::schema_url( $out, 'default_image', $options['social']['facebook']['general']['defaultImagePosts'] ?? '', 'social' );
		return $out;
	}

	/** An AIOSEO name that is only `#site_title` means "the site's name": Seoward's empty value. */
	private static function aioseo_plain( $value ) {
		$value = trim( (string) $value );
		return in_array( $value, array( '#site_title', '#tagline' ), true ) ? '' : $value;
	}

	/* ---------------------------------------------------------------------
	 * Shared helpers
	 * ------------------------------------------------------------------ */

	/* ---------------------------------------------------------------------
	 * SEOPress
	 * ------------------------------------------------------------------ */

	/**
	 * One post's or term's SEOPress meta (`_seopress_*`, prefix removed).
	 * Ticked boxes are stored as 'yes'; SEOPress has no per-item "index".
	 *
	 * @param array $meta Key => value.
	 * @param array $ctx  Unused (kept for the same signature as the others).
	 * @return array
	 */
	public static function seopress_item( array $meta, array $ctx = array() ) {
		$out = self::result();
		self::text( $out, 'title', $meta['titles_title'] ?? '', 'seopress' );
		self::text( $out, 'description', $meta['titles_desc'] ?? '', 'seopress' );
		if ( 'yes' === ( $meta['robots_index'] ?? '' ) ) {
			$out['fields']['robots'] = 'noindex';
		}
		if ( 'yes' === ( $meta['robots_follow'] ?? '' ) ) {
			$out['fields']['nofollow'] = true;
		}
		if ( 'yes' === ( $meta['robots_snippet'] ?? '' ) ) {
			$out['fields']['nosnippet'] = true;
		}
		self::robots_extra( $out, array( 'yes' === ( $meta['robots_imageindex'] ?? '' ) ? 'noimageindex' : '', 'yes' === ( $meta['robots_archive'] ?? '' ) ? 'noarchive' : '' ) );
		self::url( $out, 'canonical', $meta['robots_canonical'] ?? '' );
		self::text( $out, 'share_title', self::first( $meta['social_fb_title'] ?? '', $meta['social_twitter_title'] ?? '' ), 'seopress' );
		self::text( $out, 'share_description', self::first( $meta['social_fb_desc'] ?? '', $meta['social_twitter_desc'] ?? '' ), 'seopress' );
		self::url( $out, 'share_image', self::first( $meta['social_fb_img'] ?? '', $meta['social_twitter_img'] ?? '' ) );
		self::keyword( $out, $meta['analysis_target_kw'] ?? '' );
		self::line( $out, 'breadcrumb_title', $meta['robots_breadcrumbs'] ?? '' );
		foreach ( $meta as $key => $value ) {
			if ( 'robots_primary_cat' === $key || 0 === strpos( (string) $key, 'robots_primary_term_' ) ) {
				self::primary( $out, 'robots_primary_cat' === $key ? 'category' : substr( (string) $key, 20 ), $value );
			}
			if ( 0 === strpos( (string) $key, 'pro_rich_snippets' ) || 'pro_schemas_manual' === $key ) {
				self::skip_if( $out, 'schema', empty( $value ) ? '' : 'yes' );
			}
		}
		return $out;
	}

	/**
	 * SEOPress's site settings.
	 *
	 * @param array $titles `seopress_titles_option_name`.
	 * @param array $social `seopress_social_option_name`.
	 * @param array $ctx    post_types, taxonomies, archives, business_types.
	 * @return array See site_result().
	 */
	public static function seopress_site( array $titles, array $social, array $ctx ) {
		$out = self::site_result();
		self::separator( $out, html_entity_decode( (string) ( $titles['seopress_titles_sep'] ?? '' ), ENT_QUOTES, 'UTF-8' ) );
		$flag = static function ( $value ) {
			return null === $value ? null : ! empty( $value );
		};
		$get  = static function ( $key ) use ( $titles ) {
			return isset( $titles[ $key ] ) ? (string) $titles[ $key ] : null;
		};

		self::template( $out, 'home', $get( 'seopress_titles_home_site_title' ), $get( 'seopress_titles_home_site_desc' ), null, 'seopress' );
		$author_off = ! empty( $titles['seopress_titles_archives_author_disable'] );
		self::template( $out, 'author', $get( 'seopress_titles_archives_author_title' ), $get( 'seopress_titles_archives_author_desc' ), $author_off ? true : $flag( $titles['seopress_titles_archives_author_noindex'] ?? null ), 'seopress' );
		$date_off = ! empty( $titles['seopress_titles_archives_date_disable'] );
		self::template( $out, 'date', $get( 'seopress_titles_archives_date_title' ), $get( 'seopress_titles_archives_date_desc' ), $date_off ? true : $flag( $titles['seopress_titles_archives_date_noindex'] ?? null ), 'seopress' );
		self::template( $out, 'search', $get( 'seopress_titles_archives_search_title' ), $get( 'seopress_titles_archives_search_desc' ), $flag( $titles['seopress_titles_archives_search_title_noindex'] ?? null ), 'seopress' );
		self::template( $out, 'not_found', $get( 'seopress_titles_archives_404_title' ), $get( 'seopress_titles_archives_404_desc' ), null, 'seopress' );

		$single = (array) ( $titles['seopress_titles_single_titles'] ?? array() );
		foreach ( (array) ( $ctx['post_types'] ?? array() ) as $type ) {
			$row = (array) ( $single[ $type ] ?? array() );
			if ( $row ) {
				self::template( $out, 'pt_' . $type, $row['title'] ?? null, $row['description'] ?? null, ! empty( $row['noindex'] ), 'seopress' );
			}
		}
		if ( ! empty( $titles['seopress_titles_attachments_noindex'] ) && in_array( 'attachment', (array) ( $ctx['post_types'] ?? array() ), true ) ) {
			$out['templates']['pt_attachment']['noindex'] = 1;
		}
		$archives = (array) ( $titles['seopress_titles_archive_titles'] ?? array() );
		foreach ( (array) ( $ctx['archives'] ?? array() ) as $type ) {
			$row = (array) ( $archives[ $type ] ?? array() );
			if ( $row ) {
				self::template( $out, 'archive_' . $type, $row['title'] ?? null, $row['description'] ?? null, ! empty( $row['noindex'] ), 'seopress' );
			}
		}
		$taxes = (array) ( $titles['seopress_titles_tax_titles'] ?? array() );
		foreach ( (array) ( $ctx['taxonomies'] ?? array() ) as $tax ) {
			$row = (array) ( $taxes[ $tax ] ?? array() );
			if ( $row ) {
				self::template( $out, 'tax_' . $tax, $row['title'] ?? null, $row['description'] ?? null, ! empty( $row['noindex'] ), 'seopress' );
			}
		}
		if ( ! empty( $titles['seopress_titles_noindex'] ) ) {
			$out['notes'][] = 'site_noindex';
		}

		$type = (string) ( $social['seopress_social_knowledge_type'] ?? 'literal' );
		if ( 'Person' === $type ) {
			$out['schema']['type'] = 'Person';
		} elseif ( '' !== $type && 'none' !== $type ) {
			if ( 'LocalBusiness' === $type || in_array( $type, (array) ( $ctx['business_types'] ?? array() ), true ) ) {
				$out['schema']['type']          = 'LocalBusiness';
				$out['schema']['business_type'] = $type;
			} else {
				$out['schema']['type'] = 'Organization';
			}
		}
		if ( 'none' !== $type && '' !== $type ) {
			self::schema_text( $out, 'name', $social['seopress_social_knowledge_name'] ?? '' );
			self::schema_url( $out, 'logo', $social['seopress_social_knowledge_img'] ?? '' );
			self::schema_text( $out, 'phone', $social['seopress_social_knowledge_phone'] ?? '' );
		}
		$profiles = array();
		foreach ( array( 'facebook', 'instagram', 'youtube', 'linkedin', 'pinterest' ) as $network ) {
			$profiles[] = $social[ 'seopress_social_accounts_' . $network ] ?? '';
		}
		if ( ! empty( $social['seopress_social_accounts_twitter'] ) ) {
			$profiles[] = self::x_profile( $social['seopress_social_accounts_twitter'] );
		}
		$profiles = array_merge( $profiles, preg_split( '/[\r\n]+/', (string) ( $social['seopress_social_accounts_extra'] ?? '' ) ) );
		self::same_as( $out, $profiles );
		self::schema_url( $out, 'default_image', self::first( $social['seopress_social_facebook_img'] ?? '', $social['seopress_social_twitter_card_img'] ?? '' ), 'social' );
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * The SEO Framework
	 * ------------------------------------------------------------------ */

	/**
	 * A TSF title as a Seoward title. TSF stores the text alone and adds
	 * the site name itself (on the left or right) unless told not to.
	 *
	 * @param string $title    TSF custom title.
	 * @param bool   $no_brand The item's "remove site name" flag, or the site's title_rem_additions.
	 * @param string $location left or right.
	 * @return string
	 */
	private static function tsf_branded( $title, $no_brand, $location ) {
		$title = trim( (string) $title );
		if ( '' === $title || $no_brand ) {
			return $title;
		}
		return 'left' === $location ? '{site} {sep} ' . $title : $title . ' {sep} {site}';
	}

	/** A TSF qubit: 1 forces on, -1 forces off, 0 is the default. */
	private static function qubit( $value ) {
		return (int) $value;
	}

	/**
	 * One post's TSF meta (the `_genesis_*`, `_open_graph_*`, `_twitter_*`, `_social_image_url` and `_tsf_*` keys, as stored).
	 *
	 * @param array $meta Key => value.
	 * @param array $ctx  noindex (the post type is noindexed in TSF), title_location, rem_additions.
	 * @return array
	 */
	public static function tsf_post( array $meta, array $ctx = array() ) {
		return self::tsf_values(
			array(
				'title'          => $meta['_genesis_title'] ?? '',
				'no_brand'       => ! empty( $meta['_tsf_title_no_blogname'] ),
				'description'    => $meta['_genesis_description'] ?? '',
				'noindex'        => $meta['_genesis_noindex'] ?? 0,
				'nofollow'       => $meta['_genesis_nofollow'] ?? 0,
				'noarchive'      => $meta['_genesis_noarchive'] ?? 0,
				'canonical'      => $meta['_genesis_canonical_uri'] ?? '',
				'og_title'       => $meta['_open_graph_title'] ?? '',
				'og_description' => $meta['_open_graph_description'] ?? '',
				'tw_title'       => $meta['_twitter_title'] ?? '',
				'tw_description' => $meta['_twitter_description'] ?? '',
				'image'          => $meta['_social_image_url'] ?? '',
				'primary'        => array_filter(
					$meta,
					static function ( $key ) {
						return 0 === strpos( (string) $key, '_primary_term_' );
					},
					ARRAY_FILTER_USE_KEY
				),
			),
			$ctx
		);
	}

	/**
	 * One term's TSF settings (term meta `autodescription-term-settings`), or a post type archive's (site option `pta`).
	 *
	 * @param array $data The array TSF stores.
	 * @param array $ctx  As tsf_post().
	 * @return array
	 */
	public static function tsf_term( array $data, array $ctx = array() ) {
		return self::tsf_values(
			array(
				'title'          => $data['doctitle'] ?? '',
				'no_brand'       => ! empty( $data['title_no_blog_name'] ),
				'description'    => $data['description'] ?? '',
				'noindex'        => $data['noindex'] ?? 0,
				'nofollow'       => $data['nofollow'] ?? 0,
				'noarchive'      => $data['noarchive'] ?? 0,
				'canonical'      => $data['canonical'] ?? '',
				'og_title'       => $data['og_title'] ?? '',
				'og_description' => $data['og_description'] ?? '',
				'tw_title'       => $data['tw_title'] ?? '',
				'tw_description' => $data['tw_description'] ?? '',
				'image'          => $data['social_image_url'] ?? '',
				'primary'        => array(),
			),
			$ctx
		);
	}

	/** TSF text is literal: braces would read as Seoward tokens, so they become parentheses. */
	private static function tsf_literal( $text ) {
		return str_replace( array( '{', '}' ), array( '(', ')' ), (string) $text );
	}

	private static function tsf_values( array $v, array $ctx ) {
		$out   = self::result();
		$title = self::tsf_branded( self::tsf_literal( $v['title'] ), $v['no_brand'] || ! empty( $ctx['rem_additions'] ), (string) ( $ctx['title_location'] ?? 'right' ) );
		self::text( $out, 'title', $title, 'literal' );
		self::text( $out, 'description', self::tsf_literal( $v['description'] ), 'literal' );
		$noindex = self::qubit( $v['noindex'] );
		if ( 1 === $noindex ) {
			$out['fields']['robots'] = 'noindex';
		} elseif ( -1 === $noindex && ! empty( $ctx['noindex'] ) ) {
			$out['fields']['robots'] = 'index';
		}
		if ( 1 === self::qubit( $v['nofollow'] ) ) {
			$out['fields']['nofollow'] = true;
		}
		self::robots_extra( $out, array( 1 === self::qubit( $v['noarchive'] ) ? 'noarchive' : '' ) );
		self::url( $out, 'canonical', $v['canonical'] );
		self::text( $out, 'share_title', self::tsf_literal( self::first( $v['og_title'], $v['tw_title'] ) ), 'literal' );
		self::text( $out, 'share_description', self::tsf_literal( self::first( $v['og_description'], $v['tw_description'] ) ), 'literal' );
		self::url( $out, 'share_image', $v['image'] );
		foreach ( $v['primary'] as $key => $value ) {
			self::primary( $out, str_replace( '_primary_term_', '', (string) $key ), $value );
		}
		return $out;
	}

	/** TSF separator keys => the character. */
	const TSF_SEPARATORS = array(
		'hyphen' => '-',
		'pipe'   => '|',
		'ndash'  => '–',
		'mdash'  => '—',
		'bull'   => '•',
		'middot' => '·',
		'raquo'  => '»',
		'laquo'  => '«',
		'lsaquo' => '‹',
		'rsaquo' => '›',
		'frasl'  => '⁄',
		'le'     => '≤',
		'ge'     => '≥',
		'lt'     => '<',
		'gt'     => '>',
	);

	/**
	 * TSF's site settings (`autodescription-site-settings`). TSF has no title
	 * templates, so kinds of pages carry only whether they are noindex.
	 *
	 * @param array $o   The option.
	 * @param array $ctx post_types, taxonomies, archives.
	 * @return array See site_result().
	 */
	public static function tsf_site( array $o, array $ctx ) {
		$out = self::site_result();
		$sep = (string) ( $o['title_separator'] ?? '' );
		self::separator( $out, self::TSF_SEPARATORS[ $sep ] ?? $sep );
		$rem      = ! empty( $o['title_rem_additions'] );
		$location = 'left' === ( $o['title_location'] ?? 'right' ) ? 'left' : 'right';

		// Home: TSF adds the tagline (not the site name) when homepage_tagline is on.
		$home = self::tsf_literal( trim( (string) ( $o['homepage_title'] ?? '' ) ) );
		if ( '' !== $home && ! empty( $o['homepage_tagline'] ) && ! $rem ) {
			$tagline = self::tsf_literal( trim( (string) ( $o['homepage_title_tagline'] ?? '' ) ) );
			$tagline = '' !== $tagline ? $tagline : '{tagline}';
			$home    = 'left' === ( $o['home_title_location'] ?? 'right' ) ? $tagline . ' {sep} ' . $home : $home . ' {sep} ' . $tagline;
		}
		$keep = array( __CLASS__, 'tsf_literal' );
		self::template( $out, 'home', '' !== $home ? $home : null, isset( $o['homepage_description'] ) ? self::tsf_literal( $o['homepage_description'] ) : null, null, 'literal' );

		foreach ( array(
			'author' => 'author_noindex',
			'date'   => 'date_noindex',
			'search' => 'search_noindex',
		) as $key => $option ) {
			if ( isset( $o[ $option ] ) ) {
				self::template( $out, $key, null, null, ! empty( $o[ $option ] ), 'literal' );
			}
		}
		$pt_noindex = (array) ( $o['noindex_post_types'] ?? array() );
		foreach ( (array) ( $ctx['post_types'] ?? array() ) as $type ) {
			if ( isset( $pt_noindex[ $type ] ) ) {
				self::template( $out, 'pt_' . $type, null, null, ! empty( $pt_noindex[ $type ] ), 'literal' );
			}
		}
		$tax_noindex = (array) ( $o['noindex_taxonomies'] ?? array() );
		foreach ( (array) ( $ctx['taxonomies'] ?? array() ) as $tax ) {
			if ( isset( $tax_noindex[ $tax ] ) ) {
				self::template( $out, 'tax_' . $tax, null, null, ! empty( $tax_noindex[ $tax ] ), 'literal' );
			}
		}
		$pta = (array) ( $o['pta'] ?? array() );
		foreach ( (array) ( $ctx['archives'] ?? array() ) as $type ) {
			$row = (array) ( $pta[ $type ] ?? array() );
			if ( ! $row ) {
				continue;
			}
			$title   = self::tsf_branded( self::tsf_literal( $row['doctitle'] ?? '' ), ! empty( $row['title_no_blog_name'] ) || $rem, $location );
			$noindex = self::qubit( $row['noindex'] ?? 0 );
			self::template( $out, 'archive_' . $type, '' !== $title ? $title : null, isset( $row['description'] ) ? self::tsf_literal( $row['description'] ) : null, 0 === $noindex ? null : 1 === $noindex, 'literal' );
		}
		if ( 'left' === $location && ! $rem ) {
			// TSF printed "Site | Page": offer templates in that order (SEOWard's defaults put the site last).
			foreach ( (array) ( $ctx['post_types'] ?? array() ) as $type ) {
				$out['templates'][ 'pt_' . $type ]['title'] = '{site} {sep} {title} {page}';
			}
			foreach ( (array) ( $ctx['taxonomies'] ?? array() ) as $tax ) {
				$out['templates'][ 'tax_' . $tax ]['title'] = '{site} {sep} {term} {page}';
			}
		}
		if ( ! empty( $o['site_noindex'] ) ) {
			$out['notes'][] = 'site_noindex';
		}

		if ( ! isset( $o['knowledge_output'] ) || ! empty( $o['knowledge_output'] ) ) {
			$out['schema']['type'] = 'person' === ( $o['knowledge_type'] ?? 'organization' ) ? 'Person' : 'Organization';
			self::schema_text( $out, 'name', $o['knowledge_name'] ?? '' );
			if ( ! empty( $o['knowledge_logo'] ) ) {
				self::schema_url( $out, 'logo', $o['knowledge_logo_url'] ?? '' );
			}
			$profiles = array();
			foreach ( array( 'facebook', 'twitter', 'instagram', 'youtube', 'linkedin', 'pinterest', 'tiktok', 'soundcloud', 'tumblr' ) as $network ) {
				$profiles[] = $o[ 'knowledge_' . $network ] ?? '';
			}
			self::same_as( $out, $profiles );
		}
		self::schema_url( $out, 'default_image', $o['social_image_fb_url'] ?? '', 'social' );
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Slim SEO
	 * ------------------------------------------------------------------ */

	/**
	 * One post's or term's Slim SEO meta (the `slim_seo` array).
	 *
	 * @param array $meta The array.
	 * @param array $ctx  Unused.
	 * @return array
	 */
	public static function slimseo_item( array $meta, array $ctx = array() ) {
		$out = self::result();
		self::text( $out, 'title', $meta['title'] ?? '', 'slimseo' );
		self::text( $out, 'description', $meta['description'] ?? '', 'slimseo' );
		if ( ! empty( $meta['noindex'] ) ) {
			$out['fields']['robots'] = 'noindex';
		}
		self::url( $out, 'canonical', $meta['canonical'] ?? '' );
		$image = self::first( $meta['facebook_image'] ?? '', $meta['twitter_image'] ?? '' );
		if ( preg_match( '#^https?://\S+$#i', trim( (string) $image ) ) ) {
			self::url( $out, 'share_image', $image );
		} else {
			self::skip_if( $out, 'share_image_source', $image ); // A variable such as {{ post.thumbnail }}.
		}
		return $out;
	}

	/**
	 * Slim SEO's site settings (option `slim_seo`). It has no separator,
	 * search, 404 or publisher settings.
	 *
	 * @param array $o   The option.
	 * @param array $ctx post_types, taxonomies, archives.
	 * @return array See site_result().
	 */
	public static function slimseo_site( array $o, array $ctx ) {
		$out = self::site_result();
		$row = static function ( $key ) use ( $o ) {
			return isset( $o[ $key ] ) && is_array( $o[ $key ] ) ? $o[ $key ] : array();
		};
		$add = static function ( $key, array $r, $noindex = null ) use ( &$out ) {
			if ( $r || null !== $noindex ) {
				self::template( $out, $key, $r['title'] ?? null, $r['description'] ?? null, null !== $noindex ? $noindex : ( isset( $r['noindex'] ) ? ! empty( $r['noindex'] ) : null ), 'slimseo' );
			}
		};
		$add( 'home', $row( 'home' ) );
		$add( 'author', $row( 'author' ) );
		foreach ( (array) ( $ctx['post_types'] ?? array() ) as $type ) {
			$add( 'pt_' . $type, $row( $type ) );
		}
		foreach ( (array) ( $ctx['archives'] ?? array() ) as $type ) {
			// A post type's noindex also keeps its archive out in Slim SEO.
			$add( 'archive_' . $type, $row( $type . '_archive' ), ! empty( $row( $type )['noindex'] ) ? true : null );
		}
		foreach ( (array) ( $ctx['taxonomies'] ?? array() ) as $tax ) {
			$add( 'tax_' . $tax, $row( $tax ) );
		}
		$profiles = array();
		if ( ! empty( $o['twitter_site'] ) ) {
			$profiles[] = self::x_profile( $o['twitter_site'] );
		}
		self::same_as( $out, $profiles );
		self::schema_url( $out, 'default_image', self::first( $o['default_facebook_image'] ?? '', $o['default_twitter_image'] ?? '' ), 'social' );
		return $out;
	}

	private static function result() {
		return array(
			'fields'  => array(),
			'schema'  => '',
			'unknown' => array(),
			'skipped' => array(),
		);
	}

	/**
	 * Site results: separator, templates (key => title, description, noindex: only what the source sets),
	 * schema (Seoward_Schema keys plus default_image for Social), unknown variables, notes.
	 */
	private static function site_result() {
		return array(
			'separator' => '',
			'templates' => array(),
			'schema'    => array(),
			'social'    => array(),
			'unknown'   => array(),
			'notes'     => array(),
		);
	}

	private static function text( array &$out, $field, $value, $source ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return;
		}
		list( $text, $unknown ) = Seoward_Import_Vars::translate( $value, $source );
		$out['unknown']         = array_values( array_unique( array_merge( $out['unknown'], $unknown ) ) );
		if ( '' !== $text ) {
			$out['fields'][ $field ] = $text;
		}
	}

	/**
	 * Extra robots rules Seoward keeps per page; anything else is reported as left behind.
	 *
	 * @param array $out   Result.
	 * @param array $rules Such as array( 'noarchive', 'max-snippet:50' ).
	 */
	private static function robots_extra( array &$out, array $rules ) {
		$keep = array();
		foreach ( $rules as $rule ) {
			$rule = strtolower( trim( (string) $rule ) );
			if ( '' === $rule ) {
				continue;
			}
			if ( preg_match( '/^(noarchive|noimageindex|notranslate|max-snippet:-?\d+|max-video-preview:-?\d+|max-image-preview:(none|standard|large))$/', $rule ) ) {
				$keep[] = $rule;
			} else {
				self::skip_if( $out, 'robots_advanced', $rule );
			}
		}
		if ( $keep ) {
			$out['fields']['robots_extra'] = implode( ', ', array_unique( $keep ) );
		}
	}

	/** A plain one-line field (no variables). */
	private static function line( array &$out, $field, $value ) {
		$value = trim( preg_replace( '/\s+/', ' ', is_scalar( $value ) ? (string) $value : '' ) );
		if ( '' !== $value ) {
			$out['fields'][ $field ] = $value;
		}
	}

	/** The main term: Seoward keeps one per post, the category when the source has several. */
	private static function primary( array &$out, $taxonomy, $term_id ) {
		$term_id = is_scalar( $term_id ) ? (int) $term_id : 0;
		if ( $term_id > 0 && ( ! isset( $out['fields']['primary_term'] ) || 'category' === $taxonomy ) ) {
			$out['fields']['primary_term'] = (string) $term_id;
		}
	}

	/** The focus keyword: one phrase (the first when the source keeps a comma-separated list). */
	private static function keyword( array &$out, $value ) {
		foreach ( explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $phrase ) {
			$phrase = trim( preg_replace( '/\s+/', ' ', $phrase ) );
			if ( '' !== $phrase ) {
				$out['fields']['keyword'] = $phrase;
				return;
			}
		}
	}

	private static function url( array &$out, $field, $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '#^https?://\S+$#i', $value ) ) {
			$out['fields'][ $field ] = $value;
		}
	}

	private static function schema( array &$out, $type ) {
		if ( in_array( $type, self::SCHEMA_TYPES, true ) ) {
			$out['schema'] = $type;
		} else {
			self::skip_if( $out, 'schema', $type ); // ItemPage, QAPage, Recipe...
		}
	}

	private static function skip_if( array &$out, $feature, $value ) {
		if ( '' !== trim( (string) ( is_scalar( $value ) ? $value : '' ) ) && ! in_array( $feature, $out['skipped'], true ) ) {
			$out['skipped'][] = $feature;
		}
	}

	private static function first( ...$values ) {
		foreach ( $values as $value ) {
			if ( '' !== trim( (string) $value ) ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * One template from the source, translated. Null parts are not set by the source.
	 *
	 * @param array       $out         Site result.
	 * @param string      $key         Seoward template key.
	 * @param string|null $title       Source title template.
	 * @param string|null $description Source description template.
	 * @param bool|null   $noindex     Whether the source keeps it out of search.
	 * @param string      $source      Variable style.
	 */
	private static function template( array &$out, $key, $title, $description, $noindex, $source ) {
		$template = array();
		foreach ( array(
			'title'       => $title,
			'description' => $description,
		) as $part => $value ) {
			if ( null === $value ) {
				continue;
			}
			list( $text, $unknown ) = Seoward_Import_Vars::translate( $value, $source );
			foreach ( $unknown as $var ) {
				$out['unknown'][ $var ] = $key;
			}
			if ( '' === $text ) {
				continue; // Empty in the source means "none set": Seoward's own default is kept.
			}
			if ( 'date' === $key ) {
				$text = str_replace( '{date}', '{archive_title}', $text ); // On a date archive the "date" is the archive's.
			}
			$template[ $part ] = $text;
		}
		if ( null !== $noindex ) {
			$template['noindex'] = $noindex ? 1 : 0;
		}
		if ( $template ) {
			$out['templates'][ $key ] = $template;
		}
	}

	private static function separator( array &$out, $sep ) {
		$sep = trim( (string) $sep );
		if ( '—' === $sep ) {
			$sep = '–'; // Seoward offers the en dash, not the em dash.
		}
		$out['separator'] = $sep;
	}

	private static function schema_text( array &$out, $key, $value ) {
		$value = trim( (string) $value );
		if ( '' !== $value ) {
			$out['schema'][ $key ] = $value;
		}
	}

	private static function schema_url( array &$out, $key, $value, $group = 'schema' ) {
		$value = trim( (string) $value );
		if ( preg_match( '#^https?://\S+$#i', $value ) ) {
			$out[ $group ][ $key ] = $value;
		}
	}

	private static function same_as( array &$out, array $urls ) {
		$clean = array();
		foreach ( $urls as $url ) {
			$url = trim( (string) $url );
			if ( preg_match( '#^https?://\S+$#i', $url ) && ! in_array( $url, $clean, true ) ) {
				$clean[] = $url;
			}
		}
		if ( $clean ) {
			$out['schema']['same_as'] = implode( "\n", $clean );
		}
	}

	/** An X handle (@name or name) as a profile address. */
	private static function x_profile( $handle ) {
		$handle = trim( (string) $handle );
		if ( preg_match( '#^https?://#i', $handle ) ) {
			return $handle;
		}
		$handle = ltrim( $handle, '@' );
		return preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? 'https://x.com/' . $handle : '';
	}
}
