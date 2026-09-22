<?php
/**
 * AP Family Research - Spreadsheet import (capture channel).
 *
 * Two steps: stage a CSV, then point each column at an artefact field and
 * run. Every mapping is optional - a spreadsheet imported with every column
 * skipped still produces artefacts (one per row), because capture never
 * gates on metadata. Values are stored as they appear in the file, with only
 * stray spaces at the ends of a cell trimmed (as-recorded discipline); nothing
 * is merged, derived or overwritten, and
 * an unrecognised type value is preserved in comments rather than dropped.
 *
 * CSV only in v1 (the APON precedent): XLSX users save as CSV first - the
 * upload card says so. Chunked/AJAX import is a later hardening if Paul's
 * acceptance spreadsheets outgrow the single-pass guard.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Spreadsheet import screen and handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Import {

	/**
	 * Hard row cap for the single-pass import.
	 *
	 * @var int
	 */
	const MAX_ROWS = 20000;

	/**
	 * Column targets. Key => untranslated label.
	 *
	 * @return array<string, string>
	 */
	public static function targets() {
		return array(
			''              => '- skip this column -',
			'title'         => 'Title',
			'artefact_type' => 'Type',
			'tags'          => 'Tags',
			'transcription' => 'Transcription (source content, verbatim)',
			'comments'      => 'Comments (your own notes)',
		);
	}

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Import tab (upload step, or mapping step when a staged job
	 * is referenced).
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only job selector; every mutation re-verifies.
		$job_id = isset( $_GET['job'] ) ? sanitize_key( wp_unslash( $_GET['job'] ) ) : '';
		$job    = $job_id ? self::get_job( $job_id ) : null;
		if ( $job ) {
			self::render_mapping( $job_id, $job );
			return;
		}
		self::render_upload();
	}

	/**
	 * Step 1: the upload card.
	 *
	 * @return void
	 */
	private static function render_upload() {
		?>
		<div class="apfare-card">
			<h2><?php esc_html_e( 'Import a spreadsheet', 'ap-family-research' ); ?></h2>
			<p><?php esc_html_e( 'Years of BMD indexes, certificate registers and research notes live in spreadsheets. Upload one as CSV, point each column at a field on the next screen (or skip the mapping entirely), and every row becomes an artefact. Values are stored as they appear in your file, with only stray spaces at the start or end of a cell trimmed - nothing is cleaned up, merged or overwritten.', 'ap-family-research' ); ?></p>
			<p class="description"><?php esc_html_e( 'CSV files only for now. Working in Excel? Use File > Save As > CSV first.', 'ap-family-research' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<?php wp_nonce_field( 'apfare_import_upload' ); ?>
				<input type="hidden" name="action" value="apfare_import_upload" />
				<p><input type="file" name="apfare_import_file" accept=".csv,.txt" required /></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Upload and choose columns', 'ap-family-research' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Step 2: the mapping screen.
	 *
	 * @param  string $job_id Job key.
	 * @param  array  $job    Job record.
	 * @return void
	 */
	private static function render_mapping( $job_id, $job ) {
		$targets = self::targets();
		?>
		<div class="apfare-card">
			<h2>
			<?php
			printf(
				/* translators: 1: file name, 2: row count. */
				esc_html__( 'Choose columns - %1$s (%2$d rows)', 'ap-family-research' ),
				esc_html( $job['filename'] ),
				(int) $job['rows']
			);
			?>
			</h2>
			<p><?php esc_html_e( 'Point each column at a field, or leave it skipped. Skipped columns are not lost silently - tick the option below to keep them in the comments. Nothing here is required.', 'ap-family-research' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apfare_import_run_' . $job_id ); ?>
				<input type="hidden" name="action" value="apfare_import_run" />
				<input type="hidden" name="job" value="<?php echo esc_attr( $job_id ); ?>" />
				<table class="widefat striped apfare-mapping-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Column in your file', 'ap-family-research' ); ?></th>
							<th><?php esc_html_e( 'Sample values', 'ap-family-research' ); ?></th>
							<th><?php esc_html_e( 'Import as', 'ap-family-research' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $job['headers'] as $i => $header ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $header ); ?></strong></td>
								<td class="apfare-mapping-samples">
									<?php
									$samples = array();
									foreach ( $job['preview'] as $row ) {
										if ( isset( $row[ $i ] ) && '' !== trim( (string) $row[ $i ] ) ) {
											$samples[] = $row[ $i ];
										}
									}
									echo esc_html( implode( ' | ', array_slice( $samples, 0, 3 ) ) );
									?>
								</td>
								<td>
									<select name="map[<?php echo (int) $i; ?>]">
										<?php $auto = self::auto_map( $header ); ?>
										<?php foreach ( $targets as $key => $label ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $auto, $key ); ?>>
												<?php echo esc_html( $label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<label>
						<input type="checkbox" name="keep_unmapped" value="1" />
						<?php esc_html_e( 'Keep skipped columns too - append them to each artefact\'s comments as "Heading: value" lines', 'ap-family-research' ); ?>
					</label>
				</p>
				<p>
					<label>
						<input type="checkbox" name="to_inbox" value="1" />
						<?php esc_html_e( 'Send the rows to the Inbox for triage (untick to file them straight into the artefact store)', 'ap-family-research' ); ?>
					</label>
				</p>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Import rows', 'ap-family-research' ); ?></button>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=apfare_import_cancel&job=' . $job_id ), 'apfare_import_cancel_' . $job_id ) ); ?>">
						<?php esc_html_e( 'Cancel', 'ap-family-research' ); ?>
					</a>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Suggest a target for a column header (a nudge, never a requirement).
	 *
	 * @param  string $header Column header.
	 * @return string Target key or ''.
	 */
	private static function auto_map( $header ) {
		$h   = strtolower( trim( (string) $header ) );
		$h   = preg_replace( '/[^a-z0-9]+/', '', $h );
		$map = array(
			'title'         => 'title',
			'name'          => 'title',
			'description'   => 'title',
			'type'          => 'artefact_type',
			'recordtype'    => 'artefact_type',
			'tags'          => 'tags',
			'keywords'      => 'tags',
			'transcription' => 'transcription',
			'transcript'    => 'transcription',
			'text'          => 'transcription',
			'notes'         => 'comments',
			'note'          => 'comments',
			'comments'      => 'comments',
			'comment'       => 'comments',
			'remarks'       => 'comments',
		);
		return isset( $map[ $h ] ) ? $map[ $h ] : '';
	}

	// ── Handlers (admin-post) ─────────────────────────────────────────────────

	/**
	 * Stage an uploaded CSV and build the mapping job.
	 *
	 * @return void
	 */
	public static function handle_upload() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		check_admin_referer( 'apfare_import_upload' );

		// Each upload field is sanitised as it is read: the name as a file name,
		// the error code as an integer, and the temporary path as text, used only
		// if PHP confirms it is this request's upload (is_uploaded_file()).
		$field = 'apfare_import_file';
		$file  = array(
			'name'     => isset( $_FILES[ $field ]['name'] ) && is_string( $_FILES[ $field ]['name'] ) ? sanitize_file_name( $_FILES[ $field ]['name'] ) : '',
			'error'    => isset( $_FILES[ $field ]['error'] ) ? absint( $_FILES[ $field ]['error'] ) : UPLOAD_ERR_NO_FILE,
			'tmp_name' => isset( $_FILES[ $field ]['tmp_name'] ) && is_string( $_FILES[ $field ]['tmp_name'] ) ? sanitize_text_field( $_FILES[ $field ]['tmp_name'] ) : '',
		);
		if ( UPLOAD_ERR_OK !== $file['error'] || '' === $file['tmp_name'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			APFARE_Admin_Inbox::redirect( 'import', 'import_upload_failed' );
		}
		$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			APFARE_Admin_Inbox::redirect( 'import', 'import_not_csv' );
		}

		$dir = self::import_dir();
		if ( ! $dir ) {
			APFARE_Admin_Inbox::redirect( 'import', 'import_upload_failed' );
		}
		$job_id = strtolower( wp_generate_password( 12, false, false ) );
		$dest   = $dir . '/' . $job_id . '.csv';
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		if ( ! $wp_filesystem || ! $wp_filesystem->move( $file['tmp_name'], $dest, true ) ) {
			APFARE_Admin_Inbox::redirect( 'import', 'import_upload_failed' );
		}

		$delimiter = self::sniff_delimiter( $dest );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a staged CSV.
		$fh = fopen( $dest, 'r' );
		if ( ! $fh ) {
			APFARE_Admin_Inbox::redirect( 'import', 'import_upload_failed' );
		}
		$headers = fgetcsv( $fh, 0, $delimiter, '"', '\\' );
		if ( ! is_array( $headers ) || 0 === count( $headers ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $fh );
			APFARE_Admin_Inbox::redirect( 'import', 'import_empty' );
		}
		// Strip a UTF-8 BOM from the first header.
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] );
		$headers    = array_map( array( __CLASS__, 'to_utf8' ), $headers );

		$preview = array();
		$rows    = 0;
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard fgetcsv idiom.
		while ( ( $row = fgetcsv( $fh, 0, $delimiter, '"', '\\' ) ) !== false ) {
			++$rows;
			if ( count( $preview ) < 3 ) {
				$preview[] = array_map( array( __CLASS__, 'to_utf8' ), $row );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fh );

		if ( 0 === $rows ) {
			wp_delete_file( $dest );
			APFARE_Admin_Inbox::redirect( 'import', 'import_empty' );
		}
		if ( $rows > self::MAX_ROWS ) {
			wp_delete_file( $dest );
			APFARE_Admin_Inbox::redirect( 'import', 'import_too_big' );
		}

		self::save_job(
			$job_id,
			array(
				'file'      => $dest,
				'filename'  => sanitize_file_name( (string) $file['name'] ),
				'delimiter' => $delimiter,
				'headers'   => $headers,
				'preview'   => $preview,
				'rows'      => $rows,
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=apfare&tab=import&job=' . $job_id ) );
		exit;
	}

	/**
	 * Run the import with the posted column mapping.
	 *
	 * @return void
	 */
	public static function handle_run() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$job_id = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_import_run_' . $job_id );
		$job = self::get_job( $job_id );
		if ( ! $job || ! file_exists( $job['file'] ) ) {
			APFARE_Admin_Inbox::redirect( 'import', 'import_gone' );
		}

		$mapping = array();
		$posted  = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['map'] ) ) : array();
		foreach ( $posted as $col => $target ) {
			if ( '' !== $target && isset( self::targets()[ $target ] ) ) {
				$mapping[ absint( $col ) ] = $target;
			}
		}
		$keep_unmapped = ! empty( $_POST['keep_unmapped'] );
		$triage        = ! empty( $_POST['to_inbox'] ) ? 'inbox' : 'filed';

		$result = self::import_rows( $job, $mapping, $keep_unmapped, $triage );
		if ( false === $result ) {
			APFARE_Admin_Inbox::redirect( 'import', 'import_gone' );
		}

		wp_delete_file( $job['file'] );
		self::delete_job( $job_id );

		APFARE_Admin_Inbox::redirect( 'inbox' === $triage ? 'inbox' : 'import', 'imported', $result['imported'] );
	}

	/**
	 * Import every data row of a staged job as artefacts. Pure worker (no
	 * HTTP, no redirects) so the flow is exercisable headlessly.
	 *
	 * @param  array  $job           Job record (file, delimiter, headers, filename).
	 * @param  array  $mapping       Column index => target key.
	 * @param  bool   $keep_unmapped Append skipped columns to comments.
	 * @param  string $triage        inbox|filed destination.
	 * @return array|false { imported: int, skipped: int } or false when the
	 *                     staged file cannot be opened.
	 */
	public static function import_rows( $job, $mapping, $keep_unmapped, $triage ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a staged CSV.
		$fh = fopen( $job['file'], 'r' );
		if ( ! $fh ) {
			return false;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- a spreadsheet of up to 20,000 rows imports in one request; best-effort, silently skipped where the host forbids it.
		}

		$gedcom = APFARE_Dataset::ensure();
		$next   = APFARE_Artefacts_Table::max_artefact_number( $gedcom ) + 1;
		$types  = APFARE_Artefacts_Table::types();

		fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' ); // Skip the header row.
		$imported = 0;
		$skipped  = 0;
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard fgetcsv idiom.
		while ( ( $row = fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' ) ) !== false ) {
			$row = array_map( array( __CLASS__, 'to_utf8' ), $row );
			if ( '' === trim( implode( '', $row ) ) ) {
				++$skipped;
				continue;
			}

			$args               = array(
				'gedcom'         => $gedcom,
				'artefactID'     => 'A' . $next,
				'capture_source' => 'spreadsheet',
				'triage_status'  => $triage,
			);
			$comment_lines      = array();
			$transcription_bits = array();
			$tag_bits           = array();

			foreach ( $job['headers'] as $i => $header ) {
				$value = isset( $row[ $i ] ) ? trim( (string) $row[ $i ] ) : '';
				if ( '' === $value ) {
					continue;
				}
				$target = isset( $mapping[ $i ] ) ? $mapping[ $i ] : '';
				switch ( $target ) {
					case 'title':
						// First non-empty title column wins; later ones are preserved in comments.
						if ( empty( $args['title'] ) ) {
							$args['title'] = sanitize_text_field( $value );
						} else {
							$comment_lines[] = $header . ': ' . $value;
						}
						break;
					case 'artefact_type':
						$slug = sanitize_key( str_replace( array( ' ', '-' ), '_', strtolower( $value ) ) );
						if ( isset( $types[ $slug ] ) ) {
							$args['artefact_type'] = $slug;
						} else {
							// Unrecognised type: preserved as-recorded, never dropped.
							$args['artefact_type'] = 'other';
							$comment_lines[]       = $header . ': ' . $value;
						}
						break;
					case 'tags':
						$tag_bits[] = $value;
						break;
					case 'transcription':
						$transcription_bits[] = $value;
						break;
					case 'comments':
						$comment_lines[] = $header . ': ' . $value;
						break;
					default:
						if ( $keep_unmapped ) {
							$comment_lines[] = $header . ': ' . $value;
						}
				}
			}

			// Cell text is sanitised as the edit form sanitises the same fields;
			// the transcription keeps the source's words verbatim.
			if ( ! empty( $tag_bits ) ) {
				$args['tags'] = sanitize_text_field( implode( ', ', $tag_bits ) );
			}
			if ( ! empty( $transcription_bits ) ) {
				$args['transcription'] = APFARE_Artefacts_Table::sanitize_transcription( implode( "\n\n", $transcription_bits ) );
			}
			if ( ! empty( $comment_lines ) ) {
				$args['comments'] = sanitize_textarea_field( implode( "\n", $comment_lines ) );
			}

			if ( APFARE_Artefacts_Table::insert( $args ) ) {
				++$imported;
				++$next;
			} else {
				++$skipped;
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fh );

		if ( $imported ) {
			APFARE_Capture::log_capture( $gedcom, $imported, $imported + $skipped, 'spreadsheet (' . $job['filename'] . ')' );
		}
		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
		);
	}

	/**
	 * Cancel a staged import.
	 *
	 * @return void
	 */
	public static function handle_cancel() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$job_id = isset( $_GET['job'] ) ? sanitize_key( wp_unslash( $_GET['job'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified on the next line against this id.
		check_admin_referer( 'apfare_import_cancel_' . $job_id );
		$job = self::get_job( $job_id );
		if ( $job && ! empty( $job['file'] ) && file_exists( $job['file'] ) ) {
			wp_delete_file( $job['file'] );
		}
		self::delete_job( $job_id );
		APFARE_Admin_Inbox::redirect( 'import', 'import_cancelled' );
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Guarded staging directory for uploaded CSVs (they can hold personal
	 * data, so direct web access is denied).
	 *
	 * @return string|false
	 */
	private static function import_dir() {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}
		$dir = $uploads['basedir'] . '/' . APFARE_Capture::UPLOAD_SUBDIR . '-imports';
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
		}
		return $dir;
	}

	/**
	 * Sniff the delimiter from the first line (comma / semicolon / tab).
	 *
	 * @param  string $file Path.
	 * @return string
	 */
	private static function sniff_delimiter( $file ) {
		$line = '';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- sniffing a staged CSV.
		$fh = fopen( $file, 'r' );
		if ( $fh ) {
			$line = (string) fgets( $fh, 8192 );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $fh );
		}
		$counts = array(
			','  => substr_count( $line, ',' ),
			';'  => substr_count( $line, ';' ),
			"\t" => substr_count( $line, "\t" ),
		);
		arsort( $counts );
		$best = key( $counts );
		return ( $counts[ $best ] > 0 ) ? $best : ',';
	}

	/**
	 * Best-effort UTF-8: leave valid UTF-8 alone, treat anything else as
	 * Windows-1252 (the overwhelmingly common non-UTF-8 spreadsheet export).
	 *
	 * @param  string|null $value Raw value.
	 * @return string
	 */
	public static function to_utf8( $value ) {
		$value = (string) $value;
		if ( '' === $value || 1 === preg_match( '//u', $value ) ) {
			return $value;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return mb_convert_encoding( $value, 'UTF-8', 'Windows-1252' );
		}
		return wp_check_invalid_utf8( $value, true );
	}

	/**
	 * Job storage (options, non-autoloaded).
	 *
	 * @param  string $job_id Job key.
	 * @return array|null
	 */
	private static function get_job( $job_id ) {
		$job = get_option( 'apfare_import_job_' . $job_id );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Persist a job record.
	 *
	 * @param  string $job_id Job key.
	 * @param  array  $job    Job record.
	 * @return void
	 */
	private static function save_job( $job_id, $job ) {
		update_option( 'apfare_import_job_' . $job_id, $job, false );
	}

	/**
	 * Remove a job record.
	 *
	 * @param  string $job_id Job key.
	 * @return void
	 */
	private static function delete_job( $job_id ) {
		delete_option( 'apfare_import_job_' . $job_id );
	}
}
