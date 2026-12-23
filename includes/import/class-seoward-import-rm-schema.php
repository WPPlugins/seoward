<?php
/**
 * Rank Math's schema builder (free and PRO) to Seoward's per-page schema.
 * Pure PHP with no WordPress calls, so tests/import-test.php covers it.
 *
 * Rank Math keeps one post meta row per schema, `rank_math_schema_{Type}`:
 * the JSON-LD node as a PHP array plus a `metadata` key (type custom or
 * template, isPrimary, title, displayConditions on templates). Hand-written
 * blocks hold literal values; built-in ones hold variables (%seo_title%).
 *
 * convert() turns one page's blocks into Seoward's shape and accounts for
 * every block, so a report can say what happened to each:
 *
 *   type    the block became the page's Seoward type; what it says is kept
 *           as custom JSON-LD with Seoward's own @id ({url}#main), which
 *           Seoward merges into the node it builds (custom has the last word);
 *   merged  the block describes a node Seoward prints itself (the WebPage,
 *           the publisher, the WebSite): only what Seoward does not print is
 *           kept, under Seoward's @id, and merged into that node;
 *   custom  kept as its own node in the page's custom JSON-LD;
 *   dropped a duplicate of something Seoward prints (BreadcrumbList, a copy
 *           of the site-wide node with nothing extra) or not a node at all.
 *
 * Variables become schema tokens ({seo_title}, {featured_image}...), so the
 * values stay live. References to Rank Math's node ids are re-pointed to
 * Seoward's. Addresses that are not the page's own are reported, and only
 * rewritten when asked (fix_urls).
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Import_Rm_Schema {

	/** Rank Math variables (lower case, no argument) => schema tokens. */
	const VARS = array(
		'seo_title'              => '{seo_title}',
		'seo_description'        => '{seo_description}',
		'title'                  => '{title}',
		'excerpt'                => '{excerpt}',
		'excerpt_only'           => '{excerpt}',
		'post_thumbnail'         => '{featured_image}',
		'url'                    => '{url}',
		'name'                   => '{author}',
		'post_author'            => '{author}',
		'user_description'       => '{author_bio}',
		'categories'             => '{categories}',
		'tags'                   => '{tags}',
		'category'               => '{category}',
		'primary_category'       => '{category}',
		'primary_taxonomy_terms' => '{primary_term}',
		'keywords'               => '{keyword}',
		'focuskw'                => '{keyword}',
		'sitename'               => '{site}',
		'sitedesc'               => '{tagline}',
		'sep'                    => '{sep}',
		'currentyear'            => '{year}',
		'date'                   => '{date}',
		'modified'               => '{modified}',
		'pt_single'              => '{post_type}',
		'pt_plural'              => '{post_type}',
		'org_name'               => '{org_name}',
		'org_url'                => '{org_url}',
		'org_logo'               => '{org_logo}',
	);

	/** schema.org types that are a kind of WebPage: such a block describes the page itself. */
	const PAGE_TYPES = array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'FAQPage', 'ItemPage', 'ProfilePage', 'QAPage', 'CheckoutPage', 'SearchResultsPage', 'MedicalWebPage', 'RealEstateListing', 'ImageGallery', 'VideoGallery' );

	/**
	 * One page's blocks to Seoward's per-page schema.
	 *
	 * @param array $blocks List of unserialised `rank_math_schema_*` values.
	 * @param array $ctx    url (the page's permalink), home (with trailing slash), publisher_id, breadcrumbs (Seoward prints
	 *                      a BreadcrumbList here), types (Seoward type => page|entity), publisher_props and website_props
	 *                      (properties Seoward prints on those nodes), fix_urls, template (the blocks are a schema
	 *                      template's, not one page's: no address to check).
	 * @return array{type:string,nodes:array,blocks:array,drift:array,unknown:string[]}
	 */
	public static function convert( array $blocks, array $ctx ) {
		$ctx += array(
			'url'             => '',
			'home'            => '',
			'publisher_id'    => '',
			'breadcrumbs'     => true,
			'types'           => array(),
			'publisher_props' => array(),
			'website_props'   => array(),
			'fix_urls'        => false,
			'template'        => false,
		);
		$out  = array(
			'type'    => '',
			'nodes'   => array(),
			'blocks'  => array(),
			'drift'   => array(),
			'unknown' => array(),
		);
		$home = self::norm( $ctx['home'] );
		$page = self::norm( $ctx['url'] );

		// Old @id (normalised) => Seoward's, for references between nodes.
		$ids = array(
			$home . '#organization' => $ctx['publisher_id'],
			$home . '#person'       => $ctx['publisher_id'],
			$home . '#website'      => $ctx['home'] . '#website',
			$page . '#webpage'      => '{url}#webpage',
			$page . '#breadcrumb'   => '{url}#breadcrumb',
		);

		// Which block becomes the page's main subject: the primary one when Seoward has its type, else the first that does.
		$main = null;
		foreach ( $blocks as $i => $block ) {
			$type = is_array( $block ) ? self::type( $block ) : '';
			if ( 'entity' !== ( $ctx['types'][ $type ] ?? '' ) ) {
				continue;
			}
			if ( null === $main ) {
				$main = $i;
			}
			if ( ! empty( $block['metadata']['isPrimary'] ) ) {
				$main = $i;
				break;
			}
		}

		$webpage = false; // One block at most is merged into the WebPage.
		$kept    = array();
		foreach ( $blocks as $i => $block ) {
			$meta = is_array( $block ) && isset( $block['metadata'] ) && is_array( $block['metadata'] ) ? $block['metadata'] : array();
			$row  = array(
				'type'    => is_array( $block ) ? self::type( $block ) : '',
				'source'  => 'template' === ( $meta['type'] ?? '' ) ? 'template' : 'custom',
				'primary' => ! empty( $meta['isPrimary'] ),
				'action'  => 'custom',
				'reason'  => '',
			);
			if ( '' === $row['type'] ) {
				$row['action']   = 'dropped';
				$row['reason']   = 'no_type';
				$out['blocks'][] = $row;
				continue;
			}
			unset( $block['metadata'], $block['@context'] );
			$block = self::prune( self::vars( $block, $out['unknown'] ) );
			$old   = isset( $block['@id'] ) && is_string( $block['@id'] ) ? self::norm( $block['@id'] ) : '';

			if ( 'BreadcrumbList' === $row['type'] && $ctx['breadcrumbs'] ) {
				$row['action']   = 'dropped';
				$row['reason']   = 'breadcrumb';
				$out['blocks'][] = $row;
				continue;
			}

			// A copy of a site-wide node: keep only what Seoward does not print there.
			$site = '' !== $old && 0 === strpos( $old, $home . '#' ) ? substr( $old, strlen( $home ) + 1 ) : '';
			if ( in_array( $site, array( 'organization', 'person', 'website', 'logo' ), true ) ) {
				$printed = 'website' === $site ? $ctx['website_props'] : $ctx['publisher_props'];
				$rest    = 'logo' === $site ? array() : array_diff_key( $block, array_flip( $printed ), array_flip( array( '@id', '@type', 'url' ) ) );
				if ( $rest ) {
					$row['action'] = 'merged';
					$row['reason'] = 'website' === $site ? 'website' : 'publisher';
					$row['props']  = array_keys( $rest );
					$kept[]        = array( '@id' => 'website' === $site ? $ctx['home'] . '#website' : $ctx['publisher_id'] ) + $rest;
				} else {
					$row['action'] = 'dropped';
					$row['reason'] = 'site_node';
				}
				$out['blocks'][] = $row;
				continue;
			}

			// An address that is not this page's: the schema was cloned with its page.
			$drift = empty( $ctx['template'] ) ? self::drift( $block, $page ) : '';
			if ( $drift ) {
				$row['drift']   = $drift;
				$out['drift'][] = array(
					'type'  => $row['type'],
					'found' => $drift,
					'fixed' => (bool) $ctx['fix_urls'],
				);
				if ( $ctx['fix_urls'] ) {
					if ( isset( $block['url'] ) ) {
						$block['url'] = '{url}';
					}
					if ( isset( $block['@id'] ) && is_string( $block['@id'] ) ) {
						$hash         = strpos( $block['@id'], '#' );
						$block['@id'] = '{url}' . ( false === $hash ? '' : substr( $block['@id'], $hash ) );
					}
				}
			}

			$is_page = in_array( $row['type'], self::PAGE_TYPES, true ) || 'page' === ( $ctx['types'][ $row['type'] ] ?? '' );
			if ( $i === $main ) {
				$out['type']   = $row['type'];
				$row['action'] = 'type';
				$new           = '{url}#main';
				unset( $block['mainEntityOfPage'] );
			} elseif ( $is_page && ! $webpage ) {
				$webpage       = true;
				$row['action'] = 'merged';
				$row['reason'] = 'webpage';
				$new           = '{url}#webpage';
				// Seoward's own: the page's real address, and its place in the site.
				unset( $block['url'], $block['mainEntityOfPage'], $block['breadcrumb'] );
				if ( '' === $out['type'] && 'page' === ( $ctx['types'][ $row['type'] ] ?? '' ) ) {
					$out['type'] = $row['type'];
				}
			} else {
				$new = '';
			}
			if ( '' !== $new ) {
				if ( '' !== $old ) {
					$ids[ $old ] = $new;
				}
				if ( $row['primary'] ) {
					$ids[ $page . '#richsnippet' ] = $new;
				}
				$block = array(
					'@type' => $block['@type'],
					'@id'   => $new,
				) + $block;
			}
			$kept[]          = $block;
			$out['blocks'][] = $row;
		}

		// The page type wins over an entity for `type` only when there is no entity.
		if ( null !== $main ) {
			$out['type'] = self::type( $blocks[ $main ] );
		}

		foreach ( $kept as $node ) {
			$node = self::repoint( $node, $ids );
			// The WebPage already sits in the WebSite; a node that is nothing but an @id says nothing.
			if ( '{url}#webpage' === ( $node['@id'] ?? '' ) && isset( $node['isPartOf'] ) && array( '@id' => $ctx['home'] . '#website' ) === $node['isPartOf'] ) {
				unset( $node['isPartOf'] );
			}
			$out['nodes'][] = $node;
		}
		$out['unknown'] = array_values( array_unique( $out['unknown'] ) );
		return $out;
	}

	/**
	 * A node's type (the first when it has several).
	 *
	 * @param array $node Node.
	 * @return string
	 */
	public static function type( array $node ) {
		$type = $node['@type'] ?? '';
		if ( is_array( $type ) ) {
			$type = reset( $type );
		}
		return is_string( $type ) ? trim( $type ) : '';
	}

	/**
	 * An address for comparing: no scheme, no www, lower-case host, no slash before the fragment or at the end.
	 *
	 * @param string $url Address or @id.
	 * @return string
	 */
	public static function norm( $url ) {
		$url  = preg_replace( '#^https?://(www\.)?#i', '', trim( (string) $url ) );
		$hash = strpos( $url, '#' );
		$frag = false === $hash ? '' : strtolower( substr( $url, $hash ) );
		$path = rtrim( false === $hash ? $url : substr( $url, 0, $hash ), '/' );
		$cut  = strpos( $path, '/' );
		$path = false === $cut ? strtolower( $path ) : strtolower( substr( $path, 0, $cut ) ) . substr( $path, $cut );
		return $path . $frag;
	}

	/** The path of a normalised address (so a staging copy of a live page still matches). */
	private static function path( $norm ) {
		$hash = strpos( $norm, '#' );
		$norm = false === $hash ? $norm : substr( $norm, 0, $hash );
		$cut  = strpos( $norm, '/' );
		return false === $cut ? '' : rtrim( (string) strtok( substr( $norm, $cut ), '?' ), '/' );
	}

	/**
	 * The block's `url` (or the page part of its @id) when it is not this page.
	 *
	 * @param array  $block Block.
	 * @param string $page  The page's normalised permalink.
	 * @return string The address found, or ''.
	 */
	private static function drift( array $block, $page ) {
		foreach ( array( 'url', '@id' ) as $key ) {
			$value = $block[ $key ] ?? '';
			if ( ! is_string( $value ) || ! preg_match( '#^https?://#i', $value ) || false !== strpos( $value, '{' ) ) {
				continue;
			}
			if ( self::path( self::norm( $value ) ) !== self::path( $page ) ) {
				return $value;
			}
			return ''; // The url is right: the @id may point anywhere.
		}
		return '';
	}

	/**
	 * Rank Math variables in every string of a node.
	 *
	 * @param mixed    $value   Node or value.
	 * @param string[] $unknown Variables with no token, added to.
	 * @return mixed
	 */
	private static function vars( $value, array &$unknown ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::vars( $item, $unknown );
			}
			return $value;
		}
		if ( ! is_string( $value ) || false === strpos( $value, '%' ) ) {
			return $value;
		}
		return preg_replace_callback(
			'/%([A-Za-z_][A-Za-z0-9_]*)(?:\(([^()%]*)\))?%/',
			static function ( $m ) use ( &$unknown ) {
				$name = strtolower( $m[1] );
				$arg  = $m[2] ?? '';
				if ( '' !== $arg ) {
					if ( 'date' === $name || 'modified' === $name ) {
						return '{' . $name . '_iso}'; // Schema dates are ISO 8601 whatever the format asked for.
					}
					if ( 'customfield' === $name && preg_match( '/^[A-Za-z0-9][A-Za-z0-9_\-]*$/', $arg ) ) {
						return '{field:' . $arg . '}';
					}
				} elseif ( isset( self::VARS[ $name ] ) ) {
					return self::VARS[ $name ];
				}
				// "%C3%A9" in an encoded address is no variable: only words count.
				if ( $m[1] !== $name || strlen( $name ) < 3 || ( '' === $arg && ! preg_match( '/[g-z_]/', $name ) ) ) {
					return $m[0];
				}
				$unknown[] = $m[0];
				return '';
			},
			$value
		);
	}

	/**
	 * Drop empty strings, nulls and empty lists (Rank Math stores every field of a built-in type).
	 *
	 * @param array $node Node.
	 * @return array
	 */
	private static function prune( array $node ) {
		$list = array_keys( $node ) === range( 0, count( $node ) - 1 );
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$value        = self::prune( $value );
				$node[ $key ] = $value;
				// An object left with nothing but its type says nothing.
				if ( ! $value || array( '@type' ) === array_keys( $value ) ) {
					unset( $node[ $key ] );
				}
			} elseif ( null === $value || ( is_string( $value ) && '' === trim( $value ) ) ) {
				unset( $node[ $key ] );
			}
		}
		return $list ? array_values( $node ) : $node;
	}

	/**
	 * Point `{ "@id": ... }` references at Seoward's ids.
	 *
	 * @param array $node Node or value.
	 * @param array $ids  Normalised old id => new id.
	 * @param bool  $top  Whether this is the node itself (its own @id stays).
	 * @return array
	 */
	private static function repoint( array $node, array $ids, $top = true ) {
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$node[ $key ] = self::repoint( $value, $ids, false );
			} elseif ( '@id' === $key && ! $top && is_string( $value ) && 1 === count( $node ) ) {
				$norm = self::norm( $value );
				if ( isset( $ids[ $norm ] ) && '' !== $ids[ $norm ] ) {
					$node[ $key ] = $ids[ $norm ];
				}
			}
		}
		return $node;
	}

	/**
	 * A Rank Math schema template's display conditions as Seoward's.
	 *
	 * @param array $conditions `metadata.displayConditions`.
	 * @return array{rules:array,publisher:bool,unknown:string[]} rules: list of { not, on, value }.
	 */
	public static function conditions( array $conditions ) {
		$out = array(
			'rules'     => array(),
			'publisher' => false,
			'unknown'   => array(),
		);
		foreach ( $conditions as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$how   = (string) ( $c['condition'] ?? 'include' );
			$group = (string) ( $c['category'] ?? '' );
			$type  = (string) ( $c['type'] ?? '' );
			$value = trim( (string) ( $c['value'] ?? '' ) );
			$not   = 'exclude' === $how;
			if ( 'publisher' === $group ) {
				$out['publisher'] = true; // "Insert into the publisher": the node joins the site-wide one.
				$out['rules'][]   = array(
					'not'   => false,
					'on'    => 'site',
					'value' => '',
				);
			} elseif ( 'general' === $group ) {
				$out['rules'][] = array(
					'not'   => $not,
					'on'    => 'site',
					'value' => '',
				);
			} elseif ( 'singular' === $group && '' !== $type && 'all' !== $type ) {
				$out['rules'][] = array(
					'not'   => $not,
					'on'    => '' !== $value && ctype_digit( $value ) ? 'post' : 'post_type',
					'value' => '' !== $value && ctype_digit( $value ) ? $value : $type,
				);
			} elseif ( 'singular' === $group ) {
				$out['rules'][] = array(
					'not'   => $not,
					'on'    => 'singular',
					'value' => '',
				);
			} elseif ( 'archive' === $group && '' !== $type && 'all' !== $type ) {
				$out['rules'][] = array(
					'not'   => $not,
					'on'    => '' !== $value && ctype_digit( $value ) ? 'term' : 'taxonomy',
					'value' => '' !== $value && ctype_digit( $value ) ? $type . ':' . $value : $type,
				);
			} elseif ( 'archive' === $group ) {
				$out['rules'][] = array(
					'not'   => $not,
					'on'    => 'archive',
					'value' => '',
				);
			} else {
				$out['unknown'][] = $how . ':' . $group . ':' . $type;
			}
		}
		return $out;
	}
}
