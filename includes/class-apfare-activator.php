<?php
/**
 * AP Family Research - Activator
 *
 * Creates the plugin-owned tables (apfare_artefacts, apfare_questions,
 * apfare_question_evidence, apfare_research_log, apfare_tasks, apfare_person_links).
 * Core tables - INCLUDING the shared occurrences table - are owned by the
 * ANCP Core Library (Schema); this activator delegates their creation to
 * the core and never defines core schema itself. Safe to call on both fresh
 * installs and upgrades.
 *
 * CO-EXISTENCE GUARD (standalone install): the shared core renames the legacy
 * apft_ core tables to ancp_ on first adoption (spec-00 Section 9). If this
 * plugin is activated on a site still running the OLD, un-adopted AP Family
 * Trees (its live data in apft_ tables), running that rename would rip the
 * tables out from under Trees. So before any migration we detect that state
 * and abort safely, leaving every table untouched and asking the owner to
 * update AP Family Trees to its core-adoption release first. (Ported from AP
 * Family Archive's guard - plugin-activator level, no core changes.)
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation routines.
 *
 * @since 0.1.0
 */
class APFARE_Activator {

	/**
	 * Option flag set when the co-existence guard has blocked the migration.
	 * Its presence drives the admin notice; it is cleared the moment the
	 * blocking condition clears (Trees updated to the core-adoption release).
	 *
	 * @var string
	 */
	const COEXIST_OPTION = 'apfare_coexist_block';

	/**
	 * Option holding the reason the last schema install stopped (a failed core
	 * migration, or plugin tables that could not be created). Shown to
	 * administrators until an install completes.
	 *
	 * @var string
	 */
	const SCHEMA_ERROR_OPTION = 'apfare_schema_error';

	/**
	 * Create/upgrade tables and stamp versions.
	 *
	 * @return void
	 */
	public static function activate() {
		$proceeded = self::create_tables();

		update_option( 'apfare_version', APFARE_VERSION );
		if ( ! get_option( 'apfare_activation_time' ) ) {
			update_option( 'apfare_activation_time', time() );
		}
		// Only stamp the DB version once the schema actually ran. When the
		// co-existence guard blocked it, leaving this unstamped keeps the
		// plugins_loaded self-heal check re-trying on every admin load until
		// Trees updates.
		if ( $proceeded ) {
			update_option( 'apfare_db_version', APFARE_VERSION );
		}
	}

	/**
	 * Create/upgrade all tables the plugin needs.
	 *
	 * Core tables (trees, people, occurrences, media, citations, ...) are
	 * created by the ANCP Core Library. Plugin-owned tables (the six apfare_
	 * research tables) are created here. Both use dbDelta and are safe to
	 * re-run on upgrades. Called from the plugins_loaded self-heal check as
	 * well as activation, so the core boot is guarded rather than assumed.
	 * (Same pattern as AP Family Trees and AP One-Name Studies.)
	 *
	 * @return bool True when the migration and both schema installs completed;
	 *              false when the co-existence guard blocked them, the core
	 *              migration reported an error, or the plugin tables could not
	 *              be verified. The caller stamps versions only on true.
	 */
	public static function create_tables() {
		// Ensure the core is booted, then let it own the core-table schema.
		if ( class_exists( 'AncestorPress\Core\Loader' ) && ! \AncestorPress\Core\Loader::is_booted() ) {
			\AncestorPress\Core\Loader::boot();
		}

		// Co-existence guard: never migrate/clobber an old, un-adopted AP
		// Family Trees still on the legacy apft_ tables (see the class header).
		if ( self::old_family_trees_present() ) {
			update_option( self::COEXIST_OPTION, 1 );
			return false;
		}
		delete_option( self::COEXIST_OPTION );

		// Run the apft_ -> ancp_ prefix migration first (guarded, idempotent,
		// abort-safe) so the schema install targets the correct names. On a
		// Research-first install this is a no-op that stamps the ancp_ prefix.
		// When it reports an error the tables are in a state it would not
		// touch, so nothing further is installed on top of them.
		if ( class_exists( 'AncestorPress\Core\Migrator' ) ) {
			$migration = \AncestorPress\Core\Migrator::maybe_migrate();
			if ( is_array( $migration ) && isset( $migration['status'] ) && 'error' === $migration['status'] ) {
				self::record_schema_error(
					sprintf(
						/* translators: %s: the error reported by the shared core library. */
						__( 'AP Family Research could not finish setting up its database: moving the shared AncestorPress tables to their current names failed (%s). Nothing further was installed. Please take a database backup and contact support.', 'ap-family-research' ),
						isset( $migration['error'] ) ? (string) $migration['error'] : __( 'no detail given', 'ap-family-research' )
					)
				);
				return false;
			}
		}
		if ( class_exists( 'AncestorPress\Core\Schema' ) ) {
			\AncestorPress\Core\Schema::install();
		}

		// Plugin-owned tables (not part of the shared core).
		if ( ! class_exists( 'APFARE_DB' ) ) {
			require_once APFARE_PATH . 'includes/db/class-apfare-db.php';
		}
		if ( ! APFARE_DB::create_tables() ) {
			self::record_schema_error(
				sprintf(
					/* translators: %s: comma-separated list of missing tables or table.column names. */
					__( 'AP Family Research could not create or update its database tables. Missing: %s. It will try again on the next admin page load; if this notice stays, check that the database user can create and alter tables.', 'ap-family-research' ),
					implode( ', ', APFARE_DB::missing_schema() )
				)
			);
			return false;
		}
		delete_option( self::SCHEMA_ERROR_OPTION );
		return true;
	}

	/**
	 * Remember why the schema install stopped, for the admin notice.
	 *
	 * @param  string $message Plain-text reason.
	 * @return void
	 */
	private static function record_schema_error( $message ) {
		update_option( self::SCHEMA_ERROR_OPTION, (string) $message, false );
	}

	// ── Co-existence detection ────────────────────────────────────────────────

	/**
	 * Whether an old, un-adopted AP Family Trees is present and would be
	 * clobbered by the core prefix migration.
	 *
	 * Gathers the live signals and applies the pure decision below; the result
	 * passes through a filter so a site owner or test can override it.
	 *
	 * @return bool
	 */
	public static function old_family_trees_present() {
		$on_core = class_exists( 'AncestorPress\Core\Table_Map' )
			&& \AncestorPress\Core\Table_Map::TARGET_PREFIX === \AncestorPress\Core\Table_Map::active_prefix();

		$blocked = self::coexistence_blocked(
			self::family_trees_active(),
			$on_core,
			self::core_people_table_exists( self::legacy_prefix() ),
			self::core_people_table_exists( self::target_prefix() )
		);

		/**
		 * Filter the AP Family Trees co-existence decision (also a test seam).
		 *
		 * @since 0.9.0
		 * @param bool $blocked True to block the core migration.
		 */
		return (bool) apply_filters( 'apfare_coexistence_block', $blocked );
	}

	/**
	 * The pure decision: block the migration only when AP Family Trees is
	 * present, the shared core has NOT been adopted yet, and its legacy
	 * apft_ core data is live (present) with no ancp_ core tables to move to.
	 *
	 * @param  bool $trees_active AP Family Trees is active.
	 * @param  bool $on_core      The shared core prefix is already ancp_.
	 * @param  bool $has_legacy   A legacy apft_ core table exists.
	 * @param  bool $has_target   The ancp_ core table already exists.
	 * @return bool
	 */
	public static function coexistence_blocked( $trees_active, $on_core, $has_legacy, $has_target ) {
		if ( ! $trees_active ) {
			return false; // Trees absent -> any apft_ tables are orphaned; safe to adopt.
		}
		if ( $on_core ) {
			return false; // Already on the shared core -> nothing to protect.
		}
		return $has_legacy && ! $has_target; // Old Trees on apft_, not yet migrated.
	}

	/**
	 * Whether AP Family Trees is active on this site.
	 *
	 * @return bool
	 */
	private static function family_trees_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( 'ap-family-trees/ap-family-trees.php' ) ) {
			return true;
		}
		// Fallback: Trees loaded under a non-standard folder name still defines
		// these markers.
		return defined( 'APFT_VERSION' ) || function_exists( 'apft_fs' );
	}

	/**
	 * Whether the core `people` table exists under a given prefix.
	 *
	 * @param  string $prefix Core prefix (apft_ or ancp_).
	 * @return bool
	 */
	private static function core_people_table_exists( $prefix ) {
		global $wpdb;
		$name = $wpdb->prefix . $prefix . 'people';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off schema probe at activation; caching would mask reality.
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
	}

	/**
	 * Legacy core prefix (from the core map when booted, else the constant).
	 *
	 * @return string
	 */
	private static function legacy_prefix() {
		return class_exists( 'AncestorPress\Core\Table_Map' ) ? \AncestorPress\Core\Table_Map::LEGACY_PREFIX : 'apft_';
	}

	/**
	 * Target core prefix (from the core map when booted, else the constant).
	 *
	 * @return string
	 */
	private static function target_prefix() {
		return class_exists( 'AncestorPress\Core\Table_Map' ) ? \AncestorPress\Core\Table_Map::TARGET_PREFIX : 'ancp_';
	}

	/**
	 * Admin notice shown while the co-existence guard is blocking (hooked on
	 * admin_notices from the main plugin file).
	 *
	 * @return void
	 */
	public static function render_coexistence_notice() {
		if ( ! get_option( self::COEXIST_OPTION ) ) {
			return;
		}
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>'
			. esc_html__( 'AP Family Research shares data with AP Family Trees. Please update AP Family Trees to its core-adoption release first, then activate Research.', 'ap-family-research' )
			. '</p></div>';
	}

	/**
	 * Admin notice shown while the last schema install stopped on an error
	 * (hooked on admin_notices from the main plugin file).
	 *
	 * @return void
	 */
	public static function render_schema_notice() {
		$message = (string) get_option( self::SCHEMA_ERROR_OPTION, '' );
		if ( '' === $message || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}
}
