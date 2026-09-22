<?php
/**
 * AP Family Research - Promote card + handler (Work Package 5).
 *
 * Rendered on the question detail: when the question has linked people and
 * artefact evidence, the user picks the person, the fact type, the date and
 * place as they want them recorded, writes the conclusion, chooses which
 * artefacts go with it - and the valve turns. The card states its
 * prerequisites plainly when they are not met (estate UI convention) and
 * lists what has already been promoted, with the full chain visible.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Promote card and handler.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Promote {

	/**
	 * Render the promotion card for a question.
	 *
	 * @param  object $question Question row.
	 * @return void
	 */
	public static function render_card( $question ) {
		$qid    = (string) $question->questionID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$people = APFARE_Questions_Table::people( $question );

		// Artefact evidence attached to this question.
		$artefacts = array();
		foreach ( APFARE_Question_Evidence_Table::get_by_question( $qid ) as $link ) {
			if ( 'artefact' !== $link->evidence_type ) {
				continue;
			}
			global $wpdb;
			$table = APFARE_DB::artefacts();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
			$artefact = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE gedcom = %s AND artefactID = %s', APFARE_DB::artefacts(), $link->gedcom, $link->evidence_key ) );
			if ( $artefact ) {
				$artefacts[ (int) $artefact->id ] = $artefact;
			}
		}
		?>
		<div class="apfare-card apfare-promote-card">
			<h2><?php esc_html_e( 'Promote a conclusion into the tree', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The one-way valve: the conclusion becomes a fact on the person in your tree, with the chosen artefacts attached as media and cited as sources. The workbench itself stays private - only what you promote is ever part of the tree.', 'ap-family-research' ); ?></p>

			<?php self::render_promotions( $artefacts ); ?>

			<?php if ( empty( $people ) || empty( $artefacts ) ) : ?>
				<p>
					<em>
					<?php if ( empty( $people ) && empty( $artefacts ) ) : ?>
						<?php esc_html_e( 'To promote, first link the person this conclusion is about (people card) and attach at least one artefact as evidence (evidence card).', 'ap-family-research' ); ?>
					<?php elseif ( empty( $people ) ) : ?>
						<?php esc_html_e( 'To promote, first link the person this conclusion is about (people card above).', 'ap-family-research' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'To promote, first attach at least one artefact as evidence (evidence card above) - a promoted fact carries its sources with it.', 'ap-family-research' ); ?>
					<?php endif; ?>
					</em>
				</p>
				<?php
				return;
			endif;

			$event_types = class_exists( 'AncestorPress\Core\Event_Types_Table' ) ? \AncestorPress\Core\Event_Types_Table::get_all() : array();
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apfare_promote_' . $question->id ); ?>
				<input type="hidden" name="action" value="apfare_promote" />
				<input type="hidden" name="question" value="<?php echo (int) $question->id; ?>" />

				<p>
					<label for="apfare-promote-person"><strong><?php esc_html_e( 'Person', 'ap-family-research' ); ?></strong></label>
					<select id="apfare-promote-person" name="person" required>
						<?php foreach ( $people as $pair ) : ?>
							<?php
							$person = class_exists( 'AncestorPress\Core\People_Table' ) ? \AncestorPress\Core\People_Table::get_by_ref( $pair[0], $pair[1] ) : null;
							$name   = $person ? trim( trim( (string) $person->firstname ) . ' ' . trim( (string) $person->lastname ) ) : '';
							?>
							<option value="<?php echo esc_attr( $pair[0] . ':' . $pair[1] ); ?>">
								<?php echo esc_html( ( '' !== $name ? $name : $pair[1] ) . ' [' . $pair[1] . ' @ ' . $pair[0] . ']' ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<label for="apfare-promote-type"><strong><?php esc_html_e( 'Fact type', 'ap-family-research' ); ?></strong></label>
					<select id="apfare-promote-type" name="type_tag" required>
						<?php foreach ( $event_types as $event_type ) : ?>
							<?php if ( 'I' === $event_type->type ) : ?>
								<option value="<?php echo esc_attr( $event_type->tag ); ?>"><?php echo esc_html( $event_type->display ? $event_type->display : $event_type->tag ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="apfare-promote-date"><?php esc_html_e( 'Date (as you want it recorded, e.g. 14 MAR 1874 or ABT 1812)', 'ap-family-research' ); ?></label><br />
					<input type="text" id="apfare-promote-date" name="eventdate" class="regular-text" />
				</p>
				<p>
					<label for="apfare-promote-place"><?php esc_html_e( 'Place (optional)', 'ap-family-research' ); ?></label><br />
					<input type="text" id="apfare-promote-place" name="eventplace" class="regular-text" />
				</p>
				<p>
					<label for="apfare-promote-conclusion"><strong><?php esc_html_e( 'The conclusion', 'ap-family-research' ); ?></strong></label><br />
					<span class="description"><?php esc_html_e( 'Your finding in your own words - recorded on the fact itself.', 'ap-family-research' ); ?></span>
					<textarea class="large-text" id="apfare-promote-conclusion" name="conclusion" rows="3"></textarea>
				</p>
				<fieldset class="apfare-mills">
					<legend><?php esc_html_e( 'Attach these artefacts as media + citations', 'ap-family-research' ); ?></legend>
					<?php foreach ( $artefacts as $row_id => $artefact ) : ?>
						<p>
							<label>
								<input type="checkbox" name="artefact_ids[]" value="<?php echo (int) $row_id; ?>" checked="checked" />
								<?php echo esc_html( ( null !== $artefact->title && '' !== $artefact->title ? $artefact->title : __( 'Untitled', 'ap-family-research' ) ) . ' [' . $artefact->artefactID . ']' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>
							</label>
						</p>
					<?php endforeach; ?>
				</fieldset>
				<p>
					<label>
						<input type="checkbox" name="mark_answered" value="1" checked="checked" />
						<?php esc_html_e( 'Mark the question answered', 'ap-family-research' ); ?>
					</label>
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Promote into the tree', 'ap-family-research' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * List conclusions already promoted from this question's artefacts -
	 * the visible audit trail, read back through the core API.
	 *
	 * @param  array $artefacts Artefact rows keyed by row id.
	 * @return void
	 */
	private static function render_promotions( $artefacts ) {
		$seen = array();
		$out  = array();
		foreach ( $artefacts as $artefact ) {
			foreach ( APFARE_Person_Links_Table::promotions_for_artefact( (string) $artefact->artefactID ) as $trail ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				$key = $trail->person_gedcom . '|' . $trail->promoted_eventID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$event        = class_exists( 'AncestorPress\Core\Events_Table' ) ? \AncestorPress\Core\Events_Table::get_by_ref( $trail->person_gedcom, $trail->promoted_eventID ) : null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
				if ( $event ) {
					$out[] = sprintf(
						/* translators: 1: event type tag, 2: event date, 3: person ID, 4: tree, 5: event ID. */
						__( '%1$s %2$s - person %3$s @ %4$s (event %5$s)', 'ap-family-research' ),
						$event->eventtypeID, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
						(string) $event->eventdate,
						$event->persfamID, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
						$trail->person_gedcom,
						$trail->promoted_eventID // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
					);
				}
			}
		}
		if ( empty( $out ) ) {
			return;
		}
		echo '<p><strong>' . esc_html__( 'Already promoted from this question:', 'ap-family-research' ) . '</strong></p><ul class="apfare-overlap-list">';
		foreach ( $out as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Handle the promotion.
	 *
	 * @return void
	 */
	public static function handle_promote() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$question_row_id = isset( $_POST['question'] ) ? absint( $_POST['question'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_promote_' . $question_row_id );
		$question = $question_row_id ? APFARE_Questions_Table::get( $question_row_id ) : null;
		if ( ! $question ) {
			wp_die( esc_html__( 'That question no longer exists.', 'ap-family-research' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified above.
		// The service checks the person and every artefact against this
		// question's own links and evidence; posted values are never trusted.
		$person_ref = isset( $_POST['person'] ) ? sanitize_text_field( wp_unslash( $_POST['person'] ) ) : '';
		$pair       = explode( ':', $person_ref, 2 );
		$result     = APFARE_Promote::promote(
			array(
				'question'     => $question,
				'tree'         => 2 === count( $pair ) ? $pair[0] : '',
				'personID'     => 2 === count( $pair ) ? $pair[1] : '',
				'type_tag'     => isset( $_POST['type_tag'] ) ? sanitize_text_field( wp_unslash( $_POST['type_tag'] ) ) : '',
				'eventdate'    => isset( $_POST['eventdate'] ) ? sanitize_text_field( wp_unslash( $_POST['eventdate'] ) ) : '',
				'eventplace'   => isset( $_POST['eventplace'] ) ? sanitize_text_field( wp_unslash( $_POST['eventplace'] ) ) : '',
				'conclusion'   => isset( $_POST['conclusion'] ) ? sanitize_textarea_field( wp_unslash( $_POST['conclusion'] ) ) : '',
				'artefact_ids' => isset( $_POST['artefact_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['artefact_ids'] ) ) : array(),
			)
		);
		// Only a complete promotion may mark the question answered.
		$answered = true;
		if ( ! is_wp_error( $result ) && ! empty( $_POST['mark_answered'] ) ) {
			$answered = false !== APFARE_Questions_Table::update( (int) $question->id, array( 'status' => 'answered' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$url = admin_url( 'admin.php?page=apfare&tab=questions&question=' . (int) $question->id );
		if ( is_wp_error( $result ) ) {
			$args = array(
				'apfare_msg'    => 'promote_failed',
				'apfare_detail' => rawurlencode( wp_strip_all_tags( $result->get_error_message() ) ),
			);
		} else {
			$args = array(
				'apfare_msg'   => $answered ? 'promoted' : 'promoted_not_answered',
				'apfare_count' => count( $result['attached'] ),
			);
		}
		wp_safe_redirect( add_query_arg( $args, $url ) );
		exit;
	}
}
