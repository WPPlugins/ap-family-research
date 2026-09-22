<?php
/**
 * AP Family Research - keeps captured files out of what WordPress lists.
 *
 * Captured files are ordinary WordPress uploads in their own folder
 * (uploads/ap-family-research/). Left alone, WordPress lists them to anyone
 * through the REST API media endpoint, can serve attachment pages for them, and
 * shows them in the media library to every user who can upload. This class
 * withholds them from all of those for anyone who cannot manage the plugin.
 *
 * It adds no output anywhere; it only removes these files from what WordPress
 * already exposes (private by definition, spec-04 Section 1). A file's direct
 * URL still opens, as for any upload.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Research file privacy.
 *
 * @since 1.0.0
 */
class APFARE_Media_Privacy {

	/**
	 * Whether an attachment is a file captured into the workbench.
	 *
	 * @param  int|WP_Post $attachment Attachment ID or post.
	 * @return bool
	 */
	public static function is_research_file( $attachment ) {
		$id = $attachment instanceof WP_Post ? (int) $attachment->ID : (int) $attachment;
		if ( $id <= 0 ) {
			return false;
		}
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		return 0 === strpos( $file, APFARE_Capture::UPLOAD_SUBDIR . '/' );
	}

	/**
	 * Leave research files out of REST API media listings. Hooked on
	 * `rest_attachment_query`.
	 *
	 * @param  array $args WP_Query arguments.
	 * @return array
	 */
	public static function filter_rest_query( $args ) {
		return self::can_see() ? $args : self::exclude( $args );
	}

	/**
	 * Answer a REST API request for one research file (or any of its sub-routes)
	 * as not found, before the controller runs. Hooked on
	 * `rest_request_before_callbacks`.
	 *
	 * @param  mixed           $response Result so far (a WP_Error short-circuits).
	 * @param  array           $handler  Route handler.
	 * @param  WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public static function filter_rest_request( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || ! $request instanceof WP_REST_Request || self::can_see() ) {
			return $response;
		}
		if ( ! preg_match( '#^/wp/v2/media/(\d+)#', (string) $request->get_route(), $matches ) ) {
			return $response;
		}
		if ( ! self::is_research_file( (int) $matches[1] ) ) {
			return $response;
		}
		return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'ap-family-research' ), array( 'status' => 404 ) );
	}

	/**
	 * Leave research files out of the media library grid. Hooked on
	 * `ajax_query_attachments_args`.
	 *
	 * @param  array $query WP_Query arguments.
	 * @return array
	 */
	public static function filter_media_grid( $query ) {
		return self::can_see() ? $query : self::exclude( $query );
	}

	/**
	 * Leave research files out of the media library list view. Hooked on
	 * `pre_get_posts`.
	 *
	 * @param  WP_Query $query The query about to run.
	 * @return void
	 */
	public static function filter_media_list( $query ) {
		if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() || 'attachment' !== $query->get( 'post_type' ) || self::can_see() ) {
			return;
		}
		$args = self::exclude( array( 'meta_query' => $query->get( 'meta_query' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- keeps research files out of the media library for users who cannot manage the plugin.
		$query->set( 'meta_query', $args['meta_query'] );
	}

	/**
	 * Treat a research file's attachment page as not found. Hooked on
	 * `template_redirect` at priority 0, before WordPress's canonical redirect
	 * could send the visitor on to the file itself. The canonical redirect is
	 * then removed for this request, because on a 404 it would forward an
	 * ?attachment_id= request to the attachment's permalink instead.
	 *
	 * @return void
	 */
	public static function block_attachment_page() {
		if ( ! is_attachment() || self::can_see() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! self::is_research_file( $post ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	/**
	 * Whether the current user may see research files.
	 *
	 * @return bool
	 */
	private static function can_see() {
		return current_user_can( APFARE_Admin::CAP );
	}

	/**
	 * Add the clause that leaves research files out of an attachment query.
	 *
	 * @param  array $query_args WP_Query arguments.
	 * @return array
	 */
	private static function exclude( $query_args ) {
		$query_args = (array) $query_args;
		$clause     = array(
			'key'     => '_wp_attached_file',
			'value'   => APFARE_Capture::UPLOAD_SUBDIR . '/',
			'compare' => 'NOT LIKE',
		);
		$existing   = isset( $query_args['meta_query'] ) && is_array( $query_args['meta_query'] ) && ! empty( $query_args['meta_query'] ) ? $query_args['meta_query'] : null;
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- keeps research files out of attachment listings for users who cannot manage the plugin.
		$query_args['meta_query'] = null === $existing
			? array( $clause )
			: array(
				'relation' => 'AND',
				$clause,
				$existing,
			);
		return $query_args;
	}
}
