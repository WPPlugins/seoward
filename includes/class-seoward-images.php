<?php
/**
 * Image copies every reader can use: a JPEG or PNG stand-in for AVIF and
 * WebP files (schema logo, share images), and 1200x630 JPEG share cards.
 *
 * Copies are made only on saves (settings, posts, the CLI), never while a
 * visitor's page is built. They sit next to the original in the uploads
 * folder, are recorded in the attachment's meta (`_seoward_png`,
 * `_seoward_card`: the file name) and are deleted with the attachment.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Images {

	/** Formats every network and search engine reads (Facebook shows no AVIF, not every app shows WebP). */
	const RASTER = array( 'image/jpeg', 'image/png', 'image/gif' );

	/** Share card size (Open Graph's 1.91:1). */
	const CARD_W = 1200;
	const CARD_H = 630;

	/** Narrowest image worth turning into a card (smaller ones would be blown up). */
	const CARD_MIN = 600;

	const PNG_META  = '_seoward_png';
	const CARD_META = '_seoward_card';

	/** @var int[] Posts whose share image changed this request (cards are made at shutdown). */
	private static $queue = array();

	public static function hooks() {
		foreach ( array( 'added', 'updated' ) as $verb ) {
			add_action( "{$verb}_post_meta", array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
		add_action( 'update_option_' . Seoward_Settings::OPTION, array( __CLASS__, 'settings_changed' ) );
		add_action( 'add_option_' . Seoward_Settings::OPTION, array( __CLASS__, 'settings_changed' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'delete_copies' ) );
	}

	/**
	 * The image as a JPEG, PNG or GIF: itself, else Modern Image Formats'
	 * JPEG/PNG copy (`sources`), WordPress's original upload, or our own PNG
	 * copy. Null when there is none yet.
	 *
	 * @param array $image From Seoward_Social::image_info().
	 * @return array|null
	 */
	public static function raster( array $image ) {
		// The file served decides, not the attachment's type: Modern Image
		// Formats keeps a JPEG upload's type as image/jpeg but serves .avif.
		$served = (string) wp_check_filetype( (string) wp_parse_url( $image['url'], PHP_URL_PATH ) )['type'];
		if ( '' !== $served ) {
			$image['mime'] = $served;
		}
		if ( '' === $image['mime'] || in_array( $image['mime'], self::RASTER, true ) ) {
			return $image; // Unknown type (an outside URL without extension): leave it to the reader.
		}
		if ( ! $image['id'] ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $image['id'] );
		foreach ( array( 'image/jpeg', 'image/png' ) as $mime ) {
			if ( ! empty( $meta['sources'][ $mime ]['file'] ) ) {
				return array(
					'url'  => trailingslashit( dirname( $image['url'] ) ) . wp_basename( $meta['sources'][ $mime ]['file'] ),
					'mime' => $mime,
				) + $image;
			}
		}
		$original = wp_get_original_image_url( $image['id'] );
		$type     = $original ? wp_check_filetype( (string) wp_parse_url( $original, PHP_URL_PATH ) )['type'] : '';
		if ( in_array( $type, self::RASTER, true ) ) {
			// The original is bigger than the scaled copy whose size $image carries.
			$size = wp_getimagesize( (string) wp_get_original_image_path( $image['id'] ) );
			return array(
				'url'    => $original,
				'mime'   => $type,
				'width'  => $size ? (int) $size[0] : 0,
				'height' => $size ? (int) $size[1] : 0,
			) + $image;
		}
		$png = self::copy_url( $image['id'], self::PNG_META );
		if ( $png ) {
			return array(
				'url'  => $png,
				'mime' => 'image/png',
			) + $image;
		}
		return null;
	}

	/**
	 * Make a PNG copy of an AVIF or WebP attachment that has no JPEG/PNG
	 * version (for the schema logo: PNG keeps transparency).
	 *
	 * @param int $id Attachment ID.
	 * @return true|WP_Error True when a usable version exists afterwards.
	 */
	public static function make_png( $id ) {
		$image = Seoward_Social::image_info( (int) $id );
		if ( ! $image || self::raster( $image ) ) {
			return true;
		}
		$file = get_attached_file( $id );
		$dest = self::dest( $file, '-seoward.png' );
		$done = self::save( $file, $dest, 'image/png' );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		update_post_meta( $id, self::PNG_META, wp_basename( $dest ) );
		return true;
	}

	/**
	 * The share card for an attachment, if one was made: url, width, height, mime.
	 *
	 * @param int $id Attachment ID.
	 * @return array|null
	 */
	public static function card( $id ) {
		$url = $id ? self::copy_url( (int) $id, self::CARD_META ) : '';
		return $url ? array(
			'url'    => $url,
			'width'  => self::CARD_W,
			'height' => self::CARD_H,
			'id'     => (int) $id,
			'mime'   => 'image/jpeg',
		) : null;
	}

	/**
	 * Make a 1200x630 JPEG card from an attachment, cut from its middle.
	 * Skipped (true) when the image is already a 1.91:1 JPEG or PNG at least
	 * 1200 wide, or too small (under 600 wide) to fill a card well.
	 *
	 * @param int  $id    Attachment ID.
	 * @param bool $force Make it again even when one exists.
	 * @return bool|WP_Error True when a card exists or none is needed.
	 */
	public static function make_card( $id, $force = false ) {
		$id = (int) $id;
		if ( ! $id || ! wp_attachment_is_image( $id ) || ( ! $force && self::card( $id ) ) ) {
			return true;
		}
		$file = wp_get_original_image_path( $id );
		$file = $file && file_exists( $file ) ? $file : get_attached_file( $id );
		$size = $file ? wp_getimagesize( $file ) : false;
		if ( ! $size || $size[0] < self::CARD_MIN || $size[1] < self::CARD_MIN * self::CARD_H / self::CARD_W ) {
			return true;
		}
		$ratio = self::CARD_W / self::CARD_H;
		$image = Seoward_Social::image_info( $id );
		if ( $size[0] >= self::CARD_W && abs( $size[0] / $size[1] - $ratio ) < 0.03 && $image && self::raster( $image ) && in_array( self::raster( $image )['mime'], self::RASTER, true ) ) {
			return true; // Already the right shape and format.
		}

		if ( $size[0] / $size[1] > $ratio ) {
			$h = $size[1];
			$w = (int) round( $h * $ratio );
		} else {
			$w = $size[0];
			$h = (int) round( $w / $ratio );
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$cut = $editor->crop( (int) ( ( $size[0] - $w ) / 2 ), (int) ( ( $size[1] - $h ) / 2 ), $w, $h, self::CARD_W, self::CARD_H );
		if ( is_wp_error( $cut ) ) {
			return $cut;
		}
		$editor->set_quality( 82 );
		$saved = self::save_as( $editor, self::dest( get_attached_file( $id ), '-seoward-card.jpg' ), 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		update_post_meta( $id, self::CARD_META, wp_basename( $saved['path'] ) );
		return true;
	}

	/**
	 * The attachment a share image candidate points at, if it is in the media library.
	 *
	 * @param int|string $image Attachment ID or URL.
	 * @return int
	 */
	public static function attachment_id( $image ) {
		return is_int( $image ) ? $image : ( '' !== (string) $image ? (int) attachment_url_to_postid( (string) $image ) : 0 );
	}

	/**
	 * Make the cards a post's share image needs: its own share image, its
	 * Bricks sharing image or its featured image (the first one set).
	 *
	 * @param int $post_id Post ID.
	 * @return bool|WP_Error|null Null when the post has no library image to share.
	 */
	public static function cards_for_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, Seoward_Meta::post_types(), true ) || 'attachment' === $post->post_type ) {
			return null;
		}
		$bricks = Seoward_Compat::bricks_seo( $post );
		foreach ( array( (string) get_post_meta( $post->ID, Seoward_Meta::PREFIX . 'share_image', true ), (string) ( $bricks['sharing_image'] ?? '' ), (int) get_post_thumbnail_id( $post ) ) as $candidate ) {
			$id = self::attachment_id( $candidate );
			if ( $id ) {
				return self::make_card( $id );
			}
			if ( '' !== $candidate && 0 !== $candidate ) {
				return null; // An outside image: nothing to cut.
			}
		}
		return null;
	}

	/**
	 * A share image source changed: make its card when the request ends.
	 *
	 * @param mixed  $meta_ids  Meta ID(s).
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 */
	public static function meta_changed( $meta_ids, $object_id, $meta_key ) {
		if ( ! in_array( $meta_key, array( '_thumbnail_id', Seoward_Meta::PREFIX . 'share_image', '_bricks_page_settings' ), true ) || ! Seoward_Social::settings()['cards'] ) {
			return;
		}
		if ( ! self::$queue ) {
			add_action( 'shutdown', array( __CLASS__, 'run_queue' ) );
		}
		self::$queue[ (int) $object_id ] = true;
	}

	public static function run_queue() {
		foreach ( array_keys( self::$queue ) as $post_id ) {
			self::cards_for_post( $post_id );
		}
		self::$queue = array();
	}

	/**
	 * Settings saved: the logo may need a PNG copy, the default share image a card.
	 * Errors are reported where they matter (Seoward_Schema::effective(), Seoward_Social::warnings()).
	 */
	public static function settings_changed() {
		self::prepare_site();
	}

	/**
	 * Copies for the site-wide images: the schema logo and the default share image.
	 *
	 * @return array Image => true or the error message.
	 */
	public static function prepare_site() {
		$out  = array();
		$logo = Seoward_Schema::logo_attachment();
		if ( $logo ) {
			$done                                   = self::make_png( $logo );
			$out[ (string) wp_get_attachment_url( $logo ) ] = is_wp_error( $done ) ? $done->get_error_message() : true;
		}
		$default = self::attachment_id( Seoward_Social::settings()['default_image'] );
		if ( $default ) {
			// The card is what gets shared; an AVIF without a JPEG copy also needs a fallback.
			$done = Seoward_Social::settings()['cards'] ? self::make_card( $default ) : self::make_png( $default );

			$out[ (string) wp_get_attachment_url( $default ) ] = is_wp_error( $done ) ? $done->get_error_message() : true;
		}
		return $out;
	}

	/** An attachment is deleted: delete our copies of it too. */
	public static function delete_copies( $id ) {
		$file = get_attached_file( $id );
		if ( ! $file ) {
			return;
		}
		foreach ( array( self::PNG_META, self::CARD_META ) as $key ) {
			$name = (string) get_post_meta( $id, $key, true );
			if ( '' !== $name && wp_basename( $name ) === $name ) {
				wp_delete_file( trailingslashit( dirname( $file ) ) . $name );
			}
		}
	}

	/**
	 * URL of one of our copies, when its file is still there.
	 *
	 * @param int    $id  Attachment ID.
	 * @param string $key PNG_META or CARD_META.
	 * @return string
	 */
	private static function copy_url( $id, $key ) {
		$name = (string) get_post_meta( $id, $key, true );
		if ( '' === $name ) {
			return '';
		}
		$url = wp_get_attachment_url( $id );
		return $url ? trailingslashit( dirname( $url ) ) . rawurlencode( $name ) : '';
	}

	/**
	 * A file name next to the attachment's own: photo.avif => photo-seoward.png.
	 *
	 * @param string $file   Attachment file path.
	 * @param string $suffix Suffix with extension.
	 * @return string
	 */
	private static function dest( $file, $suffix ) {
		$info = pathinfo( (string) $file );
		return trailingslashit( $info['dirname'] ) . preg_replace( '/-scaled$/', '', $info['filename'] ) . $suffix;
	}

	/**
	 * Re-save an image in another format.
	 *
	 * @param string $file Source path.
	 * @param string $dest Destination path.
	 * @param string $mime Target type.
	 * @return true|WP_Error
	 */
	private static function save( $file, $dest, $mime ) {
		if ( ! $file || ! file_exists( $file ) ) {
			return new WP_Error( 'seoward_no_file', 'The image file is missing.' );
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return new WP_Error( 'seoward_no_editor', 'This server cannot open the image to make a JPEG or PNG copy (its image library has no AVIF or WebP support). Upload a PNG or JPEG instead.' );
		}
		$saved = self::save_as( $editor, $dest, $mime );
		return is_wp_error( $saved ) ? $saved : true;
	}

	/**
	 * Save in exactly this format: WordPress and Modern Image Formats map JPEG
	 * output to AVIF or WebP (`image_editor_output_format`), which would undo
	 * the point of the copy.
	 *
	 * @param WP_Image_Editor $editor Editor.
	 * @param string          $dest   Path.
	 * @param string          $mime   Type.
	 * @return array|WP_Error
	 */
	private static function save_as( $editor, $dest, $mime ) {
		$keep = static function () {
			return array();
		};
		add_filter( 'image_editor_output_format', $keep, PHP_INT_MAX );
		$saved = $editor->save( $dest, $mime );
		remove_filter( 'image_editor_output_format', $keep, PHP_INT_MAX );
		if ( ! is_wp_error( $saved ) && ( $saved['mime-type'] ?? $mime ) !== $mime ) {
			wp_delete_file( $saved['path'] );
			return new WP_Error( 'seoward_wrong_format', 'The image library saved another format than asked for.' );
		}
		return $saved;
	}
}
