<?php
/**
 * AP Family Research - Database Layer Base
 *
 * Central point for the PLUGIN-OWNED table names and their schema. This plugin
 * owns exactly SIX tables (spec-04 Section 2): artefacts, questions,
 * question_evidence, research_log, tasks and person_links. The candidate
 * "is this mine?" pile is the CORE occurrence entity (spec-00 Section 5.8,
 * reached via Occurrences_Table / \AncestorPress\Core\Tables::occurrences()) - it is
 * deliberately NOT defined here and never will be.
 *
 * Table prefix: {wp_prefix}apfare_ (estate-unique, frozen once released).
 *
 * Conventions (spec-00 Section 3): gedcom tenancy key on every table, string
 * entity keys scoped by gedcom, standard created/updated columns. The
 * as-recorded discipline applies to everything captured from a source:
 * transcriptions and user-entered text are stored verbatim, never normalised.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database base class for the apfare_ tables.
 *
 * @since 0.1.0
 */
class APFARE_DB {

	/**
	 * Plugin table name prefix (appended to the WordPress prefix).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const PLUGIN_PREFIX = 'apfare_';

	/**
	 * Option key storing the installed DB version.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const DB_VERSION_OPTION = 'apfare_db_version';

	/**
	 * Plugin-table schema revision. Bump on ANY change to the definitions below
	 * so the plugins_loaded self-heal reruns dbDelta - independent of the plugin
	 * version (which changes only on releases). Compare through schema_rev().
	 *
	 * @since 0.1.0
	 * @var int
	 */
	const SCHEMA_REV = 1;

	/**
	 * Option key storing the installed schema revision.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const SCHEMA_REV_OPTION = 'apfare_db_rev';

	// ── Table name accessors ──────────────────────────────────────────────────

	/**
	 * Return the fully qualified artefacts table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function artefacts() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'artefacts';
	}

	/**
	 * Return the fully qualified questions table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function questions() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'questions';
	}

	/**
	 * Return the fully qualified question_evidence table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function question_evidence() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'question_evidence';
	}

	/**
	 * Return the fully qualified research_log table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function research_log() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'research_log';
	}

	/**
	 * Return the fully qualified tasks table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function tasks() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'tasks';
	}

	/**
	 * Return the fully qualified person_links table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function person_links() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'person_links';
	}

	// ── Schema ────────────────────────────────────────────────────────────────

	/**
	 * The schema revision the self-heal compares with the stored one.
	 *
	 * @since  1.0.0
	 * @return int
	 */
	public static function schema_rev() {
		/**
		 * Filters the plugin-table schema revision.
		 *
		 * An extension that appends definitions through
		 * `apfare_table_definitions` folds its own revision in here, so the
		 * self-heal reruns dbDelta when it is first activated.
		 *
		 * @since 1.0.0
		 * @param int $rev Schema revision.
		 */
		return (int) apply_filters( 'apfare_schema_rev', self::SCHEMA_REV );
	}

	/**
	 * The plugin tables' column and index definitions, one dbDelta line each.
	 *
	 * @since  1.0.0
	 * @return array Table key => { columns: string[], keys: string[] }.
	 */
	public static function table_definitions() {
		$definitions = array(

			// Artefacts: the captured item (certificate, photo, notebook page,
			// letter, bible page, memorial note, spreadsheet row-set, other).
			// Binaries live in the WP media library; attachment_ids holds an
			// ordered JSON array of attachment IDs so a multi-image item
			// (photo front + back) is ONE artefact. Everything except the type
			// default is nullable ON PURPOSE: an untitled phone snap with zero
			// metadata is a valid, complete first interaction (build brief
			// Section 4.1 - capture must never gate on enrichment).
			//
			// Transcript vs comments (Genealogy Standard #26, build brief 4.2,
			// HARD requirement): transcription holds the source's content
			// verbatim; comments holds the user's own remarks. Two fields,
			// never merged. Transcription provenance: source records how the
			// transcript was made, status its state, date when it was made.
			//
			// Mills analysis fields (build brief 4.5): source_class (original/
			// derivative) and information_class (primary/secondary - a per-
			// artefact v1 simplification of per-information-item). OPTIONAL
			// dropdowns, never gates - NULL is the normal state.
			'artefacts'         => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					"artefactID varchar(50) NOT NULL DEFAULT ''",
					"gedcom varchar(191) NOT NULL DEFAULT ''",
					'title varchar(255) DEFAULT NULL',
					"artefact_type varchar(30) NOT NULL DEFAULT 'other'",
					'attachment_ids text DEFAULT NULL',
					'transcription longtext DEFAULT NULL',
					"transcription_source varchar(50) NOT NULL DEFAULT ''",
					"transcription_status varchar(12) NOT NULL DEFAULT ''",
					'transcription_date datetime DEFAULT NULL',
					'source_class varchar(12) DEFAULT NULL',
					'information_class varchar(12) DEFAULT NULL',
					"capture_source varchar(20) NOT NULL DEFAULT 'upload'",
					"triage_status varchar(10) NOT NULL DEFAULT 'inbox'",
					'tags text DEFAULT NULL',
					'comments text DEFAULT NULL',
					'created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY gedcom (gedcom)',
					'KEY artefact_ref (gedcom, artefactID)',
					'KEY triage (gedcom, triage_status)',
					'KEY atype (gedcom, artefact_type)',
				),
			),

			// Research questions: the organising unit of the workbench
			// ("Who were John Gray's parents?"). qtype distinguishes a
			// question from a conjecture (build brief 4.3); a brick wall is
			// NOT a type - it is a long-lived question with status 'stuck',
			// same object, different presentation. narrative holds the written
			// reasoning; plan holds the freeform research plan (structured
			// plan steps are apfare_tasks rows linked by questionID - no
			// seventh table). person_ids is a comma-separated list of linked
			// core personIDs (display/filter aid; the artefact-level
			// promotion trail lives in person_links).
			'questions'         => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					"questionID varchar(50) NOT NULL DEFAULT ''",
					"gedcom varchar(191) NOT NULL DEFAULT ''",
					"title varchar(255) NOT NULL DEFAULT ''",
					"qtype varchar(12) NOT NULL DEFAULT 'question'",
					'narrative longtext DEFAULT NULL',
					'plan longtext DEFAULT NULL',
					"status varchar(12) NOT NULL DEFAULT 'open'",
					'person_ids text DEFAULT NULL',
					'created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY gedcom (gedcom)',
					'KEY question_ref (gedcom, questionID)',
					'KEY status (gedcom, status)',
				),
			),

			// Question evidence: question <-> artefact/citation/record/
			// occurrence links with a stance. evidence_type says which
			// register evidence_key points into (artefact = apfare_artefacts.
			// artefactID; citation/occurrence = core IDs; record = an AP
			// Records ref when that plugin exists). stance is the working
			// judgement (supports/contradicts/neutral, spec-04); evidence_class
			// is the Mills classification of HOW it bears on the question
			// (direct/indirect/negative, build brief 4.5) - optional, never a
			// gate, NULL is the normal state.
			'question_evidence' => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					"gedcom varchar(191) NOT NULL DEFAULT ''",
					"questionID varchar(50) NOT NULL DEFAULT ''",
					"evidence_type varchar(20) NOT NULL DEFAULT 'artefact'",
					"evidence_key varchar(50) NOT NULL DEFAULT ''",
					"stance varchar(12) NOT NULL DEFAULT 'neutral'",
					'evidence_class varchar(12) DEFAULT NULL',
					'note text DEFAULT NULL',
					'ordernum int(11) NOT NULL DEFAULT 0',
					'created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY question_ref (gedcom, questionID)',
					'KEY evidence_ref (gedcom, evidence_type, evidence_key)',
				),
			),

			// Research log: what was searched, where, what was sought, and
			// what came of it. NEGATIVE RESULTS ARE FIRST-CLASS (spec-04
			// Section 2; build brief 4.4) - result is an enumerated found/
			// partial/negative, never a blank, and 'negative' (the nil
			// result) is a fully valid, valuable entry. log_date is the DATE
			// OF SEARCH - methodologically essential because online datasets
			// change. repository is free text as the researcher wrote it;
			// repoID optionally resolves to the core repositories register.
			// origin implements log-as-by-product (build brief 4.4/7.3):
			// 'auto' rows are generated by workbench actions (upload,
			// transcription, promotion) and the user only ever ENRICHES an
			// entry - creation from scratch is never required for value.
			'research_log'      => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					"gedcom varchar(191) NOT NULL DEFAULT ''",
					'log_date date DEFAULT NULL',
					'repository varchar(255) DEFAULT NULL',
					'repoID varchar(50) DEFAULT NULL',
					'sought text DEFAULT NULL',
					'search_performed text DEFAULT NULL',
					"result varchar(10) NOT NULL DEFAULT ''",
					'result_note text DEFAULT NULL',
					'questionID varchar(50) DEFAULT NULL',
					'follow_up tinyint(1) NOT NULL DEFAULT 0',
					"origin varchar(10) NOT NULL DEFAULT 'manual'",
					'created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY gedcom (gedcom)',
					'KEY question_ref (gedcom, questionID)',
					'KEY log_date (gedcom, log_date)',
					'KEY follow_up (gedcom, follow_up)',
				),
			),

			// Tasks: to-dos keyed by repository/location so "next time I'm at
			// the record office" is a one-click view (spec-04 Section 2).
			'tasks'             => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					"gedcom varchar(191) NOT NULL DEFAULT ''",
					'description text DEFAULT NULL',
					'location_key varchar(191) DEFAULT NULL',
					'questionID varchar(50) DEFAULT NULL',
					"status varchar(10) NOT NULL DEFAULT 'open'",
					'ordernum int(11) NOT NULL DEFAULT 0',
					'created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY gedcom (gedcom)',
					'KEY status (gedcom, status)',
					'KEY location_key (gedcom, location_key)',
					'KEY question_ref (gedcom, questionID)',
				),
			),

			// Person links: artefact <-> core personID assertions - the
			// promotion trail (recorded as suggested or confirmed; only the user
			// confirms). This is NOT the occurrence pile: candidate occurrences
			// live in the CORE occurrences table; this records which artefacts
			// assert something about which conclusions-register people.
			// gedcom = the workbench dataset (like every apfare_ table);
			// person_gedcom = the TREE the linked person belongs to, because
			// a core personID is only unique within its own dataset
			// (spec-00 Section 3) and the workbench spans all trees.
			// promoted_eventID: the core event a promotion attached this
			// artefact to - the queryable spine of the audit trail
			// (artefact -> evidence -> conclusion -> published core fact).
			'person_links'      => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					"gedcom varchar(191) NOT NULL DEFAULT ''",
					"artefactID varchar(50) NOT NULL DEFAULT ''",
					"person_gedcom varchar(191) NOT NULL DEFAULT ''",
					"personID varchar(50) NOT NULL DEFAULT ''",
					"status varchar(12) NOT NULL DEFAULT 'suggested'",
					'promoted_eventID varchar(50) DEFAULT NULL',
					'note text DEFAULT NULL',
					'created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY artefact_ref (gedcom, artefactID)',
					'KEY person_ref (person_gedcom, personID)',
				),
			),
		);

		/**
		 * Filters the plugin tables' definitions before dbDelta runs.
		 *
		 * An extension may append columns or keys to a table. It must not
		 * remove or change the ones listed here: dbDelta only ever adds, and
		 * the workbench relies on every column it defines.
		 *
		 * @since 1.0.0
		 * @param array $definitions Table key => { columns: string[], keys: string[] }.
		 */
		return (array) apply_filters( 'apfare_table_definitions', $definitions );
	}

	/**
	 * The six plugin table names, keyed as in table_definitions().
	 *
	 * @since  1.0.0
	 * @return array Table key => fully qualified name.
	 */
	public static function table_names() {
		return array(
			'artefacts'         => self::artefacts(),
			'questions'         => self::questions(),
			'question_evidence' => self::question_evidence(),
			'research_log'      => self::research_log(),
			'tasks'             => self::tasks(),
			'person_links'      => self::person_links(),
		);
	}

	/**
	 * Create/upgrade the plugin-owned tables via dbDelta, then check that all
	 * six tables and every column the definitions name really exist. dbDelta
	 * reports nothing when a statement fails, so the schema revision is stamped
	 * only after that check passes; otherwise the self-heal tries again.
	 *
	 * @since  0.1.0
	 * @return bool True when the schema is complete and the revision was stamped.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();
		$names           = self::table_names();

		foreach ( self::table_definitions() as $key => $definition ) {
			if ( ! isset( $names[ $key ] ) || ! is_array( $definition ) ) {
				continue;
			}
			$lines = array_merge(
				isset( $definition['columns'] ) ? (array) $definition['columns'] : array(),
				isset( $definition['keys'] ) ? (array) $definition['keys'] : array()
			);
			dbDelta( "CREATE TABLE {$names[ $key ]} (\n" . implode( ",\n", $lines ) . "\n) {$charset_collate};" );
		}

		if ( ! empty( self::missing_schema() ) ) {
			return false;
		}
		update_option( self::SCHEMA_REV_OPTION, self::schema_rev() );
		return true;
	}

	/**
	 * What the definitions name but the database lacks: the table name for a
	 * missing (or unreadable) table, "table.column" for a missing column.
	 *
	 * @since  1.0.0
	 * @return string[] Empty when all six tables are complete.
	 */
	public static function missing_schema() {
		global $wpdb;
		$definitions = self::table_definitions();
		$missing     = array();
		foreach ( self::table_names() as $key => $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check of own table; caching would hide a failed upgrade; identifier via %i.
			$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
			if ( self::read_failed() || empty( $columns ) ) {
				$missing[] = $table;
				continue;
			}
			$columns  = array_map( 'strtolower', (array) $columns );
			$expected = isset( $definitions[ $key ]['columns'] ) ? (array) $definitions[ $key ]['columns'] : array();
			foreach ( $expected as $line ) {
				$column = strtok( trim( (string) $line ), " \t" );
				if ( false !== $column && '' !== $column && ! in_array( strtolower( $column ), $columns, true ) ) {
					$missing[] = $table . '.' . $column;
				}
			}
		}
		return $missing;
	}

	// ── Multi-row changes ─────────────────────────────────────────────────────

	/**
	 * Whether the most recent query failed. Call it straight after a read that
	 * always queries: an empty result and a failed read look the same otherwise.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public static function read_failed() {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * Start a transaction around a change that spans several rows. On tables
	 * without transaction support the statements still run one by one, so
	 * callers also check and undo what they wrote rather than relying on the
	 * rollback alone.
	 *
	 * @since  1.0.0
	 * @return bool Whether the database accepted the transaction.
	 */
	public static function begin() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control statement; it names no table.
		return false !== $wpdb->query( 'START TRANSACTION' );
	}

	/**
	 * Commit the open transaction.
	 *
	 * @since  1.0.0
	 * @return bool Whether the commit succeeded.
	 */
	public static function commit() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control statement; it names no table.
		return false !== $wpdb->query( 'COMMIT' );
	}

	/**
	 * Roll back the open transaction.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function rollback() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control statement; it names no table.
		$wpdb->query( 'ROLLBACK' );
	}

	// ── Utility methods ───────────────────────────────────────────────────────

	/**
	 * Return the current UTC datetime string for created_at / updated_at.
	 *
	 * @since  0.1.0
	 * @return string MySQL DATETIME string.
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
