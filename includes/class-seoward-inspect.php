<?php
/**
 * Inspect a page: fetch it as a visitor without an account would, read what
 * search engines receive (with WordPress's own HTML API), and compare it with
 * what SEOWard means to print. Nothing is stored and nothing on the page
 * changes. Only this site's own addresses are fetched.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Inspect {

	/** Redirects followed (each one checked to stay on this site). */
	const HOPS = 5;

	/** Largest page read. */
	const MAX_BYTES = 3145728;

	/** The last "check every page" run; not autoloaded. */
	const SCAN = 'seoward_inspect_scan';

	/** Pages with findings kept from a site run. */
	const SCAN_PAGES = 1000;

	/** Seconds one step of a site run may spend fetching. */
	const STEP_SECONDS = 8;

	/**
	 * What a target names: an item (post:ID, term:ID) or an address on this site.
	 *
	 * @param array $input { post_id?, term_id?, taxonomy?, url? }.
	 * @return array|WP_Error { url, target (Seoward_Items::target() or null) }.
	 */
	public static function locate( array $input ) {
		if ( ! empty( $input['post_id'] ) || ! empty( $input['term_id'] ) ) {
			$target = Seoward_Items::target( $input );
			if ( is_wp_error( $target ) ) {
				return $target;
			}
			$url = 'term' === $target[0] ? get_term_link( $target[1] ) : get_permalink( $target[1] );
			if ( ! is_string( $url ) || '' === $url ) {
				return new WP_Error( 'seoward_no_url', __( 'That item has no address on the site.', 'seoward' ) );
			}
			if ( 'post' === $target[0] && 'publish' !== $target[1]->post_status && 'inherit' !== $target[1]->post_status ) {
				return new WP_Error( 'seoward_not_live', __( 'Only published pages can be inspected: visitors cannot see this one yet.', 'seoward' ) );
			}
			return array(
				'url'    => $url,
				'target' => $target,
			);
		}
		$url = trim( (string) ( $input['url'] ?? '' ) );
		if ( '' === $url ) {
			return new WP_Error( 'seoward_no_target', __( 'Give an address on this site, or a post or term ID.', 'seoward' ) );
		}
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			$url = home_url( $url );
		}
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( '' === $url || ! self::own( $url ) ) {
			return new WP_Error( 'seoward_not_own', __( 'Only addresses on this site can be inspected.', 'seoward' ) );
		}
		$url    = self::on_home( $url );
		$target = Seoward_Items::target( array( 'url' => $url ) );
		$target = is_wp_error( $target ) ? null : $target;
		if ( $target && 'post' === $target[0] && ! in_array( $target[1]->post_status, array( 'publish', 'inherit' ), true ) ) {
			return new WP_Error( 'seoward_not_live', __( 'Only published pages can be inspected: visitors cannot see this one yet.', 'seoward' ) );
		}
		if ( $target && ! current_user_can( 'manage_options' ) ) {
			// Someone allowed in only for this item fetches its own address, nothing else.
			$url = 'term' === $target[0] ? get_term_link( $target[1] ) : get_permalink( $target[1] );
		}
		return array(
			'url'    => is_string( $url ) ? $url : '',
			'target' => $target,
		);
	}

	/**
	 * An address on this site rebuilt on the home URL's own scheme, host and
	 * port, keeping only its path and query, so nothing else on the server
	 * (another port, a user name) can be reached.
	 *
	 * @param string $url Address that own() accepted.
	 * @return string
	 */
	public static function on_home( $url ) {
		$parts = wp_parse_url( (string) $url );
		$home  = wp_parse_url( home_url() );
		$out   = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' );
		$out  .= '/' . ltrim( (string) ( $parts['path'] ?? '/' ), '/' );
		return isset( $parts['query'] ) && '' !== $parts['query'] ? $out . '?' . $parts['query'] : $out;
	}

	/** Whether an address is on this site (www. or not). */
	public static function own( $url ) {
		$host = Seoward_Inspect_Rules::host( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		return '' !== $host && Seoward_Inspect_Rules::host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $host;
	}

	/**
	 * Fetch one of this site's pages as a visitor without an account. Redirects
	 * are followed by hand so each hop can be shown and checked to stay here.
	 *
	 * @param string $url   Address on this site.
	 * @param bool   $fresh Ask past the page cache (a query argument and no-cache).
	 * @return array { ok, error, status, chain, final_url, headers, body, ms }.
	 */
	public static function fetch( $url, $fresh = false ) {
		$out   = array(
			'ok'        => false,
			'error'     => '',
			'status'    => 0,
			'chain'     => array(),
			'final_url' => $url,
			'headers'   => array(),
			'body'      => '',
			'ms'        => 0,
		);
		$start = microtime( true );
		$next  = $url;
		for ( $hop = 0; $hop <= self::HOPS; $hop++ ) {
			if ( microtime( true ) - $start > 25 ) {
				$out['error'] = __( 'The page took too long to answer.', 'seoward' );
				return $out;
			}
			if ( ! self::own( $next ) ) {
				$out['error'] = sprintf( /* translators: %s: address. */ __( 'The page redirects off this site, to %s.', 'seoward' ), $next );
				return $out;
			}
			$next = self::on_home( $next );
			$response = wp_remote_get(
				$fresh ? add_query_arg( 'seoward-inspect', (string) time(), $next ) : $next,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'limit_response_size' => self::MAX_BYTES,
					'user-agent'          => 'SEOWard page inspector',
					'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's rule for requests to the site itself.
					'headers'             => $fresh ? array( 'Cache-Control' => 'no-cache' ) : array(),
				)
			);
			if ( is_wp_error( $response ) ) {
				$out['error'] = sprintf( /* translators: %s: error message. */ __( 'This server could not fetch its own page (%s). Tools > Site Health shows the same problem as a failed loopback request.', 'seoward' ), $response->get_error_message() );
				return $out;
			}
			$code           = (int) wp_remote_retrieve_response_code( $response );
			$out['chain'][] = array( $next, $code );
			$location       = wp_remote_retrieve_header( $response, 'location' );
			$location       = is_array( $location ) ? (string) reset( $location ) : (string) $location;
			if ( $code >= 300 && $code < 400 && '' !== $location ) {
				// A root-relative address is relative to the server, not to a WordPress installed in a folder.
				$next = 0 === strpos( $location, '/' ) && 0 !== strpos( $location, '//' ) ? (string) preg_replace( '#^(https?://[^/]+).*$#i', '$1', $next ) . $location : $location;
				continue;
			}
			if ( 401 === $code ) {
				$out['error'] = __( 'The site asks for a password, as many staging sites do, so the page could not be read.', 'seoward' );
			}
			$out['ok']        = '' === $out['error'];
			$out['status']    = $code;
			$out['final_url'] = $next;
			$out['body']      = (string) wp_remote_retrieve_body( $response );
			$out['ms']        = (int) round( ( microtime( true ) - $start ) * 1000 );
			foreach ( array( 'x-robots-tag', 'link', 'content-type', 'cache-control', 'age', 'x-cache' ) as $name ) {
				$value = wp_remote_retrieve_header( $response, $name );
				if ( '' !== $value && array() !== $value ) {
					$out['headers'][ $name ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
				}
			}
			return $out;
		}
		$out['error'] = __( 'The page redirects too many times.', 'seoward' );
		return $out;
	}

	/**
	 * Read what search engines take from a page.
	 *
	 * @param string $html    Page HTML.
	 * @param array  $headers Response headers (lowercase names).
	 * @return array Facts for Seoward_Inspect_Rules::judge().
	 */
	public static function extract( $html, array $headers = array() ) {
		$facts = array(
			'titles'       => array(),
			'descriptions' => array(),
			'canonicals'   => array(),
			'robots'       => array(),
			'lang'         => '',
			'h1'           => array(),
			'h2'           => 0,
			'images'       => array(
				'count'  => 0,
				'no_alt' => 0,
			),
			'jsonld'       => array(),
			'og'           => array(),
			'hreflang'     => array(),
			'insecure'     => array(),
			'http_links'   => 0,
			'links'        => array(
				'internal' => 0,
				'external' => 0,
			),
		);
		$home  = Seoward_Inspect_Rules::host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$ours  = home_url( '/' ) . '#website';
		$https = 0 === strpos( home_url(), 'https:' );

		if ( ! empty( $headers['x-robots-tag'] ) ) {
			$facts['robots'][] = (string) $headers['x-robots-tag'];
		}
		if ( ! empty( $headers['link'] ) && preg_match_all( '/<([^>]+)>\s*;[^,]*rel="?canonical"?/i', (string) $headers['link'], $m ) ) {
			foreach ( $m[1] as $link ) {
				$facts['canonicals'][] = $link;
			}
		}

		$p       = new WP_HTML_Tag_Processor( (string) $html );
		$h1      = null;
		$in_body = false;
		$svg     = 0;
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#text' === $type ) {
				if ( null !== $h1 ) {
					$h1 .= $p->get_modifiable_text();
				}
				continue;
			}
			if ( '#tag' !== $type ) {
				continue;
			}
			$tag = $p->get_tag();
			if ( $p->is_tag_closer() ) {
				if ( 'H1' === $tag && null !== $h1 ) {
					$facts['h1'][] = trim( (string) preg_replace( '/\s+/u', ' ', $h1 ) );
					$h1            = null;
				} elseif ( 'SVG' === $tag ) {
					$svg = max( 0, $svg - 1 );
				}
				continue;
			}
			switch ( $tag ) {
				case 'HTML':
					$lang          = $p->get_attribute( 'lang' );
					$facts['lang'] = is_string( $lang ) ? $lang : '';
					break;
				case 'BODY':
					$in_body = true;
					break;
				case 'SVG':
					++$svg;
					break;
				case 'TITLE':
					// Titles inside SVG drawings name the drawing, not the page.
					if ( ! $in_body && ! $svg ) {
						$facts['titles'][] = $p->get_modifiable_text();
					}
					break;
				case 'META':
					$name     = strtolower( (string) $p->get_attribute( 'name' ) );
					$property = strtolower( (string) $p->get_attribute( 'property' ) );
					$content  = $p->get_attribute( 'content' );
					$content  = is_string( $content ) ? $content : '';
					if ( 'description' === $name ) {
						$facts['descriptions'][] = $content;
					} elseif ( in_array( $name, array( 'robots', 'googlebot' ), true ) ) {
						$facts['robots'][] = $content;
					} elseif ( 0 === strpos( $property, 'og:' ) ) {
						$facts['og'][ substr( $property, 3 ) ] = $content;
					}
					break;
				case 'LINK':
					$rel  = strtolower( (string) $p->get_attribute( 'rel' ) );
					$href = $p->get_attribute( 'href' );
					$href = is_string( $href ) ? $href : '';
					if ( 'canonical' === $rel ) {
						$facts['canonicals'][] = $href;
					} elseif ( 'alternate' === $rel && is_string( $p->get_attribute( 'hreflang' ) ) ) {
						$facts['hreflang'][] = $p->get_attribute( 'hreflang' ) . ' ' . $href;
					} elseif ( $https && 'stylesheet' === $rel && 0 === stripos( $href, 'http:' ) ) {
						$facts['insecure'][] = $href;
					}
					break;
				case 'SCRIPT':
					$script_type = strtolower( (string) $p->get_attribute( 'type' ) );
					if ( 'application/ld+json' === $script_type ) {
						$json = trim( $p->get_modifiable_text() );
						$data = json_decode( $json, true );
						if ( ! is_array( $data ) ) {
							$facts['jsonld'][] = array(
								'ok'    => false,
								'ours'  => false,
								'types' => array(),
							);
						} else {
							$facts['jsonld'][] = array(
								'ok'    => true,
								'ours'  => false !== strpos( $json, '"' . $ours . '"' ) || false !== strpos( $json, '"' . str_replace( '/', '\/', $ours ) . '"' ),
								'types' => Seoward_Site_Checks::types( $data ),
							);
						}
					}
					self::insecure( $p, 'src', $https, $facts );
					break;
				case 'IMG':
					++$facts['images']['count'];
					if ( null === $p->get_attribute( 'alt' ) ) {
						++$facts['images']['no_alt'];
					}
					self::insecure( $p, 'src', $https, $facts );
					break;
				case 'IFRAME':
				case 'SOURCE':
				case 'VIDEO':
				case 'AUDIO':
					self::insecure( $p, 'src', $https, $facts );
					break;
				case 'H1':
					$h1 = '';
					break;
				case 'H2':
					++$facts['h2'];
					break;
				case 'A':
					$href = $p->get_attribute( 'href' );
					if ( ! is_string( $href ) || '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript):/i', $href ) ) {
						break;
					}
					$host = Seoward_Inspect_Rules::host( (string) wp_parse_url( $href, PHP_URL_HOST ) );
					if ( '' === $host || $host === $home ) {
						++$facts['links']['internal'];
						if ( $https && 0 === stripos( $href, 'http:' ) ) {
							++$facts['http_links'];
						}
					} else {
						++$facts['links']['external'];
					}
					break;
			}
		}
		$facts['insecure'] = array_values( array_unique( $facts['insecure'] ) );
		return $facts;
	}

	/**
	 * @param WP_HTML_Tag_Processor $p     Processor on a tag.
	 * @param string                $attr  Attribute holding an address.
	 * @param bool                  $https Whether the site is served over HTTPS.
	 * @param array                 $facts Facts (changed).
	 */
	private static function insecure( WP_HTML_Tag_Processor $p, $attr, $https, array &$facts ) {
		$src = $p->get_attribute( $attr );
		if ( $https && is_string( $src ) && 0 === stripos( $src, 'http:' ) ) {
			$facts['insecure'][] = $src;
		}
	}

	/**
	 * Inspect one page.
	 *
	 * @param array $input { post_id?, term_id?, url?, fresh? }.
	 * @return array|WP_Error { url, final_url, status, chain, ms, fresh, facts, expected, findings }.
	 */
	public static function page( array $input ) {
		$where = self::locate( $input );
		if ( is_wp_error( $where ) ) {
			return $where;
		}
		$fresh = ! empty( $input['fresh'] );
		// One inspection at a time per person: each one holds a PHP worker while it waits for another.
		$lock = 'seoward_inspecting_' . get_current_user_id();
		if ( get_transient( $lock ) ) {
			return new WP_Error( 'seoward_busy', __( 'Another inspection is still running. Try again in a moment.', 'seoward' ) );
		}
		set_transient( $lock, 1, MINUTE_IN_SECONDS );
		$fetched = self::fetch( $where['url'], $fresh );
		delete_transient( $lock );
		if ( '' !== $fetched['error'] ) {
			return new WP_Error( 'seoward_fetch', $fetched['error'] );
		}
		$facts = self::extract( $fetched['body'], $fetched['headers'] ) + array(
			'status'    => $fetched['status'],
			'chain'     => $fetched['chain'],
			'final_url' => $fetched['final_url'],
			'https'     => 0 === strpos( $fetched['final_url'], 'https:' ),
		);

		$expected = array();
		$item     = null;
		if ( $where['target'] ) {
			$printed  = Seoward_Items::printed( Seoward_Items::resolve( $where['target'] ), $where['target'] );
			$expected = array(
				'title'       => $printed['title'],
				'description' => $printed['description'],
				'noindex'     => $printed['noindex'],
				'canonical'   => $printed['canonical'],
			);
			$item     = Seoward_Items::label( $where['target'] );
			if ( 'post' === $where['target'][0] ) {
				$id = (int) $where['target'][1]->ID;
				if ( (int) get_option( 'page_for_posts' ) === $id ) {
					unset( $expected['canonical'] ); // The posts page prints a listing's canonical.
				}
				foreach ( get_post_types( array( 'has_archive' => true ) ) as $type ) {
					if ( (int) apply_filters( 'seoward_archive_page', 0, $type ) === $id ) {
						$expected = array(); // A page standing for an archive (the WooCommerce Shop) prints the archive's template.
						break;
					}
				}
			}
		}
		$schema   = Seoward_Schema::settings();
		$findings = Seoward_Inspect_Rules::judge(
			$facts,
			$expected,
			array(
				'standby'     => Seoward_Compat::standby(),
				'discouraged' => '0' === (string) get_option( 'blog_public' ),
				'schema'      => ! empty( $schema['enabled'] ),
				'social'      => ! empty( Seoward_Social::settings()['enabled'] ),
				'lang'        => Seoward_Schema::language(),
				'home_host'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			)
		);
		return array(
			'url'      => $where['url'],
			'item'     => $item,
			'status'   => $fetched['status'],
			'chain'    => $fetched['chain'],
			'ms'       => $fetched['ms'],
			'fresh'    => $fresh,
			'cache'    => array_intersect_key( $fetched['headers'], array_flip( array( 'cache-control', 'age', 'x-cache' ) ) ),
			'facts'    => $facts,
			'expected' => $expected,
			'findings' => $findings,
			'issues'   => count( wp_list_filter( $findings, array( 'status' => 'issue' ) ) ),
		);
	}

	/**
	 * Whether the current user may inspect what the input names: an item they may
	 * change SEO for, or (for any address) a site manager.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	public static function can( array $input ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$where = self::locate( $input );
		return ! is_wp_error( $where ) && $where['target'] && Seoward_Items::can_edit( $where['target'] );
	}

	/* ---------------------------------------------------------------------
	 * Check every page
	 * ------------------------------------------------------------------ */

	/**
	 * The pages a site run visits: the home page, then every live page and
	 * term search engines may list, in a stable order.
	 *
	 * @return string[] 'h', 'p{ID}', 't{ID}'.
	 */
	public static function queue() {
		$keys = array();
		foreach ( Seoward_Items::index()['items'] as $key => $entry ) {
			if ( ! empty( $entry['live'] ) && empty( $entry['n'] ) && 'attachment' !== ( $entry['type'] ?? '' ) ) {
				$keys[] = (string) $key;
			}
		}
		sort( $keys );
		$front = (int) get_option( 'page_on_front' );
		$keys  = array_values( array_diff( $keys, array( 'p' . $front ) ) );
		array_unshift( $keys, 'h' );
		return $keys;
	}

	/**
	 * Inspect the next pages of a site run, as many as fit in a few seconds.
	 *
	 * @param int  $offset  Where to go on.
	 * @param bool $restart Start again from the first page.
	 * @return array { done, next, total, checked, counts }.
	 */
	public static function step( $offset, $restart = false ) {
		$queue = self::queue();
		$scan  = get_option( self::SCAN );
		if ( $restart || ! is_array( $scan ) || 0 === (int) $offset ) {
			$scan = array(
				'started'  => time(),
				'finished' => 0,
				'by'       => get_current_user_id(),
				'total'    => count( $queue ),
				'checked'  => 0,
				'failed'   => 0,
				'counts'   => array(),
				'pages'    => array(),
			);
			$offset = 0;
		}
		$start = microtime( true );
		$i     = (int) $offset;
		while ( $i < count( $queue ) && ( $i === (int) $offset || microtime( true ) - $start < self::STEP_SECONDS ) ) {
			$key   = $queue[ $i ];
			$input = 'h' === $key ? array( 'url' => home_url( '/' ) ) : array( ( 't' === $key[0] ? 'term_id' : 'post_id' ) => (int) substr( $key, 1 ) );
			$res   = self::page( $input );
			++$i;
			++$scan['checked'];
			if ( is_wp_error( $res ) ) {
				++$scan['failed'];
				continue;
			}
			$ids = array();
			foreach ( $res['findings'] as $finding ) {
				if ( in_array( $finding['id'], array( 'discouraged', 'standby' ), true ) ) {
					continue; // Site-wide facts, already in the site checks.
				}
				$ids[] = $finding['id'];
				$scan['counts'][ $finding['id'] ] = ( $scan['counts'][ $finding['id'] ] ?? 0 ) + 1;
			}
			if ( $ids && count( $scan['pages'] ) < self::SCAN_PAGES ) {
				$scan['pages'][ $key ] = array( $res['url'], array_values( array_unique( $ids ) ) );
			}
		}
		$done = $i >= count( $queue );
		if ( $done ) {
			$scan['finished'] = time();
		}
		$scan['total'] = count( $queue );
		update_option( self::SCAN, $scan, false );
		return array(
			'done'    => $done,
			'next'    => $i,
			'total'   => count( $queue ),
			'checked' => $scan['checked'],
			'counts'  => $scan['counts'],
		);
	}

	/**
	 * What a finding means across the site, for the totals of a site run.
	 *
	 * @param string $id Finding id.
	 * @return array{0:string,1:string} status, label.
	 */
	public static function label( $id ) {
		$labels = array(
			'status'              => array( 'issue', __( 'Pages that do not answer 200 (OK)', 'seoward' ) ),
			'redirects'           => array( 'notice', __( 'Pages reached through a redirect', 'seoward' ) ),
			'title_count'         => array( 'issue', __( 'Pages with no title tag, or more than one', 'seoward' ) ),
			'title_differs'       => array( 'issue', __( 'Pages whose title is not SEOWard\'s', 'seoward' ) ),
			'description_count'   => array( 'issue', __( 'Pages with more than one meta description', 'seoward' ) ),
			'description_missing' => array( 'issue', __( 'Pages where SEOWard\'s description did not arrive', 'seoward' ) ),
			'description_differs' => array( 'issue', __( 'Pages whose description is not SEOWard\'s', 'seoward' ) ),
			'canonical_count'     => array( 'issue', __( 'Pages with more than one canonical address', 'seoward' ) ),
			'canonical_offsite'   => array( 'issue', __( 'Pages whose canonical address is on another site', 'seoward' ) ),
			'canonical_differs'   => array( 'issue', __( 'Pages whose canonical address is not SEOWard\'s', 'seoward' ) ),
			'noindex_unexpected'  => array( 'issue', __( 'Pages kept out of search by something other than SEOWard', 'seoward' ) ),
			'h1_missing'          => array( 'notice', __( 'Pages without a main heading (H1)', 'seoward' ) ),
			'images_no_alt'       => array( 'notice', __( 'Pages with images that have no alt text', 'seoward' ) ),
			'schema_parse'        => array( 'issue', __( 'Pages with structured data that does not parse', 'seoward' ) ),
			'schema_duplicate'    => array( 'issue', __( 'Pages with structured data printed twice', 'seoward' ) ),
			'schema_missing'      => array( 'notice', __( 'Pages without SEOWard\'s structured data', 'seoward' ) ),
			'og_incomplete'       => array( 'notice', __( 'Pages with incomplete sharing tags', 'seoward' ) ),
			'mixed_content'       => array( 'issue', __( 'Pages loading files over http://', 'seoward' ) ),
			'http_links'          => array( 'notice', __( 'Pages with http:// links to this site', 'seoward' ) ),
			'lang_missing'        => array( 'notice', __( 'Pages that do not say their language', 'seoward' ) ),
			'lang_differs'        => array( 'notice', __( 'Pages in another language than the site\'s', 'seoward' ) ),
		);
		return $labels[ $id ] ?? array( 'notice', $id );
	}
}
