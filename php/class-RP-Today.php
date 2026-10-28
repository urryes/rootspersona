<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "This day in the family's history": the remembrance days of the hub
 * (birthdays, wedding days, days of remembrance) as a widget for any sidebar,
 * and a weekly letter on Monday morning with the days of the coming week.
 *
 * The letter goes to the addresses set in Settings → RootsPersona → Pages and
 * other; it includes living relatives' birthdays, since the site owner chose
 * who receives it.
 */
class Rootspersona_Today {

	const CRON = 'rootspersona_today_mail';

	public static function init() {
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ) );
		add_action( self::CRON, array( __CLASS__, 'send' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'update_option_rootspersona_plugin', array( __CLASS__, 'reschedule' ) );
	}

	public static function register_widget() {
		register_widget( 'Rootspersona_Today_Widget' );
	}

	/**
	 * Addresses for the weekly letter ('' when it is off).
	 *
	 * @return string[]
	 */
	public static function recipients( $options = null ) {
		if ( null === $options ) {
			$options = get_option( 'rootspersona_plugin' );
		}
		if ( ! is_array( $options ) || empty( $options['today_mail_on'] ) ) {
			return array();
		}
		$list = isset( $options['today_mail_to'] ) ? (string) $options['today_mail_to'] : '';
		$out  = array();
		foreach ( preg_split( '/[\s,;]+/', $list ) as $a ) {
			if ( is_email( $a ) ) {
				$out[] = $a;
			}
		}
		return $out ? $out : array( get_option( 'admin_email' ) );
	}

	/** Keep the Monday event when the letter is on, drop it when off. */
	public static function schedule() {
		$on   = (bool) self::recipients();
		$next = wp_next_scheduled( self::CRON );
		if ( $on && ! $next ) {
			wp_schedule_event( self::next_monday(), 'weekly', self::CRON );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	public static function reschedule() {
		wp_clear_scheduled_hook( self::CRON );
		self::schedule();
	}

	/** Next Monday, 8:00 in the site's time zone, as a timestamp. */
	private static function next_monday() {
		$now  = current_datetime();
		$next = $now->modify( 'monday this week 08:00' );
		if ( $next <= $now ) {
			$next = $now->modify( 'monday next week 08:00' );
		}
		return $next->getTimestamp();
	}

	/**
	 * The letter: the days of today and the next six. Nothing is sent for an empty week.
	 *
	 * @return bool Sent.
	 */
	public static function send() {
		$to = self::recipients();
		if ( ! $to ) {
			return false;
		}
		$list = Rootspersona_Hub::upcoming_html( 6 );
		if ( '' === trim( $list ) ) {
			return false;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Remembrance days of the family this week', 'rootspersona' ), $site );
		$hub     = Rootspersona_Hub::hub_url();
		$body    = '<div style="font-family:Georgia,serif;font-size:15px;line-height:1.5;color:#222;max-width:640px">'
			. '<p>' . esc_html__( 'Birthdays, wedding days and days of remembrance of the family in the coming days:', 'rootspersona' ) . '</p>'
			. $list
			. ( '' !== $hub ? '<p><a href="' . esc_url( $hub ) . '">' . esc_html__( 'The family tree on the site', 'rootspersona' ) . '</a></p>' : '' )
			. '<p style="color:#888;font-size:12px">' . esc_html__( 'This letter is sent on Mondays by the RootsPersona plugin; the addresses are set in Settings → RootsPersona → Pages and other.', 'rootspersona' ) . '</p></div>';
		return (bool) wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}

/**
 * Widget "This day in the family's history".
 */
class Rootspersona_Today_Widget extends WP_Widget {

	public function __construct() {
		parent::__construct(
			'rootspersona_today_widget',
			__( 'RootsPersona: this day in the family', 'rootspersona' ),
			array(
				'classname'   => 'rootspersona-today-widget',
				'description' => __( 'Birthdays, wedding days and days of remembrance of the family around today.', 'rootspersona' ),
			)
		);
	}

	public function widget( $args, $instance ) {
		$days  = isset( $instance['days'] ) ? max( 0, min( 31, (int) $instance['days'] ) ) : 3;
		$batch = isset( $instance['batch'] ) ? absint( $instance['batch'] ) : 0;
		$html  = Rootspersona_Hub::shortcode_today( array( 'days' => $days, 'batch' => $batch, 'title' => '' ) );
		if ( '' === trim( $html ) ) {
			return; // Nothing on these days: the widget stays out of the way.
		}
		$title = isset( $instance['title'] ) && '' !== $instance['title'] ? $instance['title'] : __( 'This day in the family', 'rootspersona' );
		echo wp_kses_post( $args['before_widget'] . $args['before_title'] . esc_html( apply_filters( 'widget_title', $title, $instance, $this->id_base ) ) . $args['after_title'] . $html . $args['after_widget'] );
	}

	public function form( $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : __( 'This day in the family', 'rootspersona' );
		$days  = isset( $instance['days'] ) ? (int) $instance['days'] : 3;
		$batch = isset( $instance['batch'] ) ? (int) $instance['batch'] : 0;
		echo '<p><label for="' . esc_attr( $this->get_field_id( 'title' ) ) . '">' . esc_html__( 'Title:', 'rootspersona' ) . '</label>'
			. '<input class="widefat" id="' . esc_attr( $this->get_field_id( 'title' ) ) . '" name="' . esc_attr( $this->get_field_name( 'title' ) ) . '" type="text" value="' . esc_attr( $title ) . '"/></p>';
		echo '<p><label for="' . esc_attr( $this->get_field_id( 'days' ) ) . '">' . esc_html__( 'Days before and after today:', 'rootspersona' ) . '</label> '
			. '<input class="tiny-text" id="' . esc_attr( $this->get_field_id( 'days' ) ) . '" name="' . esc_attr( $this->get_field_name( 'days' ) ) . '" type="number" min="0" max="31" value="' . (int) $days . '"/></p>';
		echo '<p><label for="' . esc_attr( $this->get_field_id( 'batch' ) ) . '">' . esc_html__( 'Tree (Batch Id, 0 = all):', 'rootspersona' ) . '</label> '
			. '<input class="tiny-text" id="' . esc_attr( $this->get_field_id( 'batch' ) ) . '" name="' . esc_attr( $this->get_field_name( 'batch' ) ) . '" type="number" min="0" value="' . (int) $batch . '"/></p>';
		return '';
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title' => sanitize_text_field( isset( $new_instance['title'] ) ? $new_instance['title'] : '' ),
			'days'  => max( 0, min( 31, (int) ( isset( $new_instance['days'] ) ? $new_instance['days'] : 3 ) ) ),
			'batch' => absint( isset( $new_instance['batch'] ) ? $new_instance['batch'] : 0 ),
		);
	}
}
