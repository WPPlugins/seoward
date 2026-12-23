<?php
/**
 * Change history: what changed in SEOWard, by whom, so nothing "changes on
 * its own" without a trace, and one change can be put back.
 *
 * Per item: the last ITEM_MAX changes to its SEO fields, kept in the item's
 * own meta (`_seoward_history`), recorded on every path that writes them
 * (block editor, classic box, Quick Edit, Bulk editor, import, abilities)
 * by watching the meta itself. Site-wide: the last SITE_MAX settings saves
 * (which parts changed) in the option `seoward_settings_log`, not autoloaded.
 * No table, nothing on the front end.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_History {

	const META     = '_seoward_history';
	const OPTION   = 'seoward_settings_log';
	const ITEM_MAX = 10;
	const SITE_MAX = 20;

	/** Fields whose changes are kept (the share and keyword fields follow these). */
	const FIELDS = array( 'title', 'description', 'robots', 'nofollow', 'nosnippet', 'canonical', 'share_title', 'share_description', 'share_image', 'keyword', 'robots_extra', 'breadcrumb_title', 'primary_term', 'schema' );

	/** Longest value kept whole; schema (JSON) is always kept whole so it can be put back. */
	const TEXT_MAX = 500;

	/** @var string Where the change comes from, when the caller knows better than the request (a revert). */
	private static $via = '';

	public static function hooks() {
		foreach ( array( 'post', 'term' ) as $kind ) {
			add_filter( "update_{$kind}_metadata", array( __CLASS__, 'before_update' ), 10, 4 );
			add_filter( "add_{$kind}_metadata", array( __CLASS__, 'before_add' ), 10, 4 );
			add_filter( "delete_{$kind}_metadata", array( __CLASS__, 'before_delete' ), 10, 3 );
		}
		add_action( 'update_option_' . Seoward_Settings::OPTION, array( __CLASS__, 'settings_saved' ), 10, 2 );
	}

	/** Which tracked field a meta key is, or ''. */
	private static function field( $meta_key ) {
		$meta_key = (string) $meta_key;
		if ( 0 !== strpos( $meta_key, Seoward_Meta::PREFIX ) ) {
			return '';
		}
		$field = substr( $meta_key, strlen( Seoward_Meta::PREFIX ) );
		return in_array( $field, self::FIELDS, true ) ? $field : '';
	}

	/** The kind from the current filter name. */
	private static function kind() {
		return false !== strpos( (string) current_filter(), '_term_' ) ? 'term' : 'post';
	}

	public static function before_update( $check, $object_id, $meta_key, $value ) {
		$field = self::field( $meta_key );
		// No value yet: WordPress turns this update into an add, which records it.
		if ( '' !== $field && metadata_exists( self::kind(), (int) $object_id, $meta_key ) ) {
			$kind = self::kind();
			$old  = 'term' === $kind ? get_term_meta( $object_id, $meta_key, true ) : get_post_meta( $object_id, $meta_key, true );
			self::record( $kind, (int) $object_id, $field, $old, $value );
		}
		return $check;
	}

	public static function before_add( $check, $object_id, $meta_key, $value ) {
		$field = self::field( $meta_key );
		if ( '' !== $field ) {
			$kind = self::kind();
			$old  = 'term' === $kind ? get_term_meta( $object_id, $meta_key, true ) : get_post_meta( $object_id, $meta_key, true );
			self::record( $kind, (int) $object_id, $field, $old, $value );
		}
		return $check;
	}

	public static function before_delete( $check, $object_id, $meta_key ) {
		$field = self::field( $meta_key );
		if ( '' !== $field && $object_id ) {
			$kind = self::kind();
			$old  = 'term' === $kind ? get_term_meta( $object_id, $meta_key, true ) : get_post_meta( $object_id, $meta_key, true );
			self::record( $kind, (int) $object_id, $field, $old, '' );
		}
		return $check;
	}

	/**
	 * Say where the next changes come from (an AI agent's ability call), until cleared with ''.
	 *
	 * @param string $via One word, such as 'ability'.
	 */
	public static function set_via( $via ) {
		self::$via = sanitize_key( (string) $via );
	}

	/** Where a change came from, in one word. */
	private static function via() {
		if ( '' !== self::$via ) {
			return self::$via;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'editor'; // Abilities say so themselves through set_via() (Seoward_Agents::wrap()).
		}
		return wp_doing_ajax() ? 'quick_edit' : 'admin';
	}

	/**
	 * Keep one change, newest first.
	 *
	 * @param string $kind  post or term.
	 * @param int    $id    Object ID.
	 * @param string $field Field.
	 * @param mixed  $old   Value before.
	 * @param mixed  $new   Value after.
	 */
	private static function record( $kind, $id, $field, $old, $new ) {
		$old = is_scalar( $old ) ? (string) $old : '';
		$new = is_scalar( $new ) ? (string) $new : '';
		if ( $old === $new || ! $id ) {
			return;
		}
		$log = 'term' === $kind ? get_term_meta( $id, self::META, true ) : get_post_meta( $id, self::META, true );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'at'    => time(),
				'user'  => get_current_user_id(),
				'via'   => self::via(),
				'field' => $field,
				'old'   => 'schema' === $field ? $old : mb_substr( $old, 0, self::TEXT_MAX ),
				// The new schema is what is stored now, or the old value of the next change: only a note of it is kept.
				'new'   => mb_substr( $new, 0, self::TEXT_MAX ),
			)
		);
		$log = array_slice( $log, 0, self::ITEM_MAX );
		// Straight to the database API: the metadata filters above ignore this key.
		// Slashed: WordPress unslashes meta on the way in, which would eat the backslashes in stored JSON.
		'term' === $kind ? update_term_meta( $id, self::META, wp_slash( $log ) ) : update_post_meta( $id, self::META, wp_slash( $log ) );
	}

	/**
	 * An item's changes, newest first, with the user's name.
	 *
	 * @param string $kind post or term.
	 * @param int    $id   Object ID.
	 * @return array
	 */
	public static function for_item( $kind, $id ) {
		$log = 'term' === $kind ? get_term_meta( $id, self::META, true ) : get_post_meta( $id, self::META, true );
		$out = array();
		foreach ( is_array( $log ) ? $log : array() as $i => $entry ) {
			$user  = $entry['user'] ? get_userdata( (int) $entry['user'] ) : null;
			$out[] = array(
				'index' => $i,
				'at'    => gmdate( 'c', (int) $entry['at'] ),
				'who'   => $user ? $user->display_name : '',
				'via'   => (string) $entry['via'],
				'field' => (string) $entry['field'],
				'old'   => mb_substr( (string) $entry['old'], 0, self::TEXT_MAX ),
				'new'   => (string) $entry['new'],
			);
		}
		return $out;
	}

	/**
	 * Put one change back: its field returns to the value before it (the
	 * revert is itself recorded, so it can be undone).
	 *
	 * @param string $kind  post or term.
	 * @param int    $id    Object ID.
	 * @param int    $index Entry from for_item().
	 * @return array|WP_Error { field, value }
	 */
	public static function revert( $kind, $id, $index ) {
		$log   = 'term' === $kind ? get_term_meta( $id, self::META, true ) : get_post_meta( $id, self::META, true );
		$entry = is_array( $log ) ? ( $log[ (int) $index ] ?? null ) : null;
		if ( ! $entry ) {
			return new WP_Error( 'seoward_no_change', 'There is no such change in this item\'s history.' );
		}
		self::$via = 'revert';
		if ( 'schema' === $entry['field'] ) {
			// Not a Seoward_Meta field: the whole stored JSON goes back.
			$value = Seoward_Schema_Types::sanitize( (string) $entry['old'] );
			$meta  = Seoward_Schema_Types::META;
			if ( '' === $value ) {
				'term' === $kind ? delete_term_meta( $id, $meta ) : delete_post_meta( $id, $meta );
			} else {
				'term' === $kind ? update_term_meta( $id, $meta, wp_slash( $value ) ) : update_post_meta( $id, $meta, wp_slash( $value ) );
			}
			Seoward_Compat::flush_cache( 'term' === $kind ? null : (int) $id );
		} else {
			$value = Seoward_Meta::set( $kind, $id, $entry['field'], $entry['old'] );
		}
		self::$via = '';
		return array(
			'field' => $entry['field'],
			'value' => $value,
		);
	}

	/**
	 * A settings save: which parts changed.
	 *
	 * @param mixed $old Old option value.
	 * @param mixed $new New option value.
	 */
	public static function settings_saved( $old, $new ) {
		$old     = is_array( $old ) ? $old : array();
		$new     = is_array( $new ) ? $new : array();
		$changed = array();
		foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $key ) {
			if ( wp_json_encode( $old[ $key ] ?? null ) !== wp_json_encode( $new[ $key ] ?? null ) ) {
				$changed[] = (string) $key;
			}
		}
		if ( ! $changed ) {
			return;
		}
		$log = get_option( self::OPTION );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'at'      => time(),
				'user'    => get_current_user_id(),
				'via'     => self::via(),
				'changed' => $changed,
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::SITE_MAX ), false );
	}

	/** Recent settings saves, newest first. */
	public static function settings_log() {
		$out = array();
		$log = get_option( self::OPTION );
		foreach ( is_array( $log ) ? $log : array() as $entry ) {
			$user  = $entry['user'] ? get_userdata( (int) $entry['user'] ) : null;
			$out[] = array(
				'at'      => (int) $entry['at'],
				'who'     => $user ? $user->display_name : '',
				'via'     => (string) $entry['via'],
				'changed' => (array) $entry['changed'],
			);
		}
		return $out;
	}
}
