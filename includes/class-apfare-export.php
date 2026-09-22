<?php
/**
 * AP Family Research - Export service (Work Package 6).
 *
 * THE WALK-AWAY GUARANTEE (spec-04 Section 3; build brief 4.8 / red line 3):
 * everything the workbench holds can always be exported, in open, re-usable
 * formats, with nothing trapped and nothing silently dropped. As-recorded
 * values leave VERBATIM; transcripts are byte-faithful; negative/nil results
 * are included; provenance is preserved.
 *
 * Two shapes:
 *   - CSV per table (research log, artefacts, ...) - keyset-paged, so a
 *     50,000-row table never lands in memory at once.
 *   - Full archive - a TAR carrying every table as CSV, every artefact's
 *     binary(ies) with a human-readable metadata sidecar, a dossier per
 *     question, and a plain-English orientation note for a non-genealogist
 *     successor. Files are copied in bounded chunks: peak memory is one DB
 *     batch or one copy buffer, whatever the archive size, and there is no
 *     ZIP 65,535-entry ceiling. TAR is chosen over ZIP deliberately: it
 *     streams natively with O(1) memory and needs no PHP extension
 *     (ZipArchive is not guaranteed on a self-hosted box).
 *
 * FAIL CLOSED: an export is complete, or it is not delivered as complete.
 * Every database read is checked (a failed read and an empty page look alike
 * otherwise), every write is checked for a short or failed write, and every
 * file an artefact references must be present and readable. Nothing is sent
 * until the whole export has been assembled: the table CSVs and text members
 * go to a guarded working folder and every media file is checked first, so
 * those failures reach the download handler before a byte of the download has
 * left. The handler then sends an exact Content-Length, so a failure while
 * sending leaves a download the browser reports as incomplete - never a tar
 * that looks finished.
 *
 * Column lists come from SHOW COLUMNS at run time, so a future apfare_ column
 * is exported automatically - "nothing dropped" holds even as the schema
 * grows. Reads are of the plugin's OWN apfare_ tables (direct SQL is fine -
 * they are ours); the promoted-fact lookups for sidecars/dossiers go through
 * the core API, never SQL against core tables.
 *
 * Export is an admin action behind APFARE_Admin::CAP - private by definition,
 * no public surface.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This service streams: it copies files in bounded chunks and writes a tar
// block by block, checking every write. WP_Filesystem has no streaming API -
// its read/write pull a whole file into memory, which would defeat the
// memory-bounded design for the 50,000-artefact target. The raw stream
// primitives are therefore deliberate here.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fread
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_filesize

/**
 * Export service.
 *
 * @since 0.1.0
 */
class APFARE_Export {

	/**
	 * DB page size for keyset-paged reads (bounds peak memory).
	 *
	 * @var int
	 */
	const BATCH = 500;

	/**
	 * Byte buffer for chunked file copying into the tar stream.
	 *
	 * @var int
	 */
	const COPY_CHUNK = 65536;

	/**
	 * Largest member size a USTAR header can record (eleven octal digits).
	 *
	 * @var int
	 */
	const TAR_MAX_SIZE = 8589934591;

	// ── CSV: table dumps ──────────────────────────────────────────────────────

	/**
	 * Column names for one of our tables, in schema order (authoritative -
	 * a new column is picked up automatically, so nothing is ever dropped).
	 *
	 * @param  string $table Fully-qualified table name.
	 * @return string[] Empty when the columns could not be read.
	 */
	public static function columns_of( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; schema introspection, identifier bound via %i.
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		return APFARE_DB::read_failed() ? array() : (array) $columns;
	}

	/**
	 * Keyset-paged iterator over a workbench table (id ascending). Holds at
	 * most one BATCH of rows at a time - the memory guarantee for exports at
	 * the 5,000-50,000 scale target. A failed page read stops the walk with an
	 * error instead of ending it as if the table were finished.
	 *
	 * @param  string   $table    Fully-qualified table name.
	 * @param  callable $callback Receives each row object; may return a
	 *                            WP_Error to stop the walk.
	 * @param  int      $batch    Page size (defaults to BATCH).
	 * @return true|WP_Error
	 */
	public static function each_row( $table, $callback, $batch = self::BATCH ) {
		global $wpdb;
		$batch   = max( 1, (int) $batch );
		$gedcom  = APFARE_Dataset::GEDCOM;
		$last_id = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; keyset paging, identifier via %i.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE gedcom = %s AND id > %d ORDER BY id ASC LIMIT %d', $table, $gedcom, $last_id, $batch ) );
			if ( APFARE_DB::read_failed() || ! is_array( $rows ) ) {
				return self::read_error( $table );
			}
			foreach ( $rows as $row ) {
				$done = call_user_func( $callback, $row );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				$last_id = (int) $row->id;
			}
			$count = count( $rows );
		} while ( $count === $batch );
		return true;
	}

	/**
	 * Write a table to an open stream as CSV (header row + every row,
	 * verbatim), checking every read and write.
	 *
	 * @param  resource $handle Open write stream.
	 * @param  string   $table  Fully-qualified table name.
	 * @param  int      $batch  Page size.
	 * @return int|WP_Error Bytes written, or the failure.
	 */
	public static function write_table_csv( $handle, $table, $batch = self::BATCH ) {
		$columns = self::columns_of( $table );
		if ( empty( $columns ) ) {
			return self::read_error( $table );
		}
		$line = self::csv_line( $columns );
		if ( false === $line || ! self::write_all( $handle, $line ) ) {
			return self::write_error();
		}
		$bytes = strlen( $line );
		$done  = self::each_row(
			$table,
			function ( $row ) use ( $handle, $columns, &$bytes ) {
				$fields = array();
				foreach ( $columns as $col ) {
					$fields[] = isset( $row->$col ) && null !== $row->$col ? (string) $row->$col : '';
				}
				$line = self::csv_line( $fields );
				if ( false === $line || ! self::write_all( $handle, $line ) ) {
					return self::write_error();
				}
				$bytes += strlen( $line );
				return true;
			},
			$batch
		);
		return is_wp_error( $done ) ? $done : $bytes;
	}

	/**
	 * Write one CSV row with the estate's explicit control chars. Values are
	 * written exactly as stored (verbatim); fgetcsv with the same three chars
	 * reads them back byte-identical.
	 *
	 * @param  resource $handle Open write stream.
	 * @param  array    $fields Row fields.
	 * @return bool Whether the whole row was written.
	 */
	public static function fputcsv( $handle, $fields ) {
		$line = self::csv_line( $fields );
		return false !== $line && self::write_all( $handle, $line );
	}

	/**
	 * One CSV row as a string, so its full length is known and a short write
	 * can be detected (fputcsv() itself reports only what it managed to write).
	 *
	 * @param  array $fields Row fields.
	 * @return string|false
	 */
	public static function csv_line( $fields ) {
		static $buffer = null;
		if ( null === $buffer ) {
			$buffer = fopen( 'php://temp', 'w+b' );
		}
		if ( ! $buffer || ! ftruncate( $buffer, 0 ) || ! rewind( $buffer ) ) {
			return false;
		}
		if ( false === fputcsv( $buffer, (array) $fields, ',', '"', '\\' ) || ! rewind( $buffer ) ) {
			return false;
		}
		return stream_get_contents( $buffer );
	}

	/**
	 * Write a whole string, treating a short or failed write as failure.
	 *
	 * @param  resource $handle Open write stream.
	 * @param  string   $data   Bytes to write.
	 * @return bool
	 */
	public static function write_all( $handle, $data ) {
		$data   = (string) $data;
		$length = strlen( $data );
		$done   = 0;
		while ( $done < $length ) {
			$written = fwrite( $handle, 0 === $done ? $data : substr( $data, $done ) );
			if ( false === $written || 0 === $written ) {
				return false;
			}
			$done += $written;
		}
		return true;
	}

	/**
	 * Write one table's CSV (UTF-8 BOM first, so accented as-recorded values
	 * read correctly in Excel) to a new guarded working folder, ready to send.
	 *
	 * @param  string $table Fully-qualified table name.
	 * @param  int    $batch DB page size.
	 * @return array|WP_Error { dir, path, size } or the failure.
	 */
	public static function prepare_table_csv( $table, $batch = self::BATCH ) {
		$dir = self::work_dir();
		if ( ! $dir ) {
			return self::work_dir_error();
		}
		register_shutdown_function( array( __CLASS__, 'remove_work_dir' ), $dir );
		$path = $dir . '/export.csv';
		$size = self::write_csv_file( $path, $table, $batch );
		if ( is_wp_error( $size ) ) {
			self::remove_work_dir( $dir );
			return $size;
		}
		return array(
			'dir'  => $dir,
			'path' => $path,
			'size' => $size,
		);
	}

	/**
	 * Send a prepared file to an open stream, byte for byte.
	 *
	 * @param  string   $path File path.
	 * @param  int      $size Expected size in bytes.
	 * @param  resource $out  Open write stream.
	 * @return true|WP_Error
	 */
	public static function stream_file( $path, $size, $out ) {
		$in = fopen( $path, 'rb' );
		if ( ! $in ) {
			return self::file_error( wp_basename( $path ) );
		}
		$copied = self::copy_bytes( $in, $out, (int) $size );
		fclose( $in );
		return $copied;
	}

	/**
	 * Write a table's CSV with a BOM to a file, then confirm the file holds
	 * exactly what was written.
	 *
	 * @param  string $path  Target path.
	 * @param  string $table Fully-qualified table name.
	 * @param  int    $batch DB page size.
	 * @return int|WP_Error File size, or the failure.
	 */
	private static function write_csv_file( $path, $table, $batch ) {
		$fh = fopen( $path, 'wb' );
		if ( ! $fh ) {
			return self::file_error( wp_basename( $path ) );
		}
		$bom    = "\xEF\xBB\xBF";
		$bytes  = self::write_all( $fh, $bom ) ? self::write_table_csv( $fh, $table, $batch ) : self::write_error();
		$closed = fclose( $fh );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		clearstatcache( true, $path );
		$size = filesize( $path );
		if ( ! $closed || false === $size || strlen( $bom ) + $bytes !== $size ) {
			return self::write_error();
		}
		return (int) $size;
	}

	// ── Sidecar + dossier + readme (per-item strings, bounded) ────────────────

	/**
	 * The human-readable metadata sidecar for one artefact: every field
	 * verbatim, the transcription and the user's comments kept separate
	 * (Standard #26), provenance preserved, plus linked people and any
	 * promoted facts (read through the core API).
	 *
	 * The authoritative machine-faithful copy of every field is artefacts.csv;
	 * this sidecar travels beside the binary so a successor opening the folder
	 * sees what the item is without any software.
	 *
	 * @param  object $artefact Artefact row.
	 * @return string|WP_Error The text, or the read that failed.
	 */
	public static function artefact_sidecar_text( $artefact ) {
		$types = APFARE_Artefacts_Table::types();
		$type  = isset( $types[ $artefact->artefact_type ] ) ? $types[ $artefact->artefact_type ] : $artefact->artefact_type;

		$lines   = array();
		$lines[] = 'AP FAMILY RESEARCH - ARTEFACT SIDECAR';
		$lines[] = str_repeat( '=', 38 );
		$lines[] = 'Artefact ID: ' . $artefact->artefactID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$lines[] = 'Title:       ' . ( null !== $artefact->title ? $artefact->title : '(untitled)' );
		$lines[] = 'Type:        ' . $type;
		$lines[] = 'Tags:        ' . (string) $artefact->tags;
		$lines[] = 'Captured via: ' . $artefact->capture_source . ' on ' . $artefact->created_at;
		$lines[] = 'Triage:      ' . $artefact->triage_status;
		$lines[] = 'Source class (original/derivative): ' . ( null !== $artefact->source_class ? $artefact->source_class : 'not assessed' );
		$lines[] = 'Information class (primary/secondary): ' . ( null !== $artefact->information_class ? $artefact->information_class : 'not assessed' );

		$files = array();
		foreach ( APFARE_Artefacts_Table::attachments( $artefact ) as $att_id ) {
			$files[] = wp_basename( (string) get_attached_file( $att_id ) ) . '  (' . (string) wp_get_attachment_url( $att_id ) . ')';
		}
		$lines[] = '';
		$lines[] = 'FILES';
		$lines[] = str_repeat( '-', 5 );
		$lines[] = empty( $files ) ? '(no attached files - captured as data only)' : implode( "\n", $files );

		$lines[] = '';
		$lines[] = 'TRANSCRIPTION (the source\'s own words, verbatim)';
		$lines[] = str_repeat( '-', 47 );
		if ( null !== $artefact->transcription && '' !== $artefact->transcription ) {
			$lines[] = 'Provenance: ' . $artefact->transcription_source . ' / ' . $artefact->transcription_status
				. ( $artefact->transcription_date ? ' / ' . $artefact->transcription_date : '' );
			$lines[] = '';
			$lines[] = (string) $artefact->transcription;
		} else {
			$lines[] = '(none)';
		}

		$lines[] = '';
		$lines[] = 'COMMENTS (your own notes - kept separate from the transcription)';
		$lines[] = str_repeat( '-', 63 );
		$lines[] = ( null !== $artefact->comments && '' !== $artefact->comments ) ? (string) $artefact->comments : '(none)';

		// Linked people + promoted facts (core API reads).
		$links = APFARE_Person_Links_Table::get_by_artefact( (string) $artefact->artefactID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		if ( APFARE_DB::read_failed() ) {
			return self::read_error( APFARE_DB::person_links() );
		}
		if ( ! empty( $links ) ) {
			$lines[] = '';
			$lines[] = 'LINKED PEOPLE / PROMOTED FACTS';
			$lines[] = str_repeat( '-', 30 );
			foreach ( $links as $link ) {
				$row = APFARE_Person_Links_Table::person_label( $link );
				if ( APFARE_DB::read_failed() ) {
					return self::read_error( __( 'the family tree', 'ap-family-research' ) );
				}
				if ( ! empty( $link->promoted_eventID ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
					$row .= ' -> promoted as core event ' . $link->promoted_eventID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				} else {
					$row .= ' (' . $link->status . ')';
				}
				$lines[] = $row;
			}
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * A plain-text dossier for one question: the question, its reasoning and
	 * plan (verbatim), its plan steps, its people, and ALL its evidence -
	 * supporting, contradicting and negative alike, nothing filtered.
	 *
	 * @param  object $question Question row.
	 * @return string|WP_Error The text, or the read that failed.
	 */
	public static function question_dossier_text( $question ) {
		$statuses = APFARE_Questions_Table::statuses();
		$qtypes   = APFARE_Questions_Table::qtypes();
		$stances  = APFARE_Question_Evidence_Table::stances();
		$classes  = APFARE_Question_Evidence_Table::evidence_classes();
		$qid      = (string) $question->questionID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.

		$lines   = array();
		$lines[] = 'AP FAMILY RESEARCH - QUESTION DOSSIER';
		$lines[] = str_repeat( '=', 38 );
		$lines[] = $qid . '  ' . $question->title;
		$lines[] = 'Kind:   ' . ( isset( $qtypes[ $question->qtype ] ) ? $qtypes[ $question->qtype ] : $question->qtype );
		$lines[] = 'Status: ' . ( isset( $statuses[ $question->status ] ) ? $statuses[ $question->status ] : $question->status );

		$lines[] = '';
		$lines[] = 'REASONING';
		$lines[] = str_repeat( '-', 9 );
		$lines[] = ( null !== $question->narrative && '' !== $question->narrative ) ? (string) $question->narrative : '(none written yet)';

		$lines[] = '';
		$lines[] = 'RESEARCH PLAN';
		$lines[] = str_repeat( '-', 13 );
		$lines[] = ( null !== $question->plan && '' !== $question->plan ) ? (string) $question->plan : '(none written yet)';

		$steps = APFARE_Tasks_Table::get_by_question( $qid );
		if ( APFARE_DB::read_failed() ) {
			return self::read_error( APFARE_DB::tasks() );
		}
		if ( ! empty( $steps ) ) {
			$lines[] = '';
			$lines[] = 'PLAN STEPS';
			$lines[] = str_repeat( '-', 10 );
			foreach ( $steps as $step ) {
				$box     = 'done' === $step->status ? '[x]' : '[ ]';
				$where   = ! empty( $step->location_key ) ? ' - ' . $step->location_key : '';
				$lines[] = $box . ' ' . $step->description . $where;
			}
		}

		$people = APFARE_Questions_Table::people( $question );
		if ( ! empty( $people ) ) {
			$lines[] = '';
			$lines[] = 'PEOPLE';
			$lines[] = str_repeat( '-', 6 );
			foreach ( $people as $pair ) {
				$person = class_exists( 'AncestorPress\Core\People_Table' ) ? \AncestorPress\Core\People_Table::get_by_ref( $pair[0], $pair[1] ) : null;
				if ( $person || class_exists( 'AncestorPress\Core\People_Table' ) ) {
					if ( APFARE_DB::read_failed() ) {
						return self::read_error( __( 'the family tree', 'ap-family-research' ) );
					}
				}
				$name    = $person ? trim( trim( (string) $person->firstname ) . ' ' . trim( (string) $person->lastname ) ) : '';
				$lines[] = ( '' !== $name ? $name : $pair[1] ) . ' [' . $pair[1] . ' @ ' . $pair[0] . ']';
			}
		}

		$lines[]  = '';
		$lines[]  = 'EVIDENCE (for AND against - nothing filtered)';
		$lines[]  = str_repeat( '-', 44 );
		$evidence = APFARE_Question_Evidence_Table::get_by_question( $qid );
		if ( APFARE_DB::read_failed() ) {
			return self::read_error( APFARE_DB::question_evidence() );
		}
		if ( empty( $evidence ) ) {
			$lines[] = '(none linked yet)';
		} else {
			foreach ( $evidence as $link ) {
				$stance = isset( $stances[ $link->stance ] ) ? $stances[ $link->stance ] : $link->stance;
				$class  = null !== $link->evidence_class ? ( isset( $classes[ $link->evidence_class ] ) ? $classes[ $link->evidence_class ] : $link->evidence_class ) : 'unassessed';
				$label  = APFARE_Question_Evidence_Table::evidence_label( $link );
				if ( APFARE_DB::read_failed() ) {
					return self::read_error( APFARE_DB::artefacts() );
				}
				$lines[] = '[' . $stance . ' / ' . $class . '] ' . $label;
				if ( ! empty( $link->note ) ) {
					$lines[] = '    note: ' . $link->note;
				}
			}
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * The plain-English orientation note for a non-genealogist successor
	 * (build brief 4.8 - the "what happens to my research when I die"
	 * differentiator). Additive extra; describes what the archive holds and
	 * how to read it without any special software.
	 *
	 * @return string
	 */
	public static function orientation_readme() {
		$lines   = array();
		$lines[] = 'ABOUT THIS ARCHIVE';
		$lines[] = str_repeat( '=', 18 );
		$lines[] = '';
		$lines[] = 'This is a complete copy of a family-history research workbench,';
		$lines[] = 'exported from AP Family Research on ' . gmdate( 'j F Y' ) . '.';
		$lines[] = 'It belongs to whoever is reading this now. Nothing here needs the';
		$lines[] = 'original software, a login or the internet to read.';
		$lines[] = '';
		$lines[] = 'WHAT IS IN HERE';
		$lines[] = str_repeat( '-', 15 );
		$lines[] = '- research-log.csv   Every search that was done, where, and what came';
		$lines[] = '                     of it - including searches that found NOTHING,';
		$lines[] = '                     which are just as important to keep.';
		$lines[] = '- artefacts.csv      Every document, photo and note collected, with';
		$lines[] = '                     its transcription and remarks.';
		$lines[] = '- questions.csv      The research questions being worked on.';
		$lines[] = '- question-evidence.csv, tasks.csv, person-links.csv   The links';
		$lines[] = '                     between them.';
		$lines[] = '- media/             One folder per artefact, holding its original';
		$lines[] = '                     file(s) and a readable "-sidecar.txt" describing';
		$lines[] = '                     it in plain words.';
		$lines[] = '- questions/         A readable dossier for each research question.';
		$lines[] = '';
		$lines[] = 'The .csv files open in Excel, Numbers, Google Sheets or any text';
		$lines[] = 'editor. The .txt files open in any text editor. The photos and';
		$lines[] = 'scans open in anything.';
		$lines[] = '';
		$lines[] = 'HOW TO READ THE RESEARCH';
		$lines[] = str_repeat( '-', 24 );
		$lines[] = 'Start in the questions/ folder: each dossier states a question';
		$lines[] = 'someone was trying to answer, their reasoning, and the evidence for';
		$lines[] = 'and against. The media/ folder holds the actual documents. Nothing';
		$lines[] = 'has been cleaned up or changed - names, dates and places are kept';
		$lines[] = 'exactly as they were found.';
		$lines[] = '';
		return implode( "\n", $lines ) . "\n";
	}

	// ── Full archive: prepare, then send ──────────────────────────────────────

	/**
	 * Build the full archive and write it to an open stream (a temp file in
	 * tests, for example). Nothing is written to $out unless the whole
	 * archive was prepared.
	 *
	 * @param  resource $out   Open write stream.
	 * @param  int      $batch DB page size (small in tests to force paging).
	 * @return true|WP_Error
	 */
	public static function write_archive( $out, $batch = self::BATCH ) {
		$plan = self::prepare_archive( $batch );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$sent = self::stream_archive( $plan, $out );
		self::remove_work_dir( $plan['dir'] );
		return $sent;
	}

	/**
	 * Assemble everything the archive will hold, sending nothing: the table
	 * CSVs, the text members (readme, sidecars, dossiers) in one spool file,
	 * and a manifest listing every member in order - with every media file
	 * checked to be present and readable, and its size recorded. Memory stays
	 * bounded: members are listed on disk, not held in an array.
	 *
	 * @param  int $batch DB page size.
	 * @return array|WP_Error Plan { dir, manifest, spool, size, members } - size
	 *                        is the exact byte length of the tar - or the failure.
	 */
	public static function prepare_archive( $batch = self::BATCH ) {
		$dir = self::work_dir();
		if ( ! $dir ) {
			return self::work_dir_error();
		}
		// The working copies can hold personal data: remove them however the
		// request ends, including a dropped connection.
		register_shutdown_function( array( __CLASS__, 'remove_work_dir' ), $dir );

		$plan    = array(
			'dir'      => $dir,
			'manifest' => $dir . '/manifest.txt',
			'spool'    => $dir . '/members.bin',
			'size'     => 1024, // The two end-of-archive blocks.
			'members'  => 0,
			'offset'   => 0,
		);
		$handles = array(
			'manifest' => fopen( $plan['manifest'], 'wb' ),
			'spool'    => fopen( $plan['spool'], 'wb' ),
		);
		$built   = ( $handles['manifest'] && $handles['spool'] ) ? self::build_members( $plan, $handles, (int) $batch ) : self::file_error( 'manifest' );
		$closed  = true;
		foreach ( $handles as $handle ) {
			if ( $handle ) {
				$closed = fclose( $handle ) && $closed;
			}
		}
		if ( ! is_wp_error( $built ) ) {
			clearstatcache();
			if ( ! $closed || filesize( $plan['spool'] ) !== $plan['offset'] ) {
				$built = self::write_error();
			}
		}
		if ( is_wp_error( $built ) ) {
			self::remove_work_dir( $dir );
			return $built;
		}
		unset( $plan['offset'] );
		return $plan;
	}

	/**
	 * Send a prepared archive: every member in manifest order, each padded to
	 * whole tar blocks, then the end-of-archive marker. Stops at the first
	 * read or write that falls short.
	 *
	 * @param  array    $plan What prepare_archive() returned.
	 * @param  resource $out  Open write stream.
	 * @return true|WP_Error
	 */
	public static function stream_archive( $plan, $out ) {
		$manifest = fopen( $plan['manifest'], 'rb' );
		$spool    = fopen( $plan['spool'], 'rb' );
		$result   = ( $manifest && $spool ) ? true : self::file_error( 'manifest' );
		$sent     = 0;
		while ( true === $result ) {
			$line = fgets( $manifest );
			if ( false === $line ) {
				break;
			}
			$parts = explode( "\t", rtrim( $line, "\n" ) );
			if ( 4 !== count( $parts ) ) {
				$result = self::file_error( 'manifest' );
				break;
			}
			$result = self::send_member( $out, $spool, $parts[0], rawurldecode( $parts[3] ), (int) $parts[1], rawurldecode( $parts[2] ) );
			++$sent;
		}
		if ( true === $result && $sent !== (int) $plan['members'] ) {
			$result = self::file_error( 'manifest' );
		}
		if ( true === $result && ! self::write_all( $out, str_repeat( "\0", 1024 ) ) ) {
			$result = self::write_error();
		}
		foreach ( array( $manifest, $spool ) as $handle ) {
			if ( $handle ) {
				fclose( $handle );
			}
		}
		return $result;
	}

	/**
	 * List every member of the archive, in order.
	 *
	 * @param  array $plan    Plan being built (by reference).
	 * @param  array $handles Open manifest and spool handles.
	 * @param  int   $batch   DB page size.
	 * @return true|WP_Error
	 */
	private static function build_members( &$plan, $handles, $batch ) {
		// 1. Table CSVs, each written to its own file first.
		$tables = array(
			'research-log'      => APFARE_DB::research_log(),
			'artefacts'         => APFARE_DB::artefacts(),
			'questions'         => APFARE_DB::questions(),
			'question-evidence' => APFARE_DB::question_evidence(),
			'tasks'             => APFARE_DB::tasks(),
			'person-links'      => APFARE_DB::person_links(),
		);
		foreach ( $tables as $name => $table ) {
			$path = $plan['dir'] . '/' . $name . '.csv';
			$size = self::write_csv_file( $path, $table, $batch );
			if ( is_wp_error( $size ) ) {
				return $size;
			}
			$added = self::add_file_member( $plan, $handles, $name . '.csv', $path, $size );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
		}

		// 2. Orientation note.
		$added = self::add_text_member( $plan, $handles, 'README.txt', self::orientation_readme() );
		if ( is_wp_error( $added ) ) {
			return $added;
		}

		// 3. Per artefact: original file(s), each checked, then the sidecar.
		// Paged - never all artefacts in memory at once.
		$done = self::each_row(
			APFARE_DB::artefacts(),
			function ( $artefact ) use ( &$plan, $handles ) {
				return self::add_artefact_members( $plan, $handles, $artefact );
			},
			$batch
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}

		// 4. Per-question dossiers. Paged.
		return self::each_row(
			APFARE_DB::questions(),
			function ( $question ) use ( &$plan, $handles ) {
				$text = self::question_dossier_text( $question );
				if ( is_wp_error( $text ) ) {
					return $text;
				}
				return self::add_text_member( $plan, $handles, 'questions/' . sanitize_file_name( (string) $question->questionID ) . '.txt', $text ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
			},
			$batch
		);
	}

	/**
	 * One artefact's members: every attached file, which must be present and
	 * readable, then its sidecar. Names within the folder are kept unique, so
	 * two files with the same name cannot overwrite each other on extraction.
	 *
	 * @param  array  $plan     Plan being built (by reference).
	 * @param  array  $handles  Open manifest and spool handles.
	 * @param  object $artefact Artefact row.
	 * @return true|WP_Error
	 */
	private static function add_artefact_members( &$plan, $handles, $artefact ) {
		$key     = (string) $artefact->artefactID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$folder  = 'media/' . sanitize_file_name( $key );
		$sidecar = sanitize_file_name( $key ) . '-sidecar.txt';
		$used    = array( strtolower( $sidecar ) => true );
		foreach ( APFARE_Artefacts_Table::attachments( $artefact ) as $att_id ) {
			$file = get_attached_file( $att_id );
			$size = false;
			if ( $file ) {
				clearstatcache( true, $file );
				$size = ( is_file( $file ) && is_readable( $file ) ) ? filesize( $file ) : false;
			}
			if ( false === $size ) {
				return new WP_Error(
					'apfare_export_media',
					sprintf(
						/* translators: 1: artefact ID, 2: media library item ID. */
						__( 'Artefact %1$s refers to a file that is missing or cannot be read (media library item %2$d), so the archive was not created and nothing was downloaded. Restore the file, then export again.', 'ap-family-research' ),
						$key,
						$att_id
					)
				);
			}
			$added = self::add_file_member( $plan, $handles, $folder . '/' . self::member_basename( $file, $att_id, $used ), $file, (int) $size );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
		}
		$text = self::artefact_sidecar_text( $artefact );
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		return self::add_text_member( $plan, $handles, $folder . '/' . $sidecar, $text );
	}

	/**
	 * List a file on disk as a member.
	 *
	 * @param  array  $plan    Plan being built (by reference).
	 * @param  array  $handles Open manifest and spool handles.
	 * @param  string $name    Member path in the archive.
	 * @param  string $path    Source file.
	 * @param  int    $size    Source size in bytes.
	 * @return true|WP_Error
	 */
	private static function add_file_member( &$plan, $handles, $name, $path, $size ) {
		if ( false === self::tar_name_parts( $name ) || $size > self::TAR_MAX_SIZE ) {
			return self::member_error( $name );
		}
		if ( ! self::write_all( $handles['manifest'], "f\t" . (int) $size . "\t" . rawurlencode( $path ) . "\t" . rawurlencode( $name ) . "\n" ) ) {
			return self::write_error();
		}
		$plan['size'] += 512 + $size + ( ( 512 - ( $size % 512 ) ) % 512 );
		++$plan['members'];
		return true;
	}

	/**
	 * Write a small text member into the spool and list it.
	 *
	 * @param  array  $plan    Plan being built (by reference).
	 * @param  array  $handles Open manifest and spool handles.
	 * @param  string $name    Member path in the archive.
	 * @param  string $content Member content.
	 * @return true|WP_Error
	 */
	private static function add_text_member( &$plan, $handles, $name, $content ) {
		$content = (string) $content;
		$size    = strlen( $content );
		if ( false === self::tar_name_parts( $name ) ) {
			return self::member_error( $name );
		}
		if ( ! self::write_all( $handles['spool'], $content ) || ! self::write_all( $handles['manifest'], "s\t" . $size . "\t" . $plan['offset'] . "\t" . rawurlencode( $name ) . "\n" ) ) {
			return self::write_error();
		}
		$plan['offset'] += $size;
		$plan['size']   += 512 + $size + ( ( 512 - ( $size % 512 ) ) % 512 );
		++$plan['members'];
		return true;
	}

	/**
	 * Send one member: header, content, block padding.
	 *
	 * @param  resource $out    Tar stream.
	 * @param  resource $spool  Spool of text members.
	 * @param  string   $kind   'f' (file on disk) or 's' (spooled text).
	 * @param  string   $name   Member path.
	 * @param  int      $size   Member size.
	 * @param  string   $source File path, or spool offset.
	 * @return true|WP_Error
	 */
	private static function send_member( $out, $spool, $kind, $name, $size, $source ) {
		if ( ! self::write_all( $out, self::tar_header( $name, $size ) ) ) {
			return self::write_error();
		}
		if ( 's' === $kind ) {
			if ( 0 !== fseek( $spool, (int) $source ) ) {
				return self::file_error( $name );
			}
			$copied = self::copy_bytes( $spool, $out, $size );
		} else {
			clearstatcache( true, $source );
			if ( ! is_file( $source ) || ! is_readable( $source ) || filesize( $source ) !== $size ) {
				return new WP_Error(
					'apfare_export_media_changed',
					sprintf(
						/* translators: %s: file path inside the archive. */
						__( 'The file %s changed or disappeared while the archive was being sent.', 'ap-family-research' ),
						$name
					)
				);
			}
			$in = fopen( $source, 'rb' );
			if ( ! $in ) {
				return self::file_error( $name );
			}
			$copied = self::copy_bytes( $in, $out, $size );
			fclose( $in );
		}
		if ( is_wp_error( $copied ) ) {
			return $copied;
		}
		$pad = ( 512 - ( $size % 512 ) ) % 512;
		if ( $pad && ! self::write_all( $out, str_repeat( "\0", $pad ) ) ) {
			return self::write_error();
		}
		return true;
	}

	/**
	 * Copy exactly $size bytes between streams in COPY_CHUNK blocks.
	 *
	 * @param  resource $in   Source stream.
	 * @param  resource $out  Target stream.
	 * @param  int      $size Bytes to copy.
	 * @return true|WP_Error
	 */
	private static function copy_bytes( $in, $out, $size ) {
		$remaining = (int) $size;
		while ( $remaining > 0 ) {
			$buf = fread( $in, min( self::COPY_CHUNK, $remaining ) );
			if ( false === $buf || '' === $buf ) {
				return new WP_Error( 'apfare_export_short_read', __( 'A file could not be read in full while the export was being sent.', 'ap-family-research' ) );
			}
			if ( ! self::write_all( $out, $buf ) ) {
				return self::write_error();
			}
			$remaining -= strlen( $buf );
		}
		return true;
	}

	// ── TAR primitives (USTAR) ────────────────────────────────────────────────

	/**
	 * A member's file name inside its artefact folder: the sanitised original
	 * name, made unique within the folder and short enough for a tar header.
	 *
	 * @param  string $file   Source path.
	 * @param  int    $att_id Attachment ID (used to disambiguate).
	 * @param  array  $used   Names already used in the folder (by reference).
	 * @return string
	 */
	private static function member_basename( $file, $att_id, &$used ) {
		$base = sanitize_file_name( wp_basename( $file ) );
		if ( '' === $base ) {
			$base = 'file-' . $att_id;
		}
		$ext       = pathinfo( $base, PATHINFO_EXTENSION );
		$stem      = '' !== $ext ? substr( $base, 0, -( strlen( $ext ) + 1 ) ) : $base;
		$candidate = $base;
		for ( $round = 1; $round <= 50; $round++ ) {
			$fits = strlen( $candidate ) <= 100;
			if ( $fits && ! isset( $used[ strtolower( $candidate ) ] ) ) {
				break;
			}
			$suffix    = '-' . $att_id . ( $round > 1 ? '-' . $round : '' ) . ( '' !== $ext ? '.' . $ext : '' );
			$candidate = self::cut_bytes( $stem, 100 - strlen( $suffix ) ) . $suffix;
		}
		$used[ strtolower( $candidate ) ] = true;
		return $candidate;
	}

	/**
	 * Shorten a string to at most $bytes bytes without leaving a broken UTF-8
	 * sequence at the end.
	 *
	 * @param  string $text  Text.
	 * @param  int    $bytes Byte limit.
	 * @return string
	 */
	private static function cut_bytes( $text, $bytes ) {
		if ( $bytes <= 0 ) {
			return '';
		}
		if ( strlen( $text ) <= $bytes ) {
			return $text;
		}
		return (string) preg_replace( '/[\xC0-\xFF][\x80-\xBF]*$/', '', substr( $text, 0, $bytes ) );
	}

	/**
	 * Split a member path into the USTAR prefix (up to 155 bytes) and name (up
	 * to 100 bytes) fields.
	 *
	 * @param  string $name Member path.
	 * @return array|false array( prefix, name ), or false when it cannot fit.
	 */
	private static function tar_name_parts( $name ) {
		if ( '' === $name ) {
			return false;
		}
		if ( strlen( $name ) <= 100 ) {
			return array( '', $name );
		}
		$slash = strrpos( substr( $name, 0, 156 ), '/' );
		if ( false === $slash ) {
			return false;
		}
		$rest = substr( $name, $slash + 1 );
		return ( '' !== $rest && strlen( $rest ) <= 100 ) ? array( substr( $name, 0, $slash ), $rest ) : false;
	}

	/**
	 * Build a 512-byte USTAR header block with a valid checksum. Names and
	 * sizes are checked when the member is listed, so they fit here.
	 *
	 * @param  string $name Member path.
	 * @param  int    $size Member size in bytes.
	 * @return string 512 bytes ('' when the name cannot fit).
	 */
	private static function tar_header( $name, $size ) {
		$parts = self::tar_name_parts( $name );
		if ( false === $parts ) {
			return '';
		}

		// USTAR fields, in order, padded to their fixed byte widths.
		$header  = str_pad( $parts[1], 100, "\0" );      // Name field.
		$header .= sprintf( "%07o\0", 0644 );            // File mode.
		$header .= sprintf( "%07o\0", 0 );               // Owner id.
		$header .= sprintf( "%07o\0", 0 );               // Group id.
		$header .= sprintf( "%011o\0", $size );          // Byte size.
		$header .= sprintf( "%011o\0", 0 );              // Modified time, fixed for reproducibility.
		$header .= str_repeat( ' ', 8 );                 // Checksum placeholder.
		$header .= '0';                                  // Type flag, regular file.
		$header .= str_repeat( "\0", 100 );              // Link name.
		$header .= "ustar\0";                            // Magic.
		$header .= '00';                                 // Version.
		$header .= str_repeat( "\0", 32 );               // Owner name.
		$header .= str_repeat( "\0", 32 );               // Group name.
		$header .= sprintf( "%07o\0", 0 );               // Device major.
		$header .= sprintf( "%07o\0", 0 );               // Device minor.
		$header .= str_pad( $parts[0], 155, "\0" );      // Path prefix.
		$header .= str_repeat( "\0", 12 );               // Padding to 512 bytes.

		$sum = 0;
		$len = strlen( $header );
		for ( $i = 0; $i < $len; $i++ ) {
			$sum += ord( $header[ $i ] );
		}
		// Checksum: 6 octal digits, NUL, space; written at offset 148.
		$chk    = sprintf( "%06o\0 ", $sum );
		$header = substr_replace( $header, $chk, 148, 8 );

		return $header;
	}

	// ── Working directory (guarded) ───────────────────────────────────────────

	/**
	 * The folder under uploads that holds per-run working folders.
	 *
	 * @return string '' when uploads is unavailable.
	 */
	private static function exports_base() {
		$uploads = wp_upload_dir( null, false );
		return empty( $uploads['error'] ) ? $uploads['basedir'] . '/' . APFARE_Capture::UPLOAD_SUBDIR . '-exports' : '';
	}

	/**
	 * A per-run working directory under uploads, web-access denied (exports
	 * can hold personal data).
	 *
	 * @return string|false
	 */
	private static function work_dir() {
		$base = self::exports_base();
		if ( '' === $base || ! wp_mkdir_p( $base ) ) {
			return false;
		}
		if ( ! file_exists( $base . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $base . '/index.php', "<?php // Silence is golden.\n" );
		}
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $base . '/.htaccess', "Deny from all\n" );
		}
		$dir = $base . '/' . strtolower( wp_generate_password( 12, false, false ) );
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		return $dir;
	}

	/**
	 * Delete a working folder made by work_dir() and the files in it. Anything
	 * outside the exports folder is left alone.
	 *
	 * @param  string $dir Working folder.
	 * @return void
	 */
	public static function remove_work_dir( $dir ) {
		$base = self::exports_base();
		$dir  = (string) $dir;
		if ( '' === $base || '' === $dir || ! is_dir( $dir ) || 0 !== strpos( wp_normalize_path( $dir ), trailingslashit( wp_normalize_path( $base ) ) ) ) {
			return;
		}
		$files = glob( $dir . '/*' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( is_dir( $dir ) ) {
			// @rmdir on our own emptied export folder; a folder that still holds
			// something is left for the uninstall clean-up.
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- see comment above.
		}
	}

	// ── Errors ────────────────────────────────────────────────────────────────

	/**
	 * A database read failed.
	 *
	 * @param  string $what The table or data that could not be read.
	 * @return WP_Error
	 */
	private static function read_error( $what ) {
		return new WP_Error(
			'apfare_export_read',
			sprintf(
				/* translators: %s: database table or data name. */
				__( 'The export stopped because %s could not be read from the database, so nothing was downloaded.', 'ap-family-research' ),
				$what
			)
		);
	}

	/**
	 * A write fell short or failed.
	 *
	 * @return WP_Error
	 */
	private static function write_error() {
		return new WP_Error( 'apfare_export_write', __( 'The export could not be written in full - the server may be out of disk space - so it was stopped.', 'ap-family-research' ) );
	}

	/**
	 * A working file could not be opened.
	 *
	 * @param  string $name File name.
	 * @return WP_Error
	 */
	private static function file_error( $name ) {
		return new WP_Error(
			'apfare_export_file',
			sprintf(
				/* translators: %s: file name. */
				__( 'The export could not open its working file %s, so it was stopped.', 'ap-family-research' ),
				$name
			)
		);
	}

	/**
	 * The working folder could not be created.
	 *
	 * @return WP_Error
	 */
	private static function work_dir_error() {
		return new WP_Error( 'apfare_export_workdir', __( 'The export could not create its working folder in the uploads folder, so nothing was downloaded.', 'ap-family-research' ) );
	}

	/**
	 * A member name or size a tar archive cannot record.
	 *
	 * @param  string $name Member path.
	 * @return WP_Error
	 */
	private static function member_error( $name ) {
		return new WP_Error(
			'apfare_export_member',
			sprintf(
				/* translators: %s: file path inside the archive. */
				__( '%s cannot be stored in a tar archive (its name or size is too large), so the archive was not created.', 'ap-family-research' ),
				$name
			)
		);
	}
}

// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen
// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fread
// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_filesize
