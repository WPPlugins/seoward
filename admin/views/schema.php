<?php
/**
 * Schema: who publishes the site, printed as JSON-LD on every page.
 *
 * @package Seoward
 * @var array $args { schema: Seoward_Schema::settings() }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$schema = $args['schema'];
// Contact pages on this site are stored as post:ID; show their address.
$schema['contacts'] = Seoward_Schema::contacts_for_display( $schema['contacts'] );
$types  = array(
	'Organization'  => __( 'Organisation', 'seoward' ),
	'LocalBusiness' => __( 'Local business', 'seoward' ),
	'Person'        => __( 'Person', 'seoward' ),
);

// What the publisher really uses with the fields as they are (logo fallbacks under 112px are skipped).
$effective     = Seoward_Schema::effective();
$fallback_logo = 'schema' !== $effective['logo_source'] ? $effective['logo'] : '';

/**
 * One text-like field.
 *
 * @param string $key   Schema setting key.
 * @param string $label Label.
 * @param string $type  Input type, or `textarea`.
 * @param string $hint  Hint under the field.
 * @param string $placeholder Placeholder.
 */
$field = static function ( $key, $label, $type = 'text', $hint = '', $placeholder = '' ) use ( $schema ) {
	$id   = 'seoward-schema-' . $key;
	$name = 'seoward[schema][' . $key . ']';
	?>
	<div class="seoward-field">
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
		<?php if ( 'textarea' === $type ) : ?>
			<textarea id="<?php echo esc_attr( $id ); ?>" data-seoward-field="<?php echo esc_attr( 'schema.' . $key ); ?>" name="<?php echo esc_attr( $name ); ?>"<?php echo '' !== $hint ? ' aria-describedby="' . esc_attr( $id . '-hint' ) . '"' : ''; ?> rows="4" class="seoward-input-wide" placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_textarea( $schema[ $key ] ); ?></textarea>
		<?php else : ?>
			<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" data-seoward-field="<?php echo esc_attr( 'schema.' . $key ); ?>" name="<?php echo esc_attr( $name ); ?>"<?php echo '' !== $hint ? ' aria-describedby="' . esc_attr( $id . '-hint' ) . '"' : ''; ?> class="seoward-input-wide" value="<?php echo esc_attr( $schema[ $key ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>">
		<?php endif; ?>
		<?php if ( '' !== $hint ) : ?>
			<p class="seoward-hint" id="<?php echo esc_attr( $id . '-hint' ); ?>"><?php echo esc_html( $hint ); ?></p>
		<?php endif; ?>
	</div>
	<?php
};
?>
<div class="wrap seoward-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Schema', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'schema' ); ?>
	<?php seoward_saved_notice(); ?>
	<?php
	if ( ! empty( $_GET['tpl_bad'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only count.
		/* translators: %d: number of templates. */
		seoward_notice( 'error', sprintf( _n( '%d schema template was not saved: its JSON-LD is not valid JSON, or is too long. The last saved version is kept.', '%d schema templates were not saved: their JSON-LD is not valid JSON, or is too long. The last saved versions are kept.', (int) $_GET['tpl_bad'], 'seoward' ), (int) $_GET['tpl_bad'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	?>
	<?php seoward_standby_notice(); ?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Schema', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'Tell search engines and AI assistants who is behind this site. SEOWard adds it to every page as structured data, along with the page itself and its breadcrumb trail.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	Seoward_Admin::agent_notes(
		'schema',
		array(
			__( 'This screen sets the site-wide structured data (JSON-LD schema) printed on every page: who publishes the site, plus a WebSite node. Each page also gets a WebPage node and a breadcrumb trail built automatically from its title, description and position on the site.', 'seoward' ),
			__( 'First choose who publishes the site: Organisation, Local business or Person. Organisation shows a kind of organisation (Corporation, Online business, NGO...); Local business shows the business type, opening hours and price range. A software or B2B company with no shop is an Organisation of kind Corporation; schema.org has no software company type, so its field goes in "Topics".', 'seoward' ),
			__( 'Company details (legal name, other names, parent company, contact points, offices, topics) are optional. Contact points take one per line as "Sales | phone | email | contact page address" in any order. Offices take one per line as "Name | one-line address | phone".', 'seoward' ),
			__( 'Returns (organisations and local businesses that sell goods): the return policy Google can show beside products. Leave "Not stated" unless the site owner gave the policy; it must match the returns page.', 'seoward' ),
			__( 'The Website section sets the schema language (empty uses the WordPress site language), a website description separate from the tagline, and an optional search box action.', 'seoward' ),
			__( 'Empty fields are left out of the schema. An empty name uses the site title, and an empty logo uses the theme logo or the site icon.', 'seoward' ),
			__( 'Opening hours take one line per rule in schema.org format, such as "Mo-Fr 08:00-17:00" or "Sa 09:00-12:00". Social profiles take one full address per line.', 'seoward' ),
			__( 'Only enter details the site owner has given or that already appear on the site, such as the contact page. Wrong addresses or phone numbers in schema can mislead search engines.', 'seoward' ),
			__( 'Nothing is saved until the "Save changes" button at the bottom is pressed. The screen then reloads with a "Settings saved." message.', 'seoward' ),
			__( 'Below that form, "Schema templates" is a separate form with its own "Save templates" button. A template is JSON-LD printed on every page that matches its rules, one rule per line: site (every page), singular (every single post or page), post_type:post, post:123 (one item by ID), archive (every listing), taxonomy:category, term:category:12. A line starting with "not" leaves pages out. A node whose @id is one SEOWard prints (the publisher, the WebSite, {url}#webpage, {url}#main) adds to that node instead of standing beside it. Text can use tokens such as {seo_title}, {seo_description}, {url} and {featured_image}. Templates imported from Rank Math arrive here. Only add or change one when the site owner asked, and only with facts the pages show.', 'seoward' ),
		),
		array(
			'screen'         => 'schema',
			'save'           => __( 'Save changes', 'seoward' ),
			'field_prefix'   => 'seoward[schema]',
			'types'          => Seoward_Schema::TYPES,
			'business_types' => Seoward_Schema::BUSINESS_TYPES,
			'org_types'      => Seoward_Schema::ORG_TYPES,
			'line_fields'    => Seoward_Schema::LINE_KEYS,
			'value'          => $schema,
			'templates'      => array(
				'action'       => 'seoward_schema_templates',
				'field_prefix' => 'tpl[n]',
				'fields'       => array( 'title', 'rules', 'json', 'delete' ),
				'rule_kinds'   => Seoward_Schema_Templates::ON,
				'tokens'       => explode( '|', Seoward_Schema_Types::CUSTOM_TOKENS ),
				'value'        => array_map(
					static function ( $t ) {
						return array(
							'id'    => $t['id'],
							'title' => $t['title'],
							'rules' => Seoward_Schema_Templates::rules_text( $t['rules'] ),
						);
					},
					Seoward_Schema_Templates::all()
				),
			),
		)
	);
	?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-settings seoward-schema">
		<input type="hidden" name="action" value="seoward_save_settings">
		<input type="hidden" name="seoward_screen" value="<?php echo esc_attr( Seoward_Admin::SCHEMA_SLUG ); ?>">
		<?php wp_nonce_field( 'seoward_save_settings' ); ?>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Structured data', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Turn this off if another plugin or the theme already prints schema for the whole site.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<input type="hidden" name="seoward[schema][enabled]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="schema.enabled" name="seoward[schema][enabled]" value="1" <?php checked( (int) $schema['enabled'], 1 ); ?>>
					<span><?php esc_html_e( 'Print schema on every page', 'seoward' ); ?></span>
				</label>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Who runs this site', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'The publisher every page points to. Choose Local business for a trade, clinic, shop or anyone customers visit or call.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset class="seoward-segment seoward-segment-words">
					<legend class="screen-reader-text"><?php esc_html_e( 'Publisher type', 'seoward' ); ?></legend>
					<?php foreach ( $types as $value => $label ) : ?>
						<label>
							<input type="radio" data-seoward-field="schema.type" name="seoward[schema][type]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $schema['type'], $value ); ?>>
							<span><?php echo esc_html( $label ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<div class="seoward-field seoward-only-org">
					<label for="seoward-schema-org_type"><?php esc_html_e( 'Kind of organisation', 'seoward' ); ?></label>
					<select id="seoward-schema-org_type" data-seoward-field="schema.org_type" name="seoward[schema][org_type]">
						<?php foreach ( Seoward_Schema::ORG_TYPES as $type ) : ?>
							<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $schema['org_type'], $type ); ?>><?php echo esc_html( trim( preg_replace( '/(?<!^)([A-Z])(?=[a-z])/', ' $1', $type ) ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="seoward-hint"><?php esc_html_e( 'A company, including a software or B2B firm, is a Corporation. "Organization" is fine when nothing fits.', 'seoward' ); ?></p>
				</div>

				<div class="seoward-field seoward-only-local">
					<label for="seoward-schema-business_type"><?php esc_html_e( 'Type of business', 'seoward' ); ?></label>
					<select id="seoward-schema-business_type" data-seoward-field="schema.business_type" name="seoward[schema][business_type]">
						<?php foreach ( Seoward_Schema::BUSINESS_TYPES as $type ) : ?>
							<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $schema['business_type'], $type ); ?>><?php echo esc_html( trim( preg_replace( '/(?<!^)([A-Z])(?=[a-z])/', ' $1', $type ) ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="seoward-hint"><?php esc_html_e( 'The closest match. "Local Business" is fine when nothing fits.', 'seoward' ); ?></p>
				</div>

				<?php
				$field( 'name', __( 'Name', 'seoward' ), 'text', '', wp_strip_all_tags( get_bloginfo( 'name' ) ) );
				$field(
					'logo',
					__( 'Logo or photo URL', 'seoward' ),
					'url',
					'none' === $effective['logo_source']
						? __( 'No logo yet: the theme logo and site icon are missing or smaller than 112 by 112 pixels, which Google ignores. Paste the address of a square image at least that big.', 'seoward' )
						: ( '' !== $effective['logo_note'] ? $effective['logo_note'] : __( 'A square image of at least 112 by 112 pixels. Leave empty to use the theme logo or site icon. AVIF and WebP logos are printed as a PNG copy, made when you save.', 'seoward' ) ),
					$fallback_logo
				);
				$field( 'description', __( 'Short description', 'seoward' ), 'text', __( 'One sentence on what you do and where.', 'seoward' ) );
				?>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Contact and location', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Use the same details as your Google Business Profile and contact page, so every source agrees.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<?php
				$field( 'phone', __( 'Phone', 'seoward' ), 'tel', '', '+64 9 123 4567' );
				$field( 'email', __( 'Email', 'seoward' ), 'email' );
				?>
				<div class="seoward-address seoward-not-person">
					<?php
					$field( 'street', __( 'Street address', 'seoward' ) );
					$field( 'locality', __( 'Town or city', 'seoward' ) );
					$field( 'region', __( 'Region', 'seoward' ) );
					$field( 'postcode', __( 'Postcode', 'seoward' ) );
					$field( 'country', __( 'Country code', 'seoward' ), 'text', __( 'Two letters, such as NZ or AU.', 'seoward' ) );
					?>
				</div>
				<div class="seoward-not-person">
					<?php $field( 'area', __( 'Areas served', 'seoward' ), 'text', __( 'Separate places with commas, such as Auckland, Waikato.', 'seoward' ) ); ?>
				</div>
				<div class="seoward-only-local">
					<?php
					$field( 'hours', __( 'Opening hours', 'seoward' ), 'textarea', __( 'One line each, such as Mo-Fr 08:00-17:00 or Sa 09:00-12:00. Days: Mo Tu We Th Fr Sa Su.', 'seoward' ), "Mo-Fr 08:00-17:00\nSa 09:00-12:00" );
					$field( 'price', __( 'Price range', 'seoward' ), 'text', __( 'Optional, such as $$ or $50-$200.', 'seoward' ) );
					?>
				</div>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Company details', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Optional. They help search engines and AI assistants tell your company apart from others with a similar name.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<div class="seoward-not-person">
					<?php $field( 'legal_name', __( 'Legal name', 'seoward' ), 'text', __( 'The registered name, such as "Example Holdings Inc.", when it differs from the name above.', 'seoward' ) ); ?>
				</div>
				<?php $field( 'alternate_names', __( 'Other names', 'seoward' ), 'textarea', __( 'Abbreviations or former names, one per line.', 'seoward' ) ); ?>
				<div class="seoward-not-person seoward-field-pair">
					<?php
					$field( 'parent_name', __( 'Parent company', 'seoward' ), 'text', __( 'The group this company belongs to.', 'seoward' ) );
					$field( 'parent_url', __( 'Parent company website', 'seoward' ), 'url', '', 'https://' );
					?>
				</div>
				<?php
				$field( 'knows_about', __( 'Topics', 'seoward' ), 'text', __( 'What you are expert in, separated by commas, such as "transit maps, GTFS, timetables".', 'seoward' ) );
				$field( 'contacts', __( 'Contact points', 'seoward' ), 'textarea', __( 'One per line: what it is for, then a phone, email or contact page address, separated by |.', 'seoward' ), "Sales | +1 503 555 0100 | sales@example.com
Customer support | support@example.com | https://example.com/support/" );
				?>
				<div class="seoward-not-person">
					<?php $field( 'locations', __( 'Offices', 'seoward' ), 'textarea', __( 'One per line: name | address on one line | phone (optional). The main address above stays the head office.', 'seoward' ), "Portland office | 1 Main St, Portland, OR 97201, USA | +1 503 555 0100
Wellington office | 2 Lambton Quay, Wellington 6011, New Zealand" ); ?>
				</div>
			</div>
		</section>

		<section class="seoward-card seoward-section seoward-not-person-section">
			<header>
				<h3><?php esc_html_e( 'Returns', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'For shops. Google reads a store\'s return policy from here and can show it beside your products. Leave "Not stated" if you do not sell goods.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<div class="seoward-not-person">
					<div class="seoward-field">
						<label for="seoward-schema-returns"><?php esc_html_e( 'Return policy', 'seoward' ); ?></label>
						<select id="seoward-schema-returns" data-seoward-field="schema.returns" name="seoward[schema][returns]">
							<option value="" <?php selected( $schema['returns'], '' ); ?>><?php esc_html_e( 'Not stated', 'seoward' ); ?></option>
							<option value="window" <?php selected( $schema['returns'], 'window' ); ?>><?php esc_html_e( 'Returns within a number of days', 'seoward' ); ?></option>
							<option value="unlimited" <?php selected( $schema['returns'], 'unlimited' ); ?>><?php esc_html_e( 'Returns at any time', 'seoward' ); ?></option>
							<option value="none" <?php selected( $schema['returns'], 'none' ); ?>><?php esc_html_e( 'No returns', 'seoward' ); ?></option>
						</select>
					</div>
					<div class="seoward-field-pair">
						<?php $field( 'returns_days', __( 'Days to return', 'seoward' ), 'number', __( 'For "within a number of days".', 'seoward' ) ); ?>
						<?php $field( 'returns_country', __( 'Country', 'seoward' ), 'text', __( 'Two letters, such as NZ. Empty uses the address country.', 'seoward' ) ); ?>
					</div>
					<div class="seoward-field-pair">
						<div class="seoward-field">
						<label for="seoward-schema-returns_fees"><?php esc_html_e( 'Who pays for returns', 'seoward' ); ?></label>
						<select id="seoward-schema-returns_fees" data-seoward-field="schema.returns_fees" name="seoward[schema][returns_fees]">
							<option value="" <?php selected( $schema['returns_fees'], '' ); ?>><?php esc_html_e( 'Not stated', 'seoward' ); ?></option>
							<option value="free" <?php selected( $schema['returns_fees'], 'free' ); ?>><?php esc_html_e( 'Free returns', 'seoward' ); ?></option>
							<option value="customer" <?php selected( $schema['returns_fees'], 'customer' ); ?>><?php esc_html_e( 'The customer', 'seoward' ); ?></option>
						</select>
					</div>
					<div class="seoward-field">
						<label for="seoward-schema-returns_method"><?php esc_html_e( 'How to return', 'seoward' ); ?></label>
						<select id="seoward-schema-returns_method" data-seoward-field="schema.returns_method" name="seoward[schema][returns_method]">
							<option value="" <?php selected( $schema['returns_method'], '' ); ?>><?php esc_html_e( 'Not stated', 'seoward' ); ?></option>
							<option value="mail" <?php selected( $schema['returns_method'], 'mail' ); ?>><?php esc_html_e( 'By post', 'seoward' ); ?></option>
							<option value="store" <?php selected( $schema['returns_method'], 'store' ); ?>><?php esc_html_e( 'In store', 'seoward' ); ?></option>
						</select>
					</div>
					</div>
					<?php $field( 'returns_url', __( 'Returns policy page', 'seoward' ), 'url', __( 'The page that explains returns.', 'seoward' ), 'https://' ); ?>
				</div>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Website', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'How the site itself is described in the schema.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<?php
				$field( 'website_description', __( 'Website description', 'seoward' ), 'text', __( 'Leave empty to use the tagline. Use this when the tagline is a slogan rather than a description.', 'seoward' ), wp_strip_all_tags( get_bloginfo( 'description' ) ) );
				$field( 'language', __( 'Language', 'seoward' ), 'text', __( 'A language code such as en-US or en-NZ. Leave empty to use the site language from Settings, General.', 'seoward' ), get_bloginfo( 'language' ) );
				?>
				<input type="hidden" name="seoward[schema][search_action]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="schema.search_action" name="seoward[schema][search_action]" value="1" <?php checked( (int) $schema['search_action'], 1 ); ?>>
					<span><?php esc_html_e( 'Describe the site search (SearchAction)', 'seoward' ); ?></span>
				</label>
				<p class="seoward-hint"><?php esc_html_e( 'Tells search engines and assistants how to search this site. Google stopped showing its sitelinks search box in 2024, so this is optional.', 'seoward' ); ?></p>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Profiles elsewhere', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Facebook, Instagram, LinkedIn, YouTube, Google Business Profile and similar. This is how search engines and AI assistants connect them to you.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<?php $field( 'same_as', __( 'Profile URLs', 'seoward' ), 'textarea', __( 'One full address per line.', 'seoward' ), "https://www.facebook.com/…\nhttps://www.linkedin.com/company/…" ); ?>
			</div>
		</section>

		<div class="seoward-actions seoward-actions-sticky">
			<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
		</div>
	</form>

	<?php
	$templates   = Seoward_Schema_Templates::all();
	$templates[] = array(
		'id'    => '',
		'title' => '',
		'rules' => array(),
		'json'  => '',
	);
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-settings seoward-schema-templates" id="seoward-schema-templates">
		<input type="hidden" name="action" value="seoward_schema_templates">
		<?php wp_nonce_field( 'seoward_schema_templates' ); ?>
		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Schema templates', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Extra JSON-LD for every page that matches a rule, instead of pasting it into each page. Most sites need none: a page\'s own schema is set when editing the page.', 'seoward' ); ?></p>
				<p class="seoward-hint" id="seoward-tpl-rules-hint"><?php esc_html_e( 'Rules, one per line: site (every page), singular (every single post or page), post_type:post, post:123 (one item by its ID), archive (every listing), taxonomy:category, term:category:12. Start a line with "not" to leave pages out, such as "not post:45".', 'seoward' ); ?></p>
				<p class="seoward-hint" id="seoward-tpl-json-hint"><?php esc_html_e( 'JSON-LD: one object or a list. A node with the @id of one SEOWard prints (the publisher, the WebSite, {url}#webpage, {url}#main) adds to that node; anything else is printed beside it. Text can use {seo_title}, {seo_description}, {url}, {featured_image}, {title}, {excerpt}, {author}, {date_iso} and {modified_iso}.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<?php foreach ( $templates as $i => $template ) : ?>
					<?php
					$new = '' === $template['id'];
					$tid = 'seoward-tpl-' . $i;
					?>
					<fieldset class="seoward-group seoward-template">
						<legend>
							<?php
							/* translators: %s: template title. */
							echo esc_html( $new ? __( 'Add a template', 'seoward' ) : sprintf( __( 'Template: %s', 'seoward' ), '' !== $template['title'] ? $template['title'] : $template['id'] ) );
							?>
						</legend>
						<input type="hidden" name="tpl[<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr( $template['id'] ); ?>">
						<div class="seoward-field">
							<label for="<?php echo esc_attr( $tid . '-title' ); ?>"><?php esc_html_e( 'Name', 'seoward' ); ?></label>
							<input type="text" id="<?php echo esc_attr( $tid . '-title' ); ?>" class="seoward-input-wide" name="tpl[<?php echo (int) $i; ?>][title]" data-seoward-field="<?php echo esc_attr( 'templates.' . $i . '.title' ); ?>" value="<?php echo esc_attr( $template['title'] ); ?>">
						</div>
						<div class="seoward-field">
							<label for="<?php echo esc_attr( $tid . '-rules' ); ?>"><?php esc_html_e( 'Where it prints', 'seoward' ); ?></label>
							<textarea id="<?php echo esc_attr( $tid . '-rules' ); ?>" class="seoward-input-wide" rows="3" name="tpl[<?php echo (int) $i; ?>][rules]" data-seoward-field="<?php echo esc_attr( 'templates.' . $i . '.rules' ); ?>" aria-describedby="seoward-tpl-rules-hint" spellcheck="false"><?php echo esc_textarea( Seoward_Schema_Templates::rules_text( $template['rules'] ) ); ?></textarea>
							<?php if ( ! $new && ! $template['rules'] ) : ?>
								<p class="seoward-hint"><?php esc_html_e( 'No rules: this template prints nowhere.', 'seoward' ); ?></p>
							<?php endif; ?>
						</div>
						<div class="seoward-field">
							<label for="<?php echo esc_attr( $tid . '-json' ); ?>"><?php esc_html_e( 'JSON-LD', 'seoward' ); ?></label>
							<textarea id="<?php echo esc_attr( $tid . '-json' ); ?>" class="seoward-input-wide code" rows="<?php echo $new ? 5 : 10; ?>" name="tpl[<?php echo (int) $i; ?>][json]" data-seoward-field="<?php echo esc_attr( 'templates.' . $i . '.json' ); ?>" aria-describedby="seoward-tpl-json-hint" spellcheck="false"><?php echo esc_textarea( $template['json'] ); ?></textarea>
						</div>
						<?php if ( ! $new ) : ?>
							<label class="seoward-check">
								<input type="checkbox" name="tpl[<?php echo (int) $i; ?>][delete]" value="1" data-seoward-field="<?php echo esc_attr( 'templates.' . $i . '.delete' ); ?>">
								<span><?php esc_html_e( 'Delete this template', 'seoward' ); ?></span>
							</label>
						<?php endif; ?>
					</fieldset>
				<?php endforeach; ?>
			</div>
		</section>
		<div class="seoward-actions">
			<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="templates.save"><?php esc_html_e( 'Save templates', 'seoward' ); ?></button>
		</div>
	</form>
</div>
