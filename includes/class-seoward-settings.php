<?php
/**
 * Settings: one option, read and written only through this class.
 *
 * Templates are keyed by context: `home`, `author`, `date`, `search`, `not_found` (404),
 * `pt_{post type}`, `archive_{post type}` and `tax_{taxonomy}`. Only keys
 * someone changed are stored; everything else comes from defaults(), so a
 * post type registered later gets sensible templates with no migration.
 *
 * The option is autoloaded: it is read on every front-end request.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Settings {

	const OPTION = 'seoward_settings';

	/** Separators offered on the settings screen. */
	const SEPARATORS = array( '|', '–', '-', '·', '•', '/', '»' );

	/** Shape every template key must match. */
	const TEMPLATE_KEY = '/^(home|author|date|search|not_found|(pt|archive|tax)_[a-z0-9_\-]+)$/';

	/** @var array|null Request cache. */
	private static $cache = null;

	public static function defaults() {
		return apply_filters(
			'seoward_settings_defaults',
			array(
				'separator'           => '|',
				'templates'           => array(),
				'schema'              => array(), // See Seoward_Schema::defaults().
				'social'              => array(), // See Seoward_Social::defaults().
				'sitemaps'            => array(), // See Seoward_Sitemaps::defaults().
				'llms'                => array(), // See Seoward_Llms::defaults().
				'alt'                 => array(), // See Seoward_Alt::defaults().
				'force_output'        => 0, // Print our tags even while another SEO plugin is active.
				'robots_txt'          => '', // Lines added to WordPress's robots.txt (Seoward_Crawl).
				'ai_crawlers'         => array(), // See Seoward_Crawl::ai_settings().
				'verification'        => array(), // Webmaster tools codes, see Seoward_Head::verification_services().
				'indexnow'            => 0, // Submit published pages to IndexNow (sends addresses to api.indexnow.org).
				'indexnow_key'        => '',
				'seo_access'          => 'authors', // Who may change SEO fields: authors (anyone who can edit the item), editors, admins (Seoward_Meta::role_can()).
				'slug_redirects'      => 1, // 301 from a page's or term's old address when it changes (Seoward_Redirects).
				'log_404'             => 0, // Opt-in 404 log (a database write per 404).
				'delete_on_uninstall' => 0,
			)
		);
	}

	/** Forget the request cache (after switch_to_blog()). */
	public static function flush_cache() {
		self::$cache = null;
	}

	public static function ensure_defaults() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, array(), '', true );
		}
	}

	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Persist already-sanitised values (merged over current settings).
	 *
	 * @param array $values Clean values.
	 */
	public static function save( array $values ) {
		if ( isset( $values['templates'] ) && is_array( $values['templates'] ) && did_action( 'init' ) ) {
			// Keep templates of post types and taxonomies not registered right now (a plugin
			// switched off for a while): a save only ever speaks for the keys it knows.
			$known = self::template_keys();
			foreach ( (array) self::get( 'templates' ) as $key => $template ) {
				if ( ! isset( $known[ $key ] ) && ! isset( $values['templates'][ $key ] ) ) {
					$values['templates'][ $key ] = $template;
				}
			}
		}
		update_option( self::OPTION, array_merge( self::all(), $values ), true );
		self::$cache = null;
		Seoward_Compat::flush_cache(); // Templates, schema and separators change every page.
	}

	/**
	 * One template with its defaults filled in.
	 *
	 * @param string $key Template key, e.g. `pt_post`.
	 * @return array{title:string,description:string,noindex:int,schema:string}
	 */
	public static function template( $key ) {
		$stored = self::get( 'templates' );
		$stored = is_array( $stored ) && isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
		return array_merge( self::template_default( $key ), array_intersect_key( $stored, array_flip( array( 'title', 'description', 'noindex', 'schema' ) ) ) );
	}

	/**
	 * Built-in template for a key. `{page}` is empty on the first page.
	 *
	 * @param string $key Template key.
	 * @return array{title:string,description:string,noindex:int}
	 */
	public static function template_default( $key ) {
		$template = array(
			'title'       => '{title} {page} {sep} {site}',
			'description' => '{excerpt}',
			'noindex'     => 0,
			'schema'      => 0 === strpos( (string) $key, 'pt_' ) ? Seoward_Schema_Types::builtin_default( substr( $key, 3 ) ) : '',
		);

		if ( 'home' === $key ) {
			$template = array(
				'title'       => '{site} {page} {sep} {tagline}',
				'description' => '{tagline}',
				'noindex'     => 0,
				'schema'      => '',
			);
		} elseif ( 'author' === $key ) {
			$template['title']       = '{author} {page} {sep} {site}';
			$template['description'] = '{author_bio}';
		} elseif ( 'date' === $key ) {
			$template['title']       = '{archive_title} {page} {sep} {site}';
			$template['description'] = '';
			$template['noindex']     = 1; // Date archives repeat what the blog already lists.
		} elseif ( 'search' === $key ) {
			/* translators: {search} is replaced with what the visitor searched for. Keep the braces. */
			$template['title']       = __( 'You searched for {search}', 'seoward' ) . ' {page} {sep} {site}';
			$template['description'] = '';
			$template['noindex']     = 1; // WordPress marks search results noindex as well.
		} elseif ( 'not_found' === $key ) {
			$template['title']       = __( 'Page not found', 'seoward' ) . ' {sep} {site}';
			$template['description'] = '';
		} elseif ( 0 === strpos( $key, 'archive_' ) ) {
			$template['title']       = '{archive_title} {page} {sep} {site}';
			$template['description'] = '';
		} elseif ( 0 === strpos( $key, 'tax_' ) ) {
			$template['title']       = '{term} {page} {sep} {site}';
			$template['description'] = '{term_description}';
			$template['noindex']     = 'tax_post_format' === $key ? 1 : 0;
		} elseif ( 'pt_attachment' === $key ) {
			$template['noindex'] = 1; // Attachment pages are thin; WordPress 6.4+ redirects them on new sites anyway.
		}

		/**
		 * Filter a built-in template.
		 *
		 * @param array  $template Title, description and noindex.
		 * @param string $key      Template key.
		 */
		return apply_filters( 'seoward_template_default', $template, $key );
	}

	/**
	 * The template keys the settings screen offers, with labels.
	 *
	 * @return array<string,string>
	 */
	public static function template_keys() {
		$keys = array( 'home' => __( 'Home page', 'seoward' ) );

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, Seoward_Meta::BUILDER_TYPES, true ) ) {
				continue;
			}
			$keys[ 'pt_' . $type->name ] = $type->labels->singular_name;
			if ( $type->has_archive ) {
				/* translators: %s: post type name, plural. */
				$keys[ 'archive_' . $type->name ] = sprintf( __( '%s archive', 'seoward' ), $type->labels->name );
			}
		}
		foreach ( Seoward_Meta::content_taxonomies() as $tax ) {
			$keys[ 'tax_' . $tax ] = get_taxonomy( $tax )->labels->singular_name;
		}

		$keys['author']    = __( 'Author archives', 'seoward' );
		$keys['date']      = __( 'Date archives', 'seoward' );
		$keys['search']    = __( 'Search results', 'seoward' );
		$keys['not_found'] = __( 'Page not found (404)', 'seoward' );

		return $keys;
	}

	/**
	 * Clean a raw settings submission. Unknown keys are dropped. Templates
	 * equal to the built-in default are not stored, so defaults can improve
	 * in later versions without overriding anyone's own text.
	 *
	 * @param array $raw Unslashed input.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$clean = array();

		if ( isset( $raw['separator'] ) ) {
			$clean['separator'] = in_array( $raw['separator'], self::SEPARATORS, true ) ? $raw['separator'] : '|';
		}

		if ( isset( $raw['templates'] ) && is_array( $raw['templates'] ) ) {
			$clean['templates'] = array();
			foreach ( $raw['templates'] as $key => $values ) {
				if ( ! is_string( $key ) || ! preg_match( self::TEMPLATE_KEY, $key ) || ! is_array( $values ) ) {
					continue;
				}
				$template = array(
					'title'       => isset( $values['title'] ) ? sanitize_text_field( (string) $values['title'] ) : '',
					'description' => isset( $values['description'] ) ? sanitize_textarea_field( (string) $values['description'] ) : '',
					'noindex'     => empty( $values['noindex'] ) ? 0 : 1,
					'schema'      => isset( $values['schema'] ) && isset( Seoward_Schema_Types::all()[ $values['schema'] ] ) ? $values['schema'] : self::template_default( $key )['schema'],
				);
				$changed = array_diff_assoc( $template, self::template_default( $key ) );
				if ( $changed ) {
					$clean['templates'][ $key ] = $changed;
				}
			}
		}

		if ( isset( $raw['social'] ) && is_array( $raw['social'] ) ) {
			$clean['social'] = Seoward_Social::sanitize( $raw['social'] );
		}

		if ( isset( $raw['sitemaps'] ) && is_array( $raw['sitemaps'] ) ) {
			$clean['sitemaps'] = Seoward_Sitemaps::sanitize( $raw['sitemaps'] );
		}

		if ( isset( $raw['alt'] ) && is_array( $raw['alt'] ) ) {
			$clean['alt'] = Seoward_Alt::sanitize( $raw['alt'] );
		}

		if ( isset( $raw['llms'] ) && is_array( $raw['llms'] ) ) {
			$clean['llms'] = Seoward_Llms::sanitize( $raw['llms'] );
		}

		if ( isset( $raw['schema'] ) && is_array( $raw['schema'] ) ) {
			$clean['schema'] = Seoward_Schema::sanitize( $raw['schema'] );
		}

		foreach ( array( 'force_output', 'delete_on_uninstall', 'indexnow', 'slug_redirects', 'log_404' ) as $key ) {
			if ( array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = empty( $raw[ $key ] ) ? 0 : 1;
			}
		}
		if ( ! empty( $clean['indexnow'] ) && '' === Seoward_Crawl::key() ) {
			$clean['indexnow_key'] = Seoward_Crawl::new_key(); // Made once, kept when IndexNow is switched off and on.
		}
		if ( isset( $raw['seo_access'] ) ) {
			$clean['seo_access'] = in_array( $raw['seo_access'], Seoward_Meta::ACCESS, true ) ? $raw['seo_access'] : 'authors';
		}
		if ( isset( $raw['verification'] ) && is_array( $raw['verification'] ) ) {
			$clean['verification'] = Seoward_Head::sanitize_verification( $raw['verification'] );
		}
		if ( isset( $raw['ai_crawlers'] ) && is_array( $raw['ai_crawlers'] ) ) {
			$clean['ai_crawlers'] = Seoward_Crawl::sanitize_ai( $raw['ai_crawlers'] );
		}
		if ( array_key_exists( 'robots_txt', $raw ) ) {
			$clean['robots_txt'] = Seoward_Crawl::sanitize_robots( $raw['robots_txt'] );
		}

		return $clean;
	}
}
