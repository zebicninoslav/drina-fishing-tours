<?php
require __DIR__ . '/bootstrap.php';

$R    = function ( $method, $params = array() ) {
	if ( 'book' === $method && empty( $GLOBALS['dft_keep_rl'] ) ) {
		$GLOBALS['dft_trans'] = array(); // Rate limit is tested on its own.
	}
	return call_user_func( array( 'DFT_Rest', $method ), new WP_REST_Request( $params ) );
};
$data = fn( $res ) => $res instanceof WP_REST_Response ? $res->data : $res;
$err  = fn( $res ) => $res instanceof WP_Error ? $res->data['status'] : 0;
$sent = function ( $to, $subject ) {
	foreach ( $GLOBALS['dft_mail'] as $m ) {
		if ( ( is_array( $m['to'] ) ? in_array( $to, $m['to'], true ) : $m['to'] === $to ) && false !== strpos( $m['s'], $subject ) ) {
			return true;
		}
	}
	return false;
};

$GLOBALS['dft_options']['admin_email'] = 'owner@example.com';
$tz  = new DateTimeZone( 'Europe/Belgrade' );
$sat = ( new DateTimeImmutable( '+10 days', $tz ) )->modify( 'next saturday' )->format( 'Y-m-d' );
$sun = gmdate( 'Y-m-d', strtotime( $sat . ' +1 day' ) );
$mon = gmdate( 'Y-m-d', strtotime( $sat . ' +2 days' ) );

dft_add_tour( 10, 'Half-day trip', array( 'price' => 60, 'capacity' => 4, 'times' => '06:00, 14:00', 'days' => array( 6, 7 ), 'cutoff_hours' => 12 ) );
dft_add_tour( 11, 'Catfish night', array( 'price' => 90, 'capacity' => 3, 'times' => array( '20:00' ), 'min_guests' => 2 ) );
dft_add_tour( 12, 'Draft tour', array(), 'draft' );

echo "--- tour settings ---\n";
$c = DFT_Tours::clean( array( 'times' => '14:00, 6:00, bad, 25:00, 06:00', 'capacity' => 3, 'min_guests' => 9, 'season_from' => '04-01', 'price' => -5, 'days' => array( 9, 3, 3 ) ) );
dft_check( array( '06:00', '14:00' ) === $c['times'], 'times cleaned, padded, sorted, de-duplicated' );
dft_check( 3 === $c['min_guests'] && 0.0 === $c['price'] && array( 3 ) === $c['days'], 'min guests ≤ seats, no negative price, bad weekdays dropped' );
dft_check( '' === $c['season_from'] && '' === $c['season_to'], 'half a season is ignored' );
$winter = array_merge( DFT_Tours::get( 11 ), array( 'seasonFrom' => '11-01', 'seasonTo' => '02-28' ) );
dft_check( DFT_Tours::runs_on( $winter, '2027-01-15' ) && ! DFT_Tours::runs_on( $winter, '2027-06-15' ), 'season over New Year works' );
dft_check( 2 === count( DFT_Tours::all() ) && null === DFT_Tours::get( 12 ), 'drafts are hidden' );

echo "--- availability ---\n";
$month = $data( $R( 'availability', array( 'tour' => 10, 'month' => substr( $sat, 0, 7 ) ) ) );
$day   = fn( $date ) => current( array_filter( $data( $R( 'availability', array( 'tour' => 10, 'month' => substr( $date, 0, 7 ) ) ) )['days'], fn( $d ) => $d['date'] === $date ) );
dft_check( 'open' === $day( $sat )['status'] && 2 === count( $day( $sat )['slots'] ) && 4 === $day( $sat )['slots'][0]['left'], 'Saturday open with both departures and 4 seats' );
dft_check( 'unavailable' === $day( $mon )['status'], 'Monday not offered (tour runs weekends)' );
$past = $data( $R( 'availability', array( 'tour' => 10, 'month' => '2020-05' ) ) );
dft_check( '2020-05' === $past['month'] && ! array_filter( $past['days'], fn( $d ) => 'open' === $d['status'] ), 'past dates never open' );
dft_check( substr( DFT_Bookings::today(), 0, 7 ) === $data( $R( 'availability', array( 'tour' => 10, 'month' => "2027-13' OR 1" ) ) )['month'], 'bad month falls back to this month' );
dft_check( 404 === $err( $R( 'availability', array( 'tour' => 12 ) ) ), 'draft tour has no availability' );

echo "--- booking a trip (pay on the day) ---\n";
$book = fn( $extra = array() ) => $R( 'book', array_merge( array( 'tourId' => 10, 'date' => $sat, 'time' => '06:00', 'guests' => 3, 'name' => 'Marko Ilić', 'email' => 'marko@example.com', 'phone' => '+381 64 123', 'note' => '<b>First time</b>' ), $extra ) );
$res  = $book();
$b1   = $res->data;
dft_check( 201 === $res->status && 'pending' === $b1['booking']['status'] && 'on_site' === $b1['booking']['payment'] && null === $b1['payUrl'], 'request saved as pending, pay on the day' );
dft_check( 180.0 === $b1['booking']['total'] && preg_match( '/^DR-[A-Z2-9]{6}$/', $b1['booking']['ref'] ), 'total = 3 × 60, readable reference' );
dft_check( ! isset( $b1['booking']['email'] ) && ! isset( $b1['booking']['phone'] ), "guest response doesn't echo contact details" );
dft_check( $sent( 'marko@example.com', 'received your booking request' ) && $sent( 'owner@example.com', 'please confirm' ), 'guest and owner emailed' );
dft_check( 1 === $day( $sat )['slots'][0]['left'], 'pending request holds its seats (1 left)' );

$over = $book( array( 'guests' => 2 ) );
dft_check( 409 === $err( $over ) && 'Only 1 seat is left on this departure.' === $over->message, 'overbooking refused with seats left' );
$book( array( 'guests' => 1, 'email' => 'ana@example.com', 'name' => 'Ana' ) );
dft_check( 0 === $day( $sat )['slots'][0]['left'] && 'open' === $day( $sat )['status'], 'departure full, other departure still open' );
$book( array( 'guests' => 4, 'time' => '14:00', 'email' => 'jovan@example.com', 'name' => 'Jovan' ) );
dft_check( 'full' === $day( $sat )['status'], 'day shows full when every departure is' );
dft_check( 'Sorry, this departure was just fully booked. Please pick another time.' === $book( array( 'guests' => 1 ) )->message, 'full departure message' );

dft_check( 400 === $err( $book( array( 'date' => $sun, 'time' => '07:00' ) ) ), 'unknown departure time refused' );
dft_check( 400 === $err( $book( array( 'date' => $mon ) ) ), 'day the tour does not run refused' );
dft_check( 400 === $err( $book( array( 'date' => '2020-05-02' ) ) ), 'past date refused' );
dft_check( 400 === $err( $book( array( 'date' => $sun, 'email' => 'nope' ) ) ), 'bad email refused' );
dft_check( 400 === $err( $book( array( 'date' => $sun, 'name' => ' ' ) ) ), 'name required' );
dft_check( 400 === $err( $book( array( 'date' => $sun, 'website' => 'http://spam' ) ) ), 'honeypot blocks bots' );
dft_check( 400 === $err( $R( 'book', array( 'tourId' => 11, 'date' => $sun, 'time' => '20:00', 'guests' => 1, 'name' => 'Solo', 'email' => 's@example.com' ) ) ), 'minimum guests enforced' );
dft_check( 400 === $err( $book( array( 'tourId' => 12, 'date' => $sun ) ) ), "can't book a draft tour" );

DFT_Bookings::close_day( $sun, 0, 'High water' );
$closed = $day( $sun );
dft_check( 'closed' === $closed['status'] && 'High water' === $closed['note'], 'closed day shows the reason' );
dft_check( 400 === $err( $book( array( 'date' => $sun ) ) ), 'closed day refused' );

$today = DFT_Bookings::today();
dft_add_tour( 13, 'Morning', array( 'capacity' => 4, 'times' => array( '00:01' ), 'cutoff_hours' => 0 ) );
dft_check( 400 === $err( $R( 'book', array( 'tourId' => 13, 'date' => $today, 'time' => '00:01', 'guests' => 1, 'name' => 'Late', 'email' => 'l@example.com' ) ) ), 'departure that already left refused' );

$GLOBALS['dft_trans'] = array();
$GLOBALS['dft_keep_rl'] = true;
for ( $i = 0; $i < 10; $i++ ) {
	$book( array( 'date' => $mon ) );
}
dft_check( 429 === $err( $book( array( 'date' => $mon ) ) ), 'too many attempts slowed down' );
$GLOBALS['dft_keep_rl'] = false;

echo "--- guest link ---\n";
$view = $R( 'view', array( 'ref' => $b1['booking']['ref'], 'key' => $b1['token'] ) );
dft_check( 'pending' === $view->data['status'] && false === $view->data['canPay'], 'guest sees their booking' );
dft_check( 404 === $err( $R( 'view', array( 'ref' => $b1['booking']['ref'], 'key' => 'wrong' ) ) ) && 404 === $err( $R( 'view', array( 'ref' => $b1['booking']['ref'], 'key' => '' ) ) ), 'wrong or empty key is 404' );

echo "--- staff ---\n";
dft_check( 401 === $err( DFT_Rest::can_manage() ), 'calendar needs a login' );
$GLOBALS['dft_user_can'] = true;
$cal = $data( $R( 'calendar', array( 'month' => substr( $sat, 0, 7 ) ) ) );
$id1 = $cal['bookings'][0]['id'];
dft_check( 3 === count( array_filter( $cal['bookings'], fn( $b ) => $b['date'] === $sat ) ) && 'marko@example.com' === $cal['bookings'][0]['email'], 'staff calendar lists bookings with contact details' );
dft_check( 'First time' === $cal['bookings'][0]['note'], 'note saved without HTML' );
dft_check( 3 === $cal['summary']['waiting'] && 0 === $cal['summary']['bookings'], 'three requests waiting, none confirmed' );

$GLOBALS['dft_mail'] = array();
$ok = $data( $R( 'update_booking', array( 'id' => $id1, 'status' => 'confirmed' ) ) );
dft_check( 'confirmed' === $ok['status'] && $sent( 'marko@example.com', 'trip is confirmed' ), 'staff confirms, guest emailed' );
$sum = $data( $R( 'calendar', array( 'month' => substr( $sat, 0, 7 ) ) ) )['summary'];
dft_check( 1 === $sum['bookings'] && 3 === $sum['guests'] && 180.0 === $sum['revenue'], 'month numbers count confirmed trips' );
dft_check( 400 === $err( $R( 'update_booking', array( 'id' => $id1, 'status' => 'lost' ) ) ) && 404 === $err( $R( 'update_booking', array( 'id' => 999, 'status' => 'confirmed' ) ) ), 'bad status 400, missing booking 404' );

$GLOBALS['dft_mail'] = array();
$R( 'update_booking', array( 'id' => $id1, 'status' => 'cancelled' ) );
dft_check( 3 === $day( $sat )['slots'][0]['left'] && $sent( 'marko@example.com', 'was cancelled' ), 'cancel frees seats and tells the guest' );
$phone = $R( 'add_booking', array( 'tourId' => 10, 'date' => $sat, 'time' => '06:00', 'guests' => 3, 'name' => 'Phone guest' ) );
dft_check( 201 === $phone->status && 'confirmed' === $phone->data['status'] && '' === $phone->data['email'], 'phone booking without email, confirmed at once' );
$restore = $R( 'update_booking', array( 'id' => $id1, 'status' => 'confirmed' ) );
dft_check( 409 === $err( $restore ), "restoring a cancelled booking can't overbook" );
dft_check( 409 === $err( $R( 'add_booking', array( 'tourId' => 10, 'date' => $sat, 'time' => '06:00', 'guests' => 1, 'name' => 'Extra' ) ) ), 'staff bookings respect seats too' );
$closure = DFT_Bookings::closures( $sun, $sun )[0];
dft_check( 201 === $R( 'add_booking', array( 'tourId' => 10, 'date' => $sun, 'time' => '06:00', 'guests' => 2, 'name' => 'Friend' ) )->status, 'staff can still book a closed day' );
$R( 'open_day', array( 'id' => $closure['id'] ) );
dft_check( 'open' === $day( $sun )['status'], 'day reopened' );
dft_check( 400 === $err( $R( 'save_settings', array( 'notifyEmail' => 'bad' ) ) ), 'settings: bad email refused' );
$s = $data( $R( 'save_settings', array( 'holdMinutes' => 1, 'notifyEmail' => 'boat@example.com', 'currency' => 'rsd' ) ) );
dft_check( 5 === $s['holdMinutes'] && 'boat@example.com' === $s['notifyEmail'] && 'RSD' === $s['currency'], 'settings saved and clamped' );
$GLOBALS['dft_options']['dft_currency'] = 'EUR';
$GLOBALS['dft_user_can']                = false;

echo "--- online payment (WooCommerce) ---\n";
require __DIR__ . '/fake-woocommerce.php';
$GLOBALS['dft_options']['dft_hold_minutes'] = 30;
$GLOBALS['dft_mail']                         = array();

$res = $book( array( 'date' => $sun, 'guests' => 2, 'email' => 'pay@example.com', 'name' => 'Petar Petrović' ) );
$p   = $res->data;
$row = DFT_Bookings::by_token( $p['booking']['ref'], $p['token'] );
$o   = wc_get_order( (int) $row['order_id'] );
dft_check( 'woocommerce' === $p['booking']['payment'] && str_contains( (string) $p['payUrl'], 'order-pay' ), 'online booking returns the payment page' );
dft_check( abs( strtotime( $row['expires_at'] . ' UTC' ) - time() - 1800 ) < 5, 'seats held for 30 minutes' );
dft_check( 120.0 === $o->total && (int) $row['id'] === (int) $o->get_meta( '_dft_booking_id' ) && 'Petar' === $o->props['billing_first_name'], 'order has the amount, booking link and guest' );
dft_check( ! $sent( 'pay@example.com', 'Your' ) && ! $sent( 'boat@example.com', 'New' ), 'no emails before payment' );
dft_check( true === $R( 'view', array( 'ref' => $p['booking']['ref'], 'key' => $p['token'] ) )->data['canPay'], 'unpaid booking can go back to payment' );

$o->update_status( 'processing' );
dft_check( 'confirmed' === DFT_Bookings::row( $row['id'] )['status'], 'payment confirms the booking' );
dft_check( $sent( 'pay@example.com', 'trip is confirmed' ) && $sent( 'boat@example.com', 'New paid booking' ), 'guest and owner emailed after payment' );
$return = $GLOBALS['dft_hooks']['woocommerce_get_return_url'][10][0];
dft_check( str_contains( call_user_func( $return, 'shop', $o ), 'booking=' . $p['booking']['ref'] ), 'after paying, guest returns to their booking page' );

$res2 = $book( array( 'date' => $sun, 'time' => '14:00', 'guests' => 4, 'email' => 'slow@example.com', 'name' => 'Slow Payer' ) );
$r2   = DFT_Bookings::by_token( $res2->data['booking']['ref'], $res2->data['token'] );
dft_check( 0 === $day( $sun )['slots'][1]['left'], 'unpaid booking holds seats during the window' );
$GLOBALS['wpdb']->update( 'wp_dft_bookings', array( 'expires_at' => DFT_Bookings::now( -60 ) ), array( 'id' => $r2['id'] ) );
dft_check( 4 === $day( $sun )['slots'][1]['left'], 'seats free the moment the window passes' );
$GLOBALS['dft_mail'] = array();
dft_check( 1 === DFT_Bookings::expire(), 'clean-up cancels the expired booking' );
dft_check( 'cancelled' === DFT_Bookings::row( $r2['id'] )['status'] && 'cancelled' === wc_get_order( (int) $r2['order_id'] )->status, 'its order is cancelled too' );
dft_check( ! $GLOBALS['dft_mail'], 'no "cancelled" email for an unpaid hold' );

$res3 = $book( array( 'date' => $sun, 'time' => '14:00', 'guests' => 4, 'email' => 'fast@example.com', 'name' => 'Fast Payer' ) );
$late = wc_get_order( (int) $r2['order_id'] );
$late->status = 'pending';
$late->update_status( 'processing' );
dft_check( 'cancelled' === DFT_Bookings::row( $r2['id'] )['status'] && 'on-hold' === $late->status && $late->notes, 'paid too late for a full boat: order on hold for a refund, not overbooked' );

$res4 = $book( array( 'date' => $sun, 'time' => '14:00', 'guests' => 1, 'email' => 'x@example.com', 'name' => 'X' ) );
dft_check( 409 === $err( $res4 ), 'holds count against new online bookings' );
$o3 = wc_get_order( (int) DFT_Bookings::by_token( $res3->data['booking']['ref'], $res3->data['token'] )['order_id'] );
$o3->update_status( 'failed' );
dft_check( 4 === $day( $sun )['slots'][1]['left'], 'failed payment releases the seats' );

echo empty( $GLOBALS['dft_failed'] ) ? "\nALL PASSED\n" : "\nFAILURES\n";
