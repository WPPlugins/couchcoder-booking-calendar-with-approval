<?php
/**
 * Removes Meetable's data when the plugin is deleted from the Plugins screen.
 *
 * @package Meetable
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Bookings table.
$meetable_table = $wpdb->prefix . 'meetable_bookings';
$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $meetable_table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from $wpdb->prefix.

// Events and their meta.
$meetable_events = get_posts( array( 'post_type' => 'meetable_event', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
foreach ( $meetable_events as $meetable_id ) {
	wp_delete_post( $meetable_id, true );
}

// Options, the slot lock row and the rate-limit transients (and their timeouts).
foreach ( array( 'meetable_db', 'meetable_credit', 'meetable_notify_email', 'meetable_from_name', 'meetable_from_email', 'meetable_slots_lock' ) as $meetable_option ) {
	delete_option( $meetable_option );
}
$meetable_like = $wpdb->esc_like( '_transient_meetable_rl_' ) . '%';
$meetable_like_timeout = $wpdb->esc_like( '_transient_timeout_meetable_rl_' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $meetable_like, $meetable_like_timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

wp_clear_scheduled_hook( 'meetable_expire' );

// The tester role (its users keep their accounts, with no role).
remove_role( 'meetable_tester' );
