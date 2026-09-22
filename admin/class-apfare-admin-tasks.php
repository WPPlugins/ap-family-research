<?php
/**
 * AP Family Research - Tasks station (Work Package 4).
 *
 * To-dos grouped by repository/place, so "next time I'm at the record
 * office" is one glance (spec-04 Section 2). A task and a plan step are
 * THE SAME ROW: the steps created on a question (WP3) appear here under
 * their location, wearing the question they serve; a task added here with
 * no location sits under "Anywhere".
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tasks screen and handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Tasks {

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Tasks tab: add card + location-grouped lists.
	 *
	 * @return void
	 */
	public static function render() {
		$gedcom = APFARE_Dataset::GEDCOM;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display toggle.
		$show_done = ! empty( $_GET['done'] );
		$tasks     = APFARE_Tasks_Table::get_by_tree( $gedcom, $show_done );
		$locations = APFARE_Tasks_Table::locations( $gedcom );
		?>
		<div class="apfare-card apfare-new-question">
			<h2><?php esc_html_e( 'Add a task', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Give it a repository or place and it joins that "next time I\'m at..." list; leave the place empty and it goes under Anywhere. Steps you add on a question show up here too - same list, two doors.', 'ap-family-research' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apfare_add_task' ); ?>
				<input type="hidden" name="action" value="apfare_add_task" />
				<input type="text" name="description" required placeholder="<?php esc_attr_e( 'What needs doing', 'ap-family-research' ); ?>" />
				<input type="text" name="location_key" list="apfare-locations" placeholder="<?php esc_attr_e( 'Repository/place (optional)', 'ap-family-research' ); ?>" />
				<datalist id="apfare-locations">
					<?php foreach ( $locations as $location ) : ?>
						<option value="<?php echo esc_attr( $location ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<?php self::question_select(); ?>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Add', 'ap-family-research' ); ?></button>
			</form>
		</div>

		<p>
			<?php if ( $show_done ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=apfare&tab=tasks' ) ); ?>"><?php esc_html_e( 'Hide completed tasks', 'ap-family-research' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=apfare&tab=tasks&done=1' ) ); ?>"><?php esc_html_e( 'Show completed tasks too', 'ap-family-research' ); ?></a>
			<?php endif; ?>
		</p>

		<?php
		if ( empty( $tasks ) ) {
			echo '<div class="apfare-card"><p>' . esc_html__( 'No open tasks. Add one above, or add plan steps on a question.', 'ap-family-research' ) . '</p></div>';
			return;
		}

		// Group by location (get_by_tree orders located tasks first, then NULLs).
		$groups = array();
		foreach ( $tasks as $task ) {
			$key = null !== $task->location_key && '' !== $task->location_key ? $task->location_key : '';
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array();
			}
			$groups[ $key ][] = $task;
		}

		foreach ( $groups as $location => $group ) {
			echo '<h2 class="apfare-inbox-heading">';
			if ( '' === $location ) {
				esc_html_e( 'Anywhere', 'ap-family-research' );
			} else {
				printf(
					/* translators: %s: repository or place name. */
					esc_html__( 'Next time I\'m at %s', 'ap-family-research' ),
					esc_html( $location )
				);
			}
			echo '</h2>';
			echo '<ul class="apfare-plan-steps apfare-task-list">';
			foreach ( $group as $task ) {
				self::render_task( $task );
			}
			echo '</ul>';
		}
	}

	/**
	 * One task row (identical semantics to a plan step - same row).
	 *
	 * @param  object $task Task row.
	 * @return void
	 */
	private static function render_task( $task ) {
		$question = null;
		if ( ! empty( $task->questionID ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
			$question = APFARE_Questions_Table::get_by_ref( $task->gedcom, $task->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		}
		?>
		<li class="apfare-card apfare-task-item <?php echo 'done' === $task->status ? 'apfare-step-done' : ''; ?>">
			<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apfare_task_' . $task->id ); ?>
				<input type="hidden" name="action" value="apfare_toggle_task" />
				<input type="hidden" name="task" value="<?php echo (int) $task->id; ?>" />
				<button type="submit" class="button-link apfare-step-toggle"
					aria-label="<?php echo 'done' === $task->status ? esc_attr__( 'Reopen task', 'ap-family-research' ) : esc_attr__( 'Mark task done', 'ap-family-research' ); ?>">
					<span class="dashicons <?php echo 'done' === $task->status ? 'dashicons-yes-alt' : 'dashicons-marker'; ?>" aria-hidden="true"></span>
				</button>
			</form>
			<span class="apfare-step-text"><?php echo esc_html( $task->description ); ?></span>
			<?php if ( $question ) : ?>
				<a class="apfare-badge apfare-badge-location" href="<?php echo esc_url( admin_url( 'admin.php?page=apfare&tab=questions&question=' . (int) $question->id ) ); ?>">
					<?php echo esc_html( $question->title ); ?>
				</a>
			<?php endif; ?>
			<?php
			/**
			 * Fires after a task's description and question link, where extra
			 * badges about the task can be printed. Also fires for the same row
			 * shown as a plan step on its question.
			 *
			 * @since 1.0.0
			 * @param object $task Task row.
			 */
			do_action( 'apfare_task_badges', $task );
			?>
			<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apfare_task_' . $task->id ); ?>
				<input type="hidden" name="action" value="apfare_delete_task" />
				<input type="hidden" name="task" value="<?php echo (int) $task->id; ?>" />
				<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'ap-family-research' ); ?></button>
			</form>
		</li>
		<?php
	}

	/**
	 * Optional question selector for a new task.
	 *
	 * @return void
	 */
	private static function question_select() {
		$questions = APFARE_Questions_Table::get_by_tree( APFARE_Dataset::GEDCOM );
		if ( empty( $questions ) ) {
			return;
		}
		?>
		<select name="questionID" aria-label="<?php esc_attr_e( 'Question this serves (optional)', 'ap-family-research' ); ?>">
			<option value=""><?php esc_html_e( 'Not tied to a question', 'ap-family-research' ); ?></option>
			<?php foreach ( $questions as $question ) : ?>
				<option value="<?php echo esc_attr( $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>">
					<?php echo esc_html( $question->title ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	// ── Handlers (admin-post) ─────────────────────────────────────────────────

	/**
	 * Add a task from the Tasks tab.
	 *
	 * @return void
	 */
	public static function handle_add() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		check_admin_referer( 'apfare_add_task' );
		$qid = isset( $_POST['questionID'] ) ? sanitize_text_field( wp_unslash( $_POST['questionID'] ) ) : '';
		$ok  = APFARE_Tasks_Table::insert(
			array(
				'gedcom'       => APFARE_Dataset::ensure(),
				'description'  => isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '',
				'location_key' => isset( $_POST['location_key'] ) ? sanitize_text_field( wp_unslash( $_POST['location_key'] ) ) : '',
				'questionID'   => $qid,
				'ordernum'     => '' !== $qid ? APFARE_Tasks_Table::max_ordernum( $qid ) + 1 : 0,
			)
		);
		self::back( $ok ? 'task_added' : 'error' );
	}

	/**
	 * Toggle a task open/done.
	 *
	 * @return void
	 */
	public static function handle_toggle() {
		$task = self::target();
		APFARE_Tasks_Table::set_status( (int) $task->id, 'done' === $task->status ? 'open' : 'done' );
		self::back( 'task_toggled' );
	}

	/**
	 * Delete a task.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		$task = self::target();
		APFARE_Tasks_Table::delete( (int) $task->id );
		self::back( 'task_deleted' );
	}

	// ── Shared handler plumbing ───────────────────────────────────────────────

	/**
	 * Capability + nonce + task-row resolution.
	 *
	 * @return object The task row (dies on any failure).
	 */
	private static function target() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$id = isset( $_POST['task'] ) ? absint( $_POST['task'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_task_' . $id );
		$task = $id ? APFARE_Tasks_Table::get( $id ) : null;
		if ( ! $task ) {
			wp_die( esc_html__( 'That task no longer exists.', 'ap-family-research' ) );
		}
		return $task;
	}

	/**
	 * Redirect back to the Tasks tab with a notice.
	 *
	 * @param  string $msg Notice key.
	 * @return void
	 */
	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'apfare_msg', $msg, admin_url( 'admin.php?page=apfare&tab=tasks' ) ) );
		exit;
	}
}
