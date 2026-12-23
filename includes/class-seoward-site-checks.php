<?php
/**
 * Site checks: a plain list of things worth fixing, each with where to fix
 * it. No score and no traffic light (PLAN excludes them): a check either
 * finds something or it does not.
 *
 * Everything here reads what SEOWard already knows (the items index, the
 * settings, the media library), so the list costs a few queries on demand
 * and nothing on the front end. The one exception is the duplicate schema
 * scan, which fetches a few of the site's own pages the way a visitor sees
 * them; it only runs when someone presses its button.
 *
 * Shown on SEOWard > Site checks and returned by the seoward/site-checks
 * ability.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Site_Checks {

	/** Last duplicate schema scan: { at, pages: [ { url, ours, others: [ { types, source } ], error } ] }. */
	const SCAN = 'seoward_schema_scan';

	/** Schema types that should appear once per page. */
	const SINGLE_TYPES = array( 'Organization', 'LocalBusiness', 'Person', 'WebSite', 'WebPage', 'BreadcrumbList' );

	/**
	 * Every check.
	 *
	 * @return array List of { id, status (issue|notice|ok), title, detail, count, fix_url, fix_label }.
	 */
	public static function run() {
		$out = array();
		$add = static function ( $id, $status, $title, $detail = '', $count = 0, $fix_url = '', $fix_label = '' ) use ( &$out ) {
			$out[] = compact( 'id', 'status', 'title', 'detail', 'count', 'fix_url', 'fix_label' );
		};
		$page = static function ( $slug, array $args = array() ) {
			return add_query_arg( $args, admin_url( 'admin.php?page=' . $slug ) );
		};

		// The whole site.
		$public = '0' !== (string) get_option( 'blog_public' );
		if ( ! $public ) {
			if ( ! class_exists( 'Seoward_Launch_Check' ) ) {
				require_once SEOWARD_DIR . 'admin/class-seoward-launch-check.php'; // Loaded for wp-admin only; the checks also run for abilities and WP-CLI.
			}
			$staging = Seoward_Launch_Check::staging_host();
			$add( 'discouraged', $staging ? 'notice' : 'issue', __( 'Search engines are asked to stay away', 'seoward' ), __( '"Discourage search engines" is on (Settings, Reading). Right for staging; turn it off at launch or the site stays out of search.', 'seoward' ), 0, admin_url( 'options-reading.php' ), __( 'Reading settings', 'seoward' ) );
		}
		$other = Seoward_Compat::other_seo_plugin();
		if ( $other ) {
			/* translators: %s: plugin name. */
			$add( 'standby', 'issue', sprintf( __( '%s is active, so SEOWard prints nothing', 'seoward' ), $other ), __( 'Import its data, then deactivate it to switch over.', 'seoward' ), 0, $page( 'seoward-import' ), __( 'Import', 'seoward' ) );
		}
		if ( ! Seoward_Head::theme_prints_title() ) {
			$add( 'title_tag', 'issue', __( 'The theme writes its own title tag', 'seoward' ), __( 'SEOWard\'s titles only reach themes that declare "title-tag" support. Ask the theme author, or use a theme that does.', 'seoward' ) );
		}
		if ( Seoward_Crawl::physical_robots() ) {
			$add( 'robots_file', 'issue', __( 'A real robots.txt file hides SEOWard\'s rules', 'seoward' ), __( 'The web server sends the file in the site root, so the sitemap line, AI crawler rules and your own rules never appear. Remove the file to use them.', 'seoward' ), 0, $page( 'seoward-settings' ), __( 'Settings', 'seoward' ) );
		}

		// Pages.
		$summary = Seoward_Items::summary( 'post' );
		foreach ( Seoward_Items::ISSUES as $flag ) {
			$count = (int) ( $summary[ $flag ] ?? 0 );
			if ( ! $count ) {
				continue;
			}
			switch ( $flag ) {
				case 'missing_description':
					/* translators: %s: number of pages. */
					$label = _n( '%s page has no description', '%s pages have no description', $count, 'seoward' );
					break;
				case 'duplicate_title':
					/* translators: %s: number of pages. */
					$label = _n( '%s page shares its title with another page', '%s pages share a title with another page', $count, 'seoward' );
					break;
				case 'duplicate_description':
					/* translators: %s: number of pages. */
					$label = _n( '%s page shares its description with another page', '%s pages share a description with another page', $count, 'seoward' );
					break;
				case 'long_title':
					/* translators: %s: number of titles. */
					$label = _n( '%s title is longer than about 60 characters', '%s titles are longer than about 60 characters', $count, 'seoward' );
					break;
				case 'long_description':
					/* translators: %s: number of descriptions. */
					$label = _n( '%s description is longer than about 160 characters', '%s descriptions are longer than about 160 characters', $count, 'seoward' );
					break;
				default:
					/* translators: %s: number of pages. */
					$label = _n( '%s page still holds placeholder text (lorem ipsum)', '%s pages still hold placeholder text (lorem ipsum)', $count, 'seoward' );
			}
			$serious = in_array( $flag, array( 'missing_description', 'duplicate_title', 'placeholder_text' ), true );
			$add( $flag, $serious ? 'issue' : 'notice', sprintf( $label, number_format_i18n( $count ) ), '', $count, $page( 'seoward-bulk', array( 'filter' => $flag ) ), __( 'Bulk editor', 'seoward' ) );
		}

		$menu = self::noindex_in_menus();
		if ( $menu ) {
			/* translators: %s: page titles. */
			$add( 'noindex_in_menu', 'issue', sprintf( _n( '%s page in a menu is kept out of search', '%s pages in menus are kept out of search', count( $menu ), 'seoward' ), number_format_i18n( count( $menu ) ) ), implode( ', ', array_slice( $menu, 0, 8 ) ) . '. ' . __( 'Pages people are sent to from the menu are usually ones search engines should list too. Check they are meant to be noindex.', 'seoward' ), count( $menu ), $page( 'seoward-bulk', array( 'filter' => 'noindex' ) ), __( 'Bulk editor', 'seoward' ) );
		}

		$offsite = self::offsite_canonicals();
		if ( $offsite ) {
			/* translators: %s: page titles. */
			$add( 'offsite_canonical', 'issue', sprintf( _n( '%s page names another site as its original', '%s pages name another site as their original', count( $offsite ), 'seoward' ), number_format_i18n( count( $offsite ) ) ), implode( ', ', array_slice( $offsite, 0, 8 ) ) . '. ' . __( 'A canonical URL on another domain tells search engines to list that site instead. Right for copied articles, wrong after a domain move.', 'seoward' ), count( $offsite ) );
		}

		// Images and sharing.
		$alt = Seoward_Alt::counts();
		if ( $alt['missing'] ) {
			/* translators: %s: number of images. */
			$add( 'alt_missing', 'notice', sprintf( _n( '%s image has no alt text', '%s images have no alt text', $alt['missing'], 'seoward' ), number_format_i18n( $alt['missing'] ) ), __( 'Screen readers and image search rely on it. Decorative images can be marked as such instead.', 'seoward' ), $alt['missing'], $page( 'seoward-alt' ), __( 'Image alt', 'seoward' ) );
		}
		foreach ( Seoward_Social::warnings() as $i => $warning ) {
			$add( 'social_' . $i, 'notice', __( 'Sharing picture', 'seoward' ), $warning, 0, $page( 'seoward-settings' ), __( 'Settings', 'seoward' ) );
		}

		// Who runs the site.
		$schema = Seoward_Schema::settings();
		if ( $schema['enabled'] ) {
			$effective = Seoward_Schema::effective();
			if ( 'none' === $effective['logo_source'] && 'Person' !== $schema['type'] ) {
				$add( 'schema_logo', 'notice', __( 'No logo in the schema', 'seoward' ), $effective['logo_note'], 0, $page( 'seoward-schema' ), __( 'Schema', 'seoward' ) );
			}
			if ( 'LocalBusiness' === $schema['type'] && ( '' === $schema['street'] || '' === $schema['locality'] ) ) {
				$add( 'schema_address', 'issue', __( 'The local business has no full address', 'seoward' ), __( 'Search engines need the street and town to place a local business.', 'seoward' ), 0, $page( 'seoward-schema' ), __( 'Schema', 'seoward' ) );
			}
		}

		// Duplicate schema, from the last scan.
		$scan = get_option( self::SCAN );
		if ( is_array( $scan ) && ! empty( $scan['pages'] ) ) {
			$dupes = array();
			foreach ( $scan['pages'] as $result ) {
				foreach ( (array) ( $result['others'] ?? array() ) as $other_block ) {
					$dupes[] = $result['url'] . ': ' . implode( ', ', $other_block['types'] );
				}
			}
			if ( $dupes ) {
				/* translators: %s: how long ago. */
				$add( 'schema_duplicate', 'issue', __( 'Another plugin or the theme prints schema too', 'seoward' ), sprintf( __( 'Found %s ago, outside SEOWard\'s graph:', 'seoward' ), human_time_diff( (int) $scan['at'] ) ) . ' ' . implode( '; ', array_slice( $dupes, 0, 6 ) ) . '. ' . __( 'Two descriptions of the same business or page confuse search engines. Turn off the other one, or add its details to SEOWard\'s schema instead.', 'seoward' ), count( $dupes ) );
			}
		}

		// The last "Check every page" run: what pages really sent.
		$inspected = get_option( Seoward_Inspect::SCAN );
		if ( is_array( $inspected ) && ! empty( $inspected['finished'] ) ) {
			foreach ( (array) $inspected['counts'] as $finding => $n ) {
				list( $status, $label ) = Seoward_Inspect::label( (string) $finding );
				/* translators: 1: kind of problem, 2: number of pages. */
				$add( 'inspect_' . $finding, $status, sprintf( __( '%1$s: %2$d', 'seoward' ), $label, (int) $n ), __( 'Found by "Check every page". Inspect one of them below to see the detail.', 'seoward' ), (int) $n, $page( 'seoward-checks', array( 'finding' => (string) $finding ) ) . '#seoward-inspect-all', __( 'Show the pages', 'seoward' ) );
			}
		}

		return $out;
	}

	/** Titles of noindexed pages that a menu links to. */
	private static function noindex_in_menus() {
		$index = Seoward_Items::index();
		$found = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
				if ( 'post_type' !== $item->type ) {
					continue;
				}
				$entry = $index['items'][ 'p' . (int) $item->object_id ] ?? null;
				if ( $entry && ! empty( $entry['n'] ) && ! empty( $entry['live'] ) ) {
					$found[ (int) $item->object_id ] = get_the_title( (int) $item->object_id );
				}
			}
		}
		return array_values( $found );
	}

	/** Titles of pages whose own canonical points at another host. */
	private static function offsite_canonicals() {
		global $wpdb;
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 500", Seoward_Meta::PREFIX . 'canonical' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- on demand, SEOWard's own meta.
		$out  = array();
		foreach ( $rows as $row ) {
			$target = strtolower( (string) wp_parse_url( $row->meta_value, PHP_URL_HOST ) );
			if ( '' !== $target && preg_replace( '/^www\./', '', $target ) !== preg_replace( '/^www\./', '', $host ) && 'publish' === get_post_status( (int) $row->post_id ) ) {
				$out[] = get_the_title( (int) $row->post_id );
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Duplicate schema scan
	 * ------------------------------------------------------------------ */

	/** Pages the scan fetches: the home page, the newest page and the newest post. */
	public static function scan_urls() {
		$urls = array( home_url( '/' ) );
		$front = (int) get_option( 'page_on_front' );
		foreach ( array( 'page', 'post' ) as $type ) {
			// Two, so the front page (already listed) can be dropped here instead of in the query.
			$ids = array_values(
				array_diff(
					get_posts(
						array(
							'post_type'      => $type,
							'post_status'    => 'publish',
							'posts_per_page' => 2,
							'fields'         => 'ids',
						)
					),
					array( $front )
				)
			);
			if ( $ids ) {
				$urls[] = (string) get_permalink( $ids[0] );
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Fetch the pages as a logged-out visitor and list every JSON-LD block
	 * that is not SEOWard's graph, with the once-per-page types it holds.
	 *
	 * @return array The stored scan.
	 */
	public static function scan() {
		$pages = array();
		$ours  = home_url( '/' ) . '#website';
		foreach ( self::scan_urls() as $url ) {
			$response = wp_remote_get(
				add_query_arg( 'seoward-scan', (string) time(), $url ),
				array(
					'timeout'    => 15,
					'sslverify'  => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's rule for requests to the site itself.
					'user-agent' => 'SEOWard schema check',
				)
			);
			$result = array(
				'url'    => $url,
				'ours'   => false,
				'others' => array(),
				'error'  => '',
			);
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				$result['error'] = is_wp_error( $response ) ? sanitize_text_field( $response->get_error_message() ) : 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
				$pages[]         = $result;
				continue;
			}
			preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', (string) wp_remote_retrieve_body( $response ), $blocks );
			foreach ( $blocks[1] as $json ) {
				$data = json_decode( trim( $json ), true );
				if ( ! is_array( $data ) ) {
					continue;
				}
				if ( false !== strpos( $json, '"' . $ours . '"' ) || false !== strpos( $json, '"' . str_replace( '/', '\/', $ours ) . '"' ) ) {
					$result['ours'] = true;
					continue;
				}
				$types = array_values( array_intersect( self::SINGLE_TYPES, self::types( $data ) ) );
				if ( $types ) {
					$result['others'][] = array( 'types' => array_values( array_unique( $types ) ) );
				}
			}
			$pages[] = $result;
		}
		$scan = array(
			'at'    => time(),
			'pages' => $pages,
		);
		update_option( self::SCAN, $scan, false );
		return $scan;
	}

	/**
	 * The @types of a JSON-LD block's own nodes: the block itself, the items
	 * of a list or @graph. Nested values (a product's seller, an article's
	 * publisher) are references, not second copies, so they are left out.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return string[]
	 */
	public static function types( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}
		$nodes = isset( $data['@graph'] ) && is_array( $data['@graph'] ) ? $data['@graph'] : ( array_keys( $data ) === range( 0, count( $data ) - 1 ) ? $data : array( $data ) );
		$out   = array();
		foreach ( $nodes as $node ) {
			if ( is_array( $node ) && isset( $node['@type'] ) ) {
				foreach ( (array) $node['@type'] as $type ) {
					// A LocalBusiness subtype counts as a second business.
					$out[] = in_array( (string) $type, Seoward_Schema::BUSINESS_TYPES, true ) ? 'LocalBusiness' : (string) $type;
				}
			}
		}
		return $out;
	}
}
