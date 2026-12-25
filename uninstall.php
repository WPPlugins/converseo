<?php
/**
 * Uninstall Converseo plugin.
 *
 * @package Converseo
 */

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Clear all cached suggestions (transients).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->options WHERE option_name LIKE %s",
		'_transient_converseo_%'
	)
);

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->options WHERE option_name LIKE %s",
		'_transient_timeout_converseo_%'
	)
);
// phpcs:enable

// Delete plugin options.
delete_option( 'converseo_api_key' );
delete_option( 'converseo_client_secret' );
delete_option( 'converseo_linked' );
delete_option( 'converseo_reported_version' );
delete_option( 'converseo_audit_log' );
delete_option( 'converseo_site_config_last_good' );
wp_clear_scheduled_hook( 'converseo_site_link_refresh' );
delete_transient( 'hd_tracking_form_titles' );
delete_transient( 'hd_crane_tracking_form_titles' );
