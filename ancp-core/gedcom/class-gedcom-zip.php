<?php
/**
 * ANCP Core - GEDCOM archive (zip / GEDZIP) extraction
 *
 * Accepts a .zip or GEDCOM 7 .gdz archive containing a GEDCOM file alongside
 * its media folder, extracts it safely to a protected directory, and reports
 * where the GEDCOM file and the media live. The importer then resolves each
 * media reference against the extracted folder (see Gedcom_Importer).
 *
 * Shared by every importing suite plugin, so the archive handling and its
 * security live in ONE place.
 *
 * @package AncestorPress\Core
 * @since   0.25.0
 */

namespace AncestorPress\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe extraction of a GEDCOM-plus-media archive.
 *
 * @since 0.25.0
 */
class Gedcom_Zip {

	/**
	 * Archive extensions accepted. .gdz is the GEDCOM 7 GEDZIP container.
	 *
	 * @since 0.25.0
	 * @var string[]
	 */
	const EXTENSIONS = array( 'zip', 'gdz' );

	/**
	 * Hard ceilings, to refuse a zip bomb before extracting anything.
	 *
	 * @since 0.25.0
	 */
	const MAX_ENTRIES     = 10000;             // Number of files in the archive.
	const MAX_TOTAL_BYTES = 1073741824;        // 1 GiB uncompressed in total.

	/**
	 * Is this upload name an archive we handle?
	 *
	 * @since  0.25.0
	 * @param  string $filename File name (not a path).
	 * @return bool
	 */
	public static function is_archive( $filename ) {
		$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		return in_array( $ext, self::EXTENSIONS, true );
	}

	/**
	 * Move an uploaded .zip/.gdz archive with wp_handle_upload(), accepting it
	 * on its content (the ZIP local-file signature) whatever fileinfo calls it.
	 *
	 * .gdz is unknown to WordPress's default mime map and newer libmagic reads
	 * some zips as application/octet-stream, so - exactly as Gedcom_Upload does
	 * for .ged - the file is judged by its opening bytes. The filter is added
	 * for this call only and removed in `finally`.
	 *
	 * @since  0.25.0
	 * @param  array $file      The $_FILES entry.
	 * @param  array $overrides wp_handle_upload() overrides.
	 * @return array wp_handle_upload()'s result.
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
	 * Accept an archive whose fileinfo check WordPress refused, on content.
	 *
	 * Hooked on `wp_check_filetype_and_ext` by handle_upload() only.
	 *
	 * @since  0.25.0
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
		if ( ! in_array( $ext, self::EXTENSIONS, true ) || ! self::looks_like_zip( $file ) ) {
			return $data;
		}
		return array(
			'ext'             => $ext,
			'type'            => 'application/zip',
			'proper_filename' => false,
		);
	}

	/**
	 * Whether a file begins with the ZIP local-file-header signature.
	 * Fails closed on an unreadable file. (Empty-archive and spanned-archive
	 * signatures are not accepted: an import archive always has entries.)
	 *
	 * @since  0.25.0
	 * @param  string $path Path to the file.
	 * @return bool
	 */
	public static function looks_like_zip( $path ) {
		if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- A local upload temp file, not a URL; only the 4-byte signature is needed.
		$head = (string) file_get_contents( $path, false, null, 0, 4 );
		return "PK\x03\x04" === $head;
	}

	/**
	 * Extract an archive into a unique sub-directory of $dest_base.
	 *
	 * Security:
	 *  - Rejects the whole archive if its uncompressed size or entry count
	 *    exceeds the ceilings above (zip bomb).
	 *  - Refuses any entry whose path escapes the destination (zip-slip):
	 *    absolute paths, drive letters and any `..` traversal are rejected,
	 *    and the resolved target must stay inside the extraction root.
	 *  - Directory entries create folders; everything else is written as a
	 *    plain file. No symlinks are followed (ZipArchive writes plain files).
	 *
	 * @since  0.25.0
	 * @param  string $zip_path  Absolute path to the uploaded archive.
	 * @param  string $dest_base Absolute path to a protected directory to
	 *                           extract beneath (e.g. the plugin's import dir).
	 * @return array|\WP_Error   On success: [ 'ged_path' => string,
	 *                           'base_dir' => string ]. base_dir is the
	 *                           extraction root (delete it with cleanup()).
	 */
	public static function extract( $zip_path, $dest_base ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new \WP_Error(
				'apft_no_zip',
				'This site cannot open zip archives (the PHP zip extension is not available). Please upload a plain GEDCOM (.ged) file instead, or ask your host to enable the PHP zip extension.'
			);
		}
		if ( ! file_exists( $zip_path ) ) {
			return new \WP_Error( 'apft_zip_missing', 'The uploaded archive could not be found.' );
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return new \WP_Error( 'apft_zip_open', 'The uploaded file is not a valid zip archive.' );
		}

		// Reject a zip bomb before writing a single byte.
		if ( $zip->numFiles > self::MAX_ENTRIES ) {
			$zip->close();
			return new \WP_Error( 'apft_zip_too_many', 'The archive contains too many files to import.' );
		}
		$total = 0;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$stat = $zip->statIndex( $i );
			if ( false !== $stat && isset( $stat['size'] ) ) {
				$total += (int) $stat['size'];
				if ( $total > self::MAX_TOTAL_BYTES ) {
					$zip->close();
					return new \WP_Error( 'apft_zip_too_big', 'The archive is too large to import.' );
				}
			}
		}

		// Unique extraction root inside the (protected) destination base.
		$root = trailingslashit( $dest_base ) . 'gz-' . wp_generate_password( 12, false, false );
		if ( ! wp_mkdir_p( $root ) ) {
			$zip->close();
			return new \WP_Error( 'apft_zip_mkdir', 'Could not create a working directory for the import.' );
		}
		$root_real = self::realish( $root );

		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = $zip->getNameIndex( $i );
			if ( false === $name || '' === $name ) {
				continue;
			}
			$rel = self::safe_relative_path( $name );
			if ( null === $rel ) {
				// Zip-slip / unsafe entry: skip it, never abort the whole import.
				continue;
			}
			$target = trailingslashit( $root ) . $rel;

			// Directory entry.
			if ( '/' === substr( $name, -1 ) ) {
				wp_mkdir_p( $target );
				continue;
			}

			// Confirm the target stays within the extraction root.
			$parent = dirname( $target );
			if ( ! wp_mkdir_p( $parent ) ) {
				continue;
			}
			if ( 0 !== strpos( self::realish( $parent ), $root_real ) ) {
				continue; // Escapes the root - refuse.
			}

			$stream = $zip->getStream( $name );
			if ( ! $stream ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing extracted bytes to a local protected working dir; WP_Filesystem offers no stream copy here.
			$out = @fopen( $target, 'wb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( $out ) {
				stream_copy_to_stream( $stream, $out );
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- matches the stream opened above.
			}
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- matches the stream opened above.
		}
		$zip->close();

		$ged = self::find_gedcom( $root );
		if ( '' === $ged ) {
			self::cleanup( $root );
			return new \WP_Error(
				'apft_zip_no_ged',
				'No GEDCOM (.ged) file was found inside the archive.'
			);
		}

		return array(
			'ged_path' => $ged,
			'base_dir' => $root,
		);
	}

	/**
	 * Turn a zip entry name into a safe relative path, or null if unsafe.
	 *
	 * Rejects absolute paths, Windows drive letters, and any `..` segment.
	 *
	 * @since  0.25.0
	 * @param  string $name Raw entry name from the archive.
	 * @return string|null  Normalised relative path (forward slashes), or null.
	 */
	private static function safe_relative_path( $name ) {
		$name = str_replace( '\\', '/', (string) $name );
		if ( '' === $name ) {
			return null;
		}
		// Absolute path or drive letter.
		if ( '/' === $name[0] || (bool) preg_match( '#^[A-Za-z]:#', $name ) ) {
			return null;
		}
		$parts = array();
		foreach ( explode( '/', $name ) as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				return null; // Traversal - refuse the entry entirely.
			}
			$parts[] = $seg;
		}
		if ( empty( $parts ) ) {
			return null;
		}
		return implode( '/', $parts );
	}

	/**
	 * Find the GEDCOM file inside an extracted tree (shallowest match wins).
	 *
	 * @since  0.25.0
	 * @param  string $dir Extraction root.
	 * @return string      Absolute path, or '' if none.
	 */
	private static function find_gedcom( $dir ) {
		$best       = '';
		$best_depth = PHP_INT_MAX;
		$it         = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $it as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$ext = strtolower( $file->getExtension() );
			if ( 'ged' === $ext || 'gedcom' === $ext ) {
				$depth = substr_count( str_replace( '\\', '/', $file->getPathname() ), '/' );
				if ( $depth < $best_depth ) {
					$best       = $file->getPathname();
					$best_depth = $depth;
				}
			}
		}
		return $best;
	}

	/**
	 * Build a basename => absolute-path index of files under a directory,
	 * for resolving GEDCOM media references by filename. Keys are lower-cased
	 * basenames; a later duplicate basename does not overwrite an earlier one.
	 *
	 * @since  0.25.0
	 * @param  string $dir Directory to index.
	 * @return array       [ lowercase-basename => absolute path ].
	 */
	public static function index_files( $dir ) {
		$index = array();
		if ( '' === (string) $dir || ! is_dir( $dir ) ) {
			return $index;
		}
		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $it as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$key = strtolower( $file->getFilename() );
			if ( ! isset( $index[ $key ] ) ) {
				$index[ $key ] = $file->getPathname();
			}
		}
		return $index;
	}

	/**
	 * Recursively delete an extraction directory.
	 *
	 * @since  0.25.0
	 * @param  string $dir Directory to remove.
	 * @return void
	 */
	public static function cleanup( $dir ) {
		$dir = (string) $dir;
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}
		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $file ) {
			if ( $file->isDir() ) {
				@rmdir( $file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $file->getPathname() );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Resolve a path as far as the filesystem allows, with forward slashes.
	 * Falls back to a normalised form when realpath() cannot resolve (the
	 * target may not exist yet). Used only for the within-root containment
	 * check, never trusted on its own - every entry is also `..`-screened.
	 *
	 * @since  0.25.0
	 * @param  string $path Path to resolve.
	 * @return string
	 */
	private static function realish( $path ) {
		$real = realpath( $path );
		if ( false === $real ) {
			$real = $path;
		}
		return trailingslashit( str_replace( '\\', '/', $real ) );
	}
}
