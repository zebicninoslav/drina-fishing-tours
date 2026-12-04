<?php
/**
 * REST API: drina-tours/v1.
 *
 * Public: tours, availability, creating a booking, viewing your own booking
 * with its secret link. Staff (manage_drina_tours): calendar, status
 * changes, phone bookings, closed days, settings.
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST.
 */
class DFT_Rest {

	const NS = 'drina-tours/v1';

	/**
	 * Routes.
	 */
	public static function register() {
		$public = '__return_true';
		$staff  = array( __CLASS__, 'can_manage' );
		$id     = array( 'id' => array( 'validate_callback' => static fn( $v ) => is_numeric( $v ) ) );

		register_rest_route( self::NS, '/tours', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'tours' ), 'permission_callback' => $public ) );
		register_rest_route( self::NS, '/availability', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'availability' ), 'permission_callback' => $public ) );
		register_rest_route( self::NS, '/bookings', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'book' ), 'permission_callback' => $public ) );
		register_rest_route( self::NS, '/bookings/view', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'view' ), 'permission_callback' => $public ) );
		register_rest_route( self::NS, '/bookings/pay', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'pay' ), 'permission_callback' => $public ) );

		register_rest_route(
			self::NS,
			'/admin/calendar',
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'calendar' ), 'permission_callback' => $staff )
		);
		register_rest_route(
			self::NS,
			'/admin/bookings',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'list_bookings' ), 'permission_callback' => $staff ),
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'add_booking' ), 'permission_callback' => $staff ),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/bookings/(?P<id>\d+)',
			array( 'methods' => 'PUT', 'callback' => array( __CLASS__, 'update_booking' ), 'permission_callback' => $staff, 'args' => $id )
		);
		register_rest_route(
			self::NS,
			'/admin/closures',
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'close_day' ), 'permission_callback' => $staff )
		);
		register_rest_route(
			self::NS,
			'/admin/closures/(?P<id>\d+)',
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'open_day' ), 'permission_callback' => $staff, 'args' => $id )
		);
		register_rest_route(
			self::NS,
			'/admin/settings',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'settings' ), 'permission_callback' => $staff ),
				array( 'methods' => 'PUT', 'callback' => array( __CLASS__, 'save_settings' ), 'permission_callback' => $staff ),
			)
		);
	}

	/**
	 * Staff only.
	 *
	 * @return true|WP_Error
	 */
	public static function can_manage() {
		if ( current_user_can( DFT_Install::CAP ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'You are not allowed to manage bookings.', 'drina-fishing-tours' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}

	/**
	 * Valid Y-m or the current month.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function month( $value ) {
		$value = is_string( $value ) ? $value : '';
		return preg_match( '/^(20\d\d)-(0[1-9]|1[0-2])$/', $value ) ? $value : substr( DFT_Bookings::today(), 0, 7 );
	}

	/**
	 * GET /tours.
	 *
	 * @return WP_REST_Response
	 */
	public static function tours() {
		return rest_ensure_response( DFT_Tours::all() );
	}

	/**
	 * GET /availability?tour=&month=Y-m.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function availability( $r ) {
		$tour = DFT_Tours::get( (int) $r['tour'] );
		if ( ! $tour ) {
			return new WP_Error( 'dft_tour', __( 'Tour not found.', 'drina-fishing-tours' ), array( 'status' => 404 ) );
		}
		$month    = self::month( $r['month'] );
		$response = rest_ensure_response(
			array(
				'month' => $month,
				'days'  => DFT_Bookings::month( $tour, $month ),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /bookings: a guest books a trip.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function book( $r ) {
		// Bots fill every field; people never see this one.
		if ( '' !== (string) $r['website'] ) {
			return new WP_Error( 'dft_spam', __( 'Your booking could not be sent.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		$limit = self::rate_limit();
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}
		$row = DFT_Bookings::create( $r->get_params() );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$out = array(
			'booking' => DFT_Bookings::format( $row, false ),
			'token'   => $row['token'],
			'payUrl'  => null,
		);
		if ( 'woocommerce' === $row['payment'] ) {
			$url = DFT_Payments::start( $row );
			if ( is_wp_error( $url ) ) {
				DFT_Bookings::set_status( (int) $row['id'], 'cancelled', 'payment_failed' );
				return $url;
			}
			$out['payUrl'] = $url;
		}
		return new WP_REST_Response( $out, 201 );
	}

	/**
	 * At most 10 booking attempts per visitor per 10 minutes.
	 *
	 * @return true|WP_Error
	 */
	private static function rate_limit() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'dft_rl_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= (int) apply_filters( 'dft_booking_rate_limit', 10 ) ) {
			return new WP_Error( 'dft_slow_down', __( 'Too many attempts. Please wait a few minutes and try again.', 'drina-fishing-tours' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Booking from the guest's secret link.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return array|WP_Error
	 */
	private static function guest_booking( $r ) {
		$row = DFT_Bookings::by_token( (string) $r['ref'], (string) $r['key'] );
		return $row ? $row : new WP_Error( 'dft_not_found', __( 'We could not find this booking. Please use the link from your email.', 'drina-fishing-tours' ), array( 'status' => 404 ) );
	}

	/**
	 * GET /bookings/view?ref=&key=.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function view( $r ) {
		$row = self::guest_booking( $r );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$out           = DFT_Bookings::format( $row, false );
		$out['canPay'] = 'pending' === $out['status'] && 'woocommerce' === $row['payment'] && $row['order_id'] > 0;
		return rest_ensure_response( $out );
	}

	/**
	 * POST /bookings/pay: back to the payment page for an unpaid booking.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function pay( $r ) {
		$row = self::guest_booking( $r );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( 'pending' !== $row['status'] || DFT_Bookings::is_expired( $row ) || ! $row['order_id'] || ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error( 'dft_not_payable', __( 'This booking can no longer be paid online.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		$order = wc_get_order( (int) $row['order_id'] );
		return $order ? rest_ensure_response( array( 'payUrl' => $order->get_checkout_payment_url() ) ) : new WP_Error( 'dft_not_payable', __( 'This booking can no longer be paid online.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
	}

	/**
	 * GET /admin/calendar?month=: bookings, closures and numbers for a month.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function calendar( $r ) {
		$month = self::month( $r['month'] );
		$first = $month . '-01';
		$last  = gmdate( 'Y-m-t', strtotime( $first . ' 12:00:00 UTC' ) );
		return rest_ensure_response(
			array(
				'month'    => $month,
				'today'    => DFT_Bookings::today(),
				'tours'    => DFT_Tours::all(),
				'bookings' => DFT_Bookings::between( $first, $last ),
				'closures' => DFT_Bookings::closures( $first, $last ),
				'summary'  => DFT_Bookings::summary( $month ),
			)
		);
	}

	/**
	 * GET /admin/bookings?from=&to=&status=.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function list_bookings( $r ) {
		$from = DFT_Bookings::date( (string) $r['from'] ) ?? DFT_Bookings::today();
		$to   = DFT_Bookings::date( (string) $r['to'] ) ?? gmdate( 'Y-m-d', strtotime( $from . ' +60 days' ) );
		return rest_ensure_response( DFT_Bookings::between( $from, $to, (string) $r['status'] ) );
	}

	/**
	 * POST /admin/bookings: a booking taken by phone.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_booking( $r ) {
		$row = DFT_Bookings::create( $r->get_params(), true );
		return is_wp_error( $row ) ? $row : new WP_REST_Response( DFT_Bookings::format( $row ), 201 );
	}

	/**
	 * PUT /admin/bookings/{id}: confirm or cancel.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_booking( $r ) {
		$row = DFT_Bookings::set_status( (int) $r['id'], (string) $r['status'], 'staff' );
		return is_wp_error( $row ) ? $row : rest_ensure_response( DFT_Bookings::format( $row ) );
	}

	/**
	 * POST /admin/closures.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function close_day( $r ) {
		$id = DFT_Bookings::close_day( (string) $r['date'], (int) $r['tourId'], (string) $r['note'] );
		return is_wp_error( $id ) ? $id : new WP_REST_Response( array( 'id' => $id ), 201 );
	}

	/**
	 * DELETE /admin/closures/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function open_day( $r ) {
		return DFT_Bookings::open_day( (int) $r['id'] )
			? rest_ensure_response( array( 'deleted' => true ) )
			: new WP_Error( 'dft_not_found', __( 'Not found.', 'drina-fishing-tours' ), array( 'status' => 404 ) );
	}

	/**
	 * GET /admin/settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function settings() {
		return rest_ensure_response(
			array(
				'payment'        => get_option( 'dft_payment', 'woocommerce' ),
				'holdMinutes'    => DFT_Payments::hold_minutes(),
				'notifyEmail'    => DFT_Emails::owner(),
				'currency'       => DFT_Payments::currency(),
				'hasWooCommerce' => DFT_Payments::has_woocommerce(),
				'bookingPage'    => DFT_Frontend::page_url(),
				'toursUrl'       => admin_url( 'edit.php?post_type=' . DFT_Tours::TYPE ),
			)
		);
	}

	/**
	 * PUT /admin/settings.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( $r ) {
		if ( isset( $r['payment'] ) ) {
			update_option( 'dft_payment', 'on_site' === $r['payment'] ? 'on_site' : 'woocommerce' );
		}
		if ( isset( $r['holdMinutes'] ) ) {
			update_option( 'dft_hold_minutes', max( 5, min( 1440, (int) $r['holdMinutes'] ) ) );
		}
		if ( isset( $r['notifyEmail'] ) ) {
			$email = sanitize_email( (string) $r['notifyEmail'] );
			if ( '' !== $email && ! is_email( $email ) ) {
				return new WP_Error( 'dft_email', __( 'Please enter a valid email address.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
			}
			update_option( 'dft_notify_email', $email );
		}
		if ( isset( $r['currency'] ) && preg_match( '/^[A-Za-z]{3}$/', (string) $r['currency'] ) ) {
			update_option( 'dft_currency', strtoupper( (string) $r['currency'] ) );
		}
		return self::settings();
	}
}
