<?php
/**
 * Visible breadcrumbs: the same trail the BreadcrumbList schema prints, as a
 * block (SEOWard Breadcrumbs), a shortcode ([seoward_breadcrumbs], for
 * Bricks, Divi and classic themes) and a template tag (seoward_breadcrumbs()).
 *
 * Plain markup, no stylesheet: a <nav> of links with the separators as
 * visible characters (hidden from screen readers with aria-hidden, not with
 * CSS), so nothing depends on a theme rule that a performance plugin could
 * strip. Themes style it through .seoward-breadcrumbs.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Breadcrumbs {

	public static function hooks() {
		add_shortcode( 'seoward_breadcrumbs', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'seoward_preferred_source', array( __CLASS__, 'preferred_source' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'seoward-breadcrumbs-block',
			SEOWARD_URL . 'admin/assets/breadcrumbs-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			SEOWARD_ASSET_VERSION,
			true
		);
		wp_set_script_translations( 'seoward-breadcrumbs-block', 'seoward' );
		register_block_type(
			'seoward/breadcrumbs',
			array(
				'api_version'     => 3,
				'title'           => __( 'SEOWard Breadcrumbs', 'seoward' ),
				'description'     => __( 'The trail from the home page to this page, the same one search engines get as structured data.', 'seoward' ),
				'category'        => 'theme',
				'icon'            => 'menu',
				'editor_script'   => 'seoward-breadcrumbs-block',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'attributes'      => array(
					'separator' => array(
						'type'    => 'string',
						'default' => '›',
					),
					'showCurrent' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
				'supports'        => array(
					'html'       => false,
					'align'      => array( 'wide', 'full' ),
					'typography' => array( 'fontSize' => true ),
					'color'      => array(
						'text' => true,
						'link' => true,
					),
					'spacing'    => array( 'margin' => true ),
				),
			)
		);
	}

	/**
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$html = self::html(
			array(
				'separator' => (string) ( $attributes['separator'] ?? '›' ),
				'current'   => ! isset( $attributes['showCurrent'] ) || (bool) $attributes['showCurrent'],
			)
		);
		if ( '' === $html || ! function_exists( 'get_block_wrapper_attributes' ) ) {
			return $html;
		}
		// Put the block's own classes and styles on the nav.
		// Spliced, not preg_replace()d: a "$0" in the block's CSS class would be read as a back reference.
		$open = '<nav class="seoward-breadcrumbs"';
		if ( 0 !== strpos( $html, $open ) ) {
			return $html;
		}
		return '<nav ' . get_block_wrapper_attributes( array( 'class' => 'seoward-breadcrumbs' ) ) . substr( $html, strlen( $open ) );
	}

	/**
	 * [seoward_breadcrumbs separator="/" current="no"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'separator' => '›',
				'current'   => 'yes',
			),
			$atts,
			'seoward_breadcrumbs'
		);
		return self::html(
			array(
				'separator' => (string) $atts['separator'],
				'current'   => ! in_array( strtolower( (string) $atts['current'] ), array( 'no', 'false', '0' ), true ),
			)
		);
	}

	/**
	 * [seoward_preferred_source label="..."]: a plain link that lets a reader
	 * add this site to their preferred sources in Google search. Google's own
	 * button needs its script; this link does the same with none.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function preferred_source( $atts ) {
		$atts = shortcode_atts(
			array( 'label' => __( 'Add us to your favorites on Google', 'seoward' ) ),
			$atts,
			'seoward_preferred_source'
		);
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return '<a class="seoward-preferred-source" href="' . esc_url( 'https://www.google.com/preferences/favorites?q=' . rawurlencode( $host ) ) . '">' . esc_html( $atts['label'] ) . '</a>'; // Same tab, so no hidden "opens in a new tab" text that a CSS optimiser could expose.
	}

	/**
	 * The breadcrumbs as HTML ('' on the home page, 404s and in the admin).
	 *
	 * @param array $args separator, current (show the page itself).
	 * @return string
	 */
	public static function html( array $args = array() ) {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}
		$trail = Seoward_Schema::trail();
		/**
		 * Filter the visible breadcrumb trail.
		 *
		 * @param array $trail List of array( name, url ), home first.
		 */
		$trail = (array) apply_filters( 'seoward_breadcrumbs', $trail );
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$current = ! isset( $args['current'] ) || $args['current'];
		$sep     = isset( $args['separator'] ) && '' !== trim( $args['separator'] ) ? trim( $args['separator'] ) : '›';
		$last    = count( $trail ) - 1;
		$parts   = array();
		foreach ( $trail as $i => $crumb ) {
			if ( $i === $last ) {
				if ( $current ) {
					$parts[] = '<span aria-current="page">' . esc_html( $crumb[0] ) . '</span>';
				}
				continue;
			}
			$parts[] = '<a href="' . esc_url( $crumb[1] ) . '">' . esc_html( $crumb[0] ) . '</a>';
		}
		return '<nav class="seoward-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'seoward' ) . '">'
			. implode( ' <span class="seoward-breadcrumbs-sep" aria-hidden="true">' . esc_html( $sep ) . '</span> ', $parts )
			. '</nav>';
	}
}

/**
 * Print the breadcrumbs (template tag for classic themes).
 *
 * @param array $args separator, current.
 */
function seoward_breadcrumbs( array $args = array() ) {
	echo wp_kses_post( Seoward_Breadcrumbs::html( $args ) );
}
