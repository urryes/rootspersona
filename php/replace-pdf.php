<?php
/** Replace the local original of an existing PDF from the Edit Media screen. */
defined( 'ABSPATH' ) || exit;

add_filter( 'attachment_fields_to_edit', static function ( $fields, $post ) {
    if ( ! Rootspersona_Private_Media::is_private( $post->ID ) && 'application/pdf' === $post->post_mime_type && current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $post->ID ) ) {
        $fields['rp_replace_pdf'] = array(
            'label' => 'PDF',
            'input' => 'html',
            'html'  => '<a target="_blank" rel="noopener" href="' . esc_url( get_edit_post_link( $post->ID, 'raw' ) . '#rp-replace-pdf' ) . '">' . esc_html__( 'Replace file', 'rootspersona' ) . '</a>',
            'show_in_edit' => false,
        );
    }
    return $fields;
}, 10, 2 );

add_action( 'post_edit_form_tag', static function ( $post ) {
    if ( 'attachment' === $post->post_type && 'application/pdf' === $post->post_mime_type ) {
        echo ' enctype="multipart/form-data"';
    }
} );

add_action( 'add_meta_boxes_attachment', static function ( $post ) {
    if ( Rootspersona_Private_Media::is_private( $post->ID ) || 'application/pdf' !== $post->post_mime_type || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
        return;
    }
    add_meta_box( 'rp-replace-pdf', __( 'Replace file', 'rootspersona' ), static function ( $file ) {
        wp_nonce_field( 'rp_replace_pdf_' . $file->ID, 'rp_replace_pdf_nonce', false );
        ?>
        <p><label for="rp-replacement-pdf"><?php esc_html_e( 'Choose a new PDF, then click Update. The file URL, caption and links to people will be preserved.', 'rootspersona' ); ?></label></p>
        <input type="file" id="rp-replacement-pdf" name="rp_replacement_pdf" accept="application/pdf,.pdf">
        <?php
    }, 'attachment', 'normal' );
} );

add_action( 'edit_attachment', static function ( $id ) {
    if ( ! isset( $_FILES['rp_replacement_pdf']['error'] ) || UPLOAD_ERR_NO_FILE === $_FILES['rp_replacement_pdf']['error'] ) {
        return;
    }
    check_admin_referer( 'rp_replace_pdf_' . $id, 'rp_replace_pdf_nonce' );
    if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) || 'application/pdf' !== get_post_mime_type( $id ) ) {
        wp_die( esc_html__( 'You cannot replace this file.', 'rootspersona' ), '', array( 'response' => 403 ) );
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the original PHP upload before passing it to the core upload handler.
    $result = rootspersona_replace_pdf( $id, $_FILES['rp_replacement_pdf'] );
    if ( is_wp_error( $result ) ) {
        wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
    }
} );

function rootspersona_replace_pdf( $id, $upload ) {
    if ( Rootspersona_Private_Media::is_private( $id ) ) return new WP_Error( 'rp_private_file_edit', __( 'File replacement and image cropping are unavailable while this material is private.', 'rootspersona' ) );
    $error = new WP_Error( 'pdf_upload', __( 'Choose a valid PDF within the upload size limit.', 'rootspersona' ) );
    if ( UPLOAD_ERR_OK !== $upload['error'] || ! is_uploaded_file( $upload['tmp_name'] ) || $upload['size'] > wp_max_upload_size() ) {
        return $error;
    }
    $type = wp_check_filetype( $upload['name'], get_allowed_mime_types() );
    if ( 'application/pdf' !== $type['type'] || '%PDF-' !== file_get_contents( $upload['tmp_name'], false, null, 0, 5 ) ) {
        return $error;
    }
    $uploads = wp_get_upload_dir();
    $path = get_attached_file( $id );
    $base = realpath( $uploads['basedir'] );
    $original = $path && ! wp_is_stream( $path ) ? realpath( $path ) : false;
    $unavailable = new WP_Error( 'pdf_storage', __( 'This PDF could not be replaced in the local Media Library. The original file is unchanged.', 'rootspersona' ) );
    if ( ! $base || ! $original || ! is_file( $original ) || is_link( $path ) || 'pdf' !== strtolower( pathinfo( $original, PATHINFO_EXTENSION ) )
        || 0 !== strpos( wp_normalize_path( $original ), trailingslashit( wp_normalize_path( $base ) ) ) ) {
        return $unavailable;
    }
    // Imported or duplicated attachment records can share a physical original.
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify current file ownership, including trashed attachments, before overwriting the original.
    $shared = $wpdb->get_var( $wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d LIMIT 1",
        get_post_meta( $id, '_wp_attached_file', true ), $id
    ) );
    if ( $shared || $wpdb->last_error ) {
        return $unavailable;
    }
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    $lock = 'rootspersona_replace_pdf_' . $id;
    if ( ! WP_Upgrader::create_lock( $lock ) ) {
        return new WP_Error( 'pdf_busy', __( 'This PDF is being replaced. Please try again shortly.', 'rootspersona' ) );
    }
    try {
        // Stage in the original directory so the rename does not cross filesystems.
        $directory = dirname( $original );
        $stage_directory = static function ( $values ) use ( $directory, $base ) {
            $values['subdir'] = substr( wp_normalize_path( $directory ), strlen( wp_normalize_path( $base ) ) );
            $values['path'] = $directory;
            $values['url'] = $values['baseurl'] . $values['subdir'];
            return $values;
        };
        $upload['name'] = 'rp-' . wp_generate_uuid4() . '.pdf';
        add_filter( 'upload_dir', $stage_directory, PHP_INT_MAX );
        try {
            $staged = wp_handle_upload( $upload, array( 'test_form' => false, 'mimes' => array( 'pdf' => 'application/pdf' ) ) );
        } finally {
            remove_filter( 'upload_dir', $stage_directory, PHP_INT_MAX );
        }
        if ( isset( $staged['error'] ) ) {
            return new WP_Error( 'pdf_upload', $staged['error'] );
        }
        $temp = $staged['file'];
        if ( realpath( dirname( $temp ) ) !== $directory || ! is_file( $temp ) ) {
            return $unavailable;
        }
        $old = wp_get_attachment_metadata( $id, true );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same-directory atomic replacement. WP_Filesystem::move can delete the destination or fall back to copying.
        if ( ! rename( $temp, $original ) ) {
            wp_delete_file_from_directory( $temp, $directory );
            return $unavailable;
        }
        clearstatcache( true, $original );
        // Discard the old preview references even if the image backend cannot render the new PDF.
        $meta = is_array( $old ) ? $old : array();
        unset( $meta['sizes'] );
        $meta['filesize'] = wp_filesize( $original );
        wp_update_attachment_metadata( $id, $meta );
        $new = wp_generate_attachment_metadata( $id, $original );
        wp_update_attachment_metadata( $id, array_merge( $meta, $new ) );
        $new_files = wp_list_pluck( $new['sizes'] ?? array(), 'file' );
        $prefix = pathinfo( $original, PATHINFO_FILENAME ) . '-pdf';
        foreach ( wp_list_pluck( $old['sizes'] ?? array(), 'file' ) as $preview ) {
            if ( ! in_array( $preview, $new_files, true ) && basename( $preview ) === $preview
                && preg_match( '/^' . preg_quote( $prefix, '/' ) . '(?:-[0-9]+)*(?:-[0-9]+x[0-9]+)?\.jpg$/iD', $preview ) ) {
                wp_delete_file_from_directory( $directory . '/' . $preview, $directory );
            }
        }
        return true;
    } finally {
        WP_Upgrader::release_lock( $lock );
    }
}
