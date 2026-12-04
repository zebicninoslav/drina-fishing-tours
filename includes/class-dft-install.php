<?php
/**
 * Tables, capability, booking page and the clean-up schedule.
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install.
 */
class DFT_Install {

	const CAP  = 'manage_drina_tours';
	const CRON = 'dft_expire_holds';

	/**
	 * Table names.
	 *
	 * @return array
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'bookings' => $wpdb->prefix . 'dft_bookings',
			'closures' => $wpdb->prefix . 'dft_closures',
		);
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		self::create_tables();
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( self::CAP );
		}
		DFT_Tours::register();
		DFT_Frontend::create_page();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'dft_five_minutes', self::CRON );
		}
		flush_rewrite_rules();
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Runs table changes after an update.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'dft_db_version' ) !== DFT_DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Five-minute schedule for releasing unpaid seats.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedule( $schedules ) {
		$schedules['dft_five_minutes'] = array(
			'interval' => 300,
			'display'  => __( 'Every five minutes', 'drina-fishing-tours' ),
		);
		return $schedules;
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$t['bookings']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ref varchar(12) NOT NULL,
				token varchar(40) NOT NULL,
				tour_id bigint(20) unsigned NOT NULL,
				tour_date date NOT NULL,
				start_time char(5) NOT NULL,
				guests smallint(5) unsigned NOT NULL,
				total decimal(12,2) NOT NULL DEFAULT 0,
				currency char(3) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				payment varchar(20) NOT NULL DEFAULT 'on_site',
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(190) NOT NULL,
				email varchar(190) NOT NULL,
				phone varchar(40) NOT NULL DEFAULT '',
				note text NULL,
				expires_at datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY ref (ref),
				KEY slot (tour_id,tour_date,start_time),
				KEY tour_date (tour_date),
				KEY status (status)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$t['closures']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				tour_id bigint(20) unsigned NOT NULL DEFAULT 0,
				closed_on date NOT NULL,
				note varchar(190) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY closed_on (closed_on)
			) $charset;"
		);
		update_option( 'dft_db_version', DFT_DB_VERSION );
	}
}
