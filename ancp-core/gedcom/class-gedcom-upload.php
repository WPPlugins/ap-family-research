<?php
/**
 * ANCP Core - GEDCOM upload acceptance
 *
 * Every suite plugin that imports a GEDCOM moves the upload through
 * wp_handle_upload(), which runs wp_check_filetype_and_ext(). That check asks
 * PHP's fileinfo what the file really is and refuses any text file whose
 * reading is not exactly the type the caller declared. Newer libmagic builds
 * (measured: PHP 8.5.7) read a GEDCOM as `text/vnd.familysearch.gedcom`, older
 * ones (PHP 8.1-8.3, measured) as `text/plain`, and some files read as
 * `application/octet-stream`. No single declared type passes on every server,
 * so a fixed `'ged' => 'text/plain'` refused EVERY GEDCOM on newer PHP with
 * "Sorry, you are not allowed to upload this file type." (support ticket,
 * 3 October 2026).
 *
 * The fix judges the file by its CONTENT instead of by fileinfo's label: a
 * .ged/.gedcom upload WordPress refused is accepted only when its opening
 * line is the GEDCOM header record `0 HEAD`. It never refuses anything
 * WordPress accepted, and it is scoped to the one wp_handle_upload() call.
 *
 * @package AncestorPress\Core
 * @since   0.24.4
 */

namespace AncestorPress\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GEDCOM upload handling shared by every importing plugin.
 *
 * Usage: Gedcom_Upload::handle_upload( $_FILES['gedcom_file'], $overrides )
 * in place of wp_handle_upload(). Same arguments, same return shape.
 *
 * @since 0.24.4
 */
class Gedcom_Upload {

	/**
	 * Extensions treated as GEDCOM.
	 *
	 * @since 0.24.4
	 * @var string[]
	 */
	const EXTENSIONS = array( 'ged', 'gedcom' );

	/**
	 * How many opening bytes are read to find the header.
	 *
	 * @since 0.24.4
	 * @var int
	 */
	const SNIFF_BYTES = 1024;

	/**
	 * Move an uploaded GEDCOM with wp_handle_upload(), accepting it on its
	 * content whatever fileinfo calls it.
	 *
	 * The filter is added for this call only and removed in `finally`, so it
	 * can never widen any other upload on the site.
	 *
	 * @since  0.24.4
	 * @param  array $file      The $_FILES entry.
	 * @param  array $overrides wp_handle_upload() overrides.
	 * @return array wp_handle_upload()'s result: 'file'/'url'/'type' or 'error'.
	 */
	public static function handle_upload( $file, $overrides = array() ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'filter_filetype' ), 10, 3 );
		try {
			return wp_handle_upload( $file, $overrides );
		} finally {
			remove_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'filter_filetype' ), 10 );
		}
	}

	/**
	 * Accept a GEDCOM that WordPress's fileinfo check refused.
	 *
	 * Hooked on `wp_check_filetype_and_ext` by handle_upload() only.
	 *
	 * @since  0.24.4
	 * @param  array  $data     { ext, type, proper_filename } as WordPress decided.
	 * @param  string $file     Full path to the uploaded temp file.
	 * @param  string $filename The name the file was uploaded under.
	 * @return array
	 */
	public static function filter_filetype( $data, $file, $filename ) {
		// Only ever ADD acceptance: anything WordPress already passed stands.
		if ( ! empty( $data['ext'] ) && ! empty( $data['type'] ) ) {
			return $data;
		}

		$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, self::EXTENSIONS, true ) ) {
			return $data;
		}

		if ( ! self::looks_like_gedcom( $file ) ) {
			return $data;
		}

		return array(
			'ext'             => $ext,
			'type'            => 'text/plain',
			'proper_filename' => false,
		);
	}

	/**
	 * Whether a file's opening bytes are a GEDCOM header record.
	 *
	 * Accepts a UTF-8 byte-order mark and UTF-16 in either byte order (both
	 * permitted by GEDCOM 5.5.1), and leading whitespace. Fails closed: an
	 * unreadable file, or one carrying a PHP open tag anywhere in the block
	 * read, is not a GEDCOM.
	 *
	 * @since  0.24.4
	 * @param  string $path Path to the file.
	 * @return bool
	 */
	public static function looks_like_gedcom( $path ) {
		if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- A local upload temp file, not a URL; only the opening block is needed.
		$head = (string) file_get_contents( $path, false, null, 0, self::SNIFF_BYTES );
		if ( '' === $head ) {
			return false;
		}

		if ( 0 === strncmp( $head, "\xFF\xFE", 2 ) || 0 === strncmp( $head, "\xFE\xFF", 2 ) ) {
			$from = ( "\xFF\xFE" === substr( $head, 0, 2 ) ) ? 'UTF-16LE' : 'UTF-16BE';
			$body = substr( $head, 2 );
			$body = substr( $body, 0, strlen( $body ) - ( strlen( $body ) % 2 ) );
			$head = function_exists( 'mb_convert_encoding' ) ? (string) mb_convert_encoding( $body, 'UTF-8', $from ) : '';
		} elseif ( 0 === strncmp( $head, "\xEF\xBB\xBF", 3 ) ) {
			$head = substr( $head, 3 );
		}

		if ( false !== stripos( $head, '<?php' ) || false !== strpos( $head, '<?=' ) ) {
			return false;
		}

		return 1 === preg_match( '/\A\s*0[ \t]+HEAD\b/i', $head );
	}
}
