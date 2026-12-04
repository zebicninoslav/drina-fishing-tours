<?php
/**
 * wp-admin: the booking calendar app.
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class DFT_Admin {

	const SLUG = 'drina-tours';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DFT_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Admin URL, optionally at an app route.
	 *
	 * @param string $route Route, e.g. day/2027-05-01.
	 * @return string
	 */
	public static function url( $route = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return $route ? $url . '#/' . $route : $url;
	}

	/**
	 * Menu: Bookings (the app), Tours (post type), Settings (inside the app).
	 */
	public static function menu() {
		add_menu_page( __( 'Drina Tours', 'drina-fishing-tours' ), __( 'Drina Tours', 'drina-fishing-tours' ), DFT_Install::CAP, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-calendar-alt', 4 );
		add_submenu_page( self::SLUG, __( 'Bookings', 'drina-fishing-tours' ), __( 'Bookings', 'drina-fishing-tours' ), DFT_Install::CAP, self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * The app.
	 */
	public static function render() {
		echo '<div class="wrap dft-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Drina Tours', 'drina-fishing-tours' ) . '</h1>';
		echo DFT_Frontend::mount( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'admin',
			array(
				'currency'   => DFT_Payments::currency(),
				'locale'     => str_replace( '_', '-', get_user_locale() ),
				'newTourUrl' => admin_url( 'post-new.php?post_type=' . DFT_Tours::TYPE ),
				'toursUrl'   => admin_url( 'edit.php?post_type=' . DFT_Tours::TYPE ),
			)
		);
		echo '</div>';
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Bookings', 'drina-fishing-tours' ) . '</a>' );
		return $links;
	}
}
