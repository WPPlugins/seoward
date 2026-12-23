<?php
/**
 * Crawling: AI crawler rules, extra robots.txt rules and IndexNow.
 *
 * robots.txt: WordPress serves a virtual robots.txt (when there is no real
 * file); Seoward appends the lines from Settings to it. They are only added
 * while search engines are allowed, so staging keeps WordPress's own block.
 *
 * IndexNow (Bing, Yandex, Seznam, Naver and others; not Google): off until
 * the owner turns it on in Settings, as it sends page addresses to
 * api.indexnow.org. Then a published or updated page that may be indexed is
 * submitted when the request ends, and Settings can submit every page at
 * launch. Never while search engines are discouraged. The key file is
 * served from the site root as {key}.txt.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Crawl {

	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/** Most addresses IndexNow takes in one request. */
	const BATCH_MAX = 10000;

	/** Longest robots.txt addition kept, in characters. */
	const ROBOTS_MAX = 5000;

	/** Last submission: { at, count, code, error }. */
	const LOG = 'seoward_indexnow_last';

	/** @var array<string,int> Addresses queued this request => post ID to check for noindex (0: unpublished). */
	private static $queue = array();

	public static function hooks() {
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		add_action( 'parse_request', array( __CLASS__, 'serve_key' ), 0 );
		add_action( 'transition_post_status', array( __CLASS__, 'status_changed' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'post_updated' ), 10, 1 );
	}

	/* ---------------------------------------------------------------------
	 * robots.txt
	 * ------------------------------------------------------------------ */

	/**
	 * Append the owner's lines to WordPress's robots.txt.
	 *
	 * @param string $output Robots.txt so far.
	 * @param string $public blog_public ('0' while search engines are discouraged).
	 * @return string
	 */
	public static function robots_txt( $output, $public ) {
		if ( '0' === (string) $public ) {
			return $output;
		}
		$lines = trim( self::ai_lines() . "\n\n" . trim( (string) Seoward_Settings::get( 'robots_txt' ) ) );
		if ( '' === $lines ) {
			return $output;
		}
		return rtrim( (string) $output ) . "\n\n" . $lines . "\n";
	}

	/* ---------------------------------------------------------------------
	 * AI crawlers
	 * ------------------------------------------------------------------ */

	/**
	 * AI crawlers by what they do, from each company's own documentation
	 * (2026-11). Bundled data, never fetched (WordPress.org guideline 8):
	 * a new crawler arrives with a release.
	 *
	 * Left out on purpose: Googlebot, Bingbot and Applebot (search itself) and
	 * facebookexternalhit (link previews).
	 *
	 * @return array<string,array{label:string,help:string,bots:array<string,string>}>
	 */
	public static function ai_groups() {
		return array(
			'training' => array(
				'label' => __( 'Block AI training', 'seoward' ),
				'help'  => __( 'Crawlers that collect pages to train AI models. Blocking them does not change search rankings. Google-Extended and Applebot-Extended are not separate crawlers: they tell Google and Apple not to use pages for AI training, and Google still uses pages for AI Overviews (use Search Console > Settings to opt out of those).', 'seoward' ),
				'bots'  => array(
					'GPTBot'             => 'OpenAI',
					'ClaudeBot'          => 'Anthropic',
					'Google-Extended'    => 'Google, for Gemini',
					'Applebot-Extended'  => 'Apple',
					'meta-externalagent' => 'Meta',
					'CCBot'              => 'Common Crawl',
					'Bytespider'         => 'ByteDance',
					'Amazonbot'          => 'Amazon',
				),
			),
			'search'   => array(
				'label' => __( 'Block AI search', 'seoward' ),
				'help'  => __( 'Crawlers behind AI search and answers that link to their sources, such as ChatGPT search and Perplexity. Blocking them means the site is not cited there.', 'seoward' ),
				'bots'  => array(
					'OAI-SearchBot'    => 'OpenAI',
					'Claude-SearchBot' => 'Anthropic',
					'PerplexityBot'    => 'Perplexity',
					'Meta-WebIndexer'  => 'Meta',
				),
			),
			'user'     => array(
				'label' => __( 'Block AI assistants fetching a page for a user', 'seoward' ),
				'help'  => __( 'An assistant opening a page because someone asked it to, as a browser would. Some of these companies say robots.txt may not apply to such visits.', 'seoward' ),
				'bots'  => array(
					'ChatGPT-User'    => 'OpenAI',
					'Claude-User'     => 'Anthropic',
					'Perplexity-User' => 'Perplexity',
				),
			),
		);
	}

	/** AI settings as stored, over the defaults (nothing blocked). */
	public static function ai_settings() {
		$stored = Seoward_Settings::get( 'ai_crawlers' );
		return wp_parse_args(
			is_array( $stored ) ? $stored : array(),
			array(
				'training' => 0,
				'search'   => 0,
				'user'     => 0,
				'signal'   => 0,
			)
		);
	}

	/**
	 * Clean AI settings.
	 *
	 * @param array $raw Input.
	 * @return array
	 */
	public static function sanitize_ai( array $raw ) {
		$clean = array();
		foreach ( array( 'training', 'search', 'user', 'signal' ) as $key ) {
			$clean[ $key ] = empty( $raw[ $key ] ) ? 0 : 1;
		}
		return $clean;
	}

	/**
	 * The robots.txt lines the AI settings produce: one group per blocked
	 * kind, and the training preference (IETF aipref Content-Usage, plus
	 * Cloudflare's Content-Signal) for every other crawler.
	 *
	 * @return string
	 */
	public static function ai_lines() {
		$settings = self::ai_settings();
		$out      = array();
		foreach ( self::ai_groups() as $key => $group ) {
			if ( empty( $settings[ $key ] ) ) {
				continue;
			}
			$block = array();
			foreach ( array_keys( $group['bots'] ) as $bot ) {
				$block[] = 'User-agent: ' . $bot;
			}
			$block[] = 'Disallow: /';
			$out[]   = implode( "\n", $block );
		}
		if ( ! empty( $settings['signal'] ) ) {
			// The shared opt-out Google, Microsoft, Anthropic and OpenAI have committed to (a group of its own:
			// "User-agent: *" does not match it), then the IETF and Cloudflare preference lines for everyone else.
			$out[] = "User-agent: __usage_ai-training\nDisallow: /";
			$out[] = "User-agent: *\nContent-Usage: train-ai=n\nContent-Signal: search=yes, ai-train=no";
		}
		return implode( "\n\n", $out );
	}

	/**
	 * Clean robots.txt lines: plain text, no tags, one rule per line.
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function sanitize_robots( $text ) {
		$lines = array();
		foreach ( preg_split( '/\r\n|\r|\n/', wp_strip_all_tags( (string) $text ) ) as $line ) {
			$lines[] = rtrim( preg_replace( '/[^\P{C}\t]/u', '', $line ) );
		}
		return mb_substr( trim( implode( "\n", $lines ) ), 0, self::ROBOTS_MAX );
	}

	/** A real robots.txt file in the site root, which WordPress's virtual one (and so Seoward's lines) cannot replace. */
	public static function physical_robots() {
		return Seoward_Llms::root_file( 'robots.txt' );
	}

	/* ---------------------------------------------------------------------
	 * IndexNow
	 * ------------------------------------------------------------------ */

	/** Whether pages may be submitted right now. */
	public static function active() {
		return Seoward_Settings::get( 'indexnow' ) && '' !== self::key() && '0' !== (string) get_option( 'blog_public' ) && ! Seoward_Compat::standby();
	}

	/** The site's IndexNow key ('' until IndexNow is first turned on). */
	public static function key() {
		$key = (string) Seoward_Settings::get( 'indexnow_key' );
		return preg_match( '/^[a-f0-9]{32}$/', $key ) ? $key : '';
	}

	/** A new key: 32 hex characters. */
	public static function new_key() {
		return bin2hex( random_bytes( 16 ) );
	}

	/** Answer /{key}.txt with the key, which proves to IndexNow the site is ours. */
	public static function serve_key() {
		$key = self::key();
		if ( '' === $key || ! Seoward_Settings::get( 'indexnow' ) ) {
			return;
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( untrailingslashit( $home ) . '/' . $key . '.txt' !== $path ) {
			return;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( $key );
		exit;
	}

	/**
	 * A post was published, or a published one was unpublished.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function status_changed( $new, $old, $post ) {
		if ( 'publish' === $new && 'publish' !== $old ) {
			self::queue_post( $post );
		} elseif ( 'publish' === $old && 'publish' !== $new ) {
			self::queue( (string) get_permalink( $post ), true ); // Gone: engines recrawl and drop it.
		}
	}

	/** A published post was edited. */
	public static function post_updated( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status ) {
			self::queue_post( $post );
		}
	}

	/**
	 * Queue a post when it is a page search engines may show.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function queue_post( WP_Post $post ) {
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ! in_array( $post->post_type, Seoward_Meta::post_types(), true ) || 'attachment' === $post->post_type ) {
			return;
		}
		self::queue( (string) get_permalink( $post ), false, $post );
	}

	/**
	 * @param string       $url   Address.
	 * @param bool         $gone  Unpublished (submit even though it no longer resolves).
	 * @param WP_Post|null $post  The post, to skip noindex pages.
	 */
	private static function queue( $url, $gone = false, $post = null ) {
		if ( '' === $url || ! self::active() ) {
			return;
		}
		if ( ! self::$queue ) {
			add_action( 'shutdown', array( __CLASS__, 'flush' ) );
		}
		self::$queue[ $url ] = $gone || ! $post ? 0 : $post->ID;
	}

	/**
	 * Send what was queued this request, without waiting for the answer.
	 * Noindex is judged now: the editor saves Seoward's fields after the post itself.
	 */
	public static function flush() {
		$urls = array();
		foreach ( self::$queue as $url => $post_id ) {
			$post = $post_id ? get_post( $post_id ) : null;
			if ( $post_id && ( ! $post || 'publish' !== $post->post_status || Seoward_Resolver::for_post( $post )['noindex'] ) ) {
				continue;
			}
			$urls[] = $url;
		}
		self::$queue = array();
		if ( $urls ) {
			self::submit( $urls, false );
		}
	}

	/**
	 * Every published page search engines may show (for the launch submission).
	 *
	 * @return string[]
	 */
	public static function all_urls() {
		$urls  = array( home_url( '/' ) );
		$index = Seoward_Items::index();
		foreach ( $index['items'] as $key => $entry ) {
			if ( 'p' !== $key[0] || ! $entry['live'] || $entry['n'] || 'attachment' === $entry['type'] ) {
				continue;
			}
			$urls[] = (string) get_permalink( (int) substr( $key, 1 ) );
		}
		return array_slice( array_values( array_unique( array_filter( $urls ) ) ), 0, self::BATCH_MAX );
	}

	/**
	 * Send addresses to IndexNow.
	 *
	 * @param string[] $urls     Addresses on this site.
	 * @param bool     $blocking Wait for the answer (the launch button reports it).
	 * @return array|WP_Error { count, code } when blocking.
	 */
	public static function submit( array $urls, $blocking = true ) {
		if ( ! self::active() ) {
			return new WP_Error( 'seoward_indexnow_off', __( 'IndexNow is off, search engines are discouraged, or another SEO plugin is in charge.', 'seoward' ) );
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_values(
			array_filter(
				$urls,
				static function ( $url ) use ( $host ) {
					return wp_parse_url( $url, PHP_URL_HOST ) === $host;
				}
			)
		);
		if ( ! $urls ) {
			return new WP_Error( 'seoward_indexnow_empty', __( 'There are no pages to submit.', 'seoward' ) );
		}
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'blocking' => $blocking,
				'timeout'  => $blocking ? 20 : 3,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => self::key(),
						'keyLocation' => home_url( '/' . self::key() . '.txt' ),
						'urlList'     => array_slice( $urls, 0, self::BATCH_MAX ),
					)
				),
			)
		);
		if ( ! $blocking ) {
			return array( 'count' => count( $urls ) );
		}
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$log  = array(
			'at'    => time(),
			'count' => count( $urls ),
			'code'  => $code,
			'error' => is_wp_error( $response ) ? sanitize_text_field( $response->get_error_message() ) : ( $code >= 300 ? self::explain( $code ) : '' ),
		);
		update_option( self::LOG, $log, false );
		return '' === $log['error'] ? $log : new WP_Error( 'seoward_indexnow_failed', $log['error'] );
	}

	/** What an IndexNow error code means. */
	private static function explain( $code ) {
		switch ( $code ) {
			case 403:
				return __( 'IndexNow could not read the key file yet. Check that the key address opens, then try again.', 'seoward' );
			case 422:
				return __( 'IndexNow refused the addresses (they must be on this site\'s domain).', 'seoward' );
			case 429:
				return __( 'Too many submissions: IndexNow asks to wait before sending again.', 'seoward' );
			default:
				/* translators: %d: HTTP status code. */
				return sprintf( __( 'IndexNow answered with code %d.', 'seoward' ), $code );
		}
	}
}
