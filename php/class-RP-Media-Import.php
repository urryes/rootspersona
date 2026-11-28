<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Photos named in the GEDCOM file (OBJE): the file points to the author's
 * computer ("f:\Family\Photos\Ivanov Ivan.jpg"), which the site cannot reach.
 * The author picks the photo folder once on Tools → Upload photos; the browser
 * sends only the files the tree refers to, one at a time. Each goes to the
 * media library and onto the persona pages of the people it belongs to:
 * the person's own first photo becomes the portrait (unless the page already
 * has one), other photos — of events, families — join the gallery.
 *
 * Photos are written into the page shortcode (picfile1 = portrait,
 * picfile2… = gallery), where every template and the edit form read them.
 */
class Rootspersona_Media_Import {

	const UPLOAD = 'rootspersona_media_upload';

	/** Files WordPress can show as images. */
	const IMAGE_EXT = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp' );

	/** Pictures found on a page under another name while placing (see same_picture()). */
	private static $same_as = array();

	public static function init() {
		add_action( 'wp_ajax_' . self::UPLOAD, array( __CLASS__, 'ajax_upload' ) );
	}

	/* ------------------------------------------------------------------ */
	/* What the tree refers to                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Matching key of a file reference: its name, in lower case.
	 *
	 * @param string $ref Path (Windows or Unix) or web address.
	 * @return string
	 */
	public static function key( $ref ) {
		$ref   = preg_replace( '/[?#].*$/', '', trim( (string) $ref ) );
		$parts = preg_split( '#[\\\\/]#', $ref );
		$name  = trim( (string) end( $parts ) );
		if ( class_exists( 'Normalizer' ) ) {
			$name = Normalizer::normalize( $name, Normalizer::FORM_C );
		}
		return mb_strtolower( $name );
	}

	/**
	 * Looser key for files renamed a little since the tree was made: "[1]" left
	 * by a browser download, ё/е, spaces, hyphens, underscores and brackets ignored.
	 *
	 * @param string $ref
	 * @return string
	 */
	public static function loose( $ref ) {
		$k = str_replace( 'ё', 'е', self::key( $ref ) );
		$k = preg_replace( '/\[\d+\](?=\.[^.]+$)/u', '', $k );
		return preg_replace( '/[\s\-_()\[\]]+/u', '', $k );
	}

	private static function is_image( $ref ) {
		return in_array( strtolower( pathinfo( self::key( $ref ), PATHINFO_EXTENSION ) ), self::IMAGE_EXT, true );
	}

	private static function is_web( $ref ) {
		return (bool) preg_match( '#^https?://#i', trim( (string) $ref ) );
	}

	private static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'rootspersona_' . $name;
	}

	/**
	 * Media files linked to people, events or families of a batch.
	 *
	 * @param int $batch
	 * @return array[]
	 */
	private static function files( $batch ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT mf.media_id, mf.seq_nbr, mf.file_ref, mf.title, mf.wp_attachment_id FROM {$wpdb->prefix}rootspersona_media_file mf WHERE mf.batch_id = %d AND EXISTS (SELECT 1 FROM {$wpdb->prefix}rootspersona_media_link ml WHERE ml.batch_id = mf.batch_id AND ml.media_id = mf.media_id AND ml.owner_type IN ('I','E','F')) ORDER BY mf.media_id, mf.seq_nbr", $batch ), ARRAY_A );
	}

	private static function uploaded( $row ) {
		$id = (int) $row['wp_attachment_id'];
		return $id > 0 && 'attachment' === get_post_type( $id );
	}

	/**
	 * What the photo page needs to know.
	 *
	 * @param int $batch
	 * @return array {keys: key => {name, done}, images, other, web, done}
	 */
	public static function summary( $batch ) {
		$out = array(
			'keys'   => array(),
			'images' => 0,
			'other'  => 0,
			'web'    => 0,
			'done'   => 0,
		);
		foreach ( self::files( $batch ) as $row ) {
			if ( self::is_web( $row['file_ref'] ) ) {
				$out['web']++;
				continue;
			}
			if ( ! self::is_image( $row['file_ref'] ) ) {
				$out['other']++;
				continue;
			}
			$key = self::key( $row['file_ref'] );
			if ( '' === $key ) {
				continue;
			}
			if ( ! isset( $out['keys'][ $key ] ) ) {
				$parts = preg_split( '#[\\\\/]#', trim( $row['file_ref'] ) );
				$out['keys'][ $key ] = array(
					'name' => (string) end( $parts ),
					'done' => false,
				);
				$out['images']++;
			}
			if ( self::uploaded( $row ) && ! $out['keys'][ $key ]['done'] ) {
				$out['keys'][ $key ]['done'] = true;
				$out['done']++;
			}
		}
		return $out;
	}

	/**
	 * How many photos of a batch are still to be uploaded (for the notice after an import).
	 *
	 * @param int $batch
	 * @return int
	 */
	public static function pending( $batch ) {
		if ( (int) get_option( Rootspersona_Db_Upgrade::OPTION, 0 ) < Rootspersona_Db_Upgrade::BASE_VERSION ) {
			return 0;
		}
		$s = self::summary( $batch );
		return max( 0, $s['images'] - $s['done'] );
	}

	/* ------------------------------------------------------------------ */
	/* Upload                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * AJAX: one photo file from the chosen folder.
	 */
	public static function ajax_upload() {
		check_ajax_referer( self::UPLOAD, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'rootspersona' ) ), 403 );
		}
		$batch   = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 1;
		$replace = ! empty( $_POST['replace'] );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the name is read here; the file goes through media_handle_upload().
		$name = isset( $_FILES['file']['name'] ) ? wp_unslash( (string) $_FILES['file']['name'] ) : '';
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'No file received.', 'rootspersona' ) ) );
		}
		$key = self::key( $name );
		// The browser matched a slightly renamed file to this name of the tree.
		$asked = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' !== $asked && $asked !== $key && self::loose( $asked ) === self::loose( $name ) ) {
			$key = mb_strtolower( $asked );
		}
		$result = self::place_file( $batch, $key, $replace, function ( $title ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			return media_handle_upload( 'file', 0, array( 'post_title' => $title ), array( 'test_form' => false, 'mimes' => self::mimes() ) );
		} );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Image types accepted for upload.
	 */
	private static function mimes() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
		);
	}

	/**
	 * Store one photo of the tree and put it on the pages of its people.
	 *
	 * @param int      $batch
	 * @param string   $key     File name key (see key()).
	 * @param bool     $replace The person's own photo becomes the portrait even when the page has one.
	 * @param callable $store   function( $title ): attachment id | WP_Error — saves the file in the media library.
	 * @return array|WP_Error {key, people: string[], notes: string[]}
	 */
	public static function place_file( $batch, $key, $replace, $store ) {
		global $wpdb;
		$rows = array();
		foreach ( self::files( $batch ) as $row ) {
			if ( ! self::is_web( $row['file_ref'] ) && self::is_image( $row['file_ref'] ) && self::key( $row['file_ref'] ) === $key ) {
				$rows[] = $row;
			}
		}
		if ( ! $rows ) {
			return new WP_Error( 'rootspersona_not_in_tree', __( 'The family tree does not refer to this file.', 'rootspersona' ) );
		}

		$attachment = 0;
		$fresh      = false;
		$title      = '';
		foreach ( $rows as $row ) {
			if ( ! $attachment && self::uploaded( $row ) ) {
				$attachment = (int) $row['wp_attachment_id'];
			}
			if ( '' === $title && '' !== trim( (string) $row['title'] ) ) {
				$title = trim( $row['title'] );
			}
		}
		if ( ! $attachment ) {
			$parts = preg_split( '#[\\\\/]#', trim( $rows[0]['file_ref'] ) );
			$id    = call_user_func( $store, '' !== $title ? $title : pathinfo( (string) end( $parts ), PATHINFO_FILENAME ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$attachment = (int) $id;
			$fresh      = true;
			if ( '' !== $title ) {
				wp_update_post( array( 'ID' => $attachment, 'post_excerpt' => $title ) );
			}
		}
		$media_ids = array();
		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				self::t( 'media_file' ),
				array( 'wp_attachment_id' => $attachment ),
				array( 'media_id' => $row['media_id'], 'batch_id' => $batch, 'seq_nbr' => $row['seq_nbr'] )
			);
			$media_ids[ $row['media_id'] ] = '' !== trim( (string) $row['title'] ) ? trim( $row['title'] ) : $title;
		}
		self::$same_as = array();
		$result        = self::apply( $batch, $media_ids, $attachment, $replace );
		// The pages had this picture already under another name: keep that copy, not a second one.
		$old = self::$same_as ? (int) attachment_url_to_postid( self::$same_as[0] ) : 0;
		if ( $fresh && ! $result['people'] && $old > 0 && $old !== $attachment ) {
			wp_delete_attachment( $attachment, true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( self::t( 'media_file' ), array( 'wp_attachment_id' => $old ), array( 'wp_attachment_id' => $attachment, 'batch_id' => $batch ) );
		}
		return array_merge( array( 'key' => $key ), $result );
	}

	/**
	 * Put photos already in the media library on the pages that do not show
	 * them yet — e.g. after pages were created for more people.
	 *
	 * @param int $batch
	 * @return int Pages changed.
	 */
	public static function apply_all( $batch ) {
		$changed = 0;
		$done    = array();
		foreach ( self::files( $batch ) as $row ) {
			if ( ! self::uploaded( $row ) || isset( $done[ $row['media_id'] ] ) ) {
				continue;
			}
			$done[ $row['media_id'] ] = true;
			$r        = self::apply( $batch, array( $row['media_id'] => trim( (string) $row['title'] ) ), (int) $row['wp_attachment_id'], false );
			$changed += count( $r['people'] );
		}
		return $changed;
	}

	/**
	 * @param int   $batch
	 * @param array $media_ids  media id => caption
	 * @param int   $attachment
	 * @param bool  $replace
	 * @return array {people: string[] placed, notes: string[] not placed and why}
	 */
	private static function apply( $batch, $media_ids, $attachment, $replace ) {
		global $wpdb;
		$url = wp_get_attachment_url( $attachment );
		$out = array(
			'people' => array(),
			'notes'  => array(),
		);
		if ( ! $url || ! $media_ids ) {
			return $out;
		}
		$in = implode( ',', array_fill( 0, count( $media_ids ), '%s' ) );
		$args = array_merge( array( $batch ), array_keys( $media_ids ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$links = $wpdb->get_results( $wpdb->prepare( "SELECT owner_type, owner_id, seq_nbr, media_id FROM {$wpdb->prefix}rootspersona_media_link WHERE batch_id = %d AND media_id IN ({$in}) ORDER BY owner_type DESC, seq_nbr", $args ), ARRAY_A );
		$targets = array(); // indi id => is portrait
		foreach ( (array) $links as $l ) {
			$caption = $media_ids[ $l['media_id'] ];
			if ( 'I' === $l['owner_type'] ) {
				// The person's first photo is the portrait.
				$main = 1 === (int) $l['seq_nbr'];
				$targets[ $l['owner_id'] ] = array( isset( $targets[ $l['owner_id'] ] ) ? ( $targets[ $l['owner_id'] ][0] || $main ) : $main, $caption );
			} elseif ( 'E' === $l['owner_type'] ) {
				foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT indi_id FROM {$wpdb->prefix}rootspersona_indi_event WHERE event_id = %d AND indi_batch_id = %d", $l['owner_id'], $batch ) ) as $indi ) {
					$targets += array( $indi => array( false, $caption ) );
				}
			} elseif ( 'F' === $l['owner_type'] ) {
				$fam = $wpdb->get_row( $wpdb->prepare( "SELECT spouse1, spouse2 FROM {$wpdb->prefix}rootspersona_fam WHERE id = %s AND batch_id = %d", $l['owner_id'], $batch ), ARRAY_A );
				foreach ( $fam ? array( $fam['spouse1'], $fam['spouse2'] ) : array() as $indi ) {
					if ( '' !== (string) $indi ) {
						$targets += array( $indi => array( false, $caption ) );
					}
				}
			}
		}
		// phpcs:enable
		foreach ( $targets as $indi => $t ) {
			$status = self::place( $batch, (string) $indi, $url, $t[1], $t[0], $replace );
			$name   = self::person_name( $indi, $batch );
			if ( 'placed' === $status ) {
				$out['people'][] = $name;
			} elseif ( 'no_page' === $status ) {
				/* translators: %s: person's name */
				$out['notes'][] = sprintf( __( '%s: no page yet — the photo is added when the page is created.', 'rootspersona' ), $name );
			} elseif ( 'elementor' === $status ) {
				/* translators: %s: person's name */
				$out['notes'][] = sprintf( __( '%s: the page is built with Elementor — add the photo there.', 'rootspersona' ), $name );
			}
		}
		return $out;
	}

	private static function person_name( $indi, $batch ) {
		$name = '';
		try {
			$name = (string) Rootspersona_Dao_Factory::get_rp_persona_dao()->get_fullname( $indi, $batch );
		} catch ( Exception $e ) {
			$name = '';
		}
		return '' !== trim( $name ) ? trim( $name ) : (string) $indi;
	}

	/* ------------------------------------------------------------------ */
	/* The persona page                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Add a photo to a person's page.
	 *
	 * @return string placed | already | no_page | elementor | full
	 */
	private static function place( $batch, $indi, $url, $caption, $portrait, $replace ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$page = (int) $wpdb->get_var( $wpdb->prepare( "SELECT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE id = %s AND batch_id = %d", $indi, $batch ) );
		$post = $page > 0 ? get_post( $page ) : null;
		if ( ! $post || 'trash' === $post->post_status ) {
			return 'no_page';
		}
		if ( 'builder' === get_post_meta( $page, '_elementor_edit_mode', true ) ) {
			return self::place_elementor( $post, $url, $caption, $portrait, $replace );
		}
		if ( ! preg_match( '/\[rootsPersona(\s[^\]]*?)?(\/?)\]/i', $post->post_content, $m, PREG_OFFSET_CAPTURE ) ) {
			return 'no_page';
		}
		$atts = self::parse_atts( isset( $m[1][0] ) ? (string) $m[1][0] : '' );
		$atts = self::add_photo( $atts, $url, $caption, $portrait, $replace, $status );
		if ( 'placed' !== $status ) {
			return $status;
		}
		$content = substr_replace( $post->post_content, self::tag( $atts ), $m[0][1], strlen( $m[0][0] ) );
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => $content ) ) );
		return 'placed';
	}

    /**
     * Read or replace photo attributes on this person's shortcodes, preserving the surrounding page
     * and each widget's part, template and custom attributes.
     */
    public static function editor_photo_tags($text, $id, $batch, $photos = null, &$found = array()) {
        return preg_replace_callback('/(?<!\[)\[rootsPersona\b([^\]]*)\](?!\])/i', static function ($match) use ($id, $batch, $photos, &$found) {
            $atts = array();
            foreach (self::parse_atts($match[1]) as $pair) { $atts[strtolower($pair[0])] = $pair[1]; }
            if ((string) ($atts['personid'] ?? '') !== (string) $id || (int) ($atts['batchid'] ?? 1) !== (int) $batch) { return $match[0]; }
            $part = strtolower($atts['part'] ?? 'all');
            $accept = static function ($name) use ($part) {
                if (!preg_match('/^pic(?:cap|file)(\d+)(?:_(?:desc|caption|text|text_format))?$/iD', $name, $m)) { return false; }
                return 'all' === $part || ((int) $m[1] === 1 ? 'intro' === $part : in_array($part, array('photos','rest'), true));
            };
            foreach ($atts as $name => $val) {
                if ($accept($name)) { $found[$name] = html_entity_decode($val, ENT_QUOTES, 'UTF-8'); }
            }
            if (null === $photos) { return $match[0]; }
            $body = $match[1];
            $end = preg_match('/\s*\/\s*$/', $body, $tail) ? $tail[0] : '';
            if ($end) { $body = substr($body, 0, -strlen($end)); }
            // Match whole attributes so photo-like strings inside another value stay literal.
            $body = preg_replace_callback('/\s+([\w-]+)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s\'"]+)/', static function ($attr) use ($accept) {
                return $accept($attr[1]) ? '' : $attr[0];
            }, $body);
            foreach ($photos as $name => $value) {
                if ($accept($name)) { $body .= ' ' . $name . "='" . self::att_value(esc_attr($value)) . "'"; }
            }
            return '[rootsPersona' . $body . $end . ']';
        }, $text);
    }

    public static function editor_builder_photos($page, $id, $batch, $photos = null) {
        $found = array();
        if ('builder' !== get_post_meta($page, '_elementor_edit_mode', true)) { return $found; }
        $raw = get_post_meta($page, '_elementor_data', true);
        $data = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($data)) { return $found; }
        $changed = false;
        array_walk_recursive($data, static function (&$value) use ($id, $batch, $photos, &$found, &$changed) {
            if (is_string($value) && false !== stripos($value, '[rootsPersona')) {
                $new = self::editor_photo_tags($value, $id, $batch, $photos, $found);
                if ($new !== $value) { $value = $new; $changed = true; }
            }
        });
        if ($changed) {
            update_post_meta($page, '_elementor_data', wp_slash(wp_json_encode($data)));
            delete_post_meta($page, '_elementor_element_cache');
        }
        return $found;
    }

	private static function tag( $atts ) {
		$tag = '[rootsPersona';
		foreach ( $atts as $a ) {
			$tag .= ' ' . $a[0] . "='" . self::att_value( $a[1] ) . "'";
		}
		return $tag . ' /]';
	}

	/**
	 * A shortcode attribute value: quotes and square brackets as entities —
	 * WordPress ends a shortcode at the first "]", even inside quotes, so a
	 * caption like "Фатима-Тлюстен[1]" printed the rest of the tag on the page.
	 *
	 * @param string $value
	 * @return string
	 */
	public static function att_value( $value ) {
		return str_replace( array( "'", '[', ']' ), array( '&#039;', '&#91;', '&#93;' ), (string) $value );
	}

	/**
	 * A caption from a photo title of the GEDCOM file, which programs often fill
	 * with the file name: "Заложков-Андрей-Давыдович[3]" → "Заложков Андрей Давыдович".
	 *
	 * @param string $title
	 * @return string
	 */
	public static function clean_caption( $title ) {
		$t = trim( preg_replace( '/\s*\[\d+\]$/u', '', trim( (string) $title ) ) );
		if ( false === strpos( $t, ' ' ) && false !== strpos( $t, '-' ) && preg_match( '/^[\p{L}()\-]+$/u', $t ) ) {
			$t = trim( preg_replace( '/\s+/u', ' ', str_replace( array( '-', '(', ')' ), array( ' ', ' (', ') ' ), $t ) ) );
		}
		return $t;
	}

	/**
	 * Persona shortcodes broken by a "]" inside a value, written back whole.
	 *
	 * @param string $text Page content or a text of a page builder.
	 * @return string
	 */
	public static function repair_brackets( $text ) {
		return preg_replace_callback(
			'/\[rootsPersona((?:\s+[\w-]+\s*=\s*(?:\'[^\']*\'|"[^"]*"|[^\s\]\'"]+))*)\s*\/?\]/iu',
			function ( $m ) {
				return false === strpbrk( $m[1], '[]' ) ? $m[0] : self::tag( self::parse_atts( $m[1] ) );
			},
			(string) $text
		);
	}

	/**
	 * Repair every persona page (and its Elementor copy) broken that way.
	 *
	 * @return int Pages repaired.
	 */
	public static function repair_all_brackets() {
		global $wpdb;
		$n = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE '%[rootsPersona%' AND post_type <> 'revision'", ARRAY_A ) as $r ) {
			$new = self::repair_brackets( $r['post_content'] );
			if ( $new !== $r['post_content'] ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $r['ID'] ) );
				clean_post_cache( (int) $r['ID'] );
				$n++;
			}
		}
		foreach ( (array) $wpdb->get_results( "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND meta_value LIKE '%rootsPersona%'", ARRAY_A ) as $r ) {
			$data = json_decode( $r['meta_value'], true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$changed = false;
			$walk    = function ( $node ) use ( &$walk, &$changed ) {
				foreach ( $node as $k => $v ) {
					if ( is_string( $v ) && false !== stripos( $v, '[rootsPersona' ) ) {
						$new = self::repair_brackets( $v );
						if ( $new !== $v ) {
							$node[ $k ] = $new;
							$changed    = true;
						}
					} elseif ( is_array( $v ) ) {
						$node[ $k ] = $walk( $v );
					}
				}
				return $node;
			};
			$data = $walk( $data );
			if ( $changed ) {
				update_metadata_by_mid( 'post', (int) $r['meta_id'], wp_json_encode( $data ) );
				delete_post_meta( (int) $r['post_id'], '_elementor_element_cache' );
				$n++;
			}
		}
		// phpcs:enable
		return $n;
	}

	/**
	 * A page built with Elementor keeps the persona in shortcode widgets, often
	 * split in parts: the portrait (picfile1) belongs to the widget that shows
	 * the intro, the gallery (picfile2…) to the one that shows the photos.
	 * Both are read as one set, the photo is added, and each widget gets its
	 * share back; the layout and everything else on the page stay as they are.
	 *
	 * @return string placed | already | full | elementor (no widget to put it in)
	 */
	private static function place_elementor( $post, $url, $caption, $portrait, $replace ) {
		$raw  = get_post_meta( $post->ID, '_elementor_data', true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $data ) ) {
			return 'elementor';
		}
		// Every persona shortcode on the page: its text and the parts it shows.
		$found = array();
		$walk  = function ( $node ) use ( &$walk, &$found ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			foreach ( $node as $k => $v ) {
				if ( is_string( $v ) && false !== stripos( $v, '[rootsPersona' ) && preg_match_all( '/\[rootsPersona(\s[^\]]*?)?\/?\]/i', $v, $all ) ) {
					foreach ( $all[0] as $i => $text ) {
						$atts = self::parse_atts( (string) $all[1][ $i ] );
						$part = 'all';
						foreach ( $atts as $a ) {
							if ( 0 === strcasecmp( $a[0], 'part' ) ) {
								$part = strtolower( trim( $a[1] ) );
							}
						}
						$found[] = array( 'text' => $text, 'atts' => $atts, 'part' => $part );
					}
				} elseif ( is_array( $v ) ) {
					$walk( $v );
				}
			}
		};
		$walk( $data );
		$intro  = null;
		$photos = null;
		foreach ( $found as $i => $f ) {
			if ( null === $intro && in_array( $f['part'], array( 'all', 'intro' ), true ) ) {
				$intro = $i;
			}
			if ( null === $photos && in_array( $f['part'], array( 'all', 'photos', 'rest' ), true ) ) {
				$photos = $i;
			}
		}
		if ( null === $intro && null === $photos ) {
			return 'elementor';
		}
		$slot_of = function ( $name ) {
			return preg_match( '/^pic(?:file|cap)(\d+)/i', $name, $m ) ? (int) $m[1] : 0;
		};
		// One set: the portrait from the intro widget, the gallery from the photos widget.
		$set = array();
		foreach ( array( $intro, $photos ) as $w ) {
			if ( null === $w ) {
				continue;
			}
			foreach ( $found[ $w ]['atts'] as $a ) {
				$n = $slot_of( $a[0] );
				if ( $n && ( 1 === $n ? $w === $intro : $w === $photos ) ) {
					$set[] = $a;
				}
			}
		}
		$set = self::add_photo( $set, $url, $caption, $portrait && null !== $intro, $replace, $status );
		if ( 'placed' !== $status ) {
			return $status;
		}
		$new = array();
		foreach ( array_unique( array_filter( array( $intro, $photos ), 'is_int' ) ) as $w ) {
			$atts = array();
			foreach ( $found[ $w ]['atts'] as $a ) {
				if ( ! $slot_of( $a[0] ) ) {
					$atts[] = $a;
				}
			}
			foreach ( $set as $a ) {
				$n = $slot_of( $a[0] );
				if ( ( 1 === $n && $w === $intro ) || ( $n > 1 && $w === $photos ) ) {
					$atts[] = $a;
				}
			}
			$new[ $found[ $w ]['text'] ] = self::tag( $atts );
		}
		// A gallery photo with no photos widget to take it.
		foreach ( $set as $a ) {
			if ( $slot_of( $a[0] ) > 1 && null === $photos && 0 === strcasecmp( substr( $a[0], 0, 7 ), 'picfile' ) && wp_make_link_relative( $a[1] ) === wp_make_link_relative( $url ) ) {
				return 'elementor';
			}
		}
		$swap = function ( $node ) use ( &$swap, $new ) {
			foreach ( $node as $k => $v ) {
				if ( is_string( $v ) && false !== stripos( $v, '[rootsPersona' ) ) {
					$node[ $k ] = strtr( $v, $new );
				} elseif ( is_array( $v ) ) {
					$node[ $k ] = $swap( $v );
				}
			}
			return $node;
		};
		update_post_meta( $post->ID, '_elementor_data', wp_slash( wp_json_encode( $swap( $data ) ) ) );
		delete_post_meta( $post->ID, '_elementor_element_cache' );
		// The copy Elementor keeps in the post content (search, feeds, Elementor switched off).
		// Matched by part: Elementor may have written the text there a little differently.
		$by_part = array();
		foreach ( $found as $f ) {
			if ( isset( $new[ $f['text'] ] ) ) {
				$by_part[ $f['part'] ] = $new[ $f['text'] ];
			}
		}
		$content = preg_replace_callback(
			'/\[rootsPersona(\s[^\]]*?)?\/?\]/i',
			function ( $m ) use ( $by_part ) {
				$part = 'all';
				foreach ( self::parse_atts( isset( $m[1] ) ? (string) $m[1] : '' ) as $a ) {
					if ( 0 === strcasecmp( $a[0], 'part' ) ) {
						$part = strtolower( trim( $a[1] ) );
					}
				}
				return isset( $by_part[ $part ] ) ? $by_part[ $part ] : $m[0];
			},
			$post->post_content
		);
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ) );
		return 'placed';
	}

	/**
	 * Same picture by its bytes, for a photo already on the page under another
	 * file name (put there by hand before the tree pointed to it).
	 *
	 * @param string $a Web address.
	 * @param string $b Web address.
	 * @return bool
	 */
	private static function same_picture( $a, $b ) {
		static $md5 = array();
		$up   = wp_get_upload_dir();
		$base = wp_make_link_relative( $up['baseurl'] );
		$hash = function ( $url ) use ( &$md5, $up, $base ) {
			$rel = wp_make_link_relative( html_entity_decode( (string) $url ) );
			if ( 0 !== strpos( $rel, $base . '/' ) ) {
				return '';
			}
			if ( ! isset( $md5[ $rel ] ) ) {
				$file        = $up['basedir'] . rawurldecode( substr( $rel, strlen( $base ) ) );
				$md5[ $rel ] = is_file( $file ) && filesize( $file ) < 64 * MB_IN_BYTES ? (string) md5_file( $file ) : '';
			}
			return $md5[ $rel ];
		};
		$x = $hash( $a );
		return '' !== $x && $x === $hash( $b );
	}

	/**
	 * Shortcode attributes in their order and spelling: list of array( name, value ).
	 *
	 * @param string $text
	 * @return array[]
	 */
	public static function parse_atts( $text ) {
		$out = array();
		$text = rtrim( trim( $text ), '/' );
		if ( preg_match_all( '/([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\'"]+))/', $text, $all, PREG_SET_ORDER ) ) {
			foreach ( $all as $a ) {
				$value = isset( $a[4] ) && '' !== $a[4] ? $a[4] : ( isset( $a[3] ) && '' !== $a[3] ? $a[3] : ( isset( $a[2] ) ? $a[2] : '' ) );
				$out[] = array( $a[1], $value );
			}
		}
		return $out;
	}

	/**
	 * @param array[] $atts     From parse_atts().
	 * @param string  $url
	 * @param string  $caption
	 * @param bool    $portrait The person's own photo (may become picfile1).
	 * @param bool    $replace  Make it the portrait even when there is one (the old one moves to the gallery).
	 * @param string  $status   Set to placed | already | full.
	 * @return array[]
	 */
	public static function add_photo( $atts, $url, $caption, $portrait, $replace, &$status ) {
		$get = function ( $name ) use ( &$atts ) {
			foreach ( $atts as $a ) {
				if ( 0 === strcasecmp( $a[0], $name ) ) {
					return $a[1];
				}
			}
			return '';
		};
		$set = function ( $name, $value ) use ( &$atts ) {
			foreach ( $atts as $i => $a ) {
				if ( 0 === strcasecmp( $a[0], $name ) ) {
					if ( null === $value ) {
						unset( $atts[ $i ] );
					} else {
						$atts[ $i ][1] = $value;
					}
					return;
				}
			}
			if ( null !== $value ) {
				$atts[] = array( $name, $value );
			}
		};
		$path = wp_make_link_relative( $url );
		$n    = Rootspersona_Persona_Helper::pic_count( wp_list_pluck( $atts, 0 ) );
		for ( $i = 1; $i <= $n; $i++ ) {
			$have = trim( (string) $get( 'picfile' . $i ) );
			if ( '' !== $have && wp_make_link_relative( html_entity_decode( $have ) ) === $path ) {
				$status = 'already';
				return $atts;
			}
			if ( '' !== $have && self::same_picture( $have, $url ) ) {
				$status          = 'already';
				self::$same_as[] = html_entity_decode( $have );
				return $atts;
			}
		}
		$free = 0;
		for ( $i = 2; $i <= $n + 1; $i++ ) {
			if ( '' === trim( (string) $get( 'picfile' . $i ) ) ) {
				$free = $i;
				break;
			}
		}
		$slot = 0;
		if ( $portrait && '' === trim( (string) $get( 'picfile1' ) ) ) {
			$slot = 1;
		} elseif ( $portrait && $replace ) {
			if ( ! $free ) {
				$status = 'full';
				return $atts;
			}
			// The portrait moves to the gallery with its caption and settings.
			foreach ( array( '', '_desc', '_caption', '_text_format', '_text' ) as $sfx ) {
				$set( 'picfile' . $free . $sfx, null );
				$v = $get( 'picfile1' . $sfx );
				if ( '' !== $v ) {
					$set( 'picfile' . $free . $sfx, $v );
					$set( 'picfile1' . $sfx, null );
				}
			}
			$set( 'piccap' . $free, '' !== $get( 'piccap1' ) ? $get( 'piccap1' ) : null );
			$set( 'piccap1', null );
			$slot = 1;
		} elseif ( $free ) {
			$slot = $free;
		} else {
			$status = 'full';
			return $atts;
		}
		$set( 'picfile' . $slot, esc_url_raw( $url ) );
		$caption = self::clean_caption( $caption );
		$set( 'piccap' . $slot, '' !== $caption ? esc_attr( $caption ) : null );
		$status = 'placed';
		return array_values( $atts );
	}

	/* ------------------------------------------------------------------ */
	/* Tools → Upload photos                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * @return string
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		Rootspersona_Db_Upgrade::maybe_upgrade();
		$batches = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();
		sort( $batches, SORT_NUMERIC );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only batch selector.
		$batch = isset( $_GET['batch_id'] ) ? absint( wp_unslash( $_GET['batch_id'] ) ) : (int) ( $batches ? $batches[0] : 1 );
		if ( $batches && ! in_array( (string) $batch, array_map( 'strval', $batches ), true ) ) {
			$batch = (int) $batches[0];
		}
		$s    = self::summary( $batch );
		$left = $s['images'] - $s['done'];
		// Opened from the setup wizard: the way back to it.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$back = ! empty( $_GET['wizard'] ) && class_exists( 'Rootspersona_Wizard' )
			? '<p><a class="button button-primary" href="' . esc_url( Rootspersona_Wizard::url( 'front', array( 'batch_id' => $batch ) ) ) . '">' . esc_html__( 'Back to the setup: front page and search', 'rootspersona' ) . ' →</a></p>'
			: '';

		$html = $back . '<style>'
			. '.rp-photos__drop{border:2px dashed #8c8f94;border-radius:8px;padding:24px;text-align:center;background:#fff;max-width:640px;margin:16px 0}'
			. '.rp-photos__drop.is-over{border-color:#2271b1;background:#f0f6fc}'
			. '.rp-photos__drop .button{margin:4px}'
			. '.rp-photos__progress{max-width:640px}'
			. '.rp-photos__bar{height:10px;background:#dcdcde;border-radius:5px;overflow:hidden}'
			. '.rp-photos__bar span{display:block;height:100%;width:0;background:#2271b1;transition:width .2s}'
			. '.rp-photos__result details{margin:6px 0}.rp-photos__result ul{margin:6px 0 0 20px;list-style:disc}'
			. '</style>'
			. '<div class="wrap rp-photos"><h1>' . esc_html__( 'Upload photos', 'rootspersona' ) . '</h1>';
		if ( count( $batches ) > 1 ) {
			$html .= '<p>' . esc_html__( 'Batch Id', 'rootspersona' ) . ': ';
			foreach ( $batches as $b ) {
				$url   = add_query_arg( array( 'page' => 'rootsPersona_tools', 'rootspage' => 'photos', 'batch_id' => (int) $b ), admin_url( 'tools.php' ) );
				$html .= (int) $b === $batch ? '<strong>' . (int) $b . '</strong> ' : '<a href="' . esc_url( $url ) . '">' . (int) $b . '</a> ';
			}
			$html .= '</p>';
		}
		if ( ! $s['images'] ) {
			$html .= '<p>' . esc_html__( 'The family tree file has no photos stored on the author’s computer. If your genealogy program links photos to people, upload the GEDCOM file again after linking them.', 'rootspersona' ) . '</p></div>';
			return $html;
		}
		$html .= '<p class="rp-photos__lead">'
			. esc_html(
				sprintf(
					/* translators: 1: number of photos in the tree, 2: number already on the site */
					__( 'The family tree refers to %1$d photos kept on your computer; %2$d of them are already on the site.', 'rootspersona' ),
					$s['images'],
					$s['done']
				)
			) . '</p>';
		$html .= '<p>' . esc_html__( 'Choose the folder with these photos. Only the files the tree refers to are sent, one at a time; each goes to the media library and onto the pages of its people. Running it again is safe: photos already on the site are skipped.', 'rootspersona' ) . '</p>';
		$html .= '<div class="rp-photos__drop" id="rp-photos-drop" tabindex="0">'
			. '<p><strong>' . esc_html__( 'Drop the photo folder here', 'rootspersona' ) . '</strong></p>'
			. '<p><label class="button button-primary">' . esc_html__( 'Choose folder', 'rootspersona' )
			. '<input type="file" id="rp-photos-folder" webkitdirectory directory multiple hidden></label> '
			. '<label class="button">' . esc_html__( 'Choose files', 'rootspersona' )
			. '<input type="file" id="rp-photos-files" accept="image/*" multiple hidden></label></p>'
			. '</div>'
			. '<p><label><input type="checkbox" id="rp-photos-replace" value="1"> '
			. esc_html__( 'Make the photo from the tree the portrait even when the page already has one (the old portrait moves to the gallery)', 'rootspersona' ) . '</label></p>'
			. '<div id="rp-photos-progress" class="rp-photos__progress" hidden><div class="rp-photos__bar"><span></span></div><p class="rp-photos__status" aria-live="polite"></p></div>'
			. '<div id="rp-photos-result" class="rp-photos__result"></div>';
		if ( $s['other'] || $s['web'] ) {
			$html .= '<p class="description">';
			if ( $s['other'] ) {
				/* translators: %d: number of files */
				$html .= esc_html( sprintf( __( 'Files that are not pictures (documents, scans in TIFF and the like) are not uploaded: %d.', 'rootspersona' ), $s['other'] ) ) . ' ';
			}
			if ( $s['web'] ) {
				/* translators: %d: number of web addresses */
				$html .= esc_html( sprintf( __( 'Photos given as web addresses stay where they are: %d.', 'rootspersona' ), $s['web'] ) );
			}
			$html .= '</p>';
		}
		$html .= '</div>';

		$data = array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'action'  => self::UPLOAD,
			'nonce'   => wp_create_nonce( self::UPLOAD ),
			'batch'   => $batch,
			'keys'    => array_map(
				function ( $k ) {
					return $k['done'] ? 1 : 0;
				},
				$s['keys']
			),
			'names'   => array_map(
				function ( $k ) {
					return $k['name'];
				},
				$s['keys']
			),
			'left'    => $left,
			'i18n'    => array(
				/* translators: 1: files done, 2: files to send */
				'progress'   => __( 'Uploading %1$d of %2$d…', 'rootspersona' ),
				/* translators: %d: number of photos */
				'placed'     => __( 'Photos uploaded: %d.', 'rootspersona' ),
				/* translators: %d: number of pages */
				'pages'      => __( 'Pages with new photos: %d.', 'rootspersona' ),
				/* translators: %d: number of files */
				'skipped'    => __( 'Already on the site: %d.', 'rootspersona' ),
				'nothing'    => __( 'None of the chosen files is a photo of the tree. Choose the folder your genealogy program takes the photos from.', 'rootspersona' ),
				/* translators: %d: number of photos */
				'missing'    => __( 'Not in the chosen folder (%d):', 'rootspersona' ),
				'failed'     => __( 'Not uploaded:', 'rootspersona' ),
				'notes'      => __( 'Not put on a page:', 'rootspersona' ),
				'done'       => __( 'Done.', 'rootspersona' ),
				'network'    => __( 'Network error. Choose the folder again to continue: photos already uploaded are skipped.', 'rootspersona' ),
			),
		);
		wp_enqueue_script( 'rootspersona-media-import' );
		wp_add_inline_script( 'rootspersona-media-import', 'var rootspersonaPhotos = ' . wp_json_encode( $data ) . ';', 'before' );
		return $html;
	}
}
