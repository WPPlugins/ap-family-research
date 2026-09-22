<?php
/**
 * AP Family Research - Artefact store (Work Package 2).
 *
 * The filed library: browse and filter every artefact, open one to enrich
 * it - title, type, tags, the user's comments, the verbatim manual
 * transcription (kept structurally separate from comments - Genealogy
 * Standard #26), the optional Mills analysis dropdowns, and links to people
 * in the tree datasets via apfare_person_links.
 *
 * Every enrichment field is optional and ignorable (value before
 * discipline): an artefact never needs any of this to exist, be found or
 * be linked. People are READ through the core API only; the promotion
 * valve (writing into core) is Work Package 5.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Artefact store screen and handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Artefacts {

	/**
	 * Artefacts per page in the store list.
	 *
	 * @var int
	 */
	const PER_PAGE = 30;

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Artefacts tab: the detail view when an artefact is
	 * selected, otherwise the filterable store list.
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selector; every mutation re-verifies.
		$artefact_id = isset( $_GET['artefact'] ) ? absint( $_GET['artefact'] ) : 0;
		if ( $artefact_id ) {
			$item = APFARE_Artefacts_Table::get( $artefact_id );
			if ( $item ) {
				self::render_detail( $item );
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That artefact no longer exists.', 'ap-family-research' ) . '</p></div>';
		}
		self::render_list();
	}

	/**
	 * The store list with filters (all optional, all combinable).
	 *
	 * @return void
	 */
	private static function render_list() {
		$gedcom = APFARE_Dataset::GEDCOM;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$scope   = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '';
		$filters = array(
			'triage_status' => 'all' === $scope ? '' : 'filed',
			'artefact_type' => isset( $_GET['ftype'] ) ? sanitize_key( wp_unslash( $_GET['ftype'] ) ) : '',
			'search'        => isset( $_GET['fsearch'] ) ? sanitize_text_field( wp_unslash( $_GET['fsearch'] ) ) : '',
			'tag'           => isset( $_GET['ftag'] ) ? sanitize_text_field( wp_unslash( $_GET['ftag'] ) ) : '',
		);
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$all     = isset( $_GET['scope'] ) && 'all' === $_GET['scope'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$filters = array_filter( $filters );
		if ( $all ) {
			unset( $filters['triage_status'] );
		} else {
			$filters['triage_status'] = 'filed';
		}

		$total = APFARE_Artefacts_Table::count_by_tree( $gedcom, $filters );
		$items = APFARE_Artefacts_Table::get_by_tree(
			$gedcom,
			$filters + array(
				'per_page' => self::PER_PAGE,
				'page'     => $page,
			)
		);
		?>
		<form method="get" class="apfare-card apfare-store-filters">
			<input type="hidden" name="page" value="apfare" />
			<input type="hidden" name="tab" value="artefacts" />
			<label>
				<?php esc_html_e( 'Search', 'ap-family-research' ); ?>
				<input type="search" name="fsearch" value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>"
					placeholder="<?php esc_attr_e( 'Title, tags, comments, transcription', 'ap-family-research' ); ?>" />
			</label>
			<label>
				<?php esc_html_e( 'Type', 'ap-family-research' ); ?>
				<select name="ftype">
					<option value=""><?php esc_html_e( 'Any type', 'ap-family-research' ); ?></option>
					<?php foreach ( APFARE_Artefacts_Table::types() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( isset( $filters['artefact_type'] ) ? $filters['artefact_type'] : '', $slug ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<?php esc_html_e( 'Tag', 'ap-family-research' ); ?>
				<input type="text" name="ftag" value="<?php echo esc_attr( isset( $filters['tag'] ) ? $filters['tag'] : '' ); ?>" />
			</label>
			<label>
				<input type="checkbox" name="scope" value="all" <?php checked( $all ); ?> />
				<?php esc_html_e( 'Include unfiled inbox items', 'ap-family-research' ); ?>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'ap-family-research' ); ?></button>
		</form>

		<h2 class="apfare-inbox-heading">
			<?php
			printf(
				/* translators: %d: number of artefacts matching the filters. */
				esc_html__( 'Artefact store (%d)', 'ap-family-research' ),
				(int) $total
			);
			?>
		</h2>

		<?php if ( empty( $items ) ) : ?>
			<div class="apfare-card"><p><?php esc_html_e( 'Nothing here yet (or nothing matches the filters). Capture things on the Inbox tab and file them - or import a spreadsheet.', 'ap-family-research' ); ?></p></div>
			<?php
			return;
		endif;
		?>
		<ul class="apfare-inbox-list">
			<?php foreach ( $items as $item ) : ?>
				<?php self::render_list_item( $item ); ?>
			<?php endforeach; ?>
		</ul>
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
	 * One row in the store list.
	 *
	 * @param  object $item Artefact row.
	 * @return void
	 */
	private static function render_list_item( $item ) {
		$attachments = APFARE_Artefacts_Table::attachments( $item );
		$types       = APFARE_Artefacts_Table::types();
		$title       = null !== $item->title && '' !== $item->title
			? $item->title
			/* translators: %s: capture date. */
			: sprintf( __( 'Untitled - %s', 'ap-family-research' ), mysql2date( get_option( 'date_format' ), $item->created_at ) );
		$open  = admin_url( 'admin.php?page=apfare&tab=artefacts&artefact=' . (int) $item->id );
		$links = APFARE_Person_Links_Table::get_by_artefact( (string) $item->artefactID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		?>
		<li class="apfare-inbox-item apfare-card">
			<div class="apfare-item-thumb">
				<?php if ( ! empty( $attachments ) && wp_attachment_is_image( $attachments[0] ) ) : ?>
					<a href="<?php echo esc_url( $open ); ?>"><?php echo wp_get_attachment_image( $attachments[0], array( 120, 120 ) ); ?></a>
				<?php else : ?>
					<a class="apfare-item-fileicon" href="<?php echo esc_url( $open ); ?>">
						<span class="dashicons <?php echo empty( $attachments ) ? 'dashicons-media-spreadsheet' : 'dashicons-media-default'; ?>" aria-hidden="true"></span>
					</a>
				<?php endif; ?>
			</div>
			<div class="apfare-item-body">
				<strong><a href="<?php echo esc_url( $open ); ?>"><?php echo esc_html( $title ); ?></a></strong>
				<span class="apfare-item-meta">
					<?php echo esc_html( $item->artefactID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?> &middot;
					<?php echo esc_html( isset( $types[ $item->artefact_type ] ) ? $types[ $item->artefact_type ] : $item->artefact_type ); ?> &middot;
					<?php echo esc_html( mysql2date( get_option( 'date_format' ), $item->created_at ) ); ?>
					<?php if ( 'inbox' === $item->triage_status ) : ?>
						&middot; <em><?php esc_html_e( 'still in inbox', 'ap-family-research' ); ?></em>
					<?php endif; ?>
					<?php if ( ! empty( $item->tags ) ) : ?>
						&middot; <?php echo esc_html( $item->tags ); ?>
					<?php endif; ?>
					<?php if ( ! empty( $links ) ) : ?>
						&middot;
						<?php
						printf(
							/* translators: %d: number of linked people. */
							esc_html( _n( '%d linked person', '%d linked people', count( $links ), 'ap-family-research' ) ),
							count( $links )
						);
						?>
					<?php endif; ?>
					<?php if ( ! empty( $item->transcription ) ) : ?>
						&middot; <?php esc_html_e( 'transcribed', 'ap-family-research' ); ?>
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
	 * The artefact detail/enrichment view.
	 *
	 * @param  object $item Artefact row.
	 * @return void
	 */
	private static function render_detail( $item ) {
		$attachments = APFARE_Artefacts_Table::attachments( $item );
		$back        = admin_url( 'admin.php?page=apfare&tab=artefacts' );
		?>
		<p><a href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'Back to the artefact store', 'ap-family-research' ); ?></a></p>

		<div class="apfare-detail-row">
			<div class="apfare-card apfare-detail-media">
				<h2><?php echo esc_html( null !== $item->title && '' !== $item->title ? $item->title : __( 'Untitled artefact', 'ap-family-research' ) ); ?>
					<span class="apfare-item-meta"><?php echo esc_html( $item->artefactID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?></span>
				</h2>
				<?php if ( empty( $attachments ) ) : ?>
					<p class="description"><?php esc_html_e( 'No image or file - this artefact came from a spreadsheet row or was created without one.', 'ap-family-research' ); ?></p>
				<?php else : ?>
					<?php foreach ( $attachments as $att_id ) : ?>
						<p>
						<?php if ( wp_attachment_is_image( $att_id ) ) : ?>
							<a href="<?php echo esc_url( (string) wp_get_attachment_url( $att_id ) ); ?>" target="_blank" rel="noopener">
								<?php echo wp_get_attachment_image( $att_id, 'large' ); ?>
							</a>
						<?php else : ?>
							<a href="<?php echo esc_url( (string) wp_get_attachment_url( $att_id ) ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( basename( (string) get_attached_file( $att_id ) ) ); ?>
							</a>
						<?php endif; ?>
						</p>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>

			<div class="apfare-detail-forms">
				<?php self::render_fields_form( $item ); ?>
				<?php self::render_people_card( $item ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The enrichment form: fields, Mills dropdowns, comments, transcription.
	 *
	 * @param  object $item Artefact row.
	 * @return void
	 */
	private static function render_fields_form( $item ) {
		?>
		<form class="apfare-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'apfare_save_artefact_' . $item->id ); ?>
			<input type="hidden" name="action" value="apfare_save_artefact" />
			<input type="hidden" name="artefact" value="<?php echo (int) $item->id; ?>" />

			<h2><?php esc_html_e( 'Details', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Everything below is optional - fill in what helps you, skip what does not.', 'ap-family-research' ); ?></p>

			<p>
				<label for="apfare-title"><?php esc_html_e( 'Title', 'ap-family-research' ); ?></label><br />
				<input class="regular-text" id="apfare-title" type="text" name="title" value="<?php echo esc_attr( (string) $item->title ); ?>" />
			</p>
			<p>
				<label for="apfare-type"><?php esc_html_e( 'Type', 'ap-family-research' ); ?></label><br />
				<select id="apfare-type" name="artefact_type">
					<?php foreach ( APFARE_Artefacts_Table::types() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $item->artefact_type, $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="apfare-tags"><?php esc_html_e( 'Tags (comma-separated)', 'ap-family-research' ); ?></label><br />
				<input class="regular-text" id="apfare-tags" type="text" name="tags" value="<?php echo esc_attr( (string) $item->tags ); ?>" />
			</p>
			<?php
			/**
			 * Fires after the type and tags fields of the artefact details form.
			 *
			 * @since 1.0.0
			 * @param object $item Artefact row.
			 */
			do_action( 'apfare_artefact_details_fields', $item );
			?>

			<fieldset class="apfare-mills">
				<legend><?php esc_html_e( 'Evidence analysis (optional - leave unset unless it helps)', 'ap-family-research' ); ?></legend>
				<p>
					<label for="apfare-source-class"><?php esc_html_e( 'Source', 'ap-family-research' ); ?></label>
					<select id="apfare-source-class" name="source_class">
						<option value="" <?php selected( (string) $item->source_class, '' ); ?>><?php esc_html_e( 'Not assessed', 'ap-family-research' ); ?></option>
						<option value="original" <?php selected( (string) $item->source_class, 'original' ); ?>><?php esc_html_e( 'Original (the record itself)', 'ap-family-research' ); ?></option>
						<option value="derivative" <?php selected( (string) $item->source_class, 'derivative' ); ?>><?php esc_html_e( 'Derivative (copy, transcript, index)', 'ap-family-research' ); ?></option>
					</select>
				</p>
				<p>
					<label for="apfare-info-class"><?php esc_html_e( 'Information', 'ap-family-research' ); ?></label>
					<select id="apfare-info-class" name="information_class">
						<option value="" <?php selected( (string) $item->information_class, '' ); ?>><?php esc_html_e( 'Not assessed', 'ap-family-research' ); ?></option>
						<option value="primary" <?php selected( (string) $item->information_class, 'primary' ); ?>><?php esc_html_e( 'Primary (informant was there)', 'ap-family-research' ); ?></option>
						<option value="secondary" <?php selected( (string) $item->information_class, 'secondary' ); ?>><?php esc_html_e( 'Secondary (second-hand or later)', 'ap-family-research' ); ?></option>
					</select>
				</p>
			</fieldset>

			<p>
				<label for="apfare-transcription"><strong><?php esc_html_e( 'Transcription - the source\'s own words', 'ap-family-research' ); ?></strong></label><br />
				<span class="description"><?php esc_html_e( 'Type what the document actually says, exactly as written - spelling mistakes and all. Your own thoughts go in the comments box below, never in here.', 'ap-family-research' ); ?></span>
				<textarea class="large-text" id="apfare-transcription" name="transcription" rows="6"><?php echo esc_textarea( (string) $item->transcription ); ?></textarea>
				<?php if ( '' !== (string) $item->transcription_source ) : ?>
					<span class="apfare-provenance">
					<?php
					printf(
						/* translators: 1: how the transcription was made, 2: its status, 3: date. */
						esc_html__( 'Transcribed: %1$s (%2$s), %3$s', 'ap-family-research' ),
						esc_html( $item->transcription_source ),
						esc_html( $item->transcription_status ),
						esc_html( $item->transcription_date ? mysql2date( get_option( 'date_format' ), $item->transcription_date ) : '' )
					);
					?>
					</span>
				<?php endif; ?>
			</p>
			<?php
			/**
			 * Fires after the transcription field of the artefact details form.
			 *
			 * @since 1.0.0
			 * @param object $item Artefact row.
			 */
			do_action( 'apfare_artefact_transcription_fields', $item );
			?>
			<p>
				<label for="apfare-comments"><strong><?php esc_html_e( 'Comments - your own notes', 'ap-family-research' ); ?></strong></label><br />
				<span class="description"><?php esc_html_e( 'Your remarks, doubts and reminders about this item. Kept permanently separate from the transcription.', 'ap-family-research' ); ?></span>
				<textarea class="large-text" id="apfare-comments" name="comments" rows="4"><?php echo esc_textarea( (string) $item->comments ); ?></textarea>
			</p>

			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'ap-family-research' ); ?></button>
				<?php if ( 'inbox' === $item->triage_status ) : ?>
					<label class="apfare-refile">
						<input type="checkbox" name="file_now" value="1" checked="checked" />
						<?php esc_html_e( 'File it out of the inbox on save', 'ap-family-research' ); ?>
					</label>
				<?php endif; ?>
			</p>
		</form>
		<?php
	}

	/**
	 * The linked-people card: existing links + core-people search to add one.
	 *
	 * @param  object $item Artefact row.
	 * @return void
	 */
	private static function render_people_card( $item ) {
		$links = APFARE_Person_Links_Table::get_by_artefact( (string) $item->artefactID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		$trees = array();
		if ( class_exists( 'AncestorPress\Core\Trees_Table' ) ) {
			foreach ( \AncestorPress\Core\Trees_Table::get_all() as $tree ) {
				// The workbench's own dataset and harness/study datasets are not people trees.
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
			<h2><?php esc_html_e( 'Linked people', 'ap-family-research' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Say who this item is about - it becomes findable from those people, and the link is the start of the promotion trail into your tree.', 'ap-family-research' ); ?></p>

			<?php if ( empty( $links ) ) : ?>
				<p><em><?php esc_html_e( 'No links yet.', 'ap-family-research' ); ?></em></p>
			<?php else : ?>
				<ul class="apfare-person-links">
					<?php foreach ( $links as $link ) : ?>
						<li>
							<?php echo esc_html( APFARE_Person_Links_Table::person_label( $link ) ); ?>
								<?php
								/**
								 * Fires inside each linked-person row, before its Unlink control.
								 *
								 * @since 1.0.0
								 * @param object $link Person link row.
								 * @param object $item Artefact row.
								 */
								do_action( 'apfare_person_link_row', $link, $item );
								?>
							<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'apfare_person_link_' . $link->id ); ?>
								<input type="hidden" name="action" value="apfare_unlink_person" />
								<input type="hidden" name="link" value="<?php echo (int) $link->id; ?>" />
								<input type="hidden" name="artefact" value="<?php echo (int) $item->id; ?>" />
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Unlink', 'ap-family-research' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( empty( $trees ) ) : ?>
				<p class="description"><?php esc_html_e( 'No tree datasets found yet. Once AP Family Trees (or another suite plugin) holds people, you can link them here.', 'ap-family-research' ); ?></p>
			<?php else : ?>
				<h3><?php esc_html_e( 'Add a link', 'ap-family-research' ); ?></h3>
				<form method="get" class="apfare-person-search">
					<input type="hidden" name="page" value="apfare" />
					<input type="hidden" name="tab" value="artefacts" />
					<input type="hidden" name="artefact" value="<?php echo (int) $item->id; ?>" />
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
					<?php $results = \AncestorPress\Core\People_Table::search_by_name( $ptree, $psearch, 20 ); ?>
					<?php if ( empty( $results ) ) : ?>
						<p><em><?php esc_html_e( 'No people match that search in the chosen tree.', 'ap-family-research' ); ?></em></p>
					<?php else : ?>
						<ul class="apfare-person-results">
							<?php foreach ( $results as $person ) : ?>
								<li>
									<?php
									$name = trim( trim( (string) $person->firstname ) . ' ' . trim( (string) $person->lastname ) );
									echo esc_html( ( '' !== $name ? $name : $person->personID ) . ' [' . $person->personID . ']' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
									?>
									<form class="apfare-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php wp_nonce_field( 'apfare_link_person_' . $item->id ); ?>
										<input type="hidden" name="action" value="apfare_link_person" />
										<input type="hidden" name="artefact" value="<?php echo (int) $item->id; ?>" />
										<input type="hidden" name="ptree" value="<?php echo esc_attr( $ptree ); ?>" />
										<input type="hidden" name="person" value="<?php echo esc_attr( $person->personID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention. ?>" />
										<button type="submit" class="button button-small"><?php esc_html_e( 'Link', 'ap-family-research' ); ?></button>
									</form>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>
			<?php
			/**
			 * Fires at the end of the linked-people card.
			 *
			 * @since 1.0.0
			 * @param object $item Artefact row.
			 */
			do_action( 'apfare_artefact_people_card', $item );
			?>
		</div>
		<?php
	}

	// ── Handlers (admin-post) ─────────────────────────────────────────────────

	/**
	 * Save the enrichment form. The transcription goes through
	 * set_transcription() (verbatim, provenance-stamped); everything else
	 * through the whitelisted update(). The two never touch each other.
	 *
	 * @return void
	 */
	public static function handle_save() {
		$item = self::target( 'apfare_save_artefact_' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in target() above.
		$fields = array(
			'title'             => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'artefact_type'     => isset( $_POST['artefact_type'] ) ? sanitize_key( wp_unslash( $_POST['artefact_type'] ) ) : 'other',
			'tags'              => isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '',
			'comments'          => isset( $_POST['comments'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comments'] ) ) : '',
			'source_class'      => isset( $_POST['source_class'] ) ? sanitize_key( wp_unslash( $_POST['source_class'] ) ) : '',
			'information_class' => isset( $_POST['information_class'] ) ? sanitize_key( wp_unslash( $_POST['information_class'] ) ) : '',
		);
		if ( ! empty( $_POST['file_now'] ) ) {
			$fields['triage_status'] = 'filed';
		}
		APFARE_Artefacts_Table::update( (int) $item->id, $fields );

		// The transcript is stored VERBATIM (as-recorded discipline), so it goes
		// through sanitize_transcription() rather than sanitize_textarea_field(),
		// which would silently alter the source's content (tag-like text such as
		// "<sic>", percent sequences, spacing). It is escaped on output
		// (esc_textarea) and written through a prepared update.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by APFARE_Artefacts_Table::sanitize_transcription(), see comment above.
		$transcription = isset( $_POST['transcription'] ) ? APFARE_Artefacts_Table::sanitize_transcription( wp_unslash( $_POST['transcription'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		APFARE_Artefacts_Table::set_transcription( (int) $item->id, $transcription );

		self::back_to( (int) $item->id, 'saved' );
	}

	/**
	 * Link a core person to an artefact (a user action - confirmed).
	 *
	 * @return void
	 */
	public static function handle_link_person() {
		$item = self::target( 'apfare_link_person_' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in target() above.
		$ptree  = isset( $_POST['ptree'] ) ? sanitize_text_field( wp_unslash( $_POST['ptree'] ) ) : '';
		$person = isset( $_POST['person'] ) ? sanitize_text_field( wp_unslash( $_POST['person'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// The person must exist in that tree (read through the core API).
		if ( '' === $ptree || '' === $person || ! class_exists( 'AncestorPress\Core\People_Table' ) || ! \AncestorPress\Core\People_Table::get_by_ref( $ptree, $person ) ) {
			self::back_to( (int) $item->id, 'error' );
		}
		APFARE_Person_Links_Table::link( (string) $item->artefactID, $ptree, $person, 'confirmed' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention.
		self::back_to( (int) $item->id, 'linked' );
	}

	/**
	 * Remove a person link.
	 *
	 * @return void
	 */
	public static function handle_unlink_person() {
		list( $artefact_row_id, $link ) = self::link_target();
		APFARE_Person_Links_Table::delete( (int) $link->id );
		self::back_to( $artefact_row_id, 'unlinked' );
	}

	// ── Shared handler plumbing ───────────────────────────────────────────────

	/**
	 * Capability + nonce + artefact-row resolution for artefact handlers.
	 *
	 * @param  string $nonce_prefix Nonce action prefix (row id appended).
	 * @return object The artefact row (dies on any failure).
	 */
	private static function target( $nonce_prefix ) {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$id = isset( $_POST['artefact'] ) ? absint( $_POST['artefact'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( $nonce_prefix . $id );
		$item = $id ? APFARE_Artefacts_Table::get( $id ) : null;
		if ( ! $item ) {
			wp_die( esc_html__( 'That artefact no longer exists.', 'ap-family-research' ) );
		}
		return $item;
	}

	/**
	 * Capability + nonce + link-row resolution for link handlers.
	 *
	 * @return array { 0: artefact row id (int), 1: link row (object) }.
	 */
	private static function link_target() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$link_id = isset( $_POST['link'] ) ? absint( $_POST['link'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_person_link_' . $link_id );
		$link = $link_id ? APFARE_Person_Links_Table::get( $link_id ) : null;
		if ( ! $link ) {
			wp_die( esc_html__( 'That link no longer exists.', 'ap-family-research' ) );
		}
		$artefact_row_id = isset( $_POST['artefact'] ) ? absint( $_POST['artefact'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		return array( $artefact_row_id, $link );
	}

	/**
	 * Redirect back to an artefact detail view with a notice.
	 *
	 * @param  int    $artefact_row_id Artefact row id (0 = the store list).
	 * @param  string $msg             Notice key.
	 * @return void
	 */
	private static function back_to( $artefact_row_id, $msg ) {
		$url = admin_url( 'admin.php?page=apfare&tab=artefacts' );
		if ( $artefact_row_id ) {
			$url = add_query_arg( 'artefact', (int) $artefact_row_id, $url );
		}
		wp_safe_redirect( add_query_arg( 'apfare_msg', $msg, $url ) );
		exit;
	}
}
