<?php
/**
 * Other SEO plugins. Two plugins printing titles, descriptions and robots
 * tags give search engines conflicting answers, so while another SEO plugin
 * is active Seoward stands by (prints nothing) until the admin says
 * otherwise in Settings. The editor fields keep working, so a site can be
 * prepared before the switch.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Compat {

	/** When a Bricks save last changed a page (Unix time); Bricks does not touch post_modified. */
	const BRICKS_MODIFIED = '_seoward_bricks_modified';


	/** @var string[] Caches cleared during this request, for write results. */
	public static $flushed = array();

	/** Constant or function that shows each plugin is loaded => its name. */
	const SEO_PLUGINS = array(
		'WPSEO_VERSION'              => 'Yoast SEO',
		'RANK_MATH_VERSION'          => 'Rank Math',
		'AIOSEO_VERSION'             => 'All in One SEO',
		'SEOPRESS_VERSION'           => 'SEOPress',
		'THE_SEO_FRAMEWORK_VERSION'  => 'The SEO Framework',
		'SLIM_SEO_VER'               => 'Slim SEO',
		'SQ_VERSION'                 => 'Squirrly SEO',
		'function:aioseo'            => 'All in One SEO',
	);

	/**
	 * Name of the first other SEO plugin that is running, or ''.
	 *
	 * @return string
	 */
	public static function other_seo_plugin() {
		foreach ( self::SEO_PLUGINS as $marker => $name ) {
			$found = 0 === strpos( $marker, 'function:' ) ? function_exists( substr( $marker, 9 ) ) : defined( $marker );
			if ( $found ) {
				return $name;
			}
		}
		return '';
	}

	/** Bricks elements whose text is navigation or a call to action, not page content. */
	const BRICKS_SKIP = array( 'button', 'text-link', 'nav-menu', 'nav-nested', 'form', 'code', 'svg', 'icon', 'logo', 'search', 'breadcrumbs', 'pagination' );

	/**
	 * Plain text of a page built with Bricks, which keeps its content in
	 * post meta instead of post_content. '' when the page is not a Bricks page.
	 *
	 * @param WP_Post $post  Post.
	 * @param int     $limit Stop after about this many characters.
	 * @return string
	 */
	/**
	 * Every piece of text on a Bricks page, for content checks (placeholder
	 * text): all string settings of all its elements, whatever the element,
	 * plus the elements of the Bricks components it uses (an element with a
	 * `cid`) and the values the page gives their properties. Tags removed.
	 * '' when the page is not built with Bricks.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function bricks_all_text( WP_Post $post ) {
		if ( ! defined( 'BRICKS_VERSION' ) || 'bricks' !== get_post_meta( $post->ID, '_bricks_editor_mode', true ) ) {
			return '';
		}
		$elements = get_post_meta( $post->ID, '_bricks_page_content_2', true );
		if ( ! is_array( $elements ) ) {
			return '';
		}
		$components = array();
		foreach ( (array) get_option( defined( 'BRICKS_DB_COMPONENTS' ) ? BRICKS_DB_COMPONENTS : 'bricks_components', array() ) as $component ) {
			if ( is_array( $component ) && isset( $component['id'] ) ) {
				$components[ (string) $component['id'] ] = $component['elements'] ?? array();
			}
		}
		$strings = array();
		$used    = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			self::strings( $element['settings'] ?? array(), $strings );
			self::strings( $element['properties'] ?? array(), $strings );
			$cid = (string) ( $element['cid'] ?? '' );
			if ( '' !== $cid && isset( $components[ $cid ] ) && ! isset( $used[ $cid ] ) ) {
				$used[ $cid ] = true;
				foreach ( (array) $components[ $cid ] as $inner ) {
					self::strings( is_array( $inner ) ? ( $inner['settings'] ?? array() ) : array(), $strings );
				}
			}
		}
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( implode( ' ', $strings ) ) ) );
	}

	/**
	 * Collect string leaves of a settings array (CSS and code left out).
	 *
	 * @param mixed    $value Value.
	 * @param string[] $out   Collected strings.
	 */
	private static function strings( $value, array &$out ) {
		if ( is_string( $value ) ) {
			if ( '' !== trim( $value ) ) {
				$out[] = $value;
			}
			return;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $inner ) {
				if ( is_string( $key ) && ( 0 === strpos( $key, '_' ) || in_array( $key, array( 'code', 'css', 'customCss' ), true ) ) ) {
					continue; // Styles (_padding, _cssCustom...) and code are never page text.
				}
				self::strings( $inner, $out );
			}
		}
	}

	/**
	 * Headings on a Bricks page: the text of its Heading elements.
	 *
	 * @param WP_Post $post Post.
	 * @return string[]|null Null when the page is not built with Bricks.
	 */
	public static function bricks_headings( WP_Post $post ) {
		if ( ! defined( 'BRICKS_VERSION' ) || 'bricks' !== get_post_meta( $post->ID, '_bricks_editor_mode', true ) ) {
			return null;
		}
		$elements = get_post_meta( $post->ID, '_bricks_page_content_2', true );
		$out      = array();
		foreach ( is_array( $elements ) ? $elements : array() as $element ) {
			if ( 'heading' === ( $element['name'] ?? '' ) && ! empty( $element['settings']['text'] ) && is_string( $element['settings']['text'] ) ) {
				$text = trim( wp_strip_all_tags( Seoward_Resolver::spaced( $element['settings']['text'] ) ) );
				if ( '' !== $text ) {
					$out[] = $text;
				}
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Other page builders (text for {excerpt}, placeholder and keyword checks)
	 * ------------------------------------------------------------------ */

	/** Elementor widget settings that hold visible text. */
	const ELEMENTOR_TEXT = array( 'title', 'editor', 'text', 'description', 'description_text', 'title_text', 'tab_title', 'tab_content', 'testimonial_content', 'inner_text', 'alert_title', 'alert_description', 'caption' );

	/**
	 * Page text from whichever builder laid the page out: Bricks, Elementor,
	 * Breakdance, Oxygen or Divi. '' when none did (post_content is used).
	 *
	 * @param WP_Post $post  Post.
	 * @param int     $limit Rough most characters.
	 * @return string
	 */
	public static function builder_text( WP_Post $post, $limit = 2000 ) {
		$text = self::bricks_text( $post, $limit );
		if ( '' !== $text ) {
			return $text;
		}
		$parts = array();
		$add   = static function ( $value ) use ( &$parts ) {
			if ( is_string( $value ) ) {
				$value = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( Seoward_Resolver::spaced( $value ) ) ) );
				if ( '' !== $value ) {
					$parts[] = rtrim( $value, '.:' ) . '.';
				}
			}
		};
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			$data = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
			self::walk(
				is_array( $data ) ? $data : array(),
				static function ( $node ) use ( $add ) {
					foreach ( self::ELEMENTOR_TEXT as $key ) {
						$add( $node['settings'][ $key ] ?? null );
					}
				},
				'elements'
			);
		} elseif ( '' !== (string) get_post_meta( $post->ID, '_breakdance_data', true ) ) {
			$data = json_decode( (string) get_post_meta( $post->ID, '_breakdance_data', true ), true );
			$tree = is_array( $data ) && isset( $data['tree_json_string'] ) ? json_decode( (string) $data['tree_json_string'], true ) : $data;
			$tree = is_array( $tree ) ? $tree : array(); // Empty or broken data: no text, not a TypeError.
			array_walk_recursive(
				$tree,
				static function ( $value, $key ) use ( $add ) {
					if ( in_array( $key, array( 'text', 'title', 'content' ), true ) ) {
						$add( $value );
					}
				}
			);
		} elseif ( '' !== (string) get_post_meta( $post->ID, 'ct_builder_shortcodes', true ) ) {
			// Oxygen (classic): its shortcodes wrap the text.
			$add( preg_replace( '/\[\/?ct_[^\]]*\]/', ' ', (string) get_post_meta( $post->ID, 'ct_builder_shortcodes', true ) ) );
		} elseif ( false !== strpos( $post->post_content, '[et_pb_' ) ) {
			// Divi 4: text sits between its shortcodes in post_content, which strip_shortcodes() would drop.
			$add( preg_replace( '/\[\/?et_pb_[^\]]*\]/', ' ', $post->post_content ) );
		}
		return mb_substr( implode( ' ', $parts ), 0, max( 200, (int) $limit + 200 ) );
	}

	/**
	 * Headings from Bricks or Elementor ('heading' widgets), or null when the
	 * page was not laid out with either (then post_content is read).
	 *
	 * @param WP_Post $post Post.
	 * @return string[]|null
	 */
	public static function builder_headings( WP_Post $post ) {
		$bricks = self::bricks_headings( $post );
		if ( null !== $bricks ) {
			return $bricks;
		}
		if ( 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			return null;
		}
		$data = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
		$out  = array();
		self::walk(
			is_array( $data ) ? $data : array(),
			static function ( $node ) use ( &$out ) {
				if ( 'heading' === ( $node['widgetType'] ?? '' ) && ! empty( $node['settings']['title'] ) && is_string( $node['settings']['title'] ) ) {
					$out[] = trim( wp_strip_all_tags( $node['settings']['title'] ) );
				}
			},
			'elements'
		);
		return array_values( array_filter( $out ) );
	}

	/**
	 * Visit every node of a builder tree.
	 *
	 * @param array    $nodes    Nodes.
	 * @param callable $visit    Called with each node.
	 * @param string   $children Key of the child list.
	 */
	private static function walk( array $nodes, callable $visit, $children ) {
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$visit( $node );
			if ( ! empty( $node[ $children ] ) && is_array( $node[ $children ] ) ) {
				self::walk( $node[ $children ], $visit, $children );
			}
		}
	}

	public static function bricks_text( WP_Post $post, $limit = 2000 ) {
		if ( ! defined( 'BRICKS_VERSION' ) || 'bricks' !== get_post_meta( $post->ID, '_bricks_editor_mode', true ) ) {
			return '';
		}
		$elements = get_post_meta( $post->ID, '_bricks_page_content_2', true );
		if ( ! is_array( $elements ) ) {
			return '';
		}

		$parts = array();
		$size  = 0;
		foreach ( $elements as $element ) {
			if ( empty( $element['settings'] ) || ! is_array( $element['settings'] ) || in_array( $element['name'] ?? '', self::BRICKS_SKIP, true ) ) {
				continue;
			}
			foreach ( array( 'text', 'content', 'title', 'subtitle' ) as $key ) {
				if ( empty( $element['settings'][ $key ] ) || ! is_string( $element['settings'][ $key ] ) ) {
					continue;
				}
				// Dynamic data tags such as {post_title} are not text.
				$text = trim( preg_replace( '/\{[a-z_:\-]+[^}]*\}/i', '', wp_strip_all_tags( Seoward_Resolver::spaced( $element['settings'][ $key ] ) ) ) );
				if ( '' !== $text ) {
					$parts[] = rtrim( $text, '.:' ) . '.';
					$size   += strlen( $text );
				}
			}
			if ( $size > $limit ) {
				break;
			}
		}
		return implode( ' ', $parts );
	}

	/** @var array Posts whose Bricks content changed this request; 0 = the whole site. */
	private static $bricks_changed = array();

	public static function hooks() {
		// Bricks saves its content, header, footer and page settings straight
		// to post meta, which no save_post hook sees, so page caches kept
		// serving the old page. Clear them once the save request ends.
		add_action( 'added_post_meta', array( __CLASS__, 'bricks_meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'bricks_meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'bricks_meta_changed' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'flush_bricks_changes' ) );

		// The WordPress AI plugin's meta description experiment writes into
		// the active SEO plugin's field, and prints its own tag when it finds
		// none. Registered, its suggestions land in SEOWard's description
		// and no second tag is printed.
		add_filter( 'wpai_meta_description_seo_plugins', array( __CLASS__, 'wpai_register' ) );

		// WooCommerce: its Shop page's fields title the shop, its utility pages
		// stay out of the sitemap, and its own Product data joins our graph
		// instead of a second Product being printed.
		// Polylang and WPML: templates you wrote can be translated per language
		// (Languages > Translations, or WPML String Translation, group "SEOWard").
		add_action( 'admin_init', array( __CLASS__, 'register_strings' ) );

		if ( did_action( 'woocommerce_loaded' ) ) {
			self::woocommerce();
		} else {
			add_action( 'woocommerce_loaded', array( __CLASS__, 'woocommerce' ) );
		}

		// While Seoward prints, Bricks' own title, description, robots and
		// Open Graph tags would duplicate ours (its og:title on an archive is
		// the first post's). Their values are read as fallbacks instead.
		add_action(
			'wp',
			static function () {
				if ( self::standby() || is_admin() ) {
					return;
				}
				add_filter( 'bricks/frontend/disable_seo', '__return_true' );
				if ( Seoward_Social::settings()['enabled'] ) {
					add_filter( 'bricks/frontend/disable_opengraph', '__return_true' );
				}
			}
		);
	}

	/**
	 * Note a Bricks content change (`_bricks_page_*` meta). A template
	 * (header, footer, single...) can appear on every page, so it marks the
	 * whole site.
	 *
	 * @param int|int[] $meta_id  Meta ID(s).
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 */
	public static function bricks_meta_changed( $meta_id, $post_id, $meta_key ) {
		if ( ! defined( 'BRICKS_VERSION' ) || 0 !== strpos( (string) $meta_key, '_bricks_page_' ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		/**
		 * Filter whether Seoward clears page caches after a Bricks save.
		 *
		 * @param bool $clear   True.
		 * @param int  $post_id Post saved.
		 */
		if ( ! apply_filters( 'seoward_flush_on_bricks_save', true, $post_id ) ) {
			return;
		}
		$id                          = 'bricks_template' === get_post_type( $post_id ) ? 0 : (int) $post_id;
		self::$bricks_changed[ $id ] = true;
	}

	/**
	 * Add SEOWard to the WordPress AI plugin's list of SEO plugins.
	 *
	 * @param array $plugins Slug => { file, meta_key }.
	 * @return array
	 */
	public static function wpai_register( $plugins ) {
		$plugins            = is_array( $plugins ) ? $plugins : array();
		$plugins['seoward'] = array(
			'file'     => SEOWARD_BASENAME,
			'meta_key' => Seoward_Meta::PREFIX . 'description',
		);
		return $plugins;
	}

	/** String group name in Polylang and WPML. */
	const STRING_GROUP = 'SEOWard';

	/**
	 * Register the templates the owner wrote (defaults are only tokens) with
	 * Polylang or WPML String Translation.
	 */
	public static function register_strings() {
		$polylang = function_exists( 'pll_register_string' );
		$wpml     = has_action( 'wpml_register_single_string' );
		if ( ! $polylang && ! $wpml ) {
			return;
		}
		foreach ( (array) Seoward_Settings::get( 'templates' ) as $key => $template ) {
			foreach ( array( 'title', 'description' ) as $part ) {
				$text = isset( $template[ $part ] ) ? (string) $template[ $part ] : '';
				if ( '' === $text ) {
					continue;
				}
				$name = $key . ' ' . $part;
				if ( $polylang ) {
					pll_register_string( $name, $text, self::STRING_GROUP, 'description' === $part );
				}
				if ( $wpml ) {
					do_action( 'wpml_register_single_string', self::STRING_GROUP, $name, $text ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API hook.
				}
			}
		}
	}

	/**
	 * A template in the current language, when Polylang or WPML has a translation.
	 *
	 * @param string $key      Template key.
	 * @param array  $template From Seoward_Settings::template().
	 * @return array
	 */
	public static function translate_template( $key, array $template ) {
		foreach ( array( 'title', 'description' ) as $part ) {
			$text = (string) $template[ $part ];
			if ( '' === $text ) {
				continue;
			}
			if ( function_exists( 'pll__' ) ) {
				$text = pll__( $text );
			}
			$template[ $part ] = (string) apply_filters( 'wpml_translate_single_string', $text, self::STRING_GROUP, $key . ' ' . $part ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API hook.
		}
		return $template;
	}

	public static function woocommerce() {
		add_filter( 'seoward_archive_page', array( __CLASS__, 'wc_shop_page' ), 10, 2 );
		add_filter( 'seoward_sitemap_exclude_ids', array( __CLASS__, 'wc_utility_pages' ) );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'wc_product_schema' ), 20, 2 );
		add_filter( 'seoward_schema_graph', array( __CLASS__, 'wc_link_product' ), 20, 2 );
	}

	/**
	 * @param int    $page_id Page standing for the archive.
	 * @param string $type    Post type of the archive.
	 * @return int
	 */
	public static function wc_shop_page( $page_id, $type ) {
		if ( 'product' === $type && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
			return (int) wc_get_page_id( 'shop' );
		}
		return $page_id;
	}

	/**
	 * Cart, checkout and account pages: WooCommerce already asks search engines not to index them.
	 *
	 * @param int[] $ids IDs.
	 * @return int[]
	 */
	public static function wc_utility_pages( $ids ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $page ) : 0;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Give WooCommerce's Product an @id and tie it to SEOWard's WebPage.
	 *
	 * @param array      $markup  Product markup.
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function wc_product_schema( $markup, $product ) {
		if ( self::standby() || ! is_array( $markup ) || ! is_singular( 'product' ) || ! Seoward_Schema::settings()['enabled'] ) {
			return $markup;
		}
		$url                       = (string) wp_get_canonical_url( get_queried_object_id() );
		$markup['@id']             = $url . '#product';
		$markup['mainEntityOfPage'] = array( '@id' => $url . '#webpage' );
		return $markup;
	}

	/**
	 * Point SEOWard's WebPage at WooCommerce's Product on product pages,
	 * unless the page chose its own main subject in SEOWard.
	 *
	 * @param array      $graph Graph.
	 * @param array|null $page  Page facts.
	 * @return array
	 */
	public static function wc_link_product( $graph, $page ) {
		if ( ! $page || empty( $page['post'] ) || 'product' !== $page['post']->post_type || ! is_singular( 'product' ) ) {
			return $graph;
		}
		foreach ( $graph['@graph'] as $i => $node ) {
			if ( ( $node['@id'] ?? '' ) === $page['url'] . '#webpage' && empty( $node['mainEntity'] ) ) {
				$graph['@graph'][ $i ]['mainEntity'] = array( '@id' => $page['url'] . '#product' );
			}
		}
		return $graph;
	}

	/** @var array|null Bricks templates with their conditions, per request. */
	private static $bricks_templates = null;

	/**
	 * Bricks templates that lay out a kind of page (a SEOWard template key),
	 * read from their conditions, so the Titles screen can say which template
	 * renders it. Headers, footers and sections are left out.
	 *
	 * @param string $key Template key (pt_post, tax_category, author, home...).
	 * @return array List of { id, title, edit }.
	 */
	public static function bricks_templates_for( $key ) {
		if ( ! defined( 'BRICKS_VERSION' ) ) {
			return array();
		}
		if ( null === self::$bricks_templates ) {
			self::$bricks_templates = array();
			$ids                    = get_posts(
				array(
					'post_type'      => 'bricks_template',
					'post_status'    => 'publish',
					'posts_per_page' => 200,
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				$type = (string) get_post_meta( $id, '_bricks_template_type', true );
				if ( in_array( $type, array( 'header', 'footer', 'section', 'popup', 'password_protection' ), true ) ) {
					continue;
				}
				$settings                     = get_post_meta( $id, '_bricks_template_settings', true );
				self::$bricks_templates[ $id ] = array(
					'type'       => $type,
					'conditions' => is_array( $settings ) && ! empty( $settings['templateConditions'] ) && is_array( $settings['templateConditions'] ) ? $settings['templateConditions'] : array(),
				);
			}
		}
		$front = (int) get_option( 'page_on_front' );
		$out   = array();
		foreach ( self::$bricks_templates as $id => $tpl ) {
			$match = ( 'not_found' === $key && 'error' === $tpl['type'] ) || ( 'search' === $key && 'search' === $tpl['type'] );
			foreach ( $tpl['conditions'] as $c ) {
				if ( ! empty( $c['exclude'] ) ) {
					continue;
				}
				$main     = (string) ( $c['main'] ?? '' );
				$archives = (array) ( $c['archiveType'] ?? array() );
				if ( 0 === strpos( $key, 'pt_' ) && 'postType' === $main && in_array( substr( $key, 3 ), (array) ( $c['postType'] ?? array() ), true ) ) {
					$match = true;
				} elseif ( 'home' === $key && ( 'frontpage' === $main || ( 'ids' === $main && $front && in_array( (string) $front, array_map( 'strval', (array) ( $c['ids'] ?? array() ) ), true ) ) ) ) {
					$match = true;
				} elseif ( 'archiveType' === $main && 'archive' === $tpl['type'] ) {
					$wanted = 0 === strpos( $key, 'tax_' ) ? 'term' : ( 0 === strpos( $key, 'archive_' ) ? 'postType' : $key );
					if ( in_array( 'any', $archives, true ) && ( 0 === strpos( $key, 'tax_' ) || 0 === strpos( $key, 'archive_' ) || in_array( $key, array( 'author', 'date' ), true ) ) ) {
						$match = true;
					} elseif ( in_array( $wanted, $archives, true ) ) {
						$match = 'postType' !== $wanted || in_array( substr( $key, 8 ), (array) ( $c['archivePostTypes'] ?? array() ), true ) || empty( $c['archivePostTypes'] );
					}
				} elseif ( 0 === strpos( $key, 'tax_' ) && 'terms' === $main ) {
					foreach ( (array) ( $c['terms'] ?? array() ) as $term ) {
						if ( 0 === strpos( (string) $term, substr( $key, 4 ) . '::' ) ) {
							$match = true;
						}
					}
				} elseif ( 'search' === $key && 'search' === $main ) {
					$match = true;
				} elseif ( 'not_found' === $key && 'error' === $main ) {
					$match = true;
				}
			}
			if ( $match ) {
				$link  = get_permalink( $id );
				$out[] = array(
					'id'    => (int) $id,
					'title' => get_the_title( $id ),
					'edit'  => $link ? add_query_arg( 'bricks', 'run', $link ) : '',
				);
			}
		}
		return $out;
	}

	/** Clear caches for the Bricks saves of this request, once each. */
	public static function flush_bricks_changes() {
		if ( ! self::$bricks_changed ) {
			return;
		}
		foreach ( array_keys( self::$bricks_changed ) as $post_id ) {
			if ( $post_id ) {
				// Bricks saves leave post_modified alone; the sitemap's lastmod reads this too.
				update_post_meta( $post_id, self::BRICKS_MODIFIED, time() );
			}
		}
		if ( isset( self::$bricks_changed[0] ) ) {
			self::flush_cache();
		} else {
			foreach ( array_keys( self::$bricks_changed ) as $post_id ) {
				self::flush_cache( $post_id );
			}
		}
		self::$bricks_changed = array();
	}

	/**
	 * Clear page caches after Seoward (or a Bricks save) changes what a page
	 * prints, so visitors stop getting the old page. Uses each cache plugin's own API when it is
	 * active: W3 Total Cache, WP Rocket, LiteSpeed Cache, WP Super Cache,
	 * SiteGround Optimizer, WP Fastest Cache, Breeze.
	 *
	 * @param int|null $post_id A post to clear, or null for the whole site
	 *                          (templates, schema and settings touch every page).
	 * @return string[] Names of the caches cleared.
	 */
	public static function flush_cache( $post_id = null ) {
		$done = array();
		$all  = null === $post_id;

		if ( function_exists( 'w3tc_flush_all' ) ) {
			$all ? w3tc_flush_all() : w3tc_flush_post( $post_id );
			$done[] = 'W3 Total Cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			$all ? rocket_clean_domain() : rocket_clean_post( $post_id );
			$done[] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) ) {
			$all ? do_action( 'litespeed_purge_all' ) : do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed's own hooks.
			$done[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			$all ? wp_cache_clear_cache() : wp_cache_post_change( $post_id );
			$done[] = 'WP Super Cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache( $all ? null : get_permalink( $post_id ) );
			$done[] = 'SiteGround Optimizer';
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$all ? $GLOBALS['wp_fastest_cache']->deleteCache( true ) : do_action( 'wpfc_clear_post_cache_by_id', false, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Fastest Cache's own hook.
			$done[] = 'WP Fastest Cache';
		}
		if ( class_exists( 'Breeze_PurgeCache' ) ) {
			do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze's own hook.
			$done[] = 'Breeze';
		}
		if ( ! $all ) {
			clean_post_cache( $post_id );
		}

		/**
		 * Fires after Seoward cleared page caches, for caches it does not know
		 * (a host's server cache, a CDN).
		 *
		 * @param int|null $post_id Post cleared, or null for the whole site.
		 */
		do_action( 'seoward_flush_cache', $post_id );

		self::$flushed = array_values( array_unique( array_merge( self::$flushed, $done ) ) );
		return $done;
	}

	/**
	 * SEO and sharing values typed into a Bricks page's settings, so turning
	 * Bricks' own output off loses nothing. Empty strings where unset.
	 *
	 * @param WP_Post $post Post.
	 * @return array{title:string,description:string,sharing_title:string,sharing_description:string,sharing_image:int|string}
	 */
	public static function bricks_seo( WP_Post $post ) {
		$out = array(
			'title'               => '',
			'description'         => '',
			'sharing_title'       => '',
			'sharing_description' => '',
			'sharing_image'       => '',
		);
		if ( ! defined( 'BRICKS_VERSION' ) ) {
			return $out;
		}
		$settings = get_post_meta( $post->ID, defined( 'BRICKS_DB_PAGE_SETTINGS' ) ? BRICKS_DB_PAGE_SETTINGS : '_bricks_page_settings', true );
		if ( ! is_array( $settings ) ) {
			return $out;
		}
		$map = array(
			'title'               => 'documentTitle',
			'description'         => 'metaDescription',
			'sharing_title'       => 'sharingTitle',
			'sharing_description' => 'sharingDescription',
		);
		foreach ( $map as $key => $bricks_key ) {
			if ( empty( $settings[ $bricks_key ] ) || ! is_string( $settings[ $bricks_key ] ) ) {
				continue;
			}
			$value = $settings[ $bricks_key ];
			if ( false !== strpos( $value, '{' ) && function_exists( 'bricks_render_dynamic_data' ) ) {
				$value = bricks_render_dynamic_data( $value, $post->ID );
			}
			$out[ $key ] = trim( html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' ) );
		}
		if ( ! empty( $settings['sharingImage'] ) && is_array( $settings['sharingImage'] ) ) {
			$image                = $settings['sharingImage'];
			$out['sharing_image'] = ! empty( $image['id'] ) ? (int) $image['id'] : (string) ( $image['url'] ?? '' );
		}
		return $out;
	}

	/**
	 * Whether Seoward should print nothing on the front end.
	 *
	 * @return bool
	 */
	public static function standby() {
		$standby = '' !== self::other_seo_plugin() && ! Seoward_Settings::get( 'force_output' );
		/**
		 * Filter whether Seoward stays out of the page head.
		 *
		 * @param bool $standby True while another SEO plugin is active and output is not forced.
		 */
		return (bool) apply_filters( 'seoward_standby', $standby );
	}
}
