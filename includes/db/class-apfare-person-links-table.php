<?php
/**
 * AP Family Research - Person links data access.
 *
 * Artefact <-> core-person assertions: "this certificate says something
 * about that person in my tree". The promotion trail starts here (spec-04
 * Section 2). Writes touch ONLY this apfare_ table; the people themselves are
 * read through the core API (People_Table) and never written by this
 * plugin outside the promotion valve (Work Package 5).
 *
 * status: 'confirmed' (the user asserted the link) or 'suggested' (recorded
 * but not yet confirmed by the user; nothing is presented as fact until it is).
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Person links CRUD.
 *
 * @since 0.1.0
 */
class APFARE_Person_Links_Table {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APFARE_DB::person_links();
	}

	/**
	 * Link an artefact to a core person. Duplicate links (same artefact,
	 * same person in the same tree) are refused quietly - the existing row
	 * wins, whatever its status.
	 *
	 * @param  string $artefact_id   Artefact entity key (apfare_artefacts.artefactID).
	 * @param  string $person_gedcom The linked person's own tree dataset.
	 * @param  string $person_id     Core personID within that tree.
	 * @param  string $status        confirmed|suggested; defaults to 'confirmed'.
	 * @param  string $note          Optional note on the assertion.
	 * @return int|false Row id (existing or new), false on failure.
	 */
	public static function link( $artefact_id, $person_gedcom, $person_id, $status = 'confirmed', $note = '' ) {
		global $wpdb;
		if ( '' === $artefact_id || '' === $person_gedcom || '' === $person_id ) {
			return false;
		}
		$existing = self::find( $artefact_id, $person_gedcom, $person_id );
		if ( $existing ) {
			return (int) $existing->id;
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			self::table(),
			array(
				'gedcom'             => APFARE_Dataset::GEDCOM,
				'artefactID'         => substr( (string) $artefact_id, 0, 50 ),
				'person_gedcom'      => substr( (string) $person_gedcom, 0, 191 ),
				'personID'           => substr( (string) $person_id, 0, 50 ),
				'status'             => 'suggested' === $status ? 'suggested' : 'confirmed',
				'note'               => '' !== trim( (string) $note ) ? trim( (string) $note ) : null,
				'created_by_user_id' => get_current_user_id(),
				'created_at'         => APFARE_DB::now(),
				'updated_at'         => APFARE_DB::now(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Fetch one link row by id.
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
	 * Find a specific artefact-person link.
	 *
	 * @param  string $artefact_id   Artefact entity key.
	 * @param  string $person_gedcom Person's tree.
	 * @param  string $person_id     Core personID.
	 * @return object|null
	 */
	public static function find( $artefact_id, $person_gedcom, $person_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE artefactID = %s AND person_gedcom = %s AND personID = %s', self::table(), $artefact_id, $person_gedcom, $person_id ) );
	}

	/**
	 * All links for an artefact, confirmed first.
	 *
	 * @param  string $artefact_id Artefact entity key.
	 * @return object[]
	 */
	public static function get_by_artefact( $artefact_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE artefactID = %s ORDER BY status ASC, id ASC', self::table(), $artefact_id ) );
	}

	/**
	 * All artefact links for a person (the person-page view, later packages).
	 *
	 * @param  string $person_gedcom Person's tree.
	 * @param  string $person_id     Core personID.
	 * @return object[]
	 */
	public static function get_by_person( $person_gedcom, $person_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE person_gedcom = %s AND personID = %s ORDER BY id ASC', self::table(), $person_gedcom, $person_id ) );
	}

	/**
	 * Set a link's status (confirming a suggestion, or downgrading).
	 *
	 * @param  int    $id     Row id.
	 * @param  string $status confirmed|suggested.
	 * @return int|false
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'confirmed', 'suggested' ), true ) ) {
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
	 * Remove a link (the assertion, never the person or the artefact).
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
	 * Remove every link an artefact holds (used when an artefact is
	 * discarded).
	 *
	 * @param  string $artefact_id Artefact entity key.
	 * @return int|false
	 */
	public static function delete_by_artefact( $artefact_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'artefactID' => (string) $artefact_id ) );
	}

	/**
	 * Record a promotion in the trail: this artefact now backs core event
	 * $event_id on that person. An existing un-promoted link row is stamped;
	 * a row already carrying this event is returned as-is; a row carrying a
	 * DIFFERENT event gets a sibling row (one artefact can back several
	 * promoted facts).
	 *
	 * @param  string $artefact_id   Artefact entity key.
	 * @param  string $person_gedcom Person's tree.
	 * @param  string $person_id     Core personID.
	 * @param  string $event_id      Core eventID the promotion created.
	 * @return int|false Row id or false.
	 */
	public static function record_promotion( $artefact_id, $person_gedcom, $person_id, $event_id ) {
		global $wpdb;
		if ( '' === $artefact_id || '' === $person_gedcom || '' === $person_id || '' === $event_id ) {
			return false;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE artefactID = %s AND person_gedcom = %s AND personID = %s', self::table(), $artefact_id, $person_gedcom, $person_id ) );
		foreach ( $rows as $row ) {
			if ( $event_id === (string) $row->promoted_eventID ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				return (int) $row->id;
			}
		}
		foreach ( $rows as $row ) {
			if ( empty( $row->promoted_eventID ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
				$stamped = $wpdb->update(
					self::table(),
					array(
						'promoted_eventID' => substr( $event_id, 0, 50 ),
						'status'           => 'confirmed',
						'updated_at'       => APFARE_DB::now(),
					),
					array( 'id' => (int) $row->id )
				);
				return $stamped ? (int) $row->id : false;
			}
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			self::table(),
			array(
				'gedcom'             => APFARE_Dataset::GEDCOM,
				'artefactID'         => substr( (string) $artefact_id, 0, 50 ),
				'person_gedcom'      => substr( (string) $person_gedcom, 0, 191 ),
				'personID'           => substr( (string) $person_id, 0, 50 ),
				'status'             => 'confirmed',
				'promoted_eventID'   => substr( (string) $event_id, 0, 50 ),
				'created_by_user_id' => get_current_user_id(),
				'created_at'         => APFARE_DB::now(),
				'updated_at'         => APFARE_DB::now(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Put a link row back as it was before record_promotion() stamped it (used
	 * when a promotion has to be undone).
	 *
	 * @param  int    $id               Row id.
	 * @param  string $status           The row's earlier status.
	 * @param  mixed  $promoted_eventid The row's earlier promoted event (usually null).
	 * @return int|false
	 */
	public static function restore_promotion( $id, $status, $promoted_eventid ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update(
			self::table(),
			array(
				'status'           => 'suggested' === $status ? 'suggested' : 'confirmed',
				'promoted_eventID' => ( null === $promoted_eventid || '' === (string) $promoted_eventid ) ? null : substr( (string) $promoted_eventid, 0, 50 ),
				'updated_at'       => APFARE_DB::now(),
			),
			array( 'id' => absint( $id ) )
		);
	}

	/**
	 * Promotion-trail rows for an artefact (rows carrying a promoted event).
	 *
	 * @param  string $artefact_id Artefact entity key.
	 * @return object[]
	 */
	public static function promotions_for_artefact( $artefact_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE artefactID = %s AND promoted_eventID IS NOT NULL ORDER BY id ASC', self::table(), $artefact_id ) );
	}

	/**
	 * Display name for a linked person, via the core API only.
	 *
	 * @param  object $link Link row.
	 * @return string
	 */
	public static function person_label( $link ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- personID is the core entity-key column convention (spec-00 Section 3).
		$person = class_exists( 'AncestorPress\Core\People_Table' ) ? \AncestorPress\Core\People_Table::get_by_ref( $link->person_gedcom, $link->personID ) : null;
		if ( ! $person ) {
			/* translators: 1: person ID, 2: tree name. */
			return sprintf( __( '%1$s (missing from tree %2$s)', 'ap-family-research' ), $link->personID, $link->person_gedcom );
		}
		$name = trim( trim( (string) $person->firstname ) . ' ' . trim( (string) $person->lastname ) );
		if ( '' === $name ) {
			$name = $link->personID;
		}
		return $name . ' [' . $link->personID . ' @ ' . $link->person_gedcom . ']';
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}
}
