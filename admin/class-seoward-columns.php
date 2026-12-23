<?php
/**
 * An SEO column on core's Posts, Pages and term lists (what the item shows
 * in search results, with the same flags as the Bulk editor except
 * duplicates, which need the whole site), plus the search title and
 * description in Quick Edit.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Columns {

	const COLUMN = 'seoward';
	const NONCE  = 'seoward_quick';

	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'quick_edit_custom_box', array( __CLASS__, 'quick_box' ), 10, 3 );
		add_action( 'save_post', array( __CLASS__, 'save_post' ), 10, 2 );
		add_action( 'edited_term', array( __CLASS__, 'save_term' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function register() {
		foreach ( Seoward_Meta::post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_post' ), 10, 2 );
		}
		foreach ( Seoward_Meta::taxonomies() as $tax ) {
			add_filter( "manage_edit-{$tax}_columns", array( __CLASS__, 'add' ) );
			add_filter( "manage_{$tax}_custom_column", array( __CLASS__, 'render_term' ), 10, 3 );
		}
	}

	/**
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add( $columns ) {
		$columns[ self::COLUMN ] = __( 'SEO', 'seoward' );
		return $columns;
	}

	/**
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function render_post( $column, $post_id ) {
		$post = get_post( $post_id );
		// Core lists other authors' drafts to anyone who can edit posts; only show SEO text for posts this user may edit.
		if ( self::COLUMN === $column && $post && current_user_can( 'edit_post', $post->ID ) ) {
			echo wp_kses(
				self::cell( array( 'post', $post ) ),
				array(
					'span' => array(
						'class'  => true,
						'hidden' => true,
						'data-*' => true,
					),
				)
			);
		}
	}

	/**
	 * @param string $output  Column output so far.
	 * @param string $column  Column.
	 * @param int    $term_id Term ID.
	 * @return string
	 */
	public static function render_term( $output, $column, $term_id ) {
		$term = get_term( $term_id );
		if ( self::COLUMN === $column && $term instanceof WP_Term && current_user_can( 'edit_term', $term->term_id ) ) {
			$output .= self::cell( array( 'term', $term ) );
		}
		return $output;
	}

	/**
	 * The column cell, with the item's own values for Quick Edit.
	 *
	 * @param array $target Seoward_Items::target() shape.
	 * @return string
	 */
	private static function cell( array $target ) {
		$row   = Seoward_Items::edit_row( $target );
		$seo   = $row['seo'];
		$flags = array(
			'missing_description' => array( __( 'No description', 'seoward' ), 'is-bad' ),
			'long_title'          => array( __( 'Long title', 'seoward' ), '' ),
			'long_description'    => array( __( 'Long description', 'seoward' ), '' ),
			'placeholder_text'    => array( __( 'Lorem ipsum', 'seoward' ), 'is-bad' ),
			'noindex'             => array( __( 'Not in search results', 'seoward' ), 'is-info' ),
		);
		$out = '<span class="seoward-col-title">' . esc_html( $seo['title'] ) . '</span>';
		if ( '' !== $seo['description'] ) {
			$out .= '<span class="seoward-col-desc">' . esc_html( $seo['description'] ) . '</span>';
		}
		$pills = '';
		foreach ( $row['flags']['list'] as $flag ) {
			if ( isset( $flags[ $flag ] ) ) {
				$pills .= '<span class="seoward-col-flag ' . esc_attr( $flags[ $flag ][1] ) . '">' . esc_html( $flags[ $flag ][0] ) . '</span>';
			}
		}
		if ( '' !== $pills ) {
			$out .= '<span class="seoward-col-flags">' . $pills . '</span>';
		}
		$out .= sprintf(
			'<span hidden class="seoward-quick-data" data-title="%1$s" data-description="%2$s" data-template-title="%3$s" data-template-description="%4$s"></span>',
			esc_attr( $row['own']['title'] ),
			esc_attr( $row['own']['description'] ),
			esc_attr( $row['template']['title'] ),
			esc_attr( $row['template']['description'] )
		);
		return $out;
	}

	/**
	 * Fields in core's Quick Edit row (printed once per list, copied by core per row).
	 *
	 * @param string $column    Column.
	 * @param string $post_type Post type ('edit-tags' on term lists).
	 * @param string $taxonomy  Taxonomy (term lists).
	 */
	public static function quick_box( $column, $post_type, $taxonomy = '' ) {
		if ( self::COLUMN !== $column || ! Seoward_Meta::role_can() ) {
			return;
		}
		?>
		<fieldset class="inline-edit-col-left seoward-quick">
			<div class="inline-edit-col">
				<?php wp_nonce_field( self::NONCE, 'seoward_quick_nonce' ); ?>
				<label>
					<span class="title"><?php esc_html_e( 'SEO title', 'seoward' ); ?></span>
					<span class="input-text-wrap"><input type="text" name="seoward_quick[title]" data-seoward-quick="title" data-seoward-field="quick.title" value=""></span>
					<input type="hidden" name="seoward_quick_orig[title]" data-seoward-quick-orig="title" value="">
				</label>
				<label>
					<span class="title"><?php esc_html_e( 'SEO description', 'seoward' ); ?></span>
					<span class="input-text-wrap"><textarea name="seoward_quick[description]" data-seoward-quick="description" data-seoward-field="quick.description" rows="2"></textarea></span>
					<input type="hidden" name="seoward_quick_orig[description]" data-seoward-quick-orig="description" value="">
				</label>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Quick Edit of a post (core's inline-save runs save_post).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_post( $post_id, $post ) {
		// Only the post Quick Edit was opened on: another post saved in the same request must not get its values.
		if ( ! self::verified() || absint( wp_unslash( $_POST['post_ID'] ?? 0 ) ) !== (int) $post_id || wp_is_post_revision( $post_id ) || ! Seoward_Meta::user_can( 'post', $post_id ) || ! in_array( $post->post_type, Seoward_Meta::post_types(), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified() checks the nonce.
			return;
		}
		self::store( 'post', $post_id );
		Seoward_Compat::flush_cache( $post_id );
	}

	/**
	 * Quick Edit of a term (core's inline-save-tax runs edited_term).
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function save_term( $term_id, $tt_id, $taxonomy ) {
		if ( ! self::verified() || absint( wp_unslash( $_POST['tax_ID'] ?? 0 ) ) !== (int) $term_id || ! Seoward_Meta::user_can( 'term', $term_id ) || ! in_array( $taxonomy, Seoward_Meta::taxonomies(), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified() checks the nonce.
			return;
		}
		self::store( 'term', $term_id );
		Seoward_Compat::flush_cache();
	}

	/** Only Quick Edit sends this nonce, so other saves never pass. */
	private static function verified() {
		return isset( $_POST['seoward_quick_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['seoward_quick_nonce'] ) ), self::NONCE );
	}

	/**
	 * @param string $kind 'post' or 'term'.
	 * @param int    $id   Object ID.
	 */
	private static function store( $kind, $id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verified().
		// Plain text only (a title and a description); Seoward_Meta::set() applies the fields' own sanitizer too.
		$raw  = isset( $_POST['seoward_quick'] ) && is_array( $_POST['seoward_quick'] ) ? map_deep( wp_unslash( $_POST['seoward_quick'] ), 'sanitize_textarea_field' ) : array();
		$orig = isset( $_POST['seoward_quick_orig'] ) && is_array( $_POST['seoward_quick_orig'] ) ? map_deep( wp_unslash( $_POST['seoward_quick_orig'] ), 'sanitize_textarea_field' ) : array();
		// phpcs:enable
		foreach ( array( 'title', 'description' ) as $field ) {
			// Only what was changed in Quick Edit: the list may be older than an edit made elsewhere since.
			if ( isset( $raw[ $field ] ) && (string) $raw[ $field ] !== (string) ( $orig[ $field ] ?? '' ) ) {
				Seoward_Meta::set( $kind, $id, $field, $raw[ $field ] );
			}
		}
	}

	/** @param string $hook Admin page. */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'edit.php', 'edit-tags.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( 'edit.php' === $hook ? ! in_array( $screen->post_type, Seoward_Meta::post_types(), true ) : ! in_array( $screen->taxonomy, Seoward_Meta::taxonomies(), true ) ) ) {
			return;
		}
		wp_enqueue_style( 'seoward-admin', SEOWARD_URL . 'admin/assets/admin.css', array(), SEOWARD_ASSET_VERSION );
		// After core's inline-edit script, whose edit() it wraps to fill in the fields.
		wp_enqueue_script( 'seoward-list', SEOWARD_URL . 'admin/assets/list.js', array( 'edit.php' === $hook ? 'inline-edit-post' : 'inline-edit-tax' ), SEOWARD_ASSET_VERSION, true );
		add_action( 'admin_footer', array( __CLASS__, 'agent_notes' ) );
	}

	public static function agent_notes() {
		Seoward_Admin::agent_notes(
			'list',
			array(
				__( 'The SEO column shows what each item shows in search results: its search title, its description and flags (no description, long title, long description, not in search results).', 'seoward' ),
				__( 'Quick Edit on a row has "SEO title" and "SEO description" fields holding the item\'s own values; empty uses the template. They are saved by Quick Edit\'s Update button.', 'seoward' ),
				__( 'SEOWard > Bulk editor edits many at once and also finds titles and descriptions used on more than one page.', 'seoward' ),
			),
			array(
				'screen' => 'list',
				'column' => self::COLUMN,
				'fields' => array(
					'title'       => 'seoward_quick[title]',
					'description' => 'seoward_quick[description]',
				),
				'bulk'   => current_user_can( 'manage_options' ) ? Seoward_Admin::url( Seoward_Admin::BULK_SLUG ) : '',
			)
		);
	}
}
