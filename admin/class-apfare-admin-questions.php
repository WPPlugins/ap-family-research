<?php
/**
 * AP Family Research - Questions station (Work Package 3).
 *
 * Research questions and conjectures: CRUD, written reasoning (narrative),
 * the research plan (freeform text + structured steps that ARE apfare_tasks
 * rows), evidence linking with stances and the optional Mills evidence
 * class, and linked people (read through the core API).
 *
 * Brick walls are questions with status 'stuck' - the SAME object given
 * elevated presentation here (top of the list, distinct styling), never a
 * separate type or table (build brief 4.3).
 *
 * Contradicting and negative evidence renders exactly as prominently as
 * supporting evidence: knowing what speaks against a conjecture is
 * progress, not an error state.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Questions screen and handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Questions {

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Questions tab.
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selector; every mutation re-verifies.
		$question_id = isset( $_GET['question'] ) ? absint( $_GET['question'] ) : 0;
		if ( $question_id ) {
			$question = APFARE_Questions_Table::get( $question_id );
			if ( $question ) {
				self::render_detail( $question );
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That question no longer exists.', 'ap-family-research' ) . '</p></div>';
		}
		self::render_list();
	}

	/**
	 * The questions list: new-question card, filters, then the list with
	 * brick walls elevated to the top.
	 *
	 * @return void
	 */
	private static function render_list() {
		$gedcom = APFARE_Dataset::GEDCOM;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$filters = array(
			'status' => isset( $_GET['fstatus'] ) ? sanitize_key( wp_unslash( $_GET['fstatus'] ) ) : '',
			'qtype'  => isset( $_GET['fqtype'] ) ? sanitize_key( wp_unslash( $_GET['fqtype'] ) ) : '',
			'search' => isset( $_GET['fsearch'] ) ? sanitize_text_field( wp_unslash( $_GET['fsearch'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$filters   = array_filter( $filters );
		$questions = APFARE_Questions_Table::get_by_tree( $gedcom, $filters );
		?>
		<div class="apfare-card apfare-new-question">
			<h2><?php esc_html_e( 'Ask a new question', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The title is the question ("Who were John Gray\'s parents?"). Everything else - reasoning, plan, evidence, people - can be added later, or never.', 'ap-family-research' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apfare_create_question' ); ?>
				<input type="hidden" name="action" value="apfare_create_question" />
				<input class="regular-text" type="text" name="title" required
					placeholder="<?php esc_attr_e( 'Who were John Gray\'s parents?', 'ap-family-research' ); ?>" />
				<select name="qtype" aria-label="<?php esc_attr_e( 'Kind', 'ap-family-research' ); ?>">
					<?php foreach ( APFARE_Questions_Table::qtypes() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Add', 'ap-family-research' ); ?></button>
			</form>
		</div>

		<form method="get" class="apfare-card apfare-store-filters">
			<input type="hidden" name="page" value="apfare" />
			<input type="hidden" name="tab" value="questions" />
			<label>
				<?php esc_html_e( 'Search', 'ap-family-research' ); ?>
				<input type="search" name="fsearch" value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>" />
			</label>
			<label>
				<?php esc_html_e( 'Status', 'ap-family-research' ); ?>
				<select name="fstatus">
					<option value=""><?php esc_html_e( 'Any status', 'ap-family-research' ); ?></option>
					<?php foreach ( APFARE_Questions_Table::statuses() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( isset( $filters['status'] ) ? $filters['status'] : '', $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<?php esc_html_e( 'Kind', 'ap-family-research' ); ?>
				<select name="fqtype">
					<option value=""><?php esc_html_e( 'Any kind', 'ap-family-research' ); ?></option>
					<?php foreach ( APFARE_Questions_Table::qtypes() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( isset( $filters['qtype'] ) ? $filters['qtype'] : '', $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'ap-family-research' ); ?></button>
		</form>

		<?php if ( empty( $questions ) ) : ?>
			<div class="apfare-card"><p><?php esc_html_e( 'No questions yet. The first one usually names the brick wall you have been staring at for years.', 'ap-family-research' ); ?></p></div>
			<?php
			return;
		endif;
		?>
		<ul class="apfare-inbox-list">
			<?php foreach ( $questions as $question ) : ?>
				<?php self::render_list_item( $question ); ?>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * One row in the questions list. A stuck question renders as a brick
	 * wall: same object, elevated presentation.
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	private static function render_list_item( $question ) {
		$is_wall  = 'stuck' === $question->status;
		$open     = admin_url( 'admin.php?page=apfare&tab=questions&question=' . (int) $question->id );
		$evidence = APFARE_Question_Evidence_Table::get_by_question( (string) $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$steps    = APFARE_Tasks_Table::get_by_question( (string) $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$statuses = APFARE_Questions_Table::statuses();
		$qtypes   = APFARE_Questions_Table::qtypes();
		?>
		<li class="apfare-inbox-item apfare-card apfare-question-item <?php echo $is_wall ? 'apfare-brick-wall' : ''; ?>">
			<div class="apfare-item-body">
				<strong><a href="<?php echo esc_url( $open ); ?>"><?php echo esc_html( $question->title ); ?></a></strong>
				<?php if ( $is_wall ) : ?>
					<span class="apfare-badge apfare-badge-wall"><?php esc_html_e( 'Brick wall', 'ap-family-research' ); ?></span>
				<?php endif; ?>
				<?php if ( 'conjecture' === $question->qtype ) : ?>
					<span class="apfare-badge apfare-badge-conjecture"><?php esc_html_e( 'Conjecture', 'ap-family-research' ); ?></span>
				<?php endif; ?>
				<span class="apfare-item-meta">
					<?php echo esc_html( $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?> &middot;
					<?php echo esc_html( isset( $statuses[ $question->status ] ) ? $statuses[ $question->status ] : $question->status ); ?> &middot;
					<?php echo esc_html( isset( $qtypes[ $question->qtype ] ) ? $qtypes[ $question->qtype ] : $question->qtype ); ?>
					<?php if ( ! empty( $evidence ) ) : ?>
						&middot;
						<?php
						printf(
							/* translators: %d: number of evidence links. */
							esc_html( _n( '%d piece of evidence', '%d pieces of evidence', count( $evidence ), 'ap-family-research' ) ),
							count( $evidence )
						);
						?>
					<?php endif; ?>
					<?php if ( ! empty( $steps ) ) : ?>
						&middot;
						<?php
						printf(
							/* translators: %d: number of plan steps. */
							esc_html( _n( '%d plan step', '%d plan steps', count( $steps ), 'ap-family-research' ) ),
							count( $steps )
						);
						?>
					<?php endif; ?>
				</span>
			</div>
			<div class="apfare-item-actions">
				<a class="button" href="<?php echo esc_url( $open ); ?>"><?php esc_html_e( 'Open', 'ap-family-research' ); ?></a>
			</div>
		</li>
		<?php
	}

	/**
	 * The question detail view.
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	private static function render_detail( $question ) {
		$is_wall = 'stuck' === $question->status;
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=apfare&tab=questions' ) ); ?>">&larr; <?php esc_html_e( 'Back to questions', 'ap-family-research' ); ?></a></p>

		<?php if ( $is_wall ) : ?>
			<div class="apfare-card apfare-brick-wall apfare-wall-banner">
				<strong><?php esc_html_e( 'Brick wall', 'ap-family-research' ); ?></strong>
				<?php esc_html_e( 'This question has been marked stuck. Everything you have tried is on record below - so future-you never repeats it.', 'ap-family-research' ); ?>
			</div>
		<?php endif; ?>

		<div class="apfare-detail-row">
			<div class="apfare-detail-forms" style="flex: 1 1 460px;">
				<?php self::render_question_form( $question ); ?>
				<?php self::render_plan_card( $question ); ?>
				<?php
				/**
				 * Fires after the plan steps card on a question's detail view.
				 *
				 * @since 1.0.0
				 * @param object $question The question row.
				 */
				do_action( 'apfare_question_detail_after', $question );
				?>
			</div>
			<div class="apfare-detail-forms" style="flex: 1 1 420px;">
				<?php self::render_evidence_card( $question ); ?>
				<?php self::render_people_card( $question ); ?>
				<?php APFARE_Admin_Promote::render_card( $question ); ?>
				<?php self::render_danger_card( $question ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The core question form: title, kind, status, narrative, freeform plan.
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	private static function render_question_form( $question ) {
		?>
		<form class="apfare-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'apfare_save_question_' . $question->id ); ?>
			<input type="hidden" name="action" value="apfare_save_question" />
			<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />

			<h2><?php echo esc_html( $question->questionID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?></h2>
			<p>
				<label for="apfare-q-title"><?php esc_html_e( 'The question', 'ap-family-research' ); ?></label><br />
				<input class="large-text" id="apfare-q-title" type="text" name="title" required value="<?php echo esc_attr( $question->title ); ?>" />
			</p>
			<p>
				<label for="apfare-q-qtype"><?php esc_html_e( 'Kind', 'ap-family-research' ); ?></label>
				<select id="apfare-q-qtype" name="qtype">
					<?php foreach ( APFARE_Questions_Table::qtypes() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $question->qtype, $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="apfare-q-status"><?php esc_html_e( 'Status', 'ap-family-research' ); ?></label>
				<select id="apfare-q-status" name="status">
					<?php foreach ( APFARE_Questions_Table::statuses() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $question->status, $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="apfare-q-narrative"><strong><?php esc_html_e( 'Reasoning', 'ap-family-research' ); ?></strong></label><br />
				<span class="description"><?php esc_html_e( 'Your written thinking: what you believe, why, and what would change your mind.', 'ap-family-research' ); ?></span>
				<textarea class="large-text" id="apfare-q-narrative" name="narrative" rows="6"><?php echo esc_textarea( (string) $question->narrative ); ?></textarea>
			</p>
			<p>
				<label for="apfare-q-plan"><strong><?php esc_html_e( 'Research plan (freeform)', 'ap-family-research' ); ?></strong></label><br />
				<span class="description"><?php esc_html_e( 'Sketch the approach here; break it into ticking-off steps in the plan-steps card.', 'ap-family-research' ); ?></span>
				<textarea class="large-text" id="apfare-q-plan" name="plan" rows="4"><?php echo esc_textarea( (string) $question->plan ); ?></textarea>
			</p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'ap-family-research' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Plan steps card - the structured steps ARE apfare_tasks rows.
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	private static function render_plan_card( $question ) {
		$qid   = (string) $question->questionID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$steps = APFARE_Tasks_Table::get_by_question( $qid );
		?>
		<div class="apfare-card">
			<h2><?php esc_html_e( 'Plan steps', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Concrete next actions for this question. Each one is also a task - give it a repository or place and it shows up in the "next time I\'m at..." views on the Tasks tab.', 'ap-family-research' ); ?></p>

			<?php if ( ! empty( $steps ) ) : ?>
				<ul class="apfare-plan-steps">
					<?php foreach ( $steps as $step ) : ?>
						<li class="<?php echo 'done' === $step->status ? 'apfare-step-done' : ''; ?>">
							<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'apfare_step_' . $step->id ); ?>
								<input type="hidden" name="action" value="apfare_toggle_step" />
								<input type="hidden" name="step" value="<?php echo (int) $step->id; ?>" />
								<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
								<button type="submit" class="button-link apfare-step-toggle"
									aria-label="<?php echo 'done' === $step->status ? esc_attr__( 'Reopen step', 'ap-family-research' ) : esc_attr__( 'Mark step done', 'ap-family-research' ); ?>">
									<span class="dashicons <?php echo 'done' === $step->status ? 'dashicons-yes-alt' : 'dashicons-marker'; ?>" aria-hidden="true"></span>
								</button>
							</form>
							<span class="apfare-step-text"><?php echo esc_html( $step->description ); ?></span>
							<?php if ( ! empty( $step->location_key ) ) : ?>
								<span class="apfare-badge apfare-badge-location"><?php echo esc_html( $step->location_key ); ?></span>
							<?php endif; ?>
								<?php
								/** This action is documented in admin/class-apfare-admin-tasks.php */
								do_action( 'apfare_task_badges', $step );
								?>
							<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'apfare_step_' . $step->id ); ?>
								<input type="hidden" name="action" value="apfare_delete_step" />
								<input type="hidden" name="step" value="<?php echo (int) $step->id; ?>" />
								<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'ap-family-research' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="apfare-add-step">
				<?php wp_nonce_field( 'apfare_add_step_' . $question->id ); ?>
				<input type="hidden" name="action" value="apfare_add_step" />
				<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
				<input type="text" name="description" required placeholder="<?php esc_attr_e( 'Next step (e.g. check the 1871 census for Eccles)', 'ap-family-research' ); ?>" />
				<input type="text" name="location_key" placeholder="<?php esc_attr_e( 'Repository/place (optional)', 'ap-family-research' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Add step', 'ap-family-research' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Evidence card: links with stance and Mills class, and the add flow.
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	private static function render_evidence_card( $question ) {
		$qid      = (string) $question->questionID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$evidence = APFARE_Question_Evidence_Table::get_by_question( $qid );
		$stances  = APFARE_Question_Evidence_Table::stances();
		$classes  = APFARE_Question_Evidence_Table::evidence_classes();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only artefact search parameter.
		$esearch = isset( $_GET['esearch'] ) ? sanitize_text_field( wp_unslash( $_GET['esearch'] ) ) : '';
		?>
		<div class="apfare-card">
			<h2><?php esc_html_e( 'Evidence', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'What bears on this question, for AND against. Evidence that contradicts, or a search that found nothing, is worth exactly as much on record as evidence that supports.', 'ap-family-research' ); ?></p>

			<?php if ( empty( $evidence ) ) : ?>
				<p><em><?php esc_html_e( 'No evidence linked yet.', 'ap-family-research' ); ?></em></p>
			<?php else : ?>
				<ul class="apfare-evidence-list">
					<?php foreach ( $evidence as $link ) : ?>
						<li>
							<span class="apfare-badge apfare-badge-<?php echo esc_attr( $link->stance ); ?>">
								<?php echo esc_html( isset( $stances[ $link->stance ] ) ? $stances[ $link->stance ] : $link->stance ); ?>
							</span>
							<?php if ( null !== $link->evidence_class ) : ?>
								<span class="apfare-badge apfare-badge-class">
									<?php echo esc_html( isset( $classes[ $link->evidence_class ] ) ? $classes[ $link->evidence_class ] : $link->evidence_class ); ?>
								</span>
							<?php endif; ?>
							<span><?php echo esc_html( APFARE_Question_Evidence_Table::evidence_label( $link ) ); ?></span>
							<?php if ( ! empty( $link->note ) ) : ?>
								<span class="apfare-item-meta"><?php echo esc_html( $link->note ); ?></span>
							<?php endif; ?>
							<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'apfare_evidence_' . $link->id ); ?>
								<input type="hidden" name="action" value="apfare_remove_evidence" />
								<input type="hidden" name="evidence" value="<?php echo (int) $link->id; ?>" />
								<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Unlink', 'ap-family-research' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<h3><?php esc_html_e( 'Link an artefact', 'ap-family-research' ); ?></h3>
			<form method="get" class="apfare-person-search">
				<input type="hidden" name="page" value="apfare" />
				<input type="hidden" name="tab" value="questions" />
				<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
				<input type="search" name="esearch" value="<?php echo esc_attr( $esearch ); ?>"
					placeholder="<?php esc_attr_e( 'Search artefacts', 'ap-family-research' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Search', 'ap-family-research' ); ?></button>
			</form>

			<?php if ( '' !== $esearch ) : ?>
				<?php
				$results = APFARE_Artefacts_Table::get_by_tree(
					APFARE_Dataset::GEDCOM,
					array(
						'search'   => $esearch,
						'per_page' => 10,
					)
				);
				?>
				<?php if ( empty( $results ) ) : ?>
					<p><em><?php esc_html_e( 'No artefacts match.', 'ap-family-research' ); ?></em></p>
				<?php else : ?>
					<ul class="apfare-person-results">
						<?php foreach ( $results as $artefact ) : ?>
							<li>
								<span><?php echo esc_html( ( null !== $artefact->title && '' !== $artefact->title ? $artefact->title : __( 'Untitled', 'ap-family-research' ) ) . ' [' . $artefact->artefactID . ']' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?></span>
								<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'apfare_add_evidence_' . $question->id ); ?>
									<input type="hidden" name="action" value="apfare_add_evidence" />
									<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
									<input type="hidden" name="artefact_key" value="<?php echo esc_attr( $artefact->artefactID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>" />
									<select name="stance" aria-label="<?php esc_attr_e( 'Stance', 'ap-family-research' ); ?>">
										<?php foreach ( $stances as $slug => $label ) : ?>
											<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
									<select name="evidence_class" aria-label="<?php esc_attr_e( 'Evidence class (optional)', 'ap-family-research' ); ?>">
										<option value=""><?php esc_html_e( 'Class: not assessed', 'ap-family-research' ); ?></option>
										<?php foreach ( $classes as $slug => $label ) : ?>
											<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
									<button type="submit" class="button button-small"><?php esc_html_e( 'Link', 'ap-family-research' ); ?></button>
								</form>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Linked-people card (core reads only, same pattern as the artefact one).
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	private static function render_people_card( $question ) {
		$people = APFARE_Questions_Table::people( $question );
		$trees  = array();
		if ( class_exists( 'AncestorPress\Core\Trees_Table' ) ) {
			foreach ( \AncestorPress\Core\Trees_Table::get_all() as $tree ) {
				if ( APFARE_Dataset::GEDCOM !== $tree->gedcom && 0 !== strpos( $tree->gedcom, 'rt_' ) && 0 !== strpos( $tree->gedcom, 'ons-' ) ) {
					$trees[ $tree->gedcom ] = $tree->treename ? $tree->treename : $tree->gedcom;
				}
			}
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only people search parameters.
		$psearch = isset( $_GET['psearch'] ) ? sanitize_text_field( wp_unslash( $_GET['psearch'] ) ) : '';
		$ptree   = isset( $_GET['ptree'] ) ? sanitize_text_field( wp_unslash( $_GET['ptree'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		?>
		<div class="apfare-card">
			<h2><?php esc_html_e( 'People this question is about', 'ap-family-research' ); ?></h2>

			<?php if ( empty( $people ) ) : ?>
				<p><em><?php esc_html_e( 'No people linked yet.', 'ap-family-research' ); ?></em></p>
			<?php else : ?>
				<ul class="apfare-person-links">
					<?php foreach ( $people as $pair ) : ?>
						<li>
							<?php
							$person = class_exists( 'AncestorPress\Core\People_Table' ) ? \AncestorPress\Core\People_Table::get_by_ref( $pair[0], $pair[1] ) : null;
							$name   = $person ? trim( trim( (string) $person->firstname ) . ' ' . trim( (string) $person->lastname ) ) : '';
							echo esc_html( ( '' !== $name ? $name : $pair[1] ) . ' [' . $pair[1] . ' @ ' . $pair[0] . ']' );
							?>
							<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'apfare_question_person_' . $question->id ); ?>
								<input type="hidden" name="action" value="apfare_question_remove_person" />
								<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
								<input type="hidden" name="ptree" value="<?php echo esc_attr( $pair[0] ); ?>" />
								<input type="hidden" name="person" value="<?php echo esc_attr( $pair[1] ); ?>" />
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Unlink', 'ap-family-research' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( ! empty( $trees ) ) : ?>
				<form method="get" class="apfare-person-search">
					<input type="hidden" name="page" value="apfare" />
					<input type="hidden" name="tab" value="questions" />
					<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
					<select name="ptree" aria-label="<?php esc_attr_e( 'Tree to search', 'ap-family-research' ); ?>">
						<?php foreach ( $trees as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $ptree, $slug ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="search" name="psearch" value="<?php echo esc_attr( $psearch ); ?>"
						placeholder="<?php esc_attr_e( 'Search people by name', 'ap-family-research' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Search', 'ap-family-research' ); ?></button>
				</form>
				<?php if ( '' !== $psearch && '' !== $ptree && class_exists( 'AncestorPress\Core\People_Table' ) ) : ?>
					<ul class="apfare-person-results">
						<?php foreach ( \AncestorPress\Core\People_Table::search_by_name( $ptree, $psearch, 20 ) as $person ) : ?>
							<li>
								<?php
								$name = trim( trim( (string) $person->firstname ) . ' ' . trim( (string) $person->lastname ) );
								echo esc_html( ( '' !== $name ? $name : $person->personID ) . ' [' . $person->personID . ']' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
								?>
								<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'apfare_question_person_' . $question->id ); ?>
									<input type="hidden" name="action" value="apfare_question_add_person" />
									<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
									<input type="hidden" name="ptree" value="<?php echo esc_attr( $ptree ); ?>" />
									<input type="hidden" name="person" value="<?php echo esc_attr( $person->personID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>" />
									<button type="submit" class="button button-small"><?php esc_html_e( 'Link', 'ap-family-research' ); ?></button>
								</form>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Deletion card (evidence links go with it; plan-step tasks survive as
	 * plain tasks; artefacts and people are never touched).
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	private static function render_danger_card( $question ) {
		$dossier_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=apfare_export_dossier&question=' . (int) $question->id ),
			'apfare_export_dossier_' . $question->id
		);
		?>
		<div class="apfare-card">
			<p><a class="button" href="<?php echo esc_url( $dossier_url ); ?>"><?php esc_html_e( 'Download dossier (.txt)', 'ap-family-research' ); ?></a>
				<span class="description"><?php esc_html_e( 'This question, its reasoning, plan, people and all evidence - as a plain-text file.', 'ap-family-research' ); ?></span>
			</p>
			<?php
			/**
			 * Fires after the dossier download on a question's detail view.
			 *
			 * @since 0.6.0
			 * @param object $question The question row.
			 */
			do_action( 'apfare_question_dossier_actions', $question );
			?>
			<hr />
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				onsubmit="return confirm('<?php echo esc_js( __( 'Delete this question? Its evidence links are removed; its plan steps stay on the Tasks list; artefacts and people are untouched.', 'ap-family-research' ) ); ?>');">
				<?php wp_nonce_field( 'apfare_delete_question_' . $question->id ); ?>
				<input type="hidden" name="action" value="apfare_delete_question" />
				<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />
				<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete this question', 'ap-family-research' ); ?></button>
			</form>
		</div>
		<?php
	}

	// ── Handlers (admin-post) ─────────────────────────────────────────────────

	/**
	 * Create a question (title + kind; everything else accretes later).
	 *
	 * @return void
	 */
	public static function handle_create() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		check_admin_referer( 'apfare_create_question' );
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		if ( '' === $title ) {
			self::back_to( 0, 'error' );
		}
		$made = APFARE_Questions_Table::insert(
			array(
				'gedcom' => APFARE_Dataset::ensure(),
				'title'  => $title,
				'qtype'  => isset( $_POST['qtype'] ) ? sanitize_key( wp_unslash( $_POST['qtype'] ) ) : 'question',
			)
		);
		self::back_to( $made ? $made['id'] : 0, $made ? 'question_created' : 'error' );
	}

	/**
	 * Save the question form.
	 *
	 * @return void
	 */
	public static function handle_save() {
		$question = self::target( 'apfare_save_question_' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in target() above.
		APFARE_Questions_Table::update(
			(int) $question->id,
			array(
				'title'     => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'qtype'     => isset( $_POST['qtype'] ) ? sanitize_key( wp_unslash( $_POST['qtype'] ) ) : 'question',
				'status'    => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'open',
				'narrative' => isset( $_POST['narrative'] ) ? sanitize_textarea_field( wp_unslash( $_POST['narrative'] ) ) : '',
				'plan'      => isset( $_POST['plan'] ) ? sanitize_textarea_field( wp_unslash( $_POST['plan'] ) ) : '',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::back_to( (int) $question->id, 'question_saved' );
	}

	/**
	 * Delete a question: its evidence LINKS go; its plan-step tasks are
	 * detached and survive; artefacts and core people are never touched.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		$question = self::target( 'apfare_delete_question_' );
		$qid      = (string) $question->questionID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		APFARE_Question_Evidence_Table::delete_by_question( $qid );
		APFARE_Tasks_Table::detach_from_question( $qid );
		APFARE_Questions_Table::delete( (int) $question->id );
		self::back_to( 0, 'question_deleted' );
	}

	/**
	 * Link an artefact as evidence with a stance and optional Mills class.
	 *
	 * @return void
	 */
	public static function handle_add_evidence() {
		$question = self::target( 'apfare_add_evidence_' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in target() above.
		$key    = isset( $_POST['artefact_key'] ) ? sanitize_text_field( wp_unslash( $_POST['artefact_key'] ) ) : '';
		$stance = isset( $_POST['stance'] ) ? sanitize_key( wp_unslash( $_POST['stance'] ) ) : 'neutral';
		$class  = isset( $_POST['evidence_class'] ) ? sanitize_key( wp_unslash( $_POST['evidence_class'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$ok = APFARE_Question_Evidence_Table::link(
			array(
				'gedcom'         => APFARE_Dataset::GEDCOM,
				'questionID'     => (string) $question->questionID, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				'evidence_type'  => 'artefact',
				'evidence_key'   => $key,
				'stance'         => $stance,
				'evidence_class' => $class,
			)
		);
		self::back_to( (int) $question->id, $ok ? 'evidence_linked' : 'error' );
	}

	/**
	 * Remove an evidence link.
	 *
	 * @return void
	 */
	public static function handle_remove_evidence() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$link_id = isset( $_POST['evidence'] ) ? absint( $_POST['evidence'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_evidence_' . $link_id );
		APFARE_Question_Evidence_Table::delete( $link_id );
		$back = isset( $_POST['question'] ) ? absint( $_POST['question'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		self::back_to( $back, 'evidence_removed' );
	}

	/**
	 * Add a plan step (an apfare_tasks row linked by questionID).
	 *
	 * @return void
	 */
	public static function handle_add_step() {
		$question = self::target( 'apfare_add_step_' );
		$qid      = (string) $question->questionID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in target() above.
		$ok = APFARE_Tasks_Table::insert(
			array(
				'gedcom'       => APFARE_Dataset::ensure(),
				'description'  => isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '',
				'location_key' => isset( $_POST['location_key'] ) ? sanitize_text_field( wp_unslash( $_POST['location_key'] ) ) : '',
				'questionID'   => $qid,
				'ordernum'     => APFARE_Tasks_Table::max_ordernum( $qid ) + 1,
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::back_to( (int) $question->id, $ok ? 'step_added' : 'error' );
	}

	/**
	 * Toggle a plan step open/done.
	 *
	 * @return void
	 */
	public static function handle_toggle_step() {
		list( $back, $step ) = self::step_target();
		APFARE_Tasks_Table::set_status( (int) $step->id, 'done' === $step->status ? 'open' : 'done' );
		self::back_to( $back, 'step_toggled' );
	}

	/**
	 * Delete a plan step.
	 *
	 * @return void
	 */
	public static function handle_delete_step() {
		list( $back, $step ) = self::step_target();
		APFARE_Tasks_Table::delete( (int) $step->id );
		self::back_to( $back, 'step_removed' );
	}

	/**
	 * Link a core person to the question (validated via the core API).
	 *
	 * @return void
	 */
	public static function handle_add_person() {
		$question = self::target( 'apfare_question_person_' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in target() above.
		$ptree  = isset( $_POST['ptree'] ) ? sanitize_text_field( wp_unslash( $_POST['ptree'] ) ) : '';
		$person = isset( $_POST['person'] ) ? sanitize_text_field( wp_unslash( $_POST['person'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $ptree || '' === $person || ! class_exists( 'AncestorPress\Core\People_Table' ) || ! \AncestorPress\Core\People_Table::get_by_ref( $ptree, $person ) ) {
			self::back_to( (int) $question->id, 'error' );
		}
		APFARE_Questions_Table::add_person( (int) $question->id, $ptree, $person );
		self::back_to( (int) $question->id, 'linked' );
	}

	/**
	 * Remove a person reference from the question.
	 *
	 * @return void
	 */
	public static function handle_remove_person() {
		$question = self::target( 'apfare_question_person_' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in target() above.
		$ptree  = isset( $_POST['ptree'] ) ? sanitize_text_field( wp_unslash( $_POST['ptree'] ) ) : '';
		$person = isset( $_POST['person'] ) ? sanitize_text_field( wp_unslash( $_POST['person'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		APFARE_Questions_Table::remove_person( (int) $question->id, $ptree, $person );
		self::back_to( (int) $question->id, 'unlinked' );
	}

	// ── Shared handler plumbing ───────────────────────────────────────────────

	/**
	 * Capability + nonce + question-row resolution.
	 *
	 * @param  string $nonce_prefix Nonce action prefix (row id appended).
	 * @return object The question row (dies on any failure).
	 */
	private static function target( $nonce_prefix ) {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$id = isset( $_POST['question'] ) ? absint( $_POST['question'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( $nonce_prefix . $id );
		$question = $id ? APFARE_Questions_Table::get( $id ) : null;
		if ( ! $question ) {
			wp_die( esc_html__( 'That question no longer exists.', 'ap-family-research' ) );
		}
		return $question;
	}

	/**
	 * Capability + nonce + step-row resolution for step handlers.
	 *
	 * @return array { 0: question row id to return to (int), 1: step row }.
	 */
	private static function step_target() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$step_id = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_step_' . $step_id );
		$step = $step_id ? APFARE_Tasks_Table::get( $step_id ) : null;
		if ( ! $step ) {
			wp_die( esc_html__( 'That step no longer exists.', 'ap-family-research' ) );
		}
		$back = isset( $_POST['question'] ) ? absint( $_POST['question'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		return array( $back, $step );
	}

	/**
	 * Redirect back to the questions tab (or a question detail) with a notice.
	 *
	 * @param  int    $question_row_id Question row id (0 = the list).
	 * @param  string $msg             Notice key.
	 * @return void
	 */
	private static function back_to( $question_row_id, $msg ) {
		$url = admin_url( 'admin.php?page=apfare&tab=questions' );
		if ( $question_row_id ) {
			$url = add_query_arg( 'question', (int) $question_row_id, $url );
		}
		wp_safe_redirect( add_query_arg( 'apfare_msg', $msg, $url ) );
		exit;
	}
}
