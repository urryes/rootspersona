<?php
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function () {
	register_post_type( 'rp_connection', array( 'public' => false, 'rewrite' => false, 'supports' => array( 'title' ) ) );
} );

function rootspersona_connections( $page, $incoming = false ) {
	$args = array( 'post_type' => 'rp_connection', 'post_status' => 'private', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' );
	if ( $incoming ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Reverse connections are stored under this indexed key; an incoming relationship is not represented by post_parent.
		$args['meta_key'] = '_rp_peer';
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact peer-page match is required to show the connection on both pages.
		$args['meta_value'] = (int) $page;
	} else {
		$args['post_parent'] = $page;
	}
	return get_posts( $args );
}

add_action( 'add_meta_boxes', static function ( $type, $post ) {
	if ( ! in_array( $type, array( 'page', 'rp_persona' ), true ) ) { return; }
	if ( ! rootspersona_archive_person_for_page( $post->ID ) || ! current_user_can( 'edit_pages' ) ) {
		return;
	}
	add_meta_box( 'rp-connections', __( 'People in this person’s life', 'rootspersona' ), 'rootspersona_connection_editor', $type );
	wp_enqueue_media();
	wp_enqueue_script( 'rp-connections', plugins_url( 'js/social-connections.js', ROOTSPERSONA_PLUGIN_FILE ), array(), ROOTSPERSONA_VERSION, true );
}, 10, 2 );

function rootspersona_connection_editor( $post ) {
	wp_nonce_field( 'rp_connections_' . $post->ID, 'rp_connections_nonce' );
	echo '<p>' . esc_html__( 'Describe a shared connection, such as classmates or fellow soldiers. Select a person to show it on both pages, or enter a name for someone without a page. Save the page to apply changes.', 'rootspersona' ) . '</p>';
	$records = rootspersona_connections( $post->ID );
	$records[] = null;
	echo '<div id="rp-social-editor" data-lookup="' . esc_url( rootspersona_story_lookup_url() ) . '">';
	foreach ( $records as $record ) {
		$id = $record ? $record->ID : 0;
		$peer = $id ? (int) get_post_meta( $id, '_rp_peer', true ) : 0;
		$media = $id ? (int) get_post_meta( $id, '_rp_evidence', true ) : 0;
		$prefix = 'rp_connection[' . $id . ']';
		echo '<fieldset><legend><strong>' . esc_html( $record ? $record->post_title : __( 'Add a connection', 'rootspersona' ) ) . '</strong></legend>';
		echo '<label>' . esc_html__( 'Name', 'rootspersona' ) . ' <input class="rp-peer-name" autocomplete="off" name="' . esc_attr( $prefix . '[name]' ) . '" value="' . esc_attr( $peer ? get_the_title( $peer ) : ( $record->post_title ?? '' ) ) . '"></label> ';
		echo '<input type="hidden" class="rp-peer" name="' . esc_attr( $prefix . '[peer]' ) . '" value="' . (int) $peer . '"><span class="rp-peer-results"></span>';
		echo '<label>' . esc_html__( 'Connection', 'rootspersona' ) . ' <input name="' . esc_attr( $prefix . '[label]' ) . '" value="' . esc_attr( $record->post_content ?? '' ) . '"></label> ';
		echo '<input type="hidden" class="rp-evidence" name="' . esc_attr( $prefix . '[evidence]' ) . '" value="' . (int) $media . '"><button type="button" class="button rp-media">' . esc_html__( 'Choose photograph or document', 'rootspersona' ) . '</button> <span class="rp-media-name">' . esc_html( $media ? get_the_title( $media ) : '' ) . '</span> <button type="button" class="button-link rp-media-clear">' . esc_html__( 'Clear', 'rootspersona' ) . '</button> ';
		if ( $record ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $prefix . '[remove]' ) . '" value="1"> ' . esc_html__( 'Remove connection', 'rootspersona' ) . '</label>';
		}
		echo '</fieldset><hr>';
	}
	echo '</div>';
	foreach ( rootspersona_connections( $post->ID, true ) as $record ) {
		if ( current_user_can( 'edit_post', $record->post_parent ) ) {
			echo '<p><a href="' . esc_url( get_edit_post_link( $record->post_parent ) . '#rp-connections' ) . '">' . esc_html( get_the_title( $record->post_parent ) ) . '</a> — ' . esc_html( $record->post_content ) . '</p>';
		}
	}
}

add_action( 'save_post', static function ( $page ) {
	if ( ! in_array( get_post_type( $page ), array( 'page', 'rp_persona' ), true ) ) { return; }
	if ( ! isset( $_POST['rp_connections_nonce'], $_POST['rp_connection'] ) || ! is_array( $_POST['rp_connection'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rp_connections_nonce'] ) ), 'rp_connections_' . $page )
		|| ! current_user_can( 'edit_post', $page ) || ! current_user_can( 'edit_pages' ) || ! rootspersona_archive_person_for_page( $page ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate each record and sanitize individual fields below after nonce and capability checks.
	foreach ( wp_unslash( $_POST['rp_connection'] ) as $id => $row ) {
		if ( ! ctype_digit( (string) $id ) || ! is_array( $row ) ) {
			continue;
		}
		$old = $id ? get_post( $id ) : null;
		if ( $id && ( ! $old || 'rp_connection' !== $old->post_type || (int) $old->post_parent !== $page ) ) {
			continue;
		}
		if ( $old && ! empty( $row['remove'] ) ) {
			wp_trash_post( $old->ID );
			continue;
		}
		$peer = absint( $row['peer'] ?? 0 );
		$name = sanitize_text_field( $row['name'] ?? '' );
		$label = sanitize_text_field( $row['label'] ?? '' );
		$media = absint( $row['evidence'] ?? 0 );
		if ( '' === $label || '' === $name || $peer === $page || ( $peer && ( ! current_user_can( 'edit_post', $peer ) || ! rootspersona_archive_person_for_page( $peer ) ) )
			|| ( $media && ( 'attachment' !== get_post_type( $media ) || ! current_user_can( 'edit_post', $media ) ) ) ) {
			continue;
		}
		wp_insert_post( wp_slash( array( 'ID' => (int) $id, 'post_type' => 'rp_connection', 'post_status' => 'private', 'post_parent' => $page, 'post_title' => $name, 'post_content' => $label,
			'meta_input' => array( '_rp_peer' => $peer, '_rp_evidence' => $media ) ) ) );
	}
} );

add_filter( 'the_content', static function ( $content ) {
	if ( ! is_singular( array( 'page', 'rp_persona' ) ) || ! in_the_loop() || ! is_main_query() || post_password_required() ) {
		return $content;
	}
	$page = get_the_ID();
	if ( ! rootspersona_archive_person_for_page( $page ) || ! rootspersona_catalog_visible_person( $page ) ) {
		return $content;
	}
	$rows = '';
	foreach ( array_merge( rootspersona_connections( $page ), rootspersona_connections( $page, true ) ) as $record ) {
		$peer = (int) $record->post_parent === $page ? (int) get_post_meta( $record->ID, '_rp_peer', true ) : (int) $record->post_parent;
		if ( $peer && ! rootspersona_catalog_visible_person( $peer ) ) {
			continue;
		}
		$name = $peer ? '<a href="' . esc_url( get_permalink( $peer ) ) . '">' . esc_html( get_the_title( $peer ) ) . '</a>' : esc_html( $record->post_title );
		$media = (int) get_post_meta( $record->ID, '_rp_evidence', true );
		$source = $media && rootspersona_shared_media_visible( $media ) ? ' · <a href="' . esc_url( wp_get_attachment_url( $media ) ) . '">' . esc_html( get_the_title( $media ) ) . '</a>' : '';
		$rows .= '<li>' . $name . ' — ' . esc_html( $record->post_content ) . $source . '</li>';
	}
	return $rows ? $content . '<section class="rp-related"><h3>' . esc_html__( 'People in this person’s life', 'rootspersona' ) . '</h3><ul>' . $rows . '</ul></section>' : $content;
}, 98 );
