<?php
/**
 * Blueprints: SEOWard's site settings as one JSON file, to copy a house
 * standard from one site to another (agencies) or keep it in version control.
 *
 * Only settings that make sense on any site travel: templates, separator,
 * sitemaps, llms.txt choices, alt text, social switches, robots.txt and AI
 * crawler rules, who can change SEO, redirect and 404 log switches. Things
 * that belong to one site stay behind: who runs it (publisher schema), the
 * default share image, verification codes, the IndexNow key, llms.txt's own
 * text, IndexNow (it sends addresses out, so each site opts in itself), and
 * the uninstall and "print alongside" switches.
 *
 * Applying goes through Seoward_Settings::sanitize() like any form, and only
 * the keys in the file change. Per-page values are never part of it (that is
 * `wp seoward export`).
 *
 * Entry points: Seoward > Import (download / upload), `wp seoward blueprint`,
 * abilities seoward/get-blueprint and seoward/apply-blueprint.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Blueprint {

	const FORMAT = 'seoward-blueprint';

	/** Largest file accepted, in bytes. */
	const MAX = 200000;

	/** Settings that travel. Nested arrays travel whole except the sub-keys in STAY. */
	const KEYS = array( 'separator', 'templates', 'sitemaps', 'llms', 'alt', 'social', 'robots_txt', 'ai_crawlers', 'seo_access', 'slug_redirects', 'log_404' );

	/** Sub-keys that belong to one site. */
	const STAY = array(
		'social' => array( 'default_image' ),
		'llms'   => array( 'extra' ),
	);

	/**
	 * This site's blueprint.
	 *
	 * @return array
	 */
	public static function export() {
		// Cleaned like a save, so the file holds every value in full, not only what was stored.
		$all      = Seoward_Settings::sanitize( array_intersect_key( Seoward_Settings::all(), array_flip( self::KEYS ) ) ) + Seoward_Settings::all();
		$settings = array();
		foreach ( self::KEYS as $key ) {
			if ( ! array_key_exists( $key, $all ) ) {
				continue;
			}
			$value = $all[ $key ];
			if ( isset( self::STAY[ $key ] ) && is_array( $value ) ) {
				$value = array_diff_key( $value, array_flip( self::STAY[ $key ] ) );
			}
			$settings[ $key ] = $value;
		}
		return array(
			'format'   => self::FORMAT,
			'version'  => 1,
			'seoward'  => SEOWARD_VERSION,
			'from'     => wp_parse_url( home_url(), PHP_URL_HOST ),
			'exported' => gmdate( 'c' ),
			'settings' => $settings,
		);
	}

	/**
	 * Read a blueprint from JSON text.
	 *
	 * @param string $json File contents.
	 * @return array|WP_Error The settings part.
	 */
	public static function parse( $json ) {
		$json = (string) $json;
		if ( strlen( $json ) > self::MAX ) {
			return new WP_Error( 'seoward_blueprint_size', __( 'That file is too large to be a SEOWard blueprint.', 'seoward' ) );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return new WP_Error( 'seoward_blueprint_format', __( 'That file is not a SEOWard blueprint. Download one from SEOWard > Import on the site you want to copy.', 'seoward' ) );
		}
		return $data['settings'];
	}

	/**
	 * What applying would change: the keys whose clean value differs from now.
	 *
	 * @param array $settings Blueprint settings.
	 * @return array{clean:array,changed:string[],ignored:string[]}
	 */
	public static function plan( array $settings ) {
		$known   = array_intersect_key( $settings, array_flip( self::KEYS ) );
		$ignored = array_values( array_diff( array_keys( $settings ), self::KEYS ) );
		foreach ( self::STAY as $key => $subs ) {
			if ( isset( $known[ $key ] ) && is_array( $known[ $key ] ) ) {
				// Keep this site's own values for the parts that never travel.
				$current        = (array) Seoward_Settings::get( $key );
				$known[ $key ]  = array_diff_key( $known[ $key ], array_flip( $subs ) ) + array_intersect_key( $current, array_flip( $subs ) );
			}
		}
		$clean   = Seoward_Settings::sanitize( $known );
		$now     = Seoward_Settings::sanitize( array_intersect_key( Seoward_Settings::all(), $clean ) ); // Same cleaning, so only real differences count.
		$changed = array();
		foreach ( $clean as $key => $value ) {
			if ( wp_json_encode( $value ) !== wp_json_encode( $now[ $key ] ?? null ) ) {
				$changed[] = $key;
			}
		}
		return compact( 'clean', 'changed', 'ignored' );
	}

	/**
	 * Apply a blueprint.
	 *
	 * @param array $settings Blueprint settings.
	 * @param bool  $dry_run  Only report.
	 * @return array{changed:string[],ignored:string[],dry_run:bool,caches_cleared:string[]}
	 */
	public static function apply( array $settings, $dry_run = false ) {
		$plan                    = self::plan( $settings );
		Seoward_Compat::$flushed = array();
		if ( ! $dry_run && $plan['changed'] ) {
			Seoward_Settings::save( array_intersect_key( $plan['clean'], array_flip( $plan['changed'] ) ) );
			Seoward_Items::forget();
		}
		return array(
			'changed'        => $plan['changed'],
			'ignored'        => $plan['ignored'],
			'dry_run'        => (bool) $dry_run,
			'caches_cleared' => Seoward_Compat::$flushed,
		);
	}

	/* ---------------------------------------------------------------------
	 * Multisite: a blueprint for new sites
	 * ------------------------------------------------------------------ */

	/** Network option holding the blueprint new sites start from. */
	const NETWORK = 'seoward_network_blueprint';

	public static function hooks() {
		if ( is_multisite() ) {
			add_action( 'wp_initialize_site', array( __CLASS__, 'new_site' ), 200 );
		}
	}

	/**
	 * Store (or with null, clear) the blueprint every new site in the network gets.
	 *
	 * @param array|null $blueprint From export().
	 */
	public static function set_network( $blueprint ) {
		if ( null === $blueprint ) {
			delete_site_option( self::NETWORK );
			return;
		}
		update_site_option( self::NETWORK, $blueprint );
	}

	/** The network's blueprint for new sites, or null. */
	public static function network() {
		$value = is_multisite() ? get_site_option( self::NETWORK ) : null;
		return is_array( $value ) && isset( $value['settings'] ) ? $value : null;
	}

	/**
	 * A new site in the network: start it from the network's blueprint.
	 *
	 * @param WP_Site $site New site.
	 */
	public static function new_site( $site ) {
		$blueprint = self::network();
		if ( ! $blueprint || ! $site instanceof WP_Site ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		Seoward_Settings::flush_cache();
		self::apply( $blueprint['settings'] );
		restore_current_blog();
		Seoward_Settings::flush_cache();
	}

	/** Labels for setting keys, for the screen. */
	public static function labels() {
		return array(
			'separator'      => __( 'Title separator', 'seoward' ),
			'templates'      => __( 'Title and description templates', 'seoward' ),
			'sitemaps'       => __( 'Sitemaps', 'seoward' ),
			'llms'           => __( 'llms.txt choices', 'seoward' ),
			'alt'            => __( 'Image alt text options', 'seoward' ),
			'social'         => __( 'Social sharing options', 'seoward' ),
			'robots_txt'     => __( 'robots.txt rules', 'seoward' ),
			'ai_crawlers'    => __( 'AI crawler rules', 'seoward' ),
			'seo_access'     => __( 'Who can change SEO', 'seoward' ),
			'slug_redirects' => __( 'Redirects when addresses change', 'seoward' ),
			'log_404'        => __( '404 log', 'seoward' ),
		);
	}
}
