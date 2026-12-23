<?php
/**
 * Per-page schema: the types a page can declare, their fields, and the
 * nodes they add to the graph.
 *
 * Types are data (all()): adding one is adding an array plus, for a new
 * kind of node, a case in entity(). The block editor, the classic box, the
 * abilities and the graph all read the same definitions.
 *
 * Stored per post (and per term: page kinds and custom only) in
 * `_seoward_schema` as JSON: { type, fields, custom }.
 * Custom JSON-LD has the last word: a custom node whose @id is one Seoward
 * prints ({url}#webpage, {url}#main, the publisher, the WebSite) is merged
 * into that node, its properties winning; any other node is added. Its text
 * may use tokens ({seo_title}, {url}, {featured_image}...: CUSTOM_TOKENS).
 * An empty type means "the default for this post type" (Titles and meta).
 * Text fields accept the same tokens as titles; an empty field uses the
 * definition's default (often a token such as {title}).
 *
 * Two kinds:
 * - page:   changes the WebPage node's @type (AboutPage, FAQPage...).
 * - entity: adds the page's main subject (an Article, a Product...) linked to
 *           the WebPage by mainEntityOfPage.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Schema_Types {

	const META = '_seoward_schema';

	/** Most FAQ pairs kept. */
	const FAQ_MAX = 30;

	/** Largest custom JSON-LD kept, in bytes (a page imported with many nodes runs to 40 KB). */
	const CUSTOM_MAX = 100000;

	/** Tokens filled in custom JSON-LD (other text in braces, such as {search_term_string}, is left alone). */
	const CUSTOM_TOKENS = 'seo_title|seo_description|url|featured_image|categories|tags|keyword|date_iso|modified_iso|primary_term|org_name|org_url|org_logo|title|excerpt|author|author_bio|date|modified|site|tagline|category|year|post_type|field';

	/**
	 * Every type: key (a schema.org type) => definition.
	 *
	 * @return array<string,array{label:string,kind:string,fields:array,google:array{shown:bool,note:string}}>
	 */
	public static function all() {
		$article = array(
			'headline' => array( __( 'Headline', 'seoward' ), 'text', '{title}', __( 'Up to 110 characters.', 'seoward' ) ),
			'author'   => array( __( 'Author name', 'seoward' ), 'text', '{author}', __( 'Leave as {author} for the post\'s author.', 'seoward' ) ),
		);
		$software = array(
			'name'     => array( __( 'Software name', 'seoward' ), 'text', '{title}', '' ),
			'app_category' => array(
				__( 'Category', 'seoward' ),
				'select',
				'BusinessApplication',
				'',
				array(
					'BusinessApplication'      => __( 'Business', 'seoward' ),
					'DeveloperApplication'     => __( 'Developer tools', 'seoward' ),
					'DesignApplication'        => __( 'Design', 'seoward' ),
					'EducationalApplication'   => __( 'Education', 'seoward' ),
					'FinanceApplication'       => __( 'Finance', 'seoward' ),
					'HealthApplication'        => __( 'Health', 'seoward' ),
					'LifestyleApplication'     => __( 'Lifestyle', 'seoward' ),
					'MultimediaApplication'    => __( 'Multimedia', 'seoward' ),
					'ReferenceApplication'     => __( 'Reference', 'seoward' ),
					'SecurityApplication'      => __( 'Security', 'seoward' ),
					'TravelApplication'        => __( 'Travel and transport', 'seoward' ),
					'UtilitiesApplication'     => __( 'Utilities', 'seoward' ),
					'CommunicationApplication' => __( 'Communication', 'seoward' ),
					'GameApplication'          => __( 'Game', 'seoward' ),
				),
			),
			'os'       => array( __( 'Runs on', 'seoward' ), 'text', '', __( 'Such as "Windows, macOS" or "Web browser".', 'seoward' ) ),
			'features' => array( __( 'Main features', 'seoward' ), 'lines', '', __( 'One per line.', 'seoward' ) ),
			'price'    => array( __( 'Price', 'seoward' ), 'number', '', __( '0 when free. Leave empty for "contact us" pricing: the schema still describes the software, but Google shows no software rich result without a price and ratings.', 'seoward' ) ),
			'currency' => array( __( 'Currency', 'seoward' ), 'text', '', __( 'Three letters, such as USD.', 'seoward' ) ),
		);
		$address = array(
			'street'   => array( __( 'Street address', 'seoward' ), 'text', '', '' ),
			'locality' => array( __( 'Town or city', 'seoward' ), 'text', '', '' ),
			'region'   => array( __( 'Region', 'seoward' ), 'text', '', '' ),
			'postcode' => array( __( 'Postcode', 'seoward' ), 'text', '', '' ),
			'country'  => array( __( 'Country code', 'seoward' ), 'text', '', __( 'Two letters, such as NZ.', 'seoward' ) ),
		);

		$types = array(
			'WebPage'        => array( __( 'Web page', 'seoward' ), 'page', array() ),
			'AboutPage'      => array( __( 'About page', 'seoward' ), 'page', array() ),
			'ContactPage'    => array( __( 'Contact page', 'seoward' ), 'page', array() ),
			'CollectionPage' => array( __( 'Collection or listing page', 'seoward' ), 'page', array() ),
			'FAQPage'        => array(
				__( 'FAQ page', 'seoward' ),
				'page',
				array(
					'faq' => array( __( 'Questions and answers', 'seoward' ), 'faq', '', __( 'Only questions and answers that are visible on the page.', 'seoward' ) ),
				),
			),
			'Article'        => array( __( 'Article', 'seoward' ), 'entity', $article ),
			'BlogPosting'    => array( __( 'Blog post', 'seoward' ), 'entity', $article ),
			'NewsArticle'    => array( __( 'News article', 'seoward' ), 'entity', $article ),
			'Service'        => array(
				__( 'Service', 'seoward' ),
				'entity',
				array(
					'name'         => array( __( 'Service name', 'seoward' ), 'text', '{title}', '' ),
					'service_type' => array( __( 'Type of service', 'seoward' ), 'text', '', __( 'Such as "Roof repairs".', 'seoward' ) ),
					'area'         => array( __( 'Areas served', 'seoward' ), 'text', '', __( 'Separate places with commas. Empty uses the site-wide areas.', 'seoward' ) ),
				),
			),
			'Product'        => array(
				__( 'Product', 'seoward' ),
				'entity',
				array(
					'name'         => array( __( 'Product name', 'seoward' ), 'text', '{title}', '' ),
					'brand'        => array( __( 'Brand', 'seoward' ), 'text', '', __( 'Empty uses the publisher\'s name.', 'seoward' ) ),
					'category'     => array( __( 'Category', 'seoward' ), 'text', '', __( 'Such as "Transit software".', 'seoward' ) ),
					'sku'          => array( __( 'SKU', 'seoward' ), 'text', '', '' ),
					'price'        => array( __( 'Price', 'seoward' ), 'number', '', __( 'Numbers only, such as 24.50. Leave empty when the page shows no price (quote-only products): the schema still describes the product, but Google shows product rich results only with a price or reviews.', 'seoward' ) ),
					'currency'     => array( __( 'Currency', 'seoward' ), 'text', '', __( 'Three letters, such as NZD.', 'seoward' ) ),
					'availability' => array(
						__( 'Availability', 'seoward' ),
						'select',
						'InStock',
						'',
						array(
							'InStock'    => __( 'In stock', 'seoward' ),
							'OutOfStock' => __( 'Out of stock', 'seoward' ),
							'PreOrder'   => __( 'Pre-order', 'seoward' ),
						),
					),
				),
			),
			'SoftwareApplication' => array( __( 'Software', 'seoward' ), 'entity', $software ),
			'WebApplication'      => array( __( 'Web app (runs in the browser)', 'seoward' ), 'entity', $software ),
			'HowTo'          => array(
				__( 'How-to guide', 'seoward' ),
				'entity',
				array(
					'name'     => array( __( 'Guide title', 'seoward' ), 'text', '{title}', '' ),
					'steps'    => array( __( 'Steps', 'seoward' ), 'lines', '', __( 'One step per line, in order, as written on the page.', 'seoward' ) ),
					'time'     => array( __( 'Time needed, in minutes', 'seoward' ), 'number', '', '' ),
					'supplies' => array( __( 'Things needed', 'seoward' ), 'lines', '', __( 'One per line.', 'seoward' ) ),
					'tools'    => array( __( 'Tools needed', 'seoward' ), 'lines', '', __( 'One per line.', 'seoward' ) ),
				),
			),
			'VideoObject'    => array(
				__( 'Video', 'seoward' ),
				'entity',
				array(
					'name'      => array( __( 'Video title', 'seoward' ), 'text', '{title}', '' ),
					'video_url' => array( __( 'Video address', 'seoward' ), 'url', '', __( 'The YouTube or Vimeo link of the video on this page, or the address of the video file.', 'seoward' ) ),
					'uploaded'  => array( __( 'First published', 'seoward' ), 'datetime', '', __( 'When the video itself went online. Google needs it to show the video in results.', 'seoward' ) ),
					'thumbnail' => array( __( 'Thumbnail image', 'seoward' ), 'url', '', __( 'Leave empty to use the YouTube thumbnail, else the featured image.', 'seoward' ) ),
					'seconds'   => array( __( 'Length, in seconds', 'seoward' ), 'number', '', '' ),
				),
			),
			'Event'          => array(
				__( 'Event', 'seoward' ),
				'entity',
				array(
					'name'          => array( __( 'Event name', 'seoward' ), 'text', '{title}', '' ),
					'start'         => array( __( 'Starts', 'seoward' ), 'datetime', '', '' ),
					'end'           => array( __( 'Ends', 'seoward' ), 'datetime', '', '' ),
					'attendance'    => array(
						__( 'Where', 'seoward' ),
						'select',
						'Offline',
						'',
						array(
							'Offline' => __( 'In person', 'seoward' ),
							'Online'  => __( 'Online', 'seoward' ),
							'Mixed'   => __( 'In person and online', 'seoward' ),
						),
					),
					'location_name' => array( __( 'Venue name', 'seoward' ), 'text', '', '' ),
					'location'      => array( __( 'Venue address', 'seoward' ), 'text', '', __( 'One line, such as 1 Queen St, Auckland.', 'seoward' ) ),
					'online_url'    => array( __( 'Online event link', 'seoward' ), 'url', '', '' ),
					'price'         => array( __( 'Ticket price', 'seoward' ), 'number', '', __( '0 for free events.', 'seoward' ) ),
					'currency'      => array( __( 'Currency', 'seoward' ), 'text', '', __( 'Three letters, such as NZD.', 'seoward' ) ),
					'ticket_url'    => array( __( 'Tickets link', 'seoward' ), 'url', '', '' ),
				),
			),
			'Person'         => array(
				__( 'Person', 'seoward' ),
				'entity',
				array(
					'name'      => array( __( 'Name', 'seoward' ), 'text', '{title}', '' ),
					'job_title' => array( __( 'Job title', 'seoward' ), 'text', '', '' ),
					'same_as'   => array( __( 'Profiles elsewhere', 'seoward' ), 'lines', '', __( 'One full address per line.', 'seoward' ) ),
				),
			),
			'LocalBusiness'  => array(
				__( 'Business location', 'seoward' ),
				'entity',
				array(
					'business_type' => array( __( 'Type of business', 'seoward' ), 'select', 'LocalBusiness', '', array_combine( Seoward_Schema::BUSINESS_TYPES, Seoward_Schema::BUSINESS_TYPES ) ),
					'name'          => array( __( 'Location name', 'seoward' ), 'text', '{title}', '' ),
					'phone'         => array( __( 'Phone', 'seoward' ), 'text', '', '' ),
				) + $address + array(
					'hours' => array( __( 'Opening hours', 'seoward' ), 'lines', '', __( 'One line each, such as Mo-Fr 08:00-17:00.', 'seoward' ) ),
				),
			),
		);

		/*
		 * Does Google show a rich result for the type? Checked against
		 * https://developers.google.com/search/docs/appearance/structured-data/search-gallery
		 * (2026-11). Types without one still help search engines and AI
		 * assistants understand the page; the UI says so instead of implying
		 * a result that never comes.
		 */
		$none   = __( 'Google shows no special search result for this type. It still tells search engines and AI assistants what the page is.', 'seoward' );
		$google = array(
			'WebPage'             => array( false, $none ),
			'AboutPage'           => array( false, $none ),
			'ContactPage'         => array( false, $none ),
			'CollectionPage'      => array( false, $none ),
			'FAQPage'             => array( false, __( 'Google stopped showing FAQ results in May 2026. Bing and AI assistants still read the questions and answers.', 'seoward' ) ),
			'Article'             => array( true, __( 'Google uses it for the headline, image and dates of articles.', 'seoward' ) ),
			'BlogPosting'         => array( true, __( 'Google uses it for the headline, image and dates of articles.', 'seoward' ) ),
			'NewsArticle'         => array( true, __( 'Google uses it for the headline, image and dates of articles.', 'seoward' ) ),
			'Service'             => array( false, $none ),
			'Product'             => array( true, __( 'Google can show price and availability, but only when a price (or real reviews) is given.', 'seoward' ) ),
			'SoftwareApplication' => array( true, __( 'Google shows a software result only with a price and real ratings.', 'seoward' ) ),
			'WebApplication'      => array( true, __( 'Google shows a software result only with a price and real ratings.', 'seoward' ) ),
			'HowTo'               => array( false, __( 'Google stopped showing how-to results in 2023. Other search engines and AI assistants still read the steps.', 'seoward' ) ),
			'VideoObject'         => array( true, __( 'Google can show the video in results when it has a title, a thumbnail and the date it was published, and the video is what the page is about.', 'seoward' ) ),
			'Event'               => array( true, __( 'Google can list the event with its date and place.', 'seoward' ) ),
			'Person'              => array( false, $none ),
			'LocalBusiness'       => array( true, __( 'Google uses it for business details such as address and opening hours.', 'seoward' ) ),
		);

		$out = array();
		foreach ( $types as $key => $type ) {
			$fields = array();
			foreach ( $type[2] as $name => $f ) {
				$fields[ $name ] = array(
					'label'   => $f[0],
					'input'   => $f[1],
					'default' => $f[2],
					'help'    => $f[3],
					'options' => isset( $f[4] ) ? $f[4] : array(),
				);
			}
			$out[ $key ] = array(
				'label'  => $type[0],
				'kind'   => $type[1],
				'fields' => $fields,
				'google' => isset( $google[ $key ] ) ? array( 'shown' => $google[ $key ][0], 'note' => $google[ $key ][1] ) : array( 'shown' => false, 'note' => $none ),
			);
		}

		/**
		 * Filter the per-page schema types.
		 *
		 * @param array $out Type key => label, kind, fields.
		 */
		return apply_filters( 'seoward_schema_types', $out );
	}

	/**
	 * The type a post type uses when a page picks none: its template's
	 * choice on Titles and meta, else BlogPosting for posts, WebPage otherwise.
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function default_for( $post_type ) {
		$type = (string) ( Seoward_Settings::template( 'pt_' . $post_type )['schema'] ?? '' );
		return isset( self::all()[ $type ] ) ? $type : self::builtin_default( $post_type );
	}

	/**
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function builtin_default( $post_type ) {
		return 'post' === $post_type ? 'BlogPosting' : 'WebPage';
	}

	/* ---------------------------------------------------------------------
	 * Stored value
	 * ------------------------------------------------------------------ */

	/**
	 * A stored or submitted value as array( type, fields, custom ).
	 *
	 * @param mixed $value JSON string or array.
	 * @return array{type:string,fields:array,custom:string}
	 */
	public static function decode( $value ) {
		if ( is_string( $value ) ) {
			$value = '' === trim( $value ) ? array() : json_decode( $value, true );
		}
		$value = is_array( $value ) ? $value : array();
		return array(
			'type'   => isset( $value['type'] ) && is_string( $value['type'] ) ? $value['type'] : '',
			'fields' => isset( $value['fields'] ) && is_array( $value['fields'] ) ? $value['fields'] : array(),
			'custom' => isset( $value['custom'] ) && is_string( $value['custom'] ) ? $value['custom'] : '',
		);
	}

	/**
	 * Clean a value for storage: known type, known fields per their input,
	 * custom JSON-LD only when it parses. '' when nothing is set.
	 *
	 * @param mixed $value JSON string or array.
	 * @return string JSON or ''.
	 */
	public static function sanitize( $value ) {
		$value = self::decode( $value );
		$types = self::all();
		$type  = isset( $types[ $value['type'] ] ) ? $value['type'] : '';

		// Keep fields of every type: switching type and back loses nothing.
		$fields = array();
		$known  = array();
		foreach ( $types as $def ) {
			$known += $def['fields'];
		}
		foreach ( $value['fields'] as $key => $raw ) {
			if ( ! isset( $known[ $key ] ) ) {
				continue;
			}
			$clean = self::clean_field( $known[ $key ], $raw );
			if ( '' !== $clean && array() !== $clean ) {
				$fields[ $key ] = $clean;
			}
		}

		$custom = self::clean_custom( $value['custom'] );

		if ( '' === $type && ! $fields && '' === $custom ) {
			return '';
		}
		return (string) wp_json_encode(
			array(
				'type'   => $type,
				'fields' => (object) $fields,
				'custom' => $custom,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * @param array $def Field definition.
	 * @param mixed $raw Value.
	 * @return string|array
	 */
	private static function clean_field( array $def, $raw ) {
		switch ( $def['input'] ) {
			case 'faq':
				$pairs = array();
				foreach ( is_array( $raw ) ? $raw : array() as $pair ) {
					$q = is_array( $pair ) && isset( $pair['q'] ) ? Seoward_Meta::sanitize_line( $pair['q'] ) : '';
					$a = is_array( $pair ) && isset( $pair['a'] ) ? trim( sanitize_textarea_field( (string) $pair['a'] ) ) : '';
					if ( '' !== $q && '' !== $a ) {
						$pairs[] = array(
							'q' => $q,
							'a' => $a,
						);
					}
				}
				return array_slice( $pairs, 0, self::FAQ_MAX );
			case 'lines':
				$lines = is_array( $raw ) ? $raw : preg_split( '/[\r\n]+/', (string) $raw );
				// An address line keeps its %xx through clean_url() (sanitize_text_field() would drop them).
				$clean = array();
				foreach ( $lines as $line ) {
					$line    = trim( is_scalar( $line ) ? (string) $line : '' );
					$clean[] = preg_match( '#^https?://#i', $line ) ? Seoward_Schema::clean_url( $line ) : trim( sanitize_text_field( $line ) );
				}
				return implode( "\n", array_filter( $clean ) );
			case 'url':
				return Seoward_Schema::clean_url( is_scalar( $raw ) ? $raw : '' );
			case 'number':
				$raw = is_scalar( $raw ) ? str_replace( ',', '', trim( (string) $raw ) ) : '';
				return is_numeric( $raw ) ? $raw : ''; // As typed: 24.50 stays 24.50.
			case 'datetime':
				$time = is_scalar( $raw ) && '' !== trim( (string) $raw ) ? strtotime( (string) $raw ) : false;
				return $time ? gmdate( 'Y-m-d\TH:i', $time ) : '';
			case 'select':
				return is_scalar( $raw ) && isset( $def['options'][ (string) $raw ] ) ? (string) $raw : '';
			default:
				return is_scalar( $raw ) ? Seoward_Meta::sanitize_line( $raw ) : '';
		}
	}

	/**
	 * Custom JSON-LD: kept only when it is a JSON object or list, so a typo
	 * can never break the page. '' otherwise.
	 *
	 * @param string $json Input.
	 * @return string Normalised JSON or ''.
	 */
	public static function clean_custom( $json ) {
		$json = trim( (string) $json );
		if ( '' === $json || strlen( $json ) > self::CUSTOM_MAX ) {
			return '';
		}
		// Pasted from a page: drop a surrounding <script> tag.
		$json = trim( preg_replace( '#^<script[^>]*>|</script>$#i', '', $json ) );
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return '';
		}
		$data = self::clean_json( $data );
		if ( ! self::custom_nodes( $data ) ) {
			return '';
		}
		return (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	}

	/**
	 * Decoded JSON-LD sanitized: keys lose every HTML tag, string values keep only
	 * the few tags Google reads in rich result text (FAQ answers: headings,
	 * paragraphs, lists, links, bold and italic, see JSON_TAGS) through wp_kses(),
	 * and both lose control characters. Numbers and booleans stay. Percent-encoding
	 * in addresses is kept, which sanitize_text_field() would strip.
	 *
	 * @param array $data Decoded JSON.
	 * @param int   $depth Nesting so far.
	 * @return array
	 */
	private static function clean_json( array $data, $depth = 0 ) {
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) ) {
				$key = self::clean_json_text( $key, true );
				if ( '' === $key ) {
					continue;
				}
			}
			if ( is_array( $value ) ) {
				if ( $depth < 20 ) {
					$out[ $key ] = self::clean_json( $value, $depth + 1 );
				}
			} elseif ( is_string( $value ) ) {
				$out[ $key ] = self::clean_json_text( $value );
			} elseif ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ) {
				$out[ $key ] = $value;
			}
		}
		return wp_is_numeric_array( $data ) ? array_values( $out ) : $out;
	}

	/** Tags a JSON-LD string may keep: what Google reads in rich result text. */
	const JSON_TAGS = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'br', 'ol', 'ul', 'li', 'a', 'p', 'div', 'b', 'strong', 'i', 'em' );

	/**
	 * @param string $text  A JSON-LD key or value.
	 * @param bool   $plain No tags at all (keys).
	 * @return string
	 */
	private static function clean_json_text( $text, $plain = false ) {
		$text = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_check_invalid_utf8( $text ) );
		if ( false === strpos( $text, '<' ) || wp_strip_all_tags( $text ) === trim( $text ) ) {
			return trim( $text ); // No tags ("a < b" included): left as it is (wp_kses() would turn a lone & in an address into &amp;).
		}
		if ( $plain ) {
			return trim( wp_strip_all_tags( $text ) );
		}
		$allowed = array_fill_keys( self::JSON_TAGS, array() );
		$allowed['a'] = array(
			'href'  => true,
			'title' => true,
		);
		return trim( wp_kses( wp_pre_kses_less_than( $text ), $allowed, array( 'http', 'https', 'mailto', 'tel' ) ) );
	}

	/**
	 * The nodes in custom JSON-LD: an @graph, a list, or one object.
	 *
	 * @param array $data Decoded JSON.
	 * @return array[]
	 */
	public static function custom_nodes( array $data ) {
		if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
			$data = $data['@graph'];
		} elseif ( ! wp_is_numeric_array( $data ) ) {
			$data = array( $data );
		}
		$nodes = array();
		foreach ( $data as $node ) {
			// A node needs a type, or the @id of the node it adds to.
			if ( is_array( $node ) && ( ! empty( $node['@type'] ) || ( ! empty( $node['@id'] ) && count( $node ) > 1 ) ) ) {
				unset( $node['@context'] );
				$nodes[] = $node;
			}
		}
		return $nodes;
	}

	/* ---------------------------------------------------------------------
	 * Graph
	 * ------------------------------------------------------------------ */

	/**
	 * What a post adds to the graph.
	 *
	 * @param WP_Post     $post     Post.
	 * @param array       $page     WebPage facts from Seoward_Schema.
	 * @param string      $home     Home URL with trailing slash.
	 * @param array       $publisher Publisher node.
	 * @param string|null $override Unsaved editor value (JSON), or null for the stored one.
	 * @return array{page_type:?string,page_props:array,nodes:array,custom:array,type:string}
	 */
	public static function for_post( WP_Post $post, array $page, $home, array $publisher, $override = null ) {
		$value = self::decode( null === $override ? get_post_meta( $post->ID, self::META, true ) : $override );
		$types = self::all();
		$type  = isset( $types[ $value['type'] ] ) ? $value['type'] : self::default_for( $post->post_type );
		$def   = $types[ $type ] ?? $types['WebPage'];
		$f     = self::fields( $def, $value['fields'], $post );

		$out = array(
			'type'       => $type,
			'page_type'  => null,
			'page_props' => array(),
			'nodes'      => array(),
			'custom'     => array(),
		);

		if ( 'page' === $def['kind'] ) {
			$out['page_type'] = $type;
			if ( 'FAQPage' === $type && ! empty( $f['faq'] ) ) {
				$out['page_props']['mainEntity'] = self::faq_entities( $f['faq'] );
			}
		} else {
			$node = self::entity( $type, $f, $post, $page, $home, $publisher );
			if ( $node ) {
				$out['nodes'][]                  = $node;
				$out['page_props']['mainEntity'] = array( '@id' => $node['@id'] );
			}
		}

		if ( '' !== $value['custom'] ) {
			$data = json_decode( $value['custom'], true );
			if ( is_array( $data ) ) {
				$out['custom'] = self::custom_tokens( self::custom_nodes( $data ), $post, $page, $publisher );
			}
		}
		return $out;
	}

	/**
	 * Fill the tokens in custom nodes for one page. A property whose text
	 * comes out empty is left out (no featured image, no "image": "").
	 *
	 * @param array[]      $nodes     Nodes.
	 * @param WP_Post|null $post      Post, or null on a listing (post tokens are then empty).
	 * @param array   $page      WebPage facts: url, name, description.
	 * @param array   $publisher Publisher node.
	 * @return array[]
	 */
	public static function custom_tokens( array $nodes, $post, array $page, array $publisher ) {
		$lookup = static function ( $name, $arg ) use ( $post, $page, $publisher ) {
			switch ( $name ) {
				case 'seo_title':
					return (string) ( $page['name'] ?? '' );
				case 'seo_description':
					return (string) ( $page['description'] ?? '' );
				case 'url':
					return (string) ( $page['url'] ?? '' );
				case 'org_name':
					return (string) ( $publisher['name'] ?? '' );
				case 'org_url':
					return (string) ( $publisher['url'] ?? '' );
				case 'org_logo':
					return (string) ( $publisher['logo']['url'] ?? ( $publisher['image']['url'] ?? '' ) );
				case 'site':
					return html_entity_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' );
				case 'year':
					return wp_date( 'Y' );
			}
			if ( ! $post ) {
				return '';
			}
			switch ( $name ) {
				case 'featured_image':
					return (string) get_the_post_thumbnail_url( $post, 'full' );
				case 'categories':
				case 'tags':
					$tax   = 'tags' === $name ? 'post_tag' : 'category';
					$terms = is_object_in_taxonomy( $post->post_type, $tax ) ? get_the_terms( $post, $tax ) : false;
					return is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
				case 'primary_term':
					return self::primary_term( $post );
				case 'keyword':
					return (string) get_post_meta( $post->ID, Seoward_Meta::PREFIX . 'keyword', true );
				case 'date_iso':
					return (string) get_post_time( 'c', true, $post );
				case 'modified_iso':
					return (string) get_post_modified_time( 'c', true, $post );
			}
			return Seoward_Resolver::post_token( $post, $name, $arg );
		};
		$out    = array();
		foreach ( $nodes as $node ) {
			$node = self::fill( $node, $lookup );
			if ( $node ) {
				$out[] = $node;
			}
		}
		return $out;
	}

	/**
	 * The name of the post's main term: its first category, else the first
	 * term of its first hierarchical taxonomy.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function primary_term( WP_Post $post ) {
		$main = Seoward_Meta::primary_term( $post );
		if ( $main ) {
			return html_entity_decode( wp_strip_all_tags( $main->name ), ENT_QUOTES, 'UTF-8' );
		}
		$taxes = get_object_taxonomies( $post->post_type, 'objects' );
		if ( isset( $taxes['category'] ) ) {
			$taxes = array( 'category' => $taxes['category'] ) + $taxes;
		}
		foreach ( $taxes as $tax ) {
			if ( ! $tax->hierarchical || ! $tax->public ) {
				continue;
			}
			$terms = get_the_terms( $post, $tax->name );
			if ( is_array( $terms ) && $terms ) {
				return html_entity_decode( wp_strip_all_tags( $terms[0]->name ), ENT_QUOTES, 'UTF-8' );
			}
		}
		return '';
	}

	/**
	 * @param array    $node   Node or value.
	 * @param callable $lookup function( name, arg ): string.
	 * @return array
	 */
	private static function fill( array $node, callable $lookup ) {
		$list = wp_is_numeric_array( $node );
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$filled = self::fill( $value, $lookup );
				// Emptied by a token with no value: an object left with only its type says nothing.
				if ( $filled !== $value && ( ! $filled || array( '@type' ) === array_keys( $filled ) ) ) {
					unset( $node[ $key ] );
				} else {
					$node[ $key ] = $filled;
				}
			} elseif ( is_string( $value ) && false !== strpos( $value, '{' ) ) {
				$count = 0;
				$text  = preg_replace_callback(
					'/\{(' . self::CUSTOM_TOKENS . ')(?::([A-Za-z0-9_\-]+))?\}/',
					static function ( $m ) use ( $lookup ) {
						return (string) $lookup( $m[1], $m[2] ?? '' );
					},
					$value,
					-1,
					$count
				);
				if ( $count ) {
					$text = trim( (string) $text );
					if ( '' === $text ) {
						unset( $node[ $key ] );
					} else {
						$node[ $key ] = $text;
					}
				}
			}
		}
		return $list ? array_values( $node ) : $node;
	}

	/**
	 * The types a term archive can take: page kinds only (a category page is
	 * a listing, never a product or an event itself).
	 *
	 * @return array
	 */
	public static function term_types() {
		return array_filter(
			self::all(),
			static function ( $def ) {
				return 'page' === $def['kind'];
			}
		);
	}

	/**
	 * What a term archive adds to the graph: its page type (CollectionPage
	 * unless it chose another, e.g. FAQPage) and any custom JSON-LD.
	 *
	 * @param WP_Term     $term      Term.
	 * @param string|null $override  Unsaved value (JSON), or null for the stored one.
	 * @param array       $page      WebPage facts (for tokens in custom JSON-LD).
	 * @param array       $publisher Publisher node.
	 * @return array{page_type:?string,page_props:array,nodes:array,custom:array,type:string}
	 */
	public static function for_term( WP_Term $term, $override = null, array $page = array(), array $publisher = array() ) {
		$value = self::decode( null === $override ? get_term_meta( $term->term_id, self::META, true ) : $override );
		$types = self::term_types();
		$type  = isset( $types[ $value['type'] ] ) ? $value['type'] : 'CollectionPage';
		$out   = array(
			'type'       => $type,
			'page_type'  => $type,
			'page_props' => array(),
			'nodes'      => array(),
			'custom'     => array(),
		);
		if ( 'FAQPage' === $type && ! empty( $value['fields']['faq'] ) && is_array( $value['fields']['faq'] ) ) {
			$out['page_props']['mainEntity'] = self::faq_entities( $value['fields']['faq'] );
		}
		if ( '' !== $value['custom'] ) {
			$data = json_decode( $value['custom'], true );
			if ( is_array( $data ) ) {
				$out['custom'] = self::custom_tokens( self::custom_nodes( $data ), null, $page, $publisher );
			}
		}
		return $out;
	}

	/**
	 * @param array $pairs FAQ pairs { q, a }.
	 * @return array Question nodes.
	 */
	private static function faq_entities( array $pairs ) {
		return array_map(
			static function ( $pair ) {
				return array(
					'@type'          => 'Question',
					'name'           => $pair['q'],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $pair['a'],
					),
				);
			},
			$pairs
		);
	}

	/**
	 * Field values with defaults applied and tokens rendered.
	 *
	 * @param array   $def    Type definition.
	 * @param array   $stored Stored fields.
	 * @param WP_Post $post   Post.
	 * @return array
	 */
	private static function fields( array $def, array $stored, WP_Post $post ) {
		$out = array();
		foreach ( $def['fields'] as $key => $field ) {
			$value = isset( $stored[ $key ] ) && '' !== $stored[ $key ] && array() !== $stored[ $key ] ? $stored[ $key ] : $field['default'];
			if ( in_array( $field['input'], array( 'text', 'lines' ), true ) && is_string( $value ) && false !== strpos( $value, '{' ) ) {
				$value = Seoward_Resolver::render_for_post( $post, $value );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * The main-subject node for an entity type.
	 *
	 * @param string  $type      Type key.
	 * @param array   $f         Field values.
	 * @param WP_Post $post      Post.
	 * @param array   $page      WebPage facts.
	 * @param string  $home      Home URL.
	 * @param array   $publisher Publisher node.
	 * @return array|null
	 */
	private static function entity( $type, array $f, WP_Post $post, array $page, $home, array $publisher ) {
		$url   = $page['url'];
		$image = get_the_post_thumbnail_url( $post, 'full' );
		$node  = array(
			'@type'            => $type,
			'@id'              => $url . '#main',
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
		);
		$pub   = array( '@id' => $publisher['@id'] );

		switch ( $type ) {
			case 'Article':
			case 'BlogPosting':
			case 'NewsArticle':
				$node['headline']      = Seoward_Tokens::shorten( $f['headline'], 110 );
				$node['datePublished'] = get_post_time( 'c', true, $post );
				$node['dateModified']  = get_post_modified_time( 'c', true, $post );
				$node['publisher']     = $pub;
				if ( '' !== $f['author'] ) {
					$person = Seoward_Schema::author_node( (int) $post->post_author );
					// The post's own author: the same Person as on their profile page (job title, profiles).
					$node['author'] = $person && $person['name'] === $f['author'] ? $person : array(
						'@type' => 'Person',
						'name'  => $f['author'],
						'url'   => get_author_posts_url( (int) $post->post_author ),
					);
				}
				break;

			case 'Service':
				$node['name']     = $f['name'];
				$node['provider'] = $pub;
				if ( '' !== $f['service_type'] ) {
					$node['serviceType'] = $f['service_type'];
				}
				$area = '' !== $f['area'] ? $f['area'] : Seoward_Schema::settings()['area'];
				if ( '' !== $area ) {
					$node['areaServed'] = array_values( array_filter( array_map( 'trim', explode( ',', $area ) ) ) );
				}
				break;

			case 'Product':
				$node['name']  = $f['name'];
				$node['url']   = $url;
				$node['brand'] = array(
					'@type' => 'Brand',
					'name'  => '' !== $f['brand'] ? $f['brand'] : $publisher['name'],
				);
				if ( '' !== $f['category'] ) {
					$node['category'] = $f['category'];
				}
				if ( '' !== $f['sku'] ) {
					$node['sku'] = $f['sku'];
				}
				if ( '' !== $f['price'] && '' !== $f['currency'] ) {
					$node['offers'] = array(
						'@type'         => 'Offer',
						'price'         => $f['price'],
						'priceCurrency' => strtoupper( $f['currency'] ),
						'availability'  => 'https://schema.org/' . ( '' !== $f['availability'] ? $f['availability'] : 'InStock' ),
						'url'           => $url,
					);
				}
				break;

			case 'SoftwareApplication':
			case 'WebApplication':
				$node['name']                = $f['name'];
				$node['url']                 = $url;
				$node['applicationCategory'] = '' !== $f['app_category'] ? $f['app_category'] : 'BusinessApplication';
				$node['publisher']           = $pub;
				$os                          = '' !== $f['os'] ? $f['os'] : ( 'WebApplication' === $type ? 'Web browser' : '' );
				if ( '' !== $os ) {
					$node['operatingSystem'] = $os;
				}
				if ( '' !== $f['features'] ) {
					$node['featureList'] = explode( "\n", $f['features'] );
				}
				if ( '' !== $f['price'] ) {
					$node['offers'] = array_filter(
						array(
							'@type'         => 'Offer',
							'price'         => $f['price'],
							'priceCurrency' => '' !== $f['currency'] ? strtoupper( $f['currency'] ) : '',
							'url'           => $url,
						),
						'strlen'
					);
				}
				break;

			case 'HowTo':
				$steps = '' !== $f['steps'] ? explode( "\n", $f['steps'] ) : array();
				if ( ! $steps ) {
					return null; // A how-to without steps says nothing.
				}
				$node['name'] = $f['name'];
				$node['step'] = array();
				foreach ( $steps as $i => $step ) {
					$node['step'][] = array(
						'@type'    => 'HowToStep',
						'position' => $i + 1,
						'text'     => $step,
					);
				}
				if ( '' !== $f['time'] && (float) $f['time'] > 0 ) {
					$node['totalTime'] = 'PT' . (int) round( (float) $f['time'] ) . 'M';
				}
				foreach ( array(
					'supplies' => array( 'supply', 'HowToSupply' ),
					'tools'    => array( 'tool', 'HowToTool' ),
				) as $key => $prop ) {
					if ( '' !== $f[ $key ] ) {
						$node[ $prop[0] ] = array_map(
							static function ( $name ) use ( $prop ) {
								return array(
									'@type' => $prop[1],
									'name'  => $name,
								);
							},
							explode( "\n", $f[ $key ] )
						);
					}
				}
				break;

			case 'VideoObject':
				$video = self::video( $f['video_url'] );
				if ( ! $video ) {
					return null; // A video without an address says nothing.
				}
				$node['name'] = $f['name'];
				$node        += $video['props'];
				$thumbnail    = '' !== $f['thumbnail'] ? $f['thumbnail'] : ( '' !== $video['thumbnail'] ? $video['thumbnail'] : (string) $image );
				if ( '' !== $thumbnail ) {
					$node['thumbnailUrl'] = $thumbnail;
				}
				if ( '' !== $f['uploaded'] ) {
					$node['uploadDate'] = self::local_time( $f['uploaded'] );
				}
				if ( '' !== $f['seconds'] && (float) $f['seconds'] > 0 ) {
					$node['duration'] = 'PT' . (int) round( (float) $f['seconds'] ) . 'S';
				}
				$image = ''; // The thumbnail is the video's picture.
				break;

			case 'Event':
				if ( '' === $f['start'] ) {
					return null; // Google ignores events without a start date.
				}
				$node['name']                = $f['name'];
				$node['startDate']           = self::local_time( $f['start'] );
				$node['eventAttendanceMode'] = 'https://schema.org/' . ( '' !== $f['attendance'] ? $f['attendance'] : 'Offline' ) . 'EventAttendanceMode';
				$node['eventStatus']         = 'https://schema.org/EventScheduled';
				$node['organizer']           = $pub;
				if ( '' !== $f['end'] ) {
					$node['endDate'] = self::local_time( $f['end'] );
				}
				$places = array();
				if ( 'Online' !== $f['attendance'] && ( '' !== $f['location_name'] || '' !== $f['location'] ) ) {
					$places[] = array_filter(
						array(
							'@type'   => 'Place',
							'name'    => $f['location_name'],
							'address' => $f['location'],
						)
					);
				}
				if ( 'Offline' !== $f['attendance'] && '' !== $f['online_url'] ) {
					$places[] = array(
						'@type' => 'VirtualLocation',
						'url'   => $f['online_url'],
					);
				}
				if ( $places ) {
					$node['location'] = 1 === count( $places ) ? $places[0] : $places;
				}
				if ( '' !== $f['price'] || '' !== $f['ticket_url'] ) {
					$node['offers'] = array_filter(
						array(
							'@type'         => 'Offer',
							'price'         => $f['price'],
							'priceCurrency' => '' !== $f['currency'] ? strtoupper( $f['currency'] ) : '',
							'url'           => '' !== $f['ticket_url'] ? $f['ticket_url'] : $url,
							'availability'  => 'https://schema.org/InStock',
						),
						'strlen'
					);
				}
				break;

			case 'Person':
				$node['name'] = $f['name'];
				$node['url']  = $url;
				if ( '' !== $f['job_title'] ) {
					$node['jobTitle'] = $f['job_title'];
				}
				if ( '' !== $f['same_as'] ) {
					$node['sameAs'] = array_values( array_filter( array_map( array( 'Seoward_Schema', 'clean_url' ), explode( "\n", $f['same_as'] ) ) ) );
				}
				if ( $image ) {
					$node['image'] = $image;
					$image         = '';
				}
				break;

			case 'LocalBusiness':
				$node['@type']              = '' !== $f['business_type'] ? $f['business_type'] : 'LocalBusiness';
				$node['name']               = $f['name'];
				$node['url']                = $url;
				$node['parentOrganization'] = $pub;
				if ( '' !== $f['phone'] ) {
					$node['telephone'] = $f['phone'];
				}
				$address = array_filter(
					array(
						'streetAddress'   => $f['street'],
						'addressLocality' => $f['locality'],
						'addressRegion'   => $f['region'],
						'postalCode'      => $f['postcode'],
						'addressCountry'  => $f['country'],
					),
					'strlen'
				);
				if ( $address ) {
					$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
				}
				if ( '' !== $f['hours'] ) {
					$node['openingHours'] = explode( "\n", $f['hours'] );
				}
				if ( ! $image ) {
					$logo  = Seoward_Schema::logo();
					$image = $logo ? $logo['url'] : '';
				}
				break;

			default:
				return null;
		}

		if ( '' !== $page['description'] ) {
			$node['description'] = $page['description'];
		}
		if ( $image ) {
			$node['image'] = $image;
		}
		return $node;
	}

	/**
	 * What a video's address says about it: a YouTube or Vimeo link gives the
	 * player address (and YouTube its thumbnail, which follows from the ID);
	 * any other address is taken as the video file. No request is made.
	 *
	 * @param string $url Video address.
	 * @return array{props:array,thumbnail:string}|null Null without an address.
	 */
	public static function video( $url ) {
		$url = trim( (string) $url );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return null;
		}
		if ( preg_match( '#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([A-Za-z0-9_-]{6,20})#', $url, $m ) ) {
			return array(
				'props'     => array( 'embedUrl' => 'https://www.youtube.com/embed/' . $m[1] ),
				'thumbnail' => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg',
			);
		}
		if ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#', $url, $m ) ) {
			return array(
				'props'     => array( 'embedUrl' => 'https://player.vimeo.com/video/' . $m[1] ),
				'thumbnail' => '',
			);
		}
		return array(
			'props'     => array( 'contentUrl' => $url ),
			'thumbnail' => '',
		);
	}

	/**
	 * A stored local date and time (Y-m-d\TH:i) with the site's UTC offset.
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	private static function local_time( $value ) {
		$date = date_create_immutable( $value, wp_timezone() );
		return $date ? $date->format( 'c' ) : $value;
	}
}
