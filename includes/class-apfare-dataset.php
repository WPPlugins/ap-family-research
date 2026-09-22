<?php
/**
 * AP Family Research - Workbench dataset.
 *
 * Every apfare_ row carries the core gedcom tenancy key (spec-00 Section 3).
 * The workbench uses ONE site-wide research dataset, created invisibly on
 * first capture - the user is never asked to pick or create a dataset before
 * getting value (zero-friction rule). Linking artefacts and questions to
 * people in a specific TREE dataset is the person-linking/promotion work
 * (packages 2 and 5); this key just scopes the workbench's own rows.
 *
 * @package    APFARE_Family_Research
 * @subpackage APFARE_Family_Research/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dataset helper.
 *
 * @since 0.1.0
 */
class APFARE_Dataset {

	/**
	 * The workbench's dataset key.
	 *
	 * @var string
	 */
	const GEDCOM = 'research';

	/**
	 * Return the workbench dataset key, ensuring the core trees row exists
	 * (same pattern as AP One-Name Studies' ensure_dataset()). Idempotent.
	 *
	 * @return string
	 */
	public static function ensure() {
		if ( class_exists( 'AncestorPress\Core\Trees_Table' ) && ! \AncestorPress\Core\Trees_Table::get_by_gedcom( self::GEDCOM ) ) {
			\AncestorPress\Core\Trees_Table::insert(
				array(
					'gedcom'      => self::GEDCOM,
					'treename'    => __( 'Family Research Workbench', 'ap-family-research' ),
					'description' => __( 'Private research workbench dataset (created by AP Family Research)', 'ap-family-research' ),
				)
			);
		}
		return self::GEDCOM;
	}
}
