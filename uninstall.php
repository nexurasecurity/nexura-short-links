<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package Nexura_Short_Links
 */
// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
$nexura_short_links_settings = get_option( 'nexura_settings', array() );
// Only remove data if the user has explicitly checked the "Remove Data on Uninstall" option
if ( isset( $nexura_short_links_settings['remove_data_uninstall'] ) && 1 == $nexura_short_links_settings['remove_data_uninstall'] ) {
	global $wpdb;
	// Drop custom tables
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nexura_links" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nexura_clicks" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nexura_groups" );
	// Delete plugin options
	delete_option( 'nexura_settings' );
	delete_option( 'nexura_db_version' );
	delete_option( 'nexura_digest_last_sent' );
	// Delete the post meta that points to auto-created links
	delete_post_meta_by_key( '_nexura_short_link_id' );
	// Delete cached geolocation lookups
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_nexura_geo_' ) . '%', $wpdb->esc_like( '_transient_timeout_nexura_geo_' ) . '%' ) );
	// Clear scheduled cron jobs
	wp_clear_scheduled_hook( 'nexura_email_digest_cron' );
}
