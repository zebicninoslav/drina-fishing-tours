<?php
/**
 * Demo content for the WordPress Playground live demo. Not loaded by the plugin.
 *
 * Three tours with photos and a few weeks of bookings, so the calendar and
 * the booking widget have something to show.
 *
 * @package DrinaFishingTours
 */

require_once '/wordpress/wp-load.php';

add_filter( 'pre_wp_mail', '__return_false' );
add_filter( 'wp_fatal_error_handler_enabled', '__return_false' );

update_option( 'blogname', 'Drina Fishing Trips' );
update_option( 'blogdescription', 'Guided fishing on the Drina river' );
update_option( 'timezone_string', 'Europe/Belgrade' );

DFT_Install::activate();
update_option( 'dft_notify_email', 'bookings@example.com' );

$dft_woo = defined( 'DFT_DEMO_WOO' ) && DFT_DEMO_WOO && function_exists( 'WC' );
if ( $dft_woo ) {
	update_option( 'dft_payment', 'woocommerce' );
	update_option( 'woocommerce_currency', 'EUR' );
	update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Pay now (demo)', 'description' => 'Demo payment: the order is marked paid straight away.', 'enable_for_virtual' => 'yes' ) );
	update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
	update_option( 'woocommerce_task_list_hidden', 'yes' );
	update_option( 'woocommerce_coming_soon', 'no' );
} else {
	update_option( 'dft_payment', 'on_site' );
	update_option( 'dft_currency', 'EUR' );
}

/**
 * Adds an image from the plugin folder to the media library.
 *
 * @param string $file File name in playground/images.
 * @param string $alt  Alt text.
 * @return int Attachment ID.
 */
function dft_demo_image( $file, $alt ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$upload = wp_upload_bits( $file, null, file_get_contents( dirname( __FILE__ ) . '/images/' . $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( ! empty( $upload['error'] ) ) {
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $alt,
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	return (int) $id;
}

/**
 * Creates a tour.
 *
 * @param string $title    Title.
 * @param string $summary  Short description.
 * @param string $image    Image file.
 * @param int    $order    Menu order.
 * @param array  $settings Trip settings.
 * @return int
 */
function dft_demo_tour( $title, $summary, $image, $order, array $settings ) {
	$id = wp_insert_post(
		array(
			'post_type'    => DFT_Tours::TYPE,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_excerpt' => $summary,
			'menu_order'   => $order,
		)
	);
	update_post_meta( $id, '_dft_settings', DFT_Tours::clean( $settings ) );
	$thumb = dft_demo_image( $image, $title );
	if ( $thumb ) {
		set_post_thumbnail( $id, $thumb );
	}
	return (int) $id;
}

$dft_half = dft_demo_tour(
	'Half-day on the Drina',
	'Four hours of spinning for chub and asp from the boat. Rods, lures and life jackets included.',
	'half-day.jpg',
	1,
	array(
		'price'        => 60,
		'duration'     => 4,
		'capacity'     => 4,
		'times'        => '06:00, 14:00',
		'days'         => array( 1, 2, 3, 4, 5, 6, 7 ),
		'cutoff_hours' => 12,
	)
);
$dft_night = dft_demo_tour(
	'Catfish night',
	'A night session for wels catfish with a local guide. Warm clothes recommended.',
	'catfish-night.jpg',
	2,
	array(
		'price'        => 90,
		'duration'     => 8,
		'capacity'     => 3,
		'times'        => '20:00',
		'days'         => array( 5, 6 ),
		'min_guests'   => 2,
		'cutoff_hours' => 24,
	)
);
$dft_full = dft_demo_tour(
	'Full day with lunch',
	'Fly fishing on the upper river with lunch cooked on the bank. Small groups only.',
	'full-day.jpg',
	3,
	array(
		'price'        => 140,
		'duration'     => 9,
		'capacity'     => 2,
		'times'        => '07:00',
		'days'         => array( 6, 7 ),
		'cutoff_hours' => 24,
	)
);

// A few weeks of bookings, starting from the next Saturday.
$dft_sat = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( 'next saturday' );
$dft_day = static fn( $n ) => $dft_sat->modify( "+$n days" )->format( 'Y-m-d' );

$dft_bookings = array(
	array( $dft_half, 0, '06:00', 3, 'Marko Ilić', 'marko@example.com', '+381 64 111 222', 'Two of us are beginners.' ),
	array( $dft_night, 0, '20:00', 2, 'Ana Petrović', 'ana@example.com', '+381 63 555 010', '', 'pending' ),
	array( $dft_full, 0, '07:00', 2, 'Thomas Weber', 'thomas@example.com', '+49 151 2345', 'Fly fishing, own gear.' ),
	array( $dft_half, 1, '14:00', 4, 'Jovan Marić', 'jovan@example.com', '+381 65 700 800', '' ),
	array( $dft_half, 1, '06:00', 1, 'Luka Savić', 'luka@example.com', '', '' ),
	array( $dft_half, 3, '06:00', 2, 'Milan & Petar', 'milan@example.com', '+381 64 909 090', 'Father and son.' ),
	array( $dft_night, 6, '20:00', 3, 'Stefan Jović', 'stefan@example.com', '+381 61 222 333', '' ),
	array( $dft_half, 7, '14:00', 2, 'Sara Novak', 'sara@example.com', '+386 41 555 666', '', 'pending' ),
	array( $dft_full, 8, '07:00', 1, 'Ivan Kovač', 'ivan@example.com', '', '' ),
	array( $dft_half, 14, '06:00', 4, 'Fishing club Loznica', 'club@example.com', '+381 15 000 111', 'Club outing.' ),
);
foreach ( $dft_bookings as $b ) {
	$row = DFT_Bookings::create(
		array(
			'tourId' => $b[0],
			'date'   => $dft_day( $b[1] ),
			'time'   => $b[2],
			'guests' => $b[3],
			'name'   => $b[4],
			'email'  => $b[5],
			'phone'  => $b[6],
			'note'   => $b[7],
		),
		true
	);
	if ( ! is_wp_error( $row ) && isset( $b[8] ) ) {
		// A request still waiting for the owner.
		$GLOBALS['wpdb']->update( DFT_Install::tables()['bookings'], array( 'status' => 'pending' ), array( 'id' => $row['id'] ) );
	}
}

// High water closes one day for everyone.
DFT_Bookings::close_day( $dft_day( 9 ), 0, 'High water after the rain' );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', (int) get_option( DFT_Frontend::PAGE_OPTION ) );
flush_rewrite_rules();
