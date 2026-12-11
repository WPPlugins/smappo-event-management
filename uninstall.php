<?php
/**
 * Removing the plugin removes everything it saved: the code, the settings, the events and their pages.
 *
 * @package SmappoEventManagement
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'smappo_event_management_settings' );
delete_option( 'smappo_event_management_connection' );
delete_option( 'smappo_event_management_last_events' );
delete_option( 'smappo_event_management_rules' );
delete_option( 'smappo_event_management_flush' );
delete_transient( 'smappo_event_management_events' );
wp_clear_scheduled_hook( 'smappo_event_management_refresh' );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_smappo\\_event\\_management\\_notice\\_%' OR option_name LIKE '\\_transient\\_timeout\\_smappo\\_event\\_management\\_notice\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

$smappo_event_management_pages = get_posts(
	array(
		'post_type'      => 'smappo_event',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $smappo_event_management_pages as $smappo_event_management_page ) {
	wp_delete_post( $smappo_event_management_page, true );
}
