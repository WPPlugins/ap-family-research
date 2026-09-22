<?php
/**
 * AP Family Research - Artefacts table data access.
 *
 * The captured item. Everything here honours the two capture rules:
 * VALUE BEFORE DISCIPLINE (build brief Section 3) - every metadata field is
 * optional and an artefact with nothing but an attachment is complete - and
 * the as-recorded discipline (spec-00 Section 3) - this class never derives,
 * normalises or overwrites user-entered values.
 *
 * Binaries live in the WP media library; attachment_ids is an ordered JSON
 * array of attachment IDs so a multi-image item (photo front + back) is ONE
 * artefact.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Artefacts CRUD.
 *
 * @since 0.1.0
 */
class APFARE_Artefacts_Table {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APFARE_DB::artefacts();
	}

	/**
	 * Artefact types (spec-04 Section 2). Slug => untranslated label.
	 *
	 * @return array<string, string>
	 */
	public static function types() {
		return array(
			'certificate'   => 'Certificate',
			'photo'         => 'Photograph',
			'notebook_page' => 'Notebook page',
			'letter'        => 'Letter',
			'bible_page'    => 'Bible page',
			'memorial_note' => 'Memorial note',
			'spreadsheet'   => 'Spreadsheet',
			'other'         => 'Other',
		);
	}

	/**
	 * Capture channels (spec-04 Section 2).
	 *
	 * @return string[]
	 */
	public static function capture_sources() {
		return array( 'upload', 'bulk', 'mobile', 'spreadsheet' );
	}

	/**
	 * Mint the next artefactID for a dataset ('A1', 'A2', ...).
	 *
	 * @param  string $gedcom Dataset key.
	 * @return string
	 */
	public static function next_artefact_id( $gedcom ) {
		return 'A' . ( self::max_artefact_number( $gedcom ) + 1 );
	}

	/**
	 * Highest numeric artefactID suffix in a dataset (bulk callers mint a
	 * block from this and count up locally instead of re-querying per row).
	 *
	 * @param  string $gedcom Dataset key.
	 * @return int
	 */
	public static function max_artefact_number( $gedcom ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(CAST(SUBSTRING(artefactID, 2) AS UNSIGNED)) FROM %i WHERE gedcom = %s AND artefactID REGEXP '^A[0-9]+$'", self::table(), $gedcom ) );
	}

	/**
	 * Insert an artefact. Only gedcom is required - a row with nothing else
	 * is a valid, complete capture (zero-metadata rule).
	 *
	 * Accepted keys: gedcom (required), artefactID (minted when omitted),
	 * title, artefact_type (slug, defaults to 'other'), attachment_ids
	 * (int[], display order), transcription (verbatim source content, rare
	 * at capture), comments (the user's own remarks - never merged with
	 * transcription, Standard #26), capture_source
	 * (upload|bulk|mobile|spreadsheet), triage_status (inbox|filed,
	 * defaults to 'inbox'), tags (comma-separated, as entered).
	 *
	 * @param  array $args Field values as above.
	 * @return array|false { id: int, artefactID: string } or false on failure.
	 */
	public static function insert( $args ) {
		global $wpdb;
		if ( empty( $args['gedcom'] ) ) {
			return false;
		}
		$gedcom = (string) $args['gedcom'];

		$artefact_id = ! empty( $args['artefactID'] ) ? (string) $args['artefactID'] : self::next_artefact_id( $gedcom );
		$type        = isset( $args['artefact_type'] ) && isset( self::types()[ $args['artefact_type'] ] ) ? $args['artefact_type'] : 'other';
		$source      = isset( $args['capture_source'] ) && in_array( $args['capture_source'], self::capture_sources(), true ) ? $args['capture_source'] : 'upload';
		$triage      = ( isset( $args['triage_status'] ) && 'filed' === $args['triage_status'] ) ? 'filed' : 'inbox';

		$row = array(
			'artefactID'         => substr( $artefact_id, 0, 50 ),
			'gedcom'             => substr( $gedcom, 0, 191 ),
			'title'              => isset( $args['title'] ) && '' !== trim( (string) $args['title'] ) ? substr( trim( (string) $args['title'] ), 0, 255 ) : null,
			'artefact_type'      => $type,
			'attachment_ids'     => self::encode_attachments( isset( $args['attachment_ids'] ) ? $args['attachment_ids'] : array() ),
			'transcription'      => isset( $args['transcription'] ) && '' !== (string) $args['transcription'] ? (string) $args['transcription'] : null,
			'comments'           => isset( $args['comments'] ) && '' !== (string) $args['comments'] ? (string) $args['comments'] : null,
			'capture_source'     => $source,
			'triage_status'      => $triage,
			'tags'               => isset( $args['tags'] ) && '' !== trim( (string) $args['tags'] ) ? trim( (string) $args['tags'] ) : null,

			'created_by_user_id' => get_current_user_id(),
			'created_at'         => APFARE_DB::now(),
			'updated_at'         => APFARE_DB::now(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$ok = $wpdb->insert( self::table(), $row );
		if ( ! $ok ) {
			return false;
		}
		return array(
			'id'         => (int) $wpdb->insert_id,
			'artefactID' => $row['artefactID'],
		);
	}

	/**
	 * Fetch one artefact by row id.
	 *
	 * @param  int $id Row id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), absint( $id ) ) );
	}

	/**
	 * List artefacts in the store, newest first.
	 *
	 * Filters, all optional and combinable: triage_status (inbox|filed),
	 * artefact_type (slug), tag (matched within tags), search (matched across
	 * title, tags, comments and transcription), per_page and page.
	 *
	 * The statement is written out in full and prepared once. Each filter is a
	 * fixed clause switched on by an integer flag, so no SQL is assembled at
	 * runtime and every value is bound through a placeholder. count_by_tree()
	 * uses the same clauses, so a count and its listing always agree.
	 *
	 * @param  string $gedcom Dataset key.
	 * @param  array  $args   Filters as above.
	 * @return object[]
	 */
	public static function get_by_tree( $gedcom, $args = array() ) {
		global $wpdb;
		$f        = self::filter_values( $args );
		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 30;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE gedcom = %s
				AND triage_status IN ( 'inbox', 'filed' )
				AND ( %d = 0 OR triage_status = %s )
				AND ( %d = 0 OR artefact_type = %s )
				AND ( %d = 0 OR tags LIKE %s )
				AND ( %d = 0 OR title LIKE %s OR tags LIKE %s OR comments LIKE %s OR transcription LIKE %s )
				ORDER BY id DESC
				LIMIT %d OFFSET %d",
				self::table(),
				$gedcom,
				$f['has_triage'],
				$f['triage'],
				$f['has_type'],
				$f['type'],
				$f['has_tag'],
				$f['tag_like'],
				$f['has_search'],
				$f['search_like'],
				$f['search_like'],
				$f['search_like'],
				$f['search_like'],
				$per_page,
				( $page - 1 ) * $per_page
			)
		);
	}

	/**
	 * Count artefacts for a dataset with the same filters as get_by_tree().
	 *
	 * @param  string       $gedcom Dataset key.
	 * @param  string|array $args   A triage-status string, or a filter array.
	 * @return int
	 */
	public static function count_by_tree( $gedcom, $args = array() ) {
		global $wpdb;
		if ( is_string( $args ) ) {
			$args = '' === $args ? array() : array( 'triage_status' => $args );
		}
		$f = self::filter_values( $args );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE gedcom = %s
				AND triage_status IN ( 'inbox', 'filed' )
				AND ( %d = 0 OR triage_status = %s )
				AND ( %d = 0 OR artefact_type = %s )
				AND ( %d = 0 OR tags LIKE %s )
				AND ( %d = 0 OR title LIKE %s OR tags LIKE %s OR comments LIKE %s OR transcription LIKE %s )",
				self::table(),
				$gedcom,
				$f['has_triage'],
				$f['triage'],
				$f['has_type'],
				$f['type'],
				$f['has_tag'],
				$f['tag_like'],
				$f['has_search'],
				$f['search_like'],
				$f['search_like'],
				$f['search_like'],
				$f['search_like']
			)
		);
	}

	/**
	 * The listing filters as the flag and value pairs the statements bind. A
	 * flag is 1 when its filter applies and 0 when it does not; LIKE values
	 * are escaped with esc_like() and wrapped in wildcards here.
	 *
	 * @param  array $args Filters (see get_by_tree()).
	 * @return array
	 */
	private static function filter_values( $args ) {
		global $wpdb;
		$args   = (array) $args;
		$triage = isset( $args['triage_status'] ) && in_array( $args['triage_status'], array( 'inbox', 'filed' ), true ) ? (string) $args['triage_status'] : '';
		$type   = isset( $args['artefact_type'] ) && is_string( $args['artefact_type'] ) && isset( self::types()[ $args['artefact_type'] ] ) ? $args['artefact_type'] : '';
		$tag    = isset( $args['tag'] ) ? trim( (string) $args['tag'] ) : '';
		$search = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';
		return array(
			'has_triage'  => '' === $triage ? 0 : 1,
			'triage'      => $triage,
			'has_type'    => '' === $type ? 0 : 1,
			'type'        => $type,
			'has_tag'     => '' === $tag ? 0 : 1,
			'tag_like'    => '%' . $wpdb->esc_like( $tag ) . '%',
			'has_search'  => '' === $search ? 0 : 1,
			'search_like' => '%' . $wpdb->esc_like( $search ) . '%',
		);
	}

	/**
	 * Update whitelisted fields on an artefact. Empty string clears a
	 * nullable field; absent keys are untouched. transcription is
	 * deliberately NOT settable here - it goes through set_transcription(),
	 * which stamps provenance (Standard #26 separation is structural: this
	 * method handles the user's comments, that one handles source content,
	 * and nothing ever copies between them).
	 *
	 * The Mills fields (source_class, information_class - build brief 4.5)
	 * are optional dropdowns, never gates: '' clears back to NULL, the
	 * normal state, and no other behaviour ever depends on them being set.
	 *
	 * @param  int   $id   Row id.
	 * @param  array $args title|artefact_type|tags|comments|triage_status|
	 *                     source_class|information_class.
	 * @return int|false Rows updated, false on error.
	 */
	public static function update( $id, $args ) {
		global $wpdb;
		$update = array();

		if ( array_key_exists( 'title', $args ) ) {
			$title           = trim( (string) $args['title'] );
			$update['title'] = '' === $title ? null : substr( $title, 0, 255 );
		}
		if ( array_key_exists( 'artefact_type', $args ) && isset( self::types()[ $args['artefact_type'] ] ) ) {
			$update['artefact_type'] = $args['artefact_type'];
		}
		if ( array_key_exists( 'tags', $args ) ) {
			$tags           = trim( (string) $args['tags'] );
			$update['tags'] = '' === $tags ? null : $tags;
		}
		if ( array_key_exists( 'comments', $args ) ) {
			$comments           = trim( (string) $args['comments'] );
			$update['comments'] = '' === $comments ? null : $comments;
		}
		if ( array_key_exists( 'triage_status', $args ) && in_array( $args['triage_status'], array( 'inbox', 'filed' ), true ) ) {
			$update['triage_status'] = $args['triage_status'];
		}
		if ( array_key_exists( 'source_class', $args ) ) {
			$value = (string) $args['source_class'];
			if ( in_array( $value, array( '', 'original', 'derivative' ), true ) ) {
				$update['source_class'] = '' === $value ? null : $value;
			}
		}
		if ( array_key_exists( 'information_class', $args ) ) {
			$value = (string) $args['information_class'];
			if ( in_array( $value, array( '', 'primary', 'secondary' ), true ) ) {
				$update['information_class'] = '' === $value ? null : $value;
			}
		}

		if ( empty( $update ) ) {
			return 0;
		}
		$update['updated_at'] = APFARE_DB::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update( self::table(), $update, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Sanitise a transcription for storage without changing what it says.
	 *
	 * A transcription is the source's own words, stored exactly as typed, so
	 * sanitize_textarea_field() cannot be used: it removes tag-like text such
	 * as "<sic>" and percent sequences such as "%20", and trims the spacing.
	 * This keeps every printable character, the spacing and the line breaks,
	 * and removes what is never part of a transcription: a value that is not
	 * valid UTF-8 is rejected outright (as WordPress's own text sanitisers
	 * do), and control characters other than tab and line breaks are
	 * removed. The text is written through a prepared query and escaped on
	 * output.
	 *
	 * @param  string $text Unslashed input.
	 * @return string
	 */
	public static function sanitize_transcription( $text ) {
		if ( ! is_scalar( $text ) ) {
			return '';
		}
		$text = wp_check_invalid_utf8( (string) $text );
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
	}

	/**
	 * Set (or clear) the transcription, stamping provenance.
	 *
	 * The transcript is the source's own content, VERBATIM - stored exactly
	 * as typed, never trimmed, cleaned or merged with comments (Standard
	 * #26; spec-00 Section 3 as-recorded discipline). A save stamps the
	 * source and status 'manual' and the date; clearing the text clears them.
	 *
	 * No-op (returns 0) when the value is unchanged, so provenance dates
	 * are not rewritten by a save that didn't alter the transcript.
	 *
	 * @param  int    $id   Row id.
	 * @param  string $text Verbatim transcript ('' clears it).
	 * @return int|false Rows updated, false on error.
	 */
	public static function set_transcription( $id, $text ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		$text = (string) $text;
		if ( $text === (string) $row->transcription ) {
			return 0;
		}
		if ( '' === $text ) {
			$update = array(
				'transcription_source' => '',
				'transcription_status' => '',
				'transcription_date'   => null,
			);
		} else {
			$update = array(
				'transcription_source' => 'manual',
				'transcription_status' => 'manual',
				'transcription_date'   => APFARE_DB::now(),
			);
		}

		/**
		 * Filters the provenance columns written when a transcription is saved.
		 *
		 * Lets an extension that records its own transcription provenance keep
		 * it when the user edits the text. The transcript itself is always
		 * stored exactly as given, whatever the filter returns.
		 *
		 * @since 1.0.0
		 * @param array  $update Column => value pairs about to be written.
		 * @param object $row    The artefact row before the save.
		 * @param string $text   The new transcript ('' clears it).
		 */
		$update                  = (array) apply_filters( 'apfare_transcription_update', $update, $row, $text );
		$update['transcription'] = '' === $text ? null : $text;
		$update['updated_at']    = APFARE_DB::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$result = $wpdb->update( self::table(), $update, array( 'id' => absint( $id ) ) );

		// Log-as-by-product (build brief 4.4): the FIRST transcription of an
		// artefact auto-writes one research_log row. Only the empty -> text
		// transition logs, so ordinary corrections never spam the log.
		if ( $result && '' !== $text && '' === trim( (string) $row->transcription ) && class_exists( 'APFARE_Research_Log_Table' ) ) {
			$title = null !== $row->title && '' !== $row->title ? $row->title : $row->artefactID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
			APFARE_Research_Log_Table::insert(
				array(
					'gedcom'           => $row->gedcom,
					'search_performed' => sprintf(
						/* translators: %s: artefact title or ID. */
						__( 'Transcribed artefact "%s" (manual).', 'ap-family-research' ),
						$title
					),
					'origin'           => 'auto',
				)
			);
		}
		return $result;
	}

	/**
	 * Delete an artefact row (the caller decides what happens to its
	 * attachments - see APFARE_Admin_Inbox::handle_discard()).
	 *
	 * @param  int $id Row id.
	 * @return int|false
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}

	// ── Attachment list helpers ───────────────────────────────────────────────

	/**
	 * Encode an ordered attachment-ID list for storage.
	 *
	 * @param  array $ids Attachment IDs.
	 * @return string|null JSON array, or null when empty.
	 */
	public static function encode_attachments( $ids ) {
		$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
		return empty( $ids ) ? null : wp_json_encode( $ids );
	}

	/**
	 * Decode a stored attachment list.
	 *
	 * @param  object|string|null $row_or_json Artefact row or raw column value.
	 * @return int[]
	 */
	public static function attachments( $row_or_json ) {
		$raw = is_object( $row_or_json ) ? $row_or_json->attachment_ids : $row_or_json;
		if ( empty( $raw ) ) {
			return array();
		}
		$ids = json_decode( (string) $raw, true );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
	}
}
