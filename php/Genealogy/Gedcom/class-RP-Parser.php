<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * \Genealogy\Gedcom\rpParser
 *
 * PHP version 5
 *
 * @category  File_Formats
 * @package   Genealogy_Gedcom
 * @author    Ed Thompson <ed@rootspersona.com>
 * @copyright 2010-2022 Ed Thompson
 * @license   http://www.opensource.org/licenses/Apache2.0.php Apache License
 * @version   SVN: $Id: Parser.php 303 2010-04-12 12:40:46Z ed4becky $
 * @link
 */
//require_once 'RP_Ansel2Unicode.php';
/**
 * Main class RP_for Genealogy_Gedcom
 *
 * @category  File_Formats
 * @package   Genealogy_Gedcom
 * @author    Ed Thompson <ed@rootspersona.com>
 * @copyright 2010-2022 Ed Thompson
 * @license   http://www.opensource.org/licenses/Apache2.0.php Apache License
 * @link
 */
class Rootspersona_Parser
{
    /**
     * Name of the(to be) processed gedcom file
     *
     * @var string $gedcomFilename
     */
    var $gedcom_filename;
    /**
     * Version of the gedcom File
     * determiend after the Header has been parsed
     *
     * @var string $Ver
     */
    var $gedcom_version;

    var $char_set = 'ANSEL';
    /**
     * Collection of 'base' objects
     * representing the records at a
     * depth of zero.
     *
     * @var array $gedComObjects
     */
    var $gedcom_objects = array('HeaderRec' => '', 'SubnRec' => '', 'FamRecs' => array(), 'IndiRecs' => array(), 'MediaRecs' => array(), 'NoteRecs' => array(), 'RepoRecs' => array(), 'SrcRecs' => array(), 'SubmRecs' => array());
    var $ansel_converter = null;

    /**
     * Reads a file into an array.
     * Validates the contents of the file.
     * Parses the records into a tree of nodes.
     * Parses the tree into objects.
     *
     * Thin wrapper around parse_with_budget() that runs to completion in a single
     * call (no time budget). Kept for backward compatibility with any caller that
     * still wants the whole file processed synchronously.
     *
     * @param string $Filename name of file to be parsed
     *
     * @return void
     * @throws FileException
     * @access public
     * @since Method available since Release 0.0.1
     */
    public function parse($_filename, $callback_class = null)
    {
        $this->parse_with_budget($_filename, $callback_class, null, null);
    }

    /**
     * Resumable variant of parse(). Reads and dispatches top-level GEDCOM records
     * starting either at the beginning of the file (when $resume_state is null) or
     * from a previously saved position, and stops either at end-of-file/TRLR or
     * once $time_budget_seconds has elapsed since the call started — whichever
     * comes first. Callers use the returned state to resume in a later call
     * (e.g. a subsequent HTTP request), so a large file can be imported across
     * many short requests instead of one long-running one.
     *
     * @param string      $_filename           Name of file to be parsed.
     * @param object|null $callback_class      Object receiving process_*() callbacks; defaults to $this.
     * @param array|null  $resume_state        Previous return value of this method, or null to start fresh.
     * @param float|null  $time_budget_seconds Max wall-clock seconds to spend before pausing, or null for no limit.
     *
     * @return array {
     *     @type bool        $done            True once TRLR was reached.
     *     @type int         $processed       Number of top-level records processed in this call.
     *     @type int         $offset          (when not done) Byte offset to resume from.
     *     @type string      $carry_line      (when not done) First line of the next record to parse.
     *     @type string      $char_set        (when not done) Character set detected from the header.
     *     @type string      $gedcom_version  (when not done) GEDCOM version detected from the header.
     * }
     * @throws FileException
     * @access public
     */
    public function parse_with_budget($_filename, $callback_class = null, $resume_state = null, $time_budget_seconds = null)
    {
        // `auto_detect_line_endings` is deprecated in PHP 8.1+.
        // Keep it only for older runtimes where it can help with mixed line endings.
        if ( defined( 'PHP_VERSION_ID' ) && PHP_VERSION_ID < 80100 && function_exists( 'ini_set' ) ) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- legacy compatibility for old PHP.
            ini_set( 'auto_detect_line_endings', '1' );
        }
        $this->gedcom_filename = $_filename;
        $callback = ($callback_class === null ? $this : $callback_class);
        $start_time = microtime(true);
        $processed = 0;
        $line = null;
        try {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- parser reads uploaded GEDCOM file directly.
            if (($fp = fopen($this->gedcom_filename, 'r')) !== false) {
                if ($resume_state === null) {
                    $carry_line = $this->import_header($fp, array($callback, 'process_header'));
                } else {
                    $this->char_set = $resume_state['char_set'];
                    $this->gedcom_version = $resume_state['gedcom_version'];
                    fseek($fp, $resume_state['offset']);
                    $carry_line = $resume_state['carry_line'];
                }
                while (true) {
                    $buffer = array($this->convert_to_utf8($carry_line));
                    while (!feof($fp)) {
                        $line = trim(fgets($fp, 1024));
                        if ($line != ''
                            && $line[0] != '0'
                        ) {
                            $buffer[] = $this->convert_to_utf8($line);
                        } else {
                            $gedcom_tree = null;
                            $this->create_tree($buffer, 0, 0, $gedcom_tree);
                            $this->parse_tree($gedcom_tree, $callback);
                            $processed++;
                            unset($gedcom_tree);
                            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running GEDCOM parsing task.
                            set_time_limit(60);
                            $carry_line = $line;
                            break;
                        }
                    }
                    if ($line === null) $line = $carry_line;
                    if (strpos($line, '0 TRLR') !== false) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes GEDCOM stream.
                        fclose($fp);
                        return array(
                            'done'      => true,
                            'processed' => $processed,
                        );
                    } else if (feof($fp)) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes GEDCOM stream.
                        fclose($fp);
                        throw new Rootspersona_File_Exception('Invalid GEDCOM file: invalid TRLR record.');
                    }
                    if ($time_budget_seconds !== null && (microtime(true) - $start_time) >= $time_budget_seconds) {
                        $offset = ftell($fp);
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes GEDCOM stream.
                        fclose($fp);
                        return array(
                            'done'           => false,
                            'processed'      => $processed,
                            'offset'         => $offset,
                            'carry_line'     => $carry_line,
                            'char_set'       => $this->char_set,
                            'gedcom_version' => $this->gedcom_version,
                        );
                    }
                }
            } else {
                throw new Rootspersona_File_Exception('Cannot open file ' . $this->gedcom_filename);
            }
        } catch (Exception $e) {
            throw $e;
        }
    }


    /**
     * @todo Description of function importHeader
     * @param  & $fp
     * @param  $processHeader
     * @return
     */
    function import_header(&$fp, $process_header)
    {
        if (feof($fp)) {
            throw new Rootspersona_File_Exception('Invalid GEDCOM file: invalid HEAD record.');
        }
        $line = trim(fgets($fp, 1024));
        if (($line != '')
            && (strpos($line, '0 HEAD') !== false)
        ) {
            $buffer[] = $line;
            while (!feof($fp)) {
                $line = trim(fgets($fp, 1024));
                if ($line[0] == '0') {
                    break;
                } else if ($line != ''
                    && $line[0] != '0'
                ) {
                    $buffer[] = $line;
                }
            }
            $gedcom_tree = null;
            $this->create_tree($buffer, 0, 0, $gedcom_tree);
            $this->parse_header($gedcom_tree, $process_header);
        } else {
            throw new Rootspersona_File_Exception('Invalid GEDCOM file: invalid HEAD record.');
        }
        return $line;
    }

    /**
     * Creates a tree of nodes.  Designed for recursion.
     *
     * Each node is an array.
     *
     * A branch node is a two dimensional array
     * consisting of a string and an array of one
     * or more child nodes.
     *
     * A leaf node is a one dimensional array
     * consisting of a string.
     *
     * By making the leaf a node(array),
     * it can be turned into a branch if needed.
     *
     * @param array $records contains lines being parsed
     * @param int $idx indicates current offset to be parsed in $records
     * @param int $depth indicates current depth to be parsed
     * @param array $tree empty container for records to be parsed
     *                        at current depth for the current parent
     *
     * @return int  $idx      index of last record created
     */
    private function create_tree($records, $idx, $depth, &$tree)
    {
        // the first call is always at the right depth.
        $tree[] = array($records[$idx]);
        $idx++;
        $cnt = count($records);
        while ($idx < $cnt) {
            // depth indicator can only be(0-99)
            // so we grab 2 digits or 1 digit and strip space
            $rec_depth = trim(substr($records[$idx], 0, 2));
            if ($rec_depth < $depth) {
                // need to go back to the recursive parent
                break;
            } else if ($rec_depth > $depth) {
                // need to recurse forward
                $off = sizeof($tree) - 1;
                // will need an array for the next lvl
                $tree[$off][1] = array();
                $idx = $this->create_tree($records, $idx, $rec_depth, $tree[$off][1]);
            } else {
                //stay here for another round
                $tree[] = array($records[$idx]);
                $idx++;
            }
        }
        // each recursive parent will test and find eof
        return $idx;
    }

    /**
     * Creates the Header Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_header($tree, $process_header)
    {
        $rec = new Rootspersona_Header_Record();
        $rec->parse_tree($tree, null);
        $this->gedcom_version = $rec->ged_c->ver_nbr;
        $this->char_set = $rec->character_set;
        call_user_func($process_header, $rec);
    }

    /**
     * @todo Description of function convertToUTF8
     * @param  $str
     * @return
     */
    function convert_to_utf8($str)
    {
        switch ($this->char_set) {
            case 'UTF8':
            case 'UTF-8':
                return $str;
            case 'ANSEL':
                if ($this->ansel_converter === null) $this->ansel_converter = new Rootspersona_Ansel2_Unicode();
                return $this->ansel_converter->convert($str);
            case 'ANSI':
                return mb_convert_encoding($str, 'UTF-8', 'CP1252');
            case 'ASCII':
                return mb_convert_encoding($str, 'UTF-8', 'ASCII');
            case 'ISO-8859-1':
                return mb_convert_encoding($str, 'UTF-8', 'ISO-8859-1');
            case 'IBMPC':
            case 'IBM WINDOWS':
                // Note:The IBMPC character set is not allowed.
                // This character set cannot be interpreted properly
                // without knowing which code page the sender was using.
                // we will fall thru to default and hope for the best

            default:
                return mb_convert_encoding($str, 'UTF-8');
        }
    }

    /**
     * Creates objects FROM tree nodes
     *
     * @param array $tree the populated tree of records
     *
     * @return void
     */
    private function parse_tree($tree, $callback)
    {
        foreach ($tree as $row) {
            if ( class_exists( 'Rootspersona_Log' ) ) {
                Rootspersona_Log::set_context( $row[0] );
            }
            if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ SUBN/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_submission($row, array($callback, 'process_submission'));
            } else if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ FAM/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_family($row, array($callback, 'process_family'));
            } else if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ INDI/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_individual($row, array($callback, 'process_individual'));
            } else if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ OBJE/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_media($row, array($callback, 'process_media'));
            } else if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ NOTE/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_note($row, array($callback, 'process_note'));
            } else if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ REPO/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_repository($row, array($callback, 'process_repository'));
            } else if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ SOUR/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_source($row, array($callback, 'process_source'));
            } else if (preg_match('/0 @[A-Z, a-z, 0-9, :, !, -]*@ SUBM/Us', $row[0])) { // Modified by Horacio (lower case s)
                $this->parse_submitter($row, array($callback, 'process_submitter'));
            }
        }
    }

    /**
     * Creates the Submission Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_submission($tree, $process_submission)
    {
        $rec = new Rootspersona_Submission_Record();
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_submission, $rec);
    }

    /**
     * Creates the Family Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_family($tree, $process_family)
    {
        $rec = new Rootspersona_Family_Record();
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_family, $rec, array());
    }

    /**
     * Creates the Individual Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_individual($tree, $process_individual)
    {
        $rec = new Rootspersona_Individual_Record();
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_individual, $rec, array());
    }

    /**
     * Creates the Media Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_media($tree, $process_media)
    {
        $rec = new Rootspersona_Media_Record($process_media);
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_media, $rec);
    }

    /**
     * Creates the Note Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_note($tree, $process_note)
    {
        $rec = new Rootspersona_Note_Record();
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_note, $rec);
    }

    /**
     * Creates the Repository Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_repository($tree, $process_repository)
    {
        $rec = new Rootspersona_Repository_Record();
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_repository, $rec);
    }

    /**
     * Creates the Source Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_source($tree, $process_source)
    {
        $rec = new Rootspersona_Source_Record();
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_source, $rec);
    }

    /**
     * Creates the Submitter Object
     *
     * @param array $tree hierarchical record data
     *
     * @return void
     */
    private function parse_submitter($tree, $process_submitter)
    {
        $rec = new Rootspersona_Submitter_Record();
        $rec->parse_tree(array($tree), $this->gedcom_version);
        call_user_func($process_submitter, $rec);
    }

    /**
     * @todo Description of function processHeader
     * @param  $rec
     */
    function process_header($rec)
    {
        $this->gedcom_objects['HeaderRec'] = $rec;
    }

    /**
     * @todo Description of function processSubmission
     * @param  $rec
     */
    function process_submission($rec)
    {
        $this->gedcom_objects['SubnRec'] = $rec;
    }

    /**
     * @todo Description of function processFamily
     * @param  $rec
     */
    function process_family($rec, $options)
    {
        $this->gedcom_objects['FamRecs']["$rec->id"] = $rec;
    }

    /**
     * @todo Description of function processIndividual
     * @param  $rec
     */
    function process_individual($rec, $options)
    {
        $this->gedcom_objects['IndiRecs']["$rec->id"] = $rec;
    }

    /**
     * @todo Description of function processMedia
     * @param  $rec
     */
    function process_media($rec)
    {
        $this->gedcom_objects['MediaRecs']["$rec->id"] = $rec;
    }

    /**
     * @todo Description of function processNote
     * @param  $rec
     */
    function process_note($rec)
    {
        $this->gedcom_objects['NoteRecs']["$rec->id"] = $rec;
    }

    /**
     * @todo Description of function processRepository
     * @param  $rec
     */
    function process_repository($rec)
    {
        $this->gedcom_objects['RepoRecs']["$rec->id"] = $rec;
    }

    /**
     * @todo Description of function processSource
     * @param  $rec
     */
    function process_source($rec)
    {
        $this->gedcom_objects['SrcRecs']["$rec->id"] = $rec;
    }

    /**
     * @todo Description of function processSubmitter
     * @param  $rec
     */
    function process_submitter($rec)
    {
        $this->gedcom_objects['SubmRecs']["$rec->id"] = $rec;
    }

    /**
     * Creates a string representation of the object
     *
     * @return string  contains string representation of each
     *                 public field in the object
     *
     * @access public
     * @since Method available since Release 0.0.1
     */
    function __toString()
    {
        $str = 'Gedcom Filename->' . Basename($this->gedcom_filename);
        $str .= "\nGedcom Version->" . $this->gedcom_version;
        return $str;
    }
}
