<?php
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function () {
	register_post_type( 'rp_photo_question', array( 'public' => false, 'rewrite' => false, 'supports' => array( 'title' ) ) );
} );

function rootspersona_question_url( $id ) {
	return add_query_arg( array( 'rp_question' => $id, 'key' => wp_hash( 'rp-photo-question:' . $id ) ), home_url( '/' ) );
}

function rootspersona_question_photo_allowed( $id ) {
	return wp_attachment_is_image( $id ) && rootspersona_shared_media_visible( $id );
}

function rootspersona_shared_media_visible( $id ) {
	// Invitations are public bearer links, so explicitly protected files cannot be shared.
	if ( Rootspersona_Private_Media::is_private( $id ) ) { return false; }
	$photo = get_post( $id );
	if ( ! $photo || 'attachment' !== $photo->post_type || ! is_post_publicly_viewable( $photo ) || '' !== $photo->post_password ) {
		return false;
	}
	$private = array_map( 'intval', Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::GUEST ) );
	$tags = get_post_meta( $id, '_rp_photo_tags', true );
	$people = is_array( $tags ) ? array_filter( array_column( $tags, 'person' ) ) : array();
	foreach ( array_unique( $people ) as $person ) {
		if ( ! rootspersona_catalog_visible_person( $person, true ) ) {
			return false;
		}
	}
	$linked = array_filter( array_merge( array( $photo->post_parent ), $people ) );
	foreach ( $linked as $page ) {
		$p = get_post( $page );
		if ( ! $p || ! is_post_publicly_viewable( $p ) || '' !== $p->post_password || 'true' === get_post_meta( $page, 'permissions', true ) || in_array( (int) $page, $private, true ) ) {
			return false;
		}
	}
	return true;
}

add_action( 'add_meta_boxes_attachment', static function ( $photo ) {
	if ( wp_attachment_is_image( $photo->ID ) && current_user_can( 'manage_options' ) ) {
		add_meta_box( 'rp-question', __( 'Ask about this photograph', 'rootspersona' ), 'rootspersona_question_box', 'attachment' );
	}
} );

function rootspersona_question_box( $photo ) {
	wp_nonce_field( 'rp_question_' . $photo->ID, 'rp_question_nonce' );
	if ( rootspersona_question_photo_allowed( $photo->ID ) ) {
		echo '<p>' . esc_html__( 'Share one photograph for seven days. The recipient can answer once without signing in. You review the answer here.', 'rootspersona' ) . '</p>';
		echo '<label>' . esc_html__( 'Question', 'rootspersona' ) . '<input class="widefat" name="rp_question_text" maxlength="400"></label> ';
		echo '<label>' . esc_html__( 'Area', 'rootspersona' ) . ' <select name="rp_question_area"><option value="">' . esc_html__( 'Whole photograph', 'rootspersona' ) . '</option>';
		foreach ( (array) get_post_meta( $photo->ID, '_rp_photo_tags', true ) as $tag ) {
			if ( ! empty( $tag['rect'] ) ) {
				echo '<option value="' . esc_attr( wp_json_encode( $tag['rect'] ) ) . '">' . esc_html( $tag['person'] ? get_the_title( $tag['person'] ) : $tag['label'] ) . '</option>';
			}
		}
		echo '</select></label> <button class="button" name="rp_ask" value="1">' . esc_html__( 'Create question link', 'rootspersona' ) . '</button>';
		echo '<details class="rp-question-region"><summary>' . esc_html__( 'Mark a new area for this question', 'rootspersona' ) . '</summary><p>' . esc_html__( 'Drag on the photograph, or enter left, top, width and height as percentages.', 'rootspersona' ) . '</p>';
		echo '<div style="display:inline-block;position:relative;max-width:100%;touch-action:none">' . wp_get_attachment_image( $photo->ID, 'medium_large', false, array( 'style' => 'display:block;max-width:100%;height:auto', 'draggable' => 'false' ) ) . '<span hidden style="position:absolute;outline:3px solid orange;pointer-events:none"></span></div><p>';
		foreach ( array( __( 'Left', 'rootspersona' ), __( 'Top', 'rootspersona' ), __( 'Width', 'rootspersona' ), __( 'Height', 'rootspersona' ) ) as $label ) {
			echo '<label>' . esc_html( $label ) . ' <input type="number" step="any" min="0" max="100" name="rp_question_rect[]" style="width:5em"></label> ';
		}
		echo '</p></details>';
		wp_enqueue_script( 'rp-question-region', plugins_url( 'js/question-region.js', ROOTSPERSONA_PLUGIN_FILE ), array(), ROOTSPERSONA_VERSION, true );
	} else {
		echo '<p>' . esc_html__( 'This photograph or a linked person has restricted access.', 'rootspersona' ) . '</p>';
	}
	$questions = get_posts( array( 'post_type' => 'rp_photo_question', 'post_status' => 'private', 'post_parent' => $photo->ID, 'posts_per_page' => -1 ) );
	foreach ( $questions as $question ) {
		$id = $question->ID;
		$state = get_post_meta( $id, '_rp_answer', true );
		echo '<p><strong>' . esc_html( $question->post_title ) . '</strong></p>';
		if ( is_array( $state ) ) {
			echo '<p>' . nl2br( esc_html( $state['text'] ) ) . ' — ' . esc_html( $state['name'] ) . '</p>';
			if ( ! get_post_meta( $id, '_rp_used', true ) ) {
				echo '<button class="button" name="rp_caption" value="' . (int) $id . '">' . esc_html__( 'Append to caption', 'rootspersona' ) . '</button> ';
				echo '<button class="button" name="rp_memory" value="' . (int) $id . '">' . esc_html__( 'Save as draft memory', 'rootspersona' ) . '</button>';
			}
		} elseif ( (int) get_post_meta( $id, '_rp_expires', true ) > time() ) {
			echo '<input class="widefat" aria-label="' . esc_attr__( 'Question link', 'rootspersona' ) . '" readonly value="' . esc_url( rootspersona_question_url( $id ) ) . '"> <button class="button" name="rp_revoke" value="' . (int) $id . '">' . esc_html__( 'Close link', 'rootspersona' ) . '</button>';
		} else {
			echo '<p>' . esc_html__( 'Link closed', 'rootspersona' ) . '</p>';
		}
	}
}

add_action( 'edit_attachment', static function ( $photo ) {
	if ( ! isset( $_POST['rp_question_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rp_question_nonce'] ) ), 'rp_question_' . $photo )
		|| ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $photo ) ) {
		return;
	}
	if ( isset( $_POST['rp_ask'] ) ) {
		$text = sanitize_text_field( wp_unslash( $_POST['rp_question_text'] ?? '' ) );
		if ( '' === $text || ! rootspersona_question_photo_allowed( $photo ) ) {
			return;
		}
		$area = sanitize_text_field( wp_unslash( $_POST['rp_question_area'] ?? '' ) );
		$rect = array();
		foreach ( (array) get_post_meta( $photo, '_rp_photo_tags', true ) as $tag ) {
			if ( ! empty( $tag['rect'] ) && wp_json_encode( $tag['rect'] ) === $area ) {
				$rect = $tag['rect'];
			}
		}
		$coords = isset( $_POST['rp_question_rect'] ) && is_array( $_POST['rp_question_rect'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rp_question_rect'] ) ) : array();
		if ( is_array( $coords ) && 4 === count( array_filter( $coords, 'is_numeric' ) ) && 4 === count( $coords ) ) {
			$custom = array_map( static function ( $v ) { return (float) $v / 100; }, array_values( $coords ) );
			if ( min( $custom ) >= 0 && $custom[2] > 0 && $custom[3] > 0 && $custom[0] + $custom[2] <= 1.00001 && $custom[1] + $custom[3] <= 1.00001 ) {
				$rect = $custom;
			}
		}
		wp_insert_post( wp_slash( array( 'post_type' => 'rp_photo_question', 'post_status' => 'private', 'post_parent' => $photo, 'post_title' => $text,
			'meta_input' => array( '_rp_answer' => 'open', '_rp_expires' => time() + WEEK_IN_SECONDS, '_rp_rect' => $rect ) ) ) );
		return;
	}
	foreach ( array( 'rp_revoke', 'rp_caption', 'rp_memory' ) as $action ) {
		if ( empty( $_POST[ $action ] ) ) {
			continue;
		}
		$id = absint( $_POST[ $action ] );
		$q = get_post( $id );
		if ( ! $q || 'rp_photo_question' !== $q->post_type || (int) $q->post_parent !== $photo ) {
			return;
		}
		if ( 'rp_revoke' === $action ) {
			update_post_meta( $id, '_rp_answer', 'closed', 'open' );
			update_post_meta( $id, '_rp_expires', 0 );
			return;
		}
		$answer = get_post_meta( $id, '_rp_answer', true );
		if ( ! is_array( $answer ) || get_post_meta( $id, '_rp_used', true ) ) {
			return;
		}
		$text = $answer['text'] . ( $answer['name'] ? "\n— " . $answer['name'] : '' );
		if ( 'rp_caption' === $action ) {
			// Updating the attachment fires edit_attachment again.
			unset( $_POST['rp_caption'] );
			$saved = wp_update_post( wp_slash( array( 'ID' => $photo, 'post_excerpt' => trim( get_post_field( 'post_excerpt', $photo, 'raw' ) . "\n" . $text ) ) ) );
			if ( $saved ) {
				update_post_meta( $id, '_rp_used', 1 );
			}
		} elseif ( current_user_can( 'edit_posts' ) ) {
			$saved = wp_update_post( wp_slash( array( 'ID' => $id, 'post_type' => 'post', 'post_status' => 'draft', 'post_content' => $text, 'post_parent' => 0 ) ) );
			if ( $saved ) {
				update_post_meta( $id, '_thumbnail_id', $photo );
				$rect = get_post_meta( $id, '_rp_rect', true );
				$tags = get_post_meta( $photo, '_rp_photo_tags', true );
				foreach ( is_array( $tags ) ? $tags : array() as $tag ) {
					if ( ! empty( $tag['person'] ) && ( ( $rect && $tag['rect'] === $rect ) || ( ! $rect && 1 === count( $tags ) ) ) ) {
						add_post_meta( $id, '_rp_story_mentions', (int) $tag['person'], true );
					}
				}
			}
		}
		return;
	}
}, 30 );

add_action( 'template_redirect', static function () {
	if ( ! isset( $_GET['rp_question'] ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public expiring invitation; reads are authorized by its keyed URL, POST answers verify a separate nonce below.
	$id = absint( $_GET['rp_question'] );
	$key = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) );
	$q = get_post( $id );
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( ! $q || 'rp_photo_question' !== $q->post_type || 'private' !== $q->post_status || ! hash_equals( wp_hash( 'rp-photo-question:' . $id ), $key )
		|| (int) get_post_meta( $id, '_rp_expires', true ) <= time() || 'open' !== get_post_meta( $id, '_rp_answer', true ) || ! rootspersona_question_photo_allowed( $q->post_parent ) ) {
		wp_die( esc_html__( 'This question link is closed.', 'rootspersona' ), '', array( 'response' => 404 ) );
	}
	if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
		check_admin_referer( 'rp_answer_' . $id );
		$answer = sanitize_textarea_field( wp_unslash( $_POST['answer'] ?? '' ) );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		if ( '' === $answer || strlen( $answer ) > 24000 || strlen( $name ) > 500 ) {
			wp_die( esc_html__( 'Please enter a shorter, nonempty answer.', 'rootspersona' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$ok = update_post_meta( $id, '_rp_answer', wp_slash( array( 'text' => $answer, 'name' => $name ) ), 'open' );
		wp_die( $ok ? esc_html__( 'Thank you. Your answer is awaiting review.', 'rootspersona' ) : esc_html__( 'This question link is closed.', 'rootspersona' ), '', array( 'response' => $ok ? 200 : 409 ) );
	}
	if ( isset( $_GET['image'] ) ) {
		$original = get_attached_file( $q->post_parent );
		$medium = image_get_intermediate_size( $q->post_parent, 'large' );
		$path = $medium && $original ? path_join( dirname( $original ), basename( $medium['file'] ) ) : $original;
		$mime = $path && is_readable( $path ) ? wp_get_image_mime( $path ) : false;
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ), true ) ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream a validated local image after the invitation and public-media visibility checks.
		readfile( $path );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: text/html; charset=UTF-8' );
	$url = rootspersona_question_url( $id );
	$rect = get_post_meta( $id, '_rp_rect', true );
	?>
	<!doctype html><html <?php language_attributes(); ?>><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
	<title><?php echo esc_html( $q->post_title ); ?></title>
	<style>body{max-width:48rem;margin:auto;padding:1rem;font:1.1rem/1.5 system-ui}figure{position:relative;margin:0;width:fit-content}img{display:block;max-width:100%;height:auto}.region{position:absolute;outline:3px solid orange;box-shadow:0 0 0 1px black}label{display:block;margin:1em 0}textarea,input,button{box-sizing:border-box;font:inherit;padding:.45em;max-width:100%}textarea{width:100%}</style>
	<h1><?php echo esc_html( $q->post_title ); ?></h1><figure><img alt="<?php esc_attr_e( 'Family photograph', 'rootspersona' ); ?>" src="<?php echo esc_url( add_query_arg( 'image', 1, $url ) ); ?>">
	<?php if ( is_array( $rect ) && 4 === count( $rect ) ) {
		$coords = array_map( 'floatval', array_values( $rect ) );
		$style = sprintf( 'left:%.4F%%;top:%.4F%%;width:%.4F%%;height:%.4F%%', 100 * $coords[0], 100 * $coords[1], 100 * $coords[2], 100 * $coords[3] );
		echo '<span class="region" style="' . esc_attr( $style ) . '"></span>';
	} ?></figure><form method="post" action="<?php echo esc_url( $url ); ?>"><?php wp_nonce_field( 'rp_answer_' . $id, '_wpnonce', false ); ?>
	<label><?php esc_html_e( 'Your name (optional)', 'rootspersona' ); ?> <input name="name" maxlength="100"></label>
	<label><?php esc_html_e( 'Your recollection', 'rootspersona' ); ?><textarea name="answer" required rows="5" maxlength="5000"></textarea></label>
	<button><?php esc_html_e( 'Send answer', 'rootspersona' ); ?></button></form></html>
	<?php
	exit;
}, 0 );
