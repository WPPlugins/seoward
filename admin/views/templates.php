<?php
/**
 * Titles and meta: the global templates for every kind of page.
 *
 * @package Seoward
 * @var array $args { keys: template key => label }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$keys = $args['keys'];

// Group the keys into cards.
$groups = array(
	'home'    => array( __( 'Home page', 'seoward' ), __( 'Used for your front page. A static front page can still override it in the editor.', 'seoward' ), array() ),
	'pt'      => array( __( 'Content', 'seoward' ), __( 'Every post, page and custom post type. Anything typed into a page in the editor wins over these.', 'seoward' ), array() ),
	'tax'     => array( __( 'Categories and tags', 'seoward' ), __( 'Archive pages for each taxonomy. Each term can override these on its edit screen.', 'seoward' ), array() ),
	'archive' => array( __( 'Post type archives', 'seoward' ), __( 'Listing pages of custom post types, such as an events calendar or a portfolio.', 'seoward' ), array() ),
	'other'   => array( __( 'Other pages', 'seoward' ), __( 'Author and date archives, search results and the page-not-found page.', 'seoward' ), array() ),
);
foreach ( $keys as $key => $label ) {
	if ( 'home' === $key ) {
		$group = 'home';
	} elseif ( preg_match( '/^(pt|tax|archive)_/', $key, $m ) ) {
		$group = $m[1];
	} else {
		$group = 'other';
	}
	$groups[ $group ][2][ $key ] = $label;
}

$tokens = Seoward_Resolver::token_help();

$agent_templates = array();
foreach ( $keys as $key => $label ) {
	$fields = array( 'title' => "seoward[templates][{$key}][title]" );
	if ( 'not_found' !== $key ) {
		$fields['description'] = "seoward[templates][{$key}][description]";
		$fields['noindex']     = "seoward[templates][{$key}][noindex]";
	}
	if ( 0 === strpos( $key, 'pt_' ) ) {
		$fields['schema'] = "seoward[templates][{$key}][schema]";
	}
	$agent_templates[ $key ] = array(
		'label'   => $label,
		'fields'  => $fields,
		'value'   => Seoward_Settings::template( $key ),
		'default' => Seoward_Settings::template_default( $key ),
	);
}
?>
<div class="wrap seoward-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Titles and meta', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'templates' ); ?>
	<?php seoward_saved_notice(); ?>
	<?php seoward_standby_notice(); ?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Titles and meta', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'The defaults for every page on your site. Set them once here and only write titles by hand where a page needs one.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	Seoward_Admin::agent_notes(
		'templates',
		array(
			__( 'This screen sets the default title, description and noindex setting for each kind of page on the site. A title or description typed into a single page or term in the editor overrides these.', 'seoward' ),
			__( 'Each card holds one or more templates. A template has a Title field, a Description field and a noindex checkbox. The page-not-found template has a title only.', 'seoward' ),
			__( 'Templates use tokens in curly braces, such as {title} {sep} {site}. The full list is in the collapsed "Tokens you can use" section at the top of the form. Unknown tokens are dropped, and a separator next to an empty token is removed.', 'seoward' ),
			__( 'An empty Title goes back to the built-in default, shown as the field placeholder. An empty Description means pages of that kind have no description, so leave {excerpt} in place unless the site owner wants that.', 'seoward' ),
			__( 'Nothing is saved until the "Save changes" button at the bottom is pressed. It saves every card at once and reloads this screen with a "Settings saved." message.', 'seoward' ),
			__( 'Ticking noindex keeps every page of that kind out of search results. Only change it when the site owner has asked for that.', 'seoward' ),
			__( 'Search results usually show about 60 characters of a title and about 150 of a description.', 'seoward' ),
			__( 'Each post type also has a Schema type: what its pages are about in structured data (Blog post, Product, Service, FAQ page...). Pages can override it in the editor.', 'seoward' ),
		),
		array(
			'screen'       => 'templates',
			'save'         => __( 'Save changes', 'seoward' ),
			'separator'    => Seoward_Settings::get( 'separator' ),
			'tokens'       => $tokens,
			'templates'    => $agent_templates,
			'schema_types' => array_map(
				static function ( $def ) {
					return $def['label'];
				},
				Seoward_Schema_Types::all()
			),
		)
	);
	?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-settings">
		<input type="hidden" name="action" value="seoward_save_settings">
		<input type="hidden" name="seoward_screen" value="<?php echo esc_attr( Seoward_Admin::SLUG ); ?>">
		<?php wp_nonce_field( 'seoward_save_settings' ); ?>

		<details class="seoward-card seoward-tokens">
			<summary><?php esc_html_e( 'Tokens you can use', 'seoward' ); ?></summary>
			<table class="seoward-token-table">
				<?php foreach ( $tokens as $token => $meaning ) : ?>
					<tr><td><code><?php echo esc_html( $token ); ?></code></td><td><?php echo esc_html( $meaning ); ?></td></tr>
				<?php endforeach; ?>
			</table>
			<p class="seoward-hint"><?php esc_html_e( 'Tokens with nothing to show are left out, along with any separator next to them. Clear a title to go back to the default.', 'seoward' ); ?></p>
		</details>

		<?php foreach ( $groups as $group => $card ) : ?>
			<?php
			if ( ! $card[2] ) {
				continue;
			}
			?>
			<section class="seoward-card seoward-section">
				<header>
					<h3><?php echo esc_html( $card[0] ); ?></h3>
					<p><?php echo esc_html( $card[1] ); ?></p>
				</header>
				<div class="seoward-fields">
					<?php foreach ( $card[2] as $key => $label ) : ?>
						<?php
						$template = Seoward_Settings::template( $key );
						$id       = 'seoward-' . sanitize_html_class( $key );
						?>
						<fieldset class="seoward-template">
							<legend><?php echo esc_html( $label ); ?></legend>
							<?php $bricks_layouts = Seoward_Compat::bricks_templates_for( $key ); ?>
							<?php if ( $bricks_layouts ) : ?>
								<p class="seoward-hint" data-seoward-field="<?php echo esc_attr( "templates.{$key}.bricks" ); ?>">
									<?php esc_html_e( 'Laid out by Bricks template:', 'seoward' ); ?>
									<?php foreach ( $bricks_layouts as $i => $layout ) : ?>
										<?php echo esc_html( $i ? ', ' : '' ); ?>
										<?php if ( '' !== $layout['edit'] ) : ?>
											<a href="<?php echo esc_url( $layout['edit'] ); ?>"><?php echo esc_html( $layout['title'] ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $layout['title'] ); ?>
										<?php endif; ?>
									<?php endforeach; ?>
									<?php esc_html_e( '(its design; the title and description below still come from SEOWard).', 'seoward' ); ?>
								</p>
							<?php endif; ?>
							<div class="seoward-field">
								<label for="<?php echo esc_attr( $id ); ?>-title"><?php esc_html_e( 'Title', 'seoward' ); ?></label>
								<input type="text" class="seoward-input-wide" id="<?php echo esc_attr( $id ); ?>-title" data-seoward-field="<?php echo esc_attr( "templates.{$key}.title" ); ?>" name="seoward[templates][<?php echo esc_attr( $key ); ?>][title]" value="<?php echo esc_attr( $template['title'] ); ?>" placeholder="<?php echo esc_attr( Seoward_Settings::template_default( $key )['title'] ); ?>">
							</div>
							<?php if ( 'not_found' !== $key ) : ?>
								<div class="seoward-field">
									<label for="<?php echo esc_attr( $id ); ?>-description"><?php esc_html_e( 'Description', 'seoward' ); ?></label>
									<input type="text" class="seoward-input-wide" id="<?php echo esc_attr( $id ); ?>-description" data-seoward-field="<?php echo esc_attr( "templates.{$key}.description" ); ?>" name="seoward[templates][<?php echo esc_attr( $key ); ?>][description]" value="<?php echo esc_attr( $template['description'] ); ?>">
								</div>
								<label class="seoward-check">
									<input type="checkbox" data-seoward-field="<?php echo esc_attr( "templates.{$key}.noindex" ); ?>" name="seoward[templates][<?php echo esc_attr( $key ); ?>][noindex]" value="1" <?php checked( (int) $template['noindex'], 1 ); ?>>
									<span><?php esc_html_e( 'Keep these pages out of search results (noindex)', 'seoward' ); ?></span>
								</label>
							<?php endif; ?>
							<?php
							$example = Seoward_Items::example( $key );
							if ( $example ) :
								?>
								<div class="seoward-snippet" aria-label="<?php esc_attr_e( 'Example search result', 'seoward' ); ?>" role="group">
									<span class="seoward-snippet-label">
										<?php
										/* translators: %s: name of a page, post or term. */
										echo esc_html( sprintf( __( 'In search results, for example "%s":', 'seoward' ), $example['for'] ) );
										?>
									</span>
									<span class="seoward-snippet-url"><?php echo esc_html( preg_replace( '#^https?://#', '', untrailingslashit( $example['url'] ) ) ); ?></span>
									<span class="seoward-snippet-title"><?php echo esc_html( $example['title'] ); ?></span>
									<?php if ( 'not_found' !== $key ) : ?>
										<span class="seoward-snippet-desc"><?php echo esc_html( '' === $example['description'] ? __( '(no description: search engines pick text from the page)', 'seoward' ) : $example['description'] ); ?></span>
									<?php endif; ?>
								</div>
							<?php endif; ?>
							<?php if ( 0 === strpos( $key, 'pt_' ) ) : ?>
								<div class="seoward-field">
									<label for="<?php echo esc_attr( $id ); ?>-schema"><?php esc_html_e( 'Schema type', 'seoward' ); ?></label>
									<select id="<?php echo esc_attr( $id ); ?>-schema" data-seoward-field="<?php echo esc_attr( "templates.{$key}.schema" ); ?>" name="seoward[templates][<?php echo esc_attr( $key ); ?>][schema]">
										<?php foreach ( Seoward_Schema_Types::all() as $type => $def ) : ?>
											<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $template['schema'], $type ); ?>><?php echo esc_html( $def['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="seoward-hint"><?php esc_html_e( 'What these pages are about, for structured data. Each page can choose its own in the editor.', 'seoward' ); ?></p>
								</div>
							<?php endif; ?>
						</fieldset>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>

		<div class="seoward-actions seoward-actions-sticky">
			<span class="seoward-hint"><?php esc_html_e( 'Examples update after saving.', 'seoward' ); ?></span>
			<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
		</div>
	</form>
</div>
