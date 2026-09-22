<?php
/**
 * AP Family Research - Promotion service (Work Package 5).
 *
 * THE ONE-WAY VALVE (spec-04 Sections 1/3/4; build brief 4.7): a hardened
 * workbench conclusion becomes a core fact/event on a person in a tree
 * dataset, with the supporting artefacts attached as core media and cited
 * via core sources/citations. Nothing ever flows back out: the workbench
 * stays private; what visitors then see of the published fact is governed
 * entirely by the display plugins' own privacy rules.
 *
 * EVERY core write goes through the core API - no SQL
 * against core tables, ever. String IDs for events and citations are
 * minted with the core's manual-ID convention (the dash prefix that
 * next_manual_person_id/next_manual_id established: P-/S-/M-): insert,
 * then stamp 'E-<row id>' / 'C-<row id>' via the update API - collision
 * free against the importer's E<n>/C<n> series by format.
 *
 * ONE OPERATION: a promotion lands whole or not at all. The request is
 * checked against its question before anything is written - the person must
 * be one the question links and every artefact must be attached to it as
 * evidence. The writes then run in a transaction and every result is checked:
 * the event and its ID stamp; for each artefact its media rows and links,
 * source, citation and citation-ID stamp, and promotion-trail row; then the
 * log entry. On any failure the transaction is rolled back, whatever was
 * written is also removed through the core API (for tables that cannot roll
 * back), and anything that still could not be removed is named in the error.
 * Nothing reports success on an incomplete chain.
 *
 * As-recorded discipline holds on the way through: the event date is
 * stored as entered (eventdate) with the core date service providing the
 * sortable translation (eventdatetr); transcriptions are copied verbatim
 * into core media/sources; nothing is normalised or invented - quay
 * (confidence) is left NULL because the tool never asserts a confidence
 * the user did not.
 *
 * Audit trail (validated end to end): apfare_question_evidence ties artefact
 * to question; apfare_person_links.promoted_eventID ties artefact to the
 * published core event; the core citation's page/note name the artefact.
 * artefact -> evidence -> conclusion -> published fact, walkable from
 * either side.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Promotion service.
 *
 * @since 0.1.0
 */
class APFARE_Promote {

	/**
	 * Map an artefact type to the core media type vocabulary (spec-00 5.5).
	 *
	 * @param  string $artefact_type Artefact type slug.
	 * @return string
	 */
	public static function media_type_for( $artefact_type ) {
		$map = array(
			'certificate'   => 'certificate',
			'photo'         => 'photo',
			'notebook_page' => 'document',
			'letter'        => 'document',
			'bible_page'    => 'document',
			'memorial_note' => 'document',
			'spreadsheet'   => 'document',
			'other'         => 'other',
		);
		return isset( $map[ $artefact_type ] ) ? $map[ $artefact_type ] : 'other';
	}

	/**
	 * Promote a conclusion into core, as one operation.
	 *
	 * Required: question (the question row the conclusion belongs to), tree
	 * and personID (a person that question links, still present in that tree),
	 * type_tag (a registered event type) and artefact_ids (row ids of artefacts
	 * attached to the question as evidence - at least one). Optional:
	 * eventdate (stored as entered), eventplace, conclusion (the written
	 * conclusion - the event's info text).
	 *
	 * @param  array $args Keys: question, tree, personID, type_tag, eventdate,
	 *                     eventplace, conclusion, artefact_ids (int[]).
	 * @return array|WP_Error On success { eventID, event_row_id, attached:
	 *                        array of { artefactID, mediaIDs, sourceID,
	 *                        citationID } }; otherwise why nothing was promoted.
	 */
	public static function promote( $args ) {
		$plan = self::plan( $args );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		$journal = array(
			'event'     => null,
			'media'     => array(),
			'sources'   => array(),
			'citations' => array(),
			'trail'     => array(),
		);
		$in_txn  = APFARE_DB::begin();
		$result  = self::write( $plan, $journal );
		if ( ! is_wp_error( $result ) && $in_txn && ! APFARE_DB::commit() ) {
			$result = new WP_Error( 'apfare_promote_commit', __( 'The database did not confirm the promotion.', 'ap-family-research' ) );
		}
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}

		if ( $in_txn ) {
			APFARE_DB::rollback();
		}
		$left = self::undo( $plan, $journal );
		if ( empty( $left ) ) {
			$outcome = __( 'Nothing was added to your tree.', 'ap-family-research' );
		} else {
			$outcome = sprintf(
				/* translators: %s: comma-separated records, for example "event E-12, source S-3". */
				__( 'These could not be removed automatically, so please delete them in your tree: %s.', 'ap-family-research' ),
				implode( ', ', $left )
			);
		}
		return new WP_Error( $result->get_error_code(), $result->get_error_message() . ' ' . $outcome );
	}

	/**
	 * Check a promotion request against its question and the tree, writing
	 * nothing.
	 *
	 * @param  array $args Arguments as for promote().
	 * @return array|WP_Error The validated plan, or why it cannot go ahead.
	 */
	private static function plan( $args ) {
		$question  = isset( $args['question'] ) && is_object( $args['question'] ) ? $args['question'] : null;
		$tree      = isset( $args['tree'] ) ? (string) $args['tree'] : '';
		$person_id = isset( $args['personID'] ) ? (string) $args['personID'] : '';
		$type_tag  = isset( $args['type_tag'] ) ? (string) $args['type_tag'] : '';

		if ( ! $question ) {
			return new WP_Error( 'apfare_promote_question', __( 'That question no longer exists.', 'ap-family-research' ) );
		}
		if ( '' === $tree || '' === $person_id || '' === $type_tag ) {
			return new WP_Error( 'apfare_promote_incomplete', __( 'Choose a person and a fact type.', 'ap-family-research' ) );
		}
		if ( ! class_exists( 'AncestorPress\Core\People_Table' ) || ! class_exists( 'AncestorPress\Core\Media' ) ) {
			return new WP_Error( 'apfare_promote_core', __( 'The shared AncestorPress data layer is not available.', 'ap-family-research' ) );
		}

		// The person must be one this question links, not any person posted.
		$linked = false;
		foreach ( APFARE_Questions_Table::people( $question ) as $pair ) {
			if ( $tree === $pair[0] && $person_id === $pair[1] ) {
				$linked = true;
				break;
			}
		}
		if ( ! $linked ) {
			return new WP_Error( 'apfare_promote_person_not_linked', __( 'That person is not linked to this question.', 'ap-family-research' ) );
		}
		// The person must still exist in the target tree (core read API).
		if ( ! \AncestorPress\Core\People_Table::get_by_ref( $tree, $person_id ) ) {
			return new WP_Error(
				'apfare_promote_person_missing',
				sprintf(
					/* translators: 1: person ID, 2: tree name. */
					__( 'Person %1$s is no longer in tree %2$s.', 'ap-family-research' ),
					$person_id,
					$tree
				)
			);
		}
		// The event type must exist in the registry (seeded core registry).
		if ( ! \AncestorPress\Core\Event_Types_Table::exists( $type_tag ) ) {
			return new WP_Error( 'apfare_promote_type', __( 'That fact type is not in the event-type register.', 'ap-family-research' ) );
		}

		// Every artefact must be attached to this question as evidence.
		$row_ids = isset( $args['artefact_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $args['artefact_ids'] ) ) ) ) : array();
		if ( empty( $row_ids ) ) {
			return new WP_Error( 'apfare_promote_no_artefacts', __( 'Choose at least one artefact - a promoted fact carries its sources with it.', 'ap-family-research' ) );
		}
		$evidence = array();
		$links    = APFARE_Question_Evidence_Table::get_by_question( (string) $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		if ( APFARE_DB::read_failed() ) {
			return new WP_Error( 'apfare_promote_read', __( 'The evidence for this question could not be read.', 'ap-family-research' ) );
		}
		foreach ( $links as $link ) {
			if ( 'artefact' === $link->evidence_type ) {
				$evidence[ $link->gedcom . '|' . $link->evidence_key ] = true;
			}
		}
		$artefacts = array();
		foreach ( $row_ids as $row_id ) {
			$artefact = APFARE_Artefacts_Table::get( $row_id );
			$key      = $artefact ? (string) $artefact->artefactID : '#' . $row_id; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
			if ( ! $artefact || ! isset( $evidence[ $artefact->gedcom . '|' . $key ] ) ) {
				return new WP_Error(
					'apfare_promote_not_evidence',
					sprintf(
						/* translators: %s: artefact ID. */
						__( 'Artefact %s is not attached to this question as evidence.', 'ap-family-research' ),
						$key
					)
				);
			}
			foreach ( APFARE_Artefacts_Table::attachments( $artefact ) as $att_id ) {
				if ( 'attachment' !== get_post_type( $att_id ) ) {
					return new WP_Error(
						'apfare_promote_file_missing',
						sprintf(
							/* translators: %s: artefact ID. */
							__( 'A file of artefact %s is no longer in the media library.', 'ap-family-research' ),
							$key
						)
					);
				}
			}
			$artefacts[] = $artefact;
		}

		return array(
			'question'   => $question,
			'tree'       => $tree,
			'person_id'  => $person_id,
			'type_tag'   => $type_tag,
			'eventdate'  => isset( $args['eventdate'] ) ? trim( (string) $args['eventdate'] ) : '',
			'eventplace' => isset( $args['eventplace'] ) ? trim( (string) $args['eventplace'] ) : '',
			'conclusion' => isset( $args['conclusion'] ) ? trim( (string) $args['conclusion'] ) : '',
			'artefacts'  => $artefacts,
		);
	}

	/**
	 * Write the whole chain, stopping at the first write that fails. Every
	 * row written is recorded in the journal so it can be undone.
	 *
	 * @param  array $plan    Validated plan.
	 * @param  array $journal What was written (by reference).
	 * @return array|WP_Error
	 */
	private static function write( $plan, &$journal ) {
		$tree      = $plan['tree'];
		$eventdate = $plan['eventdate'];

		// 1. The event - the published fact. Date stored AS ENTERED; the
		// core date service supplies the sortable translation.
		$event_row_id = \AncestorPress\Core\Events_Table::insert(
			array(
				'gedcom'      => $tree,
				'persfamID'   => $plan['person_id'],
				'eventtypeID' => $plan['type_tag'],
				'eventdate'   => '' !== $eventdate ? $eventdate : null,
				'eventdatetr' => '' !== $eventdate ? \AncestorPress\Core\Tables::normalise_date( $eventdate ) : null,
				'eventplace'  => '' !== $plan['eventplace'] ? $plan['eventplace'] : null,
				'info'        => '' !== $plan['conclusion'] ? $plan['conclusion'] : null,
			)
		);
		if ( ! $event_row_id ) {
			return new WP_Error( 'apfare_promote_event', __( 'The new fact could not be saved.', 'ap-family-research' ) );
		}
		$journal['event'] = array(
			'row' => (int) $event_row_id,
			'ref' => '',
		);
		$event_id         = 'E-' . (int) $event_row_id;
		$stamped          = \AncestorPress\Core\Events_Table::update( (int) $event_row_id, array( 'eventID' => $event_id ) );
		$event            = false !== $stamped ? \AncestorPress\Core\Events_Table::get_by_ref( $tree, $event_id ) : null;
		if ( ! $event || (int) $event->id !== (int) $event_row_id ) {
			return new WP_Error( 'apfare_promote_event_id', __( 'The new fact could not be given its ID.', 'ap-family-research' ) );
		}
		$journal['event']['ref'] = $event_id;

		// 2. Attach each supporting artefact: media + source + citation +
		// the workbench promotion-trail row.
		$attached = array();
		foreach ( $plan['artefacts'] as $artefact ) {
			$one = self::attach_artefact( $artefact, $plan, $event_id, $journal );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			$attached[] = $one;
		}

		// 3. Log-as-by-product: one auto entry recording the promotion.
		$logged = APFARE_Research_Log_Table::insert(
			array(
				'gedcom'           => APFARE_Dataset::GEDCOM,
				'search_performed' => sprintf(
					/* translators: 1: core event ID, 2: person ID, 3: tree, 4: number of artefacts attached. */
					__( 'Promoted a conclusion into the tree: event %1$s on person %2$s @ %3$s, attaching %4$d artefact(s).', 'ap-family-research' ),
					$event_id,
					$plan['person_id'],
					$tree,
					count( $attached )
				),
				'questionID'       => (string) $plan['question']->questionID, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				'origin'           => 'auto',
			)
		);
		if ( ! $logged ) {
			return new WP_Error( 'apfare_promote_log', __( 'The research-log entry for the promotion could not be written.', 'ap-family-research' ) );
		}

		return array(
			'eventID'      => $event_id,
			'event_row_id' => (int) $event_row_id,
			'attached'     => $attached,
		);
	}

	/**
	 * Attach one artefact to a promoted event: core media rows (one per
	 * file, transcription carried verbatim), one core source, one core
	 * citation, and the workbench promotion-trail stamp. Each write is checked.
	 *
	 * @param  object $artefact Artefact row.
	 * @param  array  $plan     Validated plan.
	 * @param  string $event_id Minted core eventID.
	 * @param  array  $journal  What was written (by reference).
	 * @return array|WP_Error { artefactID, mediaIDs, sourceID, citationID }.
	 */
	private static function attach_artefact( $artefact, $plan, $event_id, &$journal ) {
		$tree         = $plan['tree'];
		$person_id    = $plan['person_id'];
		$artefact_key = (string) $artefact->artefactID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$title        = null !== $artefact->title && '' !== $artefact->title
			? (string) $artefact->title
			/* translators: %s: artefact ID. */
			: sprintf( __( 'Untitled artefact %s', 'ap-family-research' ), $artefact_key );

		// Media: one core media row per attached file, referencing the SAME
		// WP attachment (no file is copied); the artefact transcription is
		// carried verbatim on the first media row (spec-00 5.5 -
		// transcription lives on media; Family Research writes it). The
		// mediaID is minted here so the row is known without a lookup.
		$media_ids  = array();
		$file_urls  = array();
		$mediatype  = self::media_type_for( (string) $artefact->artefact_type );
		$first_file = true;
		foreach ( APFARE_Artefacts_Table::attachments( $artefact ) as $att_id ) {
			$media_id  = \AncestorPress\Core\Media::next_manual_id( $tree );
			$media_row = \AncestorPress\Core\Media::insert_media(
				array(
					'gedcom'        => $tree,
					'mediaID'       => $media_id,
					'mediatype'     => $mediatype,
					'attachment_id' => (int) $att_id,
					'description'   => $title,
					'transcription' => ( $first_file && ! empty( $artefact->transcription ) ) ? (string) $artefact->transcription : null,
					'private'       => 1,
				)
			);
			if ( ! $media_row ) {
				return new WP_Error(
					'apfare_promote_media',
					sprintf(
						/* translators: %s: artefact ID. */
						__( 'A file of artefact %s could not be added to the tree as media.', 'ap-family-research' ),
						$artefact_key
					)
				);
			}
			$journal['media'][] = array(
				'row' => (int) $media_row,
				'ref' => $media_id,
			);
			if ( ! \AncestorPress\Core\Media::link( $tree, $media_id, 'person', $person_id, array( 'eventID' => $event_id ) ) ) {
				return new WP_Error(
					'apfare_promote_media_link',
					sprintf(
						/* translators: %s: artefact ID. */
						__( 'A file of artefact %s could not be linked to the person.', 'ap-family-research' ),
						$artefact_key
					)
				);
			}
			$first_file  = false;
			$media_ids[] = $media_id;
			$file_urls[] = (string) wp_get_attachment_url( $att_id );
		}

		// Source: the artefact as a privately held source. Transcription
		// carried verbatim as actualtext; file URLs recorded as VISIBLE
		// text (build brief 4.6), not bare links.
		$source_id  = \AncestorPress\Core\Sources_Table::next_manual_id( $tree );
		$types      = APFARE_Artefacts_Table::types();
		$type_name  = isset( $types[ $artefact->artefact_type ] ) ? $types[ $artefact->artefact_type ] : $artefact->artefact_type;
		$source_row = \AncestorPress\Core\Sources_Table::insert(
			array(
				'gedcom'     => $tree,
				'sourceID'   => $source_id,
				'title'      => $title,
				'mediatype'  => $mediatype,
				'actualtext' => ! empty( $artefact->transcription ) ? (string) $artefact->transcription : null,
				'comments'   => self::provenance_line( $artefact_key, $type_name, $file_urls ),
			)
		);
		if ( ! $source_row ) {
			return new WP_Error(
				'apfare_promote_source',
				sprintf(
					/* translators: %s: artefact ID. */
					__( 'The source for artefact %s could not be saved.', 'ap-family-research' ),
					$artefact_key
				)
			);
		}
		$journal['sources'][] = array(
			'row' => (int) $source_row,
			'ref' => $source_id,
		);

		// Citation: Evidence Explained-aligned as far as the metadata
		// allows - what the source is, where it is held, where the digital
		// images are, and when it was captured. citetext quotes the
		// transcription verbatim; quay stays NULL (the tool never asserts
		// a confidence the user did not).
		$citation_row = \AncestorPress\Core\Citations_Table::insert(
			array(
				'gedcom'    => $tree,
				'persfamID' => $person_id,
				'eventID'   => $event_id,
				'sourceID'  => $source_id,
				'page'      => sprintf(
					/* translators: %s: artefact ID. */
					__( 'Research artefact %s', 'ap-family-research' ),
					$artefact_key
				),
				'citetext'  => ! empty( $artefact->transcription ) ? (string) $artefact->transcription : null,
				'note'      => self::citation_note( $artefact, $type_name, $file_urls ),
			)
		);
		if ( ! $citation_row ) {
			return new WP_Error(
				'apfare_promote_citation',
				sprintf(
					/* translators: %s: artefact ID. */
					__( 'The citation for artefact %s could not be saved.', 'ap-family-research' ),
					$artefact_key
				)
			);
		}
		$citation_id            = 'C-' . (int) $citation_row;
		$journal['citations'][] = array(
			'row'    => (int) $citation_row,
			'ref'    => $citation_id,
			'source' => $source_id,
		);
		$stamped                = \AncestorPress\Core\Citations_Table::update( (int) $citation_row, array( 'citationID' => $citation_id ) );
		$citation               = false !== $stamped ? self::find_citation( $tree, $source_id, (int) $citation_row ) : null;
		if ( ! $citation || $citation_id !== (string) $citation->citationID ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
			return new WP_Error(
				'apfare_promote_citation_id',
				sprintf(
					/* translators: %s: artefact ID. */
					__( 'The citation for artefact %s could not be given its ID.', 'ap-family-research' ),
					$artefact_key
				)
			);
		}

		// Workbench trail: artefact -> published event. The rows are read
		// first so an undo can put back a link row the stamp reused.
		$before = array();
		$rows   = APFARE_Person_Links_Table::get_by_artefact( $artefact_key );
		if ( APFARE_DB::read_failed() ) {
			return new WP_Error(
				'apfare_promote_trail',
				sprintf(
					/* translators: %s: artefact ID. */
					__( 'The promotion record for artefact %s could not be written.', 'ap-family-research' ),
					$artefact_key
				)
			);
		}
		foreach ( $rows as $row ) {
			$before[ (int) $row->id ] = $row;
		}
		$trail_id = APFARE_Person_Links_Table::record_promotion( $artefact_key, $tree, $person_id, $event_id );
		if ( $trail_id ) {
			$journal['trail'][] = array(
				'id'       => (int) $trail_id,
				'artefact' => $artefact_key,
				'before'   => isset( $before[ (int) $trail_id ] ) ? $before[ (int) $trail_id ] : null,
			);
		}
		if ( ! $trail_id || ! self::trail_recorded( $artefact_key, (int) $trail_id, $event_id ) ) {
			return new WP_Error(
				'apfare_promote_trail',
				sprintf(
					/* translators: %s: artefact ID. */
					__( 'The promotion record for artefact %s could not be written.', 'ap-family-research' ),
					$artefact_key
				)
			);
		}

		return array(
			'artefactID' => $artefact_key,
			'mediaIDs'   => $media_ids,
			'sourceID'   => $source_id,
			'citationID' => $citation_id,
		);
	}

	/**
	 * Undo a failed promotion and report what is still there. With a working
	 * rollback every delete below is a no-op; on tables that cannot roll back
	 * they remove the rows. The core API has no single-event delete, so an
	 * event that survived the rollback can only be reported.
	 *
	 * @param  array $plan    Validated plan.
	 * @param  array $journal What was written.
	 * @return string[] Records that could not be removed, for the error message.
	 */
	private static function undo( $plan, $journal ) {
		$tree = $plan['tree'];

		foreach ( array_reverse( $journal['trail'] ) as $entry ) {
			if ( $entry['before'] ) {
				APFARE_Person_Links_Table::restore_promotion( $entry['id'], (string) $entry['before']->status, $entry['before']->promoted_eventID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
			} else {
				APFARE_Person_Links_Table::delete( $entry['id'] );
			}
		}
		foreach ( $journal['citations'] as $entry ) {
			\AncestorPress\Core\Citations_Table::delete( $entry['row'], $tree );
		}
		foreach ( $journal['sources'] as $entry ) {
			\AncestorPress\Core\Sources_Table::delete_cascade( $entry['row'] );
		}
		foreach ( $journal['media'] as $entry ) {
			\AncestorPress\Core\Media::delete_media_cascade( $entry['row'] );
		}

		$left = array();
		if ( $journal['event'] ) {
			$events = \AncestorPress\Core\Events_Table::get_by_person( $tree, $plan['person_id'] );
			foreach ( (array) $events as $event ) {
				if ( (int) $event->id === $journal['event']['row'] ) {
					/* translators: %s: core event ID or row number. */
					$left[] = sprintf( __( 'event %s', 'ap-family-research' ), '' !== $journal['event']['ref'] ? $journal['event']['ref'] : '#' . $journal['event']['row'] );
				}
			}
		}
		foreach ( $journal['media'] as $entry ) {
			$media = \AncestorPress\Core\Media::get_by_ref( $tree, $entry['ref'] );
			if ( $media && (int) $media->id === $entry['row'] ) {
				/* translators: %s: core media ID. */
				$left[] = sprintf( __( 'media %s', 'ap-family-research' ), $entry['ref'] );
			}
		}
		foreach ( $journal['sources'] as $entry ) {
			$source = \AncestorPress\Core\Sources_Table::get_by_ref( $tree, $entry['ref'] );
			if ( $source && (int) $source->id === $entry['row'] ) {
				/* translators: %s: core source ID. */
				$left[] = sprintf( __( 'source %s', 'ap-family-research' ), $entry['ref'] );
			}
		}
		foreach ( $journal['citations'] as $entry ) {
			if ( self::find_citation( $tree, $entry['source'], $entry['row'] ) ) {
				/* translators: %s: core citation ID. */
				$left[] = sprintf( __( 'citation %s', 'ap-family-research' ), $entry['ref'] );
			}
		}
		foreach ( $journal['trail'] as $entry ) {
			if ( self::trail_recorded( $entry['artefact'], $entry['id'], $journal['event']['ref'] ) ) {
				/* translators: %s: artefact ID. */
				$left[] = sprintf( __( 'the promotion record on artefact %s', 'ap-family-research' ), $entry['artefact'] );
			}
		}
		if ( APFARE_DB::read_failed() ) {
			$left[] = __( 'records that could not be checked', 'ap-family-research' );
		}
		return $left;
	}

	/**
	 * A citation row under a source, by row id (core read API).
	 *
	 * @param  string $tree      Tree dataset.
	 * @param  string $source_id Core sourceID.
	 * @param  int    $row_id    Citation row id.
	 * @return object|null
	 */
	private static function find_citation( $tree, $source_id, $row_id ) {
		foreach ( (array) \AncestorPress\Core\Citations_Table::get_by_source( $tree, $source_id ) as $citation ) {
			if ( (int) $citation->id === (int) $row_id ) {
				return $citation;
			}
		}
		return null;
	}

	/**
	 * Whether a promotion-trail row carries the given event.
	 *
	 * @param  string $artefact_key Artefact ID.
	 * @param  int    $row_id       Link row id.
	 * @param  string $event_id     Core eventID.
	 * @return bool
	 */
	private static function trail_recorded( $artefact_key, $row_id, $event_id ) {
		foreach ( APFARE_Person_Links_Table::promotions_for_artefact( $artefact_key ) as $row ) {
			if ( (int) $row->id === (int) $row_id && (string) $event_id === (string) $row->promoted_eventID ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				return true;
			}
		}
		return false;
	}

	/**
	 * The EE-style provenance line stored on the source.
	 *
	 * @param  string   $artefact_key Artefact ID.
	 * @param  string   $type_name    Human artefact type.
	 * @param  string[] $file_urls    Attachment URLs (visible text).
	 * @return string
	 */
	private static function provenance_line( $artefact_key, $type_name, $file_urls ) {
		$line = sprintf(
			/* translators: 1: artefact type, 2: artefact ID, 3: promotion date. */
			__( '%1$s, privately held research artefact %2$s, AP Family Research workbench; promoted %3$s.', 'ap-family-research' ),
			$type_name,
			$artefact_key,
			gmdate( 'j F Y' )
		);
		if ( ! empty( $file_urls ) ) {
			$line .= ' ' . sprintf(
				/* translators: %s: file URLs, written out in full. */
				__( 'Digital image(s): %s', 'ap-family-research' ),
				implode( '; ', $file_urls )
			);
		}
		return $line;
	}

	/**
	 * The citation note: provenance plus transcription provenance when the
	 * artefact carries one.
	 *
	 * @param  object   $artefact  Artefact row.
	 * @param  string   $type_name Human artefact type.
	 * @param  string[] $file_urls Attachment URLs (visible text).
	 * @return string
	 */
	private static function citation_note( $artefact, $type_name, $file_urls ) {
		$note = self::provenance_line( (string) $artefact->artefactID, $type_name, $file_urls ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		if ( ! empty( $artefact->transcription ) && '' !== (string) $artefact->transcription_source ) {
			$note .= ' ' . sprintf(
				/* translators: 1: transcription source (manual or tool), 2: date. */
				__( 'Transcription: %1$s, %2$s.', 'ap-family-research' ),
				(string) $artefact->transcription_source,
				$artefact->transcription_date ? mysql2date( 'j F Y', $artefact->transcription_date ) : ''
			);
		}
		return $note;
	}
}
