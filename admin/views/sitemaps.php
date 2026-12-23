<?php
/**
 * Sitemaps screen.
 *
 * @package Seoward
 * @var array $args { sitemaps: Seoward_Sitemaps::settings() }.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- view-scoped variables.

$sitemaps = $args['sitemaps'];
$parts    = Seoward_Sitemaps::parts();
$live     = Seoward_Sitemaps::live();
$public   = '0' !== (string) get_option( 'blog_public' );
$standby  = Seoward_Compat::standby();
$index    = Seoward_Sitemaps::index_url();
$plain    = ! get_option( 'permalink_structure' );

if ( $standby ) {
	$state = array( 'warn', __( 'Another SEO plugin is in charge', 'seoward' ), __( 'While it is active, its sitemap settings apply, not these.', 'seoward' ) );
} elseif ( ! $sitemaps['enabled'] ) {
	$state = array( 'warn', __( 'Off', 'seoward' ), __( 'This site has no XML sitemap. Search engines still find pages through links.', 'seoward' ) );
} elseif ( ! $public ) {
	$state = array( 'warn', __( 'Hidden until launch', 'seoward' ), __( 'WordPress turns sitemaps off while search engines are discouraged (Settings, Reading). It appears at the address below once that is unticked.', 'seoward' ) );
} else {
	$state = array( 'up', __( 'Live', 'seoward' ), '' );
}

/**
 * Address of one part's first sitemap page, or '' while there is none.
 *
 * @param string $key pt_{type}, tax_{taxonomy} or author.
 * @return string
 */
$part_link = function ( $key ) use ( $live, $sitemaps, $plain ) {
	if ( ! $live ) {
		return '';
	}
	if ( 'author' === $key ) {
		$provider = 'users';
		$subtype  = '';
	} else {
		$provider = 0 === strpos( $key, 'pt_' ) ? 'posts' : 'taxonomies';
		$subtype  = substr( $key, strpos( $key, '_' ) + 1 );
	}
	$object = wp_sitemaps_get_server()->registry->get_provider( $provider );
	if ( ! $object || $object->get_max_num_pages( $subtype ) < 1 ) {
		return ''; // Nothing published: WordPress answers this part with a 404.
	}
	$url = 'index' === $sitemaps['style'] && ! $plain ? Seoward_Sitemaps::part_url( $provider, $subtype ) : '';
	return '' !== $url ? $url : (string) get_sitemap_url( $provider, $subtype );
};
?>
<div class="wrap seoward-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Sitemaps', 'seoward' ); ?></h1>
	<?php seoward_masthead( 'sitemaps' ); ?>
	<?php seoward_saved_notice(); ?>
	<?php seoward_standby_notice(); ?>

	<div class="seoward-page-head">
		<div>
			<h2><?php esc_html_e( 'Sitemaps', 'seoward' ); ?></h2>
			<p class="seoward-page-sub"><?php esc_html_e( 'The list of pages search engines are invited to crawl. Built on WordPress\'s own sitemap, without the pages you keep out of search.', 'seoward' ); ?></p>
		</div>
	</div>

	<?php
	$field_parts = array();
	foreach ( $parts as $key => $part ) {
		$field_parts[ $key ] = array(
			'label'    => $part['label'],
			'included' => $part['included'],
			'noindex'  => $part['noindex'],
			'url'      => $part['included'] ? $part_link( $key ) : '',
		);
	}
	Seoward_Admin::agent_notes(
		'sitemaps',
		array(
			__( 'Settings for the XML sitemap. It is WordPress\'s own sitemap with SEOWard\'s changes: pages set to noindex, and kinds of pages whose template is noindex under Titles and meta, are always left out.', 'seoward' ),
			__( 'The address choice: "sitemap_index.xml" serves the sitemap at /sitemap_index.xml with parts named like post-sitemap.xml, the names Yoast SEO, Rank Math, All in One SEO and SEOPress use, so a sitemap already submitted in Google Search Console keeps working. "wp-sitemap.xml" keeps WordPress\'s names and redirects the others to them. Either way both addresses keep working.', 'seoward' ),
			__( 'The "What goes in" checkboxes leave a whole post type (custom post types included), taxonomy or the author archives out of the sitemap without hiding them from search. Author archives are unticked by default. Boxes that cannot be ticked belong to kinds of pages set to noindex under Titles and meta.', 'seoward' ),
			__( 'Page builder templates (such as Bricks templates) are layouts used inside other pages. They are unticked by default; only tick them when the site owner asked.', 'seoward' ),
			__( 'Turning the sitemap off removes it for every search engine. Only do it when the site owner asked.', 'seoward' ),
			__( 'While "Discourage search engines" is ticked (staging), WordPress hides every sitemap address; that is expected.', 'seoward' ),
			__( 'Nothing is saved until the "Save changes" button at the bottom is pressed. The screen then reloads with a "Settings saved." message.', 'seoward' ),
		),
		array(
			'screen'    => 'sitemaps',
			'save'      => __( 'Save changes', 'seoward' ),
			'live'      => $live,
			'index_url' => $index,
			'fields'    => array(
				'enabled'  => array(
					'name'  => 'seoward[sitemaps][enabled]',
					'value' => (int) $sitemaps['enabled'],
				),
				'style'    => array(
					'name'    => 'seoward[sitemaps][style]',
					'options' => Seoward_Sitemaps::STYLES,
					'value'   => $sitemaps['style'],
				),
				'include'  => array(
					'name'  => 'seoward[sitemaps][include][]',
					'value' => $field_parts,
				),
				'max_urls' => array(
					'name'  => 'seoward[sitemaps][max_urls]',
					'min'   => Seoward_Sitemaps::MAX_URLS_MIN,
					'max'   => Seoward_Sitemaps::MAX_URLS_MAX,
					'value' => (int) $sitemaps['max_urls'],
				),
			),
		)
	);
	?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seoward-settings">
		<input type="hidden" name="action" value="seoward_save_settings">
		<input type="hidden" name="seoward_screen" value="<?php echo esc_attr( Seoward_Admin::SITEMAPS_SLUG ); ?>">
		<?php wp_nonce_field( 'seoward_save_settings' ); ?>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Your sitemap', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Submit this address once in Google Search Console and Bing Webmaster Tools. WordPress also lists it in robots.txt, where other search engines find it.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<p class="seoward-status-line">
					<span class="seoward-pill <?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
					<?php if ( $live ) : ?>
						<a href="<?php echo esc_url( $index ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $index ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'seoward' ); ?></span></a>
					<?php else : ?>
						<?php echo esc_html( $state[2] ); ?>
					<?php endif; ?>
				</p>
				<?php if ( ! $live && $public && $sitemaps['enabled'] && ! $standby ) : ?>
					<p class="seoward-hint"><?php esc_html_e( 'Another plugin or the theme has switched WordPress\'s sitemap off.', 'seoward' ); ?></p>
				<?php elseif ( ! $live && $sitemaps['enabled'] && ! $standby ) : ?>
					<p class="seoward-hint"><?php echo esc_html( $index ); ?></p>
				<?php endif; ?>
				<input type="hidden" name="seoward[sitemaps][enabled]" value="0">
				<label class="seoward-check">
					<input type="checkbox" data-seoward-field="sitemaps.enabled" name="seoward[sitemaps][enabled]" value="1" <?php checked( (int) $sitemaps['enabled'], 1 ); ?>>
					<span><?php esc_html_e( 'Publish an XML sitemap', 'seoward' ); ?></span>
				</label>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Address', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Moving from Yoast SEO, Rank Math, All in One SEO or SEOPress? Keep their address so the sitemap you already submitted carries on working.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset class="seoward-group">
				<legend class="screen-reader-text"><?php esc_html_e( 'Sitemap address', 'seoward' ); ?></legend>
				<label class="seoward-check">
					<input type="radio" data-seoward-field="sitemaps.style" name="seoward[sitemaps][style]" value="index" <?php checked( $sitemaps['style'], 'index' ); ?>>
					<span>
						<strong>/sitemap_index.xml</strong>
						<?php esc_html_e( 'with parts such as post-sitemap.xml and category-sitemap.xml, the names Yoast SEO and Rank Math use. /sitemap.xml and /sitemaps.xml redirect here.', 'seoward' ); ?>
					</span>
				</label>
				<label class="seoward-check">
					<input type="radio" data-seoward-field="sitemaps.style" name="seoward[sitemaps][style]" value="core" <?php checked( $sitemaps['style'], 'core' ); ?>>
					<span>
						<strong>/wp-sitemap.xml</strong>
						<?php esc_html_e( 'WordPress\'s own names. The other plugins\' addresses redirect to the matching WordPress sitemap.', 'seoward' ); ?>
					</span>
				</label>
				</fieldset>
				<p class="seoward-hint"><?php esc_html_e( 'Either way /wp-sitemap.xml keeps working, and both list the same pages.', 'seoward' ); ?></p>
				<?php if ( $plain ) : ?>
					<?php seoward_notice( 'warning', __( 'This site uses plain permalinks, so only WordPress\'s own sitemap address works. Choose another permalink structure under Settings, Permalinks to use /sitemap_index.xml.', 'seoward' ) ); ?>
				<?php endif; ?>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'What goes in', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Untick a kind of page to leave it out of the sitemap while it can still appear in search. Single pages set to noindex are always left out.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<fieldset class="seoward-group">
				<legend class="screen-reader-text"><?php esc_html_e( 'Kinds of pages in the sitemap', 'seoward' ); ?></legend>
				<?php foreach ( $parts as $key => $part ) : ?>
					<input type="hidden" name="seoward[sitemaps][parts][]" value="<?php echo esc_attr( $key ); ?>">
					<?php $link = $part['included'] ? $part_link( $key ) : ''; ?>
					<label class="seoward-check">
						<?php if ( $part['noindex'] ) : ?>
							<?php // Hidden from search: cannot be listed. Keep whatever was chosen for when it becomes indexable again. ?>
							<?php if ( ! in_array( $key, $sitemaps['exclude'], true ) ) : ?>
								<input type="hidden" name="seoward[sitemaps][include][]" value="<?php echo esc_attr( $key ); ?>">
							<?php endif; ?>
							<input type="checkbox" data-seoward-field="<?php echo esc_attr( 'sitemaps.include.' . $key ); ?>" disabled>
						<?php else : ?>
							<input type="checkbox" data-seoward-field="<?php echo esc_attr( 'sitemaps.include.' . $key ); ?>" name="seoward[sitemaps][include][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $part['included'] ); ?>>
						<?php endif; ?>
						<span>
							<?php echo esc_html( $part['label'] ); ?>
							<?php if ( $part['noindex'] ) : ?>
								<span class="seoward-hint"><?php esc_html_e( 'Kept out: set to noindex.', 'seoward' ); ?></span>
							<?php elseif ( $part['builder'] && ! $part['included'] ) : ?>
								<span class="seoward-hint"><?php esc_html_e( 'Off by default: these are layouts used inside other pages, not pages of their own.', 'seoward' ); ?></span>
							<?php elseif ( $part['included'] && $live && '' === $link ) : ?>
								<span class="seoward-hint"><?php esc_html_e( 'Nothing to list yet.', 'seoward' ); ?></span>
							<?php endif; ?>
						</span>
					</label>
					<?php // Links stay outside the label, so they are not part of the checkbox's name. ?>
					<?php if ( $part['noindex'] ) : ?>
						<p class="seoward-hint seoward-check-link"><a href="<?php echo esc_url( Seoward_Admin::url() ); ?>"><?php esc_html_e( 'Change it under Titles and meta', 'seoward' ); ?></a></p>
					<?php elseif ( '' !== $link ) : ?>
						<p class="seoward-hint seoward-check-link"><a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_basename( (string) wp_parse_url( $link, PHP_URL_PATH ) ) ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'seoward' ); ?></span></a></p>
					<?php endif; ?>
				<?php endforeach; ?>
				</fieldset>
			</div>
		</section>

		<section class="seoward-card seoward-section">
			<header>
				<h3><?php esc_html_e( 'Pages per sitemap', 'seoward' ); ?></h3>
				<p><?php esc_html_e( 'Longer lists are split into post-sitemap2.xml, post-sitemap3.xml and so on. Lower it if a large sitemap is slow to load.', 'seoward' ); ?></p>
			</header>
			<div class="seoward-fields">
				<div class="seoward-field">
					<label for="seoward-sitemap-max"><?php esc_html_e( 'Addresses per sitemap', 'seoward' ); ?></label>
					<input type="number" id="seoward-sitemap-max" data-seoward-field="sitemaps.max_urls" name="seoward[sitemaps][max_urls]" min="<?php echo esc_attr( Seoward_Sitemaps::MAX_URLS_MIN ); ?>" max="<?php echo esc_attr( Seoward_Sitemaps::MAX_URLS_MAX ); ?>" step="100" value="<?php echo esc_attr( (int) $sitemaps['max_urls'] ); ?>">
					<p class="seoward-hint">
						<?php
						/* translators: 1: smallest number, 2: largest number. */
						echo esc_html( sprintf( __( 'Between %1$s and %2$s (WordPress\'s default).', 'seoward' ), number_format_i18n( Seoward_Sitemaps::MAX_URLS_MIN ), number_format_i18n( Seoward_Sitemaps::MAX_URLS_MAX ) ) );
						?>
					</p>
				</div>
			</div>
		</section>

		<div class="seoward-actions">
			<button type="submit" class="seoward-btn seoward-btn-primary" data-seoward-field="save"><?php esc_html_e( 'Save changes', 'seoward' ); ?></button>
		</div>
	</form>
</div>
