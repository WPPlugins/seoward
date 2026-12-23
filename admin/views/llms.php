<?php
/**
 * llms.txt screen.
 *
 * @package Seoward
 * @var array $args { llms: Seoward_Llms::settings() }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$llms    = $args['llms'];
$parts   = Seoward_Llms::parts();
$standby = Seoward_Compat::standby();
$url     = Seoward_Llms::url();

if ( $standby ) {
	$state = array( 'warn', __( 'Another SEO plugin is in charge', 'seoward' ), __( 'While it is active, SEOWard does not serve llms.txt.', 'seoward' ) );
} elseif ( ! $llms['enabled'] ) {
	$state = array( 'warn', __( 'Off', 'seoward' ), __( 'This site has no llms.txt.', 'seoward' ) );
} else {
	$state = array( 'up', __( 'Live', 'seoward' ), '' );
}

$field_parts = array();
foreach ( $parts as $key => $part ) {
	$field_parts[ $key ] = array(
		'label'    => $part['label'],
		'included' => $part['included'],
		'noindex'  => $part['noindex'],
	);
}
?>
<div class="wrap seoward-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'llms.txt', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'llms' ); ?>
	<?php seoward_saved_notice(); ?>
	<?php seoward_standby_notice(); ?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'llms.txt', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'A plain summary of the site and its main pages for AI assistants, at /llms.txt. Google has said its search does not use it and most AI crawlers do not read it yet, so treat it as a cheap extra, not a ranking factor.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	Seoward_Admin::agent_notes(
		'llms',
		array(
			__( 'Settings for the llms.txt file, a Markdown summary of the site for AI assistants served at /llms.txt. It is off by default.', 'seoward' ),
			__( 'The file starts with the site title and the website description (from Schema, else the tagline), then the "Additional information" text, then one list per ticked post type or taxonomy, each line a page\'s title, address and search description.', 'seoward' ),
			__( 'Pages set to noindex and kinds of pages whose template is noindex under Titles and meta are always left out; their boxes cannot be ticked.', 'seoward' ),
			__( '"Most items per list" caps each list; posts are listed newest first, pages in menu order, terms with the most posts first.', 'seoward' ),
			__( 'Additional information is plain Markdown, written by the site owner. Only add facts the site owner gave or the site already shows.', 'seoward' ),
			__( 'Nothing is saved until the "Save changes" button at the bottom is pressed. The screen then reloads with a "Settings saved." message.', 'seoward' ),
		),
		array(
			'screen' => 'llms',
			'save'   => __( 'Save changes', 'seoward' ),
			'live'   => Seoward_Llms::live(),
			'url'    => $url,
			'fields' => array(
				'enabled' => array(
					'name'  => 'seoward[llms][enabled]',
					'value' => (int) $llms['enabled'],
				),
				'include' => array(
					'name'  => 'seoward[llms][include][]',
					'value' => $field_parts,
				),
				'limit'   => array(
					'name'  => 'seoward[llms][limit]',
					'min'   => Seoward_Llms::LIMIT_MIN,
					'max'   => Seoward_Llms::LIMIT_MAX,
					'value' => (int) $llms['limit'],
				),
				'extra'   => array(
					'name'  => 'seoward[llms][extra]',
					'value' => $llms['extra'],
				),
			),
		)
	);
	?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-settings">
		<input type="hidden" name="action" value="seoward_save_settings">
		<input type="hidden" name="seoward_screen" value="<?php echo esc_attr( Seoward_Admin::LLMS_SLUG ); ?>">
		<?php wp_nonce_field( 'seoward_save_settings' ); ?>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Your llms.txt', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Built from your titles and descriptions and kept up to date as pages change. Nothing is written to disk.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<p class="seoward-status-line">
					<span class="seoward-pill <?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
					<?php if ( Seoward_Llms::live() ) : ?>
						<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'seoward' ); ?></span></a>
					<?php else : ?>
						<?php echo esc_html( $state[2] ); ?>
					<?php endif; ?>
				</p>
				<?php if ( Seoward_Llms::physical() ) : ?>
					<?php seoward_notice( 'warning', __( 'This site has a real llms.txt file in its root folder. Web servers send that file instead, so this one does not appear until it is removed.', 'seoward' ) ); ?>
				<?php endif; ?>
				<input type="hidden" name="seoward[llms][enabled]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="llms.enabled" name="seoward[llms][enabled]" value="1" <?php checked( (int) $llms['enabled'], 1 ); ?>>
					<span><?php esc_html_e( 'Publish an llms.txt file', 'seoward' ); ?></span>
				</label>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'What goes in', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Tick the post types and taxonomies to list. Pages set to noindex are always left out.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset class="seoward-group">
				<legend class="screen-reader-text"><?php esc_html_e( 'Kinds of pages in llms.txt', 'seoward' ); ?></legend>
				<?php foreach ( $parts as $key => $part ) : ?>
					<input type="hidden" name="seoward[llms][parts][]" value="<?php echo esc_attr( $key ); ?>">
					<label class="seoward-check">
						<?php if ( $part['noindex'] ) : ?>
							<?php // Hidden from search: cannot be listed. Keep whatever was chosen for when it becomes indexable again. ?>
							<?php if ( in_array( $key, $llms['include'], true ) ) : ?>
								<input type="hidden" name="seoward[llms][include][]" value="<?php echo esc_attr( $key ); ?>">
							<?php endif; ?>
							<input type="checkbox" data-seoward-field="<?php echo esc_attr( 'llms.include.' . $key ); ?>" disabled>
						<?php else : ?>
							<input type="checkbox" data-seoward-field="<?php echo esc_attr( 'llms.include.' . $key ); ?>" name="seoward[llms][include][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $part['included'] ); ?>>
						<?php endif; ?>
						<span>
							<?php echo esc_html( $part['label'] ); ?>
							<?php if ( $part['noindex'] ) : ?>
								<span class="seoward-hint"><?php esc_html_e( 'Kept out: set to noindex.', 'seoward' ); ?></span>
							<?php endif; ?>
						</span>
					</label>
					<?php if ( $part['noindex'] ) : ?>
						<p class="seoward-hint seoward-check-link"><a href="<?php echo esc_url( Seoward_Admin::url() ); ?>"><?php esc_html_e( 'Change it under Titles and meta', 'seoward' ); ?></a></p>
					<?php endif; ?>
				<?php endforeach; ?>
				</fieldset>
				<div class="seoward-field">
					<label for="seoward-llms-limit"><?php esc_html_e( 'Most items per list', 'seoward' ); ?></label>
					<input type="number" id="seoward-llms-limit" data-seoward-field="llms.limit" name="seoward[llms][limit]" min="<?php echo esc_attr( Seoward_Llms::LIMIT_MIN ); ?>" max="<?php echo esc_attr( Seoward_Llms::LIMIT_MAX ); ?>" value="<?php echo esc_attr( (int) $llms['limit'] ); ?>">
					<p class="seoward-hint"><?php esc_html_e( 'Posts are listed newest first, pages in menu order, categories and tags with the most posts first.', 'seoward' ); ?></p>
				</div>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Additional information', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Anything an assistant should know that the page lists do not say: what the business does, who it serves, where, key facts. Printed after the site description.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<div class="seoward-field">
					<label for="seoward-llms-extra"><?php esc_html_e( 'Text (Markdown)', 'seoward' ); ?></label>
					<textarea id="seoward-llms-extra" data-seoward-field="llms.extra" name="seoward[llms][extra]" rows="10" class="seoward-input-wide seoward-mono" placeholder="<?php echo esc_attr__( "We are a family-run bike shop in Nelson, open since 1998.\n\n## Contact\n\n- [Contact us](https://example.com/contact/)", 'seoward' ); ?>"><?php echo esc_textarea( $llms['extra'] ); ?></textarea>
					<p class="seoward-hint"><?php esc_html_e( 'Plain text or Markdown: ## for headings, - for list items, [text](address) for links. HTML tags are removed.', 'seoward' ); ?></p>
				</div>
			</div>
		</section>

		<div class="seoward-actions">
			<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
		</div>
	</form>
</div>
