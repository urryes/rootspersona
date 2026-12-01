<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GEDCOM 5.5.1 export of one batch: individuals (all names, sex, events with
 * date, place, cause, citations and notes; parental and spousal family links
 * with pedigree), families (spouses, children, events), sources, shared notes,
 * repositories and the submitter.
 *
 * What the plugin stores is what is exported: details the importer does not
 * keep (for example citation text or addresses) cannot be written back.
 *
 * Tools → RootsPersona → Export GEDCOM. Administrators only. Optionally leaves
 * out living and private people (as an anonymous visitor would not see them),
 * for files shared with relatives.
 */
class Rootspersona_Gedcom_Export {

	const ACTION = 'rootspersona_export_gedcom';

	/** Event and attribute labels stored by the importer => GEDCOM tags. */
	const TAGS = array(
		'adoption' => 'ADOP', 'birth' => 'BIRT', 'baptism' => 'BAPM', 'bar mitzvah' => 'BARM', 'bas mitzvah' => 'BASM',
		'blessing' => 'BLES', 'burial' => 'BURI', 'census' => 'CENS', 'christening' => 'CHR', 'adult christening' => 'CHRA',
		'confirmation' => 'CONF', 'cremation' => 'CREM', 'death' => 'DEAT', 'emmigration' => 'EMIG', 'emigration' => 'EMIG',
		'first communion' => 'FCOM', 'graduation' => 'GRAD', 'immigration' => 'IMMI', 'naturalization' => 'NATU',
		'ordnance' => 'ORDN', 'ordination' => 'ORDN', 'retirement' => 'RETI', 'probate' => 'PROB', 'will' => 'WILL',
		'annulment' => 'ANUL', 'divorce' => 'DIV', 'divorce filed' => 'DIVF', 'engagement' => 'ENGA',
		'marriage bann' => 'MARB', 'marriage constract' => 'MARC', 'marriage contract' => 'MARC', 'marriage' => 'MARR',
		'marriage license' => 'MARL', 'marriage settlement' => 'MARS', 'residence' => 'RESI',
		'caste' => 'CAST', 'education' => 'EDUC', 'nationality' => 'NATI', 'occupation' => 'OCCU', 'possessions' => 'PROP',
		'religion' => 'RELI', 'nobility title' => 'TITL', 'social security nbr' => 'SSN',
	);

	/** @var string[] Lines of the file being built. */
	protected $out = array();

	/** @var array Excluded individuals "id" => true. */
	protected $excluded = array();

	/** @var array Shared notes referenced by written records "id" => true. */
	protected $notes_used = array();

	/** @var array Shared note texts "id" => text. */
	protected $shared = array();

	/** @var array Address rows "id" => row. */
	protected $addresses = array();

	/** @var array Media links "type|owner" => media ids. */
	protected $media_links = array();

	/** @var array Media ids referenced by written records "id" => true. */
	protected $media_used = array();

	/** @var array Repository ids referenced by written sources "id" => true. */
	protected $repos_used = array();

	/** @var bool Writing a GEDZIP archive: media files go into it. */
	protected $zip_media = false;

	/** @var array Files of the archive: name in the archive => file on the server. */
	protected $zip_files = array();

	/** @var array Photos added on persona pages (not from the GEDCOM): id => {url, caption, attachment}. */
	protected $page_media = array();

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_download' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Admin page and download                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Tools → Export GEDCOM form.
	 *
	 * @return string
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$batches = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();
		sort( $batches, SORT_NUMERIC );
		$html    = '<div class="wrap"><h1>' . esc_html__( 'Export GEDCOM', 'rootspersona' ) . '</h1>'
			. '<p>' . esc_html__( 'Download the family tree stored on this site as a file that genealogy programs can open.', 'rootspersona' ) . '</p>';
		if ( empty( $batches ) ) {
			return $html . '<p>' . esc_html__( 'No family tree has been imported yet.', 'rootspersona' ) . '</p></div>';
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"/>'
			. wp_nonce_field( self::ACTION, '_wpnonce', true, false )
			. '<table class="form-table"><tr><th scope="row"><label for="rp_export_batch">' . esc_html__( 'Batch Id', 'rootspersona' ) . '</label></th><td>'
			. '<select name="batch_id" id="rp_export_batch">';
		foreach ( $batches as $b ) {
			$html .= '<option value="' . esc_attr( $b ) . '">' . esc_html( $b ) . '</option>';
		}
		$html .= '</select></td></tr>'
			. '<tr><th scope="row">' . esc_html__( 'Format', 'rootspersona' ) . '</th><td><fieldset>'
			. '<label><input type="radio" name="format" value="551" checked/> ' . esc_html__( 'GEDCOM 5.5.1 — opened by almost every genealogy program', 'rootspersona' ) . '</label><br/>'
			. '<label><input type="radio" name="format" value="70"/> ' . esc_html__( 'GEDCOM 7.0 — the current standard, for programs that support it', 'rootspersona' ) . '</label><br/>'
			. '<label><input type="radio" name="format" value="gdz"/> ' . esc_html__( 'GEDZIP (.gdz) — GEDCOM 7.0 together with the photos from the media library, in one archive', 'rootspersona' ) . '</label>'
			. '</fieldset></td></tr>'
			. '<tr><th scope="row">' . esc_html__( 'Privacy', 'rootspersona' ) . '</th><td>'
			. '<label><input type="checkbox" name="exclude_private" value="1"/> '
			. esc_html__( 'Leave out living and private people (as visitors of the site see the tree)', 'rootspersona' ) . '</label>'
			. '<p class="description">' . esc_html__( 'Use this for a file you share with others. Leave it unticked for a full backup.', 'rootspersona' ) . '</p>'
			. '</td></tr></table>'
			. '<p class="submit"><input type="submit" class="button button-primary" value="' . esc_attr__( 'Download GEDCOM', 'rootspersona' ) . '"/></p>'
			. '</form>'
			. '<p class="description">' . esc_html__( 'Exported: individuals with all names, sex, events (date, place with coordinates, address, age, cause), notes, source citations with quoted text, and photos; families with spouses, children and events; adoption; sources with their repositories; shared notes; the codes of people of the genealogy program. Photos put on persona pages by hand are included too: as web addresses in a .ged file, as files in a .gdz archive.', 'rootspersona' ) . '</p>'
			. '</div>';
		return $html;
	}

	/**
	 * admin-post handler: send the file.
	 */
	public static function handle_download() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
		}
		check_admin_referer( self::ACTION );
		$batch   = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 1;
		$private = ! empty( $_POST['exclude_private'] );
		$format  = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : '551';
		$format  = in_array( $format, array( '551', '70', 'gdz' ), true ) ? $format : '551';

		$export = new self();
		$text   = $export->build( $batch, $private, $format );
		$name   = sanitize_file_name( 'rootspersona-' . wp_parse_url( home_url(), PHP_URL_HOST ) . '-batch' . $batch . ( $private ? '-public' : '' ) . ( '70' === $format ? '-gedcom7' : '' ) . '-' . gmdate( 'Y-m-d' ) . ( 'gdz' === $format ? '.gdz' : '.ged' ) );
		if ( 'gdz' === $format ) {
			self::send_zip( $text, $export->zip_files(), $name );
		}

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $text ) );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- GEDCOM file download, not HTML.
		exit;
	}

	/**
	 * Send a GEDZIP archive: gedcom.ged and the media files.
	 *
	 * @param string $text
	 * @param array  $files name in the archive => file
	 * @param string $name  download name
	 */
	protected static function send_zip( $text, $files, $name ) {
		$tmp = wp_tempnam( 'rootspersona.gdz' );
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			$zip->open( $tmp, ZipArchive::OVERWRITE );
			$zip->addFromString( 'gedcom.ged', "\xEF\xBB\xBF" . $text );
			foreach ( $files as $in => $path ) {
				$zip->addFile( $path, $in );
			}
			$zip->close();
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$dir = get_temp_dir() . 'rootspersona-gdz-' . wp_generate_password( 8, false );
			wp_mkdir_p( $dir );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/gedcom.ged', "\xEF\xBB\xBF" . $text );
			$zip  = new PclZip( $tmp );
			$list = array( array( PCLZIP_ATT_FILE_NAME => $dir . '/gedcom.ged', PCLZIP_ATT_FILE_NEW_FULL_NAME => 'gedcom.ged' ) );
			foreach ( $files as $in => $path ) {
				$list[] = array( PCLZIP_ATT_FILE_NAME => $path, PCLZIP_ATT_FILE_NEW_FULL_NAME => $in );
			}
			$zip->create( $list );
			wp_delete_file( $dir . '/gedcom.ged' );
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $tmp );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Building the file                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * @param int  $batch           Batch id.
	 * @param bool $exclude_private Leave out people an anonymous visitor may not see.
	 * @param string $format         551 (GEDCOM 5.5.1), 70 (GEDCOM 7.0) or gdz (7.0 with the media files, see zip_files()).
	 * @return string GEDCOM text.
	 */
	public function build( $batch, $exclude_private = false, $format = '551' ) {
		global $wpdb;
		$batch = (int) $batch;
		$this->out        = array();
		$this->notes_used = array();
		$this->media_used = array();
		$this->repos_used = array();
		$this->zip_media  = 'gdz' === $format;
		$this->zip_files  = array();
		$this->page_media = array();
		Rootspersona_Db_Upgrade::maybe_upgrade();
		$this->excluded   = $exclude_private ? $this->private_ids( $batch ) : array();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- bulk export; table names from $wpdb->prefix.
		$indis = $wpdb->get_results( $wpdb->prepare( "SELECT ri.id, ri.gender, ri.restriction_notice, ri.uid, ri.wp_page_id, IFNULL(rio.privacy_code,'') AS privacy FROM {$wpdb->prefix}rootspersona_indi ri LEFT JOIN {$wpdb->prefix}rootspersona_indi_option rio ON rio.indi_id = ri.id AND rio.indi_batch_id = ri.batch_id WHERE ri.batch_id = %d ORDER BY ri.id", $batch ), ARRAY_A );
		$names = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT rip.indi_id AS owner, rnp.* FROM {$wpdb->prefix}rootspersona_indi_name rip JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rip.name_id WHERE rip.indi_batch_id = %d ORDER BY rip.seq_nbr", $batch ), ARRAY_A ) );
		$name_cites = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT rnc.name_id AS owner, rsc.* FROM {$wpdb->prefix}rootspersona_name_cite rnc JOIN {$wpdb->prefix}rootspersona_source_cite rsc ON rsc.id = rnc.cite_id WHERE rsc.source_batch_id = %d", $batch ), ARRAY_A ) );
		$name_notes = $this->group( $wpdb->get_results( "SELECT name_id AS owner, note_rec_id, note FROM {$wpdb->prefix}rootspersona_name_note", ARRAY_A ) );
		$i_events   = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT rie.indi_id AS owner, red.* FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id WHERE rie.indi_batch_id = %d ORDER BY red.id", $batch ), ARRAY_A ) );
		$f_events   = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT rfe.fam_id AS owner, red.* FROM {$wpdb->prefix}rootspersona_fam_event rfe JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rfe.event_id WHERE rfe.fam_batch_id = %d ORDER BY red.id", $batch ), ARRAY_A ) );
		$ev_cites   = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT rec.event_id AS owner, rsc.* FROM {$wpdb->prefix}rootspersona_event_cite rec JOIN {$wpdb->prefix}rootspersona_source_cite rsc ON rsc.id = rec.cite_id WHERE rsc.source_batch_id = %d", $batch ), ARRAY_A ) );
		$ev_notes   = $this->group( $wpdb->get_results( "SELECT event_id AS owner, note_rec_id, note FROM {$wpdb->prefix}rootspersona_event_note", ARRAY_A ) );
		$i_notes    = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT indi_id AS owner, note_rec_id, note FROM {$wpdb->prefix}rootspersona_indi_note WHERE indi_batch_id = %d ORDER BY id", $batch ), ARRAY_A ) );
		$f_notes    = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT fam_id AS owner, note_rec_id, note FROM {$wpdb->prefix}rootspersona_fam_note WHERE fam_batch_id = %d ORDER BY id", $batch ), ARRAY_A ) );
		$i_cites    = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT ric.indi_id AS owner, rsc.* FROM {$wpdb->prefix}rootspersona_indi_cite ric JOIN {$wpdb->prefix}rootspersona_source_cite rsc ON rsc.id = ric.cite_id WHERE ric.indi_batch_id = %d", $batch ), ARRAY_A ) );
		$f_cites    = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT rfc.fam_id AS owner, rsc.* FROM {$wpdb->prefix}rootspersona_fam_cite rfc JOIN {$wpdb->prefix}rootspersona_source_cite rsc ON rsc.id = rfc.cite_id WHERE rfc.fam_batch_id = %d", $batch ), ARRAY_A ) );
		$links      = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT indi_id AS owner, fam_id, link_type, pedigree FROM {$wpdb->prefix}rootspersona_indi_fam WHERE indi_batch_id = %d", $batch ), ARRAY_A ) );
		$fams       = $wpdb->get_results( $wpdb->prepare( "SELECT id, spouse1, spouse2, restriction_notice, uid FROM {$wpdb->prefix}rootspersona_fam WHERE batch_id = %d ORDER BY id", $batch ), ARRAY_A );
		$children   = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT fam_id AS owner, child_id FROM {$wpdb->prefix}rootspersona_fam_child WHERE fam_batch_id = %d", $batch ), ARRAY_A ) );
		$sources    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rootspersona_source WHERE batch_id = %d ORDER BY id", $batch ), ARRAY_A );
		$src_notes  = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT source_id AS owner, note_rec_id, note FROM {$wpdb->prefix}rootspersona_source_note WHERE source_batch_id = %d", $batch ), ARRAY_A ) );
		$repos      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rootspersona_repo WHERE batch_id = %d ORDER BY id", $batch ), ARRAY_A );
		// Shared notes are keyed by their GEDCOM id only, so a second tree with the same
		// ids shares the rows: any batch is used, this batch's text wins.
		$shared     = $wpdb->get_results( $wpdb->prepare( "SELECT id, submitter_text AS text FROM {$wpdb->prefix}rootspersona_note ORDER BY ( batch_id = %d ), id", $batch ), ARRAY_A );
		$header     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rootspersona_header WHERE batch_id = %d LIMIT 1", $batch ), ARRAY_A );
		$submitter  = null;
		if ( $header && '' !== (string) $header['submitter_id'] ) {
			$submitter = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rootspersona_submitter WHERE batch_id = %d AND id = %s", $batch, $header['submitter_id'] ), ARRAY_A );
		}
		if ( ! $submitter ) {
			$submitter = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rootspersona_submitter WHERE batch_id = %d LIMIT 1", $batch ), ARRAY_A );
		}
		$repo_notes = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT repo_id AS owner, note_rec_id, note FROM {$wpdb->prefix}rootspersona_repo_note WHERE repo_batch_id = %d ORDER BY id", $batch ), ARRAY_A ) );
		$src_repos  = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT source_id AS owner, repo_id, call_number, media_type, notes FROM {$wpdb->prefix}rootspersona_source_repo WHERE source_batch_id = %d ORDER BY seq_nbr", $batch ), ARRAY_A ) );
		$media      = $this->group( $wpdb->get_results( $wpdb->prepare( "SELECT media_id AS owner, file_ref, form, media_type, title, notes, wp_attachment_id FROM {$wpdb->prefix}rootspersona_media_file WHERE batch_id = %d ORDER BY media_id, seq_nbr", $batch ), ARRAY_A ) );
		$this->media_links = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT owner_type, owner_id, media_id FROM {$wpdb->prefix}rootspersona_media_link WHERE batch_id = %d ORDER BY seq_nbr", $batch ), ARRAY_A ) as $ml ) {
			$this->media_links[ $ml['owner_type'] . '|' . $ml['owner_id'] ][] = $ml['media_id'];
		}
		// Addresses of events, repositories, the submitter and the header.
		$this->addresses = array();
		$addr_ids = array_merge(
			$wpdb->get_col( $wpdb->prepare( "SELECT red.addr_id FROM {$wpdb->prefix}rootspersona_indi_event l JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = l.event_id WHERE l.indi_batch_id = %d AND red.addr_id IS NOT NULL", $batch ) ),
			$wpdb->get_col( $wpdb->prepare( "SELECT red.addr_id FROM {$wpdb->prefix}rootspersona_fam_event l JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = l.event_id WHERE l.fam_batch_id = %d AND red.addr_id IS NOT NULL", $batch ) ),
			wp_list_pluck( $repos, 'addr_id' ),
			$submitter ? array( $submitter['addr_id'] ) : array()
		);
		$addr_ids = array_filter( array_map( 'intval', $addr_ids ) );
		if ( $addr_ids ) {
			$slots = implode( ',', array_fill( 0, count( $addr_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One integer placeholder per address ID.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rootspersona_address WHERE id IN ($slots)", array_values( $addr_ids ) ), ARRAY_A ) as $a ) {
				$this->addresses[ (int) $a['id'] ] = $a;
			}
		}
		// phpcs:enable

		$this->shared = array();
		foreach ( $shared as $n ) {
			$this->shared[ $n['id'] ] = (string) $n['text'];
		}

		// Family membership from the family records too (persons added on the site).
		$famc = array();
		$fams_of = array();
		$fam_ok  = array();
		foreach ( $fams as $f ) {
			$members = 0;
			foreach ( array( 'spouse1', 'spouse2' ) as $k ) {
				if ( '' !== (string) $f[ $k ] && ! isset( $this->excluded[ $f[ $k ] ] ) ) {
					$fams_of[ $f[ $k ] ][ $f['id'] ] = true;
					$members++;
				}
			}
			foreach ( isset( $children[ $f['id'] ] ) ? $children[ $f['id'] ] : array() as $c ) {
				if ( ! isset( $this->excluded[ $c['child_id'] ] ) ) {
					$famc[ $c['child_id'] ][ $f['id'] ] = '';
					$members++;
				}
			}
			if ( $members ) {
				$fam_ok[ $f['id'] ] = true;
			}
		}
		foreach ( $links as $indi => $rows ) {
			foreach ( $rows as $l ) {
				if ( ! isset( $fam_ok[ $l['fam_id'] ] ) ) {
					continue;
				}
				if ( 'C' === strtoupper( $l['link_type'] ) ) {
					$famc[ $indi ][ $l['fam_id'] ] = (string) $l['pedigree'];
				} elseif ( 'S' === strtoupper( $l['link_type'] ) ) {
					$fams_of[ $indi ][ $l['fam_id'] ] = true;
				}
			}
		}

		/* HEAD */
		$subm_id = $submitter ? $submitter['id'] : 'SUBM1';
		$this->line( 0, 'HEAD' );
		$this->line( 1, 'SOUR', 'ROOTSPERSONA' );
		$this->line( 2, 'VERS', defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : '' );
		$this->line( 2, 'NAME', 'RootsPersona' );
		$this->line( 1, 'DEST', 'ANY' );
		$this->line( 1, 'DATE', strtoupper( gmdate( 'j M Y' ) ) );
		$this->line( 2, 'TIME', gmdate( 'H:i:s' ) );
		$this->line( 1, 'SUBM', '@' . $subm_id . '@' );
		$this->line( 1, 'GEDC' );
		$this->line( 2, 'VERS', '5.5.1' );
		$this->line( 2, 'FORM', 'LINEAGE-LINKED' );
		$this->line( 1, 'CHAR', 'UTF-8' );
		if ( $header && '' !== trim( (string) $header['lang'] ) ) {
			$this->line( 1, 'LANG', trim( $header['lang'] ) );
		}
		if ( $header && '' !== trim( (string) $header['copyright_ged_file'] ) ) {
			$this->text( 1, 'COPR', trim( $header['copyright_ged_file'] ) );
		}
		if ( $header && '' !== trim( (string) $header['place_hierarchy'] ) ) {
			$this->line( 1, 'PLAC' );
			$this->text( 2, 'FORM', trim( $header['place_hierarchy'] ) );
		}
		if ( $header && '' !== trim( (string) $header['ged_content_description'] ) ) {
			$this->text( 1, 'NOTE', trim( $header['ged_content_description'] ) );
		}
		$this->line( 0, '@' . $subm_id . '@ SUBM' );
		$this->text( 1, 'NAME', $submitter && '' !== trim( (string) $submitter['submitter_name'] ) ? trim( $submitter['submitter_name'] ) : get_bloginfo( 'name' ) );
		if ( $submitter ) {
			$this->address( 1, $submitter['addr_id'] );
			foreach ( array( 'lang1', 'lang2', 'lang3' ) as $col ) {
				if ( '' !== trim( (string) $submitter[ $col ] ) ) {
					$this->line( 1, 'LANG', trim( $submitter[ $col ] ) );
				}
			}
			if ( '' !== trim( (string) $submitter['registered_rfn'] ) ) {
				$this->line( 1, 'RFN', trim( $submitter['registered_rfn'] ) );
			}
		}

		/* INDI */
		foreach ( $indis as $i ) {
			$id = $i['id'];
			if ( isset( $this->excluded[ $id ] ) ) {
				continue;
			}
			$this->line( 0, '@' . $id . '@ INDI' );
			$this->code( isset( $i['uid'] ) ? $i['uid'] : '' );
			if ( '' !== trim( (string) $i['restriction_notice'] ) ) {
				$this->line( 1, 'RESN', strtolower( trim( $i['restriction_notice'] ) ) );
			} elseif ( in_array( $i['privacy'], array( 'Pvt', 'Exc' ), true ) ) {
				$this->line( 1, 'RESN', 'privacy' );
			}
			foreach ( isset( $names[ $id ] ) ? $names[ $id ] : array() as $n ) {
				$this->line( 1, 'NAME', $this->name_value( $n ) );
				foreach ( array( 'name_type' => 'TYPE', 'prefix' => 'NPFX', 'given' => 'GIVN', 'nickname' => 'NICK', 'surname_prefix' => 'SPFX', 'surname' => 'SURN', 'suffix' => 'NSFX' ) as $col => $tag ) {
					if ( isset( $n[ $col ] ) && '' !== trim( (string) $n[ $col ] ) ) {
						$this->text( 2, $tag, trim( (string) $n[ $col ] ) );
					}
				}
				$this->notes( 2, isset( $name_notes[ $n['id'] ] ) ? $name_notes[ $n['id'] ] : array() );
				$this->cites( 2, isset( $name_cites[ $n['id'] ] ) ? $name_cites[ $n['id'] ] : array() );
			}
			if ( in_array( strtoupper( (string) $i['gender'] ), array( 'M', 'F', 'U' ), true ) ) {
				$this->line( 1, 'SEX', strtoupper( $i['gender'] ) );
			}
			foreach ( isset( $i_events[ $id ] ) ? $i_events[ $id ] : array() as $e ) {
				$this->event( $e, $ev_cites, $ev_notes );
			}
			foreach ( isset( $famc[ $id ] ) ? $famc[ $id ] : array() as $fid => $pedigree ) {
				$this->line( 1, 'FAMC', '@' . $fid . '@' );
				if ( '' !== trim( $pedigree ) ) {
					$this->line( 2, 'PEDI', strtolower( trim( $pedigree ) ) );
				}
			}
			foreach ( array_keys( isset( $fams_of[ $id ] ) ? $fams_of[ $id ] : array() ) as $fid ) {
				$this->line( 1, 'FAMS', '@' . $fid . '@' );
			}
			$this->notes( 1, isset( $i_notes[ $id ] ) ? $i_notes[ $id ] : array() );
			$this->cites( 1, isset( $i_cites[ $id ] ) ? $i_cites[ $id ] : array() );
			$this->media( 1, 'I', $id );
			$this->page_photos( $id, isset( $i['wp_page_id'] ) ? (int) $i['wp_page_id'] : 0, $media );
		}

		/* FAM */
		foreach ( $fams as $f ) {
			if ( ! isset( $fam_ok[ $f['id'] ] ) ) {
				continue;
			}
			$this->line( 0, '@' . $f['id'] . '@ FAM' );
			$this->code( isset( $f['uid'] ) ? $f['uid'] : '' );
			if ( '' !== trim( (string) $f['restriction_notice'] ) ) {
				$this->line( 1, 'RESN', trim( $f['restriction_notice'] ) );
			}
			if ( '' !== (string) $f['spouse1'] && ! isset( $this->excluded[ $f['spouse1'] ] ) ) {
				$this->line( 1, 'HUSB', '@' . $f['spouse1'] . '@' );
			}
			if ( '' !== (string) $f['spouse2'] && ! isset( $this->excluded[ $f['spouse2'] ] ) ) {
				$this->line( 1, 'WIFE', '@' . $f['spouse2'] . '@' );
			}
			foreach ( isset( $children[ $f['id'] ] ) ? $children[ $f['id'] ] : array() as $c ) {
				if ( ! isset( $this->excluded[ $c['child_id'] ] ) ) {
					$this->line( 1, 'CHIL', '@' . $c['child_id'] . '@' );
				}
			}
			foreach ( isset( $f_events[ $f['id'] ] ) ? $f_events[ $f['id'] ] : array() as $e ) {
				$this->event( $e, $ev_cites, $ev_notes );
			}
			$this->notes( 1, isset( $f_notes[ $f['id'] ] ) ? $f_notes[ $f['id'] ] : array() );
			$this->cites( 1, isset( $f_cites[ $f['id'] ] ) ? $f_cites[ $f['id'] ] : array() );
			$this->media( 1, 'F', $f['id'] );
		}

		/* SOUR */
		foreach ( $sources as $s ) {
			$this->line( 0, '@' . $s['id'] . '@ SOUR' );
			// The import fills a missing ABBR with the start of the title: not written back.
			$abbr = trim( $this->clean( $s['abbr'] ) );
			if ( '' !== $abbr && 0 === strpos( $this->clean( $s['source_title'] ), $abbr ) ) {
				$s['abbr'] = '';
			}
			foreach ( array( 'source_title' => 'TITL', 'originator' => 'AUTH', 'publication_facts' => 'PUBL', 'abbr' => 'ABBR', 'text' => 'TEXT' ) as $col => $tag ) {
				if ( '' !== trim( (string) $s[ $col ] ) ) {
					$this->text( 1, $tag, trim( (string) $s[ $col ] ) );
				}
			}
			$this->notes( 1, isset( $src_notes[ $s['id'] ] ) ? $src_notes[ $s['id'] ] : array() );
			$this->source_repos( isset( $src_repos[ $s['id'] ] ) ? $src_repos[ $s['id'] ] : array() );
			$this->media( 1, 'S', $s['id'] );
		}

		/* REPO */
		foreach ( $repos as $r ) {
			$this->line( 0, '@' . $r['id'] . '@ REPO' );
			$this->text( 1, 'NAME', trim( (string) $r['repo_name'] ) );
			$this->address( 1, $r['addr_id'] );
			$this->notes( 1, isset( $repo_notes[ $r['id'] ] ) ? $repo_notes[ $r['id'] ] : array() );
		}

		/* OBJE records still referenced */
		foreach ( array_keys( $this->media_used ) as $mid ) {
			if ( empty( $media[ $mid ] ) ) {
				continue;
			}
			$this->line( 0, '@' . $mid . '@ OBJE' );
			foreach ( $media[ $mid ] as $m ) {
				$this->text( 1, 'FILE', $this->file_ref( trim( (string) $m['file_ref'] ), (int) $m['wp_attachment_id'] ) );
				$this->line( 2, 'FORM', '' !== trim( (string) $m['form'] ) ? trim( $m['form'] ) : strtolower( pathinfo( wp_parse_url( (string) $m['file_ref'], PHP_URL_PATH ), PATHINFO_EXTENSION ) ) );
				if ( '' !== trim( (string) $m['media_type'] ) ) {
					$this->line( 3, 'TYPE', trim( $m['media_type'] ) );
				}
				if ( '' !== trim( (string) $m['title'] ) ) {
					$this->text( 2, 'TITL', trim( $m['title'] ) );
				}
			}
			$this->json_notes( 1, $media[ $mid ][0]['notes'] );
		}

		/* Photos added on persona pages */
		foreach ( $this->page_media as $mid => $pm ) {
			$this->line( 0, '@' . $mid . '@ OBJE' );
			$this->text( 1, 'FILE', $this->file_ref( $pm['url'], $pm['attachment'] ) );
			$ext = strtolower( pathinfo( (string) wp_parse_url( $pm['url'], PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			$this->line( 2, 'FORM', '' !== $ext ? $ext : 'jpg' );
			$this->line( 3, 'TYPE', 'photo' );
			if ( '' !== $pm['caption'] ) {
				$this->text( 2, 'TITL', $pm['caption'] );
			}
		}

		/* Shared NOTE records still referenced */
		foreach ( array_keys( $this->notes_used ) as $nid ) {
			$this->text( 0, '@' . $nid . '@ NOTE', trim( (string) $this->shared[ $nid ] ) );
		}

		$this->line( 0, 'TRLR' );
		$text = implode( "\r\n", $this->out ) . "\r\n";
		return '551' === $format ? $text : Rootspersona_Gedcom7::from_551( $text );
	}

	/* ------------------------------------------------------------------ */
	/* Pieces                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * One event or attribute with its details, citations and notes (level 1).
	 */
	protected function event( $e, $ev_cites, $ev_notes ) {
		$label = trim( $this->clean( $e['event_type'] ) );
		$key   = strtolower( $label );
		$descr = trim( (string) $e['classification'] );
		if ( isset( self::TAGS[ $key ] ) ) {
			$this->text( 1, self::TAGS[ $key ], $descr );
		} else {
			// Custom event: "1 EVEN <detail>" + "2 TYPE <label>".
			$this->text( 1, 'EVEN', $descr );
			if ( '' !== $label ) {
				$this->text( 2, 'TYPE', $label );
			}
		}
		if ( '' !== trim( (string) $e['event_date'] ) ) {
			// Written as stored, including the calendar escape (@#DJULIAN@).
			$this->line( 2, 'DATE', trim( $e['event_date'] ) );
		}
		$lat = isset( $e['place_lat'] ) ? trim( (string) $e['place_lat'] ) : '';
		$lon = isset( $e['place_long'] ) ? trim( (string) $e['place_long'] ) : '';
		if ( '' !== trim( (string) $e['place'] ) || '' !== $lat ) {
			$this->text( 2, 'PLAC', trim( (string) $e['place'] ) );
			if ( '' !== $lat && '' !== $lon ) {
				$this->line( 3, 'MAP' );
				$this->line( 4, 'LATI', $lat );
				$this->line( 4, 'LONG', $lon );
			}
		}
		$this->address( 2, isset( $e['addr_id'] ) ? $e['addr_id'] : 0 );
		foreach ( array( 'age' => 'AGE', 'cause' => 'CAUS', 'resp_agency' => 'AGNC', 'religious_aff' => 'RELI', 'restriction_notice' => 'RESN' ) as $col => $tag ) {
			if ( isset( $e[ $col ] ) && '' !== trim( (string) $e[ $col ] ) ) {
				$this->text( 2, $tag, trim( (string) $e[ $col ] ) );
			}
		}
		$this->notes( 2, isset( $ev_notes[ $e['id'] ] ) ? $ev_notes[ $e['id'] ] : array() );
		$this->cites( 2, isset( $ev_cites[ $e['id'] ] ) ? $ev_cites[ $e['id'] ] : array() );
		$this->media( 2, 'E', $e['id'] );
	}

	/**
	 * Source citations at a level: SOUR pointer, PAGE, QUAY, EVEN/ROLE, DATA TEXT.
	 */
	protected function cites( $level, $rows ) {
		foreach ( $rows as $c ) {
			if ( '' === (string) $c['source_id'] ) {
				continue;
			}
			$this->line( $level, 'SOUR', '@' . $c['source_id'] . '@' );
			if ( '' !== trim( (string) $c['source_page'] ) ) {
				$this->text( $level + 1, 'PAGE', trim( $c['source_page'] ) );
			}
			if ( '' !== trim( (string) $c['event_type'] ) ) {
				$this->text( $level + 1, 'EVEN', trim( $c['event_type'] ) );
				if ( '' !== trim( (string) $c['event_role'] ) ) {
					$this->text( $level + 2, 'ROLE', trim( $c['event_role'] ) );
				}
			}
			if ( '' !== trim( (string) $c['quay'] ) ) {
				$this->line( $level + 1, 'QUAY', trim( $c['quay'] ) );
			}
			$entry_date = trim( (string) ( $c['entry_date'] ?? '' ) );
			if ( '' !== $entry_date || '' !== trim( (string) $c['source_description'] ) ) {
				$this->line( $level + 1, 'DATA' );
				if ( '' !== $entry_date ) {
					$this->line( $level + 2, 'DATE', $entry_date );
				}
				foreach ( explode( "\n", str_replace( "\r", '', trim( (string) $c['source_description'] ) ) ) as $quote ) {
					if ( '' !== trim( $quote ) ) {
						$this->text( $level + 2, 'TEXT', trim( $quote ) );
					}
				}
			}
			$this->media( $level + 1, 'C', $c['id'] );
			$this->json_notes( $level + 1, isset( $c['notes'] ) ? $c['notes'] : '' );
		}
	}

	/**
	 * Notes kept inline as JSON [{"id":…} | {"text":…}].
	 */
	protected function json_notes( $level, $json ) {
		$list = '' !== (string) $json ? json_decode( (string) $json, true ) : null;
		if ( ! is_array( $list ) ) {
			return;
		}
		$rows = array();
		foreach ( $list as $item ) {
			$rows[] = array(
				'note_rec_id' => isset( $item['id'] ) ? $item['id'] : '',
				'note'        => isset( $item['text'] ) ? $item['text'] : '',
			);
		}
		$this->notes( $level, $rows );
	}

	/**
	 * Files to put into a GEDZIP archive with the text: name in the archive => file.
	 *
	 * @return array
	 */
	public function zip_files() {
		return $this->zip_files;
	}

	/**
	 * Where a media file is: in a GEDZIP archive, "media/<name>" when the site has
	 * the file; otherwise the reference as stored (the author's path or a web address).
	 */
	protected function file_ref( $ref, $attachment ) {
		if ( ! $this->zip_media || $attachment <= 0 ) {
			return $ref;
		}
		$path = get_attached_file( $attachment );
		if ( ! $path || ! file_exists( $path ) ) {
			return $ref;
		}
		$name = 'media/' . wp_basename( $path );
		$k    = 1;
		while ( isset( $this->zip_files[ $name ] ) && $this->zip_files[ $name ] !== $path ) {
			$name = 'media/' . pathinfo( $path, PATHINFO_FILENAME ) . '-' . ( ++$k ) . '.' . pathinfo( $path, PATHINFO_EXTENSION );
		}
		$this->zip_files[ $name ] = $path;
		return $name;
	}

	/**
	 * Photos put on a persona page by hand (picfile1… of its shortcode) that the
	 * GEDCOM did not bring: linked as media records of their own.
	 *
	 * @param string $id    Person.
	 * @param int    $page  Persona page.
	 * @param array  $media Media files of the tree (media id => rows).
	 */
	protected function page_photos( $id, $page, $media ) {
		if ( $page <= 0 ) {
			return;
		}
		$content = (string) get_post_field( 'post_content', $page );
		if ( ! preg_match( '/\[rootsPersona(\s[^\]]*?)?\/?\]/i', $content, $m ) ) {
			return;
		}
		// Attachments the person already has through the GEDCOM.
		$have = array();
		foreach ( isset( $this->media_links[ 'I|' . $id ] ) ? $this->media_links[ 'I|' . $id ] : array() as $mid ) {
			foreach ( isset( $media[ $mid ] ) ? $media[ $mid ] : array() as $row ) {
				$have[ (int) $row['wp_attachment_id'] ] = true;
			}
		}
		$atts = array();
		foreach ( Rootspersona_Media_Import::parse_atts( isset( $m[1] ) ? $m[1] : '' ) as $a ) {
			$atts[ strtolower( $a[0] ) ] = html_entity_decode( $a[1], ENT_QUOTES );
		}
		for ( $k = 1, $n = Rootspersona_Persona_Helper::pic_count( array_keys( $atts ) ); $k <= $n; $k++ ) {
			$url = isset( $atts[ 'picfile' . $k ] ) ? trim( $atts[ 'picfile' . $k ] ) : '';
			if ( '' === $url || ! preg_match( '#^(https?:)?//#i', $url ) || false !== strpos( $url, 'silhouette' ) ) {
				continue;
			}
			$att = (int) attachment_url_to_postid( $url );
			if ( $att && isset( $have[ $att ] ) ) {
				continue;
			}
			$mid                      = 'W' . ( count( $this->page_media ) + 1 );
			$this->page_media[ $mid ] = array(
				'url'        => 0 === strpos( $url, '//' ) ? 'https:' . $url : $url,
				'caption'    => trim( wp_strip_all_tags( isset( $atts[ 'piccap' . $k ] ) ? $atts[ 'piccap' . $k ] : '' ) ),
				'attachment' => $att,
			);
			$this->line( 1, 'OBJE', '@' . $mid . '@' );
		}
	}

	/**
	 * The genealogy program's code of the record, so the next program (and the next
	 * import here) still knows the person: _UID, or _FSFTID for a FamilySearch id.
	 */
	protected function code( $uid ) {
		$uid = trim( (string) $uid );
		if ( '' === $uid ) {
			return;
		}
		if ( 0 === strpos( $uid, 'FS:' ) ) {
			$this->line( 1, '_FSFTID', substr( $uid, 3 ) );
		} else {
			$this->line( 1, '_UID', $uid );
		}
	}

	/**
	 * Media links (OBJE pointers) of an owner.
	 *
	 * @param int    $level
	 * @param string $type I, F, S, E, C
	 * @param string $owner
	 */
	protected function media( $level, $type, $owner ) {
		$key = $type . '|' . $owner;
		if ( empty( $this->media_links[ $key ] ) ) {
			return;
		}
		foreach ( $this->media_links[ $key ] as $mid ) {
			$this->line( $level, 'OBJE', '@' . $mid . '@' );
			$this->media_used[ $mid ] = true;
		}
	}

	/**
	 * Address structure (ADDR with its parts) and the phone, e-mail, fax and
	 * web lines that go beside it.
	 *
	 * @param int $level
	 * @param int $id Address row id.
	 */
	protected function address( $level, $id ) {
		$id = (int) $id;
		if ( ! $id || ! isset( $this->addresses[ $id ] ) ) {
			return;
		}
		$a    = $this->addresses[ $id ];
		$full = trim( (string) $a['addr'] );
		$parts = array( 'line1' => 'ADR1', 'line2' => 'ADR2', 'line3' => 'ADR3', 'city' => 'CITY', 'ctry_subentity' => 'STAE', 'postal_code' => 'POST', 'ctry' => 'CTRY' );
		$has_parts = false;
		foreach ( $parts as $col => $tag ) {
			$has_parts = $has_parts || '' !== trim( (string) $a[ $col ] );
		}
		if ( '' !== $full || $has_parts ) {
			$this->text( $level, 'ADDR', $full );
			foreach ( $parts as $col => $tag ) {
				if ( '' !== trim( (string) $a[ $col ] ) ) {
					$this->text( $level + 1, $tag, trim( $a[ $col ] ) );
				}
			}
		}
		foreach ( array( 'phone' => 'PHON', 'email' => 'EMAIL', 'fax' => 'FAX', 'www' => 'WWW' ) as $col => $tag ) {
			foreach ( array( 1, 2, 3 ) as $k ) {
				if ( isset( $a[ $col . $k ] ) && '' !== trim( (string) $a[ $col . $k ] ) ) {
					$this->text( $level, $tag, trim( $a[ $col . $k ] ) );
				}
			}
		}
	}

	/**
	 * Where a source is kept: REPO pointer with call numbers and notes.
	 *
	 * @param array $rows source_repo rows.
	 */
	protected function source_repos( $rows ) {
		$last = null;
		foreach ( $rows as $r ) {
			$repo = trim( (string) $r['repo_id'] );
			if ( $repo !== $last ) {
				$this->line( 1, 'REPO', '' !== $repo ? '@' . $repo . '@' : '' );
				$this->json_notes( 2, $r['notes'] );
				$last = $repo;
			}
			if ( '' !== trim( (string) $r['call_number'] ) ) {
				$this->text( 2, 'CALN', trim( $r['call_number'] ) );
				if ( '' !== trim( (string) $r['media_type'] ) ) {
					$this->line( 3, 'MEDI', trim( $r['media_type'] ) );
				}
			}
		}
	}

	/**
	 * Notes at a level: a pointer to a shared NOTE record, or the text itself.
	 */
	protected function notes( $level, $rows ) {
		foreach ( $rows as $n ) {
			$ref = trim( (string) $n['note_rec_id'] );
			if ( '' !== $ref && isset( $this->shared[ $ref ] ) ) {
				$this->line( $level, 'NOTE', '@' . $ref . '@' );
				$this->notes_used[ $ref ] = true;
			} elseif ( '' !== trim( (string) $n['note'] ) ) {
				$this->text( $level, 'NOTE', trim( (string) $n['note'] ) );
			}
		}
	}

	/**
	 * "Given /Surname/" as GEDCOM expects; built from the parts when the stored
	 * name has no slashes.
	 */
	protected function name_value( $n ) {
		$full = trim( (string) $n['personal_name'] );
		if ( false !== strpos( $full, '/' ) || '' === trim( (string) $n['surname'] ) ) {
			return $full;
		}
		return trim( trim( (string) $n['given'] ) . ' /' . trim( (string) $n['surname'] ) . '/' );
	}

	/**
	 * A plain line; the value is written as is (pointers, dates, codes).
	 */
	protected function line( $level, $tag, $value = '' ) {
		$value       = $this->clean( $value );
		$this->out[] = $level . ' ' . $tag . ( '' !== $value ? ' ' . $value : '' );
	}

	/**
	 * Valid UTF-8 without the broken last letter older imports left when they
	 * cut a value in the middle of a character.
	 *
	 * @param string $s
	 * @return string
	 */
	protected function clean( $s ) {
		$s = (string) $s;
		if ( ! mb_check_encoding( $s, 'UTF-8' ) ) {
			$s = mb_scrub( $s, 'UTF-8' );
		}
		return preg_replace( '/\x{FFFD}+$/u', '', $s );
	}

	/**
	 * A text value: a leading "@" doubled, new lines as CONT, long lines split with CONC
	 * between two non-space characters (so no space is lost).
	 */
	protected function text( $level, $tag, $value ) {
		$value = str_replace( array( "\r\n", "\r" ), "\n", (string) $value );
		// A value starting with "@" would read as a pointer: doubled there. Elsewhere (e-mail
		// addresses) a single "@" is what genealogy programs write and expect.
		$value = preg_replace( '/^@/m', '@@', $value );
		$parts = explode( "\n", $value );
		foreach ( $parts as $i => $part ) {
			$chunks = $this->split( $part, 200 );
			foreach ( $chunks as $j => $chunk ) {
				if ( 0 === $i && 0 === $j ) {
					$this->line( $level, $tag, $chunk );
				} elseif ( 0 === $j ) {
					$this->line( $level + 1, 'CONT', $chunk );
				} else {
					$this->line( $level + 1, 'CONC', $chunk );
				}
			}
		}
	}

	/**
	 * @param string $s
	 * @param int    $max characters
	 * @return string[]
	 */
	protected function split( $s, $max ) {
		$out = array();
		while ( mb_strlen( $s ) > $max ) {
			$cut = $max;
			// Move back while the cut would sit next to a space.
			while ( $cut > $max - 40 && ( ' ' === mb_substr( $s, $cut - 1, 1 ) || ' ' === mb_substr( $s, $cut, 1 ) ) ) {
				$cut--;
			}
			if ( $cut <= $max - 40 ) {
				$cut = $max;
			}
			$out[] = mb_substr( $s, 0, $cut );
			$s     = mb_substr( $s, $cut );
		}
		$out[] = $s;
		return $out;
	}

	/**
	 * Rows grouped by their "owner" column.
	 */
	protected function group( $rows ) {
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['owner'] ][] = $r;
		}
		return $out;
	}

	/**
	 * Individuals an anonymous visitor may not see (living, private, excluded).
	 *
	 * @param int $batch
	 * @return array "id" => true
	 */
	protected function private_ids( $batch ) {
		global $wpdb;
		$options = get_option( 'rootspersona_plugin' );
		$options = is_array( $options ) ? $options : array();
		$options += array(
			'privacy_living'  => false,
			'privacy_default' => false,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ri.id, IFNULL(rio.privacy_code,'Def') AS privacy FROM {$wpdb->prefix}rootspersona_indi ri LEFT JOIN {$wpdb->prefix}rootspersona_indi_option rio ON rio.indi_id = ri.id AND rio.indi_batch_id = ri.batch_id WHERE ri.batch_id = %d", $batch ), ARRAY_A );
		// Pages the site reserves for members ("permissions" page setting).
		$members = $wpdb->get_col( $wpdb->prepare( "SELECT ri.id FROM {$wpdb->prefix}rootspersona_indi ri JOIN {$wpdb->postmeta} pm ON pm.post_id = ri.wp_page_id AND pm.meta_key = 'permissions' AND pm.meta_value = 'true' WHERE ri.batch_id = %d", $batch ) );
		$dates = $wpdb->get_results( $wpdb->prepare( "SELECT rie.indi_id AS id, red.event_type AS t, red.event_date AS d FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id WHERE rie.indi_batch_id = %d AND (UPPER(red.event_type) LIKE %s OR UPPER(red.event_type) LIKE %s)", $batch, 'BIRT%', 'DEAT%' ), ARRAY_A );
		// phpcs:enable
		$bd = array();
		foreach ( $dates as $d ) {
			$k = 0 === strpos( strtoupper( $d['t'] ), 'DEAT' ) ? 'death_date' : 'birth_date';
			if ( empty( $bd[ $d['id'] ][ $k ] ) ) {
				$bd[ $d['id'] ][ $k ] = (string) $d['d'];
			}
		}
		$out = array_fill_keys( $members, true );
		foreach ( $rows as $r ) {
			$persona             = new Rootspersona_Persona();
			$persona->id         = $r['id'];
			$persona->batch_id   = $batch;
			$persona->privacy    = $r['privacy'];
			$persona->birth_date = isset( $bd[ $r['id'] ]['birth_date'] ) ? $bd[ $r['id'] ]['birth_date'] : '';
			$persona->death_date = isset( $bd[ $r['id'] ]['death_date'] ) ? $bd[ $r['id'] ]['death_date'] : '';
			$restricted = Rootspersona_Persona_Helper::EXC === $r['privacy']
				|| Rootspersona_Persona_Helper::is_restricted( Rootspersona_Persona_Helper::GUEST, Rootspersona_Persona_Helper::score_persona( $persona, $options ) );
			if ( $restricted ) {
				$out[ $r['id'] ] = true;
			}
		}
		return $out;
	}
}
