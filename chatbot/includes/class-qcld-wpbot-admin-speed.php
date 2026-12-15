<?php
/**
 * Admin speed: less work on every admin page (owner, 14 December 2026: "The WPBot dashboard pages
 * take a long time to load").
 *
 * 1. Option priming. WPBot reads close to two hundred options that are not autoloaded on every
 *    admin page: AI provider settings, "migration done" flags, add-on licence fields and the like.
 *    WordPress fetches each one with its own database query (about 180 queries before any page
 *    content), which is slow on hosts where the database is not on the same machine. prime()
 *    loads them all with one query (wp_prime_option_caches(), WordPress 6.4+) before the modules
 *    read them. It runs on admin page loads only (not AJAX, cron or the front end). Nothing is
 *    autoloaded or stored: the values only reach the request's own cache, as get_option() would
 *    put them there one by one. Filters such as pre_option_{$name} still apply.
 *
 * 2. Screen helpers for the add-ons, so their scripts and styles load only where they are used:
 *    on_wpbot_page() (any WPBot screen), on_pages() (given ?page= slugs) and on_post_types().
 *
 * The same file ships in WPBot Pro (botmaster) and WPBot Free (chatbot).
 *
 * @package WPBot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'QCLD_WPBot_Admin_Speed' ) ) {

	/**
	 * Admin speed helpers.
	 */
	final class QCLD_WPBot_Admin_Speed {

		/**
		 * Options WPBot reads on every admin page that are not autoloaded (WPBot Free and WPBot Pro;
		 * measured on 14 December 2026). A name that is missing on a site costs nothing: WordPress
		 * remembers it as missing, as get_option() would.
		 */
		const OPTIONS = array(
			// Add-ons: Conversational Forms, support tickets (paste, canned replies, export, email piping), channels, CRM.
			'_qcformbuilder_forms_email_api_settings',
			'_wfb_pro_settings',
			'wfb_form_settings',
			'qcld_atc_license_expiry',
			'qcld_atc_license_key',
			'qcld_canned_reply_license_expiry',
			'qcld_canned_reply_license_key',
			'qcld_ep_license_expiry',
			'qcld_ep_license_key',
			'qcld_export_ticket_license_expiry',
			'qcld_export_ticket_license_key',
			'qcld_kbxst_enable_auto_agent_from_cat',
			'qcld_paste',
			'qcld_paste_version',
			'qcld_rest_api',
			'qcld_support_plugin_do_activation_redirect',
			'session_email_notification_update',
			'tg_access_token',
			'tg_disable_start_menu',
			'wa_disable_start_menu',
			'wa_provider',
			'wpfb_enable_fbbot',
			'wpig_enable_fbbot',
			'wpig_page_access_token',
			'wpwl_enabled',
			'wpbotml_languages',
			'wpbot_ai_forms',
			'wpbot-pro-master_allow_tracking',
			'wpbot-pro-master_tracking_notice',
			'appsero_a4ac9ff8ff5e159b17cd743203f4b196_manage_license',
			// The host and its legacy settings.
			'chatkit_workflow_id',
			'is_asst_enabled',
			'is_rate_limiting_enabled',
			'open_ai_api_key',
			'qc_bot_str_allow_author_editor',
			'qc_wpbot_rating_dismiss',
			'qcbot_conv_session_files_removed',
			'qcld_dynamic_ai_menu',
			'qcld_openai_custom_model',
			'qcld_wbsession_ai_enable',
			'qcld_wbsession_corn_starttime',
			'qcld_wpbot_context_menu',
			'qcld_wpbot_dynamic_menu_removed',
			'qcld_wpbot_enable_weekly_report',
			'qcld_wpbot_free_seo_analyzer_retired',
			'qcld_wpbot_lead_notice_done',
			'qcld_wpbot_menu_capabilities',
			'qcld_wpbot_menu_items',
			'qcld_wpbot_menu_new_site',
			'qcld_wpbot_notification_prefs',
			'qcld_wpbot_offgrid_mode',
			'qcld_wpbot_pro_activation_pending',
			'qcld_wpbot_pro_seo_analyzer_retired',
			'qcld_wpbot_site_search_migrated',
			'qcld_wpbot_store_old_recovery_stopped',
			'qcld_wpbot_visitor_language_picker',
			'qcld_wpbot_voice_notice',
			'qcld_wpbot_white_label_migrated',
			// AI provider settings (ChatBot module's AI Settings, read by Site Insight's privacy text and others).
			'qcld_claude_api_key',
			'qcld_claude_append_content',
			'qcld_claude_prepend_content',
			'qcld_deepseekai_api_key',
			'qcld_gemini_api_key',
			'qcld_gemini_append_content',
			'qcld_gemini_prepend_content',
			'qcld_grok_api_key',
			'qcld_grok_append_content',
			'qcld_grok_prepend_content',
			'qcld_mistral_api_key',
			'qcld_mistral_append_content',
			'qcld_mistral_prepend_content',
			'qcld_openai_append_content',
			'qcld_openrouter_api_key',
			'qcld_openrouter_append_content',
			'qcld_openrouter_prepend_content',
			'qcld_wpbot_chat_ai_claude_max_tokens',
			'qcld_wpbot_chat_ai_claude_page_context',
			'qcld_wpbot_chat_ai_claude_temperature',
			'qcld_wpbot_chat_ai_claude_url',
			'qcld_wpbot_chat_ai_deepseek_append',
			'qcld_wpbot_chat_ai_deepseek_page_context',
			'qcld_wpbot_chat_ai_deepseek_prepend',
			'qcld_wpbot_chat_ai_deepseek_stream',
			'qcld_wpbot_chat_ai_deepseek_system_prompt',
			'qcld_wpbot_chat_ai_deepseek_url',
			'qcld_wpbot_chat_ai_gemini_max_tokens',
			'qcld_wpbot_chat_ai_gemini_page_context',
			'qcld_wpbot_chat_ai_gemini_temperature',
			'qcld_wpbot_chat_ai_gemini_url',
			'qcld_wpbot_chat_ai_grok_max_tokens',
			'qcld_wpbot_chat_ai_grok_page_context',
			'qcld_wpbot_chat_ai_grok_temperature',
			'qcld_wpbot_chat_ai_grok_url',
			'qcld_wpbot_chat_ai_mistral_max_tokens',
			'qcld_wpbot_chat_ai_mistral_page_context',
			'qcld_wpbot_chat_ai_mistral_stream',
			'qcld_wpbot_chat_ai_mistral_system_prompt',
			'qcld_wpbot_chat_ai_mistral_temperature',
			'qcld_wpbot_chat_ai_mistral_url',
			'qcld_wpbot_chat_ai_ollama_append',
			'qcld_wpbot_chat_ai_ollama_key',
			'qcld_wpbot_chat_ai_ollama_knowledge_base',
			'qcld_wpbot_chat_ai_ollama_max_tokens',
			'qcld_wpbot_chat_ai_ollama_page_context',
			'qcld_wpbot_chat_ai_ollama_prepend',
			'qcld_wpbot_chat_ai_ollama_stream',
			'qcld_wpbot_chat_ai_ollama_system_prompt',
			'qcld_wpbot_chat_ai_ollama_temperature',
			'qcld_wpbot_chat_ai_openai_max_tokens',
			'qcld_wpbot_chat_ai_openai_page_context',
			'qcld_wpbot_chat_ai_openai_prepend',
			'qcld_wpbot_chat_ai_openai_url',
			'qcld_wpbot_chat_ai_openrouter_max_tokens',
			'qcld_wpbot_chat_ai_openrouter_page_context',
			'qcld_wpbot_chat_ai_openrouter_stream',
			'qcld_wpbot_chat_ai_openrouter_system_prompt',
			'qcld_wpbot_chat_ai_openrouter_temperature',
			// ChatBot modules (WPBot Free and WPBot Pro): database versions and done-once flags.
			'qcld_wpbot_chat_autoload_v',
			'qcld_wpbot_chat_automations_db',
			'qcld_wpbot_chat_automations_migrated',
			'qcld_wpbot_chat_automations_retarget_synced',
			'qcld_wpbot_chat_channel_db_version',
			'qcld_wpbot_chat_channel_migrated',
			'qcld_wpbot_chat_db_version',
			'qcld_wpbot_chat_error_alert',
			'qcld_wpbot_chat_first_install',
			'qcld_wpbot_chat_growth_db',
			'qcld_wpbot_chat_leads_db_version',
			'qcld_wpbot_chat_live_classic_removed',
			'qcld_wpbot_chat_live_db_version',
			'qcld_wpbot_chat_live_migration',
			'qcld_wpbot_chat_live_role_version',
			'qcld_wpbot_chat_pro_ch_ig_adopted',
			'qcld_wpbot_chat_pro_fallback',
			'qcld_wpbot_chat_pro_live_inbox_filled',
			'qcld_wpbot_chat_pro_packs_off',
			'qcld_wpbot_chat_pro_voice_import',
			'qcld_wpbot_chat_pro_watch',
			'qcld_wpbot_chat_recovery_db',
			'qcld_wpbot_chat_recovery_migrated',
			'qcld_wpbot_chat_removed_settings_notice',
			'qcld_wpbot_chat_returns_db',
			'qcld_wpbot_chat_returns_migration',
			'qcld_wpbot_chat_source',
			'qcld_wpbot_chat_store',
			'qcld_wpbot_chat_store_growth_db',
			'qcld_wpbot_chat_store_shopping',
			'qcld_wpbot_chat_tavily_removed',
			'qcld_wpbot_chat_visitor_db',
			'qcld_wpbot_chat_voice_messages_db',
			'qcld_wpbot_chat_web_keep_days',
			'qcld_wpbot_chat_window_migrated',
			// WPBot Core, Site Insight, Help Center, SEO & AI Search, AI Writer, Social, AI Marketing.
			'qcld_wpbot_core_ai_setup_repaired',
			'qcld_wpbot_core_competitors',
			'qcld_wpbot_core_context',
			'qcld_wpbot_core_errors_settings',
			'qcld_wpbot_core_experiments_front',
			'qcld_wpbot_core_hosts',
			'qcld_wpbot_core_instagram_logins',
			'qcld_wpbot_core_kb_state',
			'qcld_wpbot_core_spend_state',
			'qcin_ai',
			'qcin_hosts',
			'qcin_pro_storage',
			'qcin_settings',
			'qcin_settings_version',
			'qcld_wpbot_help_center_flush_rewrite',
			'qcld_wpbot_help_center_kb_sync',
			'qcld_wpbot_help_center_permissions_seeded',
			'qcld_wpbot_help_center_suggestions_moved',
			'qcld_wpbot_seo_competitors_seeded',
			'qcld_wpbot_seo_first_scan',
			'qcld_wpbot_seo_gbp_links',
			'qcld_wpbot_seo_hosts',
			'qcld_wpbot_seo_pro_settings',
			'qcld_wpbot_seo_settings',
			'qcld_wpbot_writer_hosts',
			'qcld_wpbot_writer_pro_headline_tests',
			'qcld_wpbot_writer_pro_headline_tests_migrated',
			'qcld_wpbot_writer_settings',
			'qcld_wpbot_social_db_version',
		);

		/**
		 * Whether prime() ran in this request.
		 *
		 * @var bool
		 */
		private static $primed = false;

		/**
		 * Load the options WPBot reads on every admin page with one query (admin page loads only).
		 *
		 * @return int How many option names were primed (0 when nothing ran).
		 */
		public static function prime() {
			if ( self::$primed || ! self::is_admin_page_load() || ! function_exists( 'wp_prime_option_caches' ) ) {
				return 0;
			}
			self::$primed = true;
			$names        = self::names();
			if ( $names ) {
				wp_prime_option_caches( $names );
			}
			return count( $names );
		}

		/**
		 * The option names to prime (filterable).
		 *
		 * @return string[]
		 */
		public static function names() {
			$names = self::OPTIONS;
			if ( function_exists( 'apply_filters' ) ) {
				/**
				 * Option names WPBot loads with one query at the start of an admin page.
				 *
				 * @param string[] $names Option names.
				 */
				$names = (array) apply_filters( 'qcld_wpbot_admin_prime_options', $names );
			}
			$names = array_filter( array_map( 'strval', $names ), 'strlen' );
			return array_values( array_unique( $names ) );
		}

		/**
		 * An admin page load (not AJAX, cron, REST or the front end).
		 *
		 * @return bool
		 */
		public static function is_admin_page_load() {
			if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
				return false;
			}
			if ( function_exists( 'wp_doing_ajax' ) ? wp_doing_ajax() : ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
				return false;
			}
			if ( function_exists( 'wp_doing_cron' ) ? wp_doing_cron() : ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
				return false;
			}
			return ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! ( defined( 'WP_CLI' ) && WP_CLI );
		}

		/**
		 * The current ?page= slug ('' when none).
		 *
		 * @return string
		 */
		public static function page() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which screen only.
			return isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		}

		/**
		 * Whether the current admin screen is one of these ?page= slugs.
		 *
		 * @param string[] $slugs Page slugs.
		 * @return bool
		 */
		public static function on_pages( array $slugs ) {
			$page = self::page();
			return '' !== $page && in_array( $page, array_map( 'strval', $slugs ), true );
		}

		/**
		 * Whether the current admin screen is a list, edit or new screen of one of these post types.
		 *
		 * @param string[] $types Post types.
		 * @return bool
		 */
		public static function on_post_types( array $types ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$type   = $screen && ! empty( $screen->post_type ) ? (string) $screen->post_type : '';
			return '' !== $type && in_array( $type, array_map( 'strval', $types ), true );
		}

		/**
		 * Whether the current admin screen is a WPBot page: a page of a WPBot menu, a screen under it
		 * (its post types too) or an add-on's page. The same answer decides where WPBot's notices show.
		 *
		 * @return bool
		 */
		public static function on_wpbot_page() {
			if ( class_exists( 'QCLD_WPBot_Notice_Scope' ) ) {
				return QCLD_WPBot_Notice_Scope::on_wpbot_page();
			}
			return 0 === strpos( self::page(), 'wpbot' );
		}

		/**
		 * Forget the request state (tests).
		 *
		 * @return void
		 */
		public static function reset() {
			self::$primed = false;
		}
	}
}
