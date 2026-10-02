<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add function to widgets_init that'll load our widget.
 * @since 0.1
 */
add_action( 'widgets_init', 'rootspersona_load_surname_widgets' );

/**
 * Register our widget.
 *
 * @since 0.1
 */
function rootspersona_load_surname_widgets() {
	register_widget( 'Rootspersona_Surname_Widget' );
}

/**
 * Example Widget class.
 * This class handles everything that needs to be handled with the widget:
 * the settings, form, display, and update.  Nice!
 *
 * @since 0.1
 */
class Rootspersona_Surname_Widget extends WP_Widget {

    function __construct()
    {


        /* Widget settings. */
    $widget_ops = array( 'classname' => 'rpSurnameWidget', 'description' => __('An widget that displays the top X surnames in rootspersona.', 'rootspersona') );

        /* Widget control settings. */
        $control_ops = array( 'width' => 300, 'height' => 350, 'id_base' => 'rootspersona_surname_widget' );

        /* Create the widget. */
    parent::__construct('rootspersona_surname_widget', __('Surname Widget', 'rootspersona'), $widget_ops, $control_ops );

    }

	/**
	 * How to display the widget on the screen.
	 */
	function widget( $args, $instance ) {
        global $wpdb, $before_widget, $before_title, $after_title, $after_widget;
		extract( $args );

		/* Our variables from the widget settings. */
		$title = apply_filters('widget_title', $instance['title'] );
		$cnt = $instance['cnt'];


		/* Before widget (defined by themes). */
		echo wp_kses_post( (string) $before_widget );

		/* Display the widget title if one was input (before and after defined by themes). */
		if ( $title ) {
			echo wp_kses_post( (string) $before_title ) . esc_html( $title ) . wp_kses_post( (string) $after_title );
		}

		/* Display name from widget settings if one was input. */
		if ( $cnt > 0 ) {
            $creds = new Rootspersona_Credentials();
            $creds->set_prefix( $wpdb->prefix );
           $transaction = new Rootspersona_Transaction( $creds, false );
           $rows = Rootspersona_Dao_Factory::get_rp_persona_dao( $creds )
                            ->get_top_x_surnames( $cnt );
           $rCnt = count($rows);
			if($rCnt > 0 ) {

                for ( $idx = 0; $idx < $rCnt; $idx++ ) {
                    $surname = isset( $rows[ $idx ]['surname'] ) ? $rows[ $idx ]['surname'] : '';
                    $cnt_val = isset( $rows[ $idx ]['cnt'] ) ? $rows[ $idx ]['cnt'] : 0;
                    echo '<div style="margin-left:10px;"><a href="'
                        . esc_url( get_home_url( null, '/?s=' . rawurlencode( $surname ) . '&posttype=page&widget=advanced-search-widget-3' ) )
                        . '" rel="nofollow">' . esc_html( $surname ) . '</a> (' . (int) $cnt_val . ')</div>';
                }
            }
            $transaction->close();
        }

		/* After widget (defined by themes). */
		echo wp_kses_post( (string) $after_widget );
	}

	/**
	 * Update the widget settings.
	 */
	function update( $new_instance, $old_instance ) {
		$instance = $old_instance;

		/* Strip tags for title and name to remove HTML (important for text inputs). */
		$instance['title'] = sanitize_text_field( $new_instance['title'] );
		$instance['cnt']   = absint( $new_instance['cnt'] );

		return $instance;
	}

	/**
	 * Displays the widget settings controls on the widget panel.
	 * Make use of the get_field_id() and get_field_name() function
	 * when creating your form elements. This handles the confusing stuff.
	 */
	function form( $instance ) {

		/* Set up some default widget settings. */
    $defaults = array( 'title' => __('Top Surnames', 'rootspersona'), 'cnt' => '10' );
		$instance = wp_parse_args( (array) $instance, $defaults ); ?>

		<!-- Widget Title: Text Input -->
		<p>
    <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'rootspersona' ); ?></label>
			<input id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $instance['title'] ); ?>" style="width:100%;" />
		</p>

		<!-- Your Name: Text Input -->
		<p>
    <label for="<?php echo esc_attr( $this->get_field_id( 'cnt' ) ); ?>"><?php esc_html_e( 'How Many:', 'rootspersona' ); ?></label>
			<input id="<?php echo esc_attr( $this->get_field_id( 'cnt' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'cnt' ) ); ?>" value="<?php echo esc_attr( $instance['cnt'] ); ?>" style="width:100%;" />
		</p>
	<?php
	}
}
