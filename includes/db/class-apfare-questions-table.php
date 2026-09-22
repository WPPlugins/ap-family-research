<?php
/**
 * AP Family Research - Questions table data access.
 *
 * The organising unit of the workbench (spec-04; build brief 4.3): research
 * questions and conjectures, one object. qtype distinguishes a question
 * ("Who were John Gray's parents?") from a conjecture (a proposed answer
 * held for testing). A BRICK WALL is NOT a type and NOT a table - it is a
 * long-lived question with status 'stuck', the same row given elevated
 * presentation by the admin layer.
 *
 * narrative holds the written reasoning; plan holds the freeform research
 * plan. STRUCTURED plan steps are apfare_tasks rows linked by questionID
 * (APFARE_Tasks_Table) - deliberately no seventh table.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Questions CRUD.
 *
 * @since 0.1.0
 */
class APFARE_Questions_Table {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APFARE_DB::questions();
	}

	/**
	 * Statuses (spec-04 Section 2). Slug => untranslated label.
	 * 'stuck' IS the brick wall - same object, elevated presentation.
	 *
	 * @return array<string, string>
	 */
	public static function statuses() {
		return array(
			'open'      => 'Open',
			'active'    => 'Active',
			'stuck'     => 'Stuck (brick wall)',
			'answered'  => 'Answered',
			'abandoned' => 'Abandoned',
		);
	}

	/**
	 * Question flavours (build brief 4.3). Slug => untranslated label.
	 *
	 * @return array<string, string>
	 */
	public static function qtypes() {
		return array(
			'question'   => 'Research question',
			'conjecture' => 'Conjecture',
		);
	}

	/**
	 * Mint the next questionID ('Q1', 'Q2', ...).
	 *
	 * @param  string $gedcom Dataset key.
	 * @return string
	 */
	public static function next_question_id( $gedcom ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		$max = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(CAST(SUBSTRING(questionID, 2) AS UNSIGNED)) FROM %i WHERE gedcom = %s AND questionID REGEXP '^Q[0-9]+$'", self::table(), $gedcom ) );
		return 'Q' . ( $max + 1 );
	}

	/**
	 * Insert a question. Only gedcom and a title are required - the title IS
	 * the question, and everything else (narrative, plan, people, evidence)
	 * accretes later or never.
	 *
	 * Accepted keys: gedcom (required), title (required), qtype
	 * (question|conjecture, default 'question'), narrative, plan, status
	 * (default 'open'), person_ids (comma-separated core personIDs, each as
	 * "tree:personID").
	 *
	 * @param  array $args Field values as above.
	 * @return array|false { id: int, questionID: string } or false.
	 */
	public static function insert( $args ) {
		global $wpdb;
		if ( empty( $args['gedcom'] ) || ! isset( $args['title'] ) || '' === trim( (string) $args['title'] ) ) {
			return false;
		}
		$gedcom = (string) $args['gedcom'];
		$qid    = ! empty( $args['questionID'] ) ? (string) $args['questionID'] : self::next_question_id( $gedcom );

		$row = array(
			'questionID'         => substr( $qid, 0, 50 ),
			'gedcom'             => substr( $gedcom, 0, 191 ),
			'title'              => substr( trim( (string) $args['title'] ), 0, 255 ),
			'qtype'              => isset( $args['qtype'] ) && isset( self::qtypes()[ $args['qtype'] ] ) ? $args['qtype'] : 'question',
			'narrative'          => ! empty( $args['narrative'] ) ? (string) $args['narrative'] : null,
			'plan'               => ! empty( $args['plan'] ) ? (string) $args['plan'] : null,
			'status'             => isset( $args['status'] ) && isset( self::statuses()[ $args['status'] ] ) ? $args['status'] : 'open',
			'person_ids'         => ! empty( $args['person_ids'] ) ? (string) $args['person_ids'] : null,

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
			'questionID' => $row['questionID'],
		);
	}

	/**
	 * Fetch one question by row id.
	 *
	 * @param  int $id Row id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), absint( $id ) ) );
	}

	/**
	 * Fetch one question by entity key.
	 *
	 * @param  string $gedcom      Dataset key.
	 * @param  string $question_id questionID.
	 * @return object|null
	 */
	public static function get_by_ref( $gedcom, $question_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE gedcom = %s AND questionID = %s', self::table(), $gedcom, $question_id ) );
	}

	/**
	 * List questions. Brick walls first (status 'stuck' sorts to the top -
	 * elevated visibility, same object), then most recently updated.
	 *
	 * Filters: status, qtype, search (LIKE across title/narrative/plan).
	 *
	 * @param  string $gedcom Dataset key.
	 * @param  array  $args   Filters as above.
	 * @return object[]
	 */
	public static function get_by_tree( $gedcom, $args = array() ) {
		global $wpdb;
		$status = isset( $args['status'] ) && is_string( $args['status'] ) && isset( self::statuses()[ $args['status'] ] ) ? $args['status'] : '';
		$qtype  = isset( $args['qtype'] ) && is_string( $args['qtype'] ) && isset( self::qtypes()[ $args['qtype'] ] ) ? $args['qtype'] : '';
		$search = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';
		$like   = '%' . $wpdb->esc_like( $search ) . '%';

		// Written out in full and prepared once: each filter is a fixed clause
		// switched on by an integer flag, so no SQL is assembled at runtime.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE gedcom = %s
				AND ( %d = 0 OR status = %s )
				AND ( %d = 0 OR qtype = %s )
				AND ( %d = 0 OR title LIKE %s OR narrative LIKE %s OR plan LIKE %s )
				ORDER BY ( status = 'stuck' ) DESC, updated_at DESC, id DESC",
				self::table(),
				$gedcom,
				'' === $status ? 0 : 1,
				$status,
				'' === $qtype ? 0 : 1,
				$qtype,
				'' === $search ? 0 : 1,
				$like,
				$like,
				$like
			)
		);
	}

	/**
	 * Update whitelisted fields. Empty string clears nullable fields.
	 *
	 * @param  int   $id   Row id.
	 * @param  array $args title|qtype|narrative|plan|status|person_ids.
	 * @return int|false
	 */
	public static function update( $id, $args ) {
		global $wpdb;
		$update = array();

		if ( array_key_exists( 'title', $args ) && '' !== trim( (string) $args['title'] ) ) {
			$update['title'] = substr( trim( (string) $args['title'] ), 0, 255 );
		}
		if ( array_key_exists( 'qtype', $args ) && isset( self::qtypes()[ $args['qtype'] ] ) ) {
			$update['qtype'] = $args['qtype'];
		}
		if ( array_key_exists( 'status', $args ) && isset( self::statuses()[ $args['status'] ] ) ) {
			$update['status'] = $args['status'];
		}
		foreach ( array( 'narrative', 'plan', 'person_ids' ) as $clearable ) {
			if ( array_key_exists( $clearable, $args ) ) {
				$value                = trim( (string) $args[ $clearable ] );
				$update[ $clearable ] = '' === $value ? null : $value;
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
	 * Delete a question row (the admin layer owns cascading its evidence
	 * links and orphaning its plan-step tasks).
	 *
	 * @param  int $id Row id.
	 * @return int|false
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}

	// ── Linked-people helpers (person_ids is "tree:personID" CSV) ────────────

	/**
	 * Decode person_ids into an array of [ tree, personID ] pairs.
	 *
	 * @param  object|string|null $row_or_csv Question row or raw column.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function people( $row_or_csv ) {
		$raw = is_object( $row_or_csv ) ? $row_or_csv->person_ids : $row_or_csv;
		if ( empty( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( explode( ',', (string) $raw ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry || false === strpos( $entry, ':' ) ) {
				continue;
			}
			list( $tree, $pid ) = explode( ':', $entry, 2 );
			if ( '' !== $tree && '' !== $pid ) {
				$out[] = array( $tree, $pid );
			}
		}
		return $out;
	}

	/**
	 * Add a person reference to a question (idempotent).
	 *
	 * @param  int    $id     Question row id.
	 * @param  string $tree   Person's tree dataset.
	 * @param  string $person Core personID.
	 * @return int|false
	 */
	public static function add_person( $id, $tree, $person ) {
		$row = self::get( $id );
		if ( ! $row || '' === $tree || '' === $person ) {
			return false;
		}
		$people = self::people( $row );
		foreach ( $people as $pair ) {
			if ( $pair[0] === $tree && $pair[1] === $person ) {
				return 0;
			}
		}
		$people[] = array( $tree, $person );
		return self::update( $id, array( 'person_ids' => self::encode_people( $people ) ) );
	}

	/**
	 * Remove a person reference from a question.
	 *
	 * @param  int    $id     Question row id.
	 * @param  string $tree   Person's tree dataset.
	 * @param  string $person Core personID.
	 * @return int|false
	 */
	public static function remove_person( $id, $tree, $person ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		$kept = array();
		foreach ( self::people( $row ) as $pair ) {
			if ( $pair[0] !== $tree || $pair[1] !== $person ) {
				$kept[] = $pair;
			}
		}
		return self::update( $id, array( 'person_ids' => self::encode_people( $kept ) ) );
	}

	/**
	 * Encode [ tree, personID ] pairs back to the CSV column format.
	 *
	 * @param  array $people Pairs.
	 * @return string
	 */
	private static function encode_people( $people ) {
		$bits = array();
		foreach ( $people as $pair ) {
			$bits[] = $pair[0] . ':' . $pair[1];
		}
		return implode( ',', $bits );
	}
}
