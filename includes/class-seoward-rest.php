<?php
/**
 * REST: `seoward/v1/preview` resolves a post with unsaved editor values, so
 * the editor's search preview always matches what the front end will print
 * (same Seoward_Resolver, no second implementation in JavaScript).
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_REST {

	const NS = 'seoward/v1';

	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/inspect/site',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $request ) {
					return Seoward_Inspect::step( (int) $request['offset'], (bool) $request['restart'] );
				},
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'offset'  => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'restart' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/inspect',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'inspect' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return Seoward_Inspect::can( self::inspect_input( $request ) );
				},
				'args'                => array(
					'post_id' => array( 'type' => 'integer' ),
					'term_id' => array( 'type' => 'integer' ),
					'url'     => array(
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
					),
					'fresh'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/suggest',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'suggest' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return Seoward_Meta::user_can( 'post', (int) $request['post_id'] );
				},
				'args'                => array(
					'post_id'      => array(
						'type'     => 'integer',
						'required' => true,
					),
					'field'        => array(
						'type'     => 'string',
						'enum'     => array( 'title', 'description' ),
						'required' => true,
					),
					'post_title'   => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'post_content' => array(
						'type'              => 'string',
						'sanitize_callback' => 'wp_kses_post',
					),
					'keyword'      => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return Seoward_Meta::user_can( 'post', (int) $request['post_id'] ); // Same rule as the editor fields: may edit the post and its SEO.
				},
				'args'                => array(
					'post_id'      => array(
						'type'     => 'integer',
						'required' => true,
					),
					'post_title'   => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'post_excerpt' => array(
						'type'              => 'string',
						'sanitize_callback' => 'wp_kses_post',
					),
					'post_content' => array(
						'type'              => 'string',
						'sanitize_callback' => 'wp_kses_post',
					),
					'title'        => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'description'  => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'robots'       => array(
						'type' => 'string',
						'enum' => Seoward_Meta::ROBOTS,
					),
					'schema'       => array(
						'type'        => 'string',
						'description' => 'Unsaved per-page schema JSON.',
					),
					'share_title'       => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'share_description' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'share_image'       => array(
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
					),
					'keyword'           => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);
	}

	/**
	 * Whether "Suggest" can be offered: WordPress 7.0+ with an AI provider
	 * set up by the site owner (Settings > Connectors). SEOWard has no AI
	 * service of its own and stores no keys.
	 *
	 * @return bool
	 */
	public static function ai_available() {
		if ( ! function_exists( 'wp_supports_ai' ) || ! function_exists( 'wp_ai_client_prompt' ) || ! wp_supports_ai() ) {
			return false;
		}
		/** Filter whether SEOWard offers AI suggestions (the site's AI provider). */
		if ( ! apply_filters( 'seoward_ai_suggest', true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether the site's AI provider can write text. Only asked when someone
	 * presses Suggest: the check may contact the provider, which must not
	 * happen just because the editor opened.
	 *
	 * @return bool
	 */
	private static function ai_writes_text() {
		$builder = wp_ai_client_prompt( 'test' );
		return ! method_exists( $builder, 'is_supported_for_text_generation' ) || (bool) $builder->is_supported_for_text_generation();
	}

	/**
	 * Suggest a search title or description for a post through the site's
	 * own AI provider. Nothing is saved: the editor shows it in the field
	 * for the author to keep, change or undo.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function suggest( WP_REST_Request $request ) {
		if ( ! self::ai_available() || ! self::ai_writes_text() ) {
			return new WP_Error( 'seoward_no_ai', __( 'This site has no AI provider set up that writes text (Settings, Connectors).', 'seoward' ), array( 'status' => 400 ) );
		}
		$post = get_post( (int) $request['post_id'] );
		if ( ! $post ) {
			return new WP_Error( 'seoward_no_post', __( 'That page does not exist.', 'seoward' ), array( 'status' => 404 ) );
		}
		$field   = (string) $request['field'];
		$title   = null !== $request['post_title'] ? (string) $request['post_title'] : get_the_title( $post );
		$content = null !== $request['post_content'] ? wp_strip_all_tags( strip_shortcodes( (string) $request['post_content'] ) ) : '';
		if ( '' === trim( $content ) ) {
			$content = Seoward_Resolver::content_text( $post );
		}
		$content = trim( preg_replace( '/\s+/u', ' ', $content ) );
		if ( mb_strlen( $content ) < 80 ) {
			return new WP_Error( 'seoward_too_short', __( 'The page needs more text before a suggestion makes sense.', 'seoward' ), array( 'status' => 400 ) );
		}
		$keyword = trim( (string) $request['keyword'] );
		$rules   = 'title' === $field
			? 'Write one search result title for this web page: at most 60 characters, specific, in the language of the page. Do not add the site name. No quotes, no emoji, no clickbait, no claims the page does not make.'
			: 'Write one meta description for this web page: one or two plain sentences, 120 to 155 characters, in the language of the page, saying what a visitor gets from it. No quotes, no emoji, no claims the page does not make.';
		if ( '' !== $keyword ) {
			$rules .= ' Use the phrase "' . $keyword . '" naturally if it fits.';
		}
		$result = wp_ai_client_prompt( 'Page title: ' . $title . "\n\nSite: " . wp_strip_all_tags( get_bloginfo( 'name' ) ) . "\n\nPage text:\n" . mb_substr( $content, 0, 6000 ) )
			->using_system_instruction( $rules . ' Reply with the text only.' )
			->using_temperature( 0.4 )
			->generate_text();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$text = trim( wp_strip_all_tags( (string) $result ), " \t\n\r\0\x0B\"'" );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return rest_ensure_response(
			array(
				'field'      => $field,
				'suggestion' => 'title' === $field ? mb_substr( $text, 0, 120 ) : mb_substr( $text, 0, 300 ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$post = get_post( (int) $request['post_id'] );
		if ( ! $post ) {
			return new WP_Error( 'seoward_no_post', __( 'That post no longer exists.', 'seoward' ), array( 'status' => 404 ) );
		}

		// Lay the editor's unsaved title, excerpt and content over a copy of the post.
		$post = clone $post;
		foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $field ) {
			if ( null !== $request[ $field ] ) {
				$post->$field = (string) $request[ $field ];
			}
		}

		$overrides = array(
			'title'       => null === $request['title'] ? null : Seoward_Meta::sanitize_line( $request['title'] ),
			'description' => null === $request['description'] ? null : Seoward_Meta::sanitize_line( $request['description'] ),
			'robots'      => $request['robots'],
		);
		foreach ( array( 'share_title', 'share_description' ) as $field ) {
			$overrides[ $field ] = null === $request[ $field ] ? null : Seoward_Meta::sanitize_line( $request[ $field ] );
		}
		$overrides['share_image'] = null === $request['share_image'] ? null : Seoward_Meta::sanitize_url( $request['share_image'] );

		$resolved = Seoward_Resolver::for_post( $post, $overrides );
		// What the fields would show with nothing typed in them, for placeholders.
		$template = Seoward_Resolver::for_post(
			$post,
			array(
				'title'       => '',
				'description' => '',
			)
		);

		return rest_ensure_response(
			array(
				'title'                => $resolved['title'],
				'description'          => $resolved['description'],
				'noindex'              => $resolved['noindex'],
				'template_title'       => $template['title'],
				'template_description' => $template['description'],
				'template_noindex'     => Seoward_Resolver::for_post( $post, array( 'robots' => '' ) )['noindex'],
				'url'                  => get_permalink( $post ),
				'schema'               => Seoward_Schema::for_post( $post, $resolved, null === $request['schema'] ? null : Seoward_Schema_Types::sanitize( $request['schema'] ) ),
				'schema_default'       => Seoward_Schema_Types::default_for( $post->post_type ),
				'share'                => Seoward_Social::summary( $post, $resolved ),
				'keyword'              => Seoward_Items::keyword_report( array( 'post', $post ), $resolved, null === $request['keyword'] ? null : Seoward_Meta::sanitize_line( $request['keyword'] ) ),
				'standby'              => Seoward_Compat::standby() ? Seoward_Compat::other_seo_plugin() : '',
				'history'              => array_slice( Seoward_History::for_item( 'post', $post->ID ), 0, 5 ),
				'primary_terms'        => array_map(
					static function ( $id, $name ) {
						return array(
							'id'   => (string) $id,
							'name' => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ),
						);
					},
					array_keys( Seoward_Meta::primary_choices( $post ) ),
					Seoward_Meta::primary_choices( $post )
				),
			)
		);
	}

	/** @param WP_REST_Request $request Request. */
	private static function inspect_input( WP_REST_Request $request ) {
		return array(
			'post_id' => (int) $request['post_id'],
			'term_id' => (int) $request['term_id'],
			'url'     => (string) $request['url'],
			'fresh'   => (bool) $request['fresh'],
		);
	}

	/**
	 * Inspect a published page as a visitor gets it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function inspect( WP_REST_Request $request ) {
		$result = Seoward_Inspect::page( self::inspect_input( $request ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
		}
		return $result;
	}
}
