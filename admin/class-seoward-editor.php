<?php
/**
 * Per-item fields: the block editor panel, the classic editor box and the
 * term edit screen. All three write the same registered meta (same
 * sanitizers), so they can never store different shapes. Keep them in step
 * when adding a field.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Editor {

	const NONCE = 'seoward_fields';

	public static function hooks() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_editor_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'classic_box' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'save_classic' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'term_hooks' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'render_user' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_user' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user' ) );
	}

	/* ---------------------------------------------------------------------
	 * Block editor
	 * ------------------------------------------------------------------ */

	public static function block_editor_assets() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, Seoward_Meta::post_types(), true ) || ! Seoward_Meta::role_can() ) {
			return;
		}
		wp_enqueue_script(
			'seoward-editor',
			SEOWARD_URL . 'admin/assets/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch', 'wp-compose', 'wp-a11y' ),
			SEOWARD_ASSET_VERSION,
			true
		);
		wp_set_script_translations( 'seoward-editor', 'seoward' );
		wp_enqueue_style( 'seoward-editor', SEOWARD_URL . 'admin/assets/editor.css', array(), SEOWARD_ASSET_VERSION );
		wp_add_inline_script(
			'seoward-editor',
			'window.seowardEditor = ' . wp_json_encode(
				array(
					'separator'   => Seoward_Settings::get( 'separator' ),
					'templateUrl' => current_user_can( 'manage_options' ) ? Seoward_Admin::url() : '',
					'schemaUrl'   => current_user_can( 'manage_options' ) ? Seoward_Admin::url( Seoward_Admin::SCHEMA_SLUG ) : '',
					'schemaTypes' => Seoward_Schema_Types::all(),
					'aiSuggest'   => Seoward_REST::ai_available(),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);

		// The panel only renders while open, so the notes go in the page footer.
		add_action( 'admin_footer', array( __CLASS__, 'block_agent_notes' ) );
	}

	public static function block_agent_notes() {
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		self::agent_notes(
			'block',
			$post->ID,
			Seoward_Meta::get( $post->ID ),
			Seoward_Resolver::for_post(
				$post,
				array(
					'title'       => '',
					'description' => '',
					'robots'      => '',
				)
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Classic editor (Classic Editor plugin, Divi, any post type without the block editor)
	 * ------------------------------------------------------------------ */

	/**
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post.
	 */
	public static function classic_box( $post_type, $post ) {
		if ( ! in_array( $post_type, Seoward_Meta::post_types(), true ) || ! Seoward_Meta::role_can() ) {
			return;
		}
		add_meta_box(
			'seoward',
			__( 'Search appearance', 'seoward' ),
			array( __CLASS__, 'render_classic' ),
			$post_type,
			'normal',
			'default',
			array( '__back_compat_meta_box' => true ) // The block editor uses its own panel.
		);
	}

	/**
	 * @param WP_Post $post Post.
	 */
	public static function render_classic( $post ) {
		$values   = Seoward_Meta::get( $post->ID );
		$template = Seoward_Resolver::for_post(
			$post,
			array(
				'title'       => '',
				'description' => '',
				'robots'      => '',
			)
		);
		wp_nonce_field( self::NONCE, 'seoward_nonce' );
		self::agent_notes( 'classic', $post->ID, $values, $template );
		self::fields( $values, $template, Seoward_Items::keyword_report( array( 'post', $post ) ), Seoward_Meta::primary_choices( $post ) );
		self::schema_fields(
			Seoward_Schema_Types::decode( get_post_meta( $post->ID, Seoward_Schema_Types::META, true ) ),
			Seoward_Schema_Types::all(),
			Seoward_Schema_Types::default_for( $post->post_type )
		);
	}

	/**
	 * Per-page schema in the classic box and on term screens: type, the
	 * fields of the type in use, and custom JSON-LD. FAQ pairs get the saved
	 * ones plus three empty rows. Same stored value as the block editor's
	 * Schema tab.
	 *
	 * @param array  $value    Seoward_Schema_Types::decode() of the stored value.
	 * @param array  $types    Types on offer (terms get page kinds only).
	 * @param string $fallback Type used when none is chosen.
	 */
	private static function schema_fields( array $value, array $types, $fallback ) {
		$type = isset( $types[ $value['type'] ] ) ? $value['type'] : $fallback;
		?>
		<div class="seoward-classic seoward-classic-schema">
			<p>
				<label for="seoward-schema-type"><?php esc_html_e( 'Schema: what is this page?', 'seoward' ); ?></label>
				<select id="seoward-schema-type" data-seoward-field="schema.type" name="seoward_schema[type]">
					<?php /* translators: %s: schema type, such as Blog post. */ ?>
					<option value=""><?php echo esc_html( sprintf( __( 'Default (%s)', 'seoward' ), $types[ $fallback ]['label'] ) ); ?></option>
					<?php foreach ( $types as $key => $def ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value['type'], $key ); ?>><?php echo esc_html( ( 'page' === $def['kind'] ? __( 'Page:', 'seoward' ) : __( 'About:', 'seoward' ) ) . ' ' . $def['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="description"><?php esc_html_e( 'The fields below are for the type in use; save to see the fields of a newly chosen type.', 'seoward' ); ?></span>
			</p>
			<?php if ( ! empty( $types[ $type ]['google']['note'] ) ) : ?>
				<p class="seoward-schema-google"><?php echo esc_html( $types[ $type ]['google']['note'] ); ?></p>
			<?php endif; ?>
			<?php foreach ( $types[ $type ]['fields'] as $name => $field ) : ?>
				<?php
				$id      = 'seoward-schema-' . $name;
				$current = $value['fields'][ $name ] ?? '';
				?>
				<?php if ( 'faq' === $field['input'] ) : ?>
					<fieldset class="seoward-classic-faq">
						<legend><?php echo esc_html( $field['label'] ); ?></legend>
						<?php
						$pairs = is_array( $current ) ? $current : array();
						$pairs = array_merge( $pairs, array_fill( 0, 3, array( 'q' => '', 'a' => '' ) ) );
						foreach ( $pairs as $i => $pair ) :
							?>
							<p>
								<?php /* translators: %d: question number. */ ?>
								<label for="seoward-faq-q-<?php echo (int) $i; ?>"><?php echo esc_html( sprintf( __( 'Question %d', 'seoward' ), $i + 1 ) ); ?></label>
								<input type="text" class="widefat" id="seoward-faq-q-<?php echo (int) $i; ?>" name="seoward_schema[fields][faq][<?php echo (int) $i; ?>][q]" value="<?php echo esc_attr( $pair['q'] ); ?>">
								<?php /* translators: %d: question number. */ ?>
								<label for="seoward-faq-a-<?php echo (int) $i; ?>"><?php echo esc_html( sprintf( __( 'Answer %d', 'seoward' ), $i + 1 ) ); ?></label>
								<textarea class="widefat" rows="2" id="seoward-faq-a-<?php echo (int) $i; ?>" name="seoward_schema[fields][faq][<?php echo (int) $i; ?>][a]"><?php echo esc_textarea( $pair['a'] ); ?></textarea>
							</p>
						<?php endforeach; ?>
						<span class="description"><?php echo esc_html( $field['help'] ); ?></span>
					</fieldset>
				<?php else : ?>
					<p>
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
						<?php if ( 'select' === $field['input'] ) : ?>
							<select id="<?php echo esc_attr( $id ); ?>" data-seoward-field="<?php echo esc_attr( 'schema.' . $name ); ?>" name="seoward_schema[fields][<?php echo esc_attr( $name ); ?>]">
								<?php foreach ( $field['options'] as $option => $label ) : ?>
									<option value="<?php echo esc_attr( $option ); ?>" <?php selected( '' !== $current ? $current : $field['default'], $option ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php elseif ( 'lines' === $field['input'] ) : ?>
							<textarea id="<?php echo esc_attr( $id ); ?>" class="widefat" rows="3" data-seoward-field="<?php echo esc_attr( 'schema.' . $name ); ?>" name="seoward_schema[fields][<?php echo esc_attr( $name ); ?>]" placeholder="<?php echo esc_attr( $field['default'] ); ?>"><?php echo esc_textarea( $current ); ?></textarea>
						<?php else : ?>
							<input type="<?php echo esc_attr( array( 'url' => 'url', 'number' => 'number', 'datetime' => 'datetime-local' )[ $field['input'] ] ?? 'text' ); ?>" step="any" id="<?php echo esc_attr( $id ); ?>" class="widefat" data-seoward-field="<?php echo esc_attr( 'schema.' . $name ); ?>" name="seoward_schema[fields][<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $current ); ?>" placeholder="<?php echo esc_attr( $field['default'] ); ?>">
						<?php endif; ?>
						<?php if ( '' !== $field['help'] ) : ?>
							<span class="description"><?php echo esc_html( $field['help'] ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php
			// Fields of other types stay stored; carry them through this form unchanged.
			foreach ( $value['fields'] as $name => $current ) :
				if ( isset( $types[ $type ]['fields'][ $name ] ) || is_array( $current ) ) {
					continue;
				}
				?>
				<input type="hidden" name="seoward_schema[fields][<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $current ); ?>">
			<?php endforeach; ?>
			<p>
				<label for="seoward-schema-custom"><?php esc_html_e( 'Custom JSON-LD (advanced)', 'seoward' ); ?></label>
				<textarea id="seoward-schema-custom" class="widefat code" rows="5" data-seoward-field="schema.custom" name="seoward_schema[custom]"><?php echo esc_textarea( $value['custom'] ); ?></textarea>
				<span class="description"><?php esc_html_e( 'Extra structured data for this page. Saved only when it is valid JSON. A node with the @id of one SEOWard prints adds to that node. Text can use {seo_title}, {seo_description}, {url} and {featured_image}.', 'seoward' ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Save the classic box. Runs only with its nonce, so block editor and
	 * REST saves never pass through here.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_classic( $post_id, $post ) {
		if ( ! isset( $_POST['seoward_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['seoward_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		// Only the post this form belongs to: another post saved in the same request must not get its values.
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || absint( wp_unslash( $_POST['post_ID'] ?? 0 ) ) !== (int) $post_id || wp_is_post_revision( $post_id ) || ! Seoward_Meta::user_can( 'post', $post_id ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, Seoward_Meta::post_types(), true ) ) {
			return;
		}
		self::store( 'post', $post_id );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Seoward_Schema_Types::sanitize() cleans every field: text fields with sanitize_textarea_field(), addresses as URLs, and custom JSON-LD parsed and re-encoded (keys plain text, values through wp_kses() with only the tags Google reads in rich result text, control characters removed).
		$schema = isset( $_POST['seoward_schema'] ) && is_array( $_POST['seoward_schema'] ) ? Seoward_Schema_Types::sanitize( wp_unslash( $_POST['seoward_schema'] ) ) : '';
		'' === $schema ? delete_post_meta( $post_id, Seoward_Schema_Types::META ) : update_post_meta( $post_id, Seoward_Schema_Types::META, wp_slash( $schema ) );
	}

	/* ---------------------------------------------------------------------
	 * Terms
	 * ------------------------------------------------------------------ */

	public static function term_hooks() {
		foreach ( Seoward_Meta::taxonomies() as $tax ) {
			add_action( "{$tax}_edit_form_fields", array( __CLASS__, 'render_term' ), 20 );
			add_action( "edited_{$tax}", array( __CLASS__, 'save_term' ) );
		}
	}

	/**
	 * @param WP_Term $term Term.
	 */
	public static function render_term( $term ) {
		if ( ! Seoward_Meta::user_can( 'term', $term->term_id ) ) {
			return;
		}
		$values   = Seoward_Meta::get( $term->term_id, 'term' );
		$template = Seoward_Resolver::for_term(
			$term,
			array(
				'title'       => '',
				'description' => '',
				'robots'      => '',
			)
		);
		?>
		<tr class="form-field seoward-term">
			<th scope="row"><?php esc_html_e( 'Search appearance', 'seoward' ); ?></th>
			<td>
				<?php
				wp_nonce_field( self::NONCE, 'seoward_nonce' );
				self::agent_notes( 'term', $term->term_id, $values, $template );
				self::fields( $values, $template, Seoward_Items::keyword_report( array( 'term', $term ) ) );
				self::schema_fields(
					Seoward_Schema_Types::decode( get_term_meta( $term->term_id, Seoward_Schema_Types::META, true ) ),
					Seoward_Schema_Types::term_types(),
					'CollectionPage'
				);
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param int $term_id Term ID.
	 */
	public static function save_term( $term_id ) {
		if ( ! isset( $_POST['seoward_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['seoward_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! Seoward_Meta::user_can( 'term', $term_id ) ) {
			return;
		}
		self::store( 'term', $term_id );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Seoward_Schema_Types::sanitize() cleans every field: text fields with sanitize_textarea_field(), addresses as URLs, and custom JSON-LD parsed and re-encoded (keys plain text, values through wp_kses() with only the tags Google reads in rich result text, control characters removed).
		$schema = isset( $_POST['seoward_schema'] ) && is_array( $_POST['seoward_schema'] ) ? Seoward_Schema_Types::sanitize( wp_unslash( $_POST['seoward_schema'] ) ) : '';
		'' === $schema ? delete_term_meta( $term_id, Seoward_Schema_Types::META ) : update_term_meta( $term_id, Seoward_Schema_Types::META, wp_slash( $schema ) );
	}

	/* ---------------------------------------------------------------------
	 * Shared form
	 * ------------------------------------------------------------------ */

	/**
	 * Hidden notes for screen readers and browser-driving AI agents (see
	 * Seoward_Admin::agent_notes()), worded for whichever editor is in use.
	 *
	 * @param string $where    'classic', 'term' or 'block'.
	 * @param int    $id       Post or term ID.
	 * @param array  $values   Stored values.
	 * @param array  $template Resolved values with the fields empty.
	 */
	private static function agent_notes( $where, $id, array $values, array $template ) {
		$where_notes = array(
			'classic' => __( 'These fields are in the "Search appearance" box below the content and are saved with the post by its Update or Publish button.', 'seoward' ),
			'term'    => __( 'These fields are in the "Search appearance" row of this form and are saved by the Update button at the bottom of the screen.', 'seoward' ),
			'block'   => __( 'The fields are in two places that edit the same values: the SEOWard button (magnifier icon) in the editor toolbar at the top right, which opens a SEOWard sidebar with every field and an "Open larger view" button for a dialog with Search result, Advanced, Social and Schema tabs; and the "Search appearance" panel of the Settings sidebar on the Page or Post tab. Nofollow and Canonical URL are under Advanced. Changes are saved with the post by its Save or Update button, not by closing the dialog. A script can also set them with wp.data.dispatch( "core/editor" ).editPost( { meta: { _seoward_title: "..." } } ) before saving.', 'seoward' ),
		);

		$notes = array(
			__( 'Search appearance sets the title, description and search engine settings for this one item. An empty field uses the template from SEOWard > Titles and meta, shown as the field placeholder.', 'seoward' ),
			$where_notes[ $where ],
			__( 'Title and Description accept the same tokens as the templates, such as {title} {sep} {site}. Search results usually show about 60 characters of a title and about 150 of a description.', 'seoward' ),
			__( 'Search engines: "Default" follows the template. "Keep out of search results (noindex)" hides only this item. Only choose it when the site owner has asked for that.', 'seoward' ),
			__( 'Canonical URL: leave it empty unless this content is a copy of another page, in which case enter that page\'s full address.', 'seoward' ),
			__( 'Breadcrumb title: a shorter name for this item in breadcrumb trails; empty uses the title. Main category (posts with several categories): which one breadcrumbs and category-based addresses use; changing it can change the post\'s address, so only when the site owner asked. Extra robots rules: noarchive, noimageindex, notranslate, max-snippet:N, max-video-preview:N, max-image-preview:none|standard|large, comma-separated; leave empty unless the site owner asked.', 'seoward' ),
			__( 'Focus keyword: the phrase the page should be found for. It is never printed; SEOWard lists where it appears (title, description, headings, address, opening text). Use it to guide wording, never to stuff the phrase in.', 'seoward' ),
			'block' === $where
				? __( 'Sharing (Facebook, LinkedIn, X, chat apps) is on the Social tab of the SEOWard dialog: share title, share description and share image. Empty fields share the search title, the search description and the featured image.', 'seoward' )
				: __( 'Sharing on social networks: share title, share description and share image URL (a JPEG or PNG address from the Media Library, ideally 1200 by 630). Empty fields share the search title, the search description and the featured image.', 'seoward' ),
		);
		if ( 'term' === $where ) {
			$notes[] = __( 'Schema (structured data) is at the bottom of the Search appearance row: this listing page is a CollectionPage unless another page type is chosen (an FAQ page, for example), and custom JSON-LD can be added. Saved by Update.', 'seoward' );
		} else {
			$notes[] = 'block' === $where
				? __( 'Schema (structured data) is on the Schema tab of the SEOWard dialog, or via "Edit schema" in either sidebar: pick what the page is (FAQ page, Product, Service, Event...) and fill its fields; the right column shows exactly what the page prints. Saved with the page.', 'seoward' )
				: __( 'Schema (structured data) is at the bottom of this box: pick what the page is, save, then fill the fields of that type. Saved with the page.', 'seoward' );
			$notes[] = __( 'Only put facts in schema that the page itself shows: prices, dates, questions and answers must match the visible content.', 'seoward' );
		}

		$fields = array();
		foreach ( array_keys( Seoward_Meta::fields() ) as $key ) {
			$fields[ $key ] = array(
				'name'  => 'block' === $where ? Seoward_Meta::PREFIX . $key : "seoward_meta[{$key}]",
				'value' => $values[ $key ],
			);
		}
		$fields['robots']['options'] = array( '', 'index', 'noindex' );

		Seoward_Admin::agent_notes(
			'item-' . $where,
			$notes,
			array(
				'screen'   => 'term' === $where ? 'term' : 'post',
				'id'       => (int) $id,
				'editor'   => $where,
				'fields'   => $fields,
				'template' => array(
					'title'       => $template['title'],
					'description' => $template['description'],
					'noindex'     => (bool) $template['noindex'],
				),
				'preview'  => 'term' === $where ? '' : rest_url( 'seoward/v1/preview' ),
				'schema'   => array(
					'meta'    => Seoward_Schema_Types::META,
					'value'   => Seoward_Schema_Types::decode( 'term' === $where ? get_term_meta( $id, Seoward_Schema_Types::META, true ) : get_post_meta( $id, Seoward_Schema_Types::META, true ) ),
					'default' => 'term' === $where ? 'CollectionPage' : Seoward_Schema_Types::default_for( (string) get_post_type( $id ) ),
					'types'   => array_map(
						static function ( $def ) {
							return array_keys( $def['fields'] );
						},
						'term' === $where ? Seoward_Schema_Types::term_types() : Seoward_Schema_Types::all()
					),
				),
			)
		);
	}

	/**
	 * The fields, plain HTML (used by the classic box and the term screen).
	 *
	 * @param array      $values   Stored values.
	 * @param array      $template Resolved values with the fields empty (for placeholders).
	 * @param array|null $keyword  Seoward_Items::keyword_report() as saved.
	 * @param array      $terms    Posts: the terms that could be the main one (ID => name); empty when there is no choice.
	 */
	private static function fields( array $values, array $template, $keyword = null, array $terms = array() ) {
		?>
		<div class="seoward-classic">
			<p>
				<label for="seoward-title"><?php esc_html_e( 'Title', 'seoward' ); ?></label>
				<input type="text" id="seoward-title" data-seoward-field="title" name="seoward_meta[title]" class="widefat" value="<?php echo esc_attr( $values['title'] ); ?>" placeholder="<?php echo esc_attr( $template['title'] ); ?>">
				<span class="description"><?php esc_html_e( 'Leave empty to use the template. Tokens such as {site} work here too.', 'seoward' ); ?></span>
			</p>
			<p>
				<label for="seoward-description"><?php esc_html_e( 'Description', 'seoward' ); ?></label>
				<textarea id="seoward-description" data-seoward-field="description" name="seoward_meta[description]" class="widefat" rows="3" placeholder="<?php echo esc_attr( $template['description'] ); ?>"><?php echo esc_textarea( $values['description'] ); ?></textarea>
				<span class="description"><?php esc_html_e( 'About 150 characters. Search engines may show it under the title.', 'seoward' ); ?></span>
			</p>
			<p>
				<label for="seoward-robots"><?php esc_html_e( 'Search engines', 'seoward' ); ?></label>
				<select id="seoward-robots" data-seoward-field="robots" name="seoward_meta[robots]">
					<option value="" <?php selected( $values['robots'], '' ); ?>>
						<?php echo esc_html( $template['noindex'] ? __( 'Default (keep out of search results)', 'seoward' ) : __( 'Default (show in search results)', 'seoward' ) ); ?>
					</option>
					<option value="index" <?php selected( $values['robots'], 'index' ); ?>><?php esc_html_e( 'Show in search results', 'seoward' ); ?></option>
					<option value="noindex" <?php selected( $values['robots'], 'noindex' ); ?>><?php esc_html_e( 'Keep out of search results (noindex)', 'seoward' ); ?></option>
				</select>
				<label class="seoward-classic-check">
					<input type="checkbox" data-seoward-field="nofollow" name="seoward_meta[nofollow]" value="1" <?php checked( $values['nofollow'] ); ?>>
					<?php esc_html_e( 'Ask search engines not to follow links on this page (nofollow)', 'seoward' ); ?>
				</label>
				<label class="seoward-classic-check">
					<input type="checkbox" data-seoward-field="nosnippet" name="seoward_meta[nosnippet]" value="1" <?php checked( $values['nosnippet'] ); ?>>
					<?php esc_html_e( 'No text snippet in search results or AI answers (nosnippet)', 'seoward' ); ?>
				</label>
			</p>
			<p>
				<label for="seoward-keyword"><?php esc_html_e( 'Focus keyword', 'seoward' ); ?></label>
				<input type="text" id="seoward-keyword" data-seoward-field="keyword" name="seoward_meta[keyword]" class="widefat" value="<?php echo esc_attr( $values['keyword'] ); ?>">
				<span class="description"><?php esc_html_e( 'Optional: the phrase this page should be found for. Never printed; checked when you save.', 'seoward' ); ?></span>
			</p>
			<?php if ( $keyword ) : ?>
				<ul class="seoward-keyword-checks" aria-label="<?php esc_attr_e( 'Focus keyword checks', 'seoward' ); ?>">
					<?php foreach ( $keyword['checks'] as $check ) : ?>
						<li class="<?php echo esc_attr( $check['ok'] ? 'is-ok' : 'is-missing' ); ?>">
							<span aria-hidden="true"><?php echo $check['ok'] ? '&#10003;' : '&ndash;'; ?></span>
							<span class="screen-reader-text"><?php echo esc_html( $check['ok'] ? __( 'Passed:', 'seoward' ) : __( 'Missing:', 'seoward' ) ); ?></span>
							<?php echo esc_html( $check['label'] ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p>
				<label for="seoward-canonical"><?php esc_html_e( 'Canonical URL', 'seoward' ); ?></label>
				<input type="url" id="seoward-canonical" data-seoward-field="canonical" name="seoward_meta[canonical]" class="widefat" value="<?php echo esc_attr( $values['canonical'] ); ?>" placeholder="https://">
				<span class="description"><?php esc_html_e( 'Only when this content is a copy of another page. Leave empty otherwise.', 'seoward' ); ?></span>
			</p>
			<p>
				<label for="seoward-breadcrumb-title"><?php esc_html_e( 'Breadcrumb title', 'seoward' ); ?></label>
				<input type="text" id="seoward-breadcrumb-title" data-seoward-field="breadcrumb_title" name="seoward_meta[breadcrumb_title]" class="widefat" value="<?php echo esc_attr( $values['breadcrumb_title'] ); ?>">
				<span class="description"><?php esc_html_e( 'A shorter name for breadcrumb trails. Empty uses the title.', 'seoward' ); ?></span>
			</p>
			<?php if ( count( $terms ) > 1 ) : ?>
				<p>
					<label for="seoward-primary-term"><?php esc_html_e( 'Main category', 'seoward' ); ?></label>
					<select id="seoward-primary-term" data-seoward-field="primary_term" name="seoward_meta[primary_term]">
						<option value=""><?php esc_html_e( 'Let WordPress choose', 'seoward' ); ?></option>
						<?php foreach ( $terms as $term_id => $term_name ) : ?>
							<option value="<?php echo esc_attr( $term_id ); ?>" <?php selected( (string) $values['primary_term'], (string) $term_id ); ?>><?php echo esc_html( $term_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="description"><?php esc_html_e( 'Used in breadcrumbs and, where the category is part of the address, in the address.', 'seoward' ); ?></span>
				</p>
			<?php else : ?>
				<input type="hidden" name="seoward_meta[primary_term]" value="<?php echo esc_attr( $values['primary_term'] ); ?>">
			<?php endif; ?>
			<p>
				<label for="seoward-robots-extra"><?php esc_html_e( 'Extra robots rules', 'seoward' ); ?></label>
				<input type="text" id="seoward-robots-extra" data-seoward-field="robots_extra" name="seoward_meta[robots_extra]" class="widefat" value="<?php echo esc_attr( $values['robots_extra'] ); ?>">
				<span class="description"><?php esc_html_e( 'Rarely needed. Google ignores noarchive, and Bing stops reading it for AI in March 2027. Comma-separated: noarchive, noimageindex, notranslate, max-snippet:50, max-video-preview:10, max-image-preview:standard.', 'seoward' ); ?></span>
			</p>
			<h4 class="seoward-classic-heading"><?php esc_html_e( 'Sharing on social networks', 'seoward' ); ?></h4>
			<p>
				<label for="seoward-share-title"><?php esc_html_e( 'Share title', 'seoward' ); ?></label>
				<input type="text" id="seoward-share-title" data-seoward-field="share_title" name="seoward_meta[share_title]" class="widefat" value="<?php echo esc_attr( $values['share_title'] ); ?>" placeholder="<?php esc_attr_e( 'Same as the search title', 'seoward' ); ?>">
			</p>
			<p>
				<label for="seoward-share-description"><?php esc_html_e( 'Share description', 'seoward' ); ?></label>
				<textarea id="seoward-share-description" data-seoward-field="share_description" name="seoward_meta[share_description]" class="widefat" rows="2" placeholder="<?php esc_attr_e( 'Same as the search description', 'seoward' ); ?>"><?php echo esc_textarea( $values['share_description'] ); ?></textarea>
			</p>
			<p>
				<label for="seoward-share-image"><?php esc_html_e( 'Share image URL', 'seoward' ); ?></label>
				<input type="url" id="seoward-share-image" data-seoward-field="share_image" name="seoward_meta[share_image]" class="widefat" value="<?php echo esc_attr( $values['share_image'] ); ?>" placeholder="https://">
				<span class="description"><?php esc_html_e( 'Shown when the page is shared on Facebook, LinkedIn, X or in chat apps. A JPEG or PNG, ideally 1200 by 630 pixels; copy its address from the Media Library. Leave empty to use the featured image.', 'seoward' ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Write the submitted fields through the registered meta sanitizers.
	 *
	 * @param string $kind 'post' or 'term'.
	 * @param int    $id   Object ID.
	 */
	private static function store( $kind, $id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the caller verified the nonce.
		foreach ( Seoward_Meta::fields() as $key => $field ) {
			// Each value through its own field's sanitizer (a line of text, an address, a robots rule...).
			// A missing key is an unticked box or an emptied field: clear it.
			$value = isset( $_POST['seoward_meta'][ $key ] ) && is_string( $_POST['seoward_meta'][ $key ] )
				? Seoward_Meta::sanitize_field( $key, wp_unslash( $_POST['seoward_meta'][ $key ] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_field() applies the field's registered sanitizer.
				: ( 'boolean' === $field[0] ? false : '' );
			Seoward_Meta::set( $kind, $id, $key, $value );
		}
		// phpcs:enable
	}

	/* ---------------------------------------------------------------------
	 * Authors (user profile)
	 * ------------------------------------------------------------------ */

	/**
	 * Author details for the schema: printed on the author's profile page
	 * (ProfilePage) and on their articles. The bio and website come from the
	 * profile fields WordPress already has.
	 *
	 * @param WP_User $user User being edited.
	 */
	public static function render_user( $user ) {
		// Only people who write (and so have an author page) need these fields.
		if ( ! current_user_can( 'edit_user', $user->ID ) || ! user_can( $user, 'edit_posts' ) ) {
			return;
		}
		wp_nonce_field( 'seoward_user_' . $user->ID, 'seoward_user_nonce' );
		?>
		<h2><?php esc_html_e( 'Author details for search engines (SEOWard)', 'seoward' ); ?></h2>
		<p><?php esc_html_e( 'Used in the structured data of your author page and your articles, with the biography and website above. Leave empty to leave them out.', 'seoward' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="seoward-job-title"><?php esc_html_e( 'Job title', 'seoward' ); ?></label></th>
				<td><input type="text" id="seoward-job-title" data-seoward-field="author.job_title" name="seoward_author[job_title]" class="regular-text" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, Seoward_Schema::AUTHOR_JOB, true ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="seoward-same-as"><?php esc_html_e( 'Profiles elsewhere', 'seoward' ); ?></label></th>
				<td>
					<textarea id="seoward-same-as" data-seoward-field="author.same_as" name="seoward_author[same_as]" rows="3" class="large-text"><?php echo esc_textarea( (string) get_user_meta( $user->ID, Seoward_Schema::AUTHOR_SAME_AS, true ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One full address per line, such as your LinkedIn or professional body listing.', 'seoward' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/** @param int $user_id User being saved. */
	public static function save_user( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) || ! user_can( $user_id, 'edit_posts' ) || ! isset( $_POST['seoward_user_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['seoward_user_nonce'] ) ), 'seoward_user_' . $user_id ) ) {
			return;
		}
		$job  = isset( $_POST['seoward_author']['job_title'] ) && is_string( $_POST['seoward_author']['job_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seoward_author']['job_title'] ) ) : '';
		// One address per line, each through esc_url_raw() (sanitize_textarea_field() would strip the %C3%A9 from a profile address).
		$lines = isset( $_POST['seoward_author']['same_as'] ) && is_string( $_POST['seoward_author']['same_as'] ) ? array_map( 'esc_url_raw', array_map( 'trim', preg_split( '/[\r\n]+/', wp_unslash( $_POST['seoward_author']['same_as'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each line is sanitized by esc_url_raw().
		$urls  = array();
		foreach ( $lines as $line ) {
			$url = preg_match( '#^https?://[^/\s]+\.[^/\s]+#i', $line ) ? esc_url_raw( $line, array( 'http', 'https' ) ) : ''; // Full addresses only.
			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}
		$same_as = implode( "\n", array_unique( $urls ) );
		if ( (string) get_user_meta( $user_id, Seoward_Schema::AUTHOR_JOB, true ) === $job && (string) get_user_meta( $user_id, Seoward_Schema::AUTHOR_SAME_AS, true ) === $same_as ) {
			return; // Nothing changed: leave the page caches warm.
		}
		'' === $job ? delete_user_meta( $user_id, Seoward_Schema::AUTHOR_JOB ) : update_user_meta( $user_id, Seoward_Schema::AUTHOR_JOB, $job );
		'' !== $same_as ? update_user_meta( $user_id, Seoward_Schema::AUTHOR_SAME_AS, $same_as ) : delete_user_meta( $user_id, Seoward_Schema::AUTHOR_SAME_AS );
		Seoward_Compat::flush_cache();
	}
}
