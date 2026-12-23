<?php
/**
 * ANCP Core - people search helper.
 *
 * Member search by name within a tree, used by AP Family Trees' search
 * widget/block/shortcode. Exposed as a static method on the core data layer
 * (the suite convention - no global functions in the shared library).
 *
 * @package AncestorPress\Core
 * @since   2.0.0
 */

namespace AncestorPress\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * People search (static core API).
 *
 * @since 0.16.2
 */
class People_Table_Search {

	/**
	 * Search members by name within a tree.
	 *
	 * @param  string $gedcom          Tree identifier.
	 * @param  string $query           Search string (partial name).
	 * @param  bool   $include_living  Whether to include living persons.
	 * @param  int    $limit           Max results to return.
	 * @return array
	 */
	public static function search( $gedcom, $query, $include_living = false, $limit = 30 ) {
		global $wpdb;

		$query = trim( $query );
		if ( '' === $query || '' === $gedcom ) {
			return array();
		}

		$table = Tables::people();

		// Match each whitespace-separated token individually, ANDed together,
		// against the given+surname concatenation. A single LIKE on the whole
		// string misses people with middle names - "John Mawson" never matches
		// a person stored as first name "John Andrew Mirehouse", surname
		// "Mawson", because the middle names break the contiguous match. Every
		// token must appear somewhere in the full name; order does not matter.
		// Capped so a pathological query cannot build an unbounded WHERE.
		$tokens = preg_split( '/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY );
		$tokens = array_slice( (array) $tokens, 0, 6 );
		if ( empty( $tokens ) ) {
			return array();
		}

		// One written-out arm per possible token; an unused arm is switched off by
		// its empty token. Nothing is assembled at run time, so every value is
		// visibly bound: table via %i, tokens via %s, flags and limit via %d.
		$likes = array();
		foreach ( array_pad( $tokens, 6, '' ) as $tok ) {
			$likes[] = '' === $tok ? '' : '%' . $wpdb->esc_like( $tok ) . '%';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, personID, firstname, lastname, birthdate, deathdate, living, private
				 FROM %i
				 WHERE gedcom = %s
				   AND private = 0
				   AND ( %d = 1 OR living = 0 )
				   AND ( %s = '' OR CONCAT( COALESCE(firstname,''), ' ', COALESCE(lastname,'') ) LIKE %s )
				   AND ( %s = '' OR CONCAT( COALESCE(firstname,''), ' ', COALESCE(lastname,'') ) LIKE %s )
				   AND ( %s = '' OR CONCAT( COALESCE(firstname,''), ' ', COALESCE(lastname,'') ) LIKE %s )
				   AND ( %s = '' OR CONCAT( COALESCE(firstname,''), ' ', COALESCE(lastname,'') ) LIKE %s )
				   AND ( %s = '' OR CONCAT( COALESCE(firstname,''), ' ', COALESCE(lastname,'') ) LIKE %s )
				   AND ( %s = '' OR CONCAT( COALESCE(firstname,''), ' ', COALESCE(lastname,'') ) LIKE %s )
				 ORDER BY lastname ASC, firstname ASC
				 LIMIT %d",
				$table,
				$gedcom,
				$include_living ? 1 : 0,
				$likes[0],
				$likes[0],
				$likes[1],
				$likes[1],
				$likes[2],
				$likes[2],
				$likes[3],
				$likes[3],
				$likes[4],
				$likes[4],
				$likes[5],
				$likes[5],
				$limit
			)
		);
	}
}

// Note: there is deliberately no global apft_search_members() wrapper in this
// library. AP Family Trees 1.2+ calls this static method directly; older
// Trees releases bundle their own core copy and never load this file beside
// a plugin that requires it (version negotiation plus the ONS sibling guard).
