<?php
/**
 * Launch check: warn when "Discourage search engines from indexing this
 * site" is still on for a site that looks live.
 *
 * The one notice Seoward shows outside its own screens (WordPress.org
 * guideline 11): administrators only, on the Dashboard and Plugins screens,
 * dismissible per user. A dismissal is remembered for the current domain,
 * so it comes back when a staging site moves to its real domain, which is
 * exactly when the box tends to be left ticked.
 *
 * @package Seoward
 */

defined( 'ABSPATH' ) || exit;

final class Seoward_Launch_Check {

	const USER_META = 'seoward_launch_dismissed';

	/** Host patterns that look like development or staging copies. */
	const STAGING_HOSTS = '/(^localhost$|\.local$|\.test$|\.invalid$|\.example$|\.localhost$|(^|[.\-])(staging|stage|dev|test)[.\-]|\.gmbdev\.cloud$|\.wpengine\.com$|\.kinsta\.cloud$|\.instawp\.xyz$|\.ddev\.site$|\.lndo\.site$)/i';

	public static function hooks() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_seoward_launch_dismiss', array( __CLASS__, 'dismiss' ) );
	}

	/** Should the warning show for this site right now? */
	public static function applies() {
		if ( '0' !== (string) get_option( 'blog_public' ) ) {
			return false;
		}
		return ! self::staging_host();
	}

	/** Whether this site looks like a development or staging copy. */
	public static function staging_host() {
		$host    = self::host();
		$staging = (bool) preg_match( self::STAGING_HOSTS, $host ) || ( function_exists( 'wp_get_environment_type' ) && 'production' !== wp_get_environment_type() );
		/**
		 * Filter whether this host is a development or staging copy (no warning).
		 *
		 * @param bool   $staging True for staging.
		 * @param string $host    Site host.
		 */
		return (bool) apply_filters( 'seoward_is_staging_host', $staging, $host );
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::applies() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'toplevel_page_seoward', 'seoward_page_seoward-settings' ), true ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::USER_META, true ) === self::host() ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=seoward_launch_dismiss' ), 'seoward_launch_dismiss' );
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'Search engines are being asked not to index this site.', 'seoward' ); ?></strong>
				<?php
				printf(
					/* translators: %s: site address. */
					esc_html__( '%s looks like a live site, but "Discourage search engines from indexing this site" is ticked, so it will not appear in Google.', 'seoward' ),
					'<code>' . esc_html( self::host() ) . '</code>'
				);
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Open Reading settings', 'seoward' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'This is not a live site', 'seoward' ); ?></a>
			</p>
		</div>
		<?php
	}

	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'seoward' ), 403 );
		}
		check_admin_referer( 'seoward_launch_dismiss' );
		update_user_meta( get_current_user_id(), self::USER_META, self::host() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	private static function host() {
		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}
}
