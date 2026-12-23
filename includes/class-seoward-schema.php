<?php
/**
 * Schema: one JSON-LD `@graph` per page with stable `@id`s.
 *
 * Global nodes come from Settings > Schema: the publisher (Organization, a
 * LocalBusiness subtype or Person) and the WebSite. Every page adds its own
 * WebPage (or CollectionPage / SearchResultsPage) linked to both, plus a
 * BreadcrumbList. Names and descriptions come from Seoward_Resolver, so the
 * graph never disagrees with the title and description tags.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Schema {

	const TYPES = array( 'Organization', 'LocalBusiness', 'Person' );

	/**
	 * Organization subtypes (schema.org names) for publishers nobody visits in
	 * person: companies, software and online businesses, charities, schools.
	 * schema.org has no SoftwareCompany: a software firm is a Corporation (or
	 * an Organization) that knowsAbout its field.
	 */
	const ORG_TYPES = array(
		'Organization',
		'Corporation',
		'OnlineBusiness',
		'OnlineStore',
		'NGO',
		'EducationalOrganization',
		'GovernmentOrganization',
		'MedicalOrganization',
		'NewsMediaOrganization',
		'ResearchOrganization',
		'SportsOrganization',
		'Consortium',
	);

	/** Settings that hold one entry per line. */
	const LINE_KEYS = array( 'hours', 'same_as', 'alternate_names', 'contacts', 'locations' );

	/** LocalBusiness subtypes offered on the Schema screen (schema.org names). */
	const BUSINESS_TYPES = array(
		'LocalBusiness',
		'ProfessionalService',
		'HomeAndConstructionBusiness',
		'GeneralContractor',
		'Electrician',
		'Plumber',
		'HVACBusiness',
		'RoofingContractor',
		'HousePainter',
		'Locksmith',
		'MovingCompany',
		'AutoRepair',
		'AutomotiveBusiness',
		'Dentist',
		'MedicalClinic',
		'Physician',
		'Optician',
		'Pharmacy',
		'VeterinaryCare',
		'HealthAndBeautyBusiness',
		'BeautySalon',
		'HairSalon',
		'DaySpa',
		'ExerciseGym',
		'LegalService',
		'Attorney',
		'AccountingService',
		'FinancialService',
		'InsuranceAgency',
		'RealEstateAgent',
		'EmploymentAgency',
		'TravelAgency',
		'ChildCare',
		'Store',
		'Restaurant',
		'CafeOrCoffeeShop',
		'BarOrPub',
		'Bakery',
		'LodgingBusiness',
		'Hotel',
	);

	/** Settings with their defaults (stored under `schema` in seoward_settings). */
	public static function defaults() {
		return array(
			'enabled'       => 1,
			'type'          => 'Organization',
			'business_type' => 'LocalBusiness',
			'name'          => '',
			'logo'          => '',
			'description'   => '',
			'email'         => '',
			'phone'         => '',
			'street'        => '',
			'locality'      => '',
			'region'        => '',
			'postcode'      => '',
			'country'       => '',
			'hours'         => '',
			'area'          => '',
			'price'         => '',
			'same_as'       => '',
			// Organisation detail
			'org_type'            => 'Organization',
			'legal_name'          => '',
			'alternate_names'     => '', // One per line.
			'parent_name'         => '',
			'parent_url'          => '',
			'contacts'            => '', // One per line: "Sales | +1 503 555 0100 | sales@example.com | https://…".
			'locations'           => '', // One per line: "Portland office | 1 Main St, Portland, OR 97201, US | +1 503 555 0100".
			'knows_about'         => '', // Topics, comma separated.
			'language'            => '', // BCP 47 tag such as en-US; '' = the site language.
			'website_description' => '', // '' = the tagline.
			'search_action'       => 0,
			// Returns (shops): Google reads the policy from the Organization.
			'returns'             => '', // '' none stated, window, unlimited, none (no returns).
			'returns_days'        => '',
			'returns_fees'        => '', // free, customer.
			'returns_method'      => '', // mail, store.
			'returns_country'     => '', // Two letters; '' = the address country.
			'returns_url'         => '', // The returns policy page.
		);
	}

	/** Return policy kinds => schema.org category. */
	const RETURNS = array(
		'window'    => 'MerchantReturnFiniteReturnWindow',
		'unlimited' => 'MerchantReturnUnlimitedWindow',
		'none'      => 'MerchantReturnNotPermitted',
	);

	public static function settings() {
		$stored = Seoward_Settings::get( 'schema' );
		return array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::defaults() ) : array() );
	}

	/**
	 * Clean a submitted `schema` array.
	 *
	 * @param array $raw Unslashed input.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$clean = array();
		foreach ( self::defaults() as $key => $default ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
			switch ( $key ) {
				case 'enabled':
					$clean[ $key ] = '' === $value || '0' === $value ? 0 : 1;
					break;
				case 'type':
					$clean[ $key ] = in_array( $value, self::TYPES, true ) ? $value : $default;
					break;
				case 'business_type':
					$clean[ $key ] = in_array( $value, self::BUSINESS_TYPES, true ) ? $value : $default;
					break;
				case 'org_type':
					$clean[ $key ] = in_array( $value, self::ORG_TYPES, true ) ? $value : $default;
					break;
				case 'search_action':
					$clean[ $key ] = '' === $value || '0' === $value ? 0 : 1;
					break;
				case 'returns':
					$clean[ $key ] = isset( self::RETURNS[ $value ] ) ? $value : '';
					break;
				case 'returns_days':
					$clean[ $key ] = '' === trim( $value ) ? '' : (string) min( 3650, max( 1, absint( $value ) ) );
					break;
				case 'returns_fees':
					$clean[ $key ] = in_array( $value, array( 'free', 'customer' ), true ) ? $value : '';
					break;
				case 'returns_method':
					$clean[ $key ] = in_array( $value, array( 'mail', 'store' ), true ) ? $value : '';
					break;
				case 'returns_country':
					$value         = strtoupper( trim( $value ) );
					$clean[ $key ] = preg_match( '/^[A-Z]{2}$/', $value ) ? $value : '';
					break;
				case 'returns_url':
				case 'logo':
				case 'parent_url':
					$clean[ $key ] = self::clean_url( $value );
					break;
				case 'language':
					$value         = str_replace( '_', '-', trim( $value ) );
					$clean[ $key ] = preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $value ) ? $value : '';
					break;
				case 'knows_about':
				case 'area':
					$clean[ $key ] = implode( ', ', self::split_list( sanitize_text_field( $value ) ) );
					break;
				case 'email':
					$clean[ $key ] = sanitize_email( $value );
					break;
				case 'hours':
				case 'same_as':
				case 'alternate_names':
				case 'contacts':
				case 'locations':
					$lines = array();
					foreach ( preg_split( '/[\r\n]+/', $value ) as $line ) {
						$line = self::clean_line( $key, $line );
						if ( '' !== $line ) {
							$lines[] = $line;
						}
					}
					$clean[ $key ] = implode( "\n", array_unique( $lines ) );
					break;
				default:
					$clean[ $key ] = sanitize_text_field( $value );
			}
		}
		return $clean;
	}

	/**
	 * One line of a one-per-line setting, cleaned; '' when it is not usable.
	 *
	 * @param string $key  Setting key (LINE_KEYS).
	 * @param string $line Raw line.
	 * @return string
	 */
	public static function clean_line( $key, $line ) {
		$line = trim( (string) $line );
		if ( '' === $line ) {
			return '';
		}
		switch ( $key ) {
			case 'same_as':
				return self::clean_url( $line );
			case 'contacts':
				$c = self::contact( $line );
				// A page on this site is kept as post:ID, so the address follows it to the live domain.
				if ( '' !== $c['url'] && 0 !== strpos( $c['url'], 'post:' ) ) {
					$id       = url_to_postid( $c['url'] );
					$c['url'] = $id ? 'post:' . $id : $c['url'];
				}
				return '' !== $c['type'] && ( '' !== $c['phone'] || '' !== $c['email'] || '' !== $c['url'] ) ? implode( ' | ', array_filter( $c, 'strlen' ) ) : '';
			case 'locations':
				$l = self::location( $line );
				return '' !== $l['name'] || '' !== $l['address'] ? implode( ' | ', array_filter( $l, 'strlen' ) ) : '';
			default:
				return sanitize_text_field( $line );
		}
	}

	/**
	 * A contact point line: "Sales | +1 503 555 0100 | sales@example.com | https://…".
	 * Parts are told apart by shape, so their order and number do not matter;
	 * the first that is none of phone, email or address is the contact type.
	 *
	 * @param string $line Line.
	 * @return array{type:string,phone:string,email:string,url:string}
	 */
	public static function contact( $line ) {
		$out = array(
			'type'  => '',
			'phone' => '',
			'email' => '',
			'url'   => '',
		);
		// Split first: an address keeps its %xx through clean_url(); other parts are text.
		foreach ( explode( '|', (string) $line ) as $raw ) {
			$part = trim( sanitize_text_field( $raw ) );
			if ( '' === $part ) {
				continue;
			}
			if ( '' === $out['url'] && preg_match( '#^\s*https?://#i', $raw ) && '' !== self::clean_url( trim( $raw ) ) ) {
				$out['url'] = self::clean_url( trim( $raw ) );
				continue;
			}
			if ( '' === $out['email'] && is_email( $part ) ) {
				$out['email'] = sanitize_email( $part );
			} elseif ( '' === $out['url'] && preg_match( '/^post:\d+$/', $part ) ) {
				$out['url'] = $part;
			} elseif ( '' === $out['url'] && '' !== self::clean_url( $part ) ) {
				$out['url'] = self::clean_url( $part );
			} elseif ( '' === $out['phone'] && self::is_phone( $part ) ) {
				$out['phone'] = $part;
			} elseif ( '' === $out['type'] ) {
				$out['type'] = $part;
			}
		}
		return $out;
	}

	/**
	 * An office line: "Name | one-line address | phone". The phone may sit
	 * anywhere after the name; a line with only an address has no name.
	 *
	 * @param string $line Line.
	 * @return array{name:string,address:string,phone:string}
	 */
	public static function location( $line ) {
		$out   = array(
			'name'    => '',
			'address' => '',
			'phone'   => '',
		);
		$parts = array_values( array_filter( array_map( 'trim', explode( '|', sanitize_text_field( $line ) ) ), 'strlen' ) );
		foreach ( $parts as $i => $part ) {
			if ( $i > 0 && '' === $out['phone'] && self::is_phone( $part ) ) {
				$out['phone'] = $part;
			} elseif ( 0 === $i && count( $parts ) > 1 ) {
				$out['name'] = $part;
			} elseif ( '' === $out['address'] ) {
				$out['address'] = $part;
			}
		}
		return $out;
	}

	/** An address as printed: post:ID becomes the page's current address ('' once unpublished). */
	public static function link( $url ) {
		if ( preg_match( '/^post:(\d+)$/', (string) $url, $m ) ) {
			$post = get_post( (int) $m[1] );
			return $post && 'publish' === $post->post_status ? (string) get_permalink( $post ) : '';
		}
		return (string) $url;
	}

	/** Contact lines with post:ID shown as the page's address (the Schema screen's textarea). */
	public static function contacts_for_display( $text ) {
		return preg_replace_callback(
			'/\bpost:(\d+)\b/',
			static function ( $m ) {
				$url = self::link( 'post:' . $m[1] );
				return '' !== $url ? $url : $m[0];
			},
			(string) $text
		);
	}

	/** Digits with the usual phone punctuation, at least six digits. */
	private static function is_phone( $text ) {
		return (bool) preg_match( '/^\+?[\d\s().\-\/]+$/', $text ) && preg_match_all( '/\d/', $text ) >= 6;
	}

	/** "a, b,, c" as array( a, b, c ). */
	public static function split_list( $text ) {
		return array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $text ) ), 'strlen' ) ) );
	}

	/** The schema's language: the override from the Schema screen, else the site's. */
	public static function language() {
		$own = self::settings()['language'];
		return '' !== $own ? $own : get_bloginfo( 'language' );
	}

	/**
	 * A full http(s) address, or '' (esc_url_raw() alone turns "not a url" into "http://not%20a%20url").
	 *
	 * @param string $url Input.
	 * @return string
	 */
	public static function clean_url( $url ) {
		$url = trim( (string) $url );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! preg_match( '#^https?://#i', $url ) || preg_match( '/\s/u', $url ) || ! $host || false === strpos( $host, '.' ) ) {
			return '';
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/* ---------------------------------------------------------------------
	 * Graph
	 * ------------------------------------------------------------------ */

	/**
	 * The graph for the main query, or null when schema is off or the
	 * request is not a page.
	 *
	 * @return array|null
	 */
	public static function current() {
		$resolved = Seoward_Resolver::current();
		if ( ! $resolved || ! self::settings()['enabled'] ) {
			return null;
		}
		return self::graph( self::current_page( $resolved ) );
	}

	/**
	 * The site-wide nodes as printed on every page: the publisher, then the
	 * WebSite. Empty while schema is off.
	 *
	 * @return array[]
	 */
	public static function site_nodes() {
		if ( ! self::settings()['enabled'] ) {
			return array();
		}
		$home      = trailingslashit( home_url() );
		$publisher = self::publisher( $home );
		$graph     = self::graph( null );
		return array( $publisher, (array) ( $graph['@graph'][1] ?? array() ) );
	}

	/**
	 * The breadcrumb trail of the page being viewed, the same one the schema
	 * prints: list of array( name, url ). Empty on 404s and before the query.
	 *
	 * @return array
	 */
	public static function trail() {
		$resolved = Seoward_Resolver::current();
		if ( ! $resolved ) {
			return array();
		}
		$page = self::current_page( $resolved );
		return $page ? array_values( $page['crumbs'] ) : array();
	}

	/**
	 * The graph a post would print (editor preview).
	 *
	 * @param WP_Post     $post     Post, possibly with unsaved values laid over it.
	 * @param array       $resolved Seoward_Resolver::for_post() result.
	 * @param string|null $schema   Unsaved per-page schema (JSON), or null for the stored one.
	 * @return array|null
	 */
	public static function for_post( WP_Post $post, array $resolved, $schema = null ) {
		if ( ! self::settings()['enabled'] ) {
			return null;
		}
		$page                    = self::post_page( $post, $resolved );
		$page['schema_override'] = $schema;
		return self::graph( $page );
	}

	/**
	 * Assemble the graph.
	 *
	 * @param array|null $page WebPage facts: type, url, name, description, post, crumbs. Null for 404s.
	 * @return array
	 */
	private static function graph( $page ) {
		$home      = trailingslashit( home_url() );
		$publisher = self::publisher( $home );
		$nodes     = array(
			$publisher,
			array(
				'@type'      => 'WebSite',
				'@id'        => $home . '#website',
				'url'        => $home,
				'name'       => self::plain( get_bloginfo( 'name' ) ),
				'inLanguage' => self::language(),
				'publisher'  => array( '@id' => $publisher['@id'] ),
			),
		);
		$settings    = self::settings();
		$description = '' !== $settings['website_description'] ? $settings['website_description'] : self::plain( get_bloginfo( 'description' ) );
		if ( '' !== $description ) {
			$nodes[1]['description'] = $description;
		}
		if ( $settings['search_action'] ) {
			$nodes[1]['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			);
		}

		if ( $page ) {
			$webpage = array(
				'@type'      => $page['type'],
				'@id'        => $page['url'] . '#webpage',
				'url'        => $page['url'],
				'name'       => $page['name'],
				'isPartOf'   => array( '@id' => $home . '#website' ),
				'inLanguage' => self::language(),
			);
			if ( '' !== $page['description'] ) {
				$webpage['description'] = $page['description'];
			}
			if ( $page['url'] === $home ) {
				$webpage['about'] = array( '@id' => $publisher['@id'] );
			}
			if ( ! empty( $page['post'] ) ) {
				$post                     = $page['post'];
				$webpage['datePublished'] = get_post_time( 'c', true, $post );
				$webpage['dateModified']  = get_post_modified_time( 'c', true, $post );
				$image                    = get_the_post_thumbnail_url( $post, 'full' );
				if ( $image ) {
					$webpage['primaryImageOfPage'] = array(
						'@type' => 'ImageObject',
						'url'   => $image,
					);
				}
			}
			// The page's own schema: a page type (FAQPage...) or a main subject (Product...).
			$extra = array();
			if ( ! empty( $page['author'] ) ) {
				$person = self::author_node( $page['author']->ID );
				if ( $person ) {
					$webpage['mainEntity'] = array( '@id' => $person['@id'] );
					$extra[]               = $person;
				}
			}
			$own = null;
			if ( ! empty( $page['post'] ) ) {
				$own = Seoward_Schema_Types::for_post( $page['post'], $page, $home, $publisher, $page['schema_override'] ?? null );
			} elseif ( ! empty( $page['term'] ) ) {
				$own = Seoward_Schema_Types::for_term( $page['term'], $page['schema_override'] ?? null, $page, $publisher );
			}
			if ( $own ) {
				if ( $own['page_type'] ) {
					$webpage['@type'] = $own['page_type'];
				}
				$webpage = array_merge( $webpage, $own['page_props'] );
				$extra   = array_merge( $extra, $own['nodes'] );
			}
			// Schema templates first, then the page's own custom JSON-LD, which has the last word.
			$custom = array_merge( Seoward_Schema_Templates::nodes( $page, $publisher ), $own ? $own['custom'] : array() );

			if ( count( $page['crumbs'] ) > 1 ) {
				$items = array();
				foreach ( array_values( $page['crumbs'] ) as $i => $crumb ) {
					$items[] = array(
						'@type'    => 'ListItem',
						'position' => $i + 1,
						'name'     => $crumb[0],
						'item'     => $crumb[1],
					);
				}
				$webpage['breadcrumb'] = array( '@id' => $page['url'] . '#breadcrumb' );
				$nodes[]               = $webpage;
				$nodes                 = array_merge( $nodes, $extra );
				$nodes[]               = array(
					'@type'           => 'BreadcrumbList',
					'@id'             => $page['url'] . '#breadcrumb',
					'itemListElement' => $items,
				);
			} else {
				$nodes[] = $webpage;
				$nodes   = array_merge( $nodes, $extra );
			}
		}

		$graph = array(
			'@context' => 'https://schema.org',
			'@graph'   => self::with_custom( $nodes, $page ? $custom : array() ),
		);

		/**
		 * Filter the schema graph before it is printed. Add nodes to
		 * `$graph['@graph']`; link them to `{home}#website`, the publisher
		 * (`{home}#organization` or `#person`) or `{url}#webpage` by `@id`.
		 *
		 * @param array      $graph Graph.
		 * @param array|null $page  WebPage facts (null on 404s).
		 */
		return apply_filters( 'seoward_schema_graph', $graph, $page );
	}

	/**
	 * Add custom nodes (schema templates, a page's custom JSON-LD): one whose
	 * @id is already in the graph is merged into that node, its properties
	 * winning; the others are added. A node with no type only ever merges.
	 *
	 * @param array[] $nodes  The graph's nodes.
	 * @param array[] $custom Custom nodes.
	 * @return array[]
	 */
	public static function with_custom( array $nodes, array $custom ) {
		foreach ( $custom as $node ) {
			$id = isset( $node['@id'] ) && is_string( $node['@id'] ) ? $node['@id'] : '';
			$at = null;
			if ( '' !== $id ) {
				foreach ( $nodes as $i => $have ) {
					if ( ( $have['@id'] ?? '' ) === $id ) {
						$at = $i;
						break;
					}
				}
			}
			if ( null !== $at ) {
				$nodes[ $at ] = array_merge( $nodes[ $at ], $node );
			} elseif ( ! empty( $node['@type'] ) ) {
				$nodes[] = $node;
			}
		}
		return $nodes;
	}

	/**
	 * A MerchantReturnPolicy from the returns settings.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	private static function return_policy( array $s ) {
		$policy  = array(
			'@type'                => 'MerchantReturnPolicy',
			'returnPolicyCategory' => 'https://schema.org/' . self::RETURNS[ $s['returns'] ],
		);
		$country = '' !== $s['returns_country'] ? $s['returns_country'] : strtoupper( (string) $s['country'] );
		if ( preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$policy['applicableCountry'] = $country;
		}
		if ( 'none' !== $s['returns'] ) {
			if ( 'window' === $s['returns'] && '' !== $s['returns_days'] ) {
				$policy['merchantReturnDays'] = (int) $s['returns_days'];
			}
			if ( '' !== $s['returns_fees'] ) {
				$policy['returnFees'] = 'https://schema.org/' . ( 'free' === $s['returns_fees'] ? 'FreeReturn' : 'ReturnFeesCustomerResponsibility' );
			}
			if ( '' !== $s['returns_method'] ) {
				$policy['returnMethod'] = 'https://schema.org/' . ( 'mail' === $s['returns_method'] ? 'ReturnByMail' : 'ReturnInStore' );
			}
		}
		if ( '' !== $s['returns_url'] ) {
			$policy['merchantReturnLink'] = self::link( $s['returns_url'] );
		}
		return $policy;
	}

	/**
	 * The publisher node from Settings > Schema.
	 *
	 * @param string $home Home URL with trailing slash.
	 * @return array
	 */
	private static function publisher( $home ) {
		$s      = self::settings();
		$person = 'Person' === $s['type'];
		$local  = 'LocalBusiness' === $s['type'];

		$node = array(
			'@type' => $person ? 'Person' : ( $local ? $s['business_type'] : $s['org_type'] ),
			'@id'   => $home . ( $person ? '#person' : '#organization' ),
			'name'  => '' !== $s['name'] ? $s['name'] : self::plain( get_bloginfo( 'name' ) ),
			'url'   => $home,
		);

		$logo = self::logo();
		if ( $logo ) {
			$node[ $person ? 'image' : 'logo' ] = array(
				'@type' => 'ImageObject',
				'@id'   => $home . '#logo',
				'url'   => $logo['url'],
			);
			if ( $logo['width'] ) {
				$node[ $person ? 'image' : 'logo' ]['width']  = $logo['width'];
				$node[ $person ? 'image' : 'logo' ]['height'] = $logo['height'];
			}
			if ( $local ) {
				$node['image'] = array( '@id' => $home . '#logo' ); // Google wants an image on LocalBusiness.
			}
		}
		foreach ( array(
			'description' => 'description',
			'email'       => 'email',
			'phone'       => 'telephone',
		) as $key => $property ) {
			if ( '' !== $s[ $key ] ) {
				$node[ $property ] = $s[ $key ];
			}
		}

		$address = array_filter(
			array(
				'streetAddress'   => $s['street'],
				'addressLocality' => $s['locality'],
				'addressRegion'   => $s['region'],
				'postalCode'      => $s['postcode'],
				'addressCountry'  => $s['country'],
			),
			'strlen'
		);
		if ( $address ) {
			$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
		}

		if ( $local ) {
			if ( '' !== $s['hours'] ) {
				$node['openingHours'] = explode( "\n", $s['hours'] );
			}
			if ( '' !== $s['price'] ) {
				$node['priceRange'] = $s['price'];
			}
		}
		if ( ! $person && '' !== $s['area'] ) {
			$node['areaServed'] = array_values( array_filter( array_map( 'trim', explode( ',', $s['area'] ) ) ) );
		}
		if ( '' !== $s['same_as'] ) {
			$node['sameAs'] = explode( "\n", $s['same_as'] );
		}
		if ( ! $person && '' !== $s['returns'] ) {
			$node['hasMerchantReturnPolicy'] = self::return_policy( $s );
		}

		if ( ! $person && '' !== $s['legal_name'] ) {
			$node['legalName'] = $s['legal_name'];
		}
		if ( '' !== $s['alternate_names'] ) {
			$names                 = explode( "\n", $s['alternate_names'] );
			$node['alternateName'] = 1 === count( $names ) ? $names[0] : $names;
		}
		if ( ! $person && '' !== $s['parent_name'] ) {
			$node['parentOrganization'] = array_filter(
				array(
					'@type' => 'Organization',
					'name'  => $s['parent_name'],
					'url'   => $s['parent_url'],
				)
			);
		}
		if ( '' !== $s['contacts'] ) {
			$points = array();
			foreach ( explode( "\n", $s['contacts'] ) as $line ) {
				$c        = self::contact( $line );
				$points[] = array_filter(
					array(
						'@type'       => 'ContactPoint',
						'contactType' => $c['type'],
						'telephone'   => $c['phone'],
						'email'       => $c['email'],
						'url'         => self::link( $c['url'] ),
					)
				);
			}
			$node['contactPoint'] = $points;
		}
		if ( ! $person && '' !== $s['locations'] ) {
			$places = array();
			foreach ( explode( "\n", $s['locations'] ) as $line ) {
				$l        = self::location( $line );
				$places[] = array_filter(
					array(
						'@type'     => 'Place',
						'name'      => $l['name'],
						'address'   => $l['address'],
						'telephone' => $l['phone'],
					)
				);
			}
			$node['location'] = $places;
		}
		if ( '' !== $s['knows_about'] ) {
			$node['knowsAbout'] = self::split_list( $s['knows_about'] );
		}

		return $node;
	}

	/** Smallest logo Google accepts. */
	const MIN_LOGO = 112;

	/**
	 * The logo: the one chosen on the Schema screen, else the theme's custom
	 * logo, else the site icon. Library images under 112px a side (a 32px
	 * favicon, say) are skipped, as Google ignores them. Null when none fits.
	 *
	 * @return array|null url, width, height (0 when unknown), source.
	 */
	public static function logo() {
		$s          = self::settings();
		$candidates = array();
		if ( '' !== $s['logo'] ) {
			$candidates['schema'] = $s['logo'];
		}
		if ( get_theme_mod( 'custom_logo' ) ) {
			$candidates['theme_logo'] = (int) get_theme_mod( 'custom_logo' );
		}
		if ( get_option( 'site_icon' ) ) {
			$candidates['site_icon'] = (int) get_option( 'site_icon' );
		}
		foreach ( $candidates as $source => $candidate ) {
			$image = Seoward_Social::image_info( $candidate );
			if ( ! $image ) {
				continue;
			}
			if ( $image['width'] && ( $image['width'] < self::MIN_LOGO || $image['height'] < self::MIN_LOGO ) ) {
				continue;
			}
			// AVIF and WebP logos print as their JPEG/PNG copy where there is one (made when settings are saved).
			$raster = Seoward_Images::raster( $image );
			return ( $raster ? $raster : $image ) + array(
				'source' => $source,
				'raster' => (bool) $raster,
			);
		}
		return null;
	}

	/** The logo's media library ID, if the logo comes from the library. */
	public static function logo_attachment() {
		$s = self::settings();
		if ( '' !== $s['logo'] ) {
			return Seoward_Images::attachment_id( $s['logo'] );
		}
		foreach ( array( (int) get_theme_mod( 'custom_logo' ), (int) get_option( 'site_icon' ) ) as $id ) {
			$image = $id ? Seoward_Social::image_info( $id ) : null;
			if ( $image && ( ! $image['width'] || ( $image['width'] >= self::MIN_LOGO && $image['height'] >= self::MIN_LOGO ) ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * What the publisher node really uses, with the fallbacks filled in.
	 *
	 * @return array
	 */
	public static function effective() {
		$s    = self::settings();
		$logo = self::logo();
		return array(
			'name'        => '' !== $s['name'] ? $s['name'] : self::plain( get_bloginfo( 'name' ) ),
			'name_source' => '' !== $s['name'] ? 'schema' : 'site_title',
			'logo'        => $logo ? $logo['url'] : '',
			'logo_size'   => $logo && $logo['width'] ? $logo['width'] . 'x' . $logo['height'] : '',
			'logo_source' => $logo ? $logo['source'] : 'none',
			'logo_note'   => $logo ? ( $logo['raster'] ? '' : 'The logo is AVIF or WebP and this server could not make a PNG copy of it, so the AVIF/WebP file is printed. Upload the logo as a PNG.' ) : 'No logo of at least 112x112 px: set one on the Schema screen (logo), as the theme logo or as a larger site icon.',
			'language'    => self::language(),
		);
	}

	/* ---------------------------------------------------------------------
	 * Page facts
	 * ------------------------------------------------------------------ */

	/**
	 * @param array $resolved Seoward_Resolver::current().
	 * @return array|null
	 */
	private static function current_page( array $resolved ) {
		if ( is_404() ) {
			return null;
		}
		$object = get_queried_object();

		if ( $object instanceof WP_Post && ! is_home() ) {
			return self::post_page( $object, $resolved );
		}
		if ( $object instanceof WP_Term ) {
			return self::term_page( $object, $resolved );
		}
		if ( $object instanceof WP_User && is_author() ) {
			return self::author_page( $object, $resolved );
		}

		$home = trailingslashit( home_url() );
		$url  = '' !== $resolved['canonical'] ? $resolved['canonical'] : $home;
		if ( '' === $resolved['canonical'] && is_date() ) {
			// Date archives are noindex by default, so they have no canonical; still not the home page.
			$url = is_day() ? get_day_link( get_query_var( 'year' ), get_query_var( 'monthnum' ), get_query_var( 'day' ) ) : ( is_month() ? get_month_link( get_query_var( 'year' ), get_query_var( 'monthnum' ) ) : get_year_link( get_query_var( 'year' ) ) );
		}
		$page = array(
			'type'        => is_search() ? 'SearchResultsPage' : ( is_front_page() ? 'WebPage' : 'CollectionPage' ),
			'url'         => is_search() ? get_search_link() : $url,
			'name'        => $resolved['title'],
			'description' => $resolved['description'],
			'post'        => null,
			'crumbs'      => array( array( self::home_name(), $home ) ),
		);

		if ( ! is_front_page() ) {
			if ( is_search() ) {
				/* translators: %s: what the visitor searched for. */
				$label = sprintf( __( 'Search results for "%s"', 'seoward' ), get_search_query( false ) );
			} elseif ( is_home() && $object instanceof WP_Post ) {
				$label = get_the_title( $object );
			} else {
				// "Shop", not "Archives: Shop" ("Month: May 2026" becomes "May 2026").
				$bare = '__return_empty_string';
				add_filter( 'get_the_archive_title_prefix', $bare, 99 );
				$label = get_the_archive_title();
				remove_filter( 'get_the_archive_title_prefix', $bare, 99 );
			}
			$page['crumbs'][] = array( self::plain( $label ), $page['url'] );
		}
		return $page;
	}

	/**
	 * An author archive: a ProfilePage about the author as a Person.
	 *
	 * @param WP_User $user     Author.
	 * @param array   $resolved Resolver result for the page.
	 * @return array
	 */
	private static function author_page( WP_User $user, array $resolved ) {
		$home = trailingslashit( home_url() );
		$url  = '' !== $resolved['canonical'] ? $resolved['canonical'] : (string) get_author_posts_url( $user->ID );
		return array(
			'type'        => 'ProfilePage',
			'url'         => $url,
			'name'        => $resolved['title'],
			'description' => $resolved['description'],
			'post'        => null,
			'author'      => $user,
			'crumbs'      => array( array( self::home_name(), $home ), array( self::plain( $user->display_name ), $url ) ),
		);
	}

	/** User meta for the author's job title and profiles elsewhere (one URL per line). */
	const AUTHOR_JOB     = '_seoward_job_title';
	const AUTHOR_SAME_AS = '_seoward_same_as';

	/**
	 * An author as a Person node, the same on their profile page and on their articles.
	 *
	 * @param int $user_id Author.
	 * @return array|null
	 */
	public static function author_node( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return null;
		}
		$url  = (string) get_author_posts_url( $user->ID );
		$node = array(
			'@type' => 'Person',
			'@id'   => $url . '#person',
			'name'  => self::plain( $user->display_name ),
			'url'   => $url,
		);
		$bio = self::plain( (string) get_user_meta( $user->ID, 'description', true ) );
		if ( '' !== $bio ) {
			$node['description'] = $bio;
		}
		$job = trim( (string) get_user_meta( $user->ID, self::AUTHOR_JOB, true ) );
		if ( '' !== $job ) {
			$node['jobTitle'] = $job;
		}
		$same = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) get_user_meta( $user->ID, self::AUTHOR_SAME_AS, true ) ) ) );
		if ( '' !== (string) $user->user_url ) {
			array_unshift( $same, (string) $user->user_url );
		}
		if ( $same ) {
			$node['sameAs'] = array_values( array_unique( $same ) );
		}
		if ( get_option( 'show_avatars' ) ) {
			$avatar = get_avatar_url( $user->ID, array( 'size' => 256 ) );
			if ( $avatar ) {
				$node['image'] = $avatar;
			}
		}
		return $node;
	}

	/**
	 * A category, tag or other term archive.
	 *
	 * @param WP_Term $term     Term.
	 * @param array   $resolved Resolver result for it.
	 * @return array
	 */
	private static function term_page( WP_Term $term, array $resolved ) {
		$home = trailingslashit( home_url() );
		$url  = '' !== $resolved['canonical'] ? $resolved['canonical'] : (string) get_term_link( $term );
		$page = array(
			'type'        => 'CollectionPage',
			'url'         => $url,
			'name'        => $resolved['title'],
			'description' => $resolved['description'],
			'post'        => null,
			'term'        => $term,
			'crumbs'      => array( array( self::home_name(), $home ) ),
		);
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor ) {
			$parent           = get_term( $ancestor, $term->taxonomy );
			$page['crumbs'][] = array( self::crumb( 'term', $parent->term_id, $parent->name ), get_term_link( $parent ) );
		}
		$page['crumbs'][] = array( self::crumb( 'term', $term->term_id, $term->name ), $url );
		return $page;
	}

	/**
	 * The graph a term archive would print (abilities preview).
	 *
	 * @param WP_Term     $term     Term.
	 * @param array       $resolved Seoward_Resolver::for_term() result.
	 * @param string|null $schema   Unsaved schema (JSON), or null for the stored one.
	 * @return array|null
	 */
	public static function for_term( WP_Term $term, array $resolved, $schema = null ) {
		if ( ! self::settings()['enabled'] ) {
			return null;
		}
		$page                    = self::term_page( $term, $resolved );
		$page['schema_override'] = $schema;
		return self::graph( $page );
	}

	/**
	 * An item's name in a breadcrumb trail: its breadcrumb title when it has one.
	 *
	 * @param string $kind post or term.
	 * @param int    $id   Object ID.
	 * @param string $name Its title or name.
	 * @return string
	 */
	private static function crumb( $kind, $id, $name ) {
		$key = Seoward_Meta::PREFIX . 'breadcrumb_title';
		$own = trim( (string) ( 'term' === $kind ? get_term_meta( $id, $key, true ) : get_post_meta( $id, $key, true ) ) );
		return self::plain( '' !== $own ? $own : $name );
	}

	/**
	 * @param WP_Post $post     Post.
	 * @param array   $resolved Resolver result for it.
	 * @return array
	 */
	private static function post_page( WP_Post $post, array $resolved ) {
		$home     = trailingslashit( home_url() );
		$url      = '' !== $resolved['canonical'] ? $resolved['canonical'] : (string) get_permalink( $post );
		$is_front = 'home' === $resolved['key'];
		$crumbs   = array( array( self::home_name(), $home ) );

		if ( ! $is_front ) {
			if ( is_post_type_hierarchical( $post->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
					$crumbs[] = array( self::crumb( 'post', $ancestor, get_the_title( $ancestor ) ), get_permalink( $ancestor ) );
				}
			} elseif ( 'post' === $post->post_type ) {
				$blog = (int) get_option( 'page_for_posts' );
				if ( $blog && 'page' === get_option( 'show_on_front' ) ) {
					$crumbs[] = array( self::crumb( 'post', $blog, get_the_title( $blog ) ), get_permalink( $blog ) );
				}
				$main = Seoward_Meta::primary_term( $post, 'category' );
				$cats = $main ? array( $main ) : get_the_category( $post->ID );
				if ( $cats ) {
					$crumbs[] = array( self::crumb( 'term', $cats[0]->term_id, $cats[0]->name ), get_category_link( $cats[0] ) );
				}
			} else {
				$archive = get_post_type_archive_link( $post->post_type );
				$object  = get_post_type_object( $post->post_type );
				if ( $archive && $object ) {
					$crumbs[] = array( self::plain( $object->labels->name ), $archive );
				}
			}
			$crumbs[] = array( self::crumb( 'post', $post->ID, get_the_title( $post ) ), $url );
		}

		return array(
			'type'        => 'WebPage',
			'url'         => $url,
			'name'        => $resolved['title'],
			'description' => $resolved['description'],
			'post'        => $post,
			'crumbs'      => $crumbs,
		);
	}

	private static function home_name() {
		return __( 'Home', 'seoward' );
	}

	/**
	 * @param string $text Text that may hold entities or tags.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}
}
