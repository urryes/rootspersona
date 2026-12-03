<?php
defined( 'ABSPATH' ) || exit;

class Rootspersona_Batch_Removal {
	private static function batches() {
		global $wpdb;
		// Header-only trees and trees containing only sources can also be removed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Removal requires current mappings from the plugin's own tables.
		return array_map( 'intval', $wpdb->get_col( "SELECT batch_id FROM {$wpdb->prefix}rootspersona_header UNION SELECT batch_id FROM {$wpdb->prefix}rootspersona_indi UNION SELECT batch_id FROM {$wpdb->prefix}rootspersona_fam UNION SELECT batch_id FROM {$wpdb->prefix}rootspersona_source ORDER BY batch_id" ) );
	}

	private static function selection( $id ) {
		if ( ! is_string( $id ) || ! ctype_digit( $id ) || ! in_array( (int) $id, self::batches(), true ) ) {
			return null;
		}
		return (int) $id;
	}

	private static function inventory( $batch ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Removal requires current mappings from the plugin's own tables.
		$refs = $wpdb->get_results(
			"SELECT wp_page_id AS page, batch_id FROM {$wpdb->prefix}rootspersona_indi WHERE wp_page_id > 0 UNION SELECT wp_page_id, batch_id FROM {$wpdb->prefix}rootspersona_source WHERE wp_page_id > 0"
			. ' ORDER BY page, batch_id', ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( esc_html__( 'Could not read the tree.', 'rootspersona' ) );
		}
		$pages = array();
		$other = array();
		foreach ( $refs as $ref ) {
			if ( (int) $ref['batch_id'] === $batch ) {
				$pages[] = (int) $ref['page'];
			} else {
				$other[] = (int) $ref['page'];
			}
		}
		if ( array_intersect( $pages, $other ) ) {
			throw new RuntimeException( esc_html__( 'A page belongs to several trees. Resolve its links before removal.', 'rootspersona' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Removal requires current mappings from the plugin's own tables.
		$people = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id=%d", $batch ) );
		return array( 'people' => (int) $people, 'pages' => $pages );
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$url = admin_url( 'tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=delete' );
		$html = '<h2>' . esc_html__( 'Remove a tree or its pages', 'rootspersona' ) . '</h2>';
		$notice_key = 'rootspersona_remove_notice_' . get_current_user_id();
		$notice = get_transient( $notice_key );
		if ( is_string( $notice ) ) {
			$html .= '<div class="notice notice-success"><p>' . esc_html( $notice ) . '</p></div>';
			delete_transient( $notice_key );
		}
		$html .= '<ul>';
		foreach ( self::batches() as $id ) {
			$html .= '<li><a href="' . esc_url( wp_nonce_url( add_query_arg( 'rp_remove_batch', $id, $url ), 'rootspersona_utility_action' ) ) . '">' . esc_html__( 'Batch', 'rootspersona' ) . ' ' . $id . '</a></li>';
		}
		$html .= '</ul>';
		check_admin_referer( 'rootspersona_utility_action' );
		$batch = self::selection( filter_input( INPUT_GET, 'rp_remove_batch', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[0-9]+$/D' ) ) ) );
		if ( null === $batch ) {
			return $html;
		}
		try {
			$plan = self::inventory( $batch );
		} catch ( RuntimeException $error ) {
			return $html . '<div class="notice notice-error"><p>' . esc_html( $error->getMessage() ) . '</p></div>';
		}
		/* translators: 1: batch ID, 2: people, 3: linked pages. */
		$html .= '<p><strong>' . esc_html( sprintf( __( 'Batch %1$d: %2$d people, %3$d linked pages.', 'rootspersona' ), $batch, $plan['people'], count( $plan['pages'] ) ) ) . '</strong></p>';
		$mode = $plan['pages'] ? 'pages' : 'data';
		$label = $plan['pages'] ? __( 'Remove linked pages and keep genealogy records', 'rootspersona' ) : __( 'Permanently delete genealogy records in this batch', 'rootspersona' );
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="rootspersona_remove_batch"><input type="hidden" name="mode" value="' . $mode . '"><input type="hidden" name="rp_remove_batch" value="' . $batch . '">'
			. wp_nonce_field( self::action( $batch, $mode, $plan ), '_wpnonce', false, false )
			. '<label>' . esc_html__( 'Type the batch number to confirm', 'rootspersona' ) . ' <input name="confirm_batch" type="text"></label> <input type="submit" class="button" value="' . esc_attr( $label ) . '"></form>';
		return $html;
	}

	private static function action( $batch, $mode, $plan ) {
		return 'rp_remove_' . $batch . '_' . $mode . '_' . md5( wp_json_encode( $plan ) );
	}

	public static function submit() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Access denied.', 'rootspersona' ), '', array( 'response' => 403 ) );
		}
		$digits = array( 'options' => array( 'regexp' => '/^[0-9]+$/D' ) );
		$batch = self::selection( filter_input( INPUT_POST, 'rp_remove_batch', FILTER_VALIDATE_REGEXP, $digits ) );
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( null === $batch || (string) $batch !== filter_input( INPUT_POST, 'confirm_batch', FILTER_VALIDATE_REGEXP, $digits ) ) {
			wp_die( esc_html__( 'Check the batch number.', 'rootspersona' ) );
		}
		try {
			$plan = self::inventory( $batch );
		} catch ( RuntimeException $error ) {
			wp_die( esc_html( $error->getMessage() ) );
		}
		check_admin_referer( self::action( $batch, $mode, $plan ) );
		if ( 'pages' === $mode && $plan['pages'] ) {
			$removed = 0;
			foreach ( $plan['pages'] as $id ) {
				$post = get_post( $id );
				if ( ! $post || 'trash' === $post->post_status ) {
					continue;
				}
				if ( ! current_user_can( 'delete_post', $id ) || ! wp_trash_post( $id ) ) {
					wp_die( esc_html__( 'Page removal stopped. Review the tree before continuing.', 'rootspersona' ) );
				}
				++$removed;
			}
			Rootspersona_Dao_Factory::get_rp_indi_dao()->unlink_all_pages( $batch );
			Rootspersona_Dao_Factory::get_rp_source_dao()->unlink_all_pages( $batch );
			/* translators: %s: batch number. */
			$notice = $removed . ' ' . sprintf( __( 'pages deleted from batchId %s', 'rootspersona' ), $batch );
		} elseif ( 'data' === $mode && ! $plan['pages'] ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction boundary for deletion across genealogy tables.
			$wpdb->query( 'START TRANSACTION' );
			try {
				Rootspersona_Dao_Factory::get_rp_persona_dao()->delete_all( $batch );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction boundary for deletion across genealogy tables.
				$wpdb->query( 'COMMIT' );
				/* translators: %s: batch number. */
				$notice = sprintf( __( 'Data deleted for batchId %s.', 'rootspersona' ), $batch );
			} catch ( Throwable $error ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction boundary for deletion across genealogy tables.
				$wpdb->query( 'ROLLBACK' );
				throw $error;
			}
		} else {
			wp_die( esc_html__( 'Check the batch number.', 'rootspersona' ) );
		}
		set_transient( 'rootspersona_remove_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
		Rootspersona_Search_Index::mark_dirty();
		wp_safe_redirect( add_query_arg( '_wpnonce', wp_create_nonce( 'rootspersona_utility_action' ), admin_url( 'tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=delete&rp_remove_batch=' . $batch ) ) );
		exit;
	}
}
add_action( 'admin_post_rootspersona_remove_batch', array( 'Rootspersona_Batch_Removal', 'submit' ) );
