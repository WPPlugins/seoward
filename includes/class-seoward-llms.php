<?php
/**
 * llms.txt: a Markdown summary of the site for AI assistants (llmstxt.org).
 *
 * Off until the owner turns it on (SEOWard > llms.txt). Served virtually at
 * /llms.txt from parse_request, never written to disk: the site name, its
 * description, the owner's own text, then one list per ticked post type or
 * taxonomy with each page's address and search description. Pages set to
 * noindex, and kinds of pages whose template is noindex, are left out. The
 * text is cached in a transient that Seoward_Items::forget() drops whenever
 * a page, term or setting changes.
 *
 * Google has said its Search systems do not use llms.txt and most AI crawlers
 * ignore it so far; the screen says so.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Llms {

	const CACHE = 'seoward_llms';

	const LIMIT_MIN = 1;
	const LIMIT_MAX = 500;

	/** Longest additional text kept, in characters. */
	const EXTRA_MAX = 20000;

	public static function hooks() {
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 0 );
	}

	/* ---------------------------------------------------------------------
	 * Settings (under `llms` in seoward_settings)
	 * ------------------------------------------------------------------ */

	public static function defaults() {
		return array(
			'enabled' => 0,
			'include' => array( 'pt_page', 'pt_post' ), // pt_{type} and tax_{taxonomy} keys.
			'limit'   => 100, // Items per list.
			'extra'   => '', // The owner's own Markdown, after the description.
		);
	}

	public static function settings() {
		$stored = Seoward_Settings::get( 'llms' );
		return array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::defaults() ) : array() );
	}

	/**
	 * @param array $raw Unslashed input. The screen sends `parts` (shown) with `include` (ticked).
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$current = self::settings();
		$clean   = array(
			'enabled' => array_key_exists( 'enabled', $raw ) ? ( empty( $raw['enabled'] ) ? 0 : 1 ) : $current['enabled'],
			'include' => $current['include'],
			'limit'   => isset( $raw['limit'] ) ? min( self::LIMIT_MAX, max( self::LIMIT_MIN, (int) $raw['limit'] ) ) : $current['limit'],
			'extra'   => array_key_exists( 'extra', $raw ) ? self::sanitize_extra( $raw['extra'] ) : $current['extra'],
		);
		if ( isset( $raw['include'] ) || isset( $raw['parts'] ) ) {
			$include = isset( $raw['include'] ) ? array_filter( (array) $raw['include'], 'is_string' ) : array();
			if ( isset( $raw['parts'] ) ) {
				// Keys the screen did not show (a post type whose plugin is off for now) keep their setting.
				$include = array_merge( array_diff( $current['include'], (array) $raw['parts'] ), $include );
			}
			$clean['include'] = array();
			foreach ( $include as $key ) {
				if ( preg_match( '/^(pt|tax)_[a-z0-9_\-]+$/', $key ) ) {
					$clean['include'][] = $key;
				}
			}
			$clean['include'] = array_values( array_unique( $clean['include'] ) );
		}
		return $clean;
	}

	/**
	 * The owner's text: plain Markdown, no tags or control characters.
	 *
	 * @param mixed $text Input.
	 * @return string
	 */
	public static function sanitize_extra( $text ) {
		$lines = array();
		foreach ( preg_split( '/\r\n|\r|\n/', wp_strip_all_tags( (string) $text ) ) as $line ) {
			$lines[] = rtrim( preg_replace( '/[^\P{C}\t]/u', '', $line ) );
		}
		return mb_substr( trim( implode( "\n", $lines ) ), 0, self::EXTRA_MAX );
	}

	/**
	 * What can be listed, for the screen and the abilities.
	 *
	 * @return array<string,array{label:string,noindex:bool,included:bool}> Keyed pt_{type}, tax_{taxonomy}.
	 */
	public static function parts() {
		$include = self::settings()['include'];
		$parts   = array();
		$add     = function ( $key, $label ) use ( &$parts, $include ) {
			$noindex       = (bool) Seoward_Settings::template( $key )['noindex'];
			$parts[ $key ] = array(
				'label'    => $label,
				'noindex'  => $noindex,
				'included' => ! $noindex && in_array( $key, $include, true ),
			);
		};
		foreach ( Seoward_Meta::post_types() as $type ) {
			$object = get_post_type_object( $type );
			if ( $object && 'attachment' !== $type && is_post_type_viewable( $object ) ) {
				$add( 'pt_' . $type, $object->labels->name );
			}
		}
		foreach ( Seoward_Meta::taxonomies() as $tax ) {
			$add( 'tax_' . $tax, get_taxonomy( $tax )->labels->name );
		}
		return $parts;
	}

	/** Whether /llms.txt answers right now. */
	public static function live() {
		return self::settings()['enabled'] && ! Seoward_Compat::standby();
	}

	public static function url() {
		return home_url( '/llms.txt' );
	}

	/** A real llms.txt in the site root, which the web server sends instead of this one. */
	public static function physical() {
		return self::root_file( 'llms.txt' );
	}

	/**
	 * Whether a real file sits in the site's web root: get_home_path() (which differs
	 * from ABSPATH when WordPress lives in its own folder), and ABSPATH as well.
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function root_file( $name ) {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return file_exists( trailingslashit( get_home_path() ) . $name ) || file_exists( ABSPATH . $name );
	}

	/** Drop the cached text: the next request rebuilds it. */
	public static function forget() {
		delete_transient( self::CACHE );
	}

	/* ---------------------------------------------------------------------
	 * Output
	 * ------------------------------------------------------------------ */

	/** Answer /llms.txt. */
	public static function serve() {
		if ( ! self::live() ) {
			return;
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( untrailingslashit( $home ) . '/llms.txt' !== $path ) {
			return;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' ); // For AI assistants, not a page for search results.
		header( 'X-Content-Type-Options: nosniff' );
		// A text/plain + nosniff response, not HTML: esc_html() would corrupt the Markdown (> quotes, & in addresses), so tags are stripped instead.
		echo wp_strip_all_tags( self::text(), false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above.
		exit;
	}

	/** The whole file, from the cache when it is fresh. */
	public static function text() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && Seoward_Items::shape() === ( $cached['version'] ?? '' ) ) {
			return $cached['text'];
		}
		$text = self::build();
		set_transient(
			self::CACHE,
			array(
				'version' => Seoward_Items::shape(),
				'text'    => $text,
			),
			DAY_IN_SECONDS
		);
		return $text;
	}

	/** Build the file. */
	public static function build() {
		$settings = self::settings();
		$schema   = Seoward_Schema::settings();
		$summary  = '' !== $schema['website_description'] ? $schema['website_description'] : get_bloginfo( 'description' );

		$out = '# ' . self::line( get_bloginfo( 'name' ) ) . "\n";
		if ( '' !== self::line( $summary ) ) {
			$out .= "\n> " . self::line( $summary ) . "\n";
		}
		if ( '' !== $settings['extra'] ) {
			$out .= "\n" . $settings['extra'] . "\n";
		}

		foreach ( self::parts() as $key => $part ) {
			if ( ! $part['included'] ) {
				continue;
			}
			$lines = 0 === strpos( $key, 'pt_' ) ? self::post_lines( substr( $key, 3 ), $settings['limit'] ) : self::term_lines( substr( $key, 4 ), $settings['limit'] );
			if ( $lines ) {
				$out .= "\n## " . self::line( $part['label'] ) . "\n\n" . implode( "\n", $lines ) . "\n";
			}
		}

		if ( Seoward_Sitemaps::live() ) {
			$out .= "\n## " . __( 'Sitemap', 'seoward' ) . "\n\n" . self::link( __( 'XML sitemap', 'seoward' ), Seoward_Sitemaps::index_url(), __( 'every page search engines may index', 'seoward' ) ) . "\n";
		}

		/**
		 * Filter the llms.txt text.
		 *
		 * @param string $out      Markdown.
		 * @param array  $settings llms settings.
		 */
		return (string) apply_filters( 'seoward_llms_txt', $out, $settings );
	}

	/**
	 * One post type's published, indexable items: hierarchical types in menu order, others newest first.
	 *
	 * @param string $type  Post type.
	 * @param int    $limit Most items.
	 * @return string[]
	 */
	private static function post_lines( $type, $limit ) {
		$hierarchical = is_post_type_hierarchical( $type );
		$lines        = array();
		$page         = 1;
		do {
			$query = new WP_Query(
				array(
					'post_type'              => $type,
					'post_status'            => 'publish',
					'has_password'           => false,
					'orderby'                => $hierarchical ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : array( 'date' => 'DESC' ),
					'posts_per_page'         => $limit,
					'paged'                  => $page,
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $query->posts as $post ) {
				$resolved = Seoward_Resolver::for_post( $post );
				if ( $resolved['noindex'] ) {
					continue;
				}
				$lines[] = self::link( Seoward_Resolver::post_title( $post ), (string) get_permalink( $post ), $resolved['description'] );
				if ( count( $lines ) >= $limit ) {
					break 2;
				}
			}
			++$page;
		} while ( count( $query->posts ) === $limit && $page <= 5 ); // Skipped noindex pages: look a little further, not forever.
		return $lines;
	}

	/**
	 * One taxonomy's indexable terms with posts, the busiest first.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $limit    Most terms.
	 * @return string[]
	 */
	private static function term_lines( $taxonomy, $limit ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => $limit * 2,
			)
		);
		$lines = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$resolved = Seoward_Resolver::for_term( $term );
			$url      = get_term_link( $term );
			if ( $resolved['noindex'] || is_wp_error( $url ) ) {
				continue;
			}
			$lines[] = self::link( $term->name, $url, $resolved['description'] );
			if ( count( $lines ) >= $limit ) {
				break;
			}
		}
		return $lines;
	}

	/**
	 * A Markdown list line: "- [name](url): description".
	 *
	 * @param string $name        Link text.
	 * @param string $url         Address.
	 * @param string $description Optional note.
	 * @return string
	 */
	private static function link( $name, $url, $description = '' ) {
		$name = str_replace( array( '\\', '[', ']' ), array( '\\\\', '\\[', '\\]' ), self::line( $name ) );
		$url  = str_replace( array( ' ', '(', ')' ), array( '%20', '%28', '%29' ), esc_url_raw( $url ) );
		$note = self::line( $description );
		return '- [' . ( '' !== $name ? $name : $url ) . '](' . $url . ')' . ( '' !== $note ? ': ' . $note : '' );
	}

	/** Text on one line, without tags or entities. */
	private static function line( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}
