<?php
/**
 * Plugin Name:       Drina Fishing Tours
 * Plugin URI:        https://github.com/zebicninoslav/drina-fishing-tours
 * Description:       Online booking for guided fishing trips: tour calendar with live seat availability, WooCommerce payments, confirmation emails and an admin booking calendar.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Ninoslav Zebic
 * Author URI:        https://github.com/zebicninoslav
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       drina-fishing-tours
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

define( 'DFT_VERSION', '1.0.0' );
define( 'DFT_DB_VERSION', '1' );
define( 'DFT_FILE', __FILE__ );
define( 'DFT_DIR', plugin_dir_path( __FILE__ ) );
define( 'DFT_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'install', 'tours', 'bookings', 'payments', 'emails', 'rest', 'frontend', 'admin' ) as $dft_part ) {
	require_once DFT_DIR . 'includes/class-dft-' . $dft_part . '.php';
}

register_activation_hook( __FILE__, array( 'DFT_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DFT_Install', 'deactivate' ) );

add_filter( 'cron_schedules', array( 'DFT_Install', 'schedule' ) );
add_action( 'plugins_loaded', array( 'DFT_Install', 'maybe_upgrade' ) );
add_action( 'init', array( 'DFT_Tours', 'register' ) );
add_action( 'init', array( 'DFT_Frontend', 'init' ) );
add_action( 'rest_api_init', array( 'DFT_Rest', 'register' ) );
add_action( DFT_Install::CRON, array( 'DFT_Bookings', 'expire' ) );

DFT_Payments::init();
DFT_Emails::init();

if ( is_admin() ) {
	DFT_Admin::init();
	DFT_Tours::admin_init();
}
