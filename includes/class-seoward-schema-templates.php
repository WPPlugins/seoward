<?php
/**
 * Schema templates: custom JSON-LD printed on every page that matches its
 * rules, instead of being pasted into each page. Lean on purpose: a title,
 * rules and JSON-LD.
 *
 * Stored in the option `seoward_schema_templates` (autoloaded: read on every
 * front-end request) as a list of { id, title, rules, json }. A rule is
 * { not, on, value }:
 *
 *   site                 every page
 *   singular             every post, page and other single item
 *   post_type:{type}     every item of a post type
 *   post:{ID}            one item
 *   archive              every listing (categories, authors, dates...)
 *   taxonomy:{taxonomy}  every term archive of a taxonomy
 *   term:{taxonomy}:{ID} one term archive
 *
 * A template prints where at least one rule matches and no `not` rule does.
 * Its nodes join the graph like a page's custom JSON-LD (Seoward_Schema::
 * with_custom()): a node with the @id of one Seoward prints is merged into
 * it, so a template can add to the publisher on every page. The page's own
 * custom JSON-LD comes after and wins. Tokens as in custom JSON-LD.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Schema_Templates {

	const OPTION = 'seoward_schema_templates';

	/** Most templates kept. */
	const MAX = 40;

	/** What a rule can be about. */
	const ON = array( 'site', 'singular', 'post_type', 'post', 'archive', 'taxonomy', 'term' );

	/** @var array|null Request cache. */
	private static $all = null;

	/**
	 * Every template.
	 *
	 * @return array[] List of { id, title, rules, json }.
	 */
	public static function all() {
		if ( null === self::$all ) {
			$stored    = get_option( self::OPTION, array() );
			self::$all = is_array( $stored ) ? array_values( $stored ) : array();
		}
		return self::$all;
	}

	/**
	 * Use this list for the rest of the request without storing it (an import's dry run compares with it).
	 *
	 * @param array[]|null $list Templates, or null to read the stored ones again.
	 */
	public static function preview( $list ) {
		self::$all = null === $list ? null : self::sanitize( $list );
	}

	/**
	 * Clean a list for storage. Templates without valid JSON-LD are left out.
	 *
	 * @param mixed $list List of { id?, title, rules (list or text), json }.
	 * @return array[]
	 */
	public static function sanitize( $list ) {
		$out  = array();
		$seen = array();
		foreach ( is_array( $list ) ? $list : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$json = Seoward_Schema_Types::clean_custom( is_string( $row['json'] ?? null ) ? $row['json'] : '' );
			if ( '' === $json ) {
				continue;
			}
			$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = substr( md5( $json . count( $out ) . wp_rand() ), 0, 10 );
			}
			$seen[ $id ] = true;
			$rules       = $row['rules'] ?? array();
			$out[]       = array(
				'id'    => $id,
				'title' => Seoward_Meta::sanitize_line( is_scalar( $row['title'] ?? null ) ? $row['title'] : '' ),
				'rules' => is_array( $rules ) ? self::clean_rules( $rules ) : self::parse_rules( (string) $rules ),
				'json'  => $json,
			);
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param array $rules List of { not, on, value }.
	 * @return array
	 */
	private static function clean_rules( array $rules ) {
		$out = array();
		foreach ( $rules as $rule ) {
			$on = is_array( $rule ) ? (string) ( $rule['on'] ?? '' ) : '';
			if ( ! in_array( $on, self::ON, true ) ) {
				continue;
			}
			$value = trim( (string) ( $rule['value'] ?? '' ) );
			if ( 'post' === $on ) {
				$value = (string) absint( $value );
			} elseif ( 'term' === $on ) {
				$parts = explode( ':', $value );
				$value = 2 === count( $parts ) ? sanitize_key( $parts[0] ) . ':' . absint( $parts[1] ) : '';
			} elseif ( in_array( $on, array( 'post_type', 'taxonomy' ), true ) ) {
				$value = sanitize_key( $value );
			} else {
				$value = '';
			}
			if ( in_array( $on, array( 'post', 'term', 'post_type', 'taxonomy' ), true ) && in_array( $value, array( '', '0' ), true ) ) {
				continue;
			}
			$out[] = array(
				'not'   => ! empty( $rule['not'] ),
				'on'    => $on,
				'value' => $value,
			);
		}
		return $out;
	}

	/**
	 * Rules typed one per line: `post_type:post`, `post:12`, `not post:45`, `site`.
	 *
	 * @param string $text Lines.
	 * @return array
	 */
	public static function parse_rules( $text ) {
		$rules = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) $text ) as $line ) {
			$line = strtolower( trim( $line ) );
			$not  = 0 === strpos( $line, 'not ' );
			$line = trim( $not ? substr( $line, 4 ) : $line );
			if ( '' === $line ) {
				continue;
			}
			$parts   = array_map( 'trim', explode( ':', $line, 2 ) );
			$rules[] = array(
				'not'   => $not,
				'on'    => str_replace( array( ' ', '-' ), '_', $parts[0] ),
				'value' => $parts[1] ?? '',
			);
		}
		return self::clean_rules( $rules );
	}

	/**
	 * Rules as the lines parse_rules() reads.
	 *
	 * @param array $rules Rules.
	 * @return string
	 */
	public static function rules_text( array $rules ) {
		$lines = array();
		foreach ( $rules as $rule ) {
			$lines[] = ( ! empty( $rule['not'] ) ? 'not ' : '' ) . $rule['on'] . ( '' !== (string) $rule['value'] ? ':' . $rule['value'] : '' );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Store the templates and clear what was built from them.
	 *
	 * @param array $list Templates.
	 * @return array[] The stored list.
	 */
	public static function save( $list ) {
		$list = self::sanitize( $list );
		update_option( self::OPTION, $list, true );
		self::$all = $list;
		Seoward_Compat::flush_cache();
		return $list;
	}

	/**
	 * Whether a template prints on a page.
	 *
	 * @param array $template Template.
	 * @param array $page     WebPage facts from Seoward_Schema: post, term.
	 * @return bool
	 */
	public static function matches( array $template, array $page ) {
		$post  = ! empty( $page['post'] ) && $page['post'] instanceof WP_Post ? $page['post'] : null;
		$term  = ! empty( $page['term'] ) && $page['term'] instanceof WP_Term ? $page['term'] : null;
		$match = false;
		foreach ( (array) ( $template['rules'] ?? array() ) as $rule ) {
			$value = (string) ( $rule['value'] ?? '' );
			switch ( $rule['on'] ?? '' ) {
				case 'site':
					$hit = true;
					break;
				case 'singular':
					$hit = (bool) $post;
					break;
				case 'post_type':
					$hit = $post && $post->post_type === $value;
					break;
				case 'post':
					$hit = $post && (int) $post->ID === (int) $value;
					break;
				case 'archive':
					$hit = ! $post;
					break;
				case 'taxonomy':
					$hit = $term && $term->taxonomy === $value;
					break;
				case 'term':
					$hit = $term && $term->taxonomy . ':' . $term->term_id === $value;
					break;
				default:
					$hit = false;
			}
			if ( $hit && ! empty( $rule['not'] ) ) {
				return false;
			}
			$match = $match || $hit;
		}
		return $match;
	}

	/**
	 * The custom nodes templates add to a page.
	 *
	 * @param array $page      WebPage facts.
	 * @param array $publisher Publisher node.
	 * @return array[]
	 */
	public static function nodes( array $page, array $publisher ) {
		$nodes = array();
		foreach ( self::all() as $template ) {
			if ( ! self::matches( $template, $page ) ) {
				continue;
			}
			$data = json_decode( (string) $template['json'], true );
			if ( is_array( $data ) ) {
				$nodes = array_merge( $nodes, Seoward_Schema_Types::custom_nodes( $data ) );
			}
		}
		$post = ! empty( $page['post'] ) && $page['post'] instanceof WP_Post ? $page['post'] : null;
		return $nodes ? Seoward_Schema_Types::custom_tokens( $nodes, $post, $page, $publisher ) : array();
	}
}
