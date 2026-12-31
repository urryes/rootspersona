<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Suggest a correction": a small form at the end of a persona page where a
 * visitor (usually a relative) writes what is wrong or missing. Suggestions
 * are kept as private posts of the type rootspersona_suggest and listed under
 * Tools → Suggested corrections; the site owner enters them in the family tree
 * program and marks them done. The tree itself is never changed by the form,
 * so the GEDCOM file stays the one place where the tree is kept.
 *
 * Off by default (Settings → RootsPersona → Pages and other). Works without
 * JavaScript and on cached pages: the form posts to admin-post.php, carries a
 * signed time stamp instead of a nonce, and is guarded by a hidden field, a
 * minimum fill-in time and a per-visitor hourly limit.
 */
class Rootspersona_Suggest {

	const POST_TYPE   = 'rootspersona_suggest';
	const ACTION      = 'rootspersona_suggest';
	const MARK_ACTION = 'rootspersona_suggest_mark';
	const STATUS_NEW  = 'rp_new';
	const STATUS_DONE = 'rp_done';
	const MAX_TEXT    = 5000;
	const FILE_LIMIT  = 1048576;
	const PER_HOUR    = 5;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::MARK_ACTION, array( __CLASS__, 'handle_mark' ) );
		add_action( 'admin_post_rp_suggest_download', array( __CLASS__, 'download' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu_count' ), 99 );
		add_action( 'admin_notices', array( __CLASS__, 'list_notice' ) );
	}

	public static function enabled( $options = null ) {
		if ( null === $options ) {
			$options = get_option( 'rootspersona_plugin' );
		}
		return is_array( $options ) && ! empty( $options['suggest_on'] ) && 'false' !== $options['suggest_on'];
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Suggested corrections', 'rootspersona' ),
					'singular_name'      => __( 'Suggested correction', 'rootspersona' ),
					'menu_name'          => __( 'Suggested corrections', 'rootspersona' ),
					'all_items'          => __( 'Suggested corrections', 'rootspersona' ),
					'edit_item'          => __( 'Suggested correction', 'rootspersona' ),
					'search_items'       => __( 'Search suggestions', 'rootspersona' ),
					'not_found'          => __( 'No suggestions yet.', 'rootspersona' ),
					'not_found_in_trash' => __( 'No suggestions in the trash.', 'rootspersona' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'tools.php',
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
				'supports'            => array( 'title', 'editor' ),
				'rewrite'             => false,
				'query_var'           => false,
			)
		);
		register_post_status(
			self::STATUS_NEW,
			array(
				'label'                     => _x( 'New', 'suggested correction', 'rootspersona' ),
				'public'                    => false,
				'protected'                 => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of suggestions. */
				'label_count'               => _n_noop( 'New <span class="count">(%s)</span>', 'New <span class="count">(%s)</span>', 'rootspersona' ),
			)
		);
		register_post_status(
			self::STATUS_DONE,
			array(
				'label'                     => _x( 'Done', 'suggested correction', 'rootspersona' ),
				'public'                    => false,
				'protected'                 => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of suggestions. */
				'label_count'               => _n_noop( 'Done <span class="count">(%s)</span>', 'Done <span class="count">(%s)</span>', 'rootspersona' ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* The form                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * The form block for a persona page, or '' when switched off or the
	 * person is hidden from this visitor.
	 *
	 * @param Rootspersona_Persona $persona
	 * @param array                $options
	 * @param int                  $page_id
	 * @return string
	 */
	public static function html( $persona, $options, $page_id ) {
		if ( ! self::enabled( $options ) || ! $page_id || empty( $persona->id ) ) {
			return '';
		}
		if ( ( isset( $persona->full_name ) && 'Private' === $persona->full_name ) || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		self::enqueue();

		$sent = isset( $_GET['rp_suggest'] ) ? sanitize_key( wp_unslash( $_GET['rp_suggest'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the message to show.
		$time = (string) time();
		$field_id = wp_unique_id( 'rp-suggest-field-' );
		$out  = '<section class="rp-suggest" id="rp-suggest" data-rp-suggest-page="' . esc_attr( (string) (int) $page_id ) . '" data-rp-suggest-person="' . esc_attr( (string) $persona->id ) . '" data-rp-suggest-batch="' . esc_attr( (string) $persona->batch_id ) . '">';
		if ( 'sent' === $sent ) {
			$out .= '<p class="rp-suggest__done" role="status">' . esc_html__( 'Thank you! Your note has been sent to the keeper of the family tree.', 'rootspersona' ) . '</p>';
		} elseif ( '' !== $sent ) {
			$out .= '<p class="rp-suggest__error" role="alert">' . esc_html( self::error_text( $sent ) ) . '</p>';
		}
		$out .= '<details class="rp-suggest__box"' . ( '' !== $sent && 'sent' !== $sent ? ' open' : '' ) . '>'
			. '<summary class="rp-suggest__toggle">' . esc_html__( 'Suggest a correction', 'rootspersona' ) . ' / ' . esc_html__( 'Share a memory', 'rootspersona' ) . '</summary>'
			. '<form class="rp-suggest__form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<p class="rp-suggest__hint">' . esc_html__( 'Choose what to send. A memory may be published after review. Leave personal contact details out of the story.', 'rootspersona' ) . '</p>'
			. '<p><label><input type="checkbox" name="rp_memory" value="1"> ' . esc_html__( 'This is a memory for publication', 'rootspersona' ) . '</label></p>'
			. '<p><label for="' . esc_attr( $field_id ) . '-text">' . esc_html__( 'Correction or memory', 'rootspersona' ) . '</label>'
			. '<textarea id="' . esc_attr( $field_id ) . '-text" name="rp_text" rows="5" maxlength="' . (int) self::MAX_TEXT . '" required></textarea></p>'
			. '<p><label for="' . esc_attr( $field_id ) . '-file">' . esc_html__( 'Optional photo or document (JPEG, PNG or PDF, up to 1 MB)', 'rootspersona' ) . '</label>'
			. '<input id="' . esc_attr( $field_id ) . '-file" type="file" name="rp_file" accept=".jpg,.jpeg,.png,.pdf"/></p>'
			. '<p class="rp-suggest__row"><span><label for="' . esc_attr( $field_id ) . '-name">' . esc_html__( 'Your name', 'rootspersona' ) . '</label>'
			. '<input type="text" id="' . esc_attr( $field_id ) . '-name" name="rp_name" maxlength="100" autocomplete="name"/></span>'
			. '<span><label for="' . esc_attr( $field_id ) . '-contact">' . esc_html__( 'E-mail or phone, for questions', 'rootspersona' ) . '</label>'
			. '<input type="text" id="' . esc_attr( $field_id ) . '-contact" name="rp_contact" maxlength="200" autocomplete="email"/></span></p>'
			. '<p class="rp-suggest__trap" aria-hidden="true"><label>Website <input type="text" name="rp_website" tabindex="-1" autocomplete="off"/></label></p>'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"/>'
			. '<input type="hidden" name="rp_person" value="' . esc_attr( (string) $persona->id ) . '"/>'
			. '<input type="hidden" name="rp_batch" value="' . esc_attr( (string) $persona->batch_id ) . '"/>'
			. '<input type="hidden" name="rp_page" value="' . esc_attr( (string) (int) $page_id ) . '"/>'
			. '<input type="hidden" name="rp_time" value="' . esc_attr( $time ) . '"/>'
			. '<input type="hidden" name="rp_sign" value="' . esc_attr( self::sign( $time, $page_id ) ) . '"/>'
			. '<p class="rp-suggest__privacy">' . esc_html__( 'Your name and contact are seen only by the keeper of the tree; they are not shown on the site.', 'rootspersona' ) . '</p>'
			. '<p><button type="submit" class="rp-suggest__send">' . esc_html__( 'Send', 'rootspersona' ) . '</button></p>'
			. '</form></details></section>';
		return $out;
	}

	private static function enqueue() {
		Rootspersona_Template_Colors::enqueue_palette();
		wp_enqueue_script( 'rootspersona-suggest', plugins_url( 'js/rootspersona-suggest.js', ROOTSPERSONA_PLUGIN_FILE ), array(), defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : null, true );
		wp_enqueue_style(
			'rootspersona-suggest',
			plugins_url( 'css/rootspersona-suggest.css', ROOTSPERSONA_PLUGIN_FILE ),
			array(),
			defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : null
		);
	}

	private static function sign( $time, $page_id ) {
		return substr( wp_hash( 'rootspersona_suggest|' . $time . '|' . (int) $page_id ), 0, 20 );
	}

	private static function error_text( $code ) {
		switch ( $code ) {
			case 'file':
				return __( 'The attachment could not be accepted. Choose a JPEG, PNG or PDF up to 1 MB and send the form again.', 'rootspersona' );
			case 'empty':
				return __( 'Please write what should be corrected or added.', 'rootspersona' );
			case 'limit':
				return __( 'Too many notes from you in the last hour. Please try again later.', 'rootspersona' );
			case 'old':
				return __( 'The page was open for too long. Please reload it and send the note again.', 'rootspersona' );
			default:
				return __( 'The note could not be sent. Please try again.', 'rootspersona' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Receiving                                                           */
	/* ------------------------------------------------------------------ */

	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public form on cacheable pages: a signed time stamp, a hidden field and a rate limit stand in for a nonce.
		$page_id = isset( $_POST['rp_page'] ) ? absint( $_POST['rp_page'] ) : 0;
		$back    = $page_id ? get_permalink( $page_id ) : '';
		if ( ! $back || 'publish' !== get_post_status( $page_id ) || ! self::enabled() ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$fail = function ( $code ) use ( $back ) {
			wp_safe_redirect( add_query_arg( 'rp_suggest', $code, $back ) . '#rp-suggest' );
			exit;
		};

		$time = isset( $_POST['rp_time'] ) ? (string) absint( $_POST['rp_time'] ) : '';
		$sign = isset( $_POST['rp_sign'] ) ? sanitize_text_field( wp_unslash( $_POST['rp_sign'] ) ) : '';
		if ( '' === $time || ! hash_equals( self::sign( $time, $page_id ), $sign ) ) {
			$fail( 'error' );
		}
		$age = time() - (int) $time;
		if ( $age > 30 * DAY_IN_SECONDS ) {
			$fail( 'old' );
		}
		// Robots fill in every field, or send the form a moment after loading it: act as if sent.
		if ( ! empty( $_POST['rp_website'] ) || $age < 3 ) {
			wp_safe_redirect( add_query_arg( 'rp_suggest', 'sent', $back ) . '#rp-suggest' );
			exit;
		}

		$text    = isset( $_POST['rp_text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['rp_text'] ) ) ) : '';
		$name    = isset( $_POST['rp_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['rp_name'] ) ) ) : '';
		$contact = isset( $_POST['rp_contact'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['rp_contact'] ) ) ) : '';
		$memory  = ! empty( $_POST['rp_memory'] );
		$person  = isset( $_POST['rp_person'] ) ? sanitize_text_field( wp_unslash( $_POST['rp_person'] ) ) : '';
		$batch   = isset( $_POST['rp_batch'] ) ? absint( $_POST['rp_batch'] ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $text ) {
			$fail( 'empty' );
		}
		$text    = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_TEXT ) : substr( $text, 0, self::MAX_TEXT );
		$name    = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
		$contact = function_exists( 'mb_substr' ) ? mb_substr( $contact, 0, 200 ) : substr( $contact, 0, 200 );
		$person  = preg_replace( '/[^A-Za-z0-9_\-]/', '', $person );

		// Hourly limit per visitor; the address is kept only as a hash in a transient.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'rp_suggest_' . substr( wp_hash( $ip ), 0, 16 );
		$cnt = (int) get_transient( $key );
		if ( $cnt >= (int) apply_filters( 'rootspersona_suggest_per_hour', self::PER_HOUR ) ) {
			$fail( 'limit' );
		}
		set_transient( $key, $cnt + 1, HOUR_IN_SECONDS );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Signed form checked above; verify upload origin, size, filename and actual file type below.
		$file = isset( $_FILES['rp_file'] ) ? $_FILES['rp_file'] : null;
		$data = '';
		if ( null !== $file && ( ! isset( $file['error'] ) || UPLOAD_ERR_NO_FILE !== $file['error'] ) ) {
			if ( ! isset( $file['error'], $file['tmp_name'], $file['name'] ) || UPLOAD_ERR_OK !== $file['error']
				|| ! is_string( $file['tmp_name'] ) || ! is_string( $file['name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
				$fail( 'file' );
			}
			$data = file_get_contents( $file['tmp_name'], false, null, 0, self::FILE_LIMIT + 1 );
			$filename = sanitize_file_name( $file['name'] );
			if ( ! is_string( $data ) || '' === $data || strlen( $data ) > self::FILE_LIMIT
				|| ! self::valid_file( $file['tmp_name'], $filename, $data ) ) {
				$fail( 'file' );
			}
		}

		$person_name = get_the_title( $page_id );
		$post_id     = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => self::STATUS_NEW,
				'post_title'   => wp_strip_all_tags( $person_name . ( '' !== $person ? ' (' . $person . ')' : '' ) ),
				'post_content' => wp_slash( $text ),
				'post_author'  => get_current_user_id(),
				'meta_input'   => array(
					'_rp_memory'  => $memory ? 1 : 0,
					'_rp_page'    => $page_id,
					'_rp_person'  => $person,
					'_rp_batch'   => $batch,
					'_rp_name'    => $name,
					'_rp_contact' => $contact,
				),
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			$fail( 'error' );
		}
		if ( '' !== $data ) {
			// Private post meta has no public URL and is deleted with its suggestion.
			if ( ! add_post_meta( $post_id, '_rp_file_data', base64_encode( $data ), true )
				|| ! add_post_meta( $post_id, '_rp_file_name', wp_slash( $filename ), true ) ) {
				wp_delete_post( $post_id, true );
				$fail( 'error' );
			}
		}
		self::notify( $post_id, $person_name, $text, $name, $contact, $back );
		wp_safe_redirect( add_query_arg( 'rp_suggest', 'sent', $back ) . '#rp-suggest' );
		exit;
	}

	private static function valid_file( $path, $name, $data ) {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'pdf' === $ext ) {
			return 0 === strpos( $data, '%PDF-' ) && false !== strpos( substr( $data, -1024 ), '%%EOF' );
		}
		$types = array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png' );
		return isset( $types[ $ext ] ) && $types[ $ext ] === wp_get_image_mime( $path );
	}

	public static function download() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'rp_suggest_download_' . $id );
		if ( self::POST_TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_others_pages' ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		$name = get_post_meta( $id, '_rp_file_name', true );
		$data = base64_decode( get_post_meta( $id, '_rp_file_data', true ), true );
		if ( ! $name || ! $data ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: application/octet-stream' );
		header( "Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode( $name ) );
		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary attachment response; HTML escaping would corrupt its bytes.
		exit;
	}

	private static function notify( $post_id, $person_name, $text, $name, $contact, $url ) {
		$to = apply_filters( 'rootspersona_suggest_notify_email', get_option( 'admin_email' ), $post_id );
		if ( empty( $to ) ) {
			return;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: site name, 2: person's name. */
		$subject = sprintf( __( '[%1$s] Suggested correction: %2$s', 'rootspersona' ), $site, $person_name );
		$body    = $text . "\n\n"
			. __( 'Person:', 'rootspersona' ) . ' ' . $person_name . "\n" . $url . "\n\n"
			. __( 'From:', 'rootspersona' ) . ' ' . ( '' !== $name ? $name : '—' ) . ( '' !== $contact ? ', ' . $contact : '' ) . "\n\n"
			. __( 'All suggestions:', 'rootspersona' ) . ' ' . admin_url( 'edit.php?post_type=' . self::POST_TYPE );
		wp_mail( $to, $subject, $body );
	}

	/* ------------------------------------------------------------------ */
	/* The list in the admin                                              */
	/* ------------------------------------------------------------------ */

	public static function columns( $columns ) {
		return array(
			'cb'         => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'      => __( 'Person', 'rootspersona' ),
			'rp_text'    => __( 'Suggestion', 'rootspersona' ),
			'rp_from'    => __( 'From', 'rootspersona' ),
			'rp_status'  => __( 'Status', 'rootspersona' ),
			'date'       => isset( $columns['date'] ) ? $columns['date'] : __( 'Date', 'rootspersona' ),
		);
	}

	public static function column( $column, $post_id ) {
		if ( 'rp_text' === $column ) {
            if ( get_post_meta( $post_id, '_rp_memory', true ) ) echo '<strong>' . esc_html__( 'Family memory', 'rootspersona' ) . '</strong><br>';
			$text = (string) get_post_field( 'post_content', $post_id );
			echo nl2br( esc_html( wp_trim_words( $text, 60, ' …' ) ) );
		} elseif ( 'rp_from' === $column ) {
			$name    = (string) get_post_meta( $post_id, '_rp_name', true );
			$contact = (string) get_post_meta( $post_id, '_rp_contact', true );
			echo esc_html( '' !== $name ? $name : '—' );
			if ( '' !== $contact ) {
				echo '<br/>';
				if ( is_email( $contact ) ) {
					echo '<a href="' . esc_url( 'mailto:' . $contact ) . '">' . esc_html( $contact ) . '</a>';
				} else {
					echo esc_html( $contact );
				}
			}
		} elseif ( 'rp_status' === $column ) {
			echo esc_html( self::STATUS_DONE === get_post_status( $post_id ) ? _x( 'Done', 'suggested correction', 'rootspersona' ) : _x( 'New', 'suggested correction', 'rootspersona' ) );
		}
	}

	public static function row_actions( $actions, $post ) {
		if ( self::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$page_id = (int) get_post_meta( $post->ID, '_rp_page', true );
		$new     = array();
        if ( get_post_meta( $post->ID, '_rp_memory', true ) && current_user_can( 'manage_options' ) && 'trash' !== $post->post_status ) {
            $draft_url = wp_nonce_url( admin_url( 'admin-post.php?action=rp_memory_draft&post=' . $post->ID ), 'rp_memory_' . $post->ID );
            $new['rp_memory'] = '<a href="' . esc_url( $draft_url ) . '">' . esc_html__( 'Review as story draft', 'rootspersona' ) . '</a>';
        }
		if ( $page_id && get_permalink( $page_id ) ) {
			$new['rp_view'] = '<a href="' . esc_url( get_permalink( $page_id ) ) . '">' . esc_html__( 'Open the page', 'rootspersona' ) . '</a>';
		}
		$file = get_post_meta( $post->ID, '_rp_file_name', true );
		if ( $file && current_user_can( 'edit_others_pages' ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=rp_suggest_download&post=' . $post->ID ), 'rp_suggest_download_' . $post->ID );
			$new['rp_file'] = '<a href="' . esc_url( $url ) . '">' . esc_html( $file ) . '</a>';
		}
		$to   = self::STATUS_DONE === $post->post_status ? self::STATUS_NEW : self::STATUS_DONE;
		$link = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::MARK_ACTION . '&post=' . $post->ID . '&to=' . $to ), self::MARK_ACTION . '_' . $post->ID );
		$new['rp_mark'] = '<a href="' . esc_url( $link ) . '">'
			. esc_html( self::STATUS_DONE === $to ? __( 'Mark as entered in the tree', 'rootspersona' ) : __( 'Back to new', 'rootspersona' ) ) . '</a>';
		if ( isset( $actions['trash'] ) ) {
			$new['trash'] = $actions['trash'];
		}
		if ( isset( $actions['untrash'] ) ) {
			$new['untrash'] = $actions['untrash'];
		}
		if ( isset( $actions['delete'] ) ) {
			$new['delete'] = $actions['delete'];
		}
		$edit = get_edit_post_link( $post->ID );
		if ( $edit && 'trash' !== $post->post_status ) {
			$new = array( 'edit' => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Read in full', 'rootspersona' ) . '</a>' ) + $new;
		}
		return $new;
	}

	public static function handle_mark() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( self::MARK_ACTION . '_' . $post_id );
		$to = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : '';
		if ( ! $post_id || self::POST_TYPE !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id )
			|| ! in_array( $to, array( self::STATUS_NEW, self::STATUS_DONE ), true ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'rootspersona' ) );
		}
		wp_update_post( array( 'ID' => $post_id, 'post_status' => $to ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . self::POST_TYPE ) );
		exit;
	}

	/** Number of new suggestions next to the menu item. */
	public static function menu_count() {
		global $submenu;
		if ( empty( $submenu['tools.php'] ) ) {
			return;
		}
		$counts = wp_count_posts( self::POST_TYPE );
		$n      = isset( $counts->{self::STATUS_NEW} ) ? (int) $counts->{self::STATUS_NEW} : 0;
		if ( $n < 1 ) {
			return;
		}
		foreach ( $submenu['tools.php'] as $i => $item ) {
			if ( isset( $item[2] ) && 'edit.php?post_type=' . self::POST_TYPE === $item[2] ) {
				$submenu['tools.php'][ $i ][0] .= ' <span class="awaiting-mod"><span class="pending-count">' . (int) $n . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the count bubble, as core does for comments.
			}
		}
	}

	/** A line above the list on what to do with the suggestions. */
	public static function list_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . self::POST_TYPE !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Notes that visitors sent from the persona pages. Enter what is right in your family tree program, then mark the note as entered; the next GEDCOM upload brings the change to the site.', 'rootspersona' );
		if ( ! self::enabled() ) {
			echo ' <strong>' . esc_html__( 'The form is switched off: Settings → RootsPersona → Pages and other.', 'rootspersona' ) . '</strong>';
		}
		echo '</p></div>';
	}
}
