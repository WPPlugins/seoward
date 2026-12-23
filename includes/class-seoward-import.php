<?php
/**
 * Import from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO
 * Framework and Slim SEO.
 *
 * Read-only towards the source: its meta, options and tables are only read,
 * so it keeps working, the site can switch back, and the import can run
 * again. The data is read straight from the database, so it works whether
 * the source plugin is active or not (Seoward stands by while it is).
 *
 * Per item (posts, then terms) in batches of BATCH, so a big site never
 * times out: title, description, noindex/nofollow, canonical, share title,
 * description and image, focus keyword, extra robots rules, breadcrumb
 * title, main category, and the schema type where Seoward
 * has it. Rank Math's schema builder blocks are converted to the page's
 * type plus custom JSON-LD (Seoward_Import_Rm_Schema), with a report that
 * accounts for every block.
 * Seoward_Import_Map does the mapping and Seoward_Import_Vars the variable
 * translation; every write goes through Seoward_Meta::set(). A value already
 * set in Seoward is kept unless `overwrite` is on, so running it twice
 * changes nothing. A dry run counts everything and writes nothing.
 *
 * Site-wide settings (separator, templates, publisher schema, default share
 * image) are never applied wholesale: site() lists each difference beside
 * Seoward's current value and apply_site() saves only the ones ticked.
 *
 * Entry points, all on this engine: Seoward > Import (REST, one step per
 * request), WP-CLI (`wp seoward import`), and the `seoward/import-seo` ability.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Import {

	const BATCH  = 50;
	const STAGES = array( 'posts', 'terms' );

	/** Statuses imported (trash, revisions and auto-drafts are left behind). */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** Rank Math meta read per item (rank_math_ prefix); primary_* and schema_* are matched by prefix. */
	const RANKMATH_KEYS = array( 'title', 'description', 'robots', 'advanced_robots', 'canonical_url', 'facebook_title', 'facebook_description', 'facebook_image', 'twitter_use_facebook', 'twitter_title', 'twitter_description', 'twitter_image', 'focus_keyword', 'breadcrumb_title' );

	/** Yoast meta read per item (_yoast_wpseo_ prefix); primary_* is matched by prefix. */
	const YOAST_KEYS = array( 'title', 'metadesc', 'meta-robots-noindex', 'meta-robots-nofollow', 'meta-robots-adv', 'canonical', 'opengraph-title', 'opengraph-description', 'opengraph-image', 'twitter-title', 'twitter-description', 'twitter-image', 'focuskw', 'bctitle', 'schema_page_type', 'schema_article_type' );

	/** @var array Request cache of each source's site mapping. */
	private static $site = array();

	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'seoward import', array( 'Seoward_CLI', 'import' ) );
			WP_CLI::add_command( 'seoward export', array( 'Seoward_CLI', 'export' ) );
			WP_CLI::add_command( 'seoward cards', array( 'Seoward_CLI', 'cards' ) );
			WP_CLI::add_command( 'seoward redirects', array( 'Seoward_CLI', 'redirects' ) );
			WP_CLI::add_command( 'seoward blueprint', array( 'Seoward_CLI', 'blueprint' ) );
			WP_CLI::add_command( 'seoward inspect', array( 'Seoward_CLI', 'inspect' ) );
		}
	}

	/** The sources, by key. */
	public static function sources() {
		return array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'aioseo'   => 'All in One SEO',
			'seopress' => 'SEOPress',
			'tsf'      => 'The SEO Framework',
			'slimseo'  => 'Slim SEO',
		);
	}

	/** SEOPress per-item meta that counts as "has data" (after `_seopress_`). */
	const SEOPRESS_KEYS = array( 'titles_title', 'titles_desc', 'robots_index', 'robots_follow', 'robots_snippet', 'robots_canonical', 'social_fb_title', 'social_fb_desc', 'social_fb_img', 'social_twitter_title', 'social_twitter_desc', 'social_twitter_img' );

	/** The SEO Framework's per-post meta keys (full names; some are shared with the Genesis theme framework, with the same meaning). */
	const TSF_KEYS = array( '_genesis_title', '_genesis_description', '_genesis_noindex', '_genesis_nofollow', '_genesis_noarchive', '_genesis_canonical_uri', '_tsf_title_no_blogname', '_open_graph_title', '_open_graph_description', '_twitter_title', '_twitter_description', '_social_image_url' );

	/** What the import leaves behind, in words (keys from Seoward_Import_Map::SKIPPED). */
	public static function skipped_labels() {
		return array(
			'robots_advanced'    => __( 'Robots settings SEOWard has no rule for', 'seoward' ),
			'schema'             => __( 'Schema SEOWard has no type for, or built with the other plugin\'s schema builder (Rank Math\'s is imported)', 'seoward' ),
			'share_image_source' => __( 'Share images taken from the content or a custom field', 'seoward' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * REST (Seoward > Import)
	 * ------------------------------------------------------------------ */

	public static function routes() {
		$admin  = static function () {
			return current_user_can( 'manage_options' );
		};
		$source = array(
			'type'     => 'string',
			'enum'     => array_keys( self::sources() ),
			'required' => true,
		);
		register_rest_route(
			Seoward_REST::NS,
			'/import',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin,
				'callback'            => static function () {
					return rest_ensure_response( self::detect() );
				},
			)
		);
		register_rest_route(
			Seoward_REST::NS,
			'/import/step',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin,
				'args'                => array(
					'source'    => $source,
					'stage'     => array(
						'type'     => 'string',
						'enum'     => self::STAGES,
						'required' => true,
					),
					'offset'    => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'dry_run'   => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'overwrite' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'fix_urls'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					return rest_ensure_response(
						self::step(
							$request['source'],
							$request['stage'],
							(int) $request['offset'],
							array(
								'dry_run'   => (bool) $request['dry_run'],
								'overwrite' => (bool) $request['overwrite'],
								'fix_urls'  => (bool) $request['fix_urls'],
							)
						)
					);
				},
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * What there is
	 * ------------------------------------------------------------------ */

	/**
	 * Per source: whether it is active, how many posts and terms carry its data, and whether it has site settings.
	 *
	 * @return array
	 */
	public static function detect() {
		$out = array();
		foreach ( self::sources() as $key => $name ) {
			$out[ $key ] = array(
				'name'     => $name,
				'active'   => self::active( $key ),
				'posts'    => self::count( $key, 'posts' ),
				'terms'    => self::count( $key, 'terms' ),
				'settings' => self::has_settings( $key ),
			);
		}
		return $out;
	}

	/** Whether the source plugin is running now. */
	public static function active( $source ) {
		$constants = array(
			'yoast'    => 'WPSEO_VERSION',
			'rankmath' => 'RANK_MATH_VERSION',
			'aioseo'   => 'AIOSEO_VERSION',
			'seopress' => 'SEOPRESS_VERSION',
			'tsf'      => 'THE_SEO_FRAMEWORK_VERSION',
			'slimseo'  => 'SLIM_SEO_VER',
		);
		return isset( $constants[ $source ] ) && defined( $constants[ $source ] );
	}

	private static function has_settings( $source ) {
		$option = array(
			'yoast'    => 'wpseo_titles',
			'rankmath' => 'rank-math-options-titles',
			'aioseo'   => 'aioseo_options',
			'seopress' => 'seopress_titles_option_name',
			'tsf'      => 'autodescription-site-settings',
			'slimseo'  => 'slim_seo',
		);
		return isset( $option[ $source ] ) && false !== get_option( $option[ $source ] );
	}

	/**
	 * Items carrying the source's data.
	 *
	 * @param string $source Source key.
	 * @param string $stage  posts or terms.
	 * @return int
	 */
	public static function count( $source, $stage ) {
		return count( self::ids( $source, $stage, 0, PHP_INT_MAX ) );
	}

	/**
	 * IDs of the posts or terms (as "taxonomy:id") carrying the source's data, oldest first.
	 *
	 * @param string $source Source key.
	 * @param string $stage  posts or terms.
	 * @param int    $offset Start.
	 * @param int    $limit  How many.
	 * @return array
	 */
	private static function ids( $source, $stage, $offset, $limit ) {
		global $wpdb;
		if ( 'terms' === $stage && 'yoast' === $source ) {
			$all = array();
			foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $tax => $terms ) {
				if ( in_array( $tax, Seoward_Meta::taxonomies(), true ) && is_array( $terms ) ) {
					foreach ( array_keys( $terms ) as $id ) {
						$all[] = $tax . ':' . (int) $id;
					}
				}
			}
			return array_slice( $all, $offset, $limit );
		}

		$types    = Seoward_Meta::post_types();
		$taxes    = Seoward_Meta::taxonomies();
		$statuses = self::STATUSES;
		if ( ( 'posts' === $stage && ! $types ) || ( 'terms' === $stage && ! $taxes ) ) {
			return array();
		}
		$page = $wpdb->prepare( 'LIMIT %d, %d', $offset, min( $limit, 1000000 ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- reading another plugin's data on an admin screen; table names from $wpdb; each IN list holds one %s per value and every value goes through prepare().
		if ( 'aioseo' === $source ) {
			if ( 'posts' === $stage ) {
				$table = $wpdb->prefix . 'aioseo_posts';
				if ( ! self::table_exists( $table ) ) {
					return array();
				}
				return array_map(
					'intval',
					$wpdb->get_col( $wpdb->prepare( "SELECT a.post_id FROM %i a JOIN {$wpdb->posts} p ON p.ID = a.post_id WHERE p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND p.post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ") ORDER BY a.post_id {$page}", array_merge( array( $table ), $types, $statuses ) ) )
				);
			}
			$table = $wpdb->prefix . 'aioseo_terms'; // AIOSEO Pro only.
			if ( ! self::table_exists( $table ) ) {
				return array();
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.taxonomy, a.term_id FROM %i a JOIN {$wpdb->term_taxonomy} t ON t.term_id = a.term_id WHERE t.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxes ), '%s' ) ) . ") ORDER BY a.term_id {$page}", array_merge( array( $table ), $taxes ) ) );
			return array_map(
				static function ( $row ) {
					return $row->taxonomy . ':' . (int) $row->term_id;
				},
				$rows
			);
		}

		$prefixes = array(
			'yoast'    => array( '_yoast_wpseo_', self::YOAST_KEYS ),
			'rankmath' => array( 'rank_math_', self::RANKMATH_KEYS ),
			'seopress' => array( '_seopress_', self::SEOPRESS_KEYS ),
		);
		if ( isset( $prefixes[ $source ] ) ) {
			list( $prefix, $names ) = $prefixes[ $source ];
			$keys                   = array_map(
				static function ( $key ) use ( $prefix ) {
					return $prefix . $key;
				},
				$names
			);
		} elseif ( 'tsf' === $source ) {
			$keys = 'posts' === $stage ? self::TSF_KEYS : array( 'autodescription-term-settings' );
		} else {
			$keys = array( 'slim_seo' );
		}
		if ( 'posts' === $stage ) {
			// Rank Math keeps one row per schema, rank_math_schema_{Type}: a page may carry nothing else.
			$like = 'rankmath' === $source ? $wpdb->prepare( ' OR m.meta_key LIKE %s', $wpdb->esc_like( 'rank_math_schema_' ) . '%' ) : '';
			return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE ( m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . "){$like} ) AND m.meta_value <> '' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND p.post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ") ORDER BY m.post_id {$page}", array_merge( $keys, $types, $statuses ) ) ) );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT t.taxonomy, m.term_id FROM {$wpdb->termmeta} m JOIN {$wpdb->term_taxonomy} t ON t.term_id = m.term_id WHERE m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") AND m.meta_value <> '' AND t.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxes ), '%s' ) ) . ") ORDER BY m.term_id {$page}", array_merge( $keys, $taxes ) ) );
		// phpcs:enable
		return array_map(
			static function ( $row ) {
				return $row->taxonomy . ':' . (int) $row->term_id;
			},
			$rows
		);
	}

	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/* ---------------------------------------------------------------------
	 * Items
	 * ------------------------------------------------------------------ */

	/**
	 * Import one batch.
	 *
	 * @param string $source Source key.
	 * @param string $stage  posts or terms.
	 * @param int    $offset Items already handled in this stage.
	 * @param array  $opts   dry_run, overwrite; Rank Math: schema (import its schema builder, default on), fix_urls (schema
	 *                       addresses that are not the page's own are rewritten), schema_detail (list every page's blocks).
	 * @return array|WP_Error { source, stage, next_stage, offset, total, done, dry_run, items, changed, unchanged, fields{field:{written,kept}}, unknown{var:count}, skipped{feature:count}, examples[], schema? }
	 */
	public static function step( $source, $stage, $offset, array $opts = array() ) {
		if ( ! isset( self::sources()[ $source ] ) || ! in_array( $stage, self::STAGES, true ) ) {
			return new WP_Error( 'seoward_import_source', 'Unknown source or stage.' );
		}
		$opts   = wp_parse_args(
			$opts,
			array(
				'dry_run'       => true,
				'overwrite'     => false,
				'schema'        => true,
				'fix_urls'      => false,
				'schema_detail' => false,
			)
		);
		$ids    = self::ids( $source, $stage, (int) $offset, self::BATCH );
		$result = array(
			'source'    => $source,
			'stage'     => $stage,
			'offset'    => (int) $offset + count( $ids ),
			'total'     => self::count( $source, $stage ),
			'done'      => count( $ids ) < self::BATCH,
			'dry_run'   => (bool) $opts['dry_run'],
			'items'     => 0,
			'changed'   => 0,
			'unchanged' => 0,
			'fields'    => array(),
			'unknown'   => array(),
			'skipped'   => array(),
			'examples'  => array(),
		);

		// Rank Math's schema templates come first, so the pages' comparison sees them.
		if ( 'rankmath' === $source && 'posts' === $stage && 0 === (int) $offset && $opts['schema'] ) {
			$result['schema_templates'] = self::rankmath_templates( $opts );
		}

		foreach ( $ids as $id ) {
			if ( 'posts' === $stage ) {
				$post = get_post( (int) $id );
				if ( $post ) {
					self::item( $source, 'post', $post, $opts, $result );
				}
			} else {
				list( $tax, $term_id ) = explode( ':', $id );
				$term                  = get_term( (int) $term_id, $tax );
				if ( $term instanceof WP_Term ) {
					self::item( $source, 'term', $term, $opts, $result );
				}
			}
		}

		$next                 = array_search( $stage, self::STAGES, true );
		$result['next_stage'] = $result['done'] ? ( isset( self::STAGES[ $next + 1 ] ) ? self::STAGES[ $next + 1 ] : '' ) : $stage;
		if ( $result['done'] && '' === $result['next_stage'] && ! $opts['dry_run'] ) {
			$result['caches_cleared'] = Seoward_Compat::flush_cache(); // Once, after the last batch.
		}
		return $result;
	}

	/**
	 * Map and (unless dry run) store one item.
	 *
	 * @param string          $source Source key.
	 * @param string          $kind   post or term.
	 * @param WP_Post|WP_Term $object Item.
	 * @param array           $opts   dry_run, overwrite.
	 * @param array           $result Batch result, updated.
	 */
	private static function item( $source, $kind, $object, array $opts, array &$result ) {
		$mapped = self::map( $source, $kind, $object, $opts );
		$id     = 'term' === $kind ? $object->term_id : $object->ID;
		++$result['items'];

		foreach ( $mapped['unknown'] as $var ) {
			$result['unknown'][ $var ] = ( $result['unknown'][ $var ] ?? 0 ) + 1;
		}
		foreach ( $mapped['skipped'] as $feature ) {
			$result['skipped'][ $feature ] = ( $result['skipped'][ $feature ] ?? 0 ) + 1;
		}

		$current = Seoward_Meta::get( $id, $kind );
		$changes = array();
		foreach ( $mapped['fields'] as $field => $value ) {
			$have = $current[ $field ];
			if ( $have === $value ) {
				continue;
			}
			if ( ! $opts['overwrite'] && '' !== $have && false !== $have ) {
				$result['fields'][ $field ]['kept'] = ( $result['fields'][ $field ]['kept'] ?? 0 ) + 1;
				continue;
			}
			$changes[ $field ] = array( $have, $value );
			$result['fields'][ $field ]['written'] = ( $result['fields'][ $field ]['written'] ?? 0 ) + 1;
			if ( ! $opts['dry_run'] ) {
				Seoward_Meta::set( $kind, $id, $field, $value );
			}
		}

		if ( '' !== $mapped['schema'] ) {
			$stored = 'term' === $kind ? get_term_meta( $id, Seoward_Schema_Types::META, true ) : get_post_meta( $id, Seoward_Schema_Types::META, true );
			$schema = Seoward_Schema_Types::decode( $stored );
			$allow  = 'term' === $kind ? Seoward_Schema_Types::term_types() : Seoward_Schema_Types::all();
			if ( isset( $allow[ $mapped['schema'] ] ) && $schema['type'] !== $mapped['schema'] ) {
				if ( '' !== $schema['type'] && ! $opts['overwrite'] ) {
					$result['fields']['schema']['kept'] = ( $result['fields']['schema']['kept'] ?? 0 ) + 1;
				} else {
					$changes['schema'] = array( $schema['type'], $mapped['schema'] );
					$result['fields']['schema']['written'] = ( $result['fields']['schema']['written'] ?? 0 ) + 1;
					if ( ! $opts['dry_run'] ) {
						$schema['type'] = $mapped['schema'];
						$json           = Seoward_Schema_Types::sanitize( $schema );
						'term' === $kind ? update_term_meta( $id, Seoward_Schema_Types::META, wp_slash( $json ) ) : update_post_meta( $id, Seoward_Schema_Types::META, wp_slash( $json ) );
					}
				}
			}
		}

		if ( ! empty( $mapped['rm_schema'] ) ) {
			self::schema_item( $object, $mapped['rm_schema'], $opts, $result, $changes );
		}

		if ( $changes ) {
			++$result['changed'];
			if ( count( $result['examples'] ) < 5 ) {
				$result['examples'][] = array(
					'kind'    => $kind,
					'id'      => (int) $id,
					'label'   => 'term' === $kind ? $object->name : get_the_title( $object ),
					'edit'    => 'term' === $kind ? get_edit_term_link( $object ) : get_edit_post_link( $object, 'raw' ),
					'changes' => $changes,
				);
			}
		} else {
			++$result['unchanged'];
		}
	}

	/**
	 * Store (unless dry run) one page's converted Rank Math schema and add it to the batch report.
	 *
	 * The report (`schema`): pages, blocks, actions { type, merged, custom, dropped }, dropped { reason: count },
	 * types { @type: count }, skipped (blocks that could not be carried over: must be 0 before switching),
	 * written / kept / unchanged pages, drift[] { id, label, type, found, permalink, fixed } and, with
	 * schema_detail, page_list[] { id, label, url, type, blocks[] }.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $conv    Seoward_Import_Rm_Schema::convert() result.
	 * @param array   $opts    dry_run, overwrite, schema_detail.
	 * @param array   $result  Batch result, updated.
	 * @param array   $changes The item's changes, updated.
	 */
	private static function schema_item( WP_Post $post, array $conv, array $opts, array &$result, array &$changes ) {
		$result['schema'] = ( $result['schema'] ?? array() ) + array(
			'pages'     => 0,
			'blocks'    => 0,
			'actions'   => array(),
			'dropped'   => array(),
			'types'     => array(),
			'skipped'   => 0,
			'written'   => 0,
			'kept'      => 0,
			'unchanged' => 0,
			'drift'     => array(),
			'page_list' => array(),
		);
		$r                = &$result['schema'];
		++$r['pages'];

		$stored = (string) get_post_meta( $post->ID, Seoward_Schema_Types::META, true );
		$value  = Seoward_Schema_Types::decode( $stored );
		if ( '' !== $conv['type'] ) {
			$value['type'] = $conv['type'];
		}
		$value['custom'] = $conv['nodes'] ? (string) wp_json_encode( $conv['nodes'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
		$json            = Seoward_Schema_Types::sanitize( $value );
		// Too big, or not JSON any more: nothing of this page's schema can be stored.
		$failed = $conv['nodes'] && '' === Seoward_Schema_Types::decode( $json )['custom'];

		foreach ( $conv['blocks'] as $block ) {
			++$r['blocks'];
			$r['types'][ $block['type'] ] = ( $r['types'][ $block['type'] ] ?? 0 ) + 1;
			$action                       = $failed ? 'skipped' : $block['action'];
			if ( 'dropped' === $action && 'no_type' === $block['reason'] ) {
				$action = 'skipped';
			}
			if ( 'skipped' === $action ) {
				++$r['skipped'];
			} else {
				$r['actions'][ $action ] = ( $r['actions'][ $action ] ?? 0 ) + 1;
				if ( 'dropped' === $action ) {
					$r['dropped'][ $block['reason'] ] = ( $r['dropped'][ $block['reason'] ] ?? 0 ) + 1;
				}
			}
		}
		foreach ( $conv['unknown'] as $var ) {
			$result['unknown'][ $var ] = ( $result['unknown'][ $var ] ?? 0 ) + 1;
		}
		foreach ( $conv['drift'] as $drift ) {
			$r['drift'][] = array(
				'id'        => $post->ID,
				'label'     => get_the_title( $post ),
				'type'      => $drift['type'],
				'found'     => $drift['found'],
				'permalink' => (string) get_permalink( $post ),
				'fixed'     => $drift['fixed'],
			);
		}
		if ( $opts['schema_detail'] ) {
			$r['page_list'][] = array(
				'id'     => $post->ID,
				'label'  => get_the_title( $post ),
				'url'    => (string) get_permalink( $post ),
				'type'   => $conv['type'],
				'failed' => $failed,
				'blocks' => $conv['blocks'],
			);
		}

		if ( $failed ) {
			return;
		}
		if ( $json === $stored ) {
			++$r['unchanged'];
		} elseif ( ! $opts['overwrite'] && ( '' !== Seoward_Schema_Types::decode( $stored )['custom'] || ( '' !== $conv['type'] && ! in_array( Seoward_Schema_Types::decode( $stored )['type'], array( '', $conv['type'] ), true ) ) ) ) {
			++$r['kept']; // The page already has its own schema in Seoward.
			$result['fields']['schema']['kept'] = ( $result['fields']['schema']['kept'] ?? 0 ) + 1;
		} else {
			++$r['written'];
			$changes['schema']                     = array( Seoward_Schema_Types::decode( $stored )['type'], '' !== $conv['type'] ? $conv['type'] : count( $conv['nodes'] ) . ' custom' );
			$result['fields']['schema']['written'] = ( $result['fields']['schema']['written'] ?? 0 ) + 1;
			if ( ! $opts['dry_run'] ) {
				update_post_meta( $post->ID, Seoward_Schema_Types::META, wp_slash( $json ) );
			}
		}
	}

	/**
	 * Import Rank Math PRO's schema templates (post type `rank_math_schema`) as Seoward schema templates.
	 * A template with display conditions keeps them; one without only ever reached pages as a copy in the
	 * page's own schema, which the page import carries over, so it is left behind and listed.
	 *
	 * @param array $opts dry_run, overwrite.
	 * @return array { found, written, kept, unchanged, list[] { id, title, action, rules, types[], note } }
	 */
	public static function rankmath_templates( array $opts ) {
		global $wpdb;
		$out = array(
			'found'     => 0,
			'written'   => 0,
			'kept'      => 0,
			'unchanged' => 0,
			'list'      => array(),
		);
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'private' ) ORDER BY ID", 'rank_math_schema' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reading another plugin's posts once per import.
		if ( ! $ids ) {
			return $out;
		}
		$home  = trailingslashit( home_url() );
		$nodes = Seoward_Schema::site_nodes();
		$pub   = (string) ( $nodes[0]['@id'] ?? $home . '#organization' );
		$types = array();
		foreach ( Seoward_Schema_Types::all() as $key => $def ) {
			$types[ $key ] = $def['kind'];
		}

		$have = array();
		foreach ( Seoward_Schema_Templates::all() as $template ) {
			$have[ $template['id'] ] = $template;
		}
		$next = $have;
		foreach ( $ids as $id ) {
			$blocks = self::rankmath_blocks( $id );
			if ( ! $blocks ) {
				continue;
			}
			++$out['found'];
			$cond = array(
				'rules'     => array(),
				'publisher' => false,
				'unknown'   => array(),
			);
			foreach ( $blocks as $block ) {
				$c                 = Seoward_Import_Rm_Schema::conditions( (array) ( $block['metadata']['displayConditions'] ?? array() ) );
				$cond['rules']     = array_merge( $cond['rules'], $c['rules'] );
				$cond['publisher'] = $cond['publisher'] || $c['publisher'];
				$cond['unknown']   = array_merge( $cond['unknown'], $c['unknown'] );
			}
			$conv = Seoward_Import_Rm_Schema::convert(
				$blocks,
				array(
					'home'            => $home,
					'publisher_id'    => $pub,
					'breadcrumbs'     => true,
					'types'           => $types,
					'publisher_props' => array_keys( $nodes[0] ?? array() ),
					'website_props'   => array_keys( $nodes[1] ?? array() ),
					'template'        => true,
				)
			);
			$json = $conv['nodes'];
			if ( $cond['publisher'] ) {
				// "Insert into the publisher": the node adds to the site-wide one instead of standing beside it.
				foreach ( $json as $i => $node ) {
					unset( $node['@type'], $node['url'], $node['name'] );
					$json[ $i ] = array( '@id' => $pub ) + $node;
				}
			}
			$row = array(
				'id'     => 'rm' . $id,
				'title'  => get_the_title( $id ),
				'rules'  => Seoward_Schema_Templates::rules_text( $cond['rules'] ),
				'types'  => wp_list_pluck( $conv['blocks'], 'type' ),
				'action' => 'written',
				'note'   => $cond['unknown'] ? 'Conditions not understood: ' . implode( ', ', $cond['unknown'] ) : '',
			);
			$new = Seoward_Schema_Templates::sanitize(
				array(
					array(
						'id'    => $row['id'],
						'title' => $row['title'],
						'rules' => $cond['rules'],
						'json'  => $json ? (string) wp_json_encode( $json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '',
					),
				)
			);
			if ( ! $cond['rules'] ) {
				$row['action'] = 'left';
				$row['note']   = 'No display conditions: it only reaches pages as a copy in the page\'s own schema, which is imported with the page.';
			} elseif ( ! $new ) {
				$row['action'] = 'dropped';
				$row['note']   = 'Nothing left to print: SEOWard already prints what it describes (' . implode( ', ', array_unique( array_filter( wp_list_pluck( $conv['blocks'], 'reason' ) ) ) ) . ').';
			} elseif ( isset( $have[ $row['id'] ] ) && $have[ $row['id'] ] === $new[0] ) {
				$row['action'] = 'unchanged';
				++$out['unchanged'];
			} elseif ( isset( $have[ $row['id'] ] ) && ! $opts['overwrite'] ) {
				$row['action'] = 'kept';
				++$out['kept'];
			} else {
				$next[ $row['id'] ] = $new[0];
				++$out['written'];
			}
			foreach ( $conv['unknown'] as $var ) {
				$row['note'] = trim( $row['note'] . ' No token for ' . $var . '.' );
			}
			$out['list'][] = $row;
		}

		if ( $out['written'] ) {
			if ( $opts['dry_run'] ) {
				Seoward_Schema_Templates::preview( array_values( $next ) ); // So a dry run's comparison counts them.
			} else {
				Seoward_Schema_Templates::save( array_values( $next ) );
			}
		}
		return $out;
	}

	/**
	 * Add one step's schema report to running totals (the CLI, the ability and the Import screen all loop over steps).
	 *
	 * @param array $totals Totals so far ('schema', 'schema_templates'), updated.
	 * @param array $step   step() result.
	 */
	public static function add_schema( array &$totals, array $step ) {
		if ( isset( $step['schema_templates'] ) ) {
			$totals['schema_templates'] = $step['schema_templates'];
		}
		if ( empty( $step['schema'] ) ) {
			return;
		}
		$totals['schema'] = ( $totals['schema'] ?? array() ) + array(
			'pages'     => 0,
			'blocks'    => 0,
			'actions'   => array(),
			'dropped'   => array(),
			'types'     => array(),
			'skipped'   => 0,
			'written'   => 0,
			'kept'      => 0,
			'unchanged' => 0,
			'drift'     => array(),
			'page_list' => array(),
		);
		foreach ( $step['schema'] as $key => $value ) {
			if ( is_array( $value ) && in_array( $key, array( 'drift', 'page_list' ), true ) ) {
				$totals['schema'][ $key ] = array_merge( $totals['schema'][ $key ], $value );
			} elseif ( is_array( $value ) ) {
				foreach ( $value as $name => $count ) {
					$totals['schema'][ $key ][ $name ] = ( $totals['schema'][ $key ][ $name ] ?? 0 ) + $count;
				}
			} else {
				$totals['schema'][ $key ] += $value;
			}
		}
	}

	/**
	 * What the schema report's words mean (CLI and abilities print these).
	 *
	 * @return array<string,string>
	 */
	public static function schema_words() {
		return array(
			'type'       => 'became the page\'s SEOWard schema type (its values kept as custom JSON-LD on the same node)',
			'merged'     => 'merged into a node SEOWard prints (the WebPage, the publisher or the WebSite)',
			'custom'     => 'kept as its own node in the page\'s custom JSON-LD',
			'dropped'    => 'left out on purpose',
			'breadcrumb' => 'SEOWard prints the page\'s BreadcrumbList itself',
			'site_node'  => 'a copy of the site-wide publisher or WebSite node with nothing SEOWard does not already print',
			'skipped'    => 'could not be carried over (no @type, or the page\'s schema is over the size limit)',
		);
	}

	/**
	 * Compare what Rank Math prints on a page now with what Seoward would print after the import.
	 * Fetches the page logged out (Rank Math must still be active); Seoward's side is built in
	 * memory from the converted schema, so nothing has to be saved first.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $opts fix_urls.
	 * @return array { id, url, ok, rankmath[], seoward[], missing[], extra[], error }
	 */
	public static function compare_schema( WP_Post $post, array $opts = array() ) {
		$url = (string) get_permalink( $post );
		$out = array(
			'id'       => $post->ID,
			'url'      => $url,
			'ok'       => false,
			'rankmath' => array(),
			'seoward'  => array(),
			'missing'  => array(),
			'extra'    => array(),
			'error'    => '',
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's rule for requests to the site itself.
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$out['error'] = is_wp_error( $response ) ? $response->get_error_message() : sprintf( /* translators: %d: HTTP status code. */ __( 'The page answered %d.', 'seoward' ), (int) wp_remote_retrieve_response_code( $response ) );
			return $out;
		}
		if ( ! preg_match_all( '#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', (string) wp_remote_retrieve_body( $response ), $m, PREG_SET_ORDER ) ) {
			$out['error'] = 'The page prints no JSON-LD.';
			return $out;
		}
		$found = false;
		foreach ( $m as $script ) {
			if ( false === stripos( $script[0], 'rank-math-schema' ) ) {
				continue;
			}
			$found = true;
			$data  = json_decode( trim( $script[1] ), true );
			if ( is_array( $data ) ) {
				$out['rankmath'] = array_merge( $out['rankmath'], self::schema_types( $data ) );
			}
		}
		if ( ! $found ) {
			$out['error'] = 'No Rank Math schema on the page (is Rank Math still active, and the page cache clear?).';
			return $out;
		}

		$conv  = self::rankmath_schema( $post, $opts );
		$value = Seoward_Schema_Types::decode( (string) get_post_meta( $post->ID, Seoward_Schema_Types::META, true ) );
		if ( $conv ) {
			$value['type']   = '' !== $conv['type'] ? $conv['type'] : $value['type'];
			$value['custom'] = $conv['nodes'] ? (string) wp_json_encode( $conv['nodes'] ) : '';
		}
		$graph = Seoward_Schema::for_post( $post, Seoward_Resolver::for_post( $post ), (string) wp_json_encode( $value ) );
		if ( ! is_array( $graph ) ) {
			$out['error'] = 'Schema is switched off in SEOWard.';
			return $out;
		}
		$out['seoward']  = self::schema_types( $graph );
		$out['rankmath'] = array_values( array_unique( $out['rankmath'] ) );
		$out['seoward']  = array_values( array_unique( $out['seoward'] ) );
		sort( $out['rankmath'] );
		sort( $out['seoward'] );
		$missing = array_diff( $out['rankmath'], $out['seoward'] );
		// One node where Rank Math prints two: its WebPage plus a ContactPage block is Seoward's ContactPage (a kind of WebPage).
		if ( array_intersect( $out['seoward'], Seoward_Import_Rm_Schema::PAGE_TYPES ) ) {
			$missing = array_diff( $missing, array( 'WebPage' ) );
		}
		// The publisher under a more exact type (a LocalBusiness kind, a Corporation) is still the Organization.
		if ( '#organization' === substr( (string) ( $graph['@graph'][0]['@id'] ?? '' ), -13 ) ) {
			$missing = array_diff( $missing, array( 'Organization' ) );
		}
		$out['missing'] = array_values( $missing );
		$out['extra']   = array_values( array_diff( $out['seoward'], $out['rankmath'] ) );
		$out['ok']      = ! $out['missing'];
		return $out;
	}

	/**
	 * Every @type in JSON-LD, nested ones included.
	 *
	 * @param array $data Decoded JSON-LD.
	 * @return string[]
	 */
	public static function schema_types( array $data ) {
		$types = array();
		array_walk_recursive(
			$data,
			static function ( $value, $key ) use ( &$types ) {
				// A list of types arrives here item by item, under numeric keys: see below.
				if ( '@type' === $key && is_string( $value ) ) {
					$types[] = $value;
				}
			}
		);
		$lists = static function ( $node ) use ( &$lists, &$types ) {
			foreach ( $node as $key => $value ) {
				if ( '@type' === $key && is_array( $value ) ) {
					$types = array_merge( $types, array_filter( $value, 'is_string' ) );
				} elseif ( is_array( $value ) ) {
					$lists( $value );
				}
			}
		};
		$lists( $data );
		return $types;
	}

	/**
	 * A post's Rank Math schema blocks, converted.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $opts fix_urls.
	 * @return array|null Seoward_Import_Rm_Schema::convert() result, or null when the post has none.
	 */
	public static function rankmath_schema( WP_Post $post, array $opts = array() ) {
		$blocks = self::rankmath_blocks( $post->ID );
		if ( ! $blocks ) {
			return null;
		}
		$home  = trailingslashit( home_url() );
		$nodes = Seoward_Schema::site_nodes(); // What Seoward prints on every page: the publisher, then the WebSite.
		$types = array();
		foreach ( Seoward_Schema_Types::all() as $key => $def ) {
			$types[ $key ] = $def['kind'];
		}
		return Seoward_Import_Rm_Schema::convert(
			$blocks,
			array(
				'url'             => (string) get_permalink( $post ),
				'home'            => $home,
				'publisher_id'    => (string) ( $nodes[0]['@id'] ?? $home . '#organization' ),
				'breadcrumbs'     => 'home' !== Seoward_Resolver::post_key( $post ),
				'types'           => $types,
				'publisher_props' => array_keys( $nodes[0] ?? array() ),
				'website_props'   => array_keys( $nodes[1] ?? array() ),
				'fix_urls'        => ! empty( $opts['fix_urls'] ),
			)
		);
	}

	/**
	 * Every `rank_math_schema_*` value of a post, in the order Rank Math saved them
	 * (several blocks of one type share a meta key).
	 *
	 * @param int $post_id Post ID.
	 * @return array[]
	 */
	public static function rankmath_blocks( $post_id ) {
		$blocks = array();
		foreach ( (array) get_post_meta( $post_id ) as $key => $values ) {
			if ( 0 !== strpos( (string) $key, 'rank_math_schema_' ) ) {
				continue;
			}
			foreach ( (array) $values as $value ) {
				$value = self::unserialize( $value );
				if ( is_array( $value ) ) {
					$blocks[] = $value;
				}
			}
		}
		return $blocks;
	}

	/**
	 * Read one item's source data and map it.
	 *
	 * @param string          $source Source key.
	 * @param string          $kind   post or term.
	 * @param WP_Post|WP_Term $object Item.
	 * @param array           $opts   schema, fix_urls (Rank Math).
	 * @return array Seoward_Import_Map result; Rank Math posts with schema also carry `rm_schema`.
	 */
	public static function map( $source, $kind, $object, array $opts = array() ) {
		$key  = 'term' === $kind ? 'tax_' . $object->taxonomy : 'pt_' . $object->post_type;
		$site = self::site_map( $source );
		$ctx  = array( 'noindex' => ! empty( $site['templates'][ $key ]['noindex'] ) );
		$id   = 'term' === $kind ? $object->term_id : $object->ID;

		if ( 'yoast' === $source ) {
			if ( 'term' === $kind ) {
				$all = (array) get_option( 'wpseo_taxonomy_meta', array() );
				return Seoward_Import_Map::yoast_term( (array) ( $all[ $object->taxonomy ][ $id ] ?? array() ), $ctx );
			}
			$titles                 = (array) get_option( 'wpseo_titles', array() );
			$ctx['article_default'] = (string) ( $titles[ 'schema-article-type-' . $object->post_type ] ?? '' );
			return Seoward_Import_Map::yoast_post( self::prefixed_meta( 'post', $id, '_yoast_wpseo_' ), $ctx );
		}
		if ( 'rankmath' === $source ) {
			$schema               = 'post' === $kind && ( ! isset( $opts['schema'] ) || $opts['schema'] );
			$ctx['schema_import'] = $schema;
			$mapped               = Seoward_Import_Map::rankmath_item( self::prefixed_meta( $kind, $id, 'rank_math_' ), $ctx );
			if ( $schema ) {
				$mapped['rm_schema'] = self::rankmath_schema( $object, $opts );
			}
			return $mapped;
		}
		if ( 'seopress' === $source ) {
			return Seoward_Import_Map::seopress_item( self::prefixed_meta( $kind, $id, '_seopress_' ), $ctx );
		}
		if ( 'slimseo' === $source ) {
			$meta = 'term' === $kind ? get_term_meta( $id, 'slim_seo', true ) : get_post_meta( $id, 'slim_seo', true );
			return Seoward_Import_Map::slimseo_item( is_array( $meta ) ? $meta : array(), $ctx );
		}
		if ( 'tsf' === $source ) {
			$tsf                  = (array) get_option( 'autodescription-site-settings', array() );
			$ctx['title_location'] = 'left' === ( $tsf['title_location'] ?? 'right' ) ? 'left' : 'right';
			$ctx['rem_additions']  = ! empty( $tsf['title_rem_additions'] );
			if ( 'term' === $kind ) {
				$data = get_term_meta( $id, 'autodescription-term-settings', true );
				return Seoward_Import_Map::tsf_term( is_array( $data ) ? $data : array(), $ctx );
			}
			$meta = array();
			foreach ( array_merge( self::TSF_KEYS, array( '_primary_term_category' ) ) as $key ) {
				$value = get_post_meta( $id, $key, true );
				if ( '' !== $value && null !== $value ) {
					$meta[ $key ] = $value;
				}
			}
			return Seoward_Import_Map::tsf_post( $meta, $ctx );
		}

		global $wpdb;
		$table = $wpdb->prefix . ( 'term' === $kind ? 'aioseo_terms' : 'aioseo_posts' );
		$col   = 'term' === $kind ? 'term_id' : 'post_id';
		$row   = self::table_exists( $table ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %d', $table, $col, $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO's own table, name from $wpdb.
		return Seoward_Import_Map::aioseo_item( (array) $row, $ctx );
	}

	/**
	 * Every meta value of an item under a prefix, with the prefix removed and values unserialised.
	 *
	 * @param string $kind   post or term.
	 * @param int    $id     Object ID.
	 * @param string $prefix Meta key prefix.
	 * @return array
	 */
	private static function prefixed_meta( $kind, $id, $prefix ) {
		$out = array();
		foreach ( (array) ( 'term' === $kind ? get_term_meta( $id ) : get_post_meta( $id ) ) as $key => $values ) {
			if ( 0 === strpos( (string) $key, $prefix ) && isset( $values[0] ) ) {
				$out[ substr( $key, strlen( $prefix ) ) ] = self::unserialize( $values[0] );
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Site-wide settings (with a review step)
	 * ------------------------------------------------------------------ */

	/**
	 * The source's site settings mapped onto Seoward's (request-cached).
	 *
	 * @param string $source Source key.
	 * @return array Seoward_Import_Map site result.
	 */
	public static function site_map( $source ) {
		if ( isset( self::$site[ $source ] ) ) {
			return self::$site[ $source ];
		}
		$archives = array();
		foreach ( Seoward_Meta::post_types() as $type ) {
			$object = get_post_type_object( $type );
			if ( $object && $object->has_archive ) {
				$archives[] = $type;
			}
		}
		$ctx = array(
			'post_types'     => Seoward_Meta::post_types(),
			'taxonomies'     => Seoward_Meta::taxonomies(),
			'archives'       => $archives,
			'business_types' => Seoward_Schema::BUSINESS_TYPES,
		);

		if ( 'yoast' === $source ) {
			$titles             = (array) get_option( 'wpseo_titles', array() );
			$user               = ! empty( $titles['company_or_person_user_id'] ) ? get_userdata( (int) $titles['company_or_person_user_id'] ) : null;
			$ctx['person_name'] = $user ? $user->display_name : '';
			$map                = Seoward_Import_Map::yoast_site( $titles, (array) get_option( 'wpseo_social', array() ), $ctx );
		} elseif ( 'rankmath' === $source ) {
			$map = Seoward_Import_Map::rankmath_site( (array) get_option( 'rank-math-options-titles', array() ), $ctx );
		} elseif ( 'seopress' === $source ) {
			$map = Seoward_Import_Map::seopress_site( (array) get_option( 'seopress_titles_option_name', array() ), (array) get_option( 'seopress_social_option_name', array() ), $ctx );
		} elseif ( 'tsf' === $source ) {
			$map = Seoward_Import_Map::tsf_site( (array) get_option( 'autodescription-site-settings', array() ), $ctx );
		} elseif ( 'slimseo' === $source ) {
			$map = Seoward_Import_Map::slimseo_site( (array) get_option( 'slim_seo', array() ), $ctx );
		} else {
			$options = json_decode( (string) get_option( 'aioseo_options', '' ), true );
			$dynamic = json_decode( (string) get_option( 'aioseo_options_dynamic', '' ), true );
			$map     = Seoward_Import_Map::aioseo_site( is_array( $options ) ? $options : array(), is_array( $dynamic ) ? $dynamic : array(), $ctx );
		}
		self::$site[ $source ] = $map;
		return $map;
	}

	/**
	 * Every site setting where the source differs from Seoward, for review.
	 *
	 * @param string $source Source key.
	 * @return array List of { id, group, label, current, proposed, note }.
	 */
	public static function site( $source ) {
		$map  = self::site_map( $source );
		$rows = array();
		$add  = static function ( $id, $group, $label, $current, $proposed, $note = '' ) use ( &$rows ) {
			if ( (string) $current !== (string) $proposed ) {
				$rows[] = compact( 'id', 'group', 'label', 'current', 'proposed', 'note' );
			}
		};

		if ( '' !== $map['separator'] ) {
			$ok = in_array( $map['separator'], Seoward_Settings::SEPARATORS, true );
			$add( 'separator', 'general', __( 'Title separator', 'seoward' ), Seoward_Settings::get( 'separator' ), $map['separator'], $ok ? '' : __( 'SEOWard does not offer this separator, so it cannot be imported.', 'seoward' ) );
		}

		$labels = Seoward_Settings::template_keys();
		$parts  = array(
			'title'       => __( 'title', 'seoward' ),
			'description' => __( 'description', 'seoward' ),
			'noindex'     => __( 'search engines', 'seoward' ),
		);
		$vars   = array();
		foreach ( (array) $map['unknown'] as $var => $key ) {
			$vars[ $key ][] = $var;
		}
		foreach ( $map['templates'] as $key => $template ) {
			if ( ! isset( $labels[ $key ] ) ) {
				continue;
			}
			$current = Seoward_Settings::template( $key );
			foreach ( $template as $part => $value ) {
				$note = 'noindex' !== $part && isset( $vars[ $key ] ) ? sprintf(
					/* translators: %s: list of variables. */
					__( 'Not carried over (SEOWard has no token for them): %s', 'seoward' ),
					implode( ', ', $vars[ $key ] )
				) : '';
				if ( 'noindex' === $part ) {
					$add( "templates.{$key}.noindex", 'templates', $labels[ $key ] . ': ' . $parts[ $part ], self::noindex_label( $current['noindex'] ), self::noindex_label( $value ) );
				} elseif ( self::without_page( $current[ $part ] ) !== self::without_page( $value ) ) {
					// Only {page} differs: Seoward's version just adds "Page 2" on later pages, so it is no real change.
					$add( "templates.{$key}.{$part}", 'templates', $labels[ $key ] . ': ' . $parts[ $part ], $current[ $part ], $value, $note );
				}
			}
		}

		$schema = Seoward_Schema::settings();
		$names  = array(
			'type'          => __( 'Who runs the site', 'seoward' ),
			'business_type' => __( 'Business type', 'seoward' ),
			'name'          => __( 'Name', 'seoward' ),
			'logo'          => __( 'Logo', 'seoward' ),
			'email'         => __( 'Email', 'seoward' ),
			'phone'         => __( 'Phone', 'seoward' ),
			'street'        => __( 'Street address', 'seoward' ),
			'locality'      => __( 'Town or city', 'seoward' ),
			'region'        => __( 'Region', 'seoward' ),
			'postcode'      => __( 'Postcode', 'seoward' ),
			'country'       => __( 'Country', 'seoward' ),
			'hours'         => __( 'Opening hours', 'seoward' ),
			'price'         => __( 'Price range', 'seoward' ),
			'same_as'       => __( 'Social profiles', 'seoward' ),
		);
		foreach ( $map['schema'] as $key => $value ) {
			if ( isset( $names[ $key ] ) ) {
				$add( "schema.{$key}", 'schema', $names[ $key ], $schema[ $key ], $value );
			}
		}
		if ( isset( $map['social']['default_image'] ) ) {
			$add( 'social.default_image', 'social', __( 'Default share image', 'seoward' ), Seoward_Social::settings()['default_image'], $map['social']['default_image'] );
		}
		return $rows;
	}

	private static function without_page( $text ) {
		return trim( preg_replace( '/\s+/', ' ', str_replace( '{page}', '', (string) $text ) ) );
	}

	private static function noindex_label( $noindex ) {
		return $noindex ? __( 'Keep out of search results', 'seoward' ) : __( 'Show in search results', 'seoward' );
	}

	/**
	 * Save the chosen site settings.
	 *
	 * @param string   $source Source key.
	 * @param string[] $ids    Row ids from site().
	 * @return array{applied:string[],caches_cleared:string[]}
	 */
	public static function apply_site( $source, array $ids ) {
		$map    = self::site_map( $source );
		$chosen = array();
		foreach ( self::site( $source ) as $row ) {
			$offered = 'separator' !== $row['id'] || in_array( $map['separator'], Seoward_Settings::SEPARATORS, true );
			if ( $offered && in_array( $row['id'], $ids, true ) ) {
				$chosen[] = $row['id'];
			}
		}
		if ( ! $chosen ) {
			return array(
				'applied'        => array(),
				'caches_cleared' => array(),
			);
		}

		$raw = array();
		if ( in_array( 'separator', $chosen, true ) ) {
			$raw['separator'] = $map['separator'];
		}
		$templates = array();
		foreach ( array_keys( Seoward_Settings::template_keys() ) as $key ) {
			$templates[ $key ] = Seoward_Settings::template( $key );
			foreach ( array( 'title', 'description', 'noindex' ) as $part ) {
				if ( in_array( "templates.{$key}.{$part}", $chosen, true ) ) {
					$templates[ $key ][ $part ] = $map['templates'][ $key ][ $part ];
				}
			}
		}
		$raw['templates'] = $templates;

		$schema = Seoward_Schema::settings();
		$touch  = false;
		foreach ( $map['schema'] as $key => $value ) {
			if ( in_array( "schema.{$key}", $chosen, true ) ) {
				$schema[ $key ] = $value;
				$touch          = true;
			}
		}
		if ( $touch ) {
			$raw['schema'] = $schema;
		}
		if ( in_array( 'social.default_image', $chosen, true ) ) {
			$raw['social'] = array( 'default_image' => $map['social']['default_image'] ) + Seoward_Social::settings();
		}

		Seoward_Compat::$flushed = array();
		Seoward_Settings::save( Seoward_Settings::sanitize( $raw ) );
		self::$site = array();
		return array(
			'applied'        => $chosen,
			'caches_cleared' => Seoward_Compat::$flushed,
		);
	}

	/**
	 * Another plugin's stored value, unserialized without ever creating objects
	 * (maybe_unserialize() would build any class named in the data).
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function unserialize( $value ) {
		if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
			return $value;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- objects refused; a broken value reads as nothing.
		$data = @unserialize( trim( $value ), array( 'allowed_classes' => false ) );
		return false === $data && 'b:0;' !== trim( $value ) ? '' : $data;
	}
}
