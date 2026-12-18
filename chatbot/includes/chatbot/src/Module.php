<?php
/**
 * The booted chatbot module: holds the host adapter and the module registry.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot;

use QuantumCloud\Chatbot\Host\Host_Adapter;
use QuantumCloud\Chatbot\Modules\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Module singleton.
 */
final class Module {

	/**
	 * Single instance.
	 *
	 * @var Module|null
	 */
	private static $instance = null;

	/**
	 * Host adapter, once the host registered.
	 *
	 * @var Host_Adapter|null
	 */
	private $host = null;

	/**
	 * Module registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Instance.
	 *
	 * @return Module
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Set up services.
	 */
	private function __construct() {
		$this->registry = new Registry( new Modules\Option_State_Store() );
	}

	/**
	 * Called once by the loader. Hosts register their adapter on the action below.
	 *
	 * @return void
	 */
	public function boot() {
		/**
		 * The chatbot module is loaded. Hosts call register_host() here.
		 *
		 * @param Module $module The module.
		 */
		do_action( 'qcld_wpbot_chat/loaded', $this );
	}

	/**
	 * Register the host plugin. The first host wins; Free stops itself when Pro
	 * is active, so only one host ever registers on a normal site.
	 *
	 * @param Host_Adapter $host Host adapter.
	 * @return void
	 */
	public function register_host( Host_Adapter $host ) {
		if ( null !== $this->host ) {
			return;
		}
		$this->host = $host;
		$this->registry->set_base_dir( $host->modules_dir() );
		Knowledge\Kb_Bridge::init();
		Knowledge\Faq::init();
		Diagnostics\Error_Log_Screen::init();
		Settings\Options::reset();
		// Language Center: one-time storage update of the chatbot texts (backed up first).
		Settings\String_Migration::init();
		// Saving one language never deletes the others (settings screens post only theirs).
		Settings\Language_Guard::init();
		Settings\Language_Pack::init();
		Settings\Owner_Translator::init();
		add_action( 'init', array( Sessions\Schema::class, 'maybe_install' ), 5 );
		// Visitor identity (C-1) and chat events (C-5), shared with the store and live chat.
		Visitor\Visitor::init();
		Visitor\Events::init();
		Visitor\Visitor_Privacy::init();
		add_action( 'admin_init', array( Visitor\Visitor::class, 'identify_ajax' ), 1 );
		// Messaging channels (WPBot Pro registers the adapters): channel messages are kept for the owner's period.
		Channels\Retention::init();
		// Website chats: kept until the owner sets a period on Leads & visitor details.
		Sessions\Web_Retention::init();
		// What the chat knows about each lead (rule 8).
		Leads\Lead_Records::init();
		Train\Gaps::init();
		Train\Feedback_Gaps::init();
		Ai\Routing::init();
		Ai\Key_Alert_Info::init();
		Offgrid\Offgrid::init();
		Offgrid\Matcher::init();
		Offgrid\Preview::init();
		Offgrid\Business_Facts::init();
		Offgrid\Business_Hours::init();
		Setup\First_Install::init();
		// The owner's own reply when the bot is not sure (a Language Center text).
		Ai\Safe_Answer::init();
		Ai\Strict_Rules::init();
		Ai\Link_Guard::init();
		// The old keyword-search "related pages" links: replaced by knowledge base source links.
		Ai\Related_Pages::init();
		Ai\Budget::init();
		Ai\Site_Search_Rule::init();
		// Maximum message length: the server trims every visitor message to it (Free and Pro).
		Conversation\Message_Limit::init();
		Spend\Fallback::init();
		Spend\Spend_Screen::init();
		RateLimit\Role_Limits::init();
		Admin\Permission_Sections::init();
		Abilities\Abilities::init();
		Rest\Routes::init();
		Sessions\Privacy::init();
		Widget\Lazy_Loader::init( $host );
		// Caching plugins that remove "unused" CSS keep the chat window's (support ticket 6464).
		Widget\Css_Keep::init();
		Widget\Launcher_Design::init();
		Widget\Image_Fallback::init();
		Widget\Launcher_Preview::init();
		Widget\Launcher_Position::init();
		Widget\Html_Classes::init();
		Admin\Window_Settings::preview_init();
		Window\Window::init();
		Window\Embed_Shortcode::init();
		Leads\Lead_Capture::init();
		Leads\Chat_Email_Lead::init();
		// Voice: Dictate and Read aloud (voice rebuild, 2 December 2026).
		Voice\Voice::init();
		Window\Window_Guidance::init();
		Window\Reaction_Ai::init();
		add_action( 'init', array( Window\Window_Theme::class, 'ensure_stored' ), 5 );
		add_action( 'init', array( Window\Window_Theme::class, 'upgrade_height' ), 6 );
		Legacy\Shortcodes::init();
		Menu\Menu_Items::init();
		Menu\Menu_Custom::init();
		Menu\Menu_Conditions::init();
		Menu\Menu_Context_Admin::init();
		Menu\Menu_Behaviour::init();
		Menu\Menu_Rules::init();
		Menu\Menu_Profiles::init();
		Menu\Menu_Defaults::init();
		Menu\Menu_Packs::init();
		Menu\Menu_Questions::init();
		// Live chat engine (LC1): off unless WPBot Pro switches it on.
		Live\Live::init();
		// Chat shopping, Free part (WoowBot plan D3): the store layer and basic chat shopping.
		Store\Store::init();
		if ( wp_doing_ajax() ) {
			Legacy\Ajax_Shims::init();
			Legacy\Ai_Bridge::init();
		}
		if ( is_admin() ) {
			// Clear the site's caches after WPBot settings are saved (owner, 25 November 2026).
			Settings\Cache_Purge::init();
			Admin\Provider_Fields::init();
			Admin\Kb_Panel::init();
			Admin\Answer_Scope_Field::init();
			// AI Actions screen: "Write with AI" (owner, 25 November 2026).
			Actions\Writer::init();
			Admin\Cost_Widget::init();
			Admin\Retired_Model_Notice::init();
			Admin\Admin_Pages::init();
			Admin\Ai_Settings_Page::init();
			Admin\Ai_Wizard::init();
			Offgrid\Status_Line::init();
			Offgrid\Needs_Ai::init();
			Admin\Answer_Cache_Screen::init();
			Admin\Removed_Settings_Notice::init();
			Diagnostics\Error_Alert::init();
			Admin\Train_Page::init();
			Admin\Leads_Page::init();
			Admin\Visitor_Languages_Page::init();
			Admin\Features_Page::init();
			Admin\Suite_Features::init();
			Admin\Connected_Sites_Teaser::init();
			Admin\Launcher_Settings::init();
			Admin\Window_Settings::init();
			Window\Window_Notice::init();
			// ChatBot › Shopping (owner, 7 December 2026: WPBot Free and WoowBot Free alike).
			Store\Store_Settings_Section::init();
			// Glass Home (off unless the host turns it on: WoowBot).
			Admin\Glass\Glass_Admin::init();
		}//end if
		/**
		 * The host is known. Pro and add-ons register their features here.
		 *
		 * @param Module $module The module.
		 */
		do_action( 'qcld_wpbot_chat/host_ready', $this );
	}

	/**
	 * Host adapter, or null before a host registered.
	 *
	 * @return Host_Adapter|null
	 */
	public function host() {
		return $this->host;
	}

	/**
	 * Module registry (what Module Manager lists).
	 *
	 * @return Registry
	 */
	public function modules() {
		return $this->registry;
	}
}
