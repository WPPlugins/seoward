<?php
/**
 * Listing pages, posts and terms with what they print: the engine behind the
 * Bulk editor screen, the SEO column on core's lists and the list-items
 * ability, so all three flag the same problems the same way.
 *
 * Flags that compare items with each other (duplicate titles and
 * descriptions) and filters that need every item resolved read one site-wide
 * index, built on demand, kept for an hour and dropped whenever anything that
 * changes a title or description is saved.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Items {

	/** Most items one list call returns. */
	const PER_PAGE_MAX = 100;

	/** Most posts (and, separately, terms) the index and the resolving filters look through. */
	const SCAN_MAX = 2000;

	/** Search results show about this many characters. */
	const TITLE_MAX       = 60;
	const DESCRIPTION_MAX = 160;

	/** Transient holding the index. */
	const CACHE = 'seoward_items_index';

	/** Filters and what they find. */
	const FILTERS = array( 'all', 'issues', 'missing_description', 'duplicate_title', 'duplicate_description', 'long_title', 'long_description', 'placeholder_text', 'noindex', 'default_title', 'default_description', 'custom' );

	/** Flags that count as problems (the `issues` filter). */
	const ISSUES = array( 'missing_description', 'duplicate_title', 'duplicate_description', 'long_title', 'long_description', 'placeholder_text' );

	/** Post statuses an editor can list ('inherit': attachment pages). */
	const STATUSES = array( 'publish', 'inherit', 'draft', 'pending', 'future', 'private' );

	/** Statuses that are live on the site. */
	const LIVE = array( 'publish', 'inherit' );

	public static function hooks() {
		$drop = array( __CLASS__, 'forget' );
		add_action( 'save_post', array( __CLASS__, 'post_saved' ) );
		foreach ( array( 'deleted_post', 'transition_post_status', 'created_term', 'edited_term', 'delete_term', 'update_option_seoward_settings', 'add_option_seoward_settings', 'update_option_blogname', 'update_option_blogdescription', 'update_option_page_on_front', 'update_option_show_on_front', 'update_option_date_format', 'profile_update' ) as $hook ) {
			add_action( $hook, $drop );
		}
		foreach ( array( 'added', 'updated', 'deleted' ) as $verb ) {
			add_action( "{$verb}_post_meta", array( __CLASS__, 'meta_changed' ), 10, 3 );
			add_action( "{$verb}_term_meta", array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
	}

	/**
	 * A post was saved: autosaves and revisions change nothing anyone sees.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function post_saved( $post_id ) {
		if ( ! wp_is_post_revision( $post_id ) && ! wp_is_post_autosave( $post_id ) && in_array( get_post_type( $post_id ), Seoward_Meta::post_types(), true ) ) {
			self::forget();
		}
	}

	/**
	 * Which post types and taxonomies are covered, as a short key stored with
	 * the caches. Types are registered again on every request, so a change
	 * (a plugin adding a type) is noticed when a cache is read, not by
	 * dropping the caches on every registration.
	 *
	 * @return string
	 */
	public static function shape() {
		return md5( SEOWARD_VERSION . '|' . implode( ',', Seoward_Meta::post_types() ) . '|' . implode( ',', Seoward_Meta::taxonomies() ) );
	}

	/** Drop the index (the next listing rebuilds it) and llms.txt, which changes on the same events. */
	public static function forget() {
		delete_transient( self::CACHE );
		Seoward_Llms::forget();
	}

	/**
	 * Our fields and the Bricks page settings and content feed titles and descriptions.
	 *
	 * @param mixed  $meta_ids  Meta ID(s).
	 * @param int    $object_id Object ID.
	 * @param string $meta_key  Meta key.
	 */
	public static function meta_changed( $meta_ids, $object_id, $meta_key ) {
		if ( 0 === strpos( (string) $meta_key, Seoward_Meta::PREFIX ) || 0 === strpos( (string) $meta_key, '_bricks_page_' ) || '_bricks_editor_mode' === $meta_key ) {
			self::forget();
		}
	}

	/* ---------------------------------------------------------------------
	 * Items
	 * ------------------------------------------------------------------ */

	/**
	 * The item an input names: array( 'post'|'term', WP_Post|WP_Term ).
	 *
	 * @param array $input Input with post_id, term_id (+ taxonomy) or url.
	 * @return array|WP_Error
	 */
	public static function target( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( ! empty( $input['term_id'] ) ) {
			$term = get_term( (int) $input['term_id'], isset( $input['taxonomy'] ) ? sanitize_key( (string) $input['taxonomy'] ) : '' );
			if ( ! $term instanceof WP_Term ) {
				return new WP_Error( 'seoward_no_term', sprintf( 'No term with ID %d.', (int) $input['term_id'] ) );
			}
			if ( ! in_array( $term->taxonomy, Seoward_Meta::taxonomies(), true ) ) {
				return new WP_Error( 'seoward_not_covered', sprintf( 'SEOWard does not cover the "%s" taxonomy.', $term->taxonomy ) );
			}
			return array( 'term', $term );
		}

		$id = ! empty( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		if ( ! $id && ! empty( $input['url'] ) ) {
			$url = esc_url_raw( (string) $input['url'] );
			$id  = url_to_postid( $url );
			if ( ! $id && untrailingslashit( $url ) === untrailingslashit( home_url() ) && 'page' === get_option( 'show_on_front' ) ) {
				$id = (int) get_option( 'page_on_front' );
			}
			if ( ! $id ) {
				return new WP_Error( 'seoward_no_url', 'That URL is not a single post or page on this site. Home pages showing latest posts and listing pages use templates (seoward/get-templates); categories and tags take term_id.' );
			}
		}
		if ( ! $id ) {
			return new WP_Error( 'seoward_no_target', 'Name the item with post_id, term_id or url.' );
		}
		$post = get_post( $id );
		if ( ! $post ) {
			return new WP_Error( 'seoward_no_post', sprintf( 'No post with ID %d.', $id ) );
		}
		if ( ! in_array( $post->post_type, Seoward_Meta::post_types(), true ) ) {
			return new WP_Error( 'seoward_not_covered', sprintf( 'SEOWard does not cover the "%s" post type.', $post->post_type ) );
		}
		return array( 'post', $post );
	}

	/** Plain text: no tags, and &#8217; / &amp; decoded. */
	public static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** @param array $target From target(). */
	public static function can_edit( array $target ) {
		return 'term' === $target[0] ? Seoward_Meta::user_can( 'term', $target[1]->term_id ) : Seoward_Meta::user_can( 'post', $target[1]->ID );
	}

	/**
	 * @param array $target    From target().
	 * @param array $overrides Field overrides (preview).
	 * @return array
	 */
	public static function resolve( array $target, array $overrides = array() ) {
		return 'term' === $target[0] ? Seoward_Resolver::for_term( $target[1], $overrides ) : Seoward_Resolver::for_post( $target[1], $overrides );
	}

	/** @param array $target From target(). */
	public static function label( array $target ) {
		if ( 'term' === $target[0] ) {
			$term = $target[1];
			return array(
				'kind'     => 'term',
				'term_id'  => $term->term_id,
				'taxonomy' => $term->taxonomy,
				'name'     => self::plain( $term->name ),
				'url'      => (string) get_term_link( $term ),
			);
		}
		$post = $target[1];
		return array(
			'kind'      => 'post',
			'post_id'   => $post->ID,
			'post_type' => $post->post_type,
			'status'    => $post->post_status,
			'name'      => self::plain( get_the_title( $post ) ),
			'url'       => (string) get_permalink( $post ),
		);
	}

	/**
	 * What a resolved result prints, with lengths. The canonical is the one
	 * the live page carries: none when noindex, WordPress's permalink on
	 * single items without their own ("Discourage search engines" ignored).
	 *
	 * @param array      $resolved Resolver result.
	 * @param array|null $target   From target(), for the single-item canonical.
	 * @return array
	 */
	public static function printed( array $resolved, $target = null ) {
		$canonical = $resolved['canonical'];
		if ( '' === $canonical && $target && 'post' === $target[0] ) {
			$canonical = (string) get_permalink( $target[1] );
		}
		return array(
			'title'              => $resolved['title'],
			'title_length'       => mb_strlen( $resolved['title'] ),
			'title_source'       => $resolved['title_source'],
			'description'        => $resolved['description'],
			'description_length' => mb_strlen( $resolved['description'] ),
			'description_source' => $resolved['description_source'],
			'noindex'            => (bool) $resolved['noindex'],
			'nofollow'           => (bool) $resolved['nofollow'],
			'canonical'          => $resolved['noindex'] ? '' : $canonical,
		);
	}

	/**
	 * Listing row: the item, what it prints and its flags.
	 *
	 * @param array      $target From target().
	 * @param array|null $index  index(), for duplicate flags; null leaves them out.
	 * @return array
	 */
	public static function row( array $target, $index = null ) {
		$printed = self::printed( self::resolve( $target ), $target );
		$entry   = self::entry( $target, $printed );
		$id      = 'term' === $target[0] ? $target[1]->term_id : $target[1]->ID;
		$keyword = 'term' === $target[0] ? get_term_meta( $id, Seoward_Meta::PREFIX . 'keyword', true ) : get_post_meta( $id, Seoward_Meta::PREFIX . 'keyword', true );
		return self::label( $target ) + array(
			'seo'     => $printed,
			'keyword' => (string) $keyword,
			'flags'   => self::flags( $entry, $index ),
		);
	}

	/**
	 * A row for editing: adds the item's own title and description and what
	 * the template would print without them (the fields' placeholders).
	 *
	 * @param array      $target From target().
	 * @param array|null $index  index().
	 * @return array
	 */
	public static function edit_row( array $target, $index = null ) {
		$id       = 'term' === $target[0] ? $target[1]->term_id : $target[1]->ID;
		$own      = Seoward_Meta::get( $id, $target[0] );
		$template = self::resolve(
			$target,
			array(
				'title'       => '',
				'description' => '',
			)
		);
		return self::row( $target, $index ) + array(
			'own'      => array(
				'title'       => $own['title'],
				'description' => $own['description'],
				'keyword'     => $own['keyword'],
			),
			'keyword_checks' => '' !== $own['keyword'] ? self::keyword_report( $target, null, $own['keyword'] ) : null,
			'template' => array(
				'title'       => $template['title'],
				'description' => $template['description'],
			),
		);
	}

	/**
	 * What a template prints for one real item of its kind (the newest), for
	 * examples on the Titles and meta screen and in get-templates.
	 *
	 * @param string $key Template key.
	 * @return array|null { for, url, title, description }, or null when there is no item to show.
	 */
	public static function example( $key ) {
		$target = null;
		if ( 'home' === $key && 'page' === get_option( 'show_on_front' ) ) {
			$post   = get_post( (int) get_option( 'page_on_front' ) );
			$target = $post ? array( 'post', $post ) : null;
		} elseif ( 0 === strpos( $key, 'pt_' ) ) {
			$front  = (int) get_option( 'page_on_front' );
			$posts  = array_values(
				array_filter(
					get_posts(
						array(
							'post_type'   => substr( $key, 3 ),
							'numberposts' => 2,
							'post_status' => 'publish',
						)
					),
					static function ( $post ) use ( $front ) {
						return $post->ID !== $front;
					}
				)
			);
			$target = $posts ? array( 'post', $posts[0] ) : null;
		} elseif ( 0 === strpos( $key, 'tax_' ) ) {
			$terms  = get_terms(
				array(
					'taxonomy'   => substr( $key, 4 ),
					'number'     => 1,
					'hide_empty' => false,
				)
			);
			$target = $terms && ! is_wp_error( $terms ) ? array( 'term', $terms[0] ) : null;
		}
		if ( ! $target ) {
			return null;
		}
		$empty    = array(
			'title'       => '',
			'description' => '',
			'robots'      => '',
		);
		$resolved = self::resolve( $target, $empty );
		return array(
			'for'         => self::label( $target )['name'],
			'url'         => self::label( $target )['url'],
			'title'       => $resolved['title'],
			'description' => $resolved['description'],
		);
	}

	/* ---------------------------------------------------------------------
	 * Flags and the index
	 * ------------------------------------------------------------------ */

	/**
	 * The facts the flags need about one item.
	 *
	 * @param array      $target  From target().
	 * @param array|null $printed printed(), when already worked out.
	 * @return array
	 */
	private static function entry( array $target, $printed = null ) {
		$printed = $printed ? $printed : self::printed( self::resolve( $target ), $target );
		return array(
			'type' => 'term' === $target[0] ? $target[1]->taxonomy : $target[1]->post_type,
			'live' => 'term' === $target[0] || 'publish' === $target[1]->post_status || ( 'inherit' === $target[1]->post_status && get_option( 'wp_attachment_pages_enabled', '1' ) ),
			'n'    => $printed['noindex'],
			'tl'   => $printed['title_length'],
			'dl'   => $printed['description_length'],
			't'    => self::fingerprint( $printed['title'] ),
			'd'    => self::fingerprint( $printed['description'] ),
			// Placeholder copy anywhere a visitor (or search engine) can read it.
			'ph'   => Seoward_Checks::placeholder( $printed['title'] . ' ' . $printed['description'] . ' ' . self::page_text( $target ) . ( 'post' === $target[0] ? ' ' . Seoward_Compat::bricks_all_text( $target[1] ) : '' ) ),
		);
	}

	/**
	 * An item's own text, for content checks: a Bricks page's elements, a
	 * post's content, a term's description. Tags removed.
	 *
	 * @param array $target From target().
	 * @param int   $limit  Roughly how many characters to read.
	 * @return string
	 */
	public static function page_text( array $target, $limit = 5000 ) {
		if ( 'term' === $target[0] ) {
			return self::plain( term_description( $target[1] ) );
		}
		$post   = $target[1];
		$bricks = Seoward_Compat::builder_text( $post, $limit );
		if ( '' !== $bricks ) {
			return self::plain( $bricks );
		}
		return mb_substr( self::plain( Seoward_Resolver::spaced( strip_shortcodes( excerpt_remove_blocks( (string) $post->post_content ) ) ) ), 0, $limit );
	}

	/**
	 * Where the item's focus keyword appears. Null when it has none.
	 *
	 * @param array      $target   From target().
	 * @param array|null $resolved Resolver result (default: what the item prints now).
	 * @param string     $keyword  Keyword to check (default: the stored one).
	 * @return array|null keyword, passed, total, checks [ { id, ok, label } ].
	 */
	public static function keyword_report( array $target, $resolved = null, $keyword = null ) {
		$id      = 'term' === $target[0] ? $target[1]->term_id : $target[1]->ID;
		$keyword = null === $keyword ? Seoward_Meta::get( $id, $target[0] )['keyword'] : (string) $keyword;
		if ( '' === trim( $keyword ) ) {
			return null;
		}
		$resolved = $resolved ? $resolved : self::resolve( $target );
		if ( 'term' === $target[0] ) {
			$headings = array();
			$slug     = $target[1]->slug;
		} else {
			$headings = Seoward_Compat::builder_headings( $target[1] );
			$headings = null === $headings ? Seoward_Checks::headings( (string) $target[1]->post_content ) : $headings;
			$slug     = $target[1]->post_name;
		}
		$results = Seoward_Checks::keyword(
			$keyword,
			array(
				'title'       => $resolved['title'],
				'description' => $resolved['description'],
				'headings'    => $headings,
				'slug'        => $slug,
				'text'        => self::page_text( $target ),
			)
		);
		$labels = self::keyword_labels();
		$checks = array();
		foreach ( $results as $check => $ok ) {
			$checks[] = array(
				'id'    => $check,
				'ok'    => $ok,
				'label' => $labels[ $check ][ $ok ? 0 : 1 ],
			);
		}
		return array(
			'keyword' => $keyword,
			'passed'  => count( array_filter( $results ) ),
			'total'   => count( $results ),
			'checks'  => $checks,
		);
	}

	/** Check id => array( passed text, failed text ). */
	private static function keyword_labels() {
		return array(
			'title'       => array( __( 'In the search title.', 'seoward' ), __( 'Not in the search title.', 'seoward' ) ),
			'title_start' => array( __( 'Near the start of the title.', 'seoward' ), __( 'Not in the first half of the title, where it is sure to show.', 'seoward' ) ),
			'description' => array( __( 'In the meta description.', 'seoward' ), __( 'Not in the meta description.', 'seoward' ) ),
			'heading'     => array( __( 'In a heading on the page.', 'seoward' ), __( 'Not in any heading on the page (headings from Bricks templates are not checked).', 'seoward' ) ),
			'slug'        => array( __( 'In the page address.', 'seoward' ), __( 'Not in the page address (change it only before launch: old links break).', 'seoward' ) ),
			'intro'       => array( __( 'In the opening text.', 'seoward' ), __( 'Not in the first paragraph or so of the page text.', 'seoward' ) ),
		);
	}

	/** Short hash of a text, ignoring case and spacing ('' stays ''). */
	private static function fingerprint( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', mb_strtolower( (string) $text ) ) );
		return '' === $text ? '' : substr( md5( $text ), 0, 12 );
	}

	/**
	 * Flags for one item: problems first, then noindex (not a problem, but worth seeing).
	 * Duplicates only count published pages that search engines may show.
	 *
	 * @param array      $entry entry().
	 * @param array|null $index index(), or null to leave duplicates out.
	 * @return array{list:string[],same_title:int,same_description:int}
	 */
	private static function flags( array $entry, $index ) {
		$list = array();
		$same = array( 0, 0 );
		if ( $index && $entry['live'] && ! $entry['n'] ) {
			$same = array(
				max( 0, ( $index['titles'][ $entry['t'] ] ?? 1 ) - 1 ),
				'' === $entry['d'] ? 0 : max( 0, ( $index['descriptions'][ $entry['d'] ] ?? 1 ) - 1 ),
			);
		}
		// A page kept out of search results shows no title or description there: only duplicates and
		// lengths of pages that can appear count as problems.
		if ( '' === $entry['d'] && ! $entry['n'] ) {
			$list[] = 'missing_description';
		}
		if ( $same[0] ) {
			$list[] = 'duplicate_title';
		}
		if ( $same[1] ) {
			$list[] = 'duplicate_description';
		}
		if ( $entry['tl'] > self::TITLE_MAX && ! $entry['n'] ) {
			$list[] = 'long_title';
		}
		if ( $entry['dl'] > self::DESCRIPTION_MAX && ! $entry['n'] ) {
			$list[] = 'long_description';
		}
		// Placeholder text is a problem even on noindex pages: visitors still see it.
		if ( ! empty( $entry['ph'] ) ) {
			$list[] = 'placeholder_text';
		}
		if ( $entry['n'] ) {
			$list[] = 'noindex';
		}
		return array(
			'list'             => $list,
			'same_title'       => $same[0],
			'same_description' => $same[1],
		);
	}

	/**
	 * Every covered post and term with what it prints, reduced to the facts the
	 * flags need, plus how often each title and description occurs.
	 *
	 * @return array{items:array,titles:array,descriptions:array,truncated:bool,built:int}
	 */
	public static function index() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && self::shape() === ( $cached['version'] ?? '' ) ) {
			return $cached;
		}

		$items     = array();
		$truncated = false;
		$types     = Seoward_Meta::post_types();
		$chunk     = 200;
		// Pages and posts first, media last: on a site with many uploads the
		// limit must not push real pages out of the duplicate checks.
		$passes = array_values( array_filter( array( array_values( array_diff( $types, array( 'attachment' ) ) ), array_values( array_intersect( $types, array( 'attachment' ) ) ) ) ) );
		foreach ( $passes as $pass ) {
			for ( $page = 1; count( $items ) < self::SCAN_MAX; $page++ ) {
				$query = new WP_Query(
					array(
						'post_type'              => $pass,
						'post_status'            => self::STATUSES,
						'orderby'                => 'ID',
						'order'                  => 'ASC',
						'posts_per_page'         => $chunk,
						'paged'                  => $page,
						'ignore_sticky_posts'    => true,
						'update_post_term_cache' => false,
						'no_found_rows'          => false,
					)
				);
				foreach ( $query->posts as $post ) {
					if ( count( $items ) >= self::SCAN_MAX ) {
						$truncated = true;
						break 2;
					}
					$items[ 'p' . $post->ID ] = self::entry( array( 'post', $post ) );
				}
				if ( $page >= $query->max_num_pages ) {
					break;
				}
			}
			if ( count( $items ) >= self::SCAN_MAX ) {
				$truncated = true;
				break;
			}
		}
		$taxes = Seoward_Meta::taxonomies();
		$terms = $taxes ? get_terms(
			array(
				'taxonomy'   => $taxes,
				'hide_empty' => false,
				'number'     => self::SCAN_MAX + 1,
			)
		) : array();
		if ( ! is_wp_error( $terms ) ) {
			$truncated = $truncated || count( $terms ) > self::SCAN_MAX;
			foreach ( array_slice( $terms, 0, self::SCAN_MAX ) as $term ) {
				$items[ 't' . $term->term_id ] = self::entry( array( 'term', $term ) );
			}
		}

		$titles       = array();
		$descriptions = array();
		foreach ( $items as $entry ) {
			if ( ! $entry['live'] || $entry['n'] ) {
				continue;
			}
			$titles[ $entry['t'] ] = ( $titles[ $entry['t'] ] ?? 0 ) + 1;
			if ( '' !== $entry['d'] ) {
				$descriptions[ $entry['d'] ] = ( $descriptions[ $entry['d'] ] ?? 0 ) + 1;
			}
		}

		$index = array(
			'version'      => self::shape(),
			'items'        => $items,
			'titles'       => $titles,
			'descriptions' => $descriptions,
			'truncated'    => $truncated,
			'built'        => time(),
		);
		set_transient( self::CACHE, $index, HOUR_IN_SECONDS );
		return $index;
	}

	/**
	 * How many items in a scope carry each flag.
	 *
	 * @param string $kind   'post' or 'term'.
	 * @param string $type   Post type or taxonomy; '' for every covered one.
	 * @param string $status 'publish' or 'any' (posts only).
	 * @return array Flag => count, plus `items` (how many were looked at).
	 */
	public static function summary( $kind = 'post', $type = '', $status = 'publish' ) {
		$index  = self::index();
		$counts = array_fill_keys( array_merge( array( 'items', 'issues' ), self::ISSUES, array( 'noindex' ) ), 0 );
		foreach ( $index['items'] as $key => $entry ) {
			if ( ( 'term' === $kind ) !== ( 't' === $key[0] ) || ( '' !== $type && $type !== $entry['type'] ) || ( 'post' === $kind && 'publish' === $status && ! $entry['live'] ) ) {
				continue;
			}
			++$counts['items'];
			$flags = self::flags( $entry, $index )['list'];
			foreach ( $flags as $flag ) {
				++$counts[ $flag ];
			}
			if ( array_intersect( $flags, self::ISSUES ) ) {
				++$counts['issues'];
			}
		}
		return $counts + array( 'truncated' => $index['truncated'] );
	}

	/* ---------------------------------------------------------------------
	 * Listing
	 * ------------------------------------------------------------------ */

	/**
	 * Pages, posts or terms with what they print, filtered and paged.
	 *
	 * @param array $input post_type | taxonomy, filter, status (publish|draft|any), search, page, per_page.
	 * @param bool  $edit  Rows for editing (edit_row()) instead of row().
	 * @return array|WP_Error
	 */
	public static function query( $input = array(), $edit = false ) {
		$input    = is_array( $input ) ? $input : array();
		$filter   = isset( $input['filter'] ) && in_array( $input['filter'], self::FILTERS, true ) ? (string) $input['filter'] : 'all';
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$per_page = min( self::PER_PAGE_MAX, max( 1, (int) ( $input['per_page'] ?? 20 ) ) );
		$search   = isset( $input['search'] ) ? sanitize_text_field( (string) $input['search'] ) : '';
		$scan     = ! in_array( $filter, array( 'all', 'default_title', 'default_description', 'custom' ), true );
		$index    = self::index();

		// Meta filters run in the query; the rest read the index.
		$meta_query = array();
		if ( 'default_title' === $filter || 'default_description' === $filter ) {
			$meta_query[] = array(
				'key'     => Seoward_Meta::PREFIX . ( 'default_title' === $filter ? 'title' : 'description' ),
				'compare' => 'NOT EXISTS',
			);
		} elseif ( 'custom' === $filter ) {
			$meta_query = array(
				'relation' => 'OR',
				array(
					'key'     => Seoward_Meta::PREFIX . 'title',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => Seoward_Meta::PREFIX . 'description',
					'compare' => 'EXISTS',
				),
			);
		}

		if ( ! empty( $input['taxonomy'] ) ) {
			$tax = sanitize_key( (string) $input['taxonomy'] );
			if ( ! in_array( $tax, Seoward_Meta::taxonomies(), true ) ) {
				return new WP_Error( 'seoward_bad_taxonomy', sprintf( 'SEOWard does not cover the taxonomy "%s". Covered: %s.', $tax, implode( ', ', Seoward_Meta::taxonomies() ) ) );
			}
			$kind = 't';
			if ( ! current_user_can( get_taxonomy( $tax )->cap->edit_terms ) ) {
				$scan    = false;
				$total   = 0;
				$objects = array();
			}
			$args = array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
				'search'     => $search,
				'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- on-demand admin listing.
				'orderby'    => 'name',
			);
			if ( isset( $objects ) ) {
				// This user may not edit these terms: nothing to list or count.
				$ids = array();
			} elseif ( $scan ) {
				$ids = get_terms(
					$args + array(
						'number' => self::SCAN_MAX,
						'fields' => 'ids',
					)
				);
			} else {
				$total   = (int) wp_count_terms( $args );
				$objects = get_terms(
					$args + array(
						'number' => $per_page,
						'offset' => ( $page - 1 ) * $per_page,
					)
				);
				$objects = is_wp_error( $objects ) ? array() : $objects;
			}
		} else {
			$types = Seoward_Meta::post_types();
			if ( ! empty( $input['post_type'] ) ) {
				$type = sanitize_key( (string) $input['post_type'] );
				if ( ! in_array( $type, $types, true ) ) {
					return new WP_Error( 'seoward_bad_post_type', sprintf( 'SEOWard does not cover the post type "%s". Covered: %s.', $type, implode( ', ', $types ) ) );
				}
				$types = array( $type );
			} else {
				// Attachment pages only when asked for: most sites switch them off.
				$types = array_values( array_diff( $types, array( 'attachment' ) ) );
			}
			$kind   = 'p';
			$status = isset( $input['status'] ) && in_array( $input['status'], array( 'publish', 'draft', 'any' ), true ) ? $input['status'] : 'publish';
			$perm   = self::editable( $types );
			$query  = new WP_Query(
				$perm + array(
					'post_type'              => $types,
					'post_status'            => 'any' === $status ? self::STATUSES : ( 'publish' === $status ? self::LIVE : $status ),
					'meta_query'             => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- on-demand admin listing.
					's'                      => $search,
					'orderby'                => array(
						'post_type' => 'ASC',
						'title'     => 'ASC',
					),
					'posts_per_page'         => $scan ? self::SCAN_MAX : $per_page,
					'paged'                  => $scan ? 1 : $page,
					'fields'                 => $scan ? 'ids' : 'all',
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => $scan,
					'update_post_term_cache' => false,
				)
			);
			if ( $scan ) {
				$ids = $query->posts;
			} else {
				$objects = $query->posts;
				$total   = (int) $query->found_posts;
			}
		}

		$scanned = null;
		if ( $scan ) {
			$ids     = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
			$scanned = count( $ids );
			$hits    = array();
			foreach ( $ids as $position => $id ) {
				$entry = $index['items'][ $kind . $id ] ?? null;
				if ( null === $entry ) {
					$target = 't' === $kind ? array( 'term', get_term( $id ) ) : array( 'post', get_post( $id ) );
					if ( ! $target[1] || is_wp_error( $target[1] ) ) {
						continue;
					}
					$entry = self::entry( $target );
				}
				if ( self::passes( self::flags( $entry, $index )['list'], $filter ) ) {
					// Duplicates sort together, so the matching pages sit side by side.
					$group         = 'duplicate_title' === $filter ? $entry['t'] : ( 'duplicate_description' === $filter ? $entry['d'] : '' );
					$hits[ $id ] = array( $group, $position );
				}
			}
			uasort(
				$hits,
				static function ( $a, $b ) {
					return $a <=> $b;
				}
			);
			$hits = array_keys( $hits );
			if ( 'p' === $kind && $hits ) {
				_prime_post_caches( $hits, false, true );
			}
			$objects = array();
			foreach ( $hits as $id ) {
				$object = 't' === $kind ? get_term( $id ) : get_post( $id );
				if ( $object && ! is_wp_error( $object ) && self::can_edit( array( 't' === $kind ? 'term' : 'post', $object ) ) ) {
					$objects[] = $object;
				}
			}
			$total   = count( $objects );
			$page    = min( $page, max( 1, (int) ceil( $total / $per_page ) ) );
			$objects = array_slice( $objects, ( $page - 1 ) * $per_page, $per_page );
		}

		// Past the last page (the list got shorter, say after a save): show the last one. WP_Query
		// reports no total for an empty page, so ask page 1 how many pages there are.
		if ( ! $scan && ! $objects && $page > 1 ) {
			$first = self::query( array( 'page' => 1 ) + $input );
			$last  = is_array( $first ) ? (int) $first['pages'] : 0;
			if ( $last >= 1 && $last < $page ) {
				return self::query( array( 'page' => $last ) + $input, $edit );
			}
		}

		$items = array();
		foreach ( $objects as $object ) {
			$target = $object instanceof WP_Term ? array( 'term', $object ) : array( 'post', $object );
			if ( ! self::can_edit( $target ) ) {
				continue;
			}
			$items[] = $edit ? self::edit_row( $target, $index ) : self::row( $target, $index );
		}

		return array(
			'filter'    => $filter,
			'total'     => $total,
			'page'      => $page,
			'per_page'  => $per_page,
			'pages'     => (int) ceil( $total / $per_page ),
			'items'     => $items,
			'scanned'   => $scanned,
			'truncated' => ( $scan && $scanned >= self::SCAN_MAX ) || $index['truncated'],
		);
	}

	/**
	 * Query args that keep counts and searches to posts this user may edit
	 * (core lists others' drafts and private posts otherwise).
	 *
	 * WP_Query's `perm => editable` only works for one post type: given
	 * several it checks `edit_others_multiple_post_types`, which nobody has,
	 * and silently lists only the user's own posts. So it is used for a
	 * single type, and for several the types are narrowed by hand.
	 *
	 * @param string[] $types Post types (narrowed in place to those the user may edit).
	 * @return array Extra query args.
	 */
	private static function editable( array &$types ) {
		if ( 1 === count( $types ) ) {
			return array( 'perm' => 'editable' );
		}
		$others = true;
		foreach ( $types as $i => $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object || ! current_user_can( $object->cap->edit_posts ) ) {
				unset( $types[ $i ] );
				continue;
			}
			$others = $others && current_user_can( $object->cap->edit_others_posts );
		}
		$types = $types ? array_values( $types ) : array( '_seoward_none' );
		// Without edit_others on every type, list only the user's own posts (row checks drop the rest anyway).
		return $others ? array() : array( 'author' => get_current_user_id() );
	}

	/**
	 * Whether an item's flags pass a resolving filter.
	 *
	 * @param string[] $flags  flags()['list'].
	 * @param string   $filter Filter.
	 * @return bool
	 */
	private static function passes( array $flags, $filter ) {
		if ( 'issues' === $filter ) {
			return (bool) array_intersect( $flags, self::ISSUES );
		}
		return in_array( $filter, $flags, true );
	}
}
