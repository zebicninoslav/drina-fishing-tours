<?php
// Runs the plugin's PHP against a real SQLite database through a small wpdb
// stand-in, so every query in the plugin is actually executed.

define( 'ABSPATH', __DIR__ . '/' );
define( 'DFT_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'DFT_URL', 'https://example.test/wp-content/plugins/drina-fishing-tours/' );
define( 'DFT_FILE', DFT_DIR . 'drina-fishing-tours.php' );
define( 'DFT_VERSION', 'test' );
define( 'DFT_DB_VERSION', '1' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class wpdb {
	public $prefix = 'wp_';
	public $insert_id = 0;
	public $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	}
	public function get_charset_collate() { return ''; }
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		$pdo = $this->pdo;
		return preg_replace_callback(
			'/%[sdf]/',
			function ( $m ) use ( &$i, $args, $pdo ) {
				$v = $args[ $i++ ];
				if ( '%d' === $m[0] ) { return (string) (int) $v; }
				if ( '%f' === $m[0] ) { return (string) (float) $v; }
				return $pdo->quote( (string) $v );
			},
			$sql
		);
	}
	private function rows( $sql ) {
		return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
	}
	public function get_results( $sql, $output = null ) { return $this->rows( $sql ); }
	public function get_row( $sql, $output = null ) { $r = $this->rows( $sql ); return $r ? $r[0] : null; }
	public function get_col( $sql ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	public function get_var( $sql ) { $r = $this->pdo->query( $sql )->fetch( PDO::FETCH_NUM ); return $r ? $r[0] : null; }
	public function query( $sql ) { return $this->pdo->exec( $sql ); }
	public function insert( $table, $data ) {
		$cols = array_keys( $data );
		$st   = $this->pdo->prepare( "INSERT INTO $table (" . implode( ',', $cols ) . ') VALUES (' . implode( ',', array_fill( 0, count( $cols ), '?' ) ) . ')' );
		$st->execute( array_values( $data ) );
		$this->insert_id = (int) $this->pdo->lastInsertId();
		return 1;
	}
	public function update( $table, $data, $where ) {
		$set = implode( ',', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $data ) ) );
		$wh  = implode( ' AND ', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $where ) ) );
		$st  = $this->pdo->prepare( "UPDATE $table SET $set WHERE $wh" );
		$st->execute( array_merge( array_values( $data ), array_values( $where ) ) );
		return $st->rowCount();
	}
	public function delete( $table, $where ) {
		$wh = implode( ' AND ', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $where ) ) );
		$st = $this->pdo->prepare( "DELETE FROM $table WHERE $wh" );
		$st->execute( array_values( $where ) );
		return $st->rowCount();
	}
}
$GLOBALS['wpdb'] = new wpdb();
$GLOBALS['wpdb']->pdo->exec( 'CREATE TABLE wp_dft_bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, ref TEXT UNIQUE, token TEXT, tour_id INT, tour_date TEXT, start_time TEXT, guests INT, total REAL, currency TEXT, status TEXT DEFAULT "pending", payment TEXT, order_id INT DEFAULT 0, name TEXT, email TEXT, phone TEXT, note TEXT, expires_at TEXT NULL, created_at TEXT, updated_at TEXT)' );
$GLOBALS['wpdb']->pdo->exec( 'CREATE TABLE wp_dft_closures (id INTEGER PRIMARY KEY AUTOINCREMENT, tour_id INT DEFAULT 0, closed_on TEXT, note TEXT)' );

// --- Minimal WordPress ---
$GLOBALS['dft_options']  = array();
$GLOBALS['dft_posts']    = array();
$GLOBALS['dft_meta']     = array();
$GLOBALS['dft_mail']     = array();
$GLOBALS['dft_hooks']    = array();
$GLOBALS['dft_user_can'] = false;
$GLOBALS['dft_trans']    = array();

function dft_add_tour( $id, $title, array $settings, $status = 'publish' ) {
	$GLOBALS['dft_posts'][ $id ]          = (object) array( 'ID' => $id, 'post_type' => 'dft_tour', 'post_status' => $status, 'post_title' => $title, 'post_excerpt' => 'About ' . $title, 'menu_order' => $id );
	$GLOBALS['dft_meta'][ $id ]['_dft_settings'] = DFT_Tours::clean( $settings );
}
function get_post( $p ) { $id = is_object( $p ) ? $p->ID : (int) $p; return $GLOBALS['dft_posts'][ $id ] ?? null; }
function get_posts( $a ) { $out = array_values( array_filter( $GLOBALS['dft_posts'], fn( $p ) => $p->post_type === $a['post_type'] && $p->post_status === $a['post_status'] ) ); usort( $out, fn( $x, $y ) => $x->menu_order <=> $y->menu_order ); return $out; }
function get_post_meta( $id, $k, $s ) { return $GLOBALS['dft_meta'][ $id ][ $k ] ?? ''; }
function get_the_title( $p ) { return get_post( $p )->post_title; }
function get_the_post_thumbnail_url( $p, $s ) { return false; }
function get_permalink( $id ) { return 'https://example.test/book/'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_strip_all_tags( $t ) { return trim( strip_tags( $t ) ); }
function wp_timezone() { return new DateTimeZone( 'Europe/Belgrade' ); }
function __( $t ) { return $t; }
function _n( $s, $p, $n ) { return 1 === $n ? $s : $p; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function sanitize_text_field( $t ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $t ) ) ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function wp_list_pluck( $l, $f ) { return array_map( fn( $x ) => is_object( $x ) ? $x->$f : $x[ $f ], $l ); }
function wp_generate_password( $n = 12, $s = true ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function get_option( $k, $d = false ) { return $GLOBALS['dft_options'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['dft_options'][ $k ] = $v; return true; }
function get_bloginfo( $k ) { return 'Drina Fishing'; }
function wp_specialchars_decode( $s ) { return $s; }
function date_i18n( $f, $t ) { return gmdate( 'j M Y', $t ); }
function number_format_i18n( $n, $d ) { return number_format( $n, $d ); }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function apply_filters( $h, $v ) { return $v; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['dft_hooks'][ $h ][ $p ][] = $cb; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { add_action( $h, $cb, $p, $n ); }
function do_action( $h, ...$args ) { $list = $GLOBALS['dft_hooks'][ $h ] ?? array(); ksort( $list ); foreach ( $list as $cbs ) { foreach ( $cbs as $cb ) { call_user_func_array( $cb, $args ); } } }
function wp_mail( $to, $s, $b, $h ) { $GLOBALS['dft_mail'][] = compact( 'to', 's', 'b' ); return true; }
function current_user_can( $c ) { return $GLOBALS['dft_user_can']; }
function is_user_logged_in() { return $GLOBALS['dft_user_can']; }
function get_transient( $k ) { return $GLOBALS['dft_trans'][ $k ] ?? false; }
function set_transient( $k, $v, $e ) { $GLOBALS['dft_trans'][ $k ] = $v; }
function rest_ensure_response( $v ) { return $v instanceof WP_REST_Response ? $v : new WP_REST_Response( $v ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }

class WP_Error { public $code; public $message; public $data; public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; } public function get_error_code() { return $this->code; } }
class WP_REST_Response { public $data; public $status; public $headers = array(); public function __construct( $d = null, $s = 200 ) { $this->data = $d; $this->status = $s; } public function header( $k, $v ) { $this->headers[ $k ] = $v; } }
class WP_REST_Request implements ArrayAccess {
	private $p;
	public function __construct( $p = array() ) { $this->p = $p; }
	public function get_params() { return $this->p; }
	public function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); }
	public function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; }
	public function offsetSet( $o, $v ): void { $this->p[ $o ] = $v; }
	public function offsetUnset( $o ): void { unset( $this->p[ $o ] ); }
}

foreach ( array( 'install', 'tours', 'bookings', 'payments', 'emails', 'rest', 'frontend', 'admin' ) as $part ) {
	require DFT_DIR . "includes/class-dft-$part.php";
}
DFT_Payments::init();
DFT_Emails::init();

function dft_check( $cond, $msg ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $msg . "\n";
	if ( ! $cond ) {
		$GLOBALS['dft_failed'] = true;
	}
}
