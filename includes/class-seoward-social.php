<?php
/**
 * Social sharing: Open Graph and X (Twitter) card tags, from the same
 * resolved title, description and URL as the search tags.
 *
 * Title and description: the page's share fields, else its Bricks sharing
 * fields, else the search title and description (Seoward_Resolver). Image
 * order: the page's share image, its Bricks sharing image, its featured
 * image, the default share image from Settings, then the schema logo when
 * it is big enough. AVIF and WebP are swapped for their JPEG/PNG copy, or skipped
 * when there is none (Facebook shows no AVIF). While Seoward prints, Bricks' own Open Graph tags are switched off
 * (they repeat the post title, and on archives show the first post's).
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Social {

	/** Smallest image the big networks will show. */
	const MIN_IMAGE = 200;

	/** Narrowest image worth a large card (1200x630 is ideal). */
	const LARGE_IMAGE = 600;

	/** Settings with defaults (stored under `social` in seoward_settings). */
	public static function defaults() {
		return array(
			'enabled'       => 1,
			'default_image' => '',
			'cards'         => 1, // Share 1200x630 JPEG cards cut from library images (made on save).
		);
	}

	public static function settings() {
		$stored = Seoward_Settings::get( 'social' );
		return array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::defaults() ) : array() );
	}

	/**
	 * @param array $raw Unslashed input.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		return array(
			'enabled'       => empty( $raw['enabled'] ) ? 0 : 1,
			'default_image' => isset( $raw['default_image'] ) ? Seoward_Schema::clean_url( $raw['default_image'] ) : '',
			'cards'         => isset( $raw['cards'] ) ? ( empty( $raw['cards'] ) ? 0 : 1 ) : self::settings()['cards'],
		);
	}

	/**
	 * The tags for the main query, as property => content pairs (the same
	 * property can repeat, so it is a list).
	 *
	 * @param array $resolved Seoward_Resolver::current().
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function tags( array $resolved ) {
		if ( ! self::settings()['enabled'] ) {
			return array();
		}
		$object = get_queried_object();
		$post   = $object instanceof WP_Post && ! is_home() ? $object : null;

		// The resolver has already chosen between the share fields, Bricks' sharing fields and the search values.
		$title       = $resolved['share_title'];
		$description = $resolved['share_description'];

		$tags = array(
			array( 'og:locale', get_locale() ),
			array( 'og:type', $post && 'post' === $post->post_type ? 'article' : 'website' ),
			array( 'og:title', $title ),
		);
		if ( '' !== $description ) {
			$tags[] = array( 'og:description', $description );
		}
		$url = self::url( $resolved, $post );
		if ( '' !== $url ) {
			$tags[] = array( 'og:url', $url );
		}
		$tags[] = array( 'og:site_name', wp_strip_all_tags( get_bloginfo( 'name' ) ) );

		if ( $post && 'post' === $post->post_type ) {
			$tags[] = array( 'article:published_time', get_post_time( 'c', true, $post ) );
			$tags[] = array( 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
		}

		$image = self::image( $post, $resolved );
		if ( $image ) {
			$tags[] = array( 'og:image', $image['url'] );
			if ( ! empty( $image['width'] ) ) {
				$tags[] = array( 'og:image:width', (string) $image['width'] );
				$tags[] = array( 'og:image:height', (string) $image['height'] );
			}
		}
		// A large card only for a real picture: a logo or site icon fallback is
		// square and small, so it gets the small card.
		$large  = $image && 'logo' !== $image['source'] && ( ! $image['width'] || $image['width'] >= self::LARGE_IMAGE );
		$tags[] = array( 'twitter:card', $large ? 'summary_large_image' : 'summary' );

		/**
		 * Filter the Open Graph and X card tags before they are printed.
		 *
		 * @param array $tags     List of array( property, content ).
		 * @param array $resolved What Seoward resolved for the page.
		 */
		return apply_filters( 'seoward_social_tags', $tags, $resolved );
	}

	/** Print the tags (called from Seoward_Head::output()). */
	public static function output( array $resolved ) {
		foreach ( self::tags( $resolved ) as $tag ) {
			if ( '' === (string) $tag[1] ) {
				continue;
			}
			$attr = 0 === strpos( $tag[0], 'twitter:' ) ? 'name' : 'property';
			if ( in_array( $tag[0], array( 'og:url', 'og:image', 'twitter:image' ), true ) ) {
				printf( '<meta %s="%s" content="%s">' . "\n", esc_attr( $attr ), esc_attr( $tag[0] ), esc_url( $tag[1] ) );
			} else {
				printf( '<meta %s="%s" content="%s">' . "\n", esc_attr( $attr ), esc_attr( $tag[0] ), esc_attr( $tag[1] ) );
			}
		}
	}

	/**
	 * The page's address: its canonical, else its permalink, else the listing
	 * address. Nothing on 404s and search results.
	 *
	 * @param array        $resolved Resolver result.
	 * @param WP_Post|null $post     Single item, if any.
	 * @return string
	 */
	private static function url( array $resolved, $post ) {
		if ( is_404() || is_search() ) {
			return '';
		}
		if ( '' !== $resolved['canonical'] ) {
			return $resolved['canonical'];
		}
		return $post ? (string) get_permalink( $post ) : '';
	}

	/**
	 * What one page is shared with, for the editor preview and the abilities.
	 *
	 * @param WP_Post|null $post     Single item (null for terms).
	 * @param array        $resolved Resolver result.
	 * @return array enabled, title, description, image (url, width, height, source) or null, skipped.
	 */
	public static function summary( $post, array $resolved ) {
		if ( $post instanceof WP_Post && (int) get_option( 'page_for_posts' ) === $post->ID ) {
			$post = null; // The posts page is a listing: tags() gives it no featured image either.
		}
		self::$skipped = array();
		$image         = self::image( $post, $resolved );
		return array(
			'enabled'     => (bool) self::settings()['enabled'],
			'title'       => $resolved['share_title'],
			'description' => $resolved['share_description'],
			'image'       => $image ? array(
				'url'    => $image['url'],
				'width'  => (int) $image['width'],
				'height' => (int) $image['height'],
				'source' => $image['source'],
			) : null,
			'skipped'     => array_values( array_unique( self::$skipped ) ),
		);
	}

	/**
	 * The image a page is shared with: its own share image, its Bricks
	 * sharing image, its featured image, the default share image, the logo.
	 * Public for the editor preview and the abilities.
	 *
	 * @param WP_Post|null $post     Single item (null for listings and terms).
	 * @param array        $resolved Resolver result (its share_image).
	 * @return array|null url, width, height, id, mime, source (page, bricks, featured, default or logo).
	 */
	public static function image( $post, array $resolved ) {
		$bricks     = $post ? Seoward_Compat::bricks_seo( $post ) : array();
		$candidates = array();
		if ( '' !== ( $resolved['share_image'] ?? '' ) ) {
			$candidates[] = array( $resolved['share_image'], 'page' );
		}
		if ( ! empty( $bricks['sharing_image'] ) ) {
			$candidates[] = array( $bricks['sharing_image'], 'bricks' );
		}
		if ( $post && has_post_thumbnail( $post ) ) {
			$candidates[] = array( (int) get_post_thumbnail_id( $post ), 'featured' );
		}
		$default = self::settings()['default_image'];
		if ( '' !== $default ) {
			$candidates[] = array( $default, 'default' );
		}
		$logo = Seoward_Schema::logo();
		if ( $logo ) {
			$candidates[] = array( $logo['url'], 'logo' );
		}

		$cards = self::settings()['cards'];
		foreach ( $candidates as $candidate ) {
			// A 1200x630 JPEG card cut from a library picture, where one was made (never from the logo).
			$card = $cards && 'logo' !== $candidate[1] ? Seoward_Images::card( Seoward_Images::attachment_id( $candidate[0] ) ) : null;
			if ( $card ) {
				return $card + array( 'source' => $candidate[1] );
			}
			$image = self::image_info( $candidate[0] );
			$image = $image ? self::shareable( $image ) : null;
			if ( $image && ( empty( $image['width'] ) || ( $image['width'] >= self::MIN_IMAGE && $image['height'] >= self::MIN_IMAGE ) ) ) {
				return $image + array( 'source' => $candidate[1] );
			}
		}
		return null;
	}

	/**
	 * URL and size for an attachment ID or an image URL (size unknown for
	 * images outside the media library).
	 *
	 * @param int|string $image Attachment ID or URL.
	 * @return array|null
	 */
	public static function image_info( $image ) {
		$id = is_int( $image ) ? $image : attachment_url_to_postid( (string) $image );
		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				return array(
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'id'     => $id,
					'mime'   => (string) get_post_mime_type( $id ),
				);
			}
		}
		return is_string( $image ) && '' !== $image ? array(
			'url'    => $image,
			'width'  => 0,
			'height' => 0,
			'id'     => 0,
			'mime'   => (string) wp_check_filetype( (string) wp_parse_url( $image, PHP_URL_PATH ) )['type'],
		) : null;
	}

	/**
	 * Plain-language problems with the fallback images, for the abilities
	 * and the Settings screen.
	 *
	 * @return string[]
	 */
	public static function warnings() {
		$out     = array();
		$default = self::settings()['default_image'];
		$usable  = false;
		if ( '' !== $default ) {
			$image = self::image_info( $default );
			if ( ! $image || ! self::shareable( $image ) ) {
				$out[] = 'The default share image is AVIF or WebP with no JPEG or PNG copy, so it is skipped (Facebook cannot show AVIF). Use a JPEG or PNG, ideally 1200x630.';
			} else {
				$usable = true;
			}
		} else {
			$out[] = 'No default share image: pages without a featured image fall back to the logo with a small card. Set one (JPEG or PNG, ideally 1200x630).';
		}
		if ( ! $usable ) {
			$logo = Seoward_Schema::logo();
			if ( $logo && ! self::shareable( $logo ) ) {
				$out[] = 'The logo is AVIF or WebP with no JPEG or PNG copy, so pages without a featured image are shared without a picture.';
			}
		}
		return $out;
	}

	/** Formats every network previews (Facebook shows no AVIF, and not every app shows WebP). */
	const SHAREABLE = Seoward_Images::RASTER;

	/** @var string[] Images passed over this request for their format, for the abilities' notes. */
	public static $skipped = array();

	/**
	 * A version of an image every network can show: itself when it is a
	 * JPEG, PNG or GIF, else the JPEG/PNG copy Modern Image Formats keeps
	 * (`sources` in the attachment metadata) or WordPress's original upload.
	 * Null when there is none.
	 *
	 * @param array $image From image_info().
	 * @return array|null
	 */
	public static function shareable( array $image ) {
		$raster = Seoward_Images::raster( $image );
		if ( ! $raster ) {
			self::$skipped[] = $image['url'];
		}
		return $raster;
	}
}
