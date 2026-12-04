<?php
/**
 * The booking page: [drina_tours] shortcode and the guest's booking link.
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend.
 */
class DFT_Frontend {

	const PAGE_OPTION = 'dft_page_id';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'drina_tours', array( __CLASS__, 'shortcode' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_state' ), 10, 2 );
	}

	/**
	 * Creates the booking page once.
	 */
	public static function create_page() {
		$id = (int) get_option( self::PAGE_OPTION );
		if ( $id && get_post( $id ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Book a Fishing Trip', 'drina-fishing-tours' ),
				'post_name'    => 'book',
				'post_content' => '<!-- wp:shortcode -->[drina_tours]<!-- /wp:shortcode -->',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( self::PAGE_OPTION, (int) $id );
		}
	}

	/**
	 * Booking page URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		$id = (int) get_option( self::PAGE_OPTION );
		return $id ? (string) get_permalink( $id ) : home_url( '/' );
	}

	/**
	 * The guest's private link to their booking.
	 *
	 * @param array $booking Row with ref and token.
	 * @return string
	 */
	public static function booking_url( array $booking ) {
		return add_query_arg(
			array(
				'booking' => rawurlencode( $booking['ref'] ),
				'key'     => rawurlencode( $booking['token'] ),
			),
			self::page_url()
		);
	}

	/**
	 * Loads the app.
	 *
	 * @param string $entry  booking | admin.
	 * @param array  $config Data for the app.
	 * @return string
	 */
	public static function mount( $entry, array $config ) {
		$asset = include DFT_DIR . 'build/' . $entry . '.asset.php';
		wp_enqueue_script( 'dft-' . $entry, DFT_URL . 'build/' . $entry . '.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'dft-' . $entry, DFT_URL . 'build/' . $entry . '.css', array(), $asset['version'] );
		wp_set_script_translations( 'dft-' . $entry, 'drina-fishing-tours' );
		return '<div id="dft-' . esc_attr( $entry ) . '" class="dft-root" data-config="' . esc_attr( wp_json_encode( $config ) ) . '"></div>';
	}

	/**
	 * [drina_tours tour="12"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'tour' => 0 ), $atts, 'drina_tours' );
		return self::mount(
			'booking',
			array(
				'tour'     => (int) $atts['tour'],
				'currency' => DFT_Payments::currency(),
				'locale'   => str_replace( '_', '-', get_locale() ),
				'payment'  => DFT_Payments::method(),
				'hold'     => DFT_Payments::hold_minutes(),
				'today'    => DFT_Bookings::today(),
				'site'     => get_bloginfo( 'name' ),
			)
		);
	}

	/**
	 * Marks the booking page in the pages list.
	 *
	 * @param array   $states States.
	 * @param WP_Post $post   Page.
	 * @return array
	 */
	public static function post_state( $states, $post ) {
		if ( (int) get_option( self::PAGE_OPTION ) === (int) $post->ID ) {
			$states['dft'] = __( 'Tour booking page', 'drina-fishing-tours' );
		}
		return $states;
	}
}
