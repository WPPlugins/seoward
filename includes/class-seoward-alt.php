<?php
/**
 * Image alt text.
 *
 * The media library's alt text (`_wp_attachment_image_alt`) is the one
 * source. SEOWard helps fill it and makes pages use it:
 *
 * - Pages (`fill`, on by default): the block and classic editors copy an
 *   image's alt into the post when it is inserted, so alt text added to the
 *   library later never reaches pages that already use the image. Images in
 *   content whose own alt is missing or empty get the library's, and so do
 *   images printed by wp_get_attachment_image() (Bricks, featured images).
 *   Nothing is changed in the database; text someone wrote is never replaced.
 * - Decorative images (`_seoward_decorative`, or Bricks' own
 *   `_bricks_media_decorative`) always print alt="" so screen readers skip them.
 * - From the file name (`fallback`, `on_upload`, both off): only names
 *   written in words become alt text (Seoward_Alt_Rules); camera names,
 *   screenshots and one-word names never do.
 * - Writing real descriptions needs someone to look at the picture: the
 *   Image alt screen lists images without one, and the list-images /
 *   update-image-alt abilities let an assistant that can see images write them.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Alt {

	const DECORATIVE        = '_seoward_decorative';
	const BRICKS_DECORATIVE = '_bricks_media_decorative';

	const FILTERS = array( 'missing', 'decorative', 'all' );

	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'setup' ) );
		add_action( 'add_attachment', array( __CLASS__, 'uploaded' ) );
	}

	public static function setup() {
		if ( Seoward_Compat::standby() || is_admin() ) {
			return; // The other SEO plugin decides; editors show what is stored.
		}
		$settings = self::settings();
		if ( $settings['fill'] || $settings['fallback'] ) {
			add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'attachment_attributes' ), 20, 2 );
			add_filter( 'wp_content_img_tag', array( __CLASS__, 'content_img' ), 10, 3 );
		}
	}

	/* ---------------------------------------------------------------------
	 * Settings (under `alt` in seoward_settings)
	 * ------------------------------------------------------------------ */

	public static function defaults() {
		return array(
			'fill'      => 1, // Pages use the library's alt where their copy of the image has none.
			'fallback'  => 0, // Images with no alt anywhere print one made from a file name written in words.
			'on_upload' => 0, // New uploads get alt text from such a file name.
		);
	}

	public static function settings() {
		$stored = Seoward_Settings::get( 'alt' );
		return array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::defaults() ) : array() );
	}

	/**
	 * @param array $raw Unslashed input.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$clean = self::settings();
		foreach ( array_keys( self::defaults() ) as $key ) {
			if ( array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = empty( $raw[ $key ] ) ? 0 : 1;
			}
		}
		return $clean;
	}

	/* ---------------------------------------------------------------------
	 * One image
	 * ------------------------------------------------------------------ */

	/** Whether an attachment is an image (SVG included, which wp_attachment_is_image() leaves out). */
	public static function is_image( $id ) {
		return 'attachment' === get_post_type( $id ) && 0 === strpos( (string) get_post_mime_type( $id ), 'image/' );
	}

	/** The library's alt text. */
	public static function alt( $id ) {
		return trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	/** Marked decorative here or in Bricks' media browser. */
	public static function decorative( $id ) {
		return (bool) get_post_meta( $id, self::DECORATIVE, true ) || (bool) get_post_meta( $id, self::BRICKS_DECORATIVE, true );
	}

	/** Alt text from the image's file name, or '' when the name does not describe it. */
	public static function suggestion( $id ) {
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		return sanitize_text_field( Seoward_Alt_Rules::from_filename( '' !== $file ? $file : get_the_title( $id ) ) );
	}

	/**
	 * Save an image's alt text and decorative mark.
	 *
	 * @param int       $id         Attachment ID.
	 * @param string    $alt        Alt text ('' clears it).
	 * @param bool|null $decorative Decorative (null: leave as it is).
	 * @return array|WP_Error { id, alt, decorative }.
	 */
	public static function set( $id, $alt, $decorative = null ) {
		$id = (int) $id;
		if ( ! self::is_image( $id ) ) {
			return new WP_Error( 'seoward_not_image', sprintf( 'No image with ID %d.', $id ) );
		}
		if ( null !== $decorative ) {
			if ( $decorative ) {
				update_post_meta( $id, self::DECORATIVE, 1 );
			} else {
				delete_post_meta( $id, self::DECORATIVE );
				delete_post_meta( $id, self::BRICKS_DECORATIVE ); // Unticked here means not decorative anywhere.
			}
		}
		$alt = self::decorative( $id ) ? '' : sanitize_text_field( Seoward_Alt_Rules::clean( $alt ) ); // Every way in (screen, abilities): plain text only.
		if ( '' === $alt ) {
			delete_post_meta( $id, '_wp_attachment_image_alt' );
		} else {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
		return array(
			'id'         => $id,
			'alt'        => $alt,
			'decorative' => self::decorative( $id ),
		);
	}

	/**
	 * A new upload: alt text from its file name when that is on and the name is words.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function uploaded( $id ) {
		if ( ! self::settings()['on_upload'] || ! self::is_image( $id ) || '' !== self::alt( $id ) ) {
			return;
		}
		$alt = sanitize_text_field( self::suggestion( $id ) ); // The name is percent-decoded: plain text only.
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------ */

	/**
	 * What an image with no alt of its own should print: '' (decorative or nothing known) or text.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private static function fallback_for( $id ) {
		if ( ! $id || self::decorative( $id ) ) {
			return '';
		}
		$settings = self::settings();
		$alt      = $settings['fill'] ? self::alt( $id ) : '';
		if ( '' === $alt && $settings['fallback'] ) {
			$alt = self::suggestion( $id );
		}
		return $alt;
	}

	/**
	 * wp_get_attachment_image(): core already used the library's alt; decorative and the file-name fallback are left.
	 *
	 * @param array   $attr       Attributes.
	 * @param WP_Post $attachment Attachment.
	 * @return array
	 */
	public static function attachment_attributes( $attr, $attachment ) {
		$have = trim( (string) ( $attr['alt'] ?? '' ) );
		// Text written for this spot (a builder's own alt field) differs from the library's: keep it.
		if ( '' === $have || ( self::decorative( $attachment->ID ) && self::alt( $attachment->ID ) === $have ) ) {
			$attr['alt'] = self::fallback_for( $attachment->ID );
		}
		return $attr;
	}

	/**
	 * An image in post content: fill a missing or empty alt.
	 *
	 * @param string $html    The img tag.
	 * @param string $context Where (the_content...).
	 * @param int    $id      Attachment ID (0 when unknown).
	 * @return string
	 */
	public static function content_img( $html, $context, $id ) {
		if ( ! $id || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		$tag = new WP_HTML_Tag_Processor( $html );
		if ( ! $tag->next_tag( 'img' ) ) {
			return $html;
		}
		$have = $tag->get_attribute( 'alt' );
		if ( is_string( $have ) && '' !== trim( $have ) ) {
			return $html; // The author's own words for this spot.
		}
		$tag->set_attribute( 'alt', self::fallback_for( (int) $id ) );
		return $tag->get_updated_html();
	}

	/* ---------------------------------------------------------------------
	 * Listing (Image alt screen and list-images)
	 * ------------------------------------------------------------------ */

	/**
	 * Meta query for a filter.
	 *
	 * @param string $filter missing|decorative|all.
	 * @return array
	 */
	private static function meta_query( $filter ) {
		$not_decorative = array(
			array(
				'key'     => self::DECORATIVE,
				'compare' => 'NOT EXISTS',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => self::BRICKS_DECORATIVE,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::BRICKS_DECORATIVE,
					'value'   => array( '', '0' ),
					'compare' => 'IN',
				),
			),
		);
		if ( 'decorative' === $filter ) {
			return array(
				'relation' => 'OR',
				array(
					'key'   => self::DECORATIVE,
					'value' => '1',
				),
				array(
					'key'   => self::BRICKS_DECORATIVE,
					'value' => '1',
				),
			);
		}
		if ( 'missing' === $filter ) {
			return array_merge(
				array(
					'relation' => 'AND',
					array(
						'relation' => 'OR',
						array(
							'key'     => '_wp_attachment_image_alt',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'   => '_wp_attachment_image_alt',
							'value' => '',
						),
					),
				),
				$not_decorative
			);
		}
		return array();
	}

	/**
	 * Images in the library.
	 *
	 * @param array $input { filter, search, page, per_page }.
	 * @return array { items, total, page, pages }.
	 */
	public static function query( array $input ) {
		$filter   = in_array( $input['filter'] ?? '', self::FILTERS, true ) ? $input['filter'] : 'missing';
		$per_page = min( 100, max( 1, (int) ( $input['per_page'] ?? 30 ) ) );
		$args     = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'orderby'        => 'date',
			'order'          => 'DESC',
			'posts_per_page' => $per_page,
			'paged'          => max( 1, (int) ( $input['page'] ?? 1 ) ),
			'meta_query'     => self::meta_query( $filter ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin list, paged.
		);
		if ( '' !== (string) ( $input['search'] ?? '' ) ) {
			$args['s'] = (string) $input['search'];
		}
		$query = new WP_Query( $args );
		$pages = (int) $query->max_num_pages;
		if ( $pages && $args['paged'] > $pages ) {
			$args['paged'] = $pages; // Past the end (the last few were just filled in): show the last page.
			$query         = new WP_Query( $args );
		}
		return array(
			'items'  => array_map( array( __CLASS__, 'row' ), $query->posts ),
			'filter' => $filter,
			'total'  => (int) $query->found_posts,
			'page'   => $args['paged'],
			'pages'  => $pages,
		);
	}

	/** How many images there are, without alt text, and decorative. */
	public static function counts() {
		$count = function ( $filter ) {
			$query = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'post_mime_type' => 'image',
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'meta_query'     => self::meta_query( $filter ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- counted once per screen.
				)
			);
			return (int) $query->found_posts;
		};
		return array(
			'all'        => $count( 'all' ),
			'missing'    => $count( 'missing' ),
			'decorative' => $count( 'decorative' ),
		);
	}

	/**
	 * One image for the screen and the abilities.
	 *
	 * @param WP_Post $post Attachment.
	 * @return array
	 */
	public static function row( WP_Post $post ) {
		$parent = $post->post_parent ? get_post( $post->post_parent ) : null;
		$view   = wp_get_attachment_image_src( $post->ID, 'medium_large' );
		$thumb  = wp_get_attachment_image_src( $post->ID, 'thumbnail' );
		$meta   = wp_get_attachment_metadata( $post->ID );
		return array(
			'id'         => $post->ID,
			'filename'   => wp_basename( (string) get_post_meta( $post->ID, '_wp_attached_file', true ) ),
			'title'      => get_the_title( $post ),
			'caption'    => wp_strip_all_tags( $post->post_excerpt ),
			'alt'        => self::alt( $post->ID ),
			'decorative' => self::decorative( $post->ID ),
			'suggestion' => self::suggestion( $post->ID ),
			'image_url'  => $view ? $view[0] : (string) wp_get_attachment_url( $post->ID ),
			'thumb_url'  => $thumb ? $thumb[0] : (string) wp_get_attachment_url( $post->ID ),
			'width'      => (int) ( $meta['width'] ?? 0 ),
			'height'     => (int) ( $meta['height'] ?? 0 ),
			'edit_url'   => (string) get_edit_post_link( $post->ID, 'raw' ),
			'used_on'    => $parent && 'publish' === $parent->post_status ? array(
				'post_id' => $parent->ID,
				'title'   => get_the_title( $parent ),
				'url'     => (string) get_permalink( $parent ),
			) : null,
		);
	}
}
