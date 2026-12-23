<?php
/**
 * ANCP Core - the site-wide privacy switch for AI assistants.
 *
 * Every AncestorPress plugin that offers AI abilities (WordPress Abilities
 * API, consumed by the site owner's own AI client over MCP) reads ONE switch
 * from here, so a site running several suite plugins has a single, consistent
 * answer to "may my AI assistant see living and private people?".
 *
 * Default: NO. Living people, people marked private and private (secret)
 * trees are withheld from AI read abilities until an administrator turns the
 * switch on. The owner of the data makes that choice; we only set the safe
 * default.
 *
 * The class also records the first time any suite AI ability runs, so each
 * plugin can tell the administrator - at the moment AI is actually in use -
 * that this switch exists.
 *
 * Storage: two site options, prefixed for the whole suite:
 *   ancestorpress_ai_show_private  '1' = AI may see living/private records.
 *   ancestorpress_ai_first_used    Unix time an AI ability first ran.
 *   ancestorpress_ai_notice_seen   '1' once an administrator dismissed the
 *                                  "your AI assistant is connected" notice.
 *
 * @package AncestorPress\Core
 * @since   0.30.0
 */

namespace AncestorPress\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site-wide AI privacy switch.
 *
 * @since 0.30.0
 */
class AI_Privacy {

	/** Option: AI may see living and private records ('1') or not. */
	const OPTION_SHOW_PRIVATE = 'ancestorpress_ai_show_private';

	/** Option: Unix time an AI ability first ran on this site. */
	const OPTION_FIRST_USED = 'ancestorpress_ai_first_used';

	/** Option: the "AI is connected" notice has been dismissed. */
	const OPTION_NOTICE_SEEN = 'ancestorpress_ai_notice_seen';

	/**
	 * Whether AI assistants may see living people, private people and
	 * private trees. False unless an administrator has turned it on.
	 *
	 * @since  0.30.0
	 * @return bool
	 */
	public static function show_private() {
		$on = ( '1' === (string) get_option( self::OPTION_SHOW_PRIVATE, '0' ) );

		/**
		 * Filter whether AI assistants may see living and private records.
		 *
		 * @since 0.30.0
		 * @param bool $on The stored administrator choice.
		 */
		return (bool) apply_filters( 'ancestorpress_ai_show_private', $on );
	}

	/**
	 * Store the administrator's choice. Callers must have checked
	 * current_user_can( 'manage_options' ) and a nonce.
	 *
	 * @since  0.30.0
	 * @param  bool $on True to let AI see living and private records.
	 * @return void
	 */
	public static function set_show_private( $on ) {
		update_option( self::OPTION_SHOW_PRIVATE, $on ? '1' : '0', false );
	}

	/**
	 * Record that an AI ability has run. Cheap after the first call: the
	 * option is only written once.
	 *
	 * @since  0.30.0
	 * @return void
	 */
	public static function mark_used() {
		if ( ! get_option( self::OPTION_FIRST_USED ) ) {
			update_option( self::OPTION_FIRST_USED, time(), false );
		}
	}

	/**
	 * Whether an AI ability has ever run on this site.
	 *
	 * @since  0.30.0
	 * @return bool
	 */
	public static function has_been_used() {
		return (bool) get_option( self::OPTION_FIRST_USED );
	}

	/**
	 * Whether the administrator should be told the switch exists: AI has
	 * been used, privacy is still on, and the notice has not been dismissed.
	 *
	 * @since  0.30.0
	 * @return bool
	 */
	public static function should_notify() {
		return self::has_been_used()
			&& ! self::show_private()
			&& '1' !== (string) get_option( self::OPTION_NOTICE_SEEN, '0' );
	}

	/**
	 * Record that the administrator dismissed the notice.
	 *
	 * @since  0.30.0
	 * @return void
	 */
	public static function dismiss_notice() {
		update_option( self::OPTION_NOTICE_SEEN, '1', false );
	}
}
