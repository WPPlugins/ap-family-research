<?php
/**
 * AP Family Research - Question evidence data access.
 *
 * Question <-> evidence links with a stance and an optional Mills evidence
 * class. NEGATIVE AND CONTRADICTING EVIDENCE IS FIRST-CLASS (spec-04
 * Section 2; build brief 4.4/4.5): a 'contradicts' stance or a 'negative'
 * evidence class is a fully valid, valuable link - never an error state,
 * never hidden, never sorted out of sight.
 *
 * evidence_class (direct/indirect/negative) is the Mills classification of
 * HOW the evidence bears on the question; like every Mills-style field it
 * is optional and NULL-normal - nothing gates on it.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Question evidence CRUD.
 *
 * @since 0.1.0
 */
class APFARE_Question_Evidence_Table {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APFARE_DB::question_evidence();
	}

	/**
	 * Evidence registers (spec-04 Section 2). Only 'artefact' is addable in
	 * the v1 UI; citation/occurrence (core) and record (AP Records) join as
	 * their surfaces arrive.
	 *
	 * @return string[]
	 */
	public static function evidence_types() {
		return array( 'artefact', 'citation', 'record', 'occurrence' );
	}

	/**
	 * Stances. Slug => untranslated label. 'contradicts' is as valid as
	 * 'supports' - evidence against a conjecture is progress.
	 *
	 * @return array<string, string>
	 */
	public static function stances() {
		return array(
			'supports'    => 'Supports',
			'contradicts' => 'Contradicts',
			'neutral'     => 'Neutral',
		);
	}

	/**
	 * Mills evidence classes. Slug => untranslated label. NULL = unassessed,
	 * the normal state.
	 *
	 * @return array<string, string>
	 */
	public static function evidence_classes() {
		return array(
			'direct'   => 'Direct',
			'indirect' => 'Indirect',
			'negative' => 'Negative',
		);
	}

	/**
	 * Link evidence to a question.
	 *
	 * Accepted keys: gedcom (required), questionID (required), evidence_type
	 * (default 'artefact'), evidence_key (required - e.g. an artefactID),
	 * stance (default 'neutral'), evidence_class (direct|indirect|negative
	 * or '' for unassessed), note, ordernum.
	 *
	 * Duplicate links (same question, same evidence) return the existing row.
	 *
	 * @param  array $args Field values as above.
	 * @return int|false Row id or false.
	 */
	public static function link( $args ) {
		global $wpdb;
		if ( empty( $args['gedcom'] ) || empty( $args['questionID'] ) || empty( $args['evidence_key'] ) ) {
			return false;
		}
		$type = isset( $args['evidence_type'] ) && in_array( $args['evidence_type'], self::evidence_types(), true ) ? $args['evidence_type'] : 'artefact';

		$existing = self::find( (string) $args['questionID'], $type, (string) $args['evidence_key'] );
		if ( $existing ) {
			return (int) $existing->id;
		}

		$class = isset( $args['evidence_class'] ) && isset( self::evidence_classes()[ $args['evidence_class'] ] ) ? $args['evidence_class'] : null;
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			self::table(),
			array(
				'gedcom'             => substr( (string) $args['gedcom'], 0, 191 ),
				'questionID'         => substr( (string) $args['questionID'], 0, 50 ),
				'evidence_type'      => $type,
				'evidence_key'       => substr( (string) $args['evidence_key'], 0, 50 ),
				'stance'             => isset( $args['stance'] ) && isset( self::stances()[ $args['stance'] ] ) ? $args['stance'] : 'neutral',
				'evidence_class'     => $class,
				'note'               => ! empty( $args['note'] ) ? (string) $args['note'] : null,
				'ordernum'           => isset( $args['ordernum'] ) ? (int) $args['ordernum'] : 0,

				'created_by_user_id' => get_current_user_id(),
				'created_at'         => APFARE_DB::now(),
				'updated_at'         => APFARE_DB::now(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Fetch one link by row id.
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
	 * Find a specific question-evidence link.
	 *
	 * @param  string $question_id  questionID.
	 * @param  string $type         Evidence register.
	 * @param  string $evidence_key Evidence entity key.
	 * @return object|null
	 */
	public static function find( $question_id, $type, $evidence_key ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE questionID = %s AND evidence_type = %s AND evidence_key = %s', self::table(), $question_id, $type, $evidence_key ) );
	}

	/**
	 * All evidence for a question, in entry order. ALL stances and classes
	 * together - negative/contradicting evidence sits beside supporting
	 * evidence, never segregated.
	 *
	 * @param  string $question_id questionID.
	 * @return object[]
	 */
	public static function get_by_question( $question_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE questionID = %s ORDER BY ordernum ASC, id ASC', self::table(), $question_id ) );
	}

	/**
	 * All question links naming a piece of evidence (the artefact-side view).
	 *
	 * @param  string $type         Evidence register.
	 * @param  string $evidence_key Evidence entity key.
	 * @return object[]
	 */
	public static function get_by_evidence( $type, $evidence_key ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE evidence_type = %s AND evidence_key = %s ORDER BY id ASC', self::table(), $type, $evidence_key ) );
	}

	/**
	 * Update a link's stance, class or note. '' clears evidence_class back
	 * to NULL (unassessed - the normal state).
	 *
	 * @param  int   $id   Row id.
	 * @param  array $args stance|evidence_class|note.
	 * @return int|false
	 */
	public static function update( $id, $args ) {
		global $wpdb;
		$update = array();
		if ( array_key_exists( 'stance', $args ) && isset( self::stances()[ $args['stance'] ] ) ) {
			$update['stance'] = $args['stance'];
		}
		if ( array_key_exists( 'evidence_class', $args ) ) {
			$value = (string) $args['evidence_class'];
			if ( '' === $value ) {
				$update['evidence_class'] = null;
			} elseif ( isset( self::evidence_classes()[ $value ] ) ) {
				$update['evidence_class'] = $value;
			}
		}
		if ( array_key_exists( 'note', $args ) ) {
			$note           = trim( (string) $args['note'] );
			$update['note'] = '' === $note ? null : $note;
		}
		if ( empty( $update ) ) {
			return 0;
		}
		$update['updated_at'] = APFARE_DB::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update( self::table(), $update, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Remove one evidence link (never the evidence itself).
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
	 * Remove every evidence link a question holds (question deletion).
	 *
	 * @param  string $question_id questionID.
	 * @return int|false
	 */
	public static function delete_by_question( $question_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'questionID' => (string) $question_id ) );
	}

	/**
	 * Display label for a piece of linked evidence.
	 *
	 * @param  object $link Evidence link row.
	 * @return string
	 */
	public static function evidence_label( $link ) {
		if ( 'artefact' === $link->evidence_type ) {
			global $wpdb;
			$table = APFARE_DB::artefacts();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
			$artefact = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE gedcom = %s AND artefactID = %s', APFARE_DB::artefacts(), $link->gedcom, $link->evidence_key ) );
			if ( $artefact ) {
				$title = null !== $artefact->title && '' !== $artefact->title ? $artefact->title : __( 'Untitled artefact', 'ap-family-research' );
				return $title . ' [' . $link->evidence_key . ']';
			}
			/* translators: %s: artefact ID. */
			return sprintf( __( '%s (artefact no longer exists)', 'ap-family-research' ), $link->evidence_key );
		}
		return $link->evidence_type . ' ' . $link->evidence_key;
	}
}
