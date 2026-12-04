<?php
/**
 * Removes the plugin's data. Define DFT_KEEP_DATA to keep bookings.
 *
 * @package DrinaFishingTours
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( defined( 'DFT_KEEP_DATA' ) && DFT_KEEP_DATA ) {
	return;
}

global $wpdb;
foreach ( array( 'dft_bookings', 'dft_closures' ) as $dft_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$dft_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

$dft_tours = get_posts(
	array(
		'post_type'      => 'dft_tour',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $dft_tours as $dft_tour ) {
	wp_delete_post( $dft_tour, true );
}

$dft_page = (int) get_option( 'dft_page_id' );
if ( $dft_page ) {
	wp_delete_post( $dft_page, true );
}

foreach ( array( 'dft_db_version', 'dft_page_id', 'dft_payment', 'dft_hold_minutes', 'dft_notify_email', 'dft_currency' ) as $dft_option ) {
	delete_option( $dft_option );
}

$dft_role = get_role( 'administrator' );
if ( $dft_role ) {
	$dft_role->remove_cap( 'manage_drina_tours' );
}
wp_clear_scheduled_hook( 'dft_expire_holds' );
