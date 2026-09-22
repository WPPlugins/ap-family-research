<?php
/**
 * AP Family Research - Tasks table data access.
 *
 * To-dos keyed by repository/location (spec-04 Section 2). A task linked to
 * a question by questionID IS a structured research-plan step (build brief
 * 4.3) - deliberately no seventh table for plan steps; the question's
 * freeform plan text and its ordered task rows together are the plan.
 *
 * The full Tasks station (repository-keyed "next time I'm at the record
 * office" views) is Work Package 4; WP3 uses this class for plan steps.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tasks CRUD.
 *
 * @since 0.1.0
 */
class APFARE_Tasks_Table {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APFARE_DB::tasks();
	}

	/**
	 * Insert a task. Only gedcom and a description are required.
	 *
	 * Accepted keys: gedcom (required), description (required), location_key
	 * (repository/location grouping, optional), questionID (links the task
	 * to a question as a plan step, optional), status (open|done, default
	 * 'open'), ordernum.
	 *
	 * @param  array $args Field values as above.
	 * @return int|false Row id or false.
	 */
	public static function insert( $args ) {
		global $wpdb;
		if ( empty( $args['gedcom'] ) || ! isset( $args['description'] ) || '' === trim( (string) $args['description'] ) ) {
			return false;
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			self::table(),
			array(
				'gedcom'             => substr( (string) $args['gedcom'], 0, 191 ),
				'description'        => trim( (string) $args['description'] ),
				'location_key'       => ! empty( $args['location_key'] ) ? substr( trim( (string) $args['location_key'] ), 0, 191 ) : null,
				'questionID'         => ! empty( $args['questionID'] ) ? substr( (string) $args['questionID'], 0, 50 ) : null,
				'status'             => isset( $args['status'] ) && 'done' === $args['status'] ? 'done' : 'open',
				'ordernum'           => isset( $args['ordernum'] ) ? (int) $args['ordernum'] : 0,

				'created_by_user_id' => get_current_user_id(),
				'created_at'         => APFARE_DB::now(),
				'updated_at'         => APFARE_DB::now(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Fetch one task by row id.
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
	 * A question's plan steps, in order (open before done).
	 *
	 * @param  string $question_id questionID.
	 * @return object[]
	 */
	public static function get_by_question( $question_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE questionID = %s ORDER BY (status = 'done') ASC, ordernum ASC, id ASC", self::table(), $question_id ) );
	}

	/**
	 * Highest ordernum among a question's steps (append position).
	 *
	 * @param  string $question_id questionID.
	 * @return int
	 */
	public static function max_ordernum( $question_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(ordernum) FROM %i WHERE questionID = %s', self::table(), $question_id ) );
	}

	/**
	 * List tasks for the Tasks station, grouped-ready: ordered by location
	 * (NULL last), open before done within each location. Plan steps (rows
	 * with a questionID) are the same rows and appear here too - a task and
	 * a plan step are one object.
	 *
	 * @param  string $gedcom       Dataset key.
	 * @param  bool   $include_done Include completed tasks.
	 * @return object[]
	 */
	public static function get_by_tree( $gedcom, $include_done = false ) {
		global $wpdb;

		// Two fully-literal query variants rather than an interpolated clause
		// fragment: nothing is concatenated into the SQL, so the statement is
		// prepared in full (identifier via %i, value via %s) and needs no
		// PreparedSQL suppression.
		if ( $include_done ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE gedcom = %s ORDER BY (location_key IS NULL) ASC, location_key ASC, (status = 'done') ASC, ordernum ASC, id ASC", self::table(), $gedcom ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE gedcom = %s AND status = 'open' ORDER BY (location_key IS NULL) ASC, location_key ASC, (status = 'done') ASC, ordernum ASC, id ASC", self::table(), $gedcom ) );
	}

	/**
	 * Distinct locations in use (for the location datalist).
	 *
	 * @param  string $gedcom Dataset key.
	 * @return string[]
	 */
	public static function locations( $gedcom ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT location_key FROM %i WHERE gedcom = %s AND location_key IS NOT NULL ORDER BY location_key ASC', self::table(), $gedcom ) );
	}

	/**
	 * Set a task open or done.
	 *
	 * @param  int    $id     Row id.
	 * @param  string $status open|done.
	 * @return int|false
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'open', 'done' ), true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'updated_at' => APFARE_DB::now(),
			),
			array( 'id' => absint( $id ) )
		);
	}

	/**
	 * Delete a task.
	 *
	 * @param  int $id Row id.
	 * @return int|false
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}

	/**
	 * Detach a question's tasks (question deletion): the to-dos survive as
	 * plain tasks, only the plan link is cleared.
	 *
	 * @param  string $question_id questionID.
	 * @return int|false
	 */
	public static function detach_from_question( $question_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update(
			self::table(),
			array(
				'questionID' => null,
				'updated_at' => APFARE_DB::now(),
			),
			array( 'questionID' => (string) $question_id )
		);
	}
}
