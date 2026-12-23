<?php
/**
 * Registered post and term meta: the per-item overrides.
 *
 * Every key is underscore-prefixed (hidden from the classic Custom Fields
 * box), exposed to the REST API (the block editor writes it there) and
 * sanitised on write. An empty value means "use the template".
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Meta {

	const PREFIX = '_seoward_';

	/** Who may change SEO fields, beyond being able to edit the item (setting seo_access). */
	const ACCESS = array( 'authors', 'editors', 'admins' );

	/**
	 * Whether the current user may change an item's SEO fields: they can edit
	 * the item, and their role is allowed by Settings > Who can change SEO
	 * (agencies keep client editors away from titles and robots).
	 *
	 * @param string $kind 'post' or 'term'.
	 * @param int    $id   Object ID.
	 * @return bool
	 */
	public static function user_can( $kind, $id ) {
		$item = 'term' === $kind ? current_user_can( 'edit_term', (int) $id ) : current_user_can( 'edit_post', (int) $id );
		return $item && self::role_can();
	}

	/** Whether the current user's role may change SEO fields at all (Settings > Who can change SEO). */
	public static function role_can() {
		$access = (string) Seoward_Settings::get( 'seo_access' );
		if ( 'admins' === $access ) {
			$ok = current_user_can( 'manage_options' );
		} elseif ( 'editors' === $access ) {
			$ok = current_user_can( 'edit_others_posts' );
		} else {
			$ok = true;
		}
		/**
		 * Filter whether the current user may change SEO fields.
		 *
		 * @param bool   $ok     Allowed by the setting.
		 * @param string $access Setting: authors, editors or admins.
		 */
		return (bool) apply_filters( 'seoward_user_can_edit_seo', $ok, $access );
	}

	/** Item-level robots choice: '' follows the template. */
	const ROBOTS = array( '', 'index', 'noindex' );

	public static function hooks() {
		add_filter( 'post_link_category', array( __CLASS__, 'link_category' ), 10, 3 );
		// Late, so post types and taxonomies registered on init by other plugins exist.
		add_action( 'init', array( __CLASS__, 'register' ), 99 );
	}

	/** Page builders' template types: public for their editors, never pages of their own. */
	const BUILDER_TYPES = array( 'bricks_template', 'elementor_library', 'et_pb_layout', 'oxy_user_library', 'ct_template', 'fl-builder-template', 'brizy_template' );

	/** Public post types that can carry SEO fields. */
	public static function post_types() {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), self::BUILDER_TYPES ) );
		/**
		 * Filter the post types that get Seoward fields.
		 *
		 * @param string[] $types Post type names.
		 */
		return (array) apply_filters( 'seoward_post_types', $types );
	}

	/**
	 * Public taxonomies that belong to real content: not those only attached
	 * to page builders' templates (Bricks' template_tag and template_bundle).
	 *
	 * @return string[]
	 */
	public static function content_taxonomies() {
		$taxes = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			if ( array_diff( (array) $tax->object_type, self::BUILDER_TYPES ) ) {
				$taxes[] = $tax->name;
			}
		}
		return $taxes;
	}

	/** Public taxonomies that can carry SEO fields. */
	public static function taxonomies() {
		$taxes = array_values( array_diff( self::content_taxonomies(), array( 'post_format' ) ) );
		/**
		 * Filter the taxonomies that get Seoward fields.
		 *
		 * @param string[] $taxes Taxonomy names.
		 */
		return (array) apply_filters( 'seoward_taxonomies', $taxes );
	}

	/**
	 * REST exposure of a field. The focus keyword is never printed on the
	 * page, so it is only in the edit view (signed-in editors), not in the
	 * public /wp/v2 responses.
	 *
	 * @param string $key Field key.
	 * @return bool|array
	 */
	private static function rest_args( $key ) {
		if ( 'keyword' !== $key ) {
			return true;
		}
		return array( 'schema' => array( 'context' => array( 'edit' ) ) );
	}

	public static function register() {
		foreach ( self::post_types() as $type ) {
			// The REST API only exposes meta on post types that support custom fields.
			$object = get_post_type_object( $type );
			if ( $object && $object->show_in_rest ) {
				add_post_type_support( $type, 'custom-fields' );
			}
			// Per-page schema (posts only): JSON { type, fields, custom }, see Seoward_Schema_Types.
			register_post_meta(
				$type,
				Seoward_Schema_Types::META,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => array( 'Seoward_Schema_Types', 'sanitize' ),
					'show_in_rest'      => true,
					'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
						return self::user_can( 'post', $object_id );
					},
				)
			);
			foreach ( self::fields() as $key => $field ) {
				register_post_meta(
					$type,
					self::PREFIX . $key,
					array(
						'type'              => $field[0],
						'single'            => true,
						'default'           => $field[1],
						'sanitize_callback' => $field[2],
						'show_in_rest'      => self::rest_args( $key ),
						'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
							return self::user_can( 'post', $object_id );
						},
					)
				);
			}
		}

		foreach ( self::taxonomies() as $tax ) {
			register_term_meta(
				$tax,
				Seoward_Schema_Types::META,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => array( 'Seoward_Schema_Types', 'sanitize' ),
					'show_in_rest'      => true,
					'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
						return self::user_can( 'term', $object_id );
					},
				)
			);
			foreach ( self::fields() as $key => $field ) {
				register_term_meta(
					$tax,
					self::PREFIX . $key,
					array(
						'type'              => $field[0],
						'single'            => true,
						'default'           => $field[1],
						'sanitize_callback' => $field[2],
						'show_in_rest'      => self::rest_args( $key ),
						'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
							return self::user_can( 'term', $object_id );
						},
					)
				);
			}
		}
	}

	/**
	 * Field definitions: key => array( type, default, sanitizer ).
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			'title'             => array( 'string', '', array( __CLASS__, 'sanitize_line' ) ),
			'description'       => array( 'string', '', array( __CLASS__, 'sanitize_line' ) ),
			'robots'            => array( 'string', '', array( __CLASS__, 'sanitize_robots' ) ),
			'nofollow'          => array( 'boolean', false, 'rest_sanitize_boolean' ),
			// No text snippet in search results or AI answers (robots nosnippet).
			'nosnippet'         => array( 'boolean', false, 'rest_sanitize_boolean' ),
			'canonical'         => array( 'string', '', array( __CLASS__, 'sanitize_url' ) ),
			// Sharing (Open Graph / X): empty = the search title, description and the usual image.
			'share_title'       => array( 'string', '', array( __CLASS__, 'sanitize_line' ) ),
			'share_description' => array( 'string', '', array( __CLASS__, 'sanitize_line' ) ),
			'share_image'       => array( 'string', '', array( __CLASS__, 'sanitize_url' ) ),
			// Focus keyword: never printed, only checked against the page (Seoward_Items::keyword_report()).
			'keyword'           => array( 'string', '', array( __CLASS__, 'sanitize_line' ) ),
			// Extra robots rules, such as "noarchive, max-snippet:50" (ROBOTS_FLAGS and the max-* limits).
			'robots_extra'      => array( 'string', '', array( __CLASS__, 'sanitize_robots_extra' ) ),
			// The name this item has in breadcrumb trails, when the title is too long for one.
			'breadcrumb_title'  => array( 'string', '', array( __CLASS__, 'sanitize_line' ) ),
			// The post's main term (a term ID) when it has several: breadcrumbs, {category} and %category% permalinks use it.
			'primary_term'      => array( 'string', '', array( __CLASS__, 'sanitize_id' ) ),
		);
	}

	/**
	 * Every field for one post or term, with defaults.
	 *
	 * @param int    $id   Object ID.
	 * @param string $kind 'post' or 'term'.
	 * @return array
	 */
	public static function get( $id, $kind = 'post' ) {
		$values = array();
		foreach ( self::fields() as $key => $field ) {
			$value          = 'term' === $kind ? get_term_meta( $id, self::PREFIX . $key, true ) : get_post_meta( $id, self::PREFIX . $key, true );
			$values[ $key ] = '' === $value || null === $value ? $field[1] : $value;
		}
		$values['nofollow']  = (bool) $values['nofollow'];
		$values['nosnippet'] = (bool) $values['nosnippet'];
		return $values;
	}

	/**
	 * A submitted value through its field's sanitizer, for reading forms.
	 *
	 * @param string $key   Field key from fields().
	 * @param mixed  $value Unslashed value.
	 * @return mixed '' for an unknown field.
	 */
	public static function sanitize_field( $key, $value ) {
		$fields = self::fields();
		return isset( $fields[ $key ] ) ? call_user_func( $fields[ $key ][2], is_scalar( $value ) ? $value : '' ) : '';
	}

	/**
	 * Write one field through its sanitizer. Empty means "use the template",
	 * so it deletes rather than storing a blank.
	 *
	 * @param string $kind  'post' or 'term'.
	 * @param int    $id    Object ID.
	 * @param string $key   Field key (see fields()).
	 * @param mixed  $value Raw value.
	 * @return mixed The stored value ('' or false when cleared).
	 */
	public static function set( $kind, $id, $key, $value ) {
		$value = self::sanitize_field( $key, $value );
		$meta  = self::PREFIX . $key;

		if ( '' === $value || false === $value ) {
			'term' === $kind ? delete_term_meta( $id, $meta ) : delete_post_meta( $id, $meta );
		} else {
			'term' === $kind ? update_term_meta( $id, $meta, $value ) : update_post_meta( $id, $meta, $value );
		}
		return $value;
	}

	/** Robots rules a page may add beside noindex, nofollow and nosnippet. */
	const ROBOTS_FLAGS = array( 'noarchive', 'noimageindex', 'notranslate' );

	/**
	 * Extra robots rules as wp_robots takes them: rule => true or its value.
	 * Anything else typed is left out.
	 *
	 * @param string $value Such as "noarchive, max-snippet:50, max-image-preview:standard".
	 * @return array
	 */
	public static function robots_extra( $value ) {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', preg_replace( '/\s*:\s*/', ':', strtolower( (string) $value ) ) ) as $rule ) {
			if ( in_array( $rule, self::ROBOTS_FLAGS, true ) ) {
				$out[ $rule ] = true;
			} elseif ( preg_match( '/^(max-snippet|max-video-preview):(-?\d+)$/', $rule, $m ) ) {
				$out[ $m[1] ] = (string) max( -1, (int) $m[2] );
			} elseif ( preg_match( '/^max-image-preview:(none|standard|large)$/', $rule, $m ) ) {
				$out['max-image-preview'] = $m[1];
			}
		}
		return $out;
	}

	public static function sanitize_robots_extra( $value ) {
		$rules = array();
		foreach ( self::robots_extra( $value ) as $rule => $limit ) {
			$rules[] = true === $limit ? $rule : $rule . ':' . $limit;
		}
		return implode( ', ', $rules );
	}

	/** A positive ID as text, or ''. */
	public static function sanitize_id( $value ) {
		$id = absint( $value );
		return $id ? (string) $id : '';
	}

	/**
	 * The post's main term, when one is chosen and the post still has it.
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $taxonomy Only a term of this taxonomy ('' = any).
	 * @return WP_Term|null
	 */
	public static function primary_term( WP_Post $post, $taxonomy = '' ) {
		$id = (int) get_post_meta( $post->ID, self::PREFIX . 'primary_term', true );
		if ( ! $id ) {
			return null;
		}
		$term = get_term( $id );
		if ( ! $term instanceof WP_Term || ( '' !== $taxonomy && $term->taxonomy !== $taxonomy ) || ! has_term( $term->term_id, $term->taxonomy, $post ) ) {
			return null;
		}
		return $term;
	}

	/**
	 * The terms a post could have as its main one: those of its first
	 * hierarchical public taxonomy that has any (categories first).
	 *
	 * @param WP_Post $post Post.
	 * @return array<int,string> Term ID => name; empty when there is no choice to make.
	 */
	public static function primary_choices( WP_Post $post ) {
		$taxes = get_object_taxonomies( $post->post_type, 'objects' );
		if ( isset( $taxes['category'] ) ) {
			$taxes = array( 'category' => $taxes['category'] ) + $taxes;
		}
		foreach ( $taxes as $tax ) {
			if ( ! $tax->hierarchical || ! $tax->public ) {
				continue;
			}
			$terms = get_the_terms( $post, $tax->name );
			if ( is_array( $terms ) && $terms ) {
				return count( $terms ) > 1 ? wp_list_pluck( $terms, 'name', 'term_id' ) : array();
			}
		}
		return array();
	}

	/**
	 * `%category%` in a post's address: the main category when one is chosen.
	 *
	 * @param WP_Term $category Category WordPress chose.
	 * @param array   $cats     The post's categories.
	 * @param WP_Post $post     Post.
	 * @return WP_Term
	 */
	public static function link_category( $category, $cats, $post ) {
		if ( ! $post instanceof WP_Post || Seoward_Compat::standby() ) {
			return $category;
		}
		$main = self::primary_term( $post, 'category' );
		return $main ? $main : $category;
	}

	/** One line of plain text (titles and descriptions never hold line breaks). */
	public static function sanitize_line( $value ) {
		return trim( preg_replace( '/\s+/u', ' ', sanitize_textarea_field( (string) $value ) ) );
	}

	public static function sanitize_robots( $value ) {
		return in_array( $value, self::ROBOTS, true ) ? $value : '';
	}

	/** Absolute http(s) URLs only ("not a url" must not become http://notaurl). */
	public static function sanitize_url( $value ) {
		return Seoward_Schema::clean_url( $value );
	}
}
