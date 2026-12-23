<?php

/**
 * The plugin bootstrap file
 *
 * @link              https://ancestorpress.com/
 * @since             0.1.0
 * @package           APFARE_Family_Research
 *
 * @wordpress-plugin
 * Plugin Name:       AP Family Research
 * Plugin URI:        https://ancestorpress.com/ap-family-research-wordpress-plugin/
 * Description:       The private research workbench for family historians: capture certificates, photos and notes as artefacts, organise them around research questions, keep a research log (negative searches included), and promote hardened conclusions into your tree with citations attached.
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            AncestorPress
 * Author URI:        https://ancestorpress.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Copyright:         Copyright (c) 2026 Symposium Group Ltd
 * Text Domain:       ap-family-research
 * Domain Path:       /languages
 */
// If this file is called directly, abort.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Current plugin version.
 */
define( 'APFARE_VERSION', '1.2.0' );
/**
 * Plugin directory path and URL constants.
 */
define( 'APFARE_PATH', plugin_dir_path( __FILE__ ) );
define( 'APFARE_DIR', plugin_dir_path( __FILE__ ) );
define( 'APFARE_FILE', __FILE__ );
define( 'APFARE_URL', plugin_dir_url( __FILE__ ) );
// ── AncestorPress Core Library (ANCP Core) ────────────────────────────────────
// Embedded, versioned core bundled with this plugin (Freemius SDK pattern).
// Requiring the entry registers this bundle with the shared loader; the loader
// boots the newest registered version on plugins_loaded (priority 1). The core
// owns the shared ancp_ schema INCLUDING the occurrences table (the candidate
// "is this mine?" pile lives there, spec-00 5.8) - this plugin never creates
// or renames core tables and never edits ancp-core/ in place (canonical
// source: ..\ancp-core, synced by its sync-core.ps1).
require_once APFARE_PATH . 'ancp-core/ancp-core.php';
// ── Freemius SDK integration ──────────────────────────────────────────────────
// Product 34426 (store 15032 - AncestorPress): optional account connection,
// licence administration and diagnostics, integrated the same way as the other
// AncestorPress plugins. The product's secret key lives in the dashboard only.
// If another copy of this plugin is already loaded (both editions installed),
// let the SDK hand over to it.
if ( function_exists( 'apfare_fs' ) ) {
    apfare_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'apfare_fs' ) ) {
        /**
         * The plugin's Freemius instance.
         *
         * @return Freemius
         */
        function apfare_fs() {
            global $apfare_fs;
            if ( !isset( $apfare_fs ) ) {
                // Activate multisite network integration.
                if ( !defined( 'WP_FS__PRODUCT_34426_MULTISITE' ) ) {
                    define( 'WP_FS__PRODUCT_34426_MULTISITE', true );
                }
                require_once APFARE_DIR . 'vendor/freemius/start.php';
                $apfare_fs = fs_dynamic_init( array(
                    'id'               => '34426',
                    'slug'             => 'ap-family-research',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_f3ce40c9f86fd66836afe05c7bff5',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'apfare',
                        'support' => true,
                        'contact' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $apfare_fs;
        }

        apfare_fs();
        do_action( 'apfare_fs_loaded' );
    }
    /**
     * Keep Freemius screens within the plugin's top-level page (admin.php?page=apfare),
     * not an options-general submenu.
     *
     * @return string
     */
    function apfare_fs_settings_url() {
        return admin_url( 'admin.php?page=apfare' );
    }

    apfare_fs()->add_filter( 'connect_url', 'apfare_fs_settings_url' );
    apfare_fs()->add_filter( 'after_skip_url', 'apfare_fs_settings_url' );
    apfare_fs()->add_filter( 'after_connect_url', 'apfare_fs_settings_url' );
    apfare_fs()->add_filter( 'after_pending_connect_url', 'apfare_fs_settings_url' );
}
/**
 * Cleanup on uninstall via the Freemius hook (replaces uninstall.php - the SDK
 * owns the uninstall flow). Options always go; the plugin-owned apfare_ tables go
 * only when the site owner opted in. Core (ancp_) tables are NEVER touched here
 * - core data is collectively owned by the suite (spec-00 s8).
 *
 * @return void
 */
function apfare_fs_uninstall_cleanup() {
    // The review prompt's first-seen record and this plugin's own stored answers.
    APFARE_Review_Prompt_Boot::uninstall();
    global $wpdb;
    $opted_in = get_option( 'apfare_delete_data_on_uninstall' );
    $options = array(
        'apfare_version',
        'apfare_db_version',
        'apfare_db_rev',
        'apfare_activation_time',
        'apfare_delete_data_on_uninstall',
        'apfare_coexist_block',
        'apfare_schema_error',
        'apfare_copilot_endpoint',
        'apfare_copilot_token',
        'apfare_copilot_consent'
    );
    /**
     * Filters the options removed when the plugin is uninstalled.
     *
     * @since 1.0.0
     * @param string[] $options Option names.
     */
    foreach ( (array) apply_filters( 'apfare_uninstall_options', $options ) as $option ) {
        delete_option( (string) $option );
    }
    // Staged imports and export scratch space are working copies, not research
    // records, so they go whether or not the owner chose to delete their data.
    apfare_remove_working_copies();
    if ( !$opted_in ) {
        return;
    }
    $tables = array(
        $wpdb->prefix . 'apfare_person_links',
        $wpdb->prefix . 'apfare_tasks',
        $wpdb->prefix . 'apfare_research_log',
        $wpdb->prefix . 'apfare_question_evidence',
        $wpdb->prefix . 'apfare_questions',
        $wpdb->prefix . 'apfare_artefacts'
    );
    foreach ( $tables as $table ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- opt-in uninstall of own tables; identifier bound via %i.
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
    }
}

apfare_fs()->add_action( 'after_uninstall', 'apfare_fs_uninstall_cleanup' );
/**
 * Remove the plugin's working copies: spreadsheet imports that were staged but
 * never run or cancelled (a job option and a staged CSV each), and export
 * scratch folders an interrupted download left behind.
 *
 * @return void
 */
function apfare_remove_working_copies() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off uninstall lookup of this plugin's own option names; identifier via %i.
    $job_options = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'apfare_import_job_' ) . '%' ) );
    foreach ( (array) $job_options as $option ) {
        delete_option( (string) $option );
    }
    $uploads = wp_upload_dir( null, false );
    if ( empty( $uploads['error'] ) ) {
        apfare_remove_working_dir( $uploads['basedir'] . '/ap-family-research-imports' );
        apfare_remove_working_dir( $uploads['basedir'] . '/ap-family-research-exports' );
    }
}

/**
 * Remove one of the plugin's own working folders under uploads (staged imports,
 * export scratch space) and everything in it, two levels deep at most. Links
 * are never followed.
 *
 * @param  string $dir   Folder path.
 * @param  int    $depth Levels of subfolders still allowed.
 * @return void
 */
function apfare_remove_working_dir(  $dir, $depth = 1  ) {
    if ( !is_dir( $dir ) || is_link( $dir ) ) {
        return;
    }
    $entries = scandir( $dir );
    if ( false === $entries ) {
        return;
    }
    foreach ( $entries as $entry ) {
        if ( '.' === $entry || '..' === $entry ) {
            continue;
        }
        $path = $dir . '/' . $entry;
        if ( is_dir( $path ) && !is_link( $path ) ) {
            if ( $depth > 0 ) {
                apfare_remove_working_dir( $path, $depth - 1 );
            }
        } else {
            wp_delete_file( $path );
        }
    }
    // Best-effort: a folder still holding something it did not create stays.
    // The annotation sits on its own line because the Freemius free build
    // reformats this file and moves trailing comments onto the next line.
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing the plugin's own emptied working folder on uninstall.
    @rmdir( $dir );
}

// ── Activation / deactivation hooks ──────────────────────────────────────────
/**
 * Activate: boot the core, create/upgrade tables.
 *
 * @return void
 */
function apfare_activate() {
    // Boot the core explicitly: the activation hook can fire without a fresh
    // plugins_loaded for the activating plugin, so we cannot rely on the
    // plugins_loaded boot here. Idempotent - a no-op if already booted.
    if ( class_exists( 'AncestorPress\\Core\\Loader' ) ) {
        \AncestorPress\Core\Loader::boot();
    }
    require_once APFARE_PATH . 'includes/class-apfare-activator.php';
    APFARE_Activator::activate();
}

register_activation_hook( __FILE__, 'apfare_activate' );
/**
 * Deactivate (non-destructive - see the deactivator).
 *
 * @return void
 */
function apfare_deactivate() {
    require_once APFARE_PATH . 'includes/class-apfare-deactivator.php';
    APFARE_Deactivator::deactivate();
}

register_deactivation_hook( __FILE__, 'apfare_deactivate' );
// ── Load and run the plugin ───────────────────────────────────────────────────
require_once APFARE_PATH . 'includes/class-apfare.php';
require_once APFARE_PATH . 'includes/class-apfare-activator.php';
// Support Copilot (vendored help widget): the Help button on the plugin's admin
// screens. It sends nothing until an administrator opens it and accepts the
// privacy notice it shows, and it authorises through the site's Freemius opt-in
// or an admin-entered support token, so no credential ships in the package.
require_once APFARE_PATH . 'includes/class-apfare-support-copilot-boot.php';
// Register before the newest-wins loader negotiates (plugins_loaded 99) so this
// copy takes part in that negotiation. The config is queued separately on `init`,
// since it carries translated strings.
add_action( 'plugins_loaded', array('APFARE_Support_Copilot_Boot', 'register') );
// WordPress.org review prompt (the shared BWD module, vendored in
// includes/review-prompt/), in both editions and identical in each, required here
// at file scope so it takes part in the module's newest-wins negotiation at
// plugins_loaded. It asks once the user has had a real success, and every answer
// is stored, so a dismissed ask never comes back.
require_once APFARE_PATH . 'includes/class-apfare-review-prompt-boot.php';
APFARE_Review_Prompt_Boot::register();
/**
 * Run database table creation/update check on every admin load.
 *
 * The activation hook only fires on first activation. When the plugin is
 * updated via FTP or dashboard upload without deactivation, the hook does
 * not re-fire. This function ensures the plugin-owned tables are created or
 * updated whenever the stored DB version does not match the current version.
 * (Same self-heal pattern as AP Family Trees and AP One-Name Studies.)
 *
 * @return void
 */
function apfare_check_db_version() {
    // Admin-only: front-end loads must not pay for a SHOW TABLES probe.
    if ( !is_admin() ) {
        return;
    }
    global $wpdb;
    $stored_version = get_option( 'apfare_db_version' );
    // Rebuild when the plugin version OR the plugin-table schema revision
    // changed (the rev moves between releases when a table gains a column).
    $needs_tables = APFARE_VERSION !== $stored_version || APFARE_DB::schema_rev() !== (int) get_option( APFARE_DB::SCHEMA_REV_OPTION );
    if ( !$needs_tables ) {
        // Cheap existence probe to catch a previous upgrade that silently
        // failed. apfare_ tables are plugin-owned, fixed prefix - no core map.
        $artefacts_table = $wpdb->prefix . 'apfare_artefacts';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema existence check; caching would mask a missing table after a failed upgrade.
        if ( !$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $artefacts_table ) ) ) {
            $needs_tables = true;
        }
    }
    if ( $needs_tables ) {
        // Stamp the version only when the schema actually ran. If the
        // co-existence guard blocked it (an old un-adopted Family Trees is
        // present), create_tables() returns false and we leave the version
        // unstamped so this check keeps re-trying until Trees updates.
        if ( APFARE_Activator::create_tables() ) {
            update_option( 'apfare_db_version', APFARE_VERSION );
        }
    }
}

add_action( 'plugins_loaded', 'apfare_check_db_version' );
// Co-existence guard notice: shown while the core prefix migration is blocked
// because an old, un-adopted AP Family Trees is still on the legacy tables.
add_action( 'admin_notices', array('APFARE_Activator', 'render_coexistence_notice') );
// Schema notice: shown while the last install stopped on a core migration error
// or on plugin tables that could not be created.
add_action( 'admin_notices', array('APFARE_Activator', 'render_schema_notice') );
/**
 * Boot the plugin orchestrator.
 *
 * @return void
 */
function apfare_run() {
    $plugin = new APFARE();
    $plugin->run();
}

apfare_run();