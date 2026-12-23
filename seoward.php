<?php
/**
 * Plugin Name:       SEOWard
 * Plugin URI:        https://seoward.omniswp.com
 * Description:       Lean SEO with no Pro version: titles, schema, sitemaps, redirects, a page inspector and safe AI agent access.
 * Version:           1.0.5
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            OmnisWP
 * Author URI:        https://omniswp.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seoward
 * Domain Path:       /languages
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

define( 'SEOWARD_VERSION', '1.0.5' );
define( 'SEOWARD_FILE', __FILE__ );
define( 'SEOWARD_DIR', plugin_dir_path( __FILE__ ) );
define( 'SEOWARD_URL', plugin_dir_url( __FILE__ ) );
// Version tag for scripts and styles: the plugin version plus when this copy was installed, so
// browsers fetch new files after any install of the plugin (an update, or a re-upload of the same version).
define( 'SEOWARD_ASSET_VERSION', SEOWARD_VERSION . '.' . (int) filemtime( __FILE__ ) );
define( 'SEOWARD_BASENAME', plugin_basename( __FILE__ ) );

require_once SEOWARD_DIR . 'includes/class-seoward-settings.php';
require_once SEOWARD_DIR . 'includes/class-seoward-tokens.php';
require_once SEOWARD_DIR . 'includes/class-seoward-meta.php';
require_once SEOWARD_DIR . 'includes/class-seoward-compat.php';
require_once SEOWARD_DIR . 'includes/class-seoward-resolver.php';
require_once SEOWARD_DIR . 'includes/class-seoward-items.php';
require_once SEOWARD_DIR . 'includes/class-seoward-schema.php';
require_once SEOWARD_DIR . 'includes/class-seoward-schema-types.php';
require_once SEOWARD_DIR . 'includes/class-seoward-schema-templates.php';
require_once SEOWARD_DIR . 'includes/class-seoward-social.php';
require_once SEOWARD_DIR . 'includes/class-seoward-images.php';
require_once SEOWARD_DIR . 'includes/class-seoward-checks.php';
require_once SEOWARD_DIR . 'includes/class-seoward-crawl.php';
require_once SEOWARD_DIR . 'includes/class-seoward-redirect-rules.php';
require_once SEOWARD_DIR . 'includes/class-seoward-redirects.php';
require_once SEOWARD_DIR . 'includes/class-seoward-sitemaps.php';
require_once SEOWARD_DIR . 'includes/class-seoward-llms.php';
require_once SEOWARD_DIR . 'includes/class-seoward-alt-rules.php';
require_once SEOWARD_DIR . 'includes/class-seoward-alt.php';
require_once SEOWARD_DIR . 'includes/class-seoward-head.php';
require_once SEOWARD_DIR . 'includes/class-seoward-rest.php';
require_once SEOWARD_DIR . 'includes/inspect/class-seoward-inspect-rules.php';
require_once SEOWARD_DIR . 'includes/class-seoward-inspect.php';
require_once SEOWARD_DIR . 'includes/class-seoward-agents.php';
require_once SEOWARD_DIR . 'includes/class-seoward-abilities.php';
require_once SEOWARD_DIR . 'includes/import/class-seoward-import-vars.php';
require_once SEOWARD_DIR . 'includes/import/class-seoward-import-map.php';
require_once SEOWARD_DIR . 'includes/import/class-seoward-import-rm-schema.php';
require_once SEOWARD_DIR . 'includes/class-seoward-import.php';
require_once SEOWARD_DIR . 'includes/class-seoward-blueprint.php';
require_once SEOWARD_DIR . 'includes/class-seoward-site-checks.php';
require_once SEOWARD_DIR . 'includes/class-seoward-breadcrumbs.php';
require_once SEOWARD_DIR . 'includes/class-seoward-history.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SEOWARD_DIR . 'includes/class-seoward-cli.php';
}


if ( is_admin() ) {
	require_once SEOWARD_DIR . 'admin/class-seoward-admin.php';
	require_once SEOWARD_DIR . 'admin/class-seoward-editor.php';
	require_once SEOWARD_DIR . 'admin/class-seoward-columns.php';
	require_once SEOWARD_DIR . 'admin/class-seoward-launch-check.php';
}

/**
 * Bootstrap. Wires every component's hooks once.
 */
final class Seoward {

	/** @var Seoward|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		Seoward_Meta::hooks();
		Seoward_Head::hooks();
		Seoward_Items::hooks();
		Seoward_Compat::hooks();
		Seoward_Sitemaps::hooks();
		Seoward_Llms::hooks();
		Seoward_Alt::hooks();
		Seoward_Images::hooks();
		Seoward_Crawl::hooks();
		Seoward_Redirects::hooks();
		Seoward_REST::hooks();
		Seoward_Abilities::hooks();
		Seoward_Agents::hooks();
		Seoward_Import::hooks();
		Seoward_Breadcrumbs::hooks();
		Seoward_Blueprint::hooks();
		Seoward_History::hooks();

		if ( is_admin() ) {
			Seoward_Admin::instance()->hooks();
			Seoward_Editor::hooks();
			Seoward_Columns::hooks();
			Seoward_Launch_Check::hooks();
		}
	}
}

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'seoward_prune_404' ); // Rules and the log stay; only the daily clean-up stops.
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		Seoward_Settings::ensure_defaults();
		Seoward_Redirects::install();
	}
);

Seoward::instance();
