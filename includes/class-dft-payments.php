<?php
/**
 * Payments through WooCommerce.
 *
 * A booking becomes a WooCommerce order with one fee line. The guest pays on
 * the standard "pay for order" page with any gateway the shop has. When the
 * order is paid the booking is confirmed; when it fails, is cancelled or
 * refunded, the seats are released. Without WooCommerce, bookings are
 * requests the owner confirms and the guest pays on the boat.
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payments.
 */
class DFT_Payments {

	const META = '_dft_booking_id';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'order_changed' ), 10, 4 );
		add_filter( 'woocommerce_get_return_url', array( __CLASS__, 'return_url' ), 10, 2 );
		add_action( 'dft_booking_status', array( __CLASS__, 'booking_changed' ), 10, 3 );
	}

	/**
	 * Whether WooCommerce is available.
	 *
	 * @return bool
	 */
	public static function has_woocommerce() {
		return function_exists( 'wc_create_order' );
	}

	/**
	 * How new online bookings are paid: woocommerce | on_site.
	 *
	 * @return string
	 */
	public static function method() {
		return self::has_woocommerce() && 'on_site' !== get_option( 'dft_payment', 'woocommerce' ) ? 'woocommerce' : 'on_site';
	}

	/**
	 * Minutes an unpaid booking holds its seats.
	 *
	 * @return int
	 */
	public static function hold_minutes() {
		return max( 5, min( 1440, (int) get_option( 'dft_hold_minutes', 30 ) ) );
	}

	/**
	 * Currency code.
	 *
	 * @return string
	 */
	public static function currency() {
		if ( function_exists( 'get_woocommerce_currency' ) ) {
			return get_woocommerce_currency();
		}
		$c = strtoupper( (string) get_option( 'dft_currency', 'EUR' ) );
		return preg_match( '/^[A-Z]{3}$/', $c ) ? $c : 'EUR';
	}

	/**
	 * Creates the order for a booking and returns where the guest pays.
	 *
	 * @param array $booking Booking row.
	 * @return string|WP_Error Payment URL.
	 */
	public static function start( array $booking ) {
		if ( ! self::has_woocommerce() ) {
			return new WP_Error( 'dft_no_wc', __( 'Online payment is not available.', 'drina-fishing-tours' ), array( 'status' => 500 ) );
		}
		try {
			$tour  = DFT_Tours::get( (int) $booking['tour_id'] );
			$order = wc_create_order( array( 'created_via' => 'drina-fishing-tours' ) );
			$fee   = new WC_Order_Item_Fee();
			$fee->set_name(
				sprintf(
					/* translators: 1: tour, 2: date, 3: time, 4: guests */
					__( '%1$s – %2$s at %3$s, %4$d guests', 'drina-fishing-tours' ),
					$tour ? $tour['title'] : __( 'Fishing trip', 'drina-fishing-tours' ),
					date_i18n( get_option( 'date_format' ), strtotime( $booking['tour_date'] ) ),
					$booking['start_time'],
					(int) $booking['guests']
				)
			);
			$fee->set_amount( $booking['total'] );
			$fee->set_total( $booking['total'] );
			$fee->set_tax_status( 'none' );
			$order->add_item( $fee );

			$parts = explode( ' ', $booking['name'], 2 );
			$order->set_billing_first_name( $parts[0] );
			$order->set_billing_last_name( $parts[1] ?? '' );
			$order->set_billing_email( $booking['email'] );
			$order->set_billing_phone( $booking['phone'] );
			$order->set_currency( $booking['currency'] );
			$order->update_meta_data( self::META, (int) $booking['id'] );
			$order->calculate_totals( false );
			$order->set_status( 'pending' );
			$order->save();
		} catch ( Exception $e ) {
			return new WP_Error( 'dft_order', __( 'We could not start the payment. Please try again.', 'drina-fishing-tours' ), array( 'status' => 500 ) );
		}
		DFT_Bookings::set_order( (int) $booking['id'], $order->get_id() );
		return $order->get_checkout_payment_url();
	}

	/**
	 * Booking ID stored on an order.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	private static function booking_id( $order ) {
		return $order ? (int) $order->get_meta( self::META ) : 0;
	}

	/**
	 * Order paid or failed: update the booking.
	 *
	 * @param int      $order_id Order.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function order_changed( $order_id, $from, $to, $order ) {
		$id = self::booking_id( $order );
		if ( ! $id ) {
			return;
		}
		if ( in_array( $to, array( 'processing', 'completed' ), true ) ) {
			$result = DFT_Bookings::set_status( $id, 'confirmed', 'paid' );
			if ( is_wp_error( $result ) ) {
				// Paid after the hold ran out and the seats are gone: flag it for a refund.
				$order->add_order_note( __( 'Paid after the seats were released and the departure is now full. Please refund or rebook this guest.', 'drina-fishing-tours' ) );
				$order->update_status( 'on-hold' );
			}
		} elseif ( in_array( $to, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
			DFT_Bookings::set_status( $id, 'cancelled', 'payment_failed' );
		}
	}

	/**
	 * Cancelled booking: cancel the unpaid order too.
	 *
	 * @param array  $booking New row.
	 * @param string $old     Old status.
	 * @param string $reason  Reason.
	 */
	public static function booking_changed( $booking, $old, $reason ) {
		if ( 'cancelled' !== $booking['status'] || ! $booking['order_id'] || 'payment_failed' === $reason || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( (int) $booking['order_id'] );
		if ( $order && $order->has_status( array( 'pending', 'on-hold' ) ) ) {
			$order->update_status( 'cancelled', __( 'Booking cancelled.', 'drina-fishing-tours' ) );
		}
	}

	/**
	 * After paying, guests come back to their booking page, not the shop's
	 * order-received page.
	 *
	 * @param string   $url   URL.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function return_url( $url, $order ) {
		$row = self::booking_id( $order ) ? DFT_Bookings::row( self::booking_id( $order ) ) : null;
		return $row ? DFT_Frontend::booking_url( $row ) : $url;
	}

	/**
	 * Edit link for an order in wp-admin (HPOS and classic storage).
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function order_admin_url( $order_id ) {
		if ( function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				return $order->get_edit_order_url();
			}
		}
		return '';
	}
}
