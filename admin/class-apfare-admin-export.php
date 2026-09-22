<?php
/**
 * AP Family Research - Export station (Work Package 6).
 *
 * The walk-away screen: download the research log, the artefact metadata,
 * or a full archive of everything (with the original files and a plain-
 * English orientation note). Every button is an admin action behind
 * APFARE_Admin::CAP - private by definition, no public surface.
 *
 * Downloads fail closed: each handler has APFARE_Export assemble the whole
 * download first, and any failure (a database read, a missing file, a short
 * write) becomes an error page instead of a file. Only a complete export is
 * sent, with its exact length, so a failure while sending shows in the browser
 * as an incomplete download rather than a finished one.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export screen and download handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Export {

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Export tab.
	 *
	 * @return void
	 */
	public static function render() {
		$gedcom      = APFARE_Dataset::GEDCOM;
		$artefacts   = APFARE_Artefacts_Table::count_by_tree( $gedcom, array() );
		$log_count   = APFARE_Research_Log_Table::count_by_tree( $gedcom );
		$questions   = count( APFARE_Questions_Table::get_by_tree( $gedcom ) );
		$archive_url = wp_nonce_url( admin_url( 'admin-post.php?action=apfare_export_archive' ), 'apfare_export_archive' );
		$log_url     = wp_nonce_url( admin_url( 'admin-post.php?action=apfare_export_log' ), 'apfare_export_log' );
		$art_url     = wp_nonce_url( admin_url( 'admin-post.php?action=apfare_export_artefacts' ), 'apfare_export_artefacts' );
		?>
		<div class="apfare-card">
			<h2><?php esc_html_e( 'Your data is yours - take all of it, any time', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Everything here exports in open formats that outlive any software: CSV spreadsheets, plain-text notes and your original files. Nothing is held back, nothing is locked in, and nothing is changed on the way out - names, dates and places leave exactly as you recorded them, negative searches included.', 'ap-family-research' ); ?></p>
		</div>

		<div class="apfare-detail-row">
			<div class="apfare-card apfare-export-item">
				<h3><?php esc_html_e( 'Full archive', 'ap-family-research' ); ?></h3>
				<p><?php esc_html_e( 'One download of the lot: every table as CSV, every artefact\'s original file with a readable description beside it, a dossier for each research question, and a plain-English note for whoever inherits your research. Delivered as a .tar file (open it on any computer).', 'ap-family-research' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( $archive_url ); ?>"><?php esc_html_e( 'Download the full archive (.tar)', 'ap-family-research' ); ?></a></p>
			</div>

			<div class="apfare-card apfare-export-item">
				<h3><?php esc_html_e( 'Single files', 'ap-family-research' ); ?></h3>
				<p>
					<a class="button" href="<?php echo esc_url( $log_url ); ?>"><?php esc_html_e( 'Research log (CSV)', 'ap-family-research' ); ?></a>
					<span class="description">
					<?php
					printf(
						/* translators: %d: number of log entries. */
						esc_html( _n( '%d entry', '%d entries', (int) $log_count, 'ap-family-research' ) ),
						(int) $log_count
					);
					?>
					</span>
				</p>
				<p>
					<a class="button" href="<?php echo esc_url( $art_url ); ?>"><?php esc_html_e( 'Artefacts metadata (CSV)', 'ap-family-research' ); ?></a>
					<span class="description">
					<?php
					printf(
						/* translators: %d: number of artefacts. */
						esc_html( _n( '%d artefact', '%d artefacts', (int) $artefacts, 'ap-family-research' ) ),
						(int) $artefacts
					);
					?>
					</span>
				</p>
				<p class="description">
				<?php
				printf(
					/* translators: %d: number of questions. */
					esc_html__( 'A dossier for each of your %d question(s) is in the full archive, and each question has its own "Download dossier" button.', 'ap-family-research' ),
					(int) $questions
				);
				?>
				</p>
			</div>
		</div>

		<div class="apfare-card">
			<h3><?php esc_html_e( 'If you delete the plugin', 'ap-family-research' ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apfare_save_uninstall_setting' ); ?>
				<input type="hidden" name="action" value="apfare_save_uninstall_setting" />
				<p>
					<label>
						<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( (bool) get_option( 'apfare_delete_data_on_uninstall' ) ); ?> />
						<?php esc_html_e( 'Also delete my research records when the plugin is deleted', 'ap-family-research' ); ?>
					</label>
				</p>
				<p class="description"><?php esc_html_e( 'Off by default. Deleting the plugin always removes its settings but keeps your artefacts, questions, research log and tasks, so a reinstall picks up where you left off. Tick this only if you want those records gone too, and download the full archive first. Uploaded files stay in your Media Library, and the family tree data the AncestorPress plugins share is never deleted here.', 'ap-family-research' ); ?></p>
				<p><button type="submit" class="button"><?php esc_html_e( 'Save', 'ap-family-research' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	// ── Handlers (admin-post) ─────────────────────────────────────────────────

	/**
	 * Download the research log as CSV.
	 *
	 * @return void
	 */
	public static function handle_export_log() {
		self::guard( 'apfare_export_log' );
		self::send_table_csv( APFARE_DB::research_log(), 'research-log' );
	}

	/**
	 * Download the artefact metadata as CSV.
	 *
	 * @return void
	 */
	public static function handle_export_artefacts() {
		self::guard( 'apfare_export_artefacts' );
		self::send_table_csv( APFARE_DB::artefacts(), 'artefacts' );
	}

	/**
	 * Download one question's dossier as a text file.
	 *
	 * @return void
	 */
	public static function handle_export_dossier() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$id = isset( $_GET['question'] ) ? absint( $_GET['question'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified on the next line against this id.
		check_admin_referer( 'apfare_export_dossier_' . $id );
		$question = $id ? APFARE_Questions_Table::get( $id ) : null;
		if ( ! $question ) {
			wp_die( esc_html__( 'That question no longer exists.', 'ap-family-research' ) );
		}
		$text = APFARE_Export::question_dossier_text( $question );
		if ( is_wp_error( $text ) ) {
			self::fail( $text );
		}
		self::download_headers( 'text/plain; charset=utf-8', 'dossier-' . $question->questionID . '-' . gmdate( 'Ymd' ) . '.txt', strlen( $text ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text file body, not HTML.
		echo $text;
		exit;
	}

	/**
	 * Download the full archive as a TAR.
	 *
	 * @return void
	 */
	public static function handle_export_archive() {
		self::guard( 'apfare_export_archive' );
		$archive = APFARE_Export::prepare_archive();
		if ( is_wp_error( $archive ) ) {
			self::fail( $archive );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		$out = fopen( 'php://output', 'wb' );
		if ( ! $out ) {
			APFARE_Export::remove_work_dir( $archive['dir'] );
			self::fail( new WP_Error( 'apfare_export_output', __( 'The download could not be started.', 'ap-family-research' ) ) );
		}
		self::download_headers( 'application/x-tar', 'ap-family-research-archive-' . gmdate( 'Ymd' ) . '.tar', $archive['size'] );
		$sent = APFARE_Export::stream_archive( $archive, $out );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		APFARE_Export::remove_work_dir( $archive['dir'] );
		// A failure while sending cannot be reported in a response that has
		// already begun; the body stops short of the Content-Length sent above,
		// so the browser marks the download as failed rather than complete.
		exit( is_wp_error( $sent ) ? 1 : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- integer exit status, prints nothing.
	}

	/**
	 * Save the delete-on-uninstall choice.
	 *
	 * @return void
	 */
	public static function handle_save_uninstall_setting() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		check_admin_referer( 'apfare_save_uninstall_setting' );
		update_option( 'apfare_delete_data_on_uninstall', empty( $_POST['delete_data_on_uninstall'] ) ? 0 : 1, false );
		wp_safe_redirect( add_query_arg( 'apfare_msg', 'saved', admin_url( 'admin.php?page=apfare&tab=export' ) ) );
		exit;
	}

	// ── Shared plumbing ───────────────────────────────────────────────────────

	/**
	 * Prepare one table's CSV in full, then send it.
	 *
	 * @param  string $table    Fully-qualified table name.
	 * @param  string $basename Download file base name.
	 * @return void
	 */
	private static function send_table_csv( $table, $basename ) {
		$file = APFARE_Export::prepare_table_csv( $table );
		if ( is_wp_error( $file ) ) {
			self::fail( $file );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		$out = fopen( 'php://output', 'wb' );
		if ( ! $out ) {
			APFARE_Export::remove_work_dir( $file['dir'] );
			self::fail( new WP_Error( 'apfare_export_output', __( 'The download could not be started.', 'ap-family-research' ) ) );
		}
		self::download_headers( 'text/csv; charset=utf-8', $basename . '-' . gmdate( 'Ymd' ) . '.csv', $file['size'] );
		$sent = APFARE_Export::stream_file( $file['path'], $file['size'], $out );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		APFARE_Export::remove_work_dir( $file['dir'] );
		// As for the archive: a short body against the Content-Length is how a
		// failure while sending shows.
		exit( is_wp_error( $sent ) ? 1 : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- integer exit status, prints nothing.
	}

	/**
	 * Stop with an error page; nothing has been sent yet.
	 *
	 * @param  WP_Error $error What went wrong.
	 * @return void
	 */
	private static function fail( $error ) {
		wp_die(
			esc_html( $error->get_error_message() ),
			esc_html__( 'Export failed', 'ap-family-research' ),
			array(
				'response'  => 500,
				'back_link' => true,
			)
		);
	}

	/**
	 * Capability + nonce guard for a GET download link.
	 *
	 * @param  string $action Nonce action.
	 * @return void
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Emit download headers, with the exact length of what follows.
	 *
	 * @param  string $type     Content type.
	 * @param  string $filename Download file name.
	 * @param  int    $size     Body size in bytes.
	 * @return void
	 */
	private static function download_headers( $type, $filename, $size ) {
		// Anything already buffered would corrupt the file and its length.
		while ( ob_get_level() > 0 ) {
			$status = ob_get_status();
			if ( empty( $status['flags'] ) || ! ( $status['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) || ! ob_end_clean() ) {
				break;
			}
		}
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		// PHP's own output compression changes the length on the wire.
		if ( ! ini_get( 'zlib.output_compression' ) ) {
			header( 'Content-Length: ' . (int) $size );
		}
	}
}
