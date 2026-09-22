<?php

/**
 * AP Family Research - Core Plugin Class
 *
 * Orchestrates all hooks. This plugin is the PRIVATE research workbench over
 * the shared ANCP Core (spec-04): it owns the six apfare_ research tables plus
 * the admin workbench surface, and nothing else. The candidate occurrence
 * pile lives in the CORE occurrences table and is reached through the core
 * API (Occurrences_Table) - never through plugin-owned SQL.
 *
 * There are deliberately NO public-facing hooks: private by definition
 * (spec-04 Section 1) - no shortcodes, no rewrites, no front-end rendering,
 * ever. Publishing conclusions is what promotion into core (and Trees/
 * Archive's display) is for.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      0.1.0
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Core plugin class.
 *
 * @since 0.1.0
 */
class APFARE {
    /**
     * Hook loader.
     *
     * @var APFARE_Loader
     */
    protected $loader;

    /**
     * Plugin slug.
     *
     * @var string
     */
    protected $plugin_name;

    /**
     * Plugin version.
     *
     * @var string
     */
    protected $version;

    /**
     * Constructor.
     *
     * @since 0.1.0
     */
    public function __construct() {
        $this->plugin_name = 'ap-family-research';
        $this->version = ( defined( 'APFARE_VERSION' ) ? APFARE_VERSION : '0.1.0' );
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_privacy_hooks();
        // No define_public_hooks() and none coming: private by definition.
    }

    /**
     * Load all required files.
     *
     * The core data-access layer (Tables, Occurrences_Table, core table
     * classes) is loaded by the ANCP Core Library on boot (plugins_loaded
     * priority 1), so it is available to every hook callback. Only the
     * plugin-owned apfare_ layer is loaded here.
     *
     * @since  0.1.0
     * @return void
     */
    private function load_dependencies() {
        require_once APFARE_DIR . 'includes/class-apfare-loader.php';
        require_once APFARE_DIR . 'includes/class-apfare-dataset.php';
        require_once APFARE_DIR . 'includes/class-apfare-capture.php';
        require_once APFARE_DIR . 'includes/class-apfare-media-privacy.php';
        require_once APFARE_DIR . 'includes/db/class-apfare-db.php';
        require_once APFARE_DIR . 'includes/db/class-apfare-artefacts-table.php';
        require_once APFARE_DIR . 'includes/db/class-apfare-research-log-table.php';
        require_once APFARE_DIR . 'includes/db/class-apfare-person-links-table.php';
        require_once APFARE_DIR . 'includes/db/class-apfare-questions-table.php';
        require_once APFARE_DIR . 'includes/db/class-apfare-question-evidence-table.php';
        require_once APFARE_DIR . 'includes/db/class-apfare-tasks-table.php';
        require_once APFARE_DIR . 'includes/class-apfare-promote.php';
        require_once APFARE_DIR . 'includes/class-apfare-export.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-inbox.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-import.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-artefacts.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-questions.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-log.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-tasks.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-promote.php';
        require_once APFARE_DIR . 'admin/class-apfare-admin-export.php';
        $this->loader = new APFARE_Loader();
    }

    /**
     * Register all admin-facing hooks.
     *
     * Form handlers for the spine (capture -> artefact -> question -> log ->
     * promote -> export) register here.
     *
     * @since  0.1.0
     * @return void
     */
    private function define_admin_hooks() {
        $plugin_admin = new APFARE_Admin($this->plugin_name, $this->version);
        $this->loader->add_action( 'admin_menu', $plugin_admin, 'register_menu' );
        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
        // Capture station handlers (each checks APFARE_Admin::CAP + a nonce).
        $this->loader->add_action( 'admin_post_apfare_capture', 'APFARE_Admin_Inbox', 'handle_capture' );
        $this->loader->add_action( 'admin_post_apfare_file_artefact', 'APFARE_Admin_Inbox', 'handle_file' );
        $this->loader->add_action( 'admin_post_apfare_discard_artefact', 'APFARE_Admin_Inbox', 'handle_discard' );
        $this->loader->add_action( 'admin_post_apfare_import_upload', 'APFARE_Admin_Import', 'handle_upload' );
        $this->loader->add_action( 'admin_post_apfare_import_run', 'APFARE_Admin_Import', 'handle_run' );
        $this->loader->add_action( 'admin_post_apfare_import_cancel', 'APFARE_Admin_Import', 'handle_cancel' );
        // Artefact store handlers (Work Package 2).
        $this->loader->add_action( 'admin_post_apfare_save_artefact', 'APFARE_Admin_Artefacts', 'handle_save' );
        $this->loader->add_action( 'admin_post_apfare_link_person', 'APFARE_Admin_Artefacts', 'handle_link_person' );
        $this->loader->add_action( 'admin_post_apfare_unlink_person', 'APFARE_Admin_Artefacts', 'handle_unlink_person' );
        // Questions station handlers (Work Package 3).
        $this->loader->add_action( 'admin_post_apfare_create_question', 'APFARE_Admin_Questions', 'handle_create' );
        $this->loader->add_action( 'admin_post_apfare_save_question', 'APFARE_Admin_Questions', 'handle_save' );
        $this->loader->add_action( 'admin_post_apfare_delete_question', 'APFARE_Admin_Questions', 'handle_delete' );
        $this->loader->add_action( 'admin_post_apfare_add_evidence', 'APFARE_Admin_Questions', 'handle_add_evidence' );
        $this->loader->add_action( 'admin_post_apfare_remove_evidence', 'APFARE_Admin_Questions', 'handle_remove_evidence' );
        $this->loader->add_action( 'admin_post_apfare_add_step', 'APFARE_Admin_Questions', 'handle_add_step' );
        $this->loader->add_action( 'admin_post_apfare_toggle_step', 'APFARE_Admin_Questions', 'handle_toggle_step' );
        $this->loader->add_action( 'admin_post_apfare_delete_step', 'APFARE_Admin_Questions', 'handle_delete_step' );
        $this->loader->add_action( 'admin_post_apfare_question_add_person', 'APFARE_Admin_Questions', 'handle_add_person' );
        $this->loader->add_action( 'admin_post_apfare_question_remove_person', 'APFARE_Admin_Questions', 'handle_remove_person' );
        // Research log + Tasks handlers (Work Package 4).
        $this->loader->add_action( 'admin_post_apfare_add_log', 'APFARE_Admin_Log', 'handle_add' );
        $this->loader->add_action( 'admin_post_apfare_save_log', 'APFARE_Admin_Log', 'handle_save' );
        $this->loader->add_action( 'admin_post_apfare_delete_log', 'APFARE_Admin_Log', 'handle_delete' );
        $this->loader->add_action( 'admin_post_apfare_add_task', 'APFARE_Admin_Tasks', 'handle_add' );
        $this->loader->add_action( 'admin_post_apfare_toggle_task', 'APFARE_Admin_Tasks', 'handle_toggle' );
        $this->loader->add_action( 'admin_post_apfare_delete_task', 'APFARE_Admin_Tasks', 'handle_delete' );
        // Promote handler (Work Package 5 - the one-way valve into core).
        $this->loader->add_action( 'admin_post_apfare_promote', 'APFARE_Admin_Promote', 'handle_promote' );
        // Export handlers (Work Package 6 - the walk-away guarantee) and the
        // delete-on-uninstall choice that sits on the same screen.
        $this->loader->add_action( 'admin_post_apfare_export_log', 'APFARE_Admin_Export', 'handle_export_log' );
        $this->loader->add_action( 'admin_post_apfare_export_artefacts', 'APFARE_Admin_Export', 'handle_export_artefacts' );
        $this->loader->add_action( 'admin_post_apfare_export_dossier', 'APFARE_Admin_Export', 'handle_export_dossier' );
        $this->loader->add_action( 'admin_post_apfare_export_archive', 'APFARE_Admin_Export', 'handle_export_archive' );
        $this->loader->add_action( 'admin_post_apfare_save_uninstall_setting', 'APFARE_Admin_Export', 'handle_save_uninstall_setting' );
    }

    /**
     * Keep captured files out of what WordPress lists.
     *
     * These hooks add no output anywhere: they withhold the plugin's own uploads
     * from the REST API media endpoint, attachment pages and the media library
     * for anyone who cannot manage the plugin (private by definition).
     *
     * @since  1.0.0
     * @return void
     */
    private function define_privacy_hooks() {
        $this->loader->add_filter( 'rest_attachment_query', 'APFARE_Media_Privacy', 'filter_rest_query' );
        $this->loader->add_filter(
            'rest_request_before_callbacks',
            'APFARE_Media_Privacy',
            'filter_rest_request',
            10,
            3
        );
        $this->loader->add_filter( 'ajax_query_attachments_args', 'APFARE_Media_Privacy', 'filter_media_grid' );
        $this->loader->add_action( 'pre_get_posts', 'APFARE_Media_Privacy', 'filter_media_list' );
        $this->loader->add_action(
            'template_redirect',
            'APFARE_Media_Privacy',
            'block_attachment_page',
            0
        );
    }

    /**
     * Run the loader to register all hooks with WordPress.
     *
     * @since  0.1.0
     * @return void
     */
    public function run() {
        $this->loader->run();
    }

}
