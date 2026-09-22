<?php
/**
 * AP Family Research - Deactivator
 *
 * Deactivation is deliberately non-destructive: no tables or options are
 * touched (spec-00 Section 8 - core data is collectively owned; plugin data
 * deletion is governed by the apfare_delete_data_on_uninstall option at
 * UNINSTALL time, see uninstall.php).
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivation routines (deliberately non-destructive).
 *
 * @since 0.1.0
 */
class APFARE_Deactivator {

	/**
	 * Nothing destructive happens here by design.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// This plugin is private by definition (spec-04): no public rewrites,
		// shortcodes or front-end surface exist, so there is nothing to flush.
	}
}
