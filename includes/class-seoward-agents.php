<?php
/**
 * AI agents: what SEOWard's abilities may do on this site, a log of what
 * agents changed, and the facts the AI agents screen shows (is the Abilities
 * API here, is an MCP adapter serving them, can application passwords be
 * made).
 *
 * The access setting lives in its own option, never in seoward_settings, so
 * neither seoward/update-settings nor a blueprint can widen it: an agent must
 * never be able to give itself more access.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Agents {

	/** { access: all|read|off, off: [ability names without the seoward/ prefix] } */
	const OPTION = 'seoward_agents';

	/** Recent changes made through abilities, newest first; not autoloaded. */
	const LOG = 'seoward_agent_log';

	const LOG_MAX = 100;

	const ACCESS = array( 'all', 'read', 'off' );

	/** The MCP Adapter's default server, where the official adapter serves abilities. */
	const MCP_SERVER = 'mcp-adapter-default-server';

	public static function hooks() {
		add_action( 'admin_post_seoward_agents_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_seoward_agents_clear_log', array( __CLASS__, 'clear_log' ) );
	}

	/** @return array{access:string,off:string[]} */
	public static function settings() {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @param array $raw { access, off }.
	 * @return array{access:string,off:string[]}
	 */
	public static function sanitize( array $raw ) {
		$access = in_array( $raw['access'] ?? '', self::ACCESS, true ) ? $raw['access'] : 'all';
		$off    = array();
		foreach ( (array) ( $raw['off'] ?? array() ) as $name ) {
			$name = sanitize_key( (string) $name );
			if ( '' !== $name ) {
				$off[] = $name;
			}
		}
		return array(
			'access' => $access,
			'off'    => array_values( array_unique( $off ) ),
		);
	}

	/**
	 * Whether an ability is registered at all. Abilities that are not
	 * registered are invisible to every MCP adapter and agent.
	 *
	 * @param string $name     Ability name without the prefix.
	 * @param bool   $readonly Whether it only reads.
	 * @return bool
	 */
	public static function allowed( $name, $readonly ) {
		$settings = self::settings();
		$allowed  = 'off' !== $settings['access']
			&& ( $readonly || 'read' !== $settings['access'] )
			&& ! in_array( $name, $settings['off'], true );
		/**
		 * Whether a SEOWard ability is offered to agents on this site.
		 *
		 * @param bool   $allowed  The owner's choice on the AI agents screen.
		 * @param string $name     Ability name without the seoward/ prefix.
		 * @param bool   $readonly Whether the ability only reads.
		 */
		return (bool) apply_filters( 'seoward_ability_enabled', $allowed, $name, $readonly );
	}

	/**
	 * An ability's execute callback, with the changes it makes recorded: in
	 * each page's history as made by an AI agent, and in the agent log.
	 *
	 * @param string   $name     Ability name without the prefix.
	 * @param callable $callback The real callback.
	 * @param bool     $readonly Whether the ability only reads.
	 * @return callable
	 */
	public static function wrap( $name, $callback, $readonly ) {
		return static function ( $input = null ) use ( $name, $callback, $readonly ) {
			if ( $readonly ) {
				return call_user_func( $callback, $input );
			}
			Seoward_History::set_via( 'ability' );
			try {
				$result = call_user_func( $callback, $input );
			} catch ( \Throwable $e ) {
				self::record( $name, is_array( $input ) ? $input : array(), new WP_Error( 'seoward_failed', sanitize_text_field( $e->getMessage() ) ) );
				throw $e;
			} finally {
				Seoward_History::set_via( '' );
			}
			// Refused calls changed nothing: keeping them would let anyone push real changes out of the log.
			if ( ! is_wp_error( $result ) ) {
				self::record( $name, is_array( $input ) ? $input : array(), $result );
			}
			return $result;
		};
	}

	/**
	 * Keep one agent change.
	 *
	 * @param string $name   Ability name.
	 * @param array  $input  What the agent sent.
	 * @param mixed  $result What the ability answered.
	 */
	private static function record( $name, array $input, $result ) {
		$dry = ! empty( $input['dry_run'] ) || ( in_array( $name, array( 'import-seo', 'apply-blueprint' ), true ) && ! array_key_exists( 'dry_run', $input ) );
		if ( is_array( $result ) && isset( $result['dry_run'] ) ) {
			$dry = (bool) $result['dry_run'];
		}
		$log = get_option( self::LOG );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'at'      => time(),
				'user'    => get_current_user_id(),
				'app'     => self::app_password_name(),
				'ability' => $name,
				'what'    => self::summary( $input ),
				'dry'     => $dry,
				'error'   => is_wp_error( $result ) ? sanitize_text_field( $result->get_error_message() ) : '',
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/**
	 * A short account of what an agent asked for: the items it named and the
	 * settings it sent, never their values (they can be long, and the page
	 * history keeps them).
	 *
	 * @param array $input Ability input.
	 * @return string
	 */
	private static function summary( array $input ) {
		$parts = array();
		if ( ! empty( $input['post_id'] ) ) {
			$parts[] = 'post:' . (int) $input['post_id'];
		}
		if ( ! empty( $input['term_id'] ) ) {
			$parts[] = 'term:' . (int) $input['term_id'];
		}
		if ( ! empty( $input['url'] ) && is_string( $input['url'] ) ) {
			$parts[] = mb_substr( sanitize_text_field( (string) ( wp_parse_url( esc_url_raw( $input['url'] ), PHP_URL_PATH ) ?: '/' ) ), 0, 100 );
		}
		if ( ! empty( $input['items'] ) && is_array( $input['items'] ) ) {
			/* translators: %d: number of pages. */
			$parts[] = sprintf( _n( '%d page', '%d pages', count( $input['items'] ), 'seoward' ), count( $input['items'] ) );
		}
		$keys = array_diff( array_keys( $input ), array( 'post_id', 'term_id', 'taxonomy', 'url', 'items', 'dry_run' ) );
		if ( $keys ) {
			$parts[] = implode( ', ', array_map( 'sanitize_key', array_slice( $keys, 0, 8 ) ) );
		}
		return mb_substr( implode( '; ', $parts ), 0, 200 );
	}

	/** The name of the application password this request signed in with, if any. */
	public static function app_password_name() {
		if ( ! function_exists( 'rest_get_authenticated_app_password' ) || ! class_exists( 'WP_Application_Passwords' ) ) {
			return '';
		}
		$uuid = rest_get_authenticated_app_password();
		if ( ! $uuid ) {
			return '';
		}
		$item = WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid );
		return is_array( $item ) && isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '';
	}

	/** Recent agent changes, newest first, with names for people. */
	public static function log() {
		$out = array();
		$log = get_option( self::LOG );
		foreach ( is_array( $log ) ? $log : array() as $entry ) {
			$user  = ! empty( $entry['user'] ) ? get_userdata( (int) $entry['user'] ) : null;
			$out[] = array(
				'at'      => (int) ( $entry['at'] ?? 0 ),
				'who'     => $user ? $user->display_name : '',
				'app'     => (string) ( $entry['app'] ?? '' ),
				'ability' => (string) ( $entry['ability'] ?? '' ),
				'what'    => (string) ( $entry['what'] ?? '' ),
				'dry'     => ! empty( $entry['dry'] ),
				'error'   => (string) ( $entry['error'] ?? '' ),
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Status
	 * ------------------------------------------------------------------ */

	/**
	 * Facts for the screen and seoward/get-overview.
	 *
	 * @return array
	 */
	public static function status() {
		$abilities = self::abilities();
		$on        = array_filter(
			$abilities,
			static function ( $a ) {
				return $a['on'];
			}
		);
		$endpoint  = self::mcp_endpoint();
		return array(
			'abilities_api'         => function_exists( 'wp_register_ability' ),
			'abilities'             => count( $abilities ),
			'offered'               => count( $on ),
			'offered_read_only'     => count(
				array_filter(
					$on,
					static function ( $a ) {
						return $a['readonly'];
					}
				)
			),
			'access'                => self::settings()['access'],
			'mcp_adapter'           => '' !== $endpoint,
			'mcp_endpoint'          => $endpoint,
			'application_passwords' => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
		);
	}

	/**
	 * Every SEOWard ability, whether it is offered now, and what it may do.
	 *
	 * @return array[] name => { label, readonly, on }.
	 */
	public static function abilities() {
		$out = array();
		foreach ( Seoward_Abilities::definitions() as $name => $def ) {
			$out[ $name ] = array(
				'label'    => $def['label'],
				'readonly' => $def['readonly'],
				'on'       => function_exists( 'wp_register_ability' ) && self::allowed( $name, $def['readonly'] ),
			);
		}
		return $out;
	}

	/**
	 * The address of the MCP Adapter's default server when one is registered.
	 * Found by its REST route, so it does not depend on the adapter's class names.
	 *
	 * @return string
	 */
	public static function mcp_endpoint() {
		// Routes are only known once the REST server is built: on our own screen, in REST and WP-CLI.
		if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return '';
		}
		$routes = array_keys( rest_get_server()->get_routes() );
		$route  = '/mcp/' . self::MCP_SERVER;
		if ( in_array( $route, $routes, true ) ) {
			return rest_url( ltrim( $route, '/' ) );
		}
		foreach ( $routes as $candidate ) {
			if ( 0 === strpos( $candidate, '/mcp/' ) && false === strpos( $candidate, '(' ) ) {
				return rest_url( ltrim( $candidate, '/' ) );
			}
		}
		return '';
	}

	/* ---------------------------------------------------------------------
	 * Screen actions
	 * ------------------------------------------------------------------ */

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_agents_save' );
		$access = isset( $_POST['seoward_agents']['access'] ) ? sanitize_key( wp_unslash( $_POST['seoward_agents']['access'] ) ) : 'all';
		$shown  = isset( $_POST['seoward_agents']['shown'] ) && is_array( $_POST['seoward_agents']['shown'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['seoward_agents']['shown'] ) ) : array();
		$on     = isset( $_POST['seoward_agents']['on'] ) && is_array( $_POST['seoward_agents']['on'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['seoward_agents']['on'] ) ) : array();
		update_option(
			self::OPTION,
			self::sanitize(
				array(
					'access' => $access,
					'off'    => array_values( array_diff( $shown, $on ) ),
				)
			)
		);
		wp_safe_redirect( add_query_arg( 'updated', '1', Seoward_Admin::url( Seoward_Admin::AGENTS_SLUG ) ) );
		exit;
	}

	public static function clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_agents_clear_log' );
		delete_option( self::LOG );
		wp_safe_redirect( Seoward_Admin::url( Seoward_Admin::AGENTS_SLUG ) . '#seoward-agent-log' );
		exit;
	}
}
