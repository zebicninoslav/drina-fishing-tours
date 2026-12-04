<?php
/**
 * Bookings, seat availability and closed days.
 *
 * A seat is taken by a confirmed booking, or by a pending one that is still
 * inside its payment window (expires_at in the future, or no window at all
 * for pay-on-site requests that wait for the owner).
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bookings.
 */
class DFT_Bookings {

	const STATUSES = array( 'pending', 'confirmed', 'cancelled' );

	/**
	 * Current UTC time for the database.
	 *
	 * @param int $offset Seconds from now.
	 * @return string
	 */
	public static function now( $offset = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + $offset );
	}

	/**
	 * Site time zone.
	 *
	 * @return DateTimeZone
	 */
	public static function tz() {
		return wp_timezone();
	}

	/**
	 * Today in the site's time zone.
	 *
	 * @return string Y-m-d.
	 */
	public static function today() {
		return ( new DateTimeImmutable( 'now', self::tz() ) )->format( 'Y-m-d' );
	}

	/**
	 * Valid Y-m-d or null.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	public static function date( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		$d     = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return $d && $d->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * Whether a departure can still be booked (cut-off not passed).
	 *
	 * @param array  $tour Tour.
	 * @param string $date Y-m-d.
	 * @param string $time H:i.
	 * @return bool
	 */
	public static function before_cutoff( array $tour, $date, $time ) {
		$start = new DateTimeImmutable( $date . ' ' . $time, self::tz() );
		return $start->getTimestamp() - $tour['cutoffHours'] * HOUR_IN_SECONDS > time();
	}

	/**
	 * Closed dates in a range: [ 'Y-m-d' => note ] for one tour (closures for
	 * all tours included).
	 *
	 * @param int    $tour_id Tour.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return array
	 */
	public static function closed_dates( $tour_id, $from, $to ) {
		global $wpdb;
		$t    = DFT_Install::tables();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT closed_on, note FROM {$t['closures']} WHERE (tour_id = 0 OR tour_id = %d) AND closed_on BETWEEN %s AND %s", $tour_id, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ $r['closed_on'] ] = $r['note'];
		}
		return $out;
	}

	/**
	 * Seats taken per departure: [ 'Y-m-d' => [ 'H:i' => guests ] ].
	 *
	 * @param int    $tour_id Tour.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return array
	 */
	public static function taken( $tour_id, $from, $to ) {
		global $wpdb;
		$t    = DFT_Install::tables();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tour_date, start_time, SUM(guests) AS seats FROM {$t['bookings']}
				WHERE tour_id = %d AND tour_date BETWEEN %s AND %s
				AND ( status = 'confirmed' OR ( status = 'pending' AND ( expires_at IS NULL OR expires_at > %s ) ) )
				GROUP BY tour_date, start_time", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$tour_id,
				$from,
				$to,
				self::now()
			),
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $r ) {
			$out[ $r['tour_date'] ][ $r['start_time'] ] = (int) $r['seats'];
		}
		return $out;
	}

	/**
	 * Availability for a month, for the booking calendar.
	 *
	 * Each day: status open | full | closed | unavailable, and its departures
	 * with seats left.
	 *
	 * @param array  $tour  Tour.
	 * @param string $month Y-m.
	 * @return array
	 */
	public static function month( array $tour, $month ) {
		$first  = $month . '-01';
		$last   = gmdate( 'Y-m-t', strtotime( $first . ' 12:00:00 UTC' ) );
		$taken  = self::taken( $tour['id'], $first, $last );
		$closed = self::closed_dates( $tour['id'], $first, $last );
		$today  = self::today();
		$days   = array();

		for ( $ts = strtotime( $first . ' 12:00:00 UTC' ); gmdate( 'Y-m-d', $ts ) <= $last; $ts += DAY_IN_SECONDS ) {
			$date = gmdate( 'Y-m-d', $ts );
			$day  = array(
				'date'   => $date,
				'status' => 'unavailable',
				'slots'  => array(),
			);
			if ( isset( $closed[ $date ] ) ) {
				$day['status'] = 'closed';
				$day['note']   = $closed[ $date ];
			} elseif ( $date >= $today && DFT_Tours::runs_on( $tour, $date ) ) {
				$left = 0;
				foreach ( $tour['times'] as $time ) {
					if ( ! self::before_cutoff( $tour, $date, $time ) ) {
						continue;
					}
					$free           = max( 0, $tour['capacity'] - ( $taken[ $date ][ $time ] ?? 0 ) );
					$day['slots'][] = array(
						'time' => $time,
						'left' => $free,
					);
					$left          += $free;
				}
				if ( $day['slots'] ) {
					$day['status'] = $left >= $tour['minGuests'] ? 'open' : 'full';
				}
			}
			$days[] = $day;
		}
		return $days;
	}

	/**
	 * Seats left at one departure, or a WP_Error explaining why it can't be booked.
	 *
	 * @param array  $tour   Tour.
	 * @param string $date   Y-m-d.
	 * @param string $time   H:i.
	 * @param bool   $manual Booked by staff (ignores cut-off and the calendar rules).
	 * @return int|WP_Error
	 */
	public static function seats_left( array $tour, $date, $time, $manual = false ) {
		if ( ! in_array( $time, $tour['times'], true ) ) {
			return new WP_Error( 'dft_time', __( 'This tour has no departure at that time.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		if ( ! $manual ) {
			if ( $date < self::today() || ! DFT_Tours::runs_on( $tour, $date ) || ! self::before_cutoff( $tour, $date, $time ) ) {
				return new WP_Error( 'dft_date', __( 'This departure can no longer be booked online.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
			}
			if ( self::closed_dates( $tour['id'], $date, $date ) ) {
				return new WP_Error( 'dft_closed', __( 'We are not going out on the river that day.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
			}
		}
		$taken = self::taken( $tour['id'], $date, $date );
		return max( 0, $tour['capacity'] - ( $taken[ $date ][ $time ] ?? 0 ) );
	}

	/**
	 * Creates a booking.
	 *
	 * Seats are checked, the row is written, then seats are counted again:
	 * if two guests took the last seats in the same instant, the later row is
	 * removed and that guest gets a clear "just taken" answer.
	 *
	 * @param array $in     tourId, date, time, guests, name, email, phone, note.
	 * @param bool  $manual Added by staff in the admin (confirmed straight away).
	 * @return array|WP_Error Booking row.
	 */
	public static function create( array $in, $manual = false ) {
		global $wpdb;
		$tour = DFT_Tours::get( (int) ( $in['tourId'] ?? 0 ) );
		if ( ! $tour ) {
			return new WP_Error( 'dft_tour', __( 'Please choose a tour.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		$date   = self::date( $in['date'] ?? '' );
		$time   = is_string( $in['time'] ?? null ) ? $in['time'] : '';
		$guests = (int) ( $in['guests'] ?? 0 );
		$name   = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		$email  = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$phone  = preg_replace( '/[^0-9+()\-\s]/', '', (string) ( $in['phone'] ?? '' ) );

		if ( ! $date ) {
			return new WP_Error( 'dft_date', __( 'Please choose a date.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		if ( $guests < ( $manual ? 1 : $tour['minGuests'] ) ) {
			/* translators: %d: minimum number of guests */
			return new WP_Error( 'dft_guests', sprintf( __( 'This tour needs at least %d guests.', 'drina-fishing-tours' ), $tour['minGuests'] ), array( 'status' => 400 ) );
		}
		if ( '' === $name ) {
			return new WP_Error( 'dft_name', __( 'Please enter your name.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		if ( ! is_email( $email ) && ! ( $manual && '' === $email ) ) {
			return new WP_Error( 'dft_email', __( 'Please enter a valid email address.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}

		$left = self::seats_left( $tour, $date, $time, $manual );
		if ( is_wp_error( $left ) ) {
			return $left;
		}
		if ( $guests > $left ) {
			return self::no_seats( $left );
		}

		$pay = $manual ? 'on_site' : DFT_Payments::method();
		$t   = DFT_Install::tables();
		$wpdb->insert(
			$t['bookings'],
			array(
				'ref'        => self::new_ref(),
				'token'      => wp_generate_password( 32, false ),
				'tour_id'    => $tour['id'],
				'tour_date'  => $date,
				'start_time' => $time,
				'guests'     => $guests,
				'total'      => round( $tour['price'] * $guests, 2 ),
				'currency'   => DFT_Payments::currency(),
				'status'     => $manual ? 'confirmed' : 'pending',
				'payment'    => $pay,
				'name'       => $name,
				'email'      => $email,
				'phone'      => trim( $phone ),
				'note'       => sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ),
				'expires_at' => 'woocommerce' === $pay ? self::now( DFT_Payments::hold_minutes() * MINUTE_IN_SECONDS ) : null,
				'created_at' => self::now(),
				'updated_at' => self::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new WP_Error( 'dft_db', __( 'The booking could not be saved. Please try again.', 'drina-fishing-tours' ), array( 'status' => 500 ) );
		}

		// Re-count with this booking included; the earliest bookings keep their seats.
		$active = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, guests FROM {$t['bookings']} WHERE tour_id = %d AND tour_date = %s AND start_time = %s AND id <= %d
				AND ( status = 'confirmed' OR ( status = 'pending' AND ( expires_at IS NULL OR expires_at > %s ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$tour['id'],
				$date,
				$time,
				$id,
				self::now()
			),
			ARRAY_A
		);
		$seats = array_sum( array_map( 'intval', wp_list_pluck( $active, 'guests' ) ) );
		if ( $seats > $tour['capacity'] ) {
			$wpdb->delete( $t['bookings'], array( 'id' => $id ) );
			return self::no_seats( max( 0, $tour['capacity'] - ( $seats - $guests ) ) );
		}

		$row = self::row( $id );
		do_action( 'dft_booking_created', $row );
		return $row;
	}

	/**
	 * "Not enough seats" error.
	 *
	 * @param int $left Seats left.
	 * @return WP_Error
	 */
	private static function no_seats( $left ) {
		$msg = $left > 0
			/* translators: %d: seats left */
			? sprintf( _n( 'Only %d seat is left on this departure.', 'Only %d seats are left on this departure.', $left, 'drina-fishing-tours' ), $left )
			: __( 'Sorry, this departure was just fully booked. Please pick another time.', 'drina-fishing-tours' );
		return new WP_Error(
			'dft_full',
			$msg,
			array(
				'status' => 409,
				'left'   => $left,
			)
		);
	}

	/**
	 * Unique booking reference, easy to read over the phone.
	 *
	 * @return string
	 */
	private static function new_ref() {
		global $wpdb;
		$t = DFT_Install::tables();
		do {
			$ref = 'DR-' . strtoupper( substr( str_shuffle( 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789' ), 0, 6 ) );
		} while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['bookings']} WHERE ref = %s", $ref ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $ref;
	}

	/**
	 * Raw row.
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	public static function row( $id ) {
		global $wpdb;
		$t = DFT_Install::tables();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['bookings']} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Row by reference and secret token (the guest's link).
	 *
	 * @param string $ref   Reference.
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function by_token( $ref, $token ) {
		global $wpdb;
		$t   = DFT_Install::tables();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['bookings']} WHERE ref = %s", (string) $ref ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row && is_string( $token ) && '' !== $token && hash_equals( $row['token'], $token ) ? $row : null;
	}

	/**
	 * Changes status and tells the rest of the plugin.
	 *
	 * @param int    $id     Booking.
	 * @param string $status New status.
	 * @param string $reason paid | staff | expired | payment_failed.
	 * @return array|WP_Error
	 */
	public static function set_status( $id, $status, $reason = 'staff' ) {
		global $wpdb;
		$row = self::row( $id );
		if ( ! $row ) {
			return new WP_Error( 'dft_not_found', __( 'Booking not found.', 'drina-fishing-tours' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'dft_status', __( 'Unknown status.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		if ( $row['status'] === $status ) {
			return $row;
		}
		if ( 'confirmed' === $status && 'cancelled' === $row['status'] ) {
			// Re-opening a cancelled booking must not overbook the boat.
			$tour = DFT_Tours::get( (int) $row['tour_id'] );
			$left = $tour ? self::seats_left( $tour, $row['tour_date'], $row['start_time'], true ) : 0;
			if ( is_wp_error( $left ) || $left < (int) $row['guests'] ) {
				return self::no_seats( is_wp_error( $left ) ? 0 : $left );
			}
		}
		$t = DFT_Install::tables();
		$wpdb->update(
			$t['bookings'],
			array(
				'status'     => $status,
				'expires_at' => null,
				'updated_at' => self::now(),
			),
			array( 'id' => $id )
		);
		$new = self::row( $id );
		do_action( 'dft_booking_status', $new, $row['status'], $reason );
		return $new;
	}

	/**
	 * Links a WooCommerce order.
	 *
	 * @param int $id       Booking.
	 * @param int $order_id Order.
	 */
	public static function set_order( $id, $order_id ) {
		global $wpdb;
		$wpdb->update( DFT_Install::tables()['bookings'], array( 'order_id' => (int) $order_id ), array( 'id' => (int) $id ) );
	}

	/**
	 * Cancels pending bookings whose payment window has passed (cron).
	 *
	 * @return int Number released.
	 */
	public static function expire() {
		global $wpdb;
		$t   = DFT_Install::tables();
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['bookings']} WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at <= %s", self::now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $id ) {
			self::set_status( (int) $id, 'cancelled', 'expired' );
		}
		return count( $ids );
	}

	/**
	 * Bookings for the admin calendar.
	 *
	 * @param string $from   Y-m-d.
	 * @param string $to     Y-m-d.
	 * @param string $status Optional status.
	 * @return array
	 */
	public static function between( $from, $to, $status = '' ) {
		global $wpdb;
		$t     = DFT_Install::tables();
		$sql   = "SELECT * FROM {$t['bookings']} WHERE tour_date BETWEEN %s AND %s";
		$args  = array( $from, $to );
		if ( in_array( $status, self::STATUSES, true ) ) {
			$sql   .= ' AND status = %s';
			$args[] = $status;
		}
		$sql .= ' ORDER BY tour_date ASC, start_time ASC, id ASC';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array_map( array( __CLASS__, 'format' ), $rows );
	}

	/**
	 * Whether a pending booking's payment window has passed.
	 *
	 * @param array $row Row.
	 * @return bool
	 */
	public static function is_expired( array $row ) {
		return 'pending' === $row['status'] && ! empty( $row['expires_at'] ) && $row['expires_at'] <= self::now();
	}

	/**
	 * Booking for the API. Guests get the public part only.
	 *
	 * @param array $row   Row.
	 * @param bool  $staff Include contact details and internal fields.
	 * @return array
	 */
	public static function format( array $row, $staff = true ) {
		$tour = DFT_Tours::get( (int) $row['tour_id'] );
		$out  = array(
			'ref'       => $row['ref'],
			'tour'      => array(
				'id'       => (int) $row['tour_id'],
				'title'    => $tour ? $tour['title'] : __( '(deleted tour)', 'drina-fishing-tours' ),
				'duration' => $tour ? $tour['duration'] : 0,
			),
			'date'      => $row['tour_date'],
			'time'      => $row['start_time'],
			'guests'    => (int) $row['guests'],
			'total'     => (float) $row['total'],
			'currency'  => $row['currency'],
			'status'    => self::is_expired( $row ) ? 'cancelled' : $row['status'],
			'payment'   => $row['payment'],
			'name'      => $row['name'],
			'expiresAt' => $row['expires_at'] ? gmdate( 'c', strtotime( $row['expires_at'] . ' UTC' ) ) : null,
		);
		if ( $staff ) {
			$out += array(
				'id'        => (int) $row['id'],
				'email'     => $row['email'],
				'phone'     => $row['phone'],
				'note'      => (string) $row['note'],
				'orderId'   => (int) $row['order_id'],
				'orderUrl'  => $row['order_id'] ? DFT_Payments::order_admin_url( (int) $row['order_id'] ) : '',
				'createdAt' => gmdate( 'c', strtotime( $row['created_at'] . ' UTC' ) ),
			);
		}
		return $out;
	}

	/**
	 * Closures in a range.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array
	 */
	public static function closures( $from, $to ) {
		global $wpdb;
		$t    = DFT_Install::tables();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['closures']} WHERE closed_on BETWEEN %s AND %s ORDER BY closed_on ASC", $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map(
			static fn( $r ) => array(
				'id'     => (int) $r['id'],
				'tourId' => (int) $r['tour_id'],
				'date'   => $r['closed_on'],
				'note'   => $r['note'],
			),
			$rows
		);
	}

	/**
	 * Closes a day for one tour or for all (tour 0).
	 *
	 * @param string $date    Y-m-d.
	 * @param int    $tour_id Tour or 0.
	 * @param string $note    Reason.
	 * @return int|WP_Error
	 */
	public static function close_day( $date, $tour_id, $note ) {
		global $wpdb;
		$date = self::date( $date );
		if ( ! $date ) {
			return new WP_Error( 'dft_date', __( 'Please choose a date.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		if ( $tour_id && ! DFT_Tours::get( $tour_id ) ) {
			return new WP_Error( 'dft_tour', __( 'Tour not found.', 'drina-fishing-tours' ), array( 'status' => 400 ) );
		}
		$wpdb->insert(
			DFT_Install::tables()['closures'],
			array(
				'tour_id'   => (int) $tour_id,
				'closed_on' => $date,
				'note'      => mb_substr( sanitize_text_field( $note ), 0, 190 ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Re-opens a day.
	 *
	 * @param int $id Closure.
	 * @return bool
	 */
	public static function open_day( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( DFT_Install::tables()['closures'], array( 'id' => (int) $id ) );
	}

	/**
	 * Numbers for the admin header: this month and what needs attention.
	 *
	 * @param string $month Y-m.
	 * @return array
	 */
	public static function summary( $month ) {
		global $wpdb;
		$t     = DFT_Install::tables();
		$first = $month . '-01';
		$last  = gmdate( 'Y-m-t', strtotime( $first . ' 12:00:00 UTC' ) );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS trips, COALESCE(SUM(guests),0) AS guests, COALESCE(SUM(total),0) AS revenue FROM {$t['bookings']} WHERE status = 'confirmed' AND tour_date BETWEEN %s AND %s", $first, $last ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wait  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['bookings']} WHERE status = 'pending' AND payment = 'on_site' AND tour_date >= %s", self::today() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'bookings' => (int) $row['trips'],
			'guests'   => (int) $row['guests'],
			'revenue'  => round( (float) $row['revenue'], 2 ),
			'waiting'  => $wait,
			'currency' => DFT_Payments::currency(),
		);
	}
}
