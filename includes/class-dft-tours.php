<?php
/**
 * Tours: a private post type with price, departures, capacity and season.
 *
 * @package DrinaFishingTours
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tours.
 */
class DFT_Tours {

	const TYPE = 'dft_tour';

	/**
	 * Settings stored per tour, with defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'price'        => 50,
			'duration'     => 4,
			'capacity'     => 4,
			'times'        => array( '06:00' ),
			'days'         => array( 1, 2, 3, 4, 5, 6, 7 ),
			'season_from'  => '',
			'season_to'    => '',
			'min_guests'   => 1,
			'cutoff_hours' => 12,
		);
	}

	/**
	 * Registers the post type.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Tours', 'drina-fishing-tours' ),
					'singular_name' => __( 'Tour', 'drina-fishing-tours' ),
					'add_new_item'  => __( 'Add new tour', 'drina-fishing-tours' ),
					'edit_item'     => __( 'Edit tour', 'drina-fishing-tours' ),
					'all_items'     => __( 'Tours', 'drina-fishing-tours' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => DFT_Admin::SLUG,
				'supports'     => array( 'title', 'excerpt', 'thumbnail', 'page-attributes' ),
				'map_meta_cap' => true,
			)
		);
	}

	/**
	 * Admin hooks for the settings box.
	 */
	public static function admin_init() {
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save_box' ) );
	}

	/**
	 * One tour as the app sees it, or null.
	 *
	 * @param int|WP_Post $tour Tour.
	 * @return array|null
	 */
	public static function get( $tour ) {
		$post = get_post( $tour );
		if ( ! $post || self::TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$s = self::settings( $post->ID );
		return array(
			'id'          => (int) $post->ID,
			'title'       => get_the_title( $post ),
			'summary'     => wp_strip_all_tags( $post->post_excerpt ),
			'image'       => (string) get_the_post_thumbnail_url( $post, 'large' ),
			'price'       => (float) $s['price'],
			'duration'    => (float) $s['duration'],
			'capacity'    => (int) $s['capacity'],
			'times'       => $s['times'],
			'days'        => $s['days'],
			'seasonFrom'  => $s['season_from'],
			'seasonTo'    => $s['season_to'],
			'minGuests'   => (int) $s['min_guests'],
			'cutoffHours' => (int) $s['cutoff_hours'],
		);
	}

	/**
	 * All published tours, in menu order.
	 *
	 * @return array
	 */
	public static function all() {
		$posts = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $posts ) ) );
	}

	/**
	 * Stored settings, cleaned and merged with defaults.
	 *
	 * @param int $id Tour ID.
	 * @return array
	 */
	public static function settings( $id ) {
		$stored = get_post_meta( $id, '_dft_settings', true );
		return self::clean( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Cleans settings from any source (meta box, demo, REST).
	 *
	 * @param array $in Raw values.
	 * @return array
	 */
	public static function clean( array $in ) {
		$s = array_merge( self::defaults(), $in );

		$times = is_array( $s['times'] ) ? $s['times'] : explode( ',', (string) $s['times'] );
		$times = array_filter(
			array_map(
				static function ( $t ) {
					return preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $t ), $m ) ? sprintf( '%02d:%s', $m[1], $m[2] ) : '';
				},
				$times
			)
		);
		$times = array_values( array_unique( $times ) );
		sort( $times );

		$days = array_values( array_unique( array_filter( array_map( 'intval', (array) $s['days'] ), static fn( $d ) => $d >= 1 && $d <= 7 ) ) );
		sort( $days );

		$md = static fn( $v ) => preg_match( '/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', (string) $v ) ? (string) $v : '';
		$from = $md( $s['season_from'] );
		$to   = $md( $s['season_to'] );
		if ( '' === $from || '' === $to ) {
			$from = '';
			$to   = '';
		}

		$capacity = max( 1, min( 100, (int) $s['capacity'] ) );
		return array(
			'price'        => round( max( 0, (float) $s['price'] ), 2 ),
			'duration'     => round( max( 0.5, min( 72, (float) $s['duration'] ) ), 1 ),
			'capacity'     => $capacity,
			'times'        => $times ? $times : array( '06:00' ),
			'days'         => $days ? $days : array( 1, 2, 3, 4, 5, 6, 7 ),
			'season_from'  => $from,
			'season_to'    => $to,
			'min_guests'   => max( 1, min( $capacity, (int) $s['min_guests'] ) ),
			'cutoff_hours' => max( 0, min( 168, (int) $s['cutoff_hours'] ) ),
		);
	}

	/**
	 * Whether a tour runs on a date: weekday and season. Closures and the
	 * booking cut-off are checked by DFT_Bookings.
	 *
	 * @param array  $tour Tour from get().
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public static function runs_on( array $tour, $date ) {
		$ts = strtotime( $date . ' 12:00:00 UTC' );
		if ( ! in_array( (int) gmdate( 'N', $ts ), $tour['days'], true ) ) {
			return false;
		}
		if ( '' === $tour['seasonFrom'] ) {
			return true;
		}
		$md = gmdate( 'm-d', $ts );
		if ( $tour['seasonFrom'] <= $tour['seasonTo'] ) {
			return $md >= $tour['seasonFrom'] && $md <= $tour['seasonTo'];
		}
		// Season over New Year, e.g. 11-01 to 02-28.
		return $md >= $tour['seasonFrom'] || $md <= $tour['seasonTo'];
	}

	/**
	 * Adds the settings box.
	 */
	public static function add_box() {
		add_meta_box( 'dft-tour-settings', __( 'Trip settings', 'drina-fishing-tours' ), array( __CLASS__, 'render_box' ), self::TYPE, 'normal', 'high' );
	}

	/**
	 * Settings box.
	 *
	 * @param WP_Post $post Tour.
	 */
	public static function render_box( $post ) {
		$s        = self::settings( $post->ID );
		$weekdays = array(
			1 => __( 'Mon', 'drina-fishing-tours' ),
			2 => __( 'Tue', 'drina-fishing-tours' ),
			3 => __( 'Wed', 'drina-fishing-tours' ),
			4 => __( 'Thu', 'drina-fishing-tours' ),
			5 => __( 'Fri', 'drina-fishing-tours' ),
			6 => __( 'Sat', 'drina-fishing-tours' ),
			7 => __( 'Sun', 'drina-fishing-tours' ),
		);
		wp_nonce_field( 'dft_tour_settings', 'dft_tour_nonce' );
		?>
		<style>
			.dft-box{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:16px 20px}
			.dft-box label{display:flex;flex-direction:column;gap:4px;font-weight:600}
			.dft-box input[type=number],.dft-box input[type=text]{width:100%}
			.dft-box small{font-weight:400;color:#646970}
			.dft-box fieldset{grid-column:1/-1}
			.dft-box fieldset label{display:inline-flex;flex-direction:row;align-items:center;gap:4px;margin-right:14px;font-weight:400}
		</style>
		<div class="dft-box">
			<label><?php esc_html_e( 'Price per person', 'drina-fishing-tours' ); ?>
				<input type="number" name="dft[price]" min="0" step="0.01" value="<?php echo esc_attr( $s['price'] ); ?>"></label>
			<label><?php esc_html_e( 'Duration (hours)', 'drina-fishing-tours' ); ?>
				<input type="number" name="dft[duration]" min="0.5" step="0.5" value="<?php echo esc_attr( $s['duration'] ); ?>"></label>
			<label><?php esc_html_e( 'Seats per departure', 'drina-fishing-tours' ); ?>
				<input type="number" name="dft[capacity]" min="1" max="100" value="<?php echo esc_attr( $s['capacity'] ); ?>"></label>
			<label><?php esc_html_e( 'Minimum guests', 'drina-fishing-tours' ); ?>
				<input type="number" name="dft[min_guests]" min="1" value="<?php echo esc_attr( $s['min_guests'] ); ?>"></label>
			<label><?php esc_html_e( 'Departure times', 'drina-fishing-tours' ); ?>
				<input type="text" name="dft[times]" value="<?php echo esc_attr( implode( ', ', $s['times'] ) ); ?>" placeholder="06:00, 14:00">
				<small><?php esc_html_e( '24-hour times, separated by commas.', 'drina-fishing-tours' ); ?></small></label>
			<label><?php esc_html_e( 'Book at least (hours before)', 'drina-fishing-tours' ); ?>
				<input type="number" name="dft[cutoff_hours]" min="0" max="168" value="<?php echo esc_attr( $s['cutoff_hours'] ); ?>"></label>
			<label><?php esc_html_e( 'Season from', 'drina-fishing-tours' ); ?>
				<input type="text" name="dft[season_from]" value="<?php echo esc_attr( $s['season_from'] ); ?>" placeholder="03-15" pattern="\d\d-\d\d">
				<small><?php esc_html_e( 'MM-DD. Leave both empty to run all year.', 'drina-fishing-tours' ); ?></small></label>
			<label><?php esc_html_e( 'Season to', 'drina-fishing-tours' ); ?>
				<input type="text" name="dft[season_to]" value="<?php echo esc_attr( $s['season_to'] ); ?>" placeholder="11-30" pattern="\d\d-\d\d"></label>
			<fieldset>
				<legend><strong><?php esc_html_e( 'Runs on', 'drina-fishing-tours' ); ?></strong></legend>
				<?php foreach ( $weekdays as $n => $label ) : ?>
					<label><input type="checkbox" name="dft[days][]" value="<?php echo (int) $n; ?>" <?php checked( in_array( $n, $s['days'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
		</div>
		<p class="description"><?php esc_html_e( 'Use the excerpt for the short description guests see, and the featured image for the tour photo.', 'drina-fishing-tours' ); ?></p>
		<?php
	}

	/**
	 * Saves the settings box.
	 *
	 * @param int $post_id Tour.
	 */
	public static function save_box( $post_id ) {
		if ( ! isset( $_POST['dft_tour_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['dft_tour_nonce'] ), 'dft_tour_settings' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw = isset( $_POST['dft'] ) && is_array( $_POST['dft'] ) ? map_deep( wp_unslash( $_POST['dft'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! isset( $raw['days'] ) ) {
			$raw['days'] = array();
		}
		update_post_meta( $post_id, '_dft_settings', self::clean( $raw ) );
	}
}
