<?php
/**
 * AP Family Research wiring for the vendored BWD Support Copilot widget.
 *
 * ALL Family Research-specific configuration for the copilot lives here: the
 * module in includes/support-copilot/ is host-agnostic and is vendored VERBATIM
 * from its canonical home (01-Plugin-Repos/70-Shared-Modules/bwd-support-copilot,
 * GitHub blackandwhitedigital/bwd-support-copilot) - never edit the vendored copy
 * in place, and never add Family Research knowledge to it.
 *
 * The assistant sends nothing until a user who can manage the plugin opens it and
 * accepts the privacy notice it shows. The Support tab hangs on the workbench's
 * own extension points (`apfare_tabs` filter, `apfare_render_tab` action).
 *
 * @package AP_Family_Research
 * @since   0.10.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class APFARE_Support_Copilot_Boot
 */
class APFARE_Support_Copilot_Boot {

	/**
	 * Register Family Research's vendored module copy with the newest-wins loader
	 * and schedule the config queue.
	 *
	 * Registration only - no translated strings here. This runs early so this copy
	 * takes part in the loader's newest-wins negotiation; the config (which builds
	 * translated strings) is queued on `init` by init() below, where a text domain
	 * may safely be loaded.
	 *
	 * @return void
	 */
	public static function register() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		require_once APFARE_PATH . 'includes/support-copilot/support-copilot.php';
		add_action( 'init', array( __CLASS__, 'init' ), 5 );
	}

	/**
	 * Queue Family Research's widget config and attach the Support tab.
	 *
	 * Runs on `init` because the config carries translated strings, and loading a
	 * text domain before `init` is doing_it_wrong. A queue() arriving after the
	 * loader has booted is boot-ed immediately by the loader, so this is safe.
	 *
	 * @return void
	 */
	public static function init() {
		static $queued = false;
		if ( $queued ) {
			return;
		}
		$queued = true;

		$capability = APFARE_Admin::CAP;

		$config = array(
			'id'                  => 'apfare',
			'slug'                => 'ap-family-research',
			'version'             => APFARE_VERSION,
			// AncestorPress-branded per the estate rollout decision: the panel
			// header carries the suite name, the subtitle names the plugin.
			'display_name'        => __( 'AncestorPress Support Copilot', 'ap-family-research' ),
			'endpoint_default'    => 'https://bwtlsupport.com/wp-json/bwsa/v1',
			'endpoint_option'     => 'apfare_copilot_endpoint',
			'token_option'        => 'apfare_copilot_token',
			'consent_option'      => 'apfare_copilot_consent',
			'capability'          => $capability,
			'settings_capability' => $capability,
			'capability_check'    => array( __CLASS__, 'user_can' ),
			'freemius_install_id' => array( __CLASS__, 'freemius_install_id' ),
			'activation_url'      => array( __CLASS__, 'activation_url' ),
			// The AncestorPress standard: the site's own AI answers wherever one is
			// connected in WordPress (Settings > Connectors); the support service
			// answers only where none is.
			'local_ai'            => array( __CLASS__, 'local_ai' ),
			'local_ai_available'  => array( __CLASS__, 'local_ai_available' ),
			'connectors_url'      => array( __CLASS__, 'connectors_url' ),
			'is_plugin_screen'    => array( __CLASS__, 'is_apfare_screen' ),
			'settings_keys'       => array(
				'apfare_db_rev',
			),
			'diagnostics'         => array( __CLASS__, 'diagnostics' ),
			'suite'               => array( __CLASS__, 'suite_manifest' ),
			// Family Research's identity colour (vermilion) in the estate palette.
			'accent'              => '#D14832',
			'strings'             => self::strings(),
		);

		/**
		 * Filters the Support Copilot configuration before it is queued.
		 *
		 * @since 1.0.0
		 * @param array $config Widget configuration.
		 */
		$config = (array) apply_filters( 'apfare_copilot_config', $config );

		\BlackWhiteDigital\SupportCopilot\Loader::queue( $config );

		add_filter( 'apfare_tabs', array( __CLASS__, 'add_tab' ) );
		add_action( 'apfare_render_tab', array( __CLASS__, 'maybe_render_tab' ) );
		add_action( 'admin_post_apfare_save_copilot_settings', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * The booted widget instance. Null until the loader has negotiated and booted
	 * (plugins_loaded 99 / init 0).
	 *
	 * @return \BlackWhiteDigital\SupportCopilot\Copilot|null
	 */
	public static function instance() {
		return class_exists( '\BlackWhiteDigital\SupportCopilot\Loader' )
			? \BlackWhiteDigital\SupportCopilot\Loader::instance( 'apfare' )
			: null;
	}

	/**
	 * Is the given admin screen one of Family Research's? Every screen hangs off
	 * the 'apfare' menu slug, so every screen id contains "apfare".
	 *
	 * @param WP_Screen $screen Current screen.
	 * @return bool
	 */
	public static function is_apfare_screen( $screen ) {
		return is_object( $screen ) && false !== strpos( (string) $screen->id, 'apfare' );
	}

	/**
	 * Module capability gate routed through Family Research's access model. All
	 * admin surfaces use the single APFARE_Admin::CAP constant, so this maps to
	 * current_user_can - but it stays a named host callable so the module never
	 * calls current_user_can directly.
	 *
	 * @param string $capability Capability the module is checking.
	 * @return bool
	 */
	public static function user_can( $capability ) {
		return current_user_can( $capability );
	}

	/**
	 * The site's Freemius install id, present once the site has opted in, used to
	 * authorise support answers without a token.
	 *
	 * @return int
	 */
	public static function freemius_install_id() {
		if ( ! function_exists( 'apfare_fs' ) ) {
			return 0;
		}
		$fs = apfare_fs();
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_registered' ) || ! $fs->is_registered() ) {
			return 0;
		}
		$site = method_exists( $fs, 'get_site' ) ? $fs->get_site() : null;
		return ( is_object( $site ) && ! empty( $site->id ) ) ? (int) $site->id : 0;
	}

	/**
	 * Family Research's Freemius opt-in URL, linked from the unauthorised-state
	 * onboarding prompt.
	 *
	 * @return string
	 */
	public static function activation_url() {
		if ( ! function_exists( 'apfare_fs' ) ) {
			return '';
		}
		$fs = apfare_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'get_activation_url' ) ) {
			return (string) $fs->get_activation_url();
		}
		return '';
	}

	/**
	 * Local answering on the site's own AI: one reply from the WordPress core AI
	 * Client (Settings > Connectors), at the customer's own cost. The module
	 * supplies only this plugin's documentation and the administrator's question;
	 * nothing here reads Freemius, a token, a licence or any of this plugin's
	 * data, and it uses no AI code of this plugin's own, so it is the same in
	 * every build. The AncestorPress standard (1 Oct 2026): the customer's AI
	 * answers wherever one is connected; the support service answers only where
	 * none is.
	 *
	 * @param  string $system System prompt.
	 * @param  string $user   User prompt.
	 * @param  array  $opts   max_tokens.
	 * @return string|\WP_Error
	 */
	public static function local_ai( $system, $user, array $opts = array() ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new \WP_Error( 'apfare_copilot_unavailable', __( 'The WordPress AI Client is not available on this site.', 'ap-family-research' ) );
		}
		$max_tokens = isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 1400;
		$system     = (string) $system;
		try {
			// A combined prompt is the baseline every provider honours; a separate
			// system instruction is preferred where the client supports it. The
			// builder resolves methods via __call, so it is probed by calling inside
			// try/catch - method_exists() reports false for magic methods.
			$builder = wp_ai_client_prompt( '' === $system ? $user : $system . "\n\n" . $user )->using_max_tokens( $max_tokens );
			if ( '' !== $system ) {
				try {
					$b2 = wp_ai_client_prompt( $user )->using_max_tokens( $max_tokens )->using_system_instruction( $system );
					if ( is_object( $b2 ) ) {
						$builder = $b2;
					}
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
			$text = $builder->generate_text();
			return is_wp_error( $text ) ? $text : (string) $text;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'apfare_copilot_failed', __( 'The site AI provider could not produce a reply.', 'ap-family-research' ) );
		}
	}

	/**
	 * Whether the WordPress core AI Client has a provider that can generate text
	 * right now. The client ships with WordPress 7.0; on older sites this is false
	 * and the support service answers.
	 *
	 * @return bool
	 */
	public static function local_ai_available() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}
		try {
			return (bool) wp_ai_client_prompt( 'test' )->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Where an administrator connects an AI provider: Settings > Connectors from
	 * WordPress 7.0, the general Settings screen before it.
	 *
	 * @return string
	 */
	public static function connectors_url() {
		return admin_url( function_exists( 'wp_get_connectors' ) ? 'options-connectors.php' : 'options-general.php' );
	}

	/**
	 * Read-only diagnostics extras sent with each chat message.
	 *
	 * This plugin is PRIVATE BY DEFINITION and holds the user's evidence layer,
	 * so the whitelist is counts and schema state ONLY. No artefact, question,
	 * research-log, task or person-link CONTENT is reported - no titles, no
	 * transcriptions, no comments, no person names, no repository names, no file
	 * names. Counts let support reason about scale without seeing anything.
	 *
	 * @return array
	 */
	public static function diagnostics() {
		global $wpdb;

		$out = array(
			'schema_rev' => class_exists( 'APFARE_DB' ) ? (string) APFARE_DB::schema_rev() : '',
		);

		// Row counts only, from this plugin's own tables. Nothing from core.
		if ( class_exists( 'APFARE_DB' ) ) {
			$tables = array(
				'artefacts'    => APFARE_DB::artefacts(),
				'questions'    => APFARE_DB::questions(),
				'research_log' => APFARE_DB::research_log(),
				'tasks'        => APFARE_DB::tasks(),
			);
			foreach ( $tables as $base => $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i; a diagnostic count.
				$out[ $base . '_count' ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			}
		}

		if ( class_exists( 'AncestorPress\Core\Loader' ) && method_exists( 'AncestorPress\Core\Loader', 'active_version' ) ) {
			$out['ancp_core'] = (string) \AncestorPress\Core\Loader::active_version();
		}

		/**
		 * Filters the read-only diagnostics sent with each assistant request.
		 * Counts and versions only - never research content.
		 *
		 * @since 1.0.0
		 * @param array $out Diagnostic name => scalar value.
		 */
		return (array) apply_filters( 'apfare_copilot_diagnostics', $out );
	}

	/**
	 * Suite manifest: the other active AncestorPress plugins and their versions.
	 *
	 * @return array [ [slug, version], ... ]
	 */
	public static function suite_manifest() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$manifest = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $basename ) {
			$slug = dirname( $basename );
			if ( '.' === $slug || 'ap-family-research' === $slug ) {
				continue;
			}
			if ( 0 !== strpos( $slug, 'ap-' ) && 0 !== strpos( $slug, 'ancp-' ) ) {
				continue;
			}
			$file = WP_PLUGIN_DIR . '/' . $basename;
			if ( ! file_exists( $file ) ) {
				continue;
			}
			$data       = get_plugin_data( $file, false, false );
			$manifest[] = array(
				'slug'    => $slug,
				'version' => (string) ( $data['Version'] ?? '' ),
			);
		}
		return $manifest;
	}

	// ---------------------------------------------------------------------------
	// Support tab (hung on the workbench's extension points)
	// ---------------------------------------------------------------------------

	/**
	 * Add the Support tab, last in the list. Hooked on `apfare_tabs`.
	 *
	 * @param array $tabs slug => label.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		if ( ! is_array( $tabs ) ) {
			return $tabs;
		}
		$tabs['support'] = __( 'Support', 'ap-family-research' );
		return $tabs;
	}

	/**
	 * Render the Support tab when it is the active one. Hooked on
	 * `apfare_render_tab`, which fires for every tab the workbench does not render
	 * itself, so this must check the slug before rendering.
	 *
	 * @param string $active Active tab slug.
	 * @return void
	 */
	public static function maybe_render_tab( $active ) {
		if ( 'support' !== $active ) {
			return;
		}
		self::render_panel();
	}

	/**
	 * Render the Support panel: the vendored widget's settings fields wrapped in
	 * Family Research's form + nonce.
	 *
	 * @return void
	 */
	public static function render_panel() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			return;
		}
		$copilot = self::instance();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice flag set by our own redirect.
		$notice = isset( $_GET['apfare_copilot'] ) ? sanitize_key( wp_unslash( $_GET['apfare_copilot'] ) ) : '';
		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Support settings saved.', 'ap-family-research' ) . '</p></div>';
		} elseif ( 'error' === $notice ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Support settings could not be saved. Please reload the page and try again.', 'ap-family-research' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Support Copilot', 'ap-family-research' ) . '</h2>';
		echo '<p>' . esc_html__( 'The Support Copilot is the floating Help button on every Family Research screen. It opens a popup chat that answers usage and setup questions instantly, grounded in documentation matched to your installed version. It is read-only: it can explain, but it can never change anything. Your research never leaves this site - no artefact, transcription, question, research-log entry or person is ever sent, only counts of how many you have.', 'ap-family-research' ) . '</p>';

		if ( ! $copilot ) {
			echo '<p>' . esc_html__( 'The Support Copilot module is not loaded.', 'ap-family-research' ) . '</p>';
			return;
		}

		if ( ! $copilot->is_configured() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The assistant has no way to answer yet. Connect an AI provider in WordPress (Settings > Connectors) and it answers on your own AI, or connect this site to the AncestorPress support service through the optional Freemius opt-in for a few free answers a month. Either way, the Help button still opens with setup guidance.', 'ap-family-research' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'apfare_copilot_save', 'apfare_copilot_nonce' );
		echo '<input type="hidden" name="action" value="apfare_save_copilot_settings" />';
		$copilot->render_settings_fields();
		submit_button( __( 'Save support settings', 'ap-family-research' ) );
		echo '</form>';
	}

	/**
	 * Process a Support settings save (admin_post). The host verifies its outer
	 * nonce and capability here; the module's save_settings() re-checks its own
	 * nonce and the settings capability and sanitises every field.
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( APFARE_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to change support assistant settings.', 'ap-family-research' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'apfare_copilot_save', 'apfare_copilot_nonce' );

		$copilot = self::instance();
		$result  = 'error';
		if ( $copilot ) {
			// Only the fields the settings form posts, each sanitised as it is read;
			// save_settings() also re-verifies its own nonce and the capability.
			$saved  = $copilot->save_settings( self::posted_settings() );
			$result = is_wp_error( $saved ) ? 'error' : 'saved';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'apfare',
					'tab'            => 'support',
					'apfare_copilot' => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * The Support settings fields from the request, each sanitised as it is read.
	 * Nothing else from the request reaches the module.
	 *
	 * @return array Field name => sanitised value.
	 */
	private static function posted_settings() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called from handle_save() after check_admin_referer().
		$fields = array(
			'bwdsc_settings_nonce'   => isset( $_POST['bwdsc_settings_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bwdsc_settings_nonce'] ) ) : '',
			'bwdsc_endpoint'         => isset( $_POST['bwdsc_endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['bwdsc_endpoint'] ) ) : '',
			'bwdsc_token'            => isset( $_POST['bwdsc_token'] ) ? sanitize_text_field( wp_unslash( $_POST['bwdsc_token'] ) ) : '',
			'bwdsc_token_clear'      => empty( $_POST['bwdsc_token_clear'] ) ? '' : '1',
			'bwdsc_withdraw_consent' => empty( $_POST['bwdsc_withdraw_consent'] ) ? '' : '1',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $fields;
	}

	/**
	 * Every widget text, translated here so the vendored module carries no text
	 * domain. Generated from the AncestorPress standard
	 * (70-Shared-Modules/bwd-support-copilot/tools/ap_standard.py) so the six
	 * AncestorPress plugins say the same thing: change it there, not here.
	 *
	 * @return array
	 */
	private static function strings() {
		return array(
			'launcher_label'                   => __( 'Help', 'ap-family-research' ),
			'launcher_title'                   => __( 'Open the AncestorPress support assistant (answers usage and setup questions on this screen, no page change)', 'ap-family-research' ),
			'panel_subtitle'                   => __( 'Instant answers about AP Family Research', 'ap-family-research' ),
			'consent_heading'                  => __( 'Before you start', 'ap-family-research' ),
			/* translators: %host%: hostname of the support service endpoint (replaced by the widget, not by sprintf). */
			'consent_body'                     => __( 'When this site has an AI provider connected in WordPress (Settings > Connectors), the assistant tries that provider first, at your own cost: your question and chat history go to that provider, and the assistant only fetches the matching product documentation from %host%, sending your site address, the plugin and its version, the admin screen you are on and any support token or Freemius installation identifier - never your question. If that local answer fails and this site is connected to the support service, the assistant automatically falls back to the support service. When the support service answers (no AI provider is connected, or the local answer failed), it receives: your question and recent chat history; your site address and, where available, its Freemius installation identifier or support token, used to authorise the request and apply fair-use limits; the plugin version and those of the other AncestorPress plugins installed; the admin screen you are on; and a short whitelist of non-sensitive diagnostics - your database schema revision, the core library version, and how many artefacts, questions, log entries and tasks you have. Your research itself is never sent: no artefact, image, transcription, comment, question, research-log entry, task or person leaves your site, only the counts. Passwords and API keys are never collected, and the assistant cannot change anything on your site. Ordinary questions are not kept after they are answered; only if you choose "Send to support" is the conversation retained, with the email address you give and your WordPress first and last name, so that it can become a support ticket.', 'ap-family-research' ),
			'consent_accept'                   => __( 'Agree and start chatting', 'ap-family-research' ),
			'consent_accept_hint'              => __( 'Records your agreement for this whole site and enables the assistant for everyone who can use it. Only a user who can manage Family Research settings can accept. You can withdraw consent on the Support tab.', 'ap-family-research' ),
			'greeting'                         => __( 'Hi! Ask me anything about setting up or using AP Family Research - capture, artefacts, questions and brick walls, the research log, tasks, promoting evidence into your tree, or export. I answer from documentation matched to your installed version.', 'ap-family-research' ),
			'input_placeholder'                => __( 'Type your question…', 'ap-family-research' ),
			'send'                             => __( 'Send', 'ap-family-research' ),
			'thinking'                         => __( 'Thinking…', 'ap-family-research' ),
			'error_generic'                    => __( 'Sorry - the assistant could not be reached. Please try again in a moment.', 'ap-family-research' ),
			'soft_gate'                        => __( 'Usage and setup questions are handled right here in the assistant. Support tickets are prioritised for bugs, billing and data issues.', 'ap-family-research' ),
			'escalate_anyway'                  => __( 'Still need to raise a ticket?', 'ap-family-research' ),
			'escalate_offer'                   => __( 'Not solved? You can send this conversation to the support team.', 'ap-family-research' ),
			'escalate_button'                  => __( 'Send to support', 'ap-family-research' ),
			'escalate_confirm_label'           => __( 'Your email for ticket replies', 'ap-family-research' ),
			'escalate_confirm_hint'            => __( 'The full chat transcript, the diagnostic snapshot and your WordPress first and last name are attached to the ticket so support can see what was already tried. Your research is not attached.', 'ap-family-research' ),
			'escalate_send'                    => __( 'Create ticket', 'ap-family-research' ),
			'escalate_cancel'                  => __( 'Cancel', 'ap-family-research' ),
			'escalated_prefix'                 => __( 'Ticket created:', 'ap-family-research' ),
			'close_title'                      => __( 'Close the assistant (your conversation is kept until you leave this page)', 'ap-family-research' ),
			'new_chat'                         => __( 'New chat', 'ap-family-research' ),
			'new_chat_title'                   => __( 'Clear this conversation and start again', 'ap-family-research' ),
			'disabled_notice'                  => __( 'The assistant cannot answer yet: connect an AI provider in WordPress (Settings > Connectors), or connect this site to the support service.', 'ap-family-research' ),
			'local_no_answer'                  => __( 'The AI provider connected to this site could not answer this from the documentation available. Rephrasing may help, and the optional AncestorPress support service - set up on the Support tab - can also answer questions and reach human support.', 'ap-family-research' ),
			'escalate_needs_service'           => __( 'Sending a conversation to human support uses the support service, which is not connected on this site.', 'ap-family-research' ),
			'answered_local'                   => __( 'Answered by your site AI provider', 'ap-family-research' ),
			'answered_local_title'             => __( 'This reply was written by the AI provider connected to this site, at your own cost, using product documentation fetched from the support service.', 'ap-family-research' ),
			/* translators: %d: number of free hub-answered questions remaining this month (replaced by the widget, not by sprintf). */
			'allowance_left'                   => __( '%d free assistant answer(s) left this month on this site.', 'ap-family-research' ),
			'consent_denied'                   => __( 'Only a user who can manage Family Research settings can enable the assistant for this site.', 'ap-family-research' ),
			'settings_error_cap'               => __( 'You are not allowed to change support assistant settings.', 'ap-family-research' ),
			'settings_error_nonce'             => __( 'Security check failed - please reload the page and try again.', 'ap-family-research' ),
			'settings_error_https'             => __( 'The support endpoint must be an https:// URL.', 'ap-family-research' ),
			'settings_token_label'             => __( 'Support token', 'ap-family-research' ),
			'settings_token_ph_set'            => __( '•••••••• (a token is set - leave blank to keep it)', 'ap-family-research' ),
			'settings_token_ph_unset'          => __( 'Paste the support token AncestorPress gave you', 'ap-family-research' ),
			/* translators: %state%: "enabled" or "disabled" (replaced by the widget, not by sprintf). */
			'settings_token_desc'              => __( 'Authorises this site with the AncestorPress support service, which answers when this site has no AI provider of its own and handles tickets. The service stays %state% until a valid token is entered or the site is connected through the Freemius opt-in. The token is stored in this site\'s database and sent only to the support endpoint below - never to the browser.', 'ap-family-research' ),
			'settings_state_enabled'           => __( 'enabled', 'ap-family-research' ),
			'settings_state_disabled'          => __( 'disabled', 'ap-family-research' ),
			'settings_token_clear_label'       => __( 'Clear the stored token (turns off token-based access).', 'ap-family-research' ),
			'settings_endpoint_label'          => __( 'Support endpoint', 'ap-family-research' ),
			'settings_endpoint_desc'           => __( 'Base URL of the support service the assistant talks to (must be https://). Leave blank to use the default shown below. Only change this if AncestorPress tells you to.', 'ap-family-research' ),
			'settings_mode_label'              => __( 'Answer mode', 'ap-family-research' ),
			'settings_mode_local_title'        => __( 'This site\'s own AI (detected)', 'ap-family-research' ),
			'settings_mode_local_desc'         => __( 'Questions are answered by the AI provider connected to this site, at your own cost. The support service is asked only for the matching documentation (never your question). If your AI cannot answer and this site is connected to the support service, the assistant automatically falls back to it, and your question and recent chat history are then sent to the service. Replies answered by your AI are labelled in the chat.', 'ap-family-research' ),
			'settings_mode_hub_title'          => __( 'Support service', 'ap-family-research' ),
			'settings_mode_hub_desc'           => __( 'Questions are answered by the AncestorPress support service, using documentation matched to your installed version - a few free answers a month. Connect an AI provider in WordPress (Settings > Connectors) and your own AI answers instead, as often as you like.', 'ap-family-research' ),
			'settings_consent_label'           => __( 'Privacy consent', 'ap-family-research' ),
			/* translators: %date%: the date consent was accepted, Y-m-d (replaced by the widget, not by sprintf). */
			'settings_consent_accepted'        => __( 'Accepted on this site on %date%.', 'ap-family-research' ),
			'settings_consent_accepted_nodate' => __( 'Accepted on this site.', 'ap-family-research' ),
			'settings_consent_withdraw'        => __( 'Withdraw consent. The assistant will show the privacy notice again before the next chat; nothing is sent until someone re-accepts.', 'ap-family-research' ),
			'settings_consent_pending'         => __( 'Not yet accepted. Before the first chat, the assistant shows a notice explaining exactly what is sent (your question plus a read-only snapshot of counts and versions, never your research); a user who can manage Family Research settings must agree before anything is sent.', 'ap-family-research' ),
			'onboard_heading'                  => __( 'Get instant answers about AP Family Research', 'ap-family-research' ),
			'onboard_activate_body'            => __( 'No AI provider is connected to this site yet. You can connect it to the AncestorPress support service for a few free answers a month: it registers the site through the optional Freemius opt-in, needs no payment, and you can disconnect at any time.', 'ap-family-research' ),
			'onboard_activate_cta'             => __( 'Connect for free answers', 'ap-family-research' ),
			'onboard_byok_body'                => __( 'Or answer on your own AI: connect an AI provider in WordPress (Settings > Connectors) and the assistant answers on it, as often as you like, using documentation fetched from the support service.', 'ap-family-research' ),
			'onboard_byok_cta'                 => __( 'Connect your own AI provider', 'ap-family-research' ),
			'byok_hint'                        => __( 'Connect your own AI provider in WordPress for unlimited answers at your own cost.', 'ap-family-research' ),
		);
	}
}
