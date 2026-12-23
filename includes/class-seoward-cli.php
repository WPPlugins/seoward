<?php
/**
 * WP-CLI: `wp seoward import`, `export`, `cards`, `redirects` and `blueprint`.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_CLI {

	/**
	 * Import titles, descriptions and other SEO data from another SEO plugin.
	 *
	 * Reads only: nothing in the other plugin is changed. Values already set
	 * in Seoward are kept unless --overwrite is given.
	 *
	 * ## OPTIONS
	 *
	 * <source>
	 * : yoast, rankmath, aioseo, seopress, tsf (The SEO Framework) or slimseo.
	 *
	 * [--dry-run]
	 * : Count what would change without saving anything.
	 *
	 * [--overwrite]
	 * : Replace values already set in Seoward.
	 *
	 * [--schema]
	 * : Rank Math: list what happens to every schema block, page by page, and compare the types Rank Math
	 * prints on each page now (fetched logged out, so Rank Math must be active) with what SEOWard would print.
	 * Use --no-schema to leave Rank Math's schema builder out of the import.
	 *
	 * [--fix-urls]
	 * : Rank Math schema: where a block's address is another page's (a page cloned with its schema), use this
	 * page's address. Without it such blocks are imported as they are and listed.
	 *
	 * [--format=<format>]
	 * : "json" prints the whole report as JSON (for scripts) instead of text.
	 *
	 * [--site=<ids>]
	 * : Also save these site settings (comma-separated ids from --site=list, or "all").
	 *
	 * [--skip-items]
	 * : Leave posts and terms alone (with --site).
	 *
	 * ## EXAMPLES
	 *
	 *     wp seoward import yoast --dry-run
	 *     wp seoward import rankmath
	 *     wp seoward import rankmath --schema --dry-run
	 *     wp seoward import rankmath --dry-run --format=json
	 *     wp seoward import yoast --site=list --skip-items
	 *     wp seoward import yoast --site=all --skip-items
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public static function import( $args, $assoc_args ) {
		$source = $args[0] ?? '';
		if ( ! isset( Seoward_Import::sources()[ $source ] ) ) {
			WP_CLI::error( 'Source must be one of: ' . implode( ', ', array_keys( Seoward_Import::sources() ) ) . '.' );
		}
		$dry       = ! empty( $assoc_args['dry-run'] );
		$overwrite = ! empty( $assoc_args['overwrite'] );
		$json      = 'json' === ( $assoc_args['format'] ?? '' );
		$schema    = ! isset( $assoc_args['schema'] ) || false !== $assoc_args['schema']; // --no-schema arrives as false.
		$detail    = $schema && isset( $assoc_args['schema'] ) && 'rankmath' === $source;
		$opts      = array(
			'dry_run'       => $dry,
			'overwrite'     => $overwrite,
			'schema'        => $schema,
			'fix_urls'      => ! empty( $assoc_args['fix-urls'] ),
			'schema_detail' => $detail,
		);
		$site      = isset( $assoc_args['site'] ) ? (string) $assoc_args['site'] : '';

		if ( '' !== $site ) {
			$rows = Seoward_Import::site( $source );
			if ( 'list' === $site || $dry ) {
				WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'label', 'current', 'proposed', 'note' ) );
			} else {
				$ids  = 'all' === $site ? wp_list_pluck( $rows, 'id' ) : array_map( 'trim', explode( ',', $site ) );
				$done = Seoward_Import::apply_site( $source, $ids );
				WP_CLI::log( sprintf( 'Site settings saved: %d (%s).', count( $done['applied'] ), implode( ', ', $done['applied'] ) ) );
			}
		}
		if ( ! empty( $assoc_args['skip-items'] ) ) {
			return;
		}

		$totals = array(
			'items'   => 0,
			'changed' => 0,
			'fields'  => array(),
			'unknown' => array(),
			'skipped' => array(),
		);
		foreach ( Seoward_Import::STAGES as $stage ) {
			$offset = 0;
			do {
				$step = Seoward_Import::step( $source, $stage, $offset, $opts );
				if ( is_wp_error( $step ) ) {
					WP_CLI::error( $step->get_error_message() );
				}
				Seoward_Import::add_schema( $totals, $step );
				$offset             = $step['offset'];
				$totals['items']   += $step['items'];
				$totals['changed'] += $step['changed'];
				foreach ( array( 'unknown', 'skipped' ) as $key ) {
					foreach ( $step[ $key ] as $name => $count ) {
						$totals[ $key ][ $name ] = ( $totals[ $key ][ $name ] ?? 0 ) + $count;
					}
				}
				foreach ( $step['fields'] as $field => $counts ) {
					foreach ( $counts as $what => $count ) {
						$totals['fields'][ $field ][ $what ] = ( $totals['fields'][ $field ][ $what ] ?? 0 ) + $count;
					}
				}
			} while ( ! $step['done'] );
		}

		// Rank Math's output against SEOWard's, page by page (Rank Math is still the one printing).
		if ( $detail && ! empty( $totals['schema']['page_list'] ) ) {
			$totals['schema']['compare'] = array();
			foreach ( $totals['schema']['page_list'] as $page ) {
				$post = 'publish' === get_post_status( $page['id'] ) ? get_post( $page['id'] ) : null;
				if ( $post ) {
					$totals['schema']['compare'][] = Seoward_Import::compare_schema( $post, $opts );
				}
			}
		}
		if ( $json ) {
			WP_CLI::line( (string) wp_json_encode( array( 'source' => $source, 'dry_run' => $dry ) + $totals, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
			return;
		}

		WP_CLI::log( sprintf( '%s: %d items read, %d %s.', Seoward_Import::sources()[ $source ], $totals['items'], $totals['changed'], $dry ? 'would change' : 'changed' ) );
		$rows = array();
		foreach ( $totals['fields'] as $field => $counts ) {
			$rows[] = array(
				'field'                       => $field,
				$dry ? 'would write' : 'written' => $counts['written'] ?? 0,
				'kept (already in SEOWard)'   => $counts['kept'] ?? 0,
			);
		}
		if ( $rows ) {
			WP_CLI\Utils\format_items( 'table', $rows, array_keys( $rows[0] ) );
		}
		foreach ( $totals['unknown'] as $var => $count ) {
			WP_CLI::warning( sprintf( 'No SEOWard token for %s (%d items): left out of the imported text.', $var, $count ) );
		}
		$labels = Seoward_Import::skipped_labels();
		foreach ( $totals['skipped'] as $feature => $count ) {
			WP_CLI::log( sprintf( 'Not imported: %s (%d items).', $labels[ $feature ] ?? $feature, $count ) );
		}
		self::schema_report( $totals, $dry );
		if ( $dry ) {
			WP_CLI::success( 'Dry run: nothing was saved.' );
		} else {
			WP_CLI::success( 'Import finished.' );
		}
	}

	/**
	 * Print the Rank Math schema part of an import.
	 *
	 * @param array $totals Totals with 'schema' and 'schema_templates'.
	 * @param bool  $dry    Dry run.
	 */
	private static function schema_report( array $totals, $dry ) {
		$words = Seoward_Import::schema_words();
		if ( ! empty( $totals['schema_templates']['found'] ) ) {
			$t = $totals['schema_templates'];
			WP_CLI::log( sprintf( 'Schema templates: %d found, %d %s, %d kept, %d unchanged.', $t['found'], $t['written'], $dry ? 'would be imported' : 'imported', $t['kept'], $t['unchanged'] ) );
			foreach ( $t['list'] as $i => $row ) {
				$t['list'][ $i ]['rules'] = str_replace( "\n", ', ', $row['rules'] );
			}
			WP_CLI\Utils\format_items( 'table', $t['list'], array( 'id', 'title', 'action', 'rules', 'note' ) );
		}
		if ( empty( $totals['schema'] ) ) {
			return;
		}
		$s = $totals['schema'];
		WP_CLI::log( sprintf( 'Schema: %d blocks on %d pages. Pages: %d %s, %d kept (already have schema in SEOWard), %d unchanged.', $s['blocks'], $s['pages'], $s['written'], $dry ? 'would be written' : 'written', $s['kept'], $s['unchanged'] ) );
		foreach ( $s['actions'] as $action => $count ) {
			WP_CLI::log( sprintf( '  %d %s: %s.', $count, $action, $words[ $action ] ?? $action ) );
		}
		foreach ( $s['dropped'] as $reason => $count ) {
			WP_CLI::log( sprintf( '    %d dropped because %s.', $count, $words[ $reason ] ?? $reason ) );
		}
		arsort( $s['types'] );
		WP_CLI::log( '  Types: ' . implode( ', ', array_map( static function ( $type, $count ) {
			return $type . ' ' . $count;
		}, array_keys( $s['types'] ), $s['types'] ) ) . '.' );
		if ( $s['skipped'] ) {
			WP_CLI::warning( sprintf( '%d schema blocks skipped: %s.', $s['skipped'], $words['skipped'] ) );
		} else {
			WP_CLI::log( '  0 schema blocks skipped.' );
		}
		if ( $s['drift'] ) {
			WP_CLI::warning( sprintf( '%d schema blocks give another page\'s address (pages cloned with their schema)%s:', count( $s['drift'] ), $s['drift'][0]['fixed'] ? ', set to the page\'s own' : '; run with --fix-urls to use the page\'s own' ) );
			WP_CLI\Utils\format_items( 'table', $s['drift'], array( 'id', 'label', 'type', 'found', 'permalink' ) );
		}
		if ( ! empty( $s['page_list'] ) ) {
			$rows = array();
			foreach ( $s['page_list'] as $page ) {
				foreach ( $page['blocks'] as $block ) {
					$rows[] = array(
						'id'     => $page['id'],
						'page'   => $page['label'],
						'block'  => $block['type'] . ( $block['primary'] ? ' (primary)' : '' ),
						'source' => $block['source'],
						'result' => $page['failed'] ? 'skipped' : $block['action'] . ( '' !== $block['reason'] ? ': ' . $block['reason'] : '' ),
					);
				}
			}
			WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'page', 'block', 'source', 'result' ) );
		}
		if ( ! empty( $s['compare'] ) ) {
			$bad = 0;
			$rows = array();
			foreach ( $s['compare'] as $c ) {
				$bad += $c['ok'] ? 0 : 1;
				$rows[] = array(
					'id'      => $c['id'],
					'url'     => $c['url'],
					'result'  => '' !== $c['error'] ? 'not compared: ' . $c['error'] : ( $c['ok'] ? 'ok' : 'MISSING ' . implode( ', ', $c['missing'] ) ),
					'only in SEOWard' => implode( ', ', $c['extra'] ),
				);
			}
			WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'url', 'result', 'only in SEOWard' ) );
			WP_CLI::log( sprintf( 'Compared %d pages with Rank Math\'s output: %d print every type Rank Math prints, %d do not.', count( $rows ), count( $rows ) - $bad, $bad ) );
		}
	}

	/**
	 * Print Seoward's settings and every post's and term's Seoward fields as JSON, for a backup.
	 *
	 * ## EXAMPLES
	 *
	 *     wp seoward export > seoward-backup.json
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public static function export( $args, $assoc_args ) {
		global $wpdb;
		$like = $wpdb->esc_like( Seoward_Meta::PREFIX ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off read of Seoward's own meta.
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT post_id AS id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ORDER BY post_id", $like ) );
		$terms = $wpdb->get_results( $wpdb->prepare( "SELECT term_id AS id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key LIKE %s ORDER BY term_id", $like ) );
		// phpcs:enable
		$group = static function ( array $rows ) {
			$out = array();
			foreach ( $rows as $row ) {
				$out[ (int) $row->id ][ substr( $row->meta_key, strlen( Seoward_Meta::PREFIX ) ) ] = $row->meta_value;
			}
			return $out;
		};
		$data  = array(
			'seoward'  => SEOWARD_VERSION,
			'site'     => home_url(),
			'exported' => gmdate( 'c' ),
			'settings' => get_option( Seoward_Settings::OPTION, array() ),
			'posts'    => $group( $posts ),
			'terms'    => $group( $terms ),
		);
		WP_CLI::line( wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Make 1200x630 JPEG share cards for every published page, and the PNG
	 * logo copy and default image card. New saves make their own; this is
	 * for pages saved before cards were turned on.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Make cards again even where they exist (after changing an image file in place).
	 *
	 * ## EXAMPLES
	 *
	 *     wp seoward cards
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public static function cards( $args, $assoc_args ) {
		if ( ! Seoward_Social::settings()['cards'] ) {
			WP_CLI::error( 'Share cards are turned off (SEOWard > Settings, Social sharing).' );
		}
		foreach ( Seoward_Images::prepare_site() as $url => $done ) {
			true === $done ? WP_CLI::log( "Site image ready: $url" ) : WP_CLI::warning( "$url: $done" );
		}
		$ids  = get_posts(
			array(
				'post_type'      => array_values( array_diff( Seoward_Meta::post_types(), array( 'attachment' ) ) ),
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$made = 0;
		$fail = 0;
		foreach ( $ids as $id ) {
			if ( ! empty( $assoc_args['force'] ) ) {
				$thumb = (int) get_post_thumbnail_id( $id );
				if ( $thumb ) {
					Seoward_Images::make_card( $thumb, true );
				}
			}
			$done = Seoward_Images::cards_for_post( $id );
			if ( is_wp_error( $done ) ) {
				++$fail;
				WP_CLI::warning( get_the_title( $id ) . ': ' . $done->get_error_message() );
			} elseif ( true === $done ) {
				++$made;
			}
		}
		Seoward_Compat::flush_cache();
		WP_CLI::success( sprintf( '%d pages checked, %d with a library image ready to share, %d failed.', count( $ids ), $made, $fail ) );
	}

	/**
	 * List, add, delete or import redirects.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, add, delete or import.
	 *
	 * [<args>...]
	 * : add: <old> <new> [<code>]. delete: <id>... import: redirection, rankmath or yoast.
	 *
	 * [--regex]
	 * : add: the old address is a pattern.
	 *
	 * [--log]
	 * : list: the 404 log instead of the rules.
	 *
	 * [--dry-run]
	 * : import: count only.
	 *
	 * [--overwrite]
	 * : import: replace rules Seoward already has for the same address.
	 *
	 * ## EXAMPLES
	 *
	 *     wp seoward redirects list
	 *     wp seoward redirects add /old-page /new-page
	 *     wp seoward redirects add '^/blog/(.*)$' /news/\$1 301 --regex
	 *     wp seoward redirects add /retired '' 410
	 *     wp seoward redirects delete 12 13
	 *     wp seoward redirects import redirection --dry-run
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public static function redirects( $args, $assoc_args ) {
		$action = array_shift( $args );
		switch ( $action ) {
			case 'list':
				$rows = Seoward_Redirects::query(
					array(
						'kind'     => empty( $assoc_args['log'] ) ? 'redirect' : 'miss',
						'per_page' => 200,
					)
				)['items'];
				WP_CLI\Utils\format_items( 'table', $rows, empty( $assoc_args['log'] ) ? array( 'id', 'source', 'goes_to', 'code', 'hits', 'origin', 'enabled' ) : array( 'id', 'source', 'hits', 'last_hit' ) );
				break;
			case 'add':
				$saved = Seoward_Redirects::save(
					array(
						'source' => $args[0] ?? '',
						'target' => $args[1] ?? '',
						'code'   => (int) ( $args[2] ?? 301 ),
						'regex'  => ! empty( $assoc_args['regex'] ),
					)
				);
				is_wp_error( $saved ) ? WP_CLI::error( $saved->get_error_message() ) : WP_CLI::success( sprintf( 'Redirect %d: %s -> %s (%d).', $saved['id'], $saved['source'], $saved['goes_to'], $saved['code'] ) );
				break;
			case 'delete':
				WP_CLI::success( sprintf( '%d deleted.', Seoward_Redirects::delete( array_map( 'intval', $args ) ) ) );
				break;
			case 'import':
				$source = $args[0] ?? '';
				if ( ! isset( Seoward_Redirects::import_sources()[ $source ] ) ) {
					WP_CLI::error( 'Source must be one of: ' . implode( ', ', array_keys( Seoward_Redirects::import_sources() ) ) . '.' );
				}
				$done = Seoward_Redirects::import( $source, ! empty( $assoc_args['dry-run'] ), ! empty( $assoc_args['overwrite'] ) );
				foreach ( $done['skipped'] as $skip ) {
					WP_CLI::warning( $skip['source'] . ': ' . $skip['reason'] );
				}
				WP_CLI::success( sprintf( '%s%d found, %d added, %d replaced, %d kept, %d skipped.', empty( $assoc_args['dry-run'] ) ? '' : 'Dry run: ', $done['found'], $done['added'], $done['replaced'], $done['kept'], count( $done['skipped'] ) ) );
				break;
			default:
				WP_CLI::error( 'Action must be list, add, delete or import.' );
		}
	}

	/**
	 * Inspect a published page: what search engines receive from it, compared
	 * with what SEOWard prints. Exits with 1 when an issue is found, so deploy
	 * scripts can run it after a release.
	 *
	 * ## OPTIONS
	 *
	 * <page>
	 * : A post ID or an address on this site.
	 *
	 * [--fresh]
	 * : Ask past the page cache.
	 *
	 * [--format=<format>]
	 * : table (default) or json.
	 *
	 * ## EXAMPLES
	 *
	 *     wp seoward inspect /
	 *     wp seoward inspect 42 --fresh
	 *     wp seoward inspect https://example.com/about/ --format=json
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public static function inspect( $args, $assoc_args ) {
		$page   = (string) ( $args[0] ?? '' );
		$input  = ctype_digit( $page ) ? array( 'post_id' => (int) $page ) : array( 'url' => $page );
		$result = Seoward_Inspect::page( $input + array( 'fresh' => ! empty( $assoc_args['fresh'] ) ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		if ( 'json' === ( $assoc_args['format'] ?? '' ) ) {
			WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		} else {
			WP_CLI::line( $result['url'] . ' (' . $result['status'] . ', ' . $result['ms'] . ' ms)' );
			if ( $result['findings'] ) {
				\WP_CLI\Utils\format_items( 'table', $result['findings'], array( 'status', 'title', 'detail' ) );
			} else {
				WP_CLI::success( 'Nothing to fix was found on this page.' );
			}
		}
		if ( $result['issues'] ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Copy SEOWard's site-wide settings between sites as a blueprint file.
	 *
	 * Only settings that suit any site travel (templates, separator, sitemaps,
	 * AI crawler and robots.txt rules, alt and sharing options, who can change
	 * SEO). Who runs the site, verification codes, the default share image and
	 * IndexNow stay with each site.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : export (prints the JSON) or apply.
	 *
	 * [<file>]
	 * : Blueprint file to apply.
	 *
	 * [--dry-run]
	 * : List what would change without saving.
	 *
	 * ## EXAMPLES
	 *
	 *     wp seoward blueprint export > house-standard.json
	 *     wp seoward blueprint apply house-standard.json --dry-run
	 *     wp seoward blueprint apply house-standard.json
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public static function blueprint( $args, $assoc_args ) {
		$action = $args[0] ?? '';
		if ( 'export' === $action ) {
			WP_CLI::line( wp_json_encode( Seoward_Blueprint::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		if ( 'apply' !== $action || empty( $args[1] ) ) {
			WP_CLI::error( 'Use: wp seoward blueprint export, or wp seoward blueprint apply <file> [--dry-run].' );
		}
		if ( ! is_readable( $args[1] ) ) {
			WP_CLI::error( 'Cannot read ' . $args[1] );
		}
		$data = Seoward_Blueprint::parse( (string) file_get_contents( $args[1] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file named on the command line.
		if ( is_wp_error( $data ) ) {
			WP_CLI::error( $data->get_error_message() );
		}
		$done = Seoward_Blueprint::apply( $data, ! empty( $assoc_args['dry-run'] ) );
		if ( $done['ignored'] ) {
			WP_CLI::warning( 'Left out (not part of a blueprint): ' . implode( ', ', $done['ignored'] ) );
		}
		if ( ! $done['changed'] ) {
			WP_CLI::success( 'This site already matches the blueprint.' );
			return;
		}
		WP_CLI::success( ( $done['dry_run'] ? 'Would change: ' : 'Changed: ' ) . implode( ', ', $done['changed'] ) );
	}
}
