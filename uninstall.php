<?php
/**
 * Uninstall. Titles and descriptions are the site owner's work, so they are
 * only removed when they opted in under Settings > Your data. On a network
 * each site's own choice counts.
 *
 * @package Seoward
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove SEOWard's data from the current site, if its owner asked for that.
 *
 * @return bool Whether anything was removed.
 */
function seoward_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'seoward_settings', array() );
	if ( empty( $settings['delete_on_uninstall'] ) ) {
		return false;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup of this plugin's own data.
	// Share cards and PNG copies sit next to the images they were made from.
	$copies = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ( %s, %s )", '_seoward_png', '_seoward_card' ) );
	foreach ( $copies as $copy ) {
		$file = get_attached_file( (int) $copy->post_id );
		if ( $file && wp_basename( $copy->meta_value ) === $copy->meta_value ) {
			wp_delete_file( trailingslashit( dirname( $file ) ) . $copy->meta_value );
		}
	}
	$like = $wpdb->esc_like( '_seoward_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $like ) );
	// The redirects table (SEOWard's only table).
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}seoward_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table, dropped on uninstall.
	// phpcs:enable

	foreach ( array( 'seoward_settings', 'seoward_indexnow_last', 'seoward_schema_scan', 'seoward_schema_templates', 'seoward_settings_log', 'seoward_redirects_db', 'seoward_redirects_index', 'seoward_agents', 'seoward_agent_log', 'seoward_inspect_scan' ) as $option ) {
		delete_option( $option );
	}
	wp_clear_scheduled_hook( 'seoward_prune_404' );
	delete_transient( 'seoward_items_index' );
	delete_transient( 'seoward_llms' );
	return true;
}

$seoward_removed = true;
if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $seoward_site ) {
		switch_to_blog( (int) $seoward_site );
		// Every site must have asked before data the whole network shares goes too.
		$seoward_removed = seoward_uninstall_site() && $seoward_removed;
		restore_current_blog();
	}
} else {
	$seoward_removed = seoward_uninstall_site();
}

if ( $seoward_removed ) {
	// Shared by the whole network (or the only site asked): user profile fields and notice dismissals.
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup of this plugin's own data.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_seoward_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", 'seoward_launch_dismissed' ) );
	// phpcs:enable
	delete_site_option( 'seoward_network_blueprint' );
	wp_cache_flush();
}
