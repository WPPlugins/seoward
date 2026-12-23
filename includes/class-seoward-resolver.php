<?php
/**
 * What a page says about itself: one answer, one place.
 *
 * Resolution order for every value: the item's own field (post or term
 * meta), else the template for its context (post type, taxonomy, archive),
 * else the built-in default. The front end (Seoward_Head), the editor
 * preview (Seoward_REST) and, later, the abilities API all read from here,
 * so they can never disagree.
 *
 * Values are plain text with HTML entities decoded. Escape when printing.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Resolver {

	/** Longest description built from content (Google shows roughly this much). */
	const DESCRIPTION_LENGTH = 155;

	/** @var array|null|false Request cache; false = this request has nothing to say. */
	private static $current = null;

	/**
	 * The answer for the main query of this request, or null (feeds, embeds,
	 * admin, anything that is not a page).
	 *
	 * @return array|null
	 */
	public static function current() {
		if ( null === self::$current ) {
			$ctx           = self::request_context();
			self::$current = $ctx ? self::build( $ctx ) : false;
		}
		return self::$current ? self::$current : null;
	}

	/** Forget the request cache (tests, or after changing the query). */
	public static function reset() {
		self::$current = null;
	}

	/**
	 * The answer for one post as if it were being viewed, with unsaved
	 * editor values laid over the stored ones.
	 *
	 * @param WP_Post $post      Post.
	 * @param array   $overrides Field => value; null leaves the stored value.
	 * @return array
	 */
	public static function for_post( WP_Post $post, array $overrides = array() ) {
		return self::build(
			array(
				'key'   => self::post_key( $post ),
				'post'  => $post,
				'paged' => 1,
			),
			$overrides
		);
	}

	/**
	 * The answer for one term's archive (first page).
	 *
	 * @param WP_Term $term      Term.
	 * @param array   $overrides Field => value; null leaves the stored value.
	 * @return array
	 */
	public static function for_term( WP_Term $term, array $overrides = array() ) {
		return self::build(
			array(
				'key'   => 'tax_' . $term->taxonomy,
				'term'  => $term,
				'paged' => 1,
			),
			$overrides
		);
	}

	/**
	 * Render text with tokens for one post (schema fields use this).
	 *
	 * @param WP_Post $post Post.
	 * @param string  $text Text with tokens.
	 * @return string
	 */
	public static function render_for_post( WP_Post $post, $text ) {
		$ctx = array(
			'key'   => self::post_key( $post ),
			'post'  => $post,
			'paged' => 1,
		);
		return Seoward_Tokens::render( (string) $text, self::lookup( $ctx ), (string) Seoward_Settings::get( 'separator' ) );
	}

	/**
	 * One token's value for a post (custom JSON-LD uses this).
	 *
	 * @param WP_Post $post Post.
	 * @param string  $name Token name.
	 * @param string  $arg  Text after the colon, or ''.
	 * @return string
	 */
	public static function post_token( WP_Post $post, $name, $arg = '' ) {
		$lookup = self::lookup(
			array(
				'key'   => self::post_key( $post ),
				'post'  => $post,
				'paged' => 1,
			)
		);
		$value  = $lookup( $name, $arg );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Template key for a post: its own page type, or `home` for the static front page.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function post_key( WP_Post $post ) {
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
			return 'home';
		}
		return 'pt_' . $post->post_type;
	}

	/**
	 * Work out what the main query is showing.
	 *
	 * @return array|null Context: key, post|term|user, paged.
	 */
	private static function request_context() {
		if ( is_admin() || is_feed() || is_embed() || is_robots() || is_trackback() ) {
			return null;
		}

		$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		$ctx   = array( 'paged' => $paged );

		if ( is_front_page() && is_home() ) {
			$ctx['key'] = 'home';
		} elseif ( is_front_page() || is_home() || is_singular() ) {
			// The static front page, the posts page or any single item: all posts.
			$post = get_queried_object();
			if ( ! $post instanceof WP_Post ) {
				return null;
			}
			$ctx['post'] = $post;
			$ctx['key']  = self::post_key( $post );
			// The posts page is a listing: WordPress prints no canonical for it.
			$ctx['listing'] = is_home();
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term ) {
				return null;
			}
			$ctx['term'] = $term;
			$ctx['key']  = 'tax_' . $term->taxonomy;
		} elseif ( is_post_type_archive() ) {
			$type        = get_query_var( 'post_type' );
			$type        = is_array( $type ) ? reset( $type ) : $type;
			$ctx['key']  = 'archive_' . $type;
			$ctx['type'] = $type;
		} elseif ( is_author() ) {
			$user = get_queried_object();
			if ( ! $user instanceof WP_User ) {
				return null;
			}
			$ctx['user'] = $user;
			$ctx['key']  = 'author';
		} elseif ( is_date() ) {
			$ctx['key'] = 'date';
		} elseif ( is_search() ) {
			$ctx['key'] = 'search';
		} elseif ( is_404() ) {
			$ctx['key'] = 'not_found';
		} else {
			return null;
		}

		return $ctx;
	}

	/**
	 * Resolve title, description, robots and canonical for a context.
	 *
	 * @param array $ctx       Context from request_context(), for_post() or for_term().
	 * @param array $overrides Item field overrides (editor preview).
	 * @return array{key:string,title:string,description:string,noindex:bool,nofollow:bool,canonical:string,title_source:string,description_source:string,share_title:string,share_description:string,share_image:string}
	 */
	private static function build( array $ctx, array $overrides = array() ) {
		$template = Seoward_Compat::translate_template( $ctx['key'], Seoward_Settings::template( $ctx['key'] ) );
		$sep      = (string) Seoward_Settings::get( 'separator' );
		$lookup   = self::lookup( $ctx );

		if ( ! empty( $ctx['post'] ) ) {
			$item = Seoward_Meta::get( $ctx['post']->ID );
		} elseif ( ! empty( $ctx['term'] ) ) {
			$item = Seoward_Meta::get( $ctx['term']->term_id, 'term' );
		} elseif ( ! empty( $ctx['type'] ) && ( $page_id = (int) apply_filters( 'seoward_archive_page', 0, $ctx['type'] ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			// A post type archive that a page stands for (WooCommerce's Shop page): that page's own fields apply.
			$item = Seoward_Meta::get( $page_id );
		} else {
			$item = array_map(
				static function ( $field ) {
					return $field[1];
				},
				Seoward_Meta::fields()
			);
		}
		foreach ( $overrides as $field => $value ) {
			if ( null !== $value && array_key_exists( $field, $item ) ) {
				$item[ $field ] = $value;
			}
		}

		// A title or description typed into the Bricks page settings comes
		// after our own field and before the template (Bricks' output is off).
		$bricks = ! empty( $ctx['post'] ) ? Seoward_Compat::bricks_seo( $ctx['post'] ) : array();
		$from   = array();
		foreach ( array( 'title', 'description' ) as $field ) {
			if ( '' === trim( (string) $item[ $field ] ) && '' !== ( $bricks[ $field ] ?? '' ) ) {
				$item[ $field ] = $bricks[ $field ];
				$from[ $field ] = 'bricks';
			}
		}

		$title_source = '' !== trim( (string) $item['title'] ) ? ( $from['title'] ?? 'item' ) : 'template';
		$title        = Seoward_Tokens::render( 'template' !== $title_source ? $item['title'] : $template['title'], $lookup, $sep );
		if ( '' === $title ) {
			// A template that rendered to nothing: fall back to the built-in one.
			$title_source = 'default';
			$title        = Seoward_Tokens::render( Seoward_Settings::template_default( $ctx['key'] )['title'], $lookup, $sep );
		}

		$description_source = '' !== trim( (string) $item['description'] ) ? ( $from['description'] ?? 'item' ) : 'template';
		$description        = Seoward_Tokens::render( 'template' !== $description_source ? $item['description'] : $template['description'], $lookup, $sep );

		if ( 'noindex' === $item['robots'] ) {
			$noindex = true;
		} elseif ( 'index' === $item['robots'] ) {
			$noindex = false;
		} else {
			$noindex = ! empty( $template['noindex'] );
		}

		$canonical = (string) $item['canonical'];
		if ( '' === $canonical && ( empty( $ctx['post'] ) || ! empty( $ctx['listing'] ) ) ) {
			// WordPress prints canonicals for single items itself; we add the rest.
			$canonical = self::archive_url( $ctx );
		}

		// Sharing: our share field, else Bricks' sharing field, else the search value.
		$share = array();
		foreach ( array( 'title', 'description' ) as $field ) {
			$own = trim( (string) $item[ 'share_' . $field ] );
			if ( '' !== $own ) {
				$share[ $field ] = Seoward_Tokens::render( $own, $lookup, $sep );
			} elseif ( '' !== ( $bricks[ 'sharing_' . $field ] ?? '' ) ) {
				$share[ $field ] = $bricks[ 'sharing_' . $field ];
			} else {
				$share[ $field ] = 'title' === $field ? $title : $description;
			}
		}

		$result = array(
			'key'                => $ctx['key'],
			'title'              => $title,
			'description'        => $description,
			'noindex'            => $noindex,
			'nofollow'           => ! empty( $item['nofollow'] ),
			'nosnippet'          => ! empty( $item['nosnippet'] ),
			'robots_extra'       => (string) ( $item['robots_extra'] ?? '' ),
			'canonical'          => $canonical,
			'title_source'       => $title_source,
			'description_source' => '' === $description ? 'none' : $description_source,
			'share_title'        => $share['title'],
			'share_description'  => $share['description'],
			'share_image'        => (string) $item['share_image'],
		);

		/**
		 * Filter what Seoward resolved for a page.
		 *
		 * @param array $result Title, description, robots and canonical.
		 * @param array $ctx    Context: key, post/term/user, paged.
		 */
		return apply_filters( 'seoward_resolved', $result, $ctx );
	}

	/**
	 * Token values for a context. Each value is computed only when a template asks for it.
	 *
	 * @param array $ctx Context.
	 * @return callable
	 */
	private static function lookup( array $ctx ) {
		$post = isset( $ctx['post'] ) ? $ctx['post'] : null;
		$term = isset( $ctx['term'] ) ? $ctx['term'] : null;
		$user = isset( $ctx['user'] ) ? $ctx['user'] : null;
		if ( ! $user && $post ) {
			$user = get_userdata( (int) $post->post_author );
		}

		return static function ( $name, $arg ) use ( $ctx, $post, $term, $user ) {
			switch ( $name ) {
				case 'sep':
					return Seoward_Settings::get( 'separator' );
				case 'site':
					return self::plain( get_bloginfo( 'name' ) );
				case 'tagline':
					return self::plain( get_bloginfo( 'description' ) );
				case 'title':
					if ( $post ) {
						return self::post_title( $post );
					}
					return $term ? self::plain( $term->name ) : '';
				case 'excerpt':
					return $post ? self::excerpt( $post ) : '';
				case 'term':
					return $term ? self::plain( $term->name ) : '';
				case 'term_description':
					return $term ? Seoward_Tokens::shorten_px( self::plain( $term->description ), self::DESCRIPTION_LENGTH ) : '';
				case 'category':
					if ( ! $post || ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
						return '';
					}
					$main = Seoward_Meta::primary_term( $post, 'category' );
					$cats = $main ? array( $main ) : get_the_terms( $post, 'category' );
					return is_array( $cats ) && $cats ? self::plain( $cats[0]->name ) : '';
				case 'author':
					return $user ? self::plain( $user->display_name ) : '';
				case 'author_bio':
					return $user ? Seoward_Tokens::shorten_px( self::plain( $user->description ), self::DESCRIPTION_LENGTH ) : '';
				case 'date':
					return $post ? get_the_date( '', $post ) : '';
				case 'modified':
					return $post ? get_the_modified_date( '', $post ) : '';
				case 'post_type':
					$type = $post ? $post->post_type : ( isset( $ctx['type'] ) ? $ctx['type'] : '' );
					$obj  = $type ? get_post_type_object( $type ) : null;
					return $obj ? self::plain( $obj->labels->singular_name ) : '';
				case 'archive_title':
					return self::archive_title( $ctx );
				case 'search':
					return 'search' === $ctx['key'] ? self::plain( get_search_query( false ) ) : '';
				case 'page':
					return self::page_label( $ctx );
				case 'year':
					return wp_date( 'Y' );
				case 'field':
					return self::field( $arg, $post, $term );
			}
			/**
			 * Supply a value for a token Seoward does not know, e.g. `{eventward:date}`
			 * arrives as name 'eventward' with argument 'date'.
			 *
			 * @param string|null $value Null when unknown.
			 * @param string      $name  Token name.
			 * @param string      $arg   Text after the colon, or ''.
			 * @param array       $ctx   Context.
			 */
			return apply_filters( 'seoward_token', null, $name, $arg, $ctx );
		};
	}

	/**
	 * Every token a template or field can use, with what it prints (the
	 * templates screen and the abilities API both list these).
	 *
	 * @return array<string,string>
	 */
	public static function token_help() {
		return array(
			'{title}'            => __( 'Title of the post, page or term', 'seoward' ),
			'{site}'             => __( 'Site title', 'seoward' ),
			'{tagline}'          => __( 'Site tagline', 'seoward' ),
			'{sep}'              => __( 'The separator chosen in Settings', 'seoward' ),
			'{excerpt}'          => __( 'Excerpt, or the start of the content', 'seoward' ),
			'{page}'             => __( '"Page 2 of 5" past the first page, otherwise nothing', 'seoward' ),
			'{category}'         => __( 'First category of a post', 'seoward' ),
			'{term}'             => __( 'Category, tag or term name', 'seoward' ),
			'{term_description}' => __( 'Term description', 'seoward' ),
			'{archive_title}'    => __( 'Archive name, without "Category:" style prefixes', 'seoward' ),
			'{author}'           => __( 'Author name', 'seoward' ),
			'{author_bio}'       => __( 'Author biographical info', 'seoward' ),
			'{post_type}'        => __( 'Post type name, such as "Event"', 'seoward' ),
			'{date}'             => __( 'Publish date', 'seoward' ),
			'{modified}'         => __( 'Last updated date', 'seoward' ),
			'{year}'             => __( 'Current year', 'seoward' ),
			'{search}'           => __( 'What the visitor searched for', 'seoward' ),
			'{field:name}'       => __( 'A custom field (ACF or post meta) by name', 'seoward' ),
		);
	}

	/** Plain text from a WordPress string that may hold tags or entities. */
	private static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The excerpt, or the start of the content, shortened for a description.
	 * Never runs the_content filters (slow, and they print things).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function excerpt( WP_Post $post ) {
		return Seoward_Tokens::shorten_px( self::content_text( $post ), self::DESCRIPTION_LENGTH );
	}

	/**
	 * The excerpt, else the page's text: Bricks content when the page is
	 * built with Bricks (it lives in meta, not post_content), else
	 * post_content with blocks and shortcodes stripped.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function content_text( WP_Post $post ) {
		if ( post_password_required( $post ) ) {
			return '';
		}
		if ( has_excerpt( $post ) ) {
			return self::plain( $post->post_excerpt );
		}
		$bricks = Seoward_Compat::builder_text( $post );
		if ( '' !== $bricks ) {
			return self::plain( $bricks );
		}
		return self::plain( self::spaced( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ) );
	}

	/**
	 * A space where block-level tags end, so "<p>One</p><p>Two</p>" reads
	 * "One Two" once tags are stripped, not "OneTwo".
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function spaced( $html ) {
		return (string) preg_replace( '#<(?:br|/p|/h[1-6]|/li|/div|/td|/th|/blockquote|/section)\b[^>]*>#i', '$0 ', (string) $html );
	}

	/**
	 * A custom field's value for `{field:key}`. Protected (underscore) keys
	 * are refused, because authors can write tokens into their own posts.
	 *
	 * @param string       $key  Meta key.
	 * @param WP_Post|null $post Post.
	 * @param WP_Term|null $term Term.
	 * @return string
	 */
	private static function field( $key, $post, $term ) {
		if ( '' === $key || is_protected_meta( $key ) ) {
			return '';
		}
		if ( $post ) {
			$value = get_post_meta( $post->ID, $key, true );
		} elseif ( $term ) {
			$value = get_term_meta( $term->term_id, $key, true );
		} else {
			return '';
		}
		return is_scalar( $value ) ? self::plain( (string) $value ) : '';
	}

	/** "Page 2 of 5" past the first page, else ''. */
	private static function page_label( array $ctx ) {
		$paged = isset( $ctx['paged'] ) ? (int) $ctx['paged'] : 1;
		if ( $paged < 2 ) {
			return '';
		}
		global $wp_query;
		$listing = empty( $ctx['post'] ) || ! empty( $ctx['listing'] );
		$max     = ( $listing && $wp_query instanceof WP_Query ) ? (int) $wp_query->max_num_pages : 0;
		if ( $max > 1 ) {
			/* translators: 1: current page number, 2: number of pages. */
			return sprintf( __( 'Page %1$d of %2$d', 'seoward' ), $paged, $max );
		}
		/* translators: %d: current page number. */
		return sprintf( __( 'Page %d', 'seoward' ), $paged );
	}

	/** Archive heading without WordPress's "Category:" style prefixes. */
	private static function archive_title( array $ctx ) {
		if ( isset( $ctx['term'] ) ) {
			return self::plain( $ctx['term']->name );
		}
		if ( 'author' === $ctx['key'] && isset( $ctx['user'] ) ) {
			return self::plain( $ctx['user']->display_name );
		}
		if ( 'date' === $ctx['key'] ) {
			if ( is_day() ) {
				return get_the_date();
			}
			if ( is_month() ) {
				return get_the_date( _x( 'F Y', 'monthly archives date format', 'seoward' ) );
			}
			return get_the_date( _x( 'Y', 'yearly archives date format', 'seoward' ) );
		}
		if ( isset( $ctx['type'] ) ) {
			$obj = get_post_type_object( $ctx['type'] );
			return $obj ? self::plain( $obj->labels->name ) : '';
		}
		return '';
	}

	/**
	 * A post's title without WordPress's "Protected: " and "Private: " labels,
	 * which are for the site's own lists, not for search results.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function post_title( WP_Post $post ) {
		$bare = static function () {
			return '%s';
		};
		add_filter( 'protected_title_format', $bare, 99 );
		add_filter( 'private_title_format', $bare, 99 );
		$title = get_the_title( $post );
		remove_filter( 'protected_title_format', $bare, 99 );
		remove_filter( 'private_title_format', $bare, 99 );
		return self::plain( $title );
	}

	/**
	 * Canonical URL for a listing page (no query strings, page number kept).
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	private static function archive_url( array $ctx ) {
		switch ( $ctx['key'] ) {
			case 'home':
				$base = home_url( '/' );
				break;
			case 'author':
				$base = isset( $ctx['user'] ) ? get_author_posts_url( $ctx['user']->ID ) : '';
				break;
			case 'date':
			case 'search':
			case 'not_found':
				return ''; // Noindex by default, or not a real page.
			default:
				if ( isset( $ctx['post'] ) ) {
					$base = get_permalink( $ctx['post'] );
				} elseif ( isset( $ctx['term'] ) ) {
					$base = get_term_link( $ctx['term'] );
				} elseif ( isset( $ctx['type'] ) ) {
					$base = get_post_type_archive_link( $ctx['type'] );
				} else {
					$base = '';
				}
		}
		if ( ! is_string( $base ) || '' === $base ) {
			return '';
		}

		$paged = isset( $ctx['paged'] ) ? (int) $ctx['paged'] : 1;
		if ( $paged < 2 ) {
			return $base;
		}
		global $wp_rewrite;
		if ( $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks() && false === strpos( $base, '?' ) ) {
			return user_trailingslashit( trailingslashit( $base ) . $wp_rewrite->pagination_base . '/' . $paged, 'paged' );
		}
		return add_query_arg( 'paged', $paged, $base );
	}
}
