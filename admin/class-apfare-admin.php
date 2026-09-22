<?php
/**
 * AP Family Research - Admin
 *
 * The workbench surface: the menu, the brand frame, the tab shell and the
 * shared notices. Every station of the v1 spine (capture -> artefact ->
 * question -> log; promote is Work Package 5) renders through its own
 * APFARE_Admin_* class; nothing off the spine gets a tab.
 *
 * Every screen is admin-only behind APFARE_Admin::CAP - this plugin has no
 * public surface, by definition (spec-04 Section 1).
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens and form handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin {

	/**
	 * Capability required for every screen and handler in this plugin.
	 *
	 * @var string
	 */
	const CAP = 'manage_options';

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Menu page hook suffix, set on registration.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_name Plugin slug.
	 * @param string $version     Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the top-level admin menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		// The official AncestorPress mark (white strokes for the dark sidebar) -
		// the same icon as AP Family Trees so the suite reads as one family.
		$svg_icon = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256">'
			. '<line x1="128" y1="82" x2="128" y2="128" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="60" y1="128" x2="196" y2="128" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="60" y1="128" x2="60" y2="174" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="128" y1="128" x2="128" y2="174" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="196" y1="128" x2="196" y2="174" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<circle cx="128" cy="56" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '<circle cx="60" cy="200" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '<circle cx="128" cy="200" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '<circle cx="196" cy="200" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '</svg>'
		);

		// Position '30.4': the suite bunches under AP Family Trees (30) -
		// ONS is 30.1, Archive 30.2, Records reserves 30.3 (its plugin code
		// 20.03 precedes this one's 20.04). Decimal-string positions cannot
		// collide-and-overwrite the way duplicate integers do.
		$this->page_hook = add_menu_page(
			__( 'AP Family Research', 'ap-family-research' ),
			__( 'AP Family Research', 'ap-family-research' ),
			self::CAP,
			'apfare',
			array( $this, 'render_page' ),
			$svg_icon,
			'30.4'
		);
	}

	/**
	 * Enqueue admin styles on AncestorPress Family Research screens.
	 *
	 * Cache-busted with filemtime so same-version rebuilds never serve stale
	 * assets (estate convention).
	 *
	 * @param  string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_styles( $hook ) {
		$is_ours = ( $hook === $this->page_hook ) || ( false !== strpos( (string) $hook, 'apfare' ) );
		if ( ! $is_ours ) {
			return;
		}
		// AncestorPress brand system (same treatment as AP Family Trees / ONS). The
		// brand faces are named with system fallbacks; nothing is loaded from a
		// remote font service.
		$brand = APFARE_DIR . 'admin/css/apfare-admin-brand.css';
		wp_enqueue_style(
			'apfare-admin-brand',
			APFARE_URL . 'admin/css/apfare-admin-brand.css',
			array(),
			file_exists( $brand ) ? (string) filemtime( $brand ) : $this->version
		);
		$css = APFARE_DIR . 'admin/css/apfare-admin.css';
		wp_enqueue_style(
			'apfare-admin',
			APFARE_URL . 'admin/css/apfare-admin.css',
			array( 'apfare-admin-brand' ),
			file_exists( $css ) ? (string) filemtime( $css ) : $this->version
		);

		/**
		 * Fires after the workbench styles are enqueued on the plugin's screens.
		 *
		 * @since 1.0.0
		 * @param string $hook Current admin page hook.
		 */
		do_action( 'apfare_admin_enqueue_styles', $hook );
	}

	/**
	 * The workbench stations (tabs), in spine order.
	 *
	 * @return array<string, string> slug => label.
	 */
	private function tabs() {
		$tabs = array(
			'inbox'     => __( 'Inbox', 'ap-family-research' ),
			'import'    => __( 'Import', 'ap-family-research' ),
			'artefacts' => __( 'Artefacts', 'ap-family-research' ),
			'questions' => __( 'Questions', 'ap-family-research' ),
			'log'       => __( 'Research log', 'ap-family-research' ),
			'tasks'     => __( 'Tasks', 'ap-family-research' ),
			'export'    => __( 'Export', 'ap-family-research' ),
		);
		/**
		 * Filter the workbench tabs. A tab added here renders through the
		 * apfare_render_tab action.
		 *
		 * @since 0.6.0
		 * @param array $tabs slug => label.
		 */
		return apply_filters( 'apfare_tabs', $tabs );
	}

	/**
	 * Render the workbench page (scaffold placeholders per station).
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'ap-family-research' ) );
		}

		$tabs = $this->tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selector, no state change.
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'inbox';
		if ( ! isset( $tabs[ $active ] ) ) {
			$active = 'inbox';
		}
		?>
		<div class="wrap apfare-admin">
			<?php require APFARE_DIR . 'admin/partials/apfare-admin-page-header.php'; ?>

			<h1 class="screen-reader-text"><?php esc_html_e( 'AP Family Research', 'ap-family-research' ); ?></h1>

			<nav class="nav-tab-wrapper apfare-tabs">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a class="nav-tab <?php echo $slug === $active ? 'nav-tab-active' : ''; ?>"
						href="<?php echo esc_url( admin_url( 'admin.php?page=apfare&tab=' . $slug ) ); ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php $this->render_notice(); ?>

			<?php
			if ( 'inbox' === $active ) {
				APFARE_Admin_Inbox::render();
			} elseif ( 'import' === $active ) {
				APFARE_Admin_Import::render();
			} elseif ( 'artefacts' === $active ) {
				APFARE_Admin_Artefacts::render();
			} elseif ( 'questions' === $active ) {
				APFARE_Admin_Questions::render();
			} elseif ( 'log' === $active ) {
				APFARE_Admin_Log::render();
			} elseif ( 'tasks' === $active ) {
				APFARE_Admin_Tasks::render();
			} elseif ( 'export' === $active ) {
				APFARE_Admin_Export::render();
			} else {
				/**
				 * Fires for a tab the workbench does not render itself, such
				 * as one added through the apfare_tabs filter.
				 *
				 * @since 0.6.0
				 * @param string $active The active tab slug.
				 */
				do_action( 'apfare_render_tab', $active );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render the notice carried by an apfare_msg redirect, if any.
	 *
	 * @return void
	 */
	private function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice key set by our own redirects.
		$msg = isset( $_GET['apfare_msg'] ) ? sanitize_key( wp_unslash( $_GET['apfare_msg'] ) ) : '';
		if ( '' === $msg ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only count.
		$count = isset( $_GET['apfare_count'] ) ? absint( $_GET['apfare_count'] ) : 0;

		$notices = array(
			/* translators: %d: number of items. */
			'captured'               => array( 'success', __( 'Captured - %d item(s) added to the inbox.', 'ap-family-research' ) ),
			/* translators: %d: number of items. */
			'captured_with_errors'   => array( 'warning', __( 'Captured %d item(s), but some files could not be uploaded or saved, so they were not kept.', 'ap-family-research' ) ),
			'capture_failed'         => array( 'error', __( 'Nothing was captured - the files could not be uploaded or saved.', 'ap-family-research' ) ),
			'nothing_uploaded'       => array( 'warning', __( 'No file was chosen.', 'ap-family-research' ) ),
			'filed'                  => array( 'success', __( 'Filed into the artefact store.', 'ap-family-research' ) ),
			'discarded'              => array( 'success', __( 'Discarded - the item and its file(s) were deleted.', 'ap-family-research' ) ),
			'discard_failed'         => array( 'error', __( 'Not discarded.', 'ap-family-research' ), true ),
			'discarded_files_remain' => array( 'warning', __( 'Discarded, but not completely.', 'ap-family-research' ), true ),
			'saved'                  => array( 'success', __( 'Saved.', 'ap-family-research' ) ),
			'linked'                 => array( 'success', __( 'Person linked.', 'ap-family-research' ) ),
			'unlinked'               => array( 'success', __( 'Link removed.', 'ap-family-research' ) ),
			'question_created'       => array( 'success', __( 'Question added.', 'ap-family-research' ) ),
			'question_saved'         => array( 'success', __( 'Question saved.', 'ap-family-research' ) ),
			'question_deleted'       => array( 'success', __( 'Question deleted - its plan steps live on in the Tasks list.', 'ap-family-research' ) ),
			'evidence_linked'        => array( 'success', __( 'Evidence linked.', 'ap-family-research' ) ),
			'evidence_removed'       => array( 'success', __( 'Evidence link removed.', 'ap-family-research' ) ),
			'step_added'             => array( 'success', __( 'Plan step added.', 'ap-family-research' ) ),
			'step_toggled'           => array( 'success', __( 'Step updated.', 'ap-family-research' ) ),
			'step_removed'           => array( 'success', __( 'Step removed.', 'ap-family-research' ) ),
			'logged'                 => array( 'success', __( 'Search recorded.', 'ap-family-research' ) ),
			/* translators: %d: number of earlier overlapping searches. */
			'already_searched'       => array( 'warning', __( 'Recorded - but you already searched this %d time(s) before. The earlier attempts are listed below.', 'ap-family-research' ) ),
			'log_saved'              => array( 'success', __( 'Log entry saved.', 'ap-family-research' ) ),
			'log_deleted'            => array( 'success', __( 'Log entry deleted.', 'ap-family-research' ) ),
			'task_added'             => array( 'success', __( 'Task added.', 'ap-family-research' ) ),
			'task_toggled'           => array( 'success', __( 'Task updated.', 'ap-family-research' ) ),
			'task_deleted'           => array( 'success', __( 'Task removed.', 'ap-family-research' ) ),
			/* translators: %d: number of artefacts attached to the promoted fact. */
			'promoted'               => array( 'success', __( 'Promoted into the tree - a new fact with %d artefact(s) attached as media and citations.', 'ap-family-research' ) ),
			/* translators: %d: number of artefacts attached to the promoted fact. */
			'promoted_not_answered'  => array( 'warning', __( 'Promoted into the tree with %d artefact(s) attached, but the question could not be marked answered.', 'ap-family-research' ) ),
			'promote_failed'         => array( 'error', __( 'The promotion did not go through, and the question was not marked answered.', 'ap-family-research' ), true ),
			/* translators: %d: number of rows imported. */
			'imported'               => array( 'success', __( 'Imported %d row(s) as artefacts.', 'ap-family-research' ) ),
			'import_upload_failed'   => array( 'error', __( 'The spreadsheet upload failed.', 'ap-family-research' ) ),
			'import_not_csv'         => array( 'error', __( 'That is not a CSV file. Working in Excel? Use File > Save As > CSV first.', 'ap-family-research' ) ),
			'import_empty'           => array( 'warning', __( 'The file has no data rows.', 'ap-family-research' ) ),
			'import_too_big'         => array( 'error', __( 'That file has more than 20,000 rows - split it and import the parts.', 'ap-family-research' ) ),
			'import_gone'            => array( 'error', __( 'That import is no longer staged - upload the file again.', 'ap-family-research' ) ),
			'import_cancelled'       => array( 'success', __( 'Import cancelled - the staged file was deleted.', 'ap-family-research' ) ),
			'error'                  => array( 'error', __( 'Something went wrong.', 'ap-family-research' ), true ),
		);
		/**
		 * Filters the notices the workbench can show after a redirect.
		 *
		 * @since 1.0.0
		 * @param array $notices Notice key => array( type, text, carries detail ). When
		 *                       the third item is true the notice also shows the
		 *                       apfare_detail text the redirect carried.
		 */
		$notices = (array) apply_filters( 'apfare_admin_notices', $notices );
		if ( ! isset( $notices[ $msg ] ) || ! is_array( $notices[ $msg ] ) || count( $notices[ $msg ] ) < 2 ) {
			return;
		}
		list( $type, $text ) = $notices[ $msg ];
		if ( false !== strpos( $text, '%d' ) ) {
			$text = sprintf( $text, $count ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- comment sits on the array entry above.
		}
		// Some notices carry a human-readable detail from the redirect.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only detail set by our own redirects.
		$detail = isset( $_GET['apfare_detail'] ) ? sanitize_text_field( wp_unslash( $_GET['apfare_detail'] ) ) : '';
		if ( '' !== $detail && ! empty( $notices[ $msg ][2] ) ) {
			$text .= ' ' . $detail;
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}
}
