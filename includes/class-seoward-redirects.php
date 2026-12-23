<?php
/**
 * Redirects: the one custom table in Seoward.
 *
 * `{prefix}seoward_redirects` holds two kinds of row:
 * - redirect: a rule, exact or regex, sending 301, 302, 307, 410 or 451.
 *   Targets are a full URL, a path on this site, or `post:ID` / `term:ID`,
 *   which follow the item to wherever it lives now (slug-change rules use
 *   these, so chains never form).
 * - miss: a 404 from the opt-in log (off by default: a write on every bot
 *   404 is the bloat Seoward avoids), capped at LOG_MAX rows and pruned
 *   after LOG_DAYS. Turning a miss into a redirect updates the row in place.
 *
 * Serving costs nothing on a site without rules: the autoloaded option
 * CACHE says how many exact rules there are (no query when 0) and holds the
 * regex rules, so a request runs at most one indexed query. Rules run on
 * template_redirect (front end only, never wp-admin, the login or REST),
 * before WordPress's own old-slug guess.
 *
 * When a published post, page or term changes address (its slug, its
 * parent, its category in the permalink), a 301 from the old address to
 * `post:ID` / `term:ID` is added for it and its children, unless turned
 * off under Redirects (`slug_redirects`). A rule whose source is the new
 * address of something just saved is dropped, so a page can take back an
 * old address.
 *
 * Stored and served the same way for the screen (Seoward > Redirects), the
 * abilities (list-redirects, update-redirects) and WP-CLI.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Redirects {

	/** Schema version of the table: bump to run dbDelta again. */
	const DB_VERSION = '1';

	const DB_OPTION = 'seoward_redirects_db';

	/** Autoloaded: { exact: count, regex: [ [id, source, target, code], ... ] }. */
	const CACHE = 'seoward_redirects_index';

	/** Most 404s the log keeps, and for how many days. */
	const LOG_MAX  = 1000;
	const LOG_DAYS = 30;

	/** Longest source or target kept. */
	const MAX_LEN = 2000;

	/** Where a rule came from. */
	const ORIGINS = array( 'manual', 'slug', 'import' );

	/** @var array<int,string> Permalinks of posts being saved, before the save. */
	private static $before = array();

	/** @var array<int,string> Term links before an edit. */
	private static $term_before = array();

	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		add_action( 'pre_post_update', array( __CLASS__, 'remember_post' ), 10, 1 );
		// After terms and meta are saved (the block editor sends them after the post),
		// so a new category or main category under %category% addresses counts too.
		add_action( 'wp_after_insert_post', array( __CLASS__, 'post_saved' ), 10, 4 );
		add_action( 'edit_terms', array( __CLASS__, 'remember_term' ), 10, 2 );
		add_action( 'edited_term', array( __CLASS__, 'term_moved' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'published' ), 10, 3 );
		add_action( 'seoward_prune_404', array( __CLASS__, 'prune' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'seoward_redirects';
	}

	/* ---------------------------------------------------------------------
	 * Table
	 * ------------------------------------------------------------------ */

	/** Create or update the table when the plugin is new or its schema changed (updates skip the activation hook). */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(10) NOT NULL DEFAULT 'redirect',
				source varchar(2000) NOT NULL,
				source_key char(32) NOT NULL,
				regex tinyint(1) NOT NULL DEFAULT 0,
				target varchar(2000) NOT NULL DEFAULT '',
				code smallint(3) unsigned NOT NULL DEFAULT 301,
				enabled tinyint(1) NOT NULL DEFAULT 1,
				origin varchar(10) NOT NULL DEFAULT 'manual',
				note varchar(255) NOT NULL DEFAULT '',
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				last_hit datetime DEFAULT NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY source_key (source_key, kind),
				KEY kind (kind, last_hit)
			) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, true );
		self::rebuild_cache();
	}

	/** Drop the table (uninstall with "delete data" ticked). */
	public static function uninstall() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- our own table, dropped on uninstall.
		delete_option( self::DB_OPTION );
		delete_option( self::CACHE );
	}

	/** Refresh the autoloaded summary the front end reads. */
	public static function rebuild_cache() {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table; cached in CACHE.
		$exact = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = 'redirect' AND enabled = 1 AND regex = 0", $table ) );
		$regex = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target, code FROM %i WHERE kind = 'redirect' AND enabled = 1 AND regex = 1 ORDER BY id ASC", $table ), ARRAY_N );
		// phpcs:enable
		update_option(
			self::CACHE,
			array(
				'exact' => $exact,
				'regex' => is_array( $regex ) ? $regex : array(),
			),
			true
		);
	}

	/* ---------------------------------------------------------------------
	 * Serving
	 * ------------------------------------------------------------------ */

	/** Send the visitor on when a rule matches; log the 404 otherwise (when the log is on). */
	public static function serve() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_preview() ) {
			return;
		}
		$cache = get_option( self::CACHE );
		$log   = is_404() && Seoward_Settings::get( 'log_404' );
		if ( ! is_array( $cache ) || ( ! $cache['exact'] && ! $cache['regex'] && ! $log ) ) {
			return;
		}
		// esc_url_raw() keeps percent-encoding (sanitize_text_field() would remove it and break
		// matching) and drops spaces, quotes, < > and control characters; what percent-decoding
		// brings back is cleaned again by Seoward_Redirect_Rules::plain() before it is compared or logged.
		$uri     = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$query   = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$request = Seoward_Redirect_Rules::normalise( $uri, self::home_path() );
		if ( '' === $request ) {
			return;
		}

		$rule = self::match( $request, $cache, Seoward_Redirect_Rules::raw_path( $uri, self::home_path() ) );
		if ( $rule ) {
			self::send( $rule, $request, $query );
			return;
		}
		if ( $log ) {
			self::log_miss( $request );
		}
	}

	/**
	 * The rule a request matches: an exact one (with its query string first), else the first regex.
	 *
	 * @param string $request normalise()d request.
	 * @param array  $cache   CACHE value.
	 * @param string $raw     The request as typed (raw_path()), for pattern rules; default $request.
	 * @return array|null { id, source, target, code, regex } with the target resolved for regex rules.
	 */
	public static function match( $request, array $cache, $raw = '' ) {
		global $wpdb;
		if ( $cache['exact'] ) {
			$path = explode( '?', $request, 2 )[0];
			$keys = array_unique( array( md5( $request ), md5( $path ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target, code FROM %i WHERE source_key IN ( %s, %s ) AND kind = 'redirect' AND enabled = 1 AND regex = 0", self::table(), $keys[0], $keys[1] ?? $keys[0] ), ARRAY_A );
			if ( $rows ) {
				usort(
					$rows,
					static function ( $a, $b ) {
						return strlen( $b['source'] ) <=> strlen( $a['source'] ); // The one naming the query string wins.
					}
				);
				foreach ( $rows as $row ) {
					if ( $row['source'] === $request || $row['source'] === $path ) {
						return $row + array( 'regex' => 0 );
					}
				}
			}
		}
		foreach ( $cache['regex'] as $rule ) {
			$target = Seoward_Redirect_Rules::regex_target( $rule[1], $rule[2], '' !== $raw ? $raw : $request );
			if ( null !== $target ) {
				return array(
					'id'     => $rule[0],
					'source' => $rule[1],
					'target' => $target,
					'code'   => $rule[3],
					'regex'  => 1,
				);
			}
		}
		return null;
	}

	/**
	 * Answer with a rule: redirect, or 410/451 with the theme's 404 page.
	 *
	 * @param array  $rule    From match().
	 * @param string $request normalise()d request.
	 * @param string $query   Raw query string of the request.
	 */
	private static function send( array $rule, $request, $query ) {
		global $wp_query;
		$code = (int) $rule['code'];
		if ( ! in_array( $code, Seoward_Redirect_Rules::MOVES, true ) ) {
			self::hit( (int) $rule['id'] );
			$wp_query->set_404();
			// Gone means gone: WordPress must not turn it into a 301 by guessing a similar page.
			remove_action( 'template_redirect', 'redirect_canonical' );
			remove_action( 'template_redirect', 'wp_old_slug_redirect' );
			status_header( $code );
			nocache_headers();
			return; // WordPress goes on to show the theme's 404 template with this status.
		}
		$target = self::resolve_target( $rule['target'] );
		if ( '' === $target || Seoward_Redirect_Rules::loops( $request, $target, self::home_path(), self::home_host() ) ) {
			return; // Gone item or a rule pointing at itself: let WordPress answer.
		}
		self::hit( (int) $rule['id'] );
		$target = Seoward_Redirect_Rules::pass_query( $target, $rule['source'], $query );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- rules may send visitors to other sites on purpose.
		wp_redirect( $target, $code, 'SEOWard' );
		exit;
	}

	/**
	 * A stored target as an address: post:ID and term:ID follow the item.
	 *
	 * @param string $target Stored target.
	 * @return string '' when the item is gone or unpublished.
	 */
	public static function resolve_target( $target ) {
		$target = trim( (string) $target );
		if ( preg_match( '/^(post|term):(\d+)$/', $target, $m ) ) {
			if ( 'post' === $m[1] ) {
				$post = get_post( (int) $m[2] );
				return $post && 'publish' === $post->post_status ? (string) get_permalink( $post ) : '';
			}
			$term = get_term( (int) $m[2] );
			$link = $term && ! is_wp_error( $term ) ? get_term_link( $term ) : '';
			return is_string( $link ) ? $link : '';
		}
		if ( '' !== $target && '/' === $target[0] && ( ! isset( $target[1] ) || '/' !== $target[1] ) ) {
			return home_url( $target );
		}
		return $target;
	}

	/** @param int $id Rule ID. */
	private static function hit( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', self::table(), current_time( 'mysql', true ), $id ) );
	}

	/**
	 * Count a 404 (opt-in log). New addresses are only added while the log has room.
	 *
	 * @param string $request normalise()d request.
	 */
	private static function log_miss( $request ) {
		global $wpdb;
		$table = self::table();
		$key   = md5( $request );
		$now   = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_hit = %s WHERE source_key = %s AND kind = 'miss'", $table, $now, $key ) );
		if ( ! $done && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = 'miss'", $table ) ) < self::LOG_MAX ) {
			$wpdb->insert(
				$table,
				array(
					'kind'       => 'miss',
					'source'     => mb_substr( Seoward_Redirect_Rules::plain( $request ), 0, self::MAX_LEN ), // Already plain(); again here, where it is stored.
					'source_key' => $key,
					'code'       => 404,
					'origin'     => 'manual',
					'hits'       => 1,
					'last_hit'   => $now,
					'created'    => $now,
				)
			);
		}
		// phpcs:enable
		if ( ! wp_next_scheduled( 'seoward_prune_404' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'seoward_prune_404' );
		}
	}

	/** Drop 404s not seen for LOG_DAYS (daily, only while the log is in use). */
	public static function prune() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE kind = 'miss' AND last_hit < %s", self::table(), gmdate( 'Y-m-d H:i:s', time() - self::LOG_DAYS * DAY_IN_SECONDS ) ) );
		if ( ! Seoward_Settings::get( 'log_404' ) ) {
			wp_clear_scheduled_hook( 'seoward_prune_404' );
		}
	}

	/** Empty the 404 log. */
	public static function clear_log() {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE kind = 'miss'", self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
	}

	/* ---------------------------------------------------------------------
	 * Rules
	 * ------------------------------------------------------------------ */

	/**
	 * A rule as typed, sanitized field by field: every way in (the Redirects screen,
	 * abilities, WP-CLI, imports) goes through here before clean() validates it.
	 * Exact sources and targets keep their percent-encoding; markup and control
	 * characters go. Patterns keep regex syntax and are checked by plain_pattern().
	 *
	 * @param array $raw Rule fields, unslashed.
	 * @return array { id, source, target, code, regex, enabled, note, origin }
	 */
	public static function sanitize_input( array $raw ) {
		$regex  = ! empty( $raw['regex'] );
		$source = is_scalar( $raw['source'] ?? null ) ? trim( (string) $raw['source'] ) : '';
		$target = is_scalar( $raw['target'] ?? null ) ? trim( (string) $raw['target'] ) : '';
		$source = $regex ? Seoward_Redirect_Rules::clean_pattern( $source ) : esc_url_raw( self::as_path( $source ) );
		if ( preg_match( '#^(/|https?://)#i', $target ) ) {
			$target = esc_url_raw( $target );
		} elseif ( ! preg_match( '/^(post|term):\d+$/', $target ) ) {
			$target = sanitize_text_field( $target ); // Not an address: clean() refuses it.
		}
		return array(
			'id'      => absint( $raw['id'] ?? 0 ),
			'source'  => $source,
			'target'  => $target,
			'code'    => absint( $raw['code'] ?? 301 ),
			'regex'   => $regex,
			'enabled' => ! isset( $raw['enabled'] ) || (bool) $raw['enabled'],
			'note'    => sanitize_text_field( is_scalar( $raw['note'] ?? null ) ? (string) $raw['note'] : '' ),
			'origin'  => sanitize_key( is_scalar( $raw['origin'] ?? null ) ? (string) $raw['origin'] : '' ),
		);
	}

	/**
	 * A typed source as an address esc_url_raw() reads as a path: "old-page" becomes
	 * "/old-page" (esc_url_raw() would take it for a host); full addresses stay.
	 *
	 * @param string $source Exact source as typed.
	 * @return string
	 */
	public static function as_path( $source ) {
		$source = trim( (string) $source );
		return '' === $source || preg_match( '#^(/|https?://)#i', $source ) ? $source : '/' . $source;
	}

	/**
	 * Check and clean a rule before it is stored.
	 *
	 * @param array $raw source, target, code, regex, enabled, note, origin.
	 * @return array|WP_Error Columns to store.
	 */
	public static function clean( array $raw ) {
		$raw    = self::sanitize_input( $raw );
		$regex  = $raw['regex'];
		$code   = $raw['code'];
		$source = $raw['source'];
		$target = $raw['target'];

		if ( ! in_array( $code, Seoward_Redirect_Rules::CODES, true ) ) {
			return new WP_Error( 'seoward_redirect_code', __( 'The type must be 301, 302, 307, 410 or 451.', 'seoward' ) );
		}
		if ( $regex ) {
			if ( ! Seoward_Redirect_Rules::plain_pattern( $source ) ) {
				return new WP_Error( 'seoward_redirect_markup', __( 'The pattern cannot contain double quotes, HTML or named groups: use < and > only in (?<= (?<! and (?>, and $1, $2 in the new address.', 'seoward' ) );
			}
			if ( ! Seoward_Redirect_Rules::valid_regex( $source ) ) {
				return new WP_Error( 'seoward_redirect_regex', __( 'The pattern is not a valid regular expression.', 'seoward' ) );
			}
		} else {
			$source = Seoward_Redirect_Rules::normalise( $source, self::home_path(), self::home_host() );
			if ( '' === $source ) {
				return new WP_Error( 'seoward_redirect_source', __( 'The old address must be a path on this site, such as /old-page.', 'seoward' ) );
			}
			if ( '/' === $source ) {
				return new WP_Error( 'seoward_redirect_home', __( 'The home page cannot be redirected here: every visitor would be sent away.', 'seoward' ) );
			}
		}
		if ( in_array( $code, Seoward_Redirect_Rules::MOVES, true ) ) {
			if ( preg_match( '/^(post|term):\d+$/', $target ) ) {
				if ( '' === self::resolve_target( $target ) ) {
					return new WP_Error( 'seoward_redirect_item', __( 'The page the redirect points to is not published.', 'seoward' ) );
				}
			} elseif ( '' !== $target && '/' === $target[0] && '/' !== ( $target[1] ?? '' ) ) {
				$target = '/' . ltrim( esc_url_raw( $target ), '/' ); // Keeps %20 and $1, drops markup; "/" (the home page) is a valid target.
			} else {
				$target = Seoward_Schema::clean_url( $target ); // http(s), a real host, no spaces.
				if ( '' === $target ) {
					return new WP_Error( 'seoward_redirect_target', __( 'The new address must be a full address (https://...) or a path on this site (/new-page).', 'seoward' ) );
				}
			}
			if ( ! $regex && Seoward_Redirect_Rules::loops( $source, self::resolve_target( $target ), self::home_path(), self::home_host() ) ) {
				return new WP_Error( 'seoward_redirect_loop', __( 'The new address is the same as the old one.', 'seoward' ) );
			}
		} else {
			$target = '';
		}

		return array(
			'source'     => mb_substr( $source, 0, self::MAX_LEN ),
			'source_key' => md5( $regex ? 'regex:' . $source : $source ),
			'regex'      => $regex ? 1 : 0,
			'target'     => mb_substr( $target, 0, self::MAX_LEN ),
			'code'       => $code,
			'enabled'    => $raw['enabled'] ? 1 : 0,
			'note'       => mb_substr( $raw['note'], 0, 255 ),
			'origin'     => in_array( $raw['origin'] ?? '', self::ORIGINS, true ) ? $raw['origin'] : 'manual',
		);
	}

	/**
	 * Add or change a rule. A rule for a source that already has one replaces it.
	 *
	 * @param array $raw Rule fields; `id` to change that rule (or turn a logged 404 into a redirect).
	 * @return array|WP_Error The stored rule.
	 */
	public static function save( array $raw ) {
		global $wpdb;
		$clean = self::clean( $raw );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$table = self::table();
		$id    = (int) ( $raw['id'] ?? 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$same = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE source_key = %s AND kind = 'redirect' AND id <> %d", $table, $clean['source_key'], $id ) );
		if ( $same ) {
			if ( $id ) {
				$wpdb->delete( $table, array( 'id' => $same ) ); // The edited rule takes over that source.
			} else {
				$id = $same;
			}
		}
		$clean['kind'] = 'redirect';
		if ( $id && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE id = %d", $table, $id ) ) ) {
			$wpdb->update( $table, $clean, array( 'id' => $id ) );
		} else {
			$clean['created'] = current_time( 'mysql', true );
			$wpdb->insert( $table, $clean );
			$id = (int) $wpdb->insert_id;
		}
		// A logged 404 for this address is answered now.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE kind = 'miss' AND source_key = %s", $table, md5( $clean['source'] ) ) );
		// phpcs:enable
		self::rebuild_cache();
		Seoward_Compat::flush_cache();
		return self::get( $id );
	}

	/**
	 * @param int[] $ids Rule or log IDs.
	 * @return int How many were deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- our own table; one %d per ID.
		$done = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::table() ), $ids ) ) );
		self::rebuild_cache();
		Seoward_Compat::flush_cache();
		return $done;
	}

	/**
	 * @param int $id Row ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * Rows for the screen and the abilities.
	 *
	 * @param array $args kind (redirect|miss), search, page, per_page, origin.
	 * @return array { items, total, page, pages }
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$kind     = 'miss' === ( $args['kind'] ?? '' ) ? 'miss' : 'redirect';
		$per_page = min( 200, max( 1, (int) ( $args['per_page'] ?? 50 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		// Every filter is always in the query, switched off by an empty value, so the SQL is one fixed string.
		$search = ! empty( $args['search'] ) ? '%' . $wpdb->esc_like( (string) $args['search'] ) . '%' : '';
		$origin = ! empty( $args['origin'] ) && in_array( $args['origin'], self::ORIGINS, true ) ? (string) $args['origin'] : '';
		$table  = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- our own table.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = %s AND ( %s = '' OR source LIKE %s OR target LIKE %s OR note LIKE %s ) AND ( %s = '' OR origin = %s )", $table, $kind, $search, $search, $search, $search, $origin, $origin ) );
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		$page  = min( $page, $pages );
		$skip  = ( $page - 1 ) * $per_page;
		$rows  = 'miss' === $kind
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind = %s AND ( %s = '' OR source LIKE %s OR target LIKE %s OR note LIKE %s ) AND ( %s = '' OR origin = %s ) ORDER BY hits DESC, last_hit DESC LIMIT %d OFFSET %d", $table, $kind, $search, $search, $search, $search, $origin, $origin, $per_page, $skip ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind = %s AND ( %s = '' OR source LIKE %s OR target LIKE %s OR note LIKE %s ) AND ( %s = '' OR origin = %s ) ORDER BY id DESC LIMIT %d OFFSET %d", $table, $kind, $search, $search, $search, $search, $origin, $origin, $per_page, $skip ), ARRAY_A );
		// phpcs:enable
		return array(
			'items'    => array_map( array( __CLASS__, 'shape' ), (array) $rows ),
			'total'    => $total,
			'page'     => $page,
			'pages'    => $pages,
			'per_page' => $per_page,
		);
	}

	/** Counts for the screen tabs and the overview. */
	public static function counts() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, COUNT(*) AS n FROM %i GROUP BY kind', self::table() ), OBJECT_K );
		return array(
			'redirects' => isset( $rows['redirect'] ) ? (int) $rows['redirect']->n : 0,
			'misses'    => isset( $rows['miss'] ) ? (int) $rows['miss']->n : 0,
		);
	}

	/**
	 * A row as the screen and the abilities show it.
	 *
	 * @param array $row Table row.
	 * @return array
	 */
	private static function shape( array $row ) {
		$moves = in_array( (int) $row['code'], Seoward_Redirect_Rules::MOVES, true );
		$out   = array(
			'id'       => (int) $row['id'],
			'kind'     => $row['kind'],
			'source'   => $row['source'],
			'regex'    => (bool) $row['regex'],
			'code'     => (int) $row['code'],
			'hits'     => (int) $row['hits'],
			'last_hit' => self::utc( $row['last_hit'] ),
		);
		if ( 'redirect' === $row['kind'] ) {
			$out += array(
				'target'      => $row['target'],
				'goes_to'     => $moves ? self::resolve_target( $row['target'] ) : '',
				'enabled'     => (bool) $row['enabled'],
				'origin'      => $row['origin'],
				'note'        => $row['note'],
				'created'     => self::utc( $row['created'] ),
				'source_url'  => $row['regex'] ? '' : home_url( $row['source'] ),
			);
			if ( $moves && '' === $out['goes_to'] ) {
				$out['problem'] = __( 'The page it points to is no longer published, so this redirect is skipped.', 'seoward' );
			}
		} else {
			$out['source_url'] = home_url( $row['source'] );
		}
		return $out;
	}

	/** A stored UTC time as ISO 8601 (null when empty). */
	private static function utc( $mysql ) {
		return $mysql ? gmdate( 'c', (int) strtotime( $mysql . ' UTC' ) ) : null;
	}

	/* ---------------------------------------------------------------------
	 * Address changes
	 * ------------------------------------------------------------------ */

	/** @param int $post_id Post ID. */
	public static function remember_post( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status && self::covered( $post ) ) {
			self::$before[ $post_id ] = (string) get_permalink( $post );
			foreach ( self::descendants( $post ) as $child ) {
				self::$before[ $child ] = (string) get_permalink( $child );
			}
		}
	}

	/**
	 * A published post was saved: if it (or its children) moved, redirect the old addresses.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post      $post    Post after.
	 * @param bool         $update  Whether an existing post was updated.
	 * @param WP_Post|null $before  Post before.
	 */
	public static function post_saved( $post_id, $post, $update, $before ) {
		if ( $update && $post instanceof WP_Post ) {
			self::post_moved( (int) $post_id, $post, $before );
		}
	}

	/**
	 * @param int          $post_id Post ID.
	 * @param WP_Post      $after   Post after.
	 * @param WP_Post|null $before  Post before.
	 */
	public static function post_moved( $post_id, $after, $before ) {
		if ( ! isset( self::$before[ $post_id ] ) ) {
			return;
		}
		$old = self::$before;
		unset( self::$before[ $post_id ] );
		if ( 'publish' !== $after->post_status || ! Seoward_Settings::get( 'slug_redirects' ) ) {
			return;
		}
		$changed = false;
		foreach ( array_merge( array( $post_id ), self::descendants( $after ) ) as $id ) {
			if ( empty( $old[ $id ] ) ) {
				continue;
			}
			$now = (string) get_permalink( $id );
			if ( '' !== $now && self::path( $old[ $id ] ) !== self::path( $now ) ) {
				$changed = self::auto_rule( $old[ $id ], 'post:' . $id ) || $changed;
			}
			unset( self::$before[ $id ] );
		}
		if ( $changed ) {
			self::rebuild_cache();
		}
	}

	/**
	 * Something was published or saved at an address an older slug rule
	 * still claims: drop that rule so the new page shows.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function published( $new, $old, $post ) {
		if ( 'publish' !== $new || ! self::covered( $post ) ) {
			return;
		}
		self::release( (string) get_permalink( $post ) );
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function remember_term( $term_id, $taxonomy ) {
		if ( ! in_array( $taxonomy, Seoward_Meta::taxonomies(), true ) ) {
			return;
		}
		foreach ( array_merge( array( (int) $term_id ), is_taxonomy_hierarchical( $taxonomy ) ? array_map( 'intval', (array) get_term_children( $term_id, $taxonomy ) ) : array() ) as $id ) {
			$link = get_term_link( $id, $taxonomy );
			if ( is_string( $link ) ) {
				self::$term_before[ $id ] = $link;
			}
		}
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function term_moved( $term_id, $tt_id, $taxonomy ) {
		if ( ! isset( self::$term_before[ $term_id ] ) ) {
			return;
		}
		$old               = self::$term_before;
		self::$term_before = array();
		if ( ! Seoward_Settings::get( 'slug_redirects' ) ) {
			return;
		}
		clean_term_cache( $term_id, $taxonomy );
		$changed = false;
		foreach ( $old as $id => $link ) {
			$now = get_term_link( (int) $id, $taxonomy );
			if ( is_string( $now ) && self::path( $link ) !== self::path( $now ) ) {
				$changed = self::auto_rule( $link, 'term:' . $id ) || $changed;
				self::release( $now );
			}
		}
		if ( $changed ) {
			self::rebuild_cache();
		}
	}

	/**
	 * Store an address-change rule; drop any rule that claims the item's new address.
	 *
	 * @param string $old    Old address.
	 * @param string $target post:ID or term:ID.
	 * @return bool Whether a rule was stored.
	 */
	private static function auto_rule( $old, $target ) {
		self::release( self::resolve_target( $target ) );
		$rule = self::clean(
			array(
				'source' => $old,
				'target' => $target,
				'code'   => 301,
				'origin' => 'slug',
				'note'   => __( 'Address changed', 'seoward' ),
			)
		);
		if ( is_wp_error( $rule ) ) {
			return false;
		}
		// The old address still shows another published item (a page and a post
		// can share a slug): redirecting it would take that item's address away.
		$there = url_to_postid( $old );
		if ( $there && 'post:' . $there !== $target && 'publish' === get_post_status( $there ) ) {
			return false;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$have = $wpdb->get_row( $wpdb->prepare( "SELECT id, origin FROM %i WHERE source_key = %s AND kind = 'redirect'", $table, $rule['source_key'] ), ARRAY_A );
		if ( $have && 'slug' !== $have['origin'] ) {
			// phpcs:enable
			return false; // A rule someone wrote or imported for this address stays as it is.
		}
		$have = $have ? (int) $have['id'] : 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $have ) {
			$wpdb->update( $table, $rule, array( 'id' => $have ) );
		} else {
			$wpdb->insert( $table, $rule + array( 'kind' => 'redirect', 'created' => current_time( 'mysql', true ) ) );
		}
		// phpcs:enable
		return true;
	}

	/**
	 * Drop address-change rules (never hand-made ones) whose source is now a live page.
	 *
	 * @param string $url The page's address.
	 */
	private static function release( $url ) {
		global $wpdb;
		$source = Seoward_Redirect_Rules::normalise( $url, self::home_path(), self::home_host() );
		if ( '' === $source || '/' === $source ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		if ( $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source_key = %s AND kind = 'redirect' AND origin = 'slug'", self::table(), md5( $source ) ) ) ) {
			self::rebuild_cache();
		}
	}

	/** Whether Seoward looks after this post's address. */
	private static function covered( WP_Post $post ) {
		return 'attachment' !== $post->post_type && in_array( $post->post_type, Seoward_Meta::post_types(), true ) && ! wp_is_post_revision( $post );
	}

	/**
	 * Published children of a hierarchical post (their addresses move with it).
	 *
	 * @param WP_Post $post Post.
	 * @return int[]
	 */
	private static function descendants( WP_Post $post ) {
		if ( ! is_post_type_hierarchical( $post->post_type ) ) {
			return array();
		}
		$children = get_pages(
			array(
				'child_of'    => $post->ID,
				'post_type'   => $post->post_type,
				'post_status' => 'publish',
			)
		);
		return array_slice( array_map( 'intval', wp_list_pluck( (array) $children, 'ID' ) ), 0, 200 );
	}

	/** The comparable form of an address on this site. */
	private static function path( $url ) {
		return Seoward_Redirect_Rules::normalise( $url, self::home_path(), self::home_host() );
	}

	public static function home_path() {
		return (string) wp_parse_url( home_url(), PHP_URL_PATH );
	}

	public static function home_host() {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/* ---------------------------------------------------------------------
	 * Import from other plugins
	 * ------------------------------------------------------------------ */

	/** Plugins whose redirects can be copied, by key. */
	public static function import_sources() {
		return array(
			'redirection' => 'Redirection',
			'rankmath'    => 'Rank Math',
			'yoast'       => 'Yoast SEO Premium',
		);
	}

	/**
	 * How many redirects each source holds (0 when it has none or is not installed).
	 *
	 * @return array<string,int>
	 */
	public static function import_counts() {
		$out = array();
		foreach ( array_keys( self::import_sources() ) as $source ) {
			$out[ $source ] = count( self::read_source( $source ) );
		}
		return $out;
	}

	/**
	 * Copy another plugin's redirects (read-only towards it). Rules for a source
	 * Seoward already has are kept unless overwrite is set.
	 *
	 * @param string $source  Key from import_sources().
	 * @param bool   $dry_run Count only.
	 * @param bool   $overwrite Replace rules Seoward already has for the same address.
	 * @return array { found, added, replaced, kept, skipped: [ { source, reason } ] }
	 */
	public static function import( $source, $dry_run = true, $overwrite = false ) {
		global $wpdb;
		$out = array(
			'found'    => 0,
			'added'    => 0,
			'replaced' => 0,
			'kept'     => 0,
			'skipped'  => array(),
		);
		foreach ( self::read_source( $source ) as $rule ) {
			++$out['found'];
			if ( isset( $rule['skip'] ) ) {
				$out['skipped'][] = array(
					'source' => $rule['source'],
					'reason' => $rule['skip'],
				);
				continue;
			}
			$clean = self::clean( $rule + array( 'origin' => 'import' ) );
			if ( is_wp_error( $clean ) ) {
				$out['skipped'][] = array(
					'source' => $rule['source'],
					'reason' => $clean->get_error_message(),
				);
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
			$have = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE source_key = %s AND kind = 'redirect'", self::table(), $clean['source_key'] ) );
			if ( $have && ! $overwrite ) {
				++$out['kept'];
				continue;
			}
			++$out[ $have ? 'replaced' : 'added' ];
			if ( ! $dry_run ) {
				if ( $have ) {
					$wpdb->update( self::table(), $clean, array( 'id' => $have ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				} else {
					$wpdb->insert( self::table(), $clean + array( 'kind' => 'redirect', 'created' => current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			}
		}
		$out['skipped'] = array_slice( $out['skipped'], 0, 50 );
		if ( ! $dry_run ) {
			self::rebuild_cache();
			Seoward_Compat::flush_cache();
		}
		return $out;
	}

	/**
	 * A source plugin's rules as raw Seoward rules (source, target, code, regex, enabled, note),
	 * or { source, skip } for ones Seoward cannot express.
	 *
	 * @param string $source Source key.
	 * @return array[]
	 */
	private static function read_source( $source ) {
		global $wpdb;
		$rules = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only queries on other plugins' tables.
		if ( 'redirection' === $source ) {
			$table = $wpdb->prefix . 'redirection_items';
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return array();
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, regex, action_type, action_code, action_data, match_type, status, title FROM %i ORDER BY position ASC, id ASC", $table ), ARRAY_A ) as $row ) {
				$rule = array(
					'source'  => (string) $row['url'],
					'regex'   => (int) $row['regex'],
					'code'    => (int) $row['action_code'],
					'enabled' => 'enabled' === $row['status'],
					'note'    => (string) $row['title'],
				);
				if ( 'url' !== $row['match_type'] ) {
					$rule['skip'] = sprintf( 'Matches on %s, which SEOWard does not do.', $row['match_type'] );
				} elseif ( 'url' === $row['action_type'] ) {
					$rule['target'] = (string) $row['action_data'];
				} elseif ( 'error' !== $row['action_type'] ) {
					$rule['skip'] = sprintf( 'Action "%s" has no SEOWard equivalent.', $row['action_type'] );
				} elseif ( 404 === $rule['code'] ) {
					$rule['skip'] = 'A 404 rule: WordPress already answers 404 for missing pages.';
				}
				$rules[] = $rule;
			}
		} elseif ( 'rankmath' === $source ) {
			$table = $wpdb->prefix . 'rank_math_redirections';
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return array();
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT sources, url_to, header_code, status FROM %i WHERE status IN ( 'active', 'inactive' ) ORDER BY id ASC", $table ), ARRAY_A ) as $row ) {
				$sources = Seoward_Import::unserialize( $row['sources'] );
				foreach ( is_array( $sources ) ? $sources : array() as $src ) {
					$pattern = is_array( $src ) ? (string) ( $src['pattern'] ?? '' ) : '';
					$parsed  = Seoward_Redirect_Rules::from_rankmath( $pattern, is_array( $src ) ? (string) ( $src['comparison'] ?? 'exact' ) : 'exact' );
					$rule    = array(
						'source'  => $parsed ? $parsed[0] : $pattern,
						'regex'   => $parsed ? (int) $parsed[1] : 0,
						'target'  => (string) $row['url_to'],
						'code'    => (int) $row['header_code'],
						'enabled' => 'active' === $row['status'],
					);
					if ( ! $parsed ) {
						$rule['skip'] = 'A match type SEOWard cannot express.';
					}
					$rules[] = $rule;
				}
			}
		} elseif ( 'yoast' === $source ) {
			foreach ( array( 'wpseo-premium-redirects-base' ) as $option ) {
				foreach ( (array) get_option( $option, array() ) as $row ) {
					if ( ! is_array( $row ) || ! isset( $row['origin'] ) ) {
						continue;
					}
					$rules[] = array(
						'source' => (string) $row['origin'],
						'regex'  => 'regex' === ( $row['format'] ?? 'plain' ) ? 1 : 0,
						'target' => (string) ( $row['url'] ?? '' ),
						'code'   => (int) ( $row['type'] ?? 301 ),
					);
				}
			}
		}
		// phpcs:enable
		foreach ( $rules as &$rule ) {
			// Redirection and Rank Math store 308 and 451 too; 308 behaves like 301 for visitors and search engines.
			if ( 308 === ( $rule['code'] ?? 0 ) ) {
				$rule['code'] = 301;
			}
			// Yoast and Rank Math match paths without the leading slash; Seoward's start with one.
			if ( 'redirection' !== $source && ! empty( $rule['regex'] ) && ! isset( $rule['skip'] ) ) {
				$rule['source'] = Seoward_Redirect_Rules::slash_regex( $rule['source'] );
			}
		}
		unset( $rule );
		return $rules;
	}
}
