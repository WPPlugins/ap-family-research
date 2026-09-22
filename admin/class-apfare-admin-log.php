<?php
/**
 * AP Family Research - Research log station (Work Package 4).
 *
 * What was searched, where, what was sought, and what came of it. The
 * date-of-search leads every row - online datasets change, so WHEN you
 * looked is methodologically essential. NEGATIVE RESULTS ARE FIRST-CLASS:
 * a nil result renders with its own prominent badge beside found/partial,
 * is never styled as an error and is never hidden by a default filter -
 * knowing a source yielded nothing is what saves re-doing it in five years.
 *
 * Auto-generated entries (origin 'auto', written by capture, import and
 * first transcription) appear here for ENRICHMENT - the user adds the
 * missing detail to a row that already exists; they are never asked to
 * create one before getting value.
 *
 * "You already searched this": saving a manual entry that overlaps an
 * earlier one (same repository, same thing sought) surfaces the earlier
 * attempts instead of letting the duplication pass silently.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Research log screen and handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Log {

	/**
	 * Entries per page.
	 *
	 * @var int
	 */
	const PER_PAGE = 50;

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Research log tab (edit view when an entry is selected).
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selector; every mutation re-verifies.
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		if ( $entry_id ) {
			$entry = APFARE_Research_Log_Table::get( $entry_id );
			if ( $entry ) {
				self::render_entry_form( $entry );
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That log entry no longer exists.', 'ap-family-research' ) . '</p></div>';
		}
		self::render_list();
	}

	/**
	 * The log list: add-entry card, filters, entries table.
	 *
	 * @return void
	 */
	private static function render_list() {
		$gedcom = APFARE_Dataset::GEDCOM;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$filters = array(
			'result'     => isset( $_GET['fresult'] ) ? sanitize_key( wp_unslash( $_GET['fresult'] ) ) : '',
			'origin'     => isset( $_GET['forigin'] ) ? sanitize_key( wp_unslash( $_GET['forigin'] ) ) : '',
			'repository' => isset( $_GET['frepo'] ) ? sanitize_text_field( wp_unslash( $_GET['frepo'] ) ) : '',
			'search'     => isset( $_GET['fsearch'] ) ? sanitize_text_field( wp_unslash( $_GET['fsearch'] ) ) : '',
		);
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$filters = array_filter( $filters );

		$total   = APFARE_Research_Log_Table::count_by_tree( $gedcom, $filters );
		$entries = APFARE_Research_Log_Table::get_by_tree(
			$gedcom,
			$filters + array(
				'per_page' => self::PER_PAGE,
				'page'     => $page,
			)
		);
		?>
		<div class="apfare-card apfare-new-question">
			<h2><?php esc_html_e( 'Record a search', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Where you looked, what you were after, and what came of it. A search that found NOTHING is every bit as worth recording - future-you will thank you. Captures, imports and transcriptions log themselves; you only ever top an entry up.', 'ap-family-research' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="apfare-log-form">
				<?php wp_nonce_field( 'apfare_add_log' ); ?>
				<input type="hidden" name="action" value="apfare_add_log" />
				<label class="apfare-log-date-label">
					<strong><?php esc_html_e( 'Date of search', 'ap-family-research' ); ?></strong>
					<input type="date" name="log_date" value="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>" required />
				</label>
				<input type="text" name="repository" placeholder="<?php esc_attr_e( 'Repository/site searched (e.g. FreeBMD, Manchester Archives)', 'ap-family-research' ); ?>" />
				<input type="text" name="sought" placeholder="<?php esc_attr_e( 'What you were after (e.g. John Gray baptism c1812)', 'ap-family-research' ); ?>" />
				<input type="text" name="search_performed" placeholder="<?php esc_attr_e( 'Search detail: names, variants, filters (optional)', 'ap-family-research' ); ?>" />
				<span class="apfare-result-picker">
					<?php foreach ( APFARE_Research_Log_Table::results() as $slug => $label ) : ?>
						<label class="apfare-result-option apfare-result-<?php echo esc_attr( $slug ); ?>">
							<input type="radio" name="result" value="<?php echo esc_attr( $slug ); ?>" <?php checked( 'found', $slug ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</span>
				<?php self::question_select( '' ); ?>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Record it', 'ap-family-research' ); ?></button>
			</form>
		</div>

		<form method="get" class="apfare-card apfare-store-filters">
			<input type="hidden" name="page" value="apfare" />
			<input type="hidden" name="tab" value="log" />
			<label>
				<?php esc_html_e( 'Search', 'ap-family-research' ); ?>
				<input type="search" name="fsearch" value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>" />
			</label>
			<label>
				<?php esc_html_e( 'Repository', 'ap-family-research' ); ?>
				<input type="text" name="frepo" value="<?php echo esc_attr( isset( $filters['repository'] ) ? $filters['repository'] : '' ); ?>"
					placeholder="<?php esc_attr_e( 'Check what you already tried here', 'ap-family-research' ); ?>" />
			</label>
			<label>
				<?php esc_html_e( 'Result', 'ap-family-research' ); ?>
				<select name="fresult">
					<option value=""><?php esc_html_e( 'Any result', 'ap-family-research' ); ?></option>
					<?php foreach ( APFARE_Research_Log_Table::results() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( isset( $filters['result'] ) ? $filters['result'] : '', $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<?php esc_html_e( 'Origin', 'ap-family-research' ); ?>
				<select name="forigin">
					<option value=""><?php esc_html_e( 'All entries', 'ap-family-research' ); ?></option>
					<option value="manual" <?php selected( isset( $filters['origin'] ) ? $filters['origin'] : '', 'manual' ); ?>><?php esc_html_e( 'Recorded by me', 'ap-family-research' ); ?></option>
					<option value="auto" <?php selected( isset( $filters['origin'] ) ? $filters['origin'] : '', 'auto' ); ?>><?php esc_html_e( 'Auto (workbench actions)', 'ap-family-research' ); ?></option>
				</select>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'ap-family-research' ); ?></button>
		</form>

		<h2 class="apfare-inbox-heading">
			<?php
			printf(
				/* translators: %d: number of log entries matching. */
				esc_html__( 'Research log (%d)', 'ap-family-research' ),
				(int) $total
			);
			?>
		</h2>

		<?php if ( empty( $entries ) ) : ?>
			<div class="apfare-card"><p><?php esc_html_e( 'Nothing logged yet - and you never HAVE to log anything: captures and imports write their own entries.', 'ap-family-research' ); ?></p></div>
			<?php
			return;
		endif;
		?>
		<table class="widefat striped apfare-log-table">
			<thead>
				<tr>
					<th class="apfare-log-col-date"><?php esc_html_e( 'Date of search', 'ap-family-research' ); ?></th>
					<th><?php esc_html_e( 'Repository', 'ap-family-research' ); ?></th>
					<th><?php esc_html_e( 'Sought / detail', 'ap-family-research' ); ?></th>
					<th><?php esc_html_e( 'Result', 'ap-family-research' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $entries as $entry ) : ?>
					<?php self::render_row( $entry ); ?>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<div class="apfare-pagination">';
			for ( $p = 1; $p <= $pages; $p++ ) {
				$url = add_query_arg( 'paged', $p );
				if ( $p === $page ) {
					echo '<span class="apfare-page-current">' . (int) $p . '</span>';
				} else {
					echo '<a href="' . esc_url( $url ) . '">' . (int) $p . '</a>';
				}
			}
			echo '</div>';
		}
	}

	/**
	 * One log row. Date leads; a negative result gets its own PROMINENT
	 * badge - equal visual weight to found, never error styling.
	 *
	 * @param  object $entry Log row.
	 * @return void
	 */
	private static function render_row( $entry ) {
		$results = APFARE_Research_Log_Table::results();
		$edit    = admin_url( 'admin.php?page=apfare&tab=log&entry=' . (int) $entry->id );
		?>
		<tr class="<?php echo 'auto' === $entry->origin ? 'apfare-log-auto' : ''; ?>">
			<td class="apfare-log-col-date"><strong><?php echo esc_html( $entry->log_date ? mysql2date( get_option( 'date_format' ), $entry->log_date ) : '' ); ?></strong></td>
			<td><?php echo esc_html( (string) $entry->repository ); ?></td>
			<td>
				<?php echo esc_html( (string) $entry->sought ); ?>
				<?php if ( ! empty( $entry->search_performed ) ) : ?>
					<span class="apfare-item-meta"><?php echo esc_html( $entry->search_performed ); ?></span>
				<?php endif; ?>
			</td>
			<td>
				<?php if ( '' !== (string) $entry->result ) : ?>
					<span class="apfare-badge apfare-badge-result-<?php echo esc_attr( $entry->result ); ?>">
						<?php echo esc_html( isset( $results[ $entry->result ] ) ? $results[ $entry->result ] : $entry->result ); ?>
					</span>
				<?php endif; ?>
				<?php if ( 'auto' === $entry->origin ) : ?>
					<span class="apfare-badge apfare-badge-auto"><?php esc_html_e( 'auto', 'ap-family-research' ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $entry->follow_up ) ) : ?>
					<span class="apfare-badge apfare-badge-location"><?php esc_html_e( 'follow up', 'ap-family-research' ); ?></span>
				<?php endif; ?>
			</td>
			<td><a class="button button-small" href="<?php echo esc_url( $edit ); ?>"><?php echo 'auto' === $entry->origin ? esc_html__( 'Enrich', 'ap-family-research' ) : esc_html__( 'Edit', 'ap-family-research' ); ?></a></td>
		</tr>
		<?php
	}

	/**
	 * The edit/enrich form for one entry, with any "already searched"
	 * overlaps shown beside it.
	 *
	 * @param  object $entry Log row.
	 * @return void
	 */
	private static function render_entry_form( $entry ) {
		$overlaps = APFARE_Research_Log_Table::find_overlaps( $entry->gedcom, (string) $entry->repository, (string) $entry->sought, (int) $entry->id );
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=apfare&tab=log' ) ); ?>">&larr; <?php esc_html_e( 'Back to the research log', 'ap-family-research' ); ?></a></p>

		<?php if ( ! empty( $overlaps ) ) : ?>
			<div class="apfare-card apfare-brick-wall apfare-wall-banner">
				<strong><?php esc_html_e( 'You already searched this.', 'ap-family-research' ); ?></strong>
				<ul class="apfare-overlap-list">
					<?php foreach ( $overlaps as $prior ) : ?>
						<li>
							<?php echo esc_html( mysql2date( get_option( 'date_format' ), $prior->log_date ) . ' - ' . $prior->repository . ' - ' . $prior->sought ); ?>
							<?php if ( '' !== (string) $prior->result ) : ?>
								<span class="apfare-badge apfare-badge-result-<?php echo esc_attr( $prior->result ); ?>"><?php echo esc_html( $prior->result ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<form class="apfare-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'apfare_save_log_' . $entry->id ); ?>
			<input type="hidden" name="action" value="apfare_save_log" />
			<input type="hidden" name="entry" value="<?php echo (int) $entry->id; ?>" />

			<h2><?php echo 'auto' === $entry->origin ? esc_html__( 'Enrich this auto-logged entry', 'ap-family-research' ) : esc_html__( 'Edit log entry', 'ap-family-research' ); ?></h2>
			<?php if ( 'auto' === $entry->origin ) : ?>
				<p class="description"><?php esc_html_e( 'The workbench wrote this one for you. Add whatever detail is worth keeping - or leave it exactly as it is.', 'ap-family-research' ); ?></p>
			<?php endif; ?>

			<p>
				<label for="apfare-log-date"><strong><?php esc_html_e( 'Date of search', 'ap-family-research' ); ?></strong></label><br />
				<input type="date" id="apfare-log-date" name="log_date" required value="<?php echo esc_attr( (string) $entry->log_date ); ?>" />
			</p>
			<p>
				<label for="apfare-log-repo"><?php esc_html_e( 'Repository/site searched', 'ap-family-research' ); ?></label><br />
				<input class="regular-text" type="text" id="apfare-log-repo" name="repository" value="<?php echo esc_attr( (string) $entry->repository ); ?>" />
			</p>
			<p>
				<label for="apfare-log-sought"><?php esc_html_e( 'What was sought', 'ap-family-research' ); ?></label><br />
				<input class="regular-text" type="text" id="apfare-log-sought" name="sought" value="<?php echo esc_attr( (string) $entry->sought ); ?>" />
			</p>
			<p>
				<label for="apfare-log-detail"><?php esc_html_e( 'Search detail (names, variants, filters)', 'ap-family-research' ); ?></label><br />
				<textarea class="large-text" id="apfare-log-detail" name="search_performed" rows="3"><?php echo esc_textarea( (string) $entry->search_performed ); ?></textarea>
			</p>
			<p>
				<strong><?php esc_html_e( 'Result', 'ap-family-research' ); ?></strong><br />
				<span class="apfare-result-picker">
					<label class="apfare-result-option">
						<input type="radio" name="result" value="" <?php checked( '', (string) $entry->result ); ?> />
						<?php esc_html_e( 'Not a search (action note)', 'ap-family-research' ); ?>
					</label>
					<?php foreach ( APFARE_Research_Log_Table::results() as $slug => $label ) : ?>
						<label class="apfare-result-option apfare-result-<?php echo esc_attr( $slug ); ?>">
							<input type="radio" name="result" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $entry->result, $slug ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</span>
			</p>
			<p>
				<label for="apfare-log-note"><?php esc_html_e( 'Result note', 'ap-family-research' ); ?></label><br />
				<textarea class="large-text" id="apfare-log-note" name="result_note" rows="2"><?php echo esc_textarea( (string) $entry->result_note ); ?></textarea>
			</p>
			<p>
				<?php self::question_select( (string) $entry->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>
				<label class="apfare-refile">
					<input type="checkbox" name="follow_up" value="1" <?php checked( ! empty( $entry->follow_up ) ); ?> />
					<?php esc_html_e( 'Needs a follow-up', 'ap-family-research' ); ?>
				</label>
			</p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'ap-family-research' ); ?></button></p>
		</form>

		<div class="apfare-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				onsubmit="return confirm('<?php echo esc_js( __( 'Delete this log entry? The record of what you tried is usually worth keeping.', 'ap-family-research' ) ); ?>');">
				<?php wp_nonce_field( 'apfare_save_log_' . $entry->id ); ?>
				<input type="hidden" name="action" value="apfare_delete_log" />
				<input type="hidden" name="entry" value="<?php echo (int) $entry->id; ?>" />
				<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete this entry', 'ap-family-research' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * A question selector (optional link to a question).
	 *
	 * @param  string $selected Currently linked questionID.
	 * @return void
	 */
	private static function question_select( $selected ) {
		$questions = APFARE_Questions_Table::get_by_tree( APFARE_Dataset::GEDCOM );
		if ( empty( $questions ) ) {
			return;
		}
		?>
		<select name="questionID" aria-label="<?php esc_attr_e( 'Linked question (optional)', 'ap-family-research' ); ?>">
			<option value=""><?php esc_html_e( 'No linked question', 'ap-family-research' ); ?></option>
			<?php foreach ( $questions as $question ) : ?>
				<option value="<?php echo esc_attr( $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>" <?php selected( $selected, $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>>
					<?php echo esc_html( $question->title ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	// ── Handlers (admin-post) ─────────────────────────────────────────────────

	/**
	 * Record a manual search. After saving, overlapping earlier searches
	 * trigger the "you already searched this" notice and land the user on
	 * the entry view where the priors are listed.
	 *
	 * @return void
	 */
	public static function handle_add() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		check_admin_referer( 'apfare_add_log' );
		$gedcom = APFARE_Dataset::ensure();
		$fields = self::posted_fields();
		$id     = APFARE_Research_Log_Table::insert( array_merge( array( 'gedcom' => $gedcom ), $fields ) );
		if ( ! $id ) {
			self::back_to( 0, 'error' );
		}
		$overlaps = APFARE_Research_Log_Table::find_overlaps( $gedcom, $fields['repository'], $fields['sought'], $id );
		if ( ! empty( $overlaps ) ) {
			// Land on the entry view, where the earlier attempts are listed.
			$url = admin_url( 'admin.php?page=apfare&tab=log&entry=' . (int) $id );
			$url = add_query_arg(
				array(
					'apfare_msg'   => 'already_searched',
					'apfare_count' => count( $overlaps ),
				),
				$url
			);
			wp_safe_redirect( $url );
			exit;
		}
		self::back_to( 0, 'logged' );
	}

	/**
	 * Save (enrich) an entry.
	 *
	 * @return void
	 */
	public static function handle_save() {
		$entry = self::target();
		APFARE_Research_Log_Table::update( (int) $entry->id, self::posted_fields() );
		self::back_to( 0, 'log_saved' );
	}

	/**
	 * Delete an entry.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		$entry = self::target();
		APFARE_Research_Log_Table::delete( (int) $entry->id );
		self::back_to( 0, 'log_deleted' );
	}

	// ── Shared handler plumbing ───────────────────────────────────────────────

	/**
	 * Read the log fields from the posted form.
	 *
	 * @return array
	 */
	private static function posted_fields() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified by the calling handler.
		return array(
			'log_date'         => isset( $_POST['log_date'] ) ? sanitize_text_field( wp_unslash( $_POST['log_date'] ) ) : gmdate( 'Y-m-d' ),
			'repository'       => isset( $_POST['repository'] ) ? sanitize_text_field( wp_unslash( $_POST['repository'] ) ) : '',
			'sought'           => isset( $_POST['sought'] ) ? sanitize_text_field( wp_unslash( $_POST['sought'] ) ) : '',
			'search_performed' => isset( $_POST['search_performed'] ) ? sanitize_textarea_field( wp_unslash( $_POST['search_performed'] ) ) : '',
			'result'           => isset( $_POST['result'] ) ? sanitize_key( wp_unslash( $_POST['result'] ) ) : '',
			'result_note'      => isset( $_POST['result_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['result_note'] ) ) : '',
			'questionID'       => isset( $_POST['questionID'] ) ? sanitize_text_field( wp_unslash( $_POST['questionID'] ) ) : '',
			'follow_up'        => ! empty( $_POST['follow_up'] ) ? 1 : 0,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Capability + nonce + entry-row resolution.
	 *
	 * @return object The log row (dies on any failure).
	 */
	private static function target() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$id = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_save_log_' . $id );
		$entry = $id ? APFARE_Research_Log_Table::get( $id ) : null;
		if ( ! $entry ) {
			wp_die( esc_html__( 'That log entry no longer exists.', 'ap-family-research' ) );
		}
		return $entry;
	}

	/**
	 * Redirect back to the log tab (or an entry) with a notice.
	 *
	 * @param  int    $entry_id Entry row id (0 = the list).
	 * @param  string $msg      Notice key.
	 * @return void
	 */
	private static function back_to( $entry_id, $msg ) {
		$url = admin_url( 'admin.php?page=apfare&tab=log' );
		if ( $entry_id ) {
			$url = add_query_arg( 'entry', (int) $entry_id, $url );
		}
		wp_safe_redirect( add_query_arg( 'apfare_msg', $msg, $url ) );
		exit;
	}
}
