<?php
/**
 * Removes everything this plugin saved when it's deleted from the Plugins page.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'apss_settings', 'apss_last_heartbeat', 'apss_activated_at', 'apss_db_version', 'apss_last_queue_run', 'apss_auto', 'apss_tags' ) as $apss_opt ) {
	delete_option( $apss_opt );
}
wp_clear_scheduled_hook( 'apss_heartbeat' );
wp_clear_scheduled_hook( 'apss_process_queue' );
wp_clear_scheduled_hook( 'apss_prune_history' );

delete_metadata( 'user', 0, 'apss_dismissed_tips', '', true );

// The post queue and its history.
global $wpdb;
foreach ( array( '_apss_share', '_apss_text', '_apss_job' ) as $apss_key ) {
	delete_post_meta_by_key( $apss_key );
}
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'apss_queue' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing our own table on uninstall.
wp_clear_scheduled_hook( 'apss_temp_sweep' );

// Temporary pictures folder (normally already empty).
$apss_up  = wp_upload_dir();
$apss_dir = trailingslashit( $apss_up['basedir'] ) . 'apss-temp/';
if ( is_dir( $apss_dir ) ) {
	foreach ( (array) glob( $apss_dir . '*' ) as $apss_f ) {
		if ( is_file( $apss_f ) ) {
			wp_delete_file( $apss_f );
		}
	}
	@rmdir( $apss_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
