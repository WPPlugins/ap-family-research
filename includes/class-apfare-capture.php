<?php
/**
 * AP Family Research - Capture service.
 *
 * The workbench's front door. Turns uploaded binaries (already in the WP
 * media library) into inbox artefact rows, and writes the auto research-log
 * entry that makes logging a by-product of the action (build brief 4.4).
 *
 * The acceptance test for this whole package: an untitled phone snap with
 * ZERO metadata is a valid, complete first interaction. Nothing in here
 * requires a title, type, tag or any other field.
 *
 * Kept free of $_POST/$_FILES handling so it can be exercised headlessly;
 * the admin classes own the HTTP surface.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capture service.
 *
 * @since 0.1.0
 */
class APFARE_Capture {

	/**
	 * Subdirectory of wp-content/uploads that capture binaries land in.
	 *
	 * @var string
	 */
	const UPLOAD_SUBDIR = 'ap-family-research';

	/**
	 * Route uploads into the plugin's own subdirectory (upload_dir filter).
	 * Add just before media_handle_upload(), remove straight after.
	 *
	 * @param  array $dirs upload_dir() value.
	 * @return array
	 */
	public static function filter_upload_dir( $dirs ) {
		$sub            = '/' . self::UPLOAD_SUBDIR . $dirs['subdir'];
		$dirs['subdir'] = $sub;
		$dirs['path']   = $dirs['basedir'] . $sub;
		$dirs['url']    = $dirs['baseurl'] . $sub;
		return $dirs;
	}

	/**
	 * Put an empty index.php into the capture folders, so a server with directory
	 * listing switched on cannot list captured files. Idempotent and best-effort;
	 * only folders inside the plugin's own upload folder are touched.
	 *
	 * @param  int[] $attachment_ids Attachments just captured.
	 * @return void
	 */
	public static function guard_folders( $attachment_ids ) {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return;
		}
		$base    = wp_normalize_path( $uploads['basedir'] . '/' . self::UPLOAD_SUBDIR );
		$folders = array( $base );
		foreach ( array_map( 'absint', (array) $attachment_ids ) as $att_id ) {
			$file = get_attached_file( $att_id );
			if ( $file ) {
				$folders[] = wp_normalize_path( dirname( $file ) );
				$folders[] = wp_normalize_path( dirname( $file, 2 ) );
			}
		}
		foreach ( array_unique( $folders ) as $folder ) {
			if ( 0 !== strpos( $folder, $base ) || ! is_dir( $folder ) || file_exists( $folder . '/index.php' ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file, as for the import and export folders.
			file_put_contents( $folder . '/index.php', "<?php // Silence is golden.\n" );
		}
	}

	/**
	 * Create inbox artefact(s) from media-library attachments.
	 *
	 * Options: 'group_as_one' (bool) - all attachments become ONE artefact,
	 * e.g. the front and back of a photo; default false, one artefact per
	 * file. 'capture_source' (string) - upload|bulk|mobile; default 'upload'.
	 *
	 * @param  int[] $attachment_ids Attachment IDs, in upload order.
	 * @param  array $opts           Options as above.
	 * @return array[] The created artefacts ({ id, artefactID, attachment_ids }
	 *                 each). An attachment in no returned artefact was not
	 *                 captured - see remove_uncaptured().
	 */
	public static function create_from_attachments( $attachment_ids, $opts = array() ) {
		$attachment_ids = array_values( array_filter( array_map( 'absint', (array) $attachment_ids ) ) );
		if ( empty( $attachment_ids ) ) {
			return array();
		}
		$gedcom = APFARE_Dataset::ensure();
		$source = isset( $opts['capture_source'] ) ? $opts['capture_source'] : 'upload';
		$groups = ! empty( $opts['group_as_one'] ) ? array( $attachment_ids ) : array_chunk( $attachment_ids, 1 );

		$created = array();
		$next    = APFARE_Artefacts_Table::max_artefact_number( $gedcom ) + 1;
		foreach ( $groups as $group ) {
			$row = APFARE_Artefacts_Table::insert(
				array(
					'gedcom'         => $gedcom,
					'artefactID'     => 'A' . $next,
					'attachment_ids' => $group,
					'capture_source' => $source,
				)
			);
			if ( $row ) {
				$row['attachment_ids'] = $group;
				$created[]             = $row;
				++$next;
			}
		}

		if ( ! empty( $created ) ) {
			self::log_capture( $gedcom, count( $created ), count( $attachment_ids ), $source );
		}
		return $created;
	}

	/**
	 * Delete uploads that did not become part of any created artefact, so a
	 * capture whose records could not be saved leaves no unlisted files in the
	 * media library. Only the attachments of this capture are ever considered.
	 *
	 * @param  int[]   $attachment_ids Attachments uploaded for this capture.
	 * @param  array[] $created        What create_from_attachments() returned.
	 * @return int Number of uploads that did not become artefacts.
	 */
	public static function remove_uncaptured( $attachment_ids, $created ) {
		$captured = array();
		foreach ( (array) $created as $row ) {
			foreach ( isset( $row['attachment_ids'] ) ? (array) $row['attachment_ids'] : array() as $att_id ) {
				$captured[ (int) $att_id ] = true;
			}
		}
		$uncaptured = 0;
		foreach ( array_unique( array_filter( array_map( 'absint', (array) $attachment_ids ) ) ) as $att_id ) {
			if ( isset( $captured[ $att_id ] ) ) {
				continue;
			}
			++$uncaptured;
			wp_delete_attachment( $att_id, true );
		}
		return $uncaptured;
	}

	/**
	 * Write the auto research-log entry for a capture action (one entry per
	 * action, not per file - the log must never feel like spam).
	 *
	 * @param  string $gedcom Dataset key.
	 * @param  int    $items  Artefacts created.
	 * @param  int    $files  Files/rows captured.
	 * @param  string $source Capture channel.
	 * @return void
	 */
	public static function log_capture( $gedcom, $items, $files, $source ) {
		if ( ! class_exists( 'APFARE_Research_Log_Table' ) ) {
			require_once APFARE_PATH . 'includes/db/class-apfare-research-log-table.php';
		}
		APFARE_Research_Log_Table::insert(
			array(
				'gedcom'           => $gedcom,
				'search_performed' => sprintf(
					/* translators: 1: artefact count, 2: file/row count, 3: capture channel. */
					__( 'Captured %1$d artefact(s) from %2$d file(s)/row(s) via %3$s.', 'ap-family-research' ),
					$items,
					$files,
					$source
				),
				'origin'           => 'auto',
			)
		);
	}

	/**
	 * Discard an inbox item: its record, its person links, then the
	 * capture-created attachments it references.
	 *
	 * Attachments came in through the workbench's own capture flow, so
	 * discarding the artefact removes them from the media library too -
	 * discard means gone, not orphaned clutter. The files go LAST, and only
	 * once the record and its links are gone, so a failed delete can never
	 * leave an item whose files were already destroyed. An item something else
	 * still relies on is refused before anything is deleted: one promoted into
	 * a tree (its files are that tree's media), one linked as evidence to a
	 * question, or one an extension reports through `apfare_discard_blocker`.
	 *
	 * @param  object $artefact Artefact row.
	 * @return true|WP_Error True only when the item and all its files are gone.
	 */
	public static function discard( $artefact ) {
		$key = (string) $artefact->artefactID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		if ( 'inbox' !== (string) $artefact->triage_status ) {
			return new WP_Error( 'apfare_discard_not_inbox', __( 'Only inbox items can be discarded.', 'ap-family-research' ) );
		}

		$promotions = APFARE_Person_Links_Table::promotions_for_artefact( $key );
		$unreadable = APFARE_DB::read_failed();
		$evidence   = APFARE_Question_Evidence_Table::get_by_evidence( 'artefact', $key );
		$unreadable = $unreadable || APFARE_DB::read_failed();
		if ( $unreadable ) {
			return new WP_Error( 'apfare_discard_read', __( 'The item could not be checked, so nothing was deleted.', 'ap-family-research' ) );
		}
		if ( ! empty( $promotions ) ) {
			return new WP_Error( 'apfare_discard_promoted', __( 'This item has been promoted into your tree, where its files are used, so it was not discarded.', 'ap-family-research' ) );
		}
		if ( ! empty( $evidence ) ) {
			return new WP_Error(
				'apfare_discard_evidence',
				sprintf(
					/* translators: %s: comma-separated question IDs. */
					__( 'This item is evidence for question %s, so it was not discarded. Remove it from the question first.', 'ap-family-research' ),
					implode( ', ', array_unique( array_map( 'strval', wp_list_pluck( $evidence, 'questionID' ) ) ) )
				)
			);
		}
		/**
		 * Filters whether an inbox item may be discarded.
		 *
		 * Return a non-empty, human-readable reason to refuse - for example
		 * when other records still reference the item's files.
		 *
		 * @since 1.0.0
		 * @param string $reason   Empty to allow the discard.
		 * @param object $artefact Artefact row.
		 */
		$blocker = (string) apply_filters( 'apfare_discard_blocker', '', $artefact );
		if ( '' !== $blocker ) {
			return new WP_Error( 'apfare_discard_blocked', $blocker );
		}

		// The record goes first: if that fails nothing else has been touched.
		$in_txn  = APFARE_DB::begin();
		$deleted = APFARE_Artefacts_Table::delete( (int) $artefact->id );
		$links   = 1 === $deleted ? APFARE_Person_Links_Table::delete_by_artefact( $key ) : false;
		if ( false === $links || ( $in_txn && ! APFARE_DB::commit() ) ) {
			if ( $in_txn ) {
				APFARE_DB::rollback();
			}
			$still_there = null !== APFARE_Artefacts_Table::get( (int) $artefact->id ) || APFARE_DB::read_failed();
			return new WP_Error(
				'apfare_discard_failed',
				$still_there
					? __( 'The item could not be removed, so it and its files were kept.', 'ap-family-research' )
					: __( 'The item was removed but its person links could not be cleared, so its files were kept.', 'ap-family-research' )
			);
		}

		$kept = 0;
		foreach ( APFARE_Artefacts_Table::attachments( $artefact ) as $att_id ) {
			if ( 'attachment' !== get_post_type( $att_id ) ) {
				continue; // Already gone from the media library.
			}
			$file = get_attached_file( $att_id );
			if ( ! wp_delete_attachment( $att_id, true ) || ( $file && file_exists( $file ) ) ) {
				++$kept;
			}
		}
		if ( $kept > 0 ) {
			return new WP_Error(
				'apfare_discard_files',
				sprintf(
					/* translators: %d: number of files. */
					_n( 'The item was removed, but %d of its files could not be deleted from the media library.', 'The item was removed, but %d of its files could not be deleted from the media library.', $kept, 'ap-family-research' ),
					$kept
				)
			);
		}
		return true;
	}
}
