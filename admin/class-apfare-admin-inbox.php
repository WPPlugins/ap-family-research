<?php
/**
 * AP Family Research - Inbox (capture + triage).
 *
 * The capture station: quick capture (mobile-first camera/photo button),
 * bulk upload, the untriaged inbox list, and triage (file / discard).
 * Capture requires ZERO metadata - the only mandatory input anywhere on
 * this screen is the file itself. Filing is one click; every enrichment
 * field is optional (value before discipline, build brief Section 7).
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inbox screen and handlers.
 *
 * @since 0.1.0
 */
class APFARE_Admin_Inbox {

	/**
	 * Inbox items per page.
	 *
	 * @var int
	 */
	const PER_PAGE = 30;

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Inbox tab.
	 *
	 * @return void
	 */
	public static function render() {
		$gedcom = APFARE_Dataset::GEDCOM;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging parameter.
		$page  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$total = APFARE_Artefacts_Table::count_by_tree( $gedcom, 'inbox' );
		$items = APFARE_Artefacts_Table::get_by_tree(
			$gedcom,
			array(
				'triage_status' => 'inbox',
				'per_page'      => self::PER_PAGE,
				'page'          => $page,
			)
		);
		$filed = APFARE_Artefacts_Table::count_by_tree( $gedcom, 'filed' );
		?>
		<div class="apfare-capture-row">
			<div class="apfare-card apfare-quick-capture">
				<h2><?php esc_html_e( 'Quick capture', 'ap-family-research' ); ?></h2>
				<p><?php esc_html_e( 'A photo straight from your phone is a complete capture - no title, no type, nothing else needed. Everything lands in the inbox below, to sort out whenever (or never).', 'ap-family-research' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<?php wp_nonce_field( 'apfare_capture' ); ?>
					<input type="hidden" name="action" value="apfare_capture" />
					<input type="hidden" name="capture_source" value="mobile" />
					<label class="apfare-capture-button">
						<input type="file" name="apfare_files[]" accept="image/*" capture="environment"
							onchange="if(this.files.length){this.form.submit();}" />
						<span class="dashicons dashicons-camera" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Take or choose a photo', 'ap-family-research' ); ?></span>
					</label>
					<noscript><button type="submit" class="button button-primary"><?php esc_html_e( 'Capture', 'ap-family-research' ); ?></button></noscript>
				</form>
			</div>

			<div class="apfare-card apfare-bulk-capture">
				<h2><?php esc_html_e( 'Upload scans and files', 'ap-family-research' ); ?></h2>
				<p><?php esc_html_e( 'Select one file or many (images, PDFs, documents). Each file becomes its own inbox item unless you group them.', 'ap-family-research' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<?php wp_nonce_field( 'apfare_capture' ); ?>
					<input type="hidden" name="action" value="apfare_capture" />
					<input type="hidden" name="capture_source" value="upload" />
					<p><input type="file" name="apfare_files[]" multiple /></p>
					<p>
						<label>
							<input type="checkbox" name="group_as_one" value="1" />
							<?php esc_html_e( 'These files are ONE item (e.g. the front and back of the same photo or certificate)', 'ap-family-research' ); ?>
						</label>
					</p>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add to inbox', 'ap-family-research' ); ?></button></p>
				</form>
			</div>
		</div>

		<h2 class="apfare-inbox-heading">
			<?php
			printf(
				/* translators: %d: number of untriaged inbox items. */
				esc_html__( 'Inbox (%d to sort)', 'ap-family-research' ),
				(int) $total
			);
			?>
			<span class="apfare-inbox-filed-count">
			<?php
			printf(
				/* translators: %d: number of filed artefacts. */
				esc_html__( '%d filed so far', 'ap-family-research' ),
				(int) $filed
			);
			?>
			</span>
		</h2>

		<?php if ( empty( $items ) ) : ?>
			<div class="apfare-card"><p><?php esc_html_e( 'Nothing waiting. Capture something above - a phone photo of a certificate is the perfect first item.', 'ap-family-research' ); ?></p></div>
		<?php else : ?>
			<ul class="apfare-inbox-list">
				<?php foreach ( $items as $item ) : ?>
					<?php self::render_item( $item ); ?>
				<?php endforeach; ?>
			</ul>
			<?php self::render_pagination( $total, $page ); ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render one inbox item card with its triage form.
	 *
	 * @param  object $item Artefact row.
	 * @return void
	 */
	private static function render_item( $item ) {
		$attachments = APFARE_Artefacts_Table::attachments( $item );
		$title       = null !== $item->title && '' !== $item->title
			? $item->title
			/* translators: %s: capture date. */
			: sprintf( __( 'Untitled - %s', 'ap-family-research' ), mysql2date( get_option( 'date_format' ), $item->created_at ) );
		?>
		<li class="apfare-inbox-item apfare-card">
			<div class="apfare-item-thumb">
				<?php if ( ! empty( $attachments ) && wp_attachment_is_image( $attachments[0] ) ) : ?>
					<a href="<?php echo esc_url( (string) wp_get_attachment_url( $attachments[0] ) ); ?>" target="_blank" rel="noopener">
						<?php echo wp_get_attachment_image( $attachments[0], array( 120, 120 ) ); ?>
					</a>
				<?php elseif ( ! empty( $attachments ) ) : ?>
					<a class="apfare-item-fileicon" href="<?php echo esc_url( (string) wp_get_attachment_url( $attachments[0] ) ); ?>" target="_blank" rel="noopener">
						<span class="dashicons dashicons-media-default" aria-hidden="true"></span>
					</a>
				<?php else : ?>
					<span class="apfare-item-fileicon"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span></span>
				<?php endif; ?>
				<?php if ( count( $attachments ) > 1 ) : ?>
					<span class="apfare-item-multi">
					<?php
					printf(
						/* translators: %d: number of images/files in this one artefact. */
						esc_html__( '%d images', 'ap-family-research' ),
						count( $attachments )
					);
					?>
					</span>
				<?php endif; ?>
			</div>
			<div class="apfare-item-body">
				<strong><?php echo esc_html( $title ); ?></strong>
				<span class="apfare-item-meta">
					<?php echo esc_html( $item->artefactID ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- core entity-key column convention (spec-00 Section 3). ?> &middot;
					<?php echo esc_html( $item->capture_source ); ?> &middot;
					<?php echo esc_html( mysql2date( get_option( 'date_format' ), $item->created_at ) ); ?>
				</span>
				<form class="apfare-triage-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'apfare_triage_' . $item->id ); ?>
					<input type="hidden" name="action" value="apfare_file_artefact" />
					<input type="hidden" name="artefact" value="<?php echo (int) $item->id; ?>" />
					<input type="text" name="title" value="<?php echo esc_attr( (string) $item->title ); ?>"
						placeholder="<?php esc_attr_e( 'Title (optional)', 'ap-family-research' ); ?>" />
					<select name="artefact_type" aria-label="<?php esc_attr_e( 'Artefact type (optional)', 'ap-family-research' ); ?>">
						<?php foreach ( APFARE_Artefacts_Table::types() as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $item->artefact_type, $slug ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<input type="text" name="tags" value="<?php echo esc_attr( (string) $item->tags ); ?>"
						placeholder="<?php esc_attr_e( 'Tags, comma-separated (optional)', 'ap-family-research' ); ?>" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'File it', 'ap-family-research' ); ?></button>
				</form>
			</div>
			<div class="apfare-item-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
					onsubmit="return confirm('<?php echo esc_js( __( 'Discard this item? Its uploaded file(s) are deleted too.', 'ap-family-research' ) ); ?>');">
					<?php wp_nonce_field( 'apfare_triage_' . $item->id ); ?>
					<input type="hidden" name="action" value="apfare_discard_artefact" />
					<input type="hidden" name="artefact" value="<?php echo (int) $item->id; ?>" />
					<button type="submit" class="button-link-delete button-link"><?php esc_html_e( 'Discard', 'ap-family-research' ); ?></button>
				</form>
			</div>
		</li>
		<?php
	}

	/**
	 * Simple pagination links for the inbox list.
	 *
	 * @param  int $total Total inbox items.
	 * @param  int $page  Current page.
	 * @return void
	 */
	private static function render_pagination( $total, $page ) {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="apfare-pagination">';
		for ( $p = 1; $p <= $pages; $p++ ) {
			$url = admin_url( 'admin.php?page=apfare&tab=inbox&paged=' . $p );
			if ( $p === $page ) {
				echo '<span class="apfare-page-current">' . (int) $p . '</span>';
			} else {
				echo '<a href="' . esc_url( $url ) . '">' . (int) $p . '</a>';
			}
		}
		echo '</div>';
	}

	// ── Handlers (admin-post) ─────────────────────────────────────────────────

	/**
	 * Capture: upload the posted file(s) into the media library (plugin
	 * subdirectory) and create inbox artefact(s).
	 *
	 * @return void
	 */
	public static function handle_capture() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		check_admin_referer( 'apfare_capture' );

		if ( ! isset( $_FILES['apfare_files']['name'] ) || ! is_array( $_FILES['apfare_files']['name'] ) ) {
			self::redirect( 'inbox', 'nothing_uploaded' );
		}

		$source = 'mobile' === ( isset( $_POST['capture_source'] ) ? sanitize_key( wp_unslash( $_POST['capture_source'] ) ) : '' ) ? 'mobile' : 'upload';
		$group  = ! empty( $_POST['group_as_one'] );
		$count  = count( $_FILES['apfare_files']['name'] );
		if ( $count > 1 && 'upload' === $source ) {
			$source = 'bulk';
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_ids = array();
		$errors         = 0;
		add_filter( 'upload_dir', array( 'APFARE_Capture', 'filter_upload_dir' ) );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! isset( $_FILES['apfare_files']['name'][ $i ] ) || '' === $_FILES['apfare_files']['name'][ $i ] ) {
				continue; // An unused file slot.
			}
			// Each file's fields are sanitised as they are read: the name and type
			// as text, error and size as integers, and the temporary path as text,
			// used only if PHP confirms it is this request's upload. Then
			// media_handle_upload() checks the file against the site's allowed
			// types as usual.
			$name  = is_string( $_FILES['apfare_files']['name'][ $i ] ) ? sanitize_text_field( $_FILES['apfare_files']['name'][ $i ] ) : '';
			$error = isset( $_FILES['apfare_files']['error'][ $i ] ) ? absint( $_FILES['apfare_files']['error'][ $i ] ) : UPLOAD_ERR_NO_FILE;
			$tmp   = isset( $_FILES['apfare_files']['tmp_name'][ $i ] ) && is_string( $_FILES['apfare_files']['tmp_name'][ $i ] ) ? sanitize_text_field( $_FILES['apfare_files']['tmp_name'][ $i ] ) : '';
			if ( '' === $name || UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
				++$errors;
				continue;
			}
			// Re-shape this file into a single $_FILES entry for media_handle_upload().
			$_FILES['apfare_single'] = array(
				'name'     => $name,
				'type'     => isset( $_FILES['apfare_files']['type'][ $i ] ) && is_string( $_FILES['apfare_files']['type'][ $i ] ) ? sanitize_mime_type( $_FILES['apfare_files']['type'][ $i ] ) : '',
				'tmp_name' => $tmp,
				'error'    => $error,
				'size'     => isset( $_FILES['apfare_files']['size'][ $i ] ) ? absint( $_FILES['apfare_files']['size'][ $i ] ) : 0,
			);
			$att_id                  = media_handle_upload( 'apfare_single', 0 );
			if ( is_wp_error( $att_id ) ) {
				++$errors;
				continue;
			}
			$attachment_ids[] = (int) $att_id;
		}
		remove_filter( 'upload_dir', array( 'APFARE_Capture', 'filter_upload_dir' ) );
		unset( $_FILES['apfare_single'] );
		APFARE_Capture::guard_folders( $attachment_ids );

		if ( empty( $attachment_ids ) ) {
			self::redirect( 'inbox', $errors ? 'capture_failed' : 'nothing_uploaded' );
		}

		$created = APFARE_Capture::create_from_attachments(
			$attachment_ids,
			array(
				'group_as_one'   => $group,
				'capture_source' => $source,
			)
		);
		// Uploads whose artefact record could not be saved would otherwise sit
		// in the media library with nothing pointing at them.
		$errors += APFARE_Capture::remove_uncaptured( $attachment_ids, $created );
		if ( empty( $created ) ) {
			self::redirect( 'inbox', 'capture_failed' );
		}

		self::redirect( 'inbox', $errors ? 'captured_with_errors' : 'captured', count( $created ) );
	}

	/**
	 * Triage: file an inbox item (all enrichment fields optional).
	 *
	 * @return void
	 */
	public static function handle_file() {
		$item = self::triage_target();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified in triage_target() above.
		APFARE_Artefacts_Table::update(
			(int) $item->id,
			array(
				'title'         => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'artefact_type' => isset( $_POST['artefact_type'] ) ? sanitize_key( wp_unslash( $_POST['artefact_type'] ) ) : 'other',
				'tags'          => isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '',
				'triage_status' => 'filed',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::redirect( 'inbox', 'filed' );
	}

	/**
	 * Triage: discard an inbox item and its capture-created attachment(s).
	 *
	 * @return void
	 */
	public static function handle_discard() {
		$item   = self::triage_target();
		$result = APFARE_Capture::discard( $item );
		if ( is_wp_error( $result ) ) {
			$msg = 'apfare_discard_files' === $result->get_error_code() ? 'discarded_files_remain' : 'discard_failed';
			self::redirect( 'inbox', $msg, 0, $result->get_error_message() );
		}
		self::redirect( 'inbox', 'discarded' );
	}

	/**
	 * Shared capability + nonce + target-row resolution for triage handlers.
	 *
	 * @return object The artefact row (dies on any failure).
	 */
	private static function triage_target() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ap-family-research' ) );
		}
		$id = isset( $_POST['artefact'] ) ? absint( $_POST['artefact'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line against this id.
		check_admin_referer( 'apfare_triage_' . $id );
		$item = $id ? APFARE_Artefacts_Table::get( $id ) : null;
		if ( ! $item ) {
			wp_die( esc_html__( 'That inbox item no longer exists.', 'ap-family-research' ) );
		}
		return $item;
	}

	/**
	 * Redirect back to a workbench tab with a notice key.
	 *
	 * @param  string $tab    Tab slug.
	 * @param  string $msg    Notice key.
	 * @param  int    $count  Optional count carried with the notice.
	 * @param  string $detail Optional plain-text detail, shown by notices that carry one.
	 * @return void
	 */
	public static function redirect( $tab, $msg, $count = 0, $detail = '' ) {
		$url = admin_url( 'admin.php?page=apfare&tab=' . $tab );
		$url = add_query_arg( 'apfare_msg', $msg, $url );
		if ( $count ) {
			$url = add_query_arg( 'apfare_count', (int) $count, $url );
		}
		if ( '' !== $detail ) {
			$url = add_query_arg( 'apfare_detail', rawurlencode( wp_strip_all_tags( $detail ) ), $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
