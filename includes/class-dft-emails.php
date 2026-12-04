<?php
/**
 * Emails to guests and to the owner.
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * Emails.
 */
class DFT_Emails {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'dft_booking_created', array( __CLASS__, 'created' ) );
		add_action( 'dft_booking_status', array( __CLASS__, 'status' ), 20, 3 );
	}

	/**
	 * Owner address.
	 *
	 * @return string
	 */
	public static function owner() {
		$email = (string) get_option( 'dft_notify_email', '' );
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * New booking. Requests (pay on site) are announced right away; online
	 * bookings only once they are paid.
	 *
	 * @param array $b Booking row.
	 */
	public static function created( $b ) {
		if ( 'pending' === $b['status'] && 'on_site' === $b['payment'] ) {
			self::to_guest(
				$b,
				__( 'We received your booking request', 'drina-fishing-tours' ),
				__( 'Thanks for your request! We will check the river and confirm your trip by email shortly. You pay on the day of the trip.', 'drina-fishing-tours' )
			);
			self::to_owner( $b, __( 'New booking request – please confirm', 'drina-fishing-tours' ) );
		} elseif ( 'confirmed' === $b['status'] && is_email( $b['email'] ) ) {
			self::to_guest( $b, __( 'Your fishing trip is booked', 'drina-fishing-tours' ), __( 'You are booked in. See you on the river!', 'drina-fishing-tours' ) );
		}
	}

	/**
	 * Status changes.
	 *
	 * @param array  $b      New row.
	 * @param string $old    Old status.
	 * @param string $reason paid | staff | expired | payment_failed.
	 */
	public static function status( $b, $old, $reason ) {
		if ( 'confirmed' === $b['status'] ) {
			$intro = 'paid' === $reason
				? __( 'Your payment was received and your trip is confirmed. See you on the river!', 'drina-fishing-tours' )
				: __( 'Good news: your trip is confirmed. See you on the river!', 'drina-fishing-tours' );
			self::to_guest( $b, __( 'Your fishing trip is confirmed', 'drina-fishing-tours' ), $intro );
			if ( 'paid' === $reason ) {
				self::to_owner( $b, __( 'New paid booking', 'drina-fishing-tours' ) );
			}
		} elseif ( 'cancelled' === $b['status'] && 'staff' === $reason && ( 'confirmed' === $old || 'on_site' === $b['payment'] ) ) {
			self::to_guest(
				$b,
				__( 'Your fishing trip was cancelled', 'drina-fishing-tours' ),
				__( 'Unfortunately we had to cancel this trip. If you paid online you will receive a refund. Reply to this email to pick another date.', 'drina-fishing-tours' )
			);
		}
	}

	/**
	 * Email to the guest.
	 *
	 * @param array  $b       Booking.
	 * @param string $subject Subject.
	 * @param string $intro   First paragraph.
	 */
	private static function to_guest( $b, $subject, $intro ) {
		if ( ! is_email( $b['email'] ) ) {
			return;
		}
		/* translators: %s: guest's first name */
		$hello = sprintf( __( 'Hi %s,', 'drina-fishing-tours' ), strtok( $b['name'], ' ' ) );
		self::send(
			$b['email'],
			$subject,
			'<p>' . esc_html( $hello ) . '</p><p>' . esc_html( $intro ) . '</p>' . self::details( $b ),
			DFT_Frontend::booking_url( $b ),
			__( 'View your booking', 'drina-fishing-tours' )
		);
	}

	/**
	 * Email to the owner.
	 *
	 * @param array  $b       Booking.
	 * @param string $subject Subject.
	 */
	private static function to_owner( $b, $subject ) {
		$contact = '<p><strong>' . esc_html( $b['name'] ) . '</strong><br>' . esc_html( $b['email'] ) . ( $b['phone'] ? '<br>' . esc_html( $b['phone'] ) : '' ) . '</p>';
		if ( ! empty( $b['note'] ) ) {
			$contact .= '<p><em>' . nl2br( esc_html( $b['note'] ) ) . '</em></p>';
		}
		self::send( self::owner(), $subject . ' – ' . $b['ref'], $contact . self::details( $b ), DFT_Admin::url( 'day/' . $b['tour_date'] ), __( 'Open the calendar', 'drina-fishing-tours' ) );
	}

	/**
	 * Trip details table.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	public static function details( $b ) {
		$tour = DFT_Tours::get( (int) $b['tour_id'] );
		$rows = array(
			__( 'Booking', 'drina-fishing-tours' ) => $b['ref'],
			__( 'Trip', 'drina-fishing-tours' )    => $tour ? $tour['title'] : '',
			__( 'Date', 'drina-fishing-tours' )    => date_i18n( get_option( 'date_format' ), strtotime( $b['tour_date'] ) ),
			__( 'Start', 'drina-fishing-tours' )   => $b['start_time'],
			__( 'Guests', 'drina-fishing-tours' )  => (string) (int) $b['guests'],
			__( 'Total', 'drina-fishing-tours' )   => number_format_i18n( (float) $b['total'], 2 ) . ' ' . $b['currency'],
		);
		$html = '<table style="border-collapse:collapse;margin:16px 0">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><td style="padding:4px 16px 4px 0;color:#5b616b">' . esc_html( $label ) . '</td><td style="padding:4px 0"><strong>' . esc_html( $value ) . '</strong></td></tr>';
		}
		return $html . '</table>';
	}

	/**
	 * Sends a simple branded HTML email.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    Escaped HTML.
	 * @param string $link    Button URL.
	 * @param string $label   Button text.
	 */
	private static function send( $to, $subject, $body, $link, $label ) {
		if ( ! apply_filters( 'dft_send_emails', true ) ) {
			return;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$html = '<div style="max-width:560px;margin:0 auto;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:15px;line-height:1.55;color:#14211c">'
			. '<p style="font-size:13px;color:#4c6b5f;text-transform:uppercase;letter-spacing:.06em"><strong>' . esc_html( $site ) . '</strong></p>'
			. $body
			. '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:10px 18px;border-radius:8px;background:#1f6f54;color:#fff;text-decoration:none;font-weight:600">' . esc_html( $label ) . '</a></p>'
			. '</div>';
		wp_mail( $to, '[' . $site . '] ' . $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
