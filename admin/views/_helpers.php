<?php
/**
 * Shared admin view helpers (OmnisWP admin style, shared with Siteward and Eventward).
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

/**
 * Masthead: brand and in-app nav.
 *
 * @param string $active Active nav key.
 */
function seoward_masthead( $active ) {
	$nav = array(
		'templates' => array( __( 'Titles and meta', 'seoward' ), Seoward_Admin::url() ),
		'checks'    => array( __( 'Site checks', 'seoward' ), Seoward_Admin::url( Seoward_Admin::CHECKS_SLUG ) ),
		'bulk'      => array( __( 'Bulk editor', 'seoward' ), Seoward_Admin::url( Seoward_Admin::BULK_SLUG ) ),
		'alt'       => array( __( 'Image alt', 'seoward' ), Seoward_Admin::url( Seoward_Admin::ALT_SLUG ) ),
		'redirects' => array( __( 'Redirects', 'seoward' ), Seoward_Admin::url( Seoward_Admin::REDIRECTS_SLUG ) ),
		'schema'    => array( __( 'Schema', 'seoward' ), Seoward_Admin::url( Seoward_Admin::SCHEMA_SLUG ) ),
		'sitemaps'  => array( __( 'Sitemaps', 'seoward' ), Seoward_Admin::url( Seoward_Admin::SITEMAPS_SLUG ) ),
		'agents'    => array( __( 'AI agents', 'seoward' ), Seoward_Admin::url( Seoward_Admin::AGENTS_SLUG ) ),
		'llms'      => array( __( 'llms.txt', 'seoward' ), Seoward_Admin::url( Seoward_Admin::LLMS_SLUG ) ),
		'import'    => array( __( 'Import', 'seoward' ), Seoward_Admin::url( Seoward_Admin::IMPORT_SLUG ) ),
		'settings'  => array( __( 'Settings', 'seoward' ), Seoward_Admin::url( Seoward_Admin::SETTINGS_SLUG ) ),
	);
	?>
	<div class="seoward-masthead">
		<div class="seoward-brand">
			<span class="seoward-logo" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 20 20"/><path d="M7.5 10.5l2 2 3.5-3.5"/></svg>
			</span>
			<span class="seoward-brand-text">
				<span class="seoward-name"><?php esc_html_e( 'SEOWard', 'seoward' ); ?></span>
				<span class="seoward-tag"><?php esc_html_e( 'by OmnisWP', 'seoward' ); ?></span>
			</span>
		</div>
		<nav class="seoward-nav" aria-label="<?php esc_attr_e( 'SEOWard', 'seoward' ); ?>">
			<?php foreach ( $nav as $key => $item ) : ?>
				<a href="<?php echo esc_url( $item[1] ); ?>" class="<?php echo esc_attr( $key === $active ? 'is-active' : '' ); ?>"<?php echo $key === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item[0] ); ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php
	seoward_staging_notice();
}

/**
 * Staging banner on every Seoward screen while "Discourage search engines" is on, so nobody
 * mistakes the noindex it adds for a Seoward setting, or forgets it at launch.
 */
function seoward_staging_notice() {
	if ( '0' !== (string) get_option( 'blog_public' ) ) {
		return;
	}
	$reading = current_user_can( 'manage_options' ) ? admin_url( 'options-reading.php' ) : '';
	?>
	<div class="seoward-alert warning seoward-staging">
		<span class="seoward-alert-icon" aria-hidden="true">!</span>
		<span>
			<strong><?php esc_html_e( 'Search engines are blocked on this site: every page says noindex.', 'seoward' ); ?></strong>
			<?php esc_html_e( 'That comes from WordPress\'s "Discourage search engines from indexing this site" (Settings, Reading), not from SEOWard, and WordPress hides the sitemap while it is on. Everything else SEOWard prints is exactly what the live site will print. Untick it when the site launches.', 'seoward' ); ?>
			<?php if ( $reading ) : ?>
				<a href="<?php echo esc_url( $reading ); ?>"><?php esc_html_e( 'Reading settings', 'seoward' ); ?></a>
			<?php endif; ?>
		</span>
	</div>
	<?php
}

/**
 * Inline notice in the OmnisWP style.
 *
 * @param string $type    success|error|warning.
 * @param string $message Plain text.
 */
function seoward_notice( $type, $message ) {
	printf(
		'<div class="seoward-alert %1$s" role="%4$s"><span class="seoward-alert-icon" aria-hidden="true">%2$s</span><span>%3$s</span></div>',
		esc_attr( $type ),
		'success' === $type ? '&#10003;' : '!',
		esc_html( $message ),
		'error' === $type ? 'alert' : 'status'
	);
}

/** Standby warning, shown on every Seoward screen while another SEO plugin is in charge. */
function seoward_standby_notice() {
	$other = Seoward_Compat::other_seo_plugin();
	if ( '' === $other ) {
		return;
	}
	if ( Seoward_Compat::standby() ) {
		/* translators: %s: name of another SEO plugin, e.g. Yoast SEO. */
		seoward_notice( 'warning', sprintf( __( '%s is active, so SEOWard is not printing anything on your pages. You can prepare titles and descriptions now, then deactivate it (or turn on output under Settings) when you are ready to switch.', 'seoward' ), $other ) );
	} else {
		/* translators: %s: name of another SEO plugin, e.g. Yoast SEO. */
		seoward_notice( 'error', sprintf( __( '%s is active and SEOWard output is turned on, so pages may carry two sets of titles and descriptions. Deactivate one of them.', 'seoward' ), $other ) );
	}
}

/** The settings-saved message. */
function seoward_saved_notice() {
	if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
		seoward_notice( 'success', __( 'Settings saved.', 'seoward' ) );
	}
}

/**
 * Print HTML attributes, each escaped as it is printed.
 *
 * @param array $attrs name => value.
 */
function seoward_attrs( array $attrs ) {
	foreach ( $attrs as $name => $value ) {
		echo ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
	}
}
